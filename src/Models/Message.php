<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Models;

use Coolsam\Chatter\Chatter\ChatterSettings;
use Coolsam\Chatter\Services\HtmlSanitizer;
use Coolsam\Chatter\Support\ActorRef;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $uuid
 * @property string $subject_type
 * @property int $subject_id
 * @property string|null $author_type
 * @property int|null $author_id
 * @property int|null $subtype_id
 * @property int|null $parent_id
 * @property string $kind
 * @property string|null $mail_subject
 * @property string|null $body
 * @property string|null $record_label
 * @property string|null $email_message_id
 * @property string|null $email_from
 * @property Carbon|null $edited_at
 * @property Carbon|null $pinned_at
 * @property Carbon|null $scheduled_at
 * @property array<mixed>|null $to_recipients
 * @property array<mixed>|null $cc_recipients
 * @property array<mixed>|null $mentioned
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property-read Model|null $author
 * @property-read Model|null $subject
 * @property-read Subtype|null $subtype
 * @property-read Message|null $parent
 */
class Message extends Model
{
    use SoftDeletes;

    protected $table = 'chatter_messages';

    protected $guarded = [];

    protected $casts = [
        'to_recipients' => 'array',
        'cc_recipients' => 'array',
        'mentioned' => 'array',
        'edited_at' => 'datetime',
        'pinned_at' => 'datetime',
        'scheduled_at' => 'datetime',
    ];

    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    public function author(): MorphTo
    {
        return $this->morphTo();
    }

