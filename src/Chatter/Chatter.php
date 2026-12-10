<?php

declare(strict_types=1);

namespace FilamentChatter\Chatter;

use Closure;
use FilamentChatter\Models\Message;
use FilamentChatter\Services\InboundEmailHandler;
use Illuminate\Database\Eloquent\Model;

class Chatter
{
    /**
     * @var array<int, string>
     */
    public array $tracked = [];

    /**
     * @var array<string, string>
     */
    public array $money = [];

    /**
     * @var array<string, string>
     */
    public array $relationTitles = [];

    /**
     * @var array<string, SubtypeDefinition>
     */
    public array $subtypes = [];

    public bool $subscribeOnCreate = false;

    /**
     * @var array<int, string>
     */
    public array $subscribeUsers = [];

    /**
     * @var array<int, string>
     */
    public array $suggestRecipients = [];

    /**
     * @var array<int, array{relation: string, foreignKey: string, subtypes: array<int, string>}>
     */
    public array $inheritance = [];

    public bool $messages = true;

    public bool $notes = true;

    public bool $followers = true;

    public bool $activities = true;

    public bool $attachments = true;

    public bool $attachmentsOpen = false;

    public bool $logCreated = false;

    public bool $reloadOnPost = false;

    public bool $reloadOnAttachment = false;

    public bool $reloadOnFollower = false;

    public string $postAbility = 'update';

    /**
     * @var array<string, string>
     */
    public array $templatesOn = [];

    /**
     * @var array<string, array<int, array{type: string, delay: ?string, summary: ?string}>>
     */
    public array $activityPlans = [];

    /**
     * @var array<string, array<int, array{title: string, url: Closure}>>
     */
    public array $notificationActions = [];

    public bool $primaryAttachment = false;

    public function __construct(public string $model) {}

    public static function make(string $model): static
    {
        return new static($model);
    }

    public static function ingestEmail(string $mime): ?Message
    {
        return app(InboundEmailHandler::class)->ingest($mime);
    }

    /**
     * @param  array<int, string>  $fields
     */
    public function track(array $fields): static
    {
        foreach ($fields as $field) {
            if (! in_array($field, $this->tracked, true)) {
                $this->tracked[] = $field;
            }
        }

        return $this;
    }

    public function trackMoney(string $field, string $currency): static
    {
        $this->track([$field]);
        $this->money[$field] = $currency;

        return $this;
    }

    public function trackRelation(string $field, string $titleAttribute = 'name'): static
    {
        $this->track([$field]);
        $this->relationTitles[$field] = $titleAttribute;

        return $this;
    }

    public function subtype(
        string $key,
        string $name,
        bool $default = false,
        bool $internal = false,
        ?Closure $when = null,
        int $sequence = 0,
        bool $hidden = false,
        ?string $description = null,
        ?string $parentKey = null,
        ?string $relationField = null,
    ): static {
        $this->subtypes[$key] = new SubtypeDefinition(
            $key,
            $name,
            $default,
            $internal,
            $when,
            $sequence,
            $hidden,
            $description,
            $parentKey,
            $relationField,
        );

        return $this;
    }

    public function subscribeOnCreate(bool $enabled = true): static
    {
        $this->subscribeOnCreate = $enabled;

        return $this;
    }

    public function subscribeUsers(string ...$fields): static
    {
        $this->subscribeUsers = array_values(array_unique([...$this->subscribeUsers, ...$fields]));

        return $this;
    }

    public function suggestRecipients(string ...$fields): static
    {
        $this->suggestRecipients = array_values(array_unique([...$this->suggestRecipients, ...$fields]));

        return $this;
    }

    /**
     * @param  array<int, string>  $subtypes
     */
    public function inheritsFollowersFrom(string $relation, string $foreignKey, array $subtypes = []): static
    {
        $this->inheritance[] = [
            'relation' => $relation,
            'foreignKey' => $foreignKey,
            'subtypes' => $subtypes,
        ];

        return $this;
    }

    public function messages(bool $enabled = true): static
    {
        $this->messages = $enabled;

        return $this;
    }

    public function notes(bool $enabled = true): static
    {
        $this->notes = $enabled;

        return $this;
    }

    public function followers(bool $enabled = true): static
    {
        $this->followers = $enabled;

        return $this;
    }

    public function activities(bool $enabled = true): static
    {
        $this->activities = $enabled;

        return $this;
    }

    public function attachments(bool $open = false): static
    {
        $this->attachments = true;
        $this->attachmentsOpen = $open;

        return $this;
    }

    public function withoutAttachments(): static
    {
        $this->attachments = false;

        return $this;
    }

    public function logCreated(bool $enabled = true): static
    {
        $this->logCreated = $enabled;

        return $this;
    }

    public function reloadRecordOnPost(): static
    {
        $this->reloadOnPost = true;

        return $this;
    }

    public function reloadRecordOnAttachment(): static
    {
        $this->reloadOnAttachment = true;

        return $this;
    }

    public function reloadRecordOnFollower(): static
    {
        $this->reloadOnFollower = true;

        return $this;
    }

    public function postAbility(string $ability): static
    {
        $this->postAbility = $ability;

        return $this;
    }

    public function templateOn(string $field, string $template): static
    {
        $this->templatesOn[$field] = $template;

        return $this;
    }

    /**
     * @param  array<int, array{type: string, delay?: ?string, summary?: ?string}>  $lines
     */
    public function activityPlan(string $key, array $lines): static
    {
        $this->activityPlans[$key] = array_map(fn (array $line): array => [
            'type' => $line['type'],
            'delay' => $line['delay'] ?? null,
            'summary' => $line['summary'] ?? null,
        ], $lines);

        return $this;
    }

    /**
     * @param  array<string, array<int, array{title: string, url: Closure}>>  $actions
     */
    public function notificationActions(array $actions): static
    {
        $this->notificationActions = $actions;

        return $this;
    }

    public function primaryAttachment(bool $enabled = true): static
    {
        $this->primaryAttachment = $enabled;

        return $this;
    }

    public static function recordLabel(Model $record): string
    {
        if (method_exists($record, 'getChatterLabel')) {
            return (string) $record->getChatterLabel();
        }

        foreach (['name', 'title', 'reference', 'subject'] as $attribute) {
            $value = $record->getAttribute($attribute);

            if (filled($value) && is_scalar($value)) {
                return (string) $value;
            }
        }

        return class_basename($record).' #'.$record->getKey();
    }
}