    public function subtype(): BelongsTo
    {
        return $this->belongsTo(Subtype::class, 'subtype_id');
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function replies(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    /**
     * @return HasMany<TrackingValue, $this>
     */
    public function trackingValues(): HasMany
    {
        return $this->hasMany(TrackingValue::class, 'message_id')->orderBy('sort');
    }

    public function notifications(): HasMany
    {
        return $this->hasMany(ChatterNotification::class, 'message_id');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(Attachment::class, 'message_id');
    }

    public function reactions(): HasMany
    {
        return $this->hasMany(Reaction::class, 'message_id');
    }

    public function linkPreviews(): HasMany
    {
        return $this->hasMany(LinkPreview::class, 'message_id');
    }

    public function activity(): HasOne
    {
        return $this->hasOne(Activity::class, 'message_id');
    }

    public function authorName(): string
    {
        $author = $this->author;

        if ($author instanceof Model) {
            return ActorRef::name($author);
        }

        if (filled($this->email_from)) {
            return (string) $this->email_from;
        }

        return ChatterSettings::$systemAuthor;
    }

    public function scopeForSubject(Builder $query, Model $subject): Builder
    {
        return $query
            ->where('subject_type', $subject->getMorphClass())
            ->where('subject_id', $subject->getKey());
    }

    public function scopePublicOnly(Builder $query): Builder
    {
        return $query->whereHas('subtype', fn (Builder $subtype): Builder => $subtype->where('internal', false));
    }

    /**
     * Activity completion is stored as a system message. The linked row carries
     * the type, summary, note, and state so the thread does not repeat the title.
     *
     * @return array{type: string, summary: ?string, feedback: ?string, note: ?string, noteHtml: ?string, state: string, stateLabel: string, showSummary: bool, showFeedback: bool, showNote: bool}|null
     */
    public function activityEvent(): ?array
    {
        $activity = $this->relationLoaded('activity') ? $this->activity : null;
        $isActivity = $activity instanceof Activity
            || ($this->kind === 'system' && $this->subtype?->key === 'activities');

        if (! $isActivity) {
            return null;
        }

        if ($activity instanceof Activity) {
            $typeName = $activity->relationLoaded('type') && $activity->type ? $activity->type->getLabel() : null;
            $summary = filled($activity->summary) ? trim((string) $activity->summary) : null;
            $feedback = filled($activity->feedback) ? trim((string) $activity->feedback) : null;
            $note = filled($activity->note) ? trim((string) $activity->note) : null;
            $type = filled($typeName) ? trim((string) $typeName) : ($summary ?: __('filament-chatter::chatter.activities.activity'));
            $state = $activity->displayState();
        } else {
            $lines = $this->plainLines();
            $type = $lines[0] ?? __('filament-chatter::chatter.activities.activity');
            $summary = $lines[1] ?? null;
            $feedback = count($lines) > 2 ? trim(implode("\n", array_slice($lines, 2))) : null;
            $note = null;
            $state = 'done';
        }

        if (! in_array($state, ['done', 'planned', 'overdue', 'today', 'cancelled'], true)) {
            $state = 'planned';
        }

        $plainNote = filled($note) ? $this->plainActivityText((string) $note) : null;
        $showSummary = filled($summary) && strcasecmp((string) $summary, $type) !== 0;
        $showFeedback = filled($feedback)
            && strcasecmp((string) $feedback, $type) !== 0
            && strcasecmp((string) $feedback, (string) $summary) !== 0;
        $showNote = filled($plainNote)
            && strcasecmp((string) $plainNote, $type) !== 0
            && strcasecmp((string) $plainNote, (string) $summary) !== 0
            && strcasecmp((string) $plainNote, (string) $feedback) !== 0;

        return [
            'type' => $type,
            'summary' => $summary,
            'feedback' => $feedback,
            'note' => $plainNote,
            'noteHtml' => $showNote ? app(HtmlSanitizer::class)->clean((string) $note) : null,
            'state' => $state,
            'stateLabel' => $this->activityStateLabel($state),
            'showSummary' => $showSummary,
            'showFeedback' => $showFeedback,
            'showNote' => $showNote,
        ];
    }

    /**
     * Field pairs already stored on the message, or parsed from a legacy body
     * that inlined "Label: old → new".
     *
     * @return list<array{label: string, old: string, new: string}>
     */
    public function trackingChanges(): array
    {
        if ($this->relationLoaded('trackingValues') && $this->trackingValues->isNotEmpty()) {
            return $this->trackingValues
                ->map(fn (TrackingValue $change): array => [
                    'label' => (string) $change->label,
                    'old' => $this->plainTrackingText($change->old_display),
                    'new' => $this->plainTrackingText($change->new_display),
                ])
                ->all();
        }

        return $this->parsedTrackingChanges();
    }

    public function historyVerb(): string
    {
        $changes = $this->trackingChanges();
        $body = $this->collapsedPlainBody();

        if ($changes !== [] && ($body === '' || $this->bodyIsTrackingDump($body, $changes))) {
            return __('filament-chatter::chatter.messages.updated_fields', ['fields' => implode(', ', array_column($changes, 'label'))]);
        }

        return $body !== '' ? $body : __('filament-chatter::chatter.messages.updated');
    }

    public function trackingChangeIsLong(string $old, string $new): bool
    {
        return str_contains($old, "\n")
            || str_contains($new, "\n")
            || mb_strlen($old) > 72
            || mb_strlen($new) > 72;
    }

    protected function activityStateLabel(string $state): string
    {
        return match ($state) {
            'done' => __('filament-chatter::chatter.states.done'),
            'planned' => __('filament-chatter::chatter.states.planned'),
            'overdue' => __('filament-chatter::chatter.states.overdue'),
            'today' => __('filament-chatter::chatter.states.today'),
            'cancelled' => __('filament-chatter::chatter.states.cancelled'),
            default => ucfirst($state),
        };
    }

    protected function plainActivityText(string $value): string
    {
        $text = trim(html_entity_decode(strip_tags($value)));
        $text = str_replace(["\r\n", "\r"], "\n", $text);

        return trim(preg_replace('/[ \t]+/u', ' ', $text) ?? $text);
    }

    /**
     * @param  list<array{label: string, old: string, new: string}>  $changes
     */
    protected function bodyIsTrackingDump(string $body, array $changes): bool
    {
        if (! str_contains($body, '→') && ! str_contains($body, '->')) {
            return false;
        }

        foreach ($changes as $change) {
            if (str_contains($body, $change['label'].':')) {
                return true;
            }
        }

        return false;
    }

    protected function plainTrackingText(mixed $value): string
    {
        $text = trim(html_entity_decode(strip_tags((string) ($value ?? ''))));
        $text = str_replace(["\r\n", "\r"], "\n", $text);

        return $text !== '' ? $text : 'empty';
    }

    protected function collapsedPlainBody(): string
    {
        return trim(preg_replace('/\s+/u', ' ', implode(' ', $this->plainLines())) ?? '');
    }

    /**
     * @return list<string>
     */
    protected function plainLines(): array
    {
        $html = (string) $this->body;
        $html = preg_replace('/<\s*br\s*\/?\s*>/i', "\n", $html) ?? $html;
        $html = preg_replace('/<\/\s*(p|div|li|h[1-6])\s*>/i', "\n", $html) ?? $html;
        $text = html_entity_decode(strip_tags($html));
        $text = str_replace("\u{00a0}", ' ', $text);
        $lines = preg_split("/\R/u", $text) ?: [];

        return array_values(array_filter(
            array_map(trim(...), $lines),
            fn (string $line): bool => $line !== '',
        ));
    }

    /**
     * @return list<array{label: string, old: string, new: string}>
     */
    protected function parsedTrackingChanges(): array
    {
        $lines = $this->plainLines();
        $chunks = [];
        $current = null;

        foreach ($lines as $line) {
            $startsField = preg_match('/^([^:\n]{1,80}):\s*\S/u', $line) === 1;

            if ($startsField) {
                if ($current !== null) {
                    $chunks[] = $current;
                }

                $current = $line;

                continue;
            }

            if ($current !== null) {
                $current .= "\n".$line;
            }
        }

        if ($current !== null) {
            $chunks[] = $current;
        }

        $changes = [];

        foreach ($chunks as $chunk) {
            $parsed = $this->parseTrackingChunk($chunk);

            if ($parsed !== null) {
                $changes[] = $parsed;
            }
        }

        return $changes;
    }

    /**
     * @return array{label: string, old: string, new: string}|null
     */
    protected function parseTrackingChunk(string $chunk): ?array
    {
        $position = mb_strpos($chunk, '→');
        $length = 1;

        if ($position === false) {
            $position = mb_strpos($chunk, '->');
            $length = 2;
        }

        if ($position === false) {
            return null;
        }

        $before = trim(mb_substr($chunk, 0, $position));
        $after = trim(mb_substr($chunk, $position + $length));
        $colon = mb_strpos($before, ':');

        if ($colon === false) {
            return null;
        }

        $label = trim(mb_substr($before, 0, $colon));
        $old = trim(mb_substr($before, $colon + 1));

        if ($label === '' || mb_strlen($label) > 80 || str_contains($label, "\n")) {
            return null;
        }

        return [
            'label' => $label,
            'old' => $old !== '' ? $old : 'empty',
            'new' => $after !== '' ? $after : 'empty',
        ];
    }
}
