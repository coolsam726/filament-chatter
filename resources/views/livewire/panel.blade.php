<div>
    <div
        class="fc-panel"
        wire:poll.15s.visible
        @if ($broadcasting)
            wire:key="chatter-live-{{ $channel }}"
        @endif
    >
    <header class="fc-toolbar">
        <div class="fc-modes" role="tablist">
            @if ($canPost)
                {{ $this->externalAction }}
            @endif
            @if ($canNote)
                {{ $this->internalAction }}
                {{ $this->noteAction }}
            @endif
            @unless ($portal)
                {{ $this->activityAction }}
            @endunless
        </div>
        <div class="fc-tools">
            {{ $this->searchAction }}
            @unless ($portal)
                {{ $this->followersAction }}
            @endunless
            {{ $this->filesAction }}
        </div>
    </header>

    <div
        class="fc-scroll"
        data-has-older="{{ $hasOlder ? '1' : '0' }}"
        x-data="{
            scroller() {
                // Timeline body is the only scroller in the split column.
                return this.$el;
            },
            toolbar() {
                return this.$el.closest('.fc-panel')?.querySelector(':scope > .fc-toolbar') ?? null;
            },
            syncAffixed() {
                const toolbar = this.toolbar();
                if (! toolbar) {
                    return;
                }
                toolbar.classList.toggle('is-affixed', this.$el.scrollTop > 0);
            },
            loadOlder() {
                const thread = this.$el;
                if (thread.dataset.loading === '1' || thread.dataset.hasOlder !== '1' || thread.dataset.suspendLoad === '1') {
                    return;
                }
                const scroller = this.scroller();
                const top = scroller.scrollTop;
                const page = window.scrollY;
                const inner = scroller.scrollHeight > scroller.clientHeight + 1;
                thread.dataset.loading = '1';
                $wire.loadOlder().then(() => {
                    if (inner) {
                        scroller.scrollTop = top;
                    } else {
                        window.scrollTo(0, page);
                    }
                    thread.dataset.loading = '0';
                    this.syncAffixed();
                });
            },
            nearOlder() {
                const sentinel = this.$el.querySelector('.fc-older');
                if (! sentinel) {
                    return false;
                }
                const scroller = this.scroller();
                const rect = sentinel.getBoundingClientRect();
                const inner = scroller.scrollHeight > scroller.clientHeight + 1;
                const top = inner ? scroller.getBoundingClientRect().top : 0;
                const bottom = inner ? scroller.getBoundingClientRect().bottom : window.innerHeight;
                return rect.top <= bottom + 140 && rect.bottom >= top;
            }
        }"
        x-on:scroll.passive="syncAffixed(); if (nearOlder()) loadOlder()"
        x-init="
            syncAffixed();
            const split = $el.closest('.fc-split-chatter');
            const onWindowScroll = () => { if (nearOlder()) loadOlder() };
            // Below lg / portal: page may scroll when .fc-scroll is not clipped.
            if (! split) {
                window.addEventListener('scroll', onWindowScroll, { passive: true });
            }
            $el.addEventListener('alpine:destroy', () => {
                if (! split) {
                    window.removeEventListener('scroll', onWindowScroll);
                }
            });
        "
    >
        @if ($pinned->isNotEmpty())
            <section class="fc-pinned" aria-label="{{ __('filament-chatter::chatter.activities.starred_messages') }}">
                @foreach ($pinned as $message)
                    <button type="button" class="fc-pinned-chip" wire:click="focusMessage({{ $message->id }})">
                        @include('chatter::components.avatar', [
                            'name' => $message->authorName(),
                            'system' => ! ($message->author instanceof \Illuminate\Database\Eloquent\Model),
                        ])
                        <span class="fc-pinned-chip-body">
                            <span class="fc-pinned-chip-label">{{ __('filament-chatter::chatter.activities.starred') }}</span>
                            <span class="fc-pinned-chip-preview">{{ \Illuminate\Support\Str::limit(trim(strip_tags($message->body)), 72) }}</span>
                        </span>
                    </button>
                @endforeach
            </section>
        @endif

        @unless ($portal)
            @if ($activities->isNotEmpty())
                <section class="fc-activities">
                    @foreach ($activities as $activity)
                        @php
                            $state = $activity->displayState();
                            $stateLabel = match ($state) {
                                'done' => __('filament-chatter::chatter.states.done'),
                                'planned' => __('filament-chatter::chatter.states.planned'),
                                'overdue' => __('filament-chatter::chatter.states.overdue'),
                                'today' => __('filament-chatter::chatter.states.today'),
                                'cancelled' => __('filament-chatter::chatter.states.cancelled'),
                                default => ucfirst($state),
                            };
                            $typeName = $activity->type?->getLabel() ?: __('filament-chatter::chatter.activities.activity');
                            $summary = trim((string) $activity->summary);
                            $typeIcon = $activity->type?->resolvedIcon() ?? 'heroicon-o-calendar-days';
                            $typeKey = $activity->type?->key ?: 'todo';
                        @endphp
                        <article class="fc-activity is-{{ $state }} is-type-{{ $typeKey }}" x-data="{ moreOpen: false }">
                            <div class="fc-activity-icon" aria-hidden="true">
                                @svg($typeIcon, 'fc-icon', ['width' => 18, 'height' => 18])
                            </div>
                            <div class="fc-activity-main">
                                <div class="fc-activity-title-row">
                                    <strong class="fc-activity-title">{{ $summary !== '' ? $summary : $typeName }}</strong>
                                    <span class="fc-state is-{{ $state }}">{{ $stateLabel }}</span>
                                </div>
                                <p class="fc-activity-meta">
                                    @if ($summary !== '' && strcasecmp($summary, $typeName) !== 0)
                                        <span class="fc-activity-type">{{ $typeName }}</span>
                                        <span aria-hidden="true">·</span>
                                    @endif
                                    <span>{{ $activity->due_at?->diffForHumans() ?? __('filament-chatter::chatter.activities.no_due_date') }}</span>
                                    @if ($activity->due_at)
                                        <span class="fc-activity-due-exact" title="{{ $activity->due_at->toDayDateTimeString() }}">{{ $activity->due_at->format('M j, g:i A') }}</span>
                                    @endif
                                </p>
                            </div>
                            <div class="fc-activity-actions">
                                <button type="button" class="fc-activity-done" wire:click="complete({{ $activity->id }})">{{ __('filament-chatter::chatter.actions.mark_done') }}</button>
                                <div class="fc-activity-more">
                                    <button
                                        type="button"
                                        class="fc-activity-more-toggle"
                                        x-on:click.stop="moreOpen = ! moreOpen"
                                        :aria-expanded="moreOpen ? 'true' : 'false'"
                                        aria-label="{{ __('filament-chatter::chatter.actions.more_activity_actions') }}"
                                    >
                                        <svg class="fc-icon" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                            <circle cx="5" cy="12" r="1.5" fill="currentColor" stroke="none"></circle>
                                            <circle cx="12" cy="12" r="1.5" fill="currentColor" stroke="none"></circle>
                                            <circle cx="19" cy="12" r="1.5" fill="currentColor" stroke="none"></circle>
                                        </svg>
                                    </button>
                                    <div class="fc-activity-more-menu" x-cloak x-show="moreOpen" x-on:click.outside="moreOpen = false">
                                        <button type="button" wire:click="mountAction('completeWithNote', { activityId: {{ $activity->id }} })">{{ __('filament-chatter::chatter.actions.complete_with_note_ellipsis') }}</button>
                                        <button type="button" wire:click="reschedule({{ $activity->id }}, 'today')">{{ __('filament-chatter::chatter.actions.today') }}</button>
                                        <button type="button" wire:click="reschedule({{ $activity->id }}, 'tomorrow')">{{ __('filament-chatter::chatter.actions.tomorrow') }}</button>
                                        <button type="button" wire:click="reschedule({{ $activity->id }}, 'next week')">{{ __('filament-chatter::chatter.actions.next_week') }}</button>
                                        <button type="button" class="is-danger" wire:click="cancelActivity({{ $activity->id }})">{{ __('filament-chatter::chatter.actions.cancel') }}</button>
                                    </div>
                                </div>
                            </div>
                        </article>
                    @endforeach
                </section>
            @endif
        @endunless

        <ol class="fc-thread">
            @php
                $showedOlder = false;
                $lastDateKey = null;
            @endphp
            @foreach ($messages as $message)
                @if (! $showedOlder && $hasOlder && $contiguousFloor !== null && (int) $message->id < (int) $contiguousFloor)
                    <li class="fc-older-wrap">
                        <button type="button" class="fc-older" wire:key="fc-older-{{ $contiguousFloor }}" x-on:click="loadOlder()">{{ __('filament-chatter::chatter.activities.older_messages') }}</button>
                    </li>
                    @php
                        $showedOlder = true;
                        $lastDateKey = null;
                    @endphp
                @endif
                @php
                    $dateKey = $message->created_at?->toDateString();
                @endphp
                @if ($dateKey !== null && $dateKey !== $lastDateKey)
                    <li class="fc-date" wire:key="fc-date-{{ $dateKey }}-{{ $message->id }}"><span>{{ $message->created_at->format('M j, Y') }}</span></li>
                    @php $lastDateKey = $dateKey; @endphp
                @endif
                @php
                    $activityEvent = $message->activityEvent();
                    $isSystem = $activityEvent === null && $message->kind === 'system';
                    $trackingChanges = $isSystem ? $message->trackingChanges() : [];
                    $historyVerb = $isSystem ? $message->historyVerb() : '';
                    $authorName = $message->authorName();
                    $systemAuthor = ! ($message->author instanceof \Illuminate\Database\Eloquent\Model)
                        && ($message->kind === 'system' || $authorName === \Coolsam\Chatter\Chatter\ChatterSettings::$systemAuthor);
                    $isMail = $this->messageIsExternal($message);
                    $isInternalComment = $message->kind === 'comment' && (bool) ($message->subtype?->internal);
                    $authUser = auth()->user();
                    $isYou = $authUser instanceof \Illuminate\Database\Eloquent\Model
                        && $message->author_type === $authUser->getMorphClass()
                        && (string) $message->author_id === (string) $authUser->getKey();
                @endphp

                @if ($activityEvent)
                    <li
                        id="message-{{ $message->id }}"
                        wire:key="message-{{ $message->id }}"
                        x-data="{ actionsOpen: false }"
                        @class(['fc-event', 'is-activity', 'is-'.$activityEvent['state'], 'is-jump' => (int) $jumpTo === (int) $message->id])
                        :class="{ 'is-actions-open': actionsOpen }"
                    >
                        <div class="fc-entry">
                            @include('chatter::components.avatar', ['name' => $authorName, 'system' => $systemAuthor])
                            <div class="fc-entry-main">
                                <header class="fc-message-meta">
                                    <strong>{{ $authorName }}</strong>
                                    <time>{{ $message->created_at?->format('M j, g:i A') }}</time>
                                    @if ($message->notifications->contains(fn ($notification) => in_array($notification->status, ['failed', 'bounced'], true)))
                                        <span class="fc-warning is-failed">{{ __('filament-chatter::chatter.messages.delivery_failed') }}</span>
                                    @endif
                                    @include('chatter::components.message-actions', ['message' => $message])
                                </header>
                                <div class="fc-event-line">
                                    <p class="fc-event-verb">{{ $activityEvent['type'] }}</p>
                                    <span class="fc-state is-{{ $activityEvent['state'] }}">{{ $activityEvent['stateLabel'] }}</span>
                                </div>
                                @if ($activityEvent['showSummary'])
                                    <p class="fc-event-summary fc-clamp" title="{{ $activityEvent['summary'] }}">{{ $activityEvent['summary'] }}</p>
                                @endif
                                @if ($activityEvent['showNote'])
                                    <div class="fc-event-original-note">
                                        <span class="fc-event-original-note-label">{{ __('filament-chatter::chatter.messages.original_note') }}</span>
                                        <div class="fc-event-note fc-event-note-body" @if (filled($activityEvent['note'])) title="{{ $activityEvent['note'] }}" @endif>
                                            {!! $activityEvent['noteHtml'] !!}
                                        </div>
                                    </div>
                                @endif
                                @if ($activityEvent['showFeedback'])
                                    <p class="fc-event-note fc-clamp" title="{{ $activityEvent['feedback'] }}">{{ $activityEvent['feedback'] }}</p>
                                @endif
                                @include('chatter::components.message-reactions', ['message' => $message])
                            </div>
                        </div>
                    </li>
                @elseif ($isSystem)
                    <li
                        id="message-{{ $message->id }}"
                        wire:key="message-{{ $message->id }}"
                        x-data="{ actionsOpen: false }"
                        @class(['fc-event', 'is-tracking' => $trackingChanges !== [], 'is-jump' => (int) $jumpTo === (int) $message->id])
                        :class="{ 'is-actions-open': actionsOpen }"
                    >
                        <div class="fc-entry">
                            @include('chatter::components.avatar', ['name' => $authorName, 'system' => $systemAuthor])
                            <div class="fc-entry-main">
                                <header class="fc-message-meta">
                                    <strong>{{ $authorName }}</strong>
                                    <time>{{ $message->created_at?->format('M j, g:i A') }}</time>
                                    @if ($message->notifications->contains(fn ($notification) => in_array($notification->status, ['failed', 'bounced'], true)))
                                        <span class="fc-warning is-failed">{{ __('filament-chatter::chatter.messages.delivery_failed') }}</span>
                                    @endif
                                    @include('chatter::components.message-actions', ['message' => $message])
                                </header>
                                <p class="fc-event-verb" title="{{ $historyVerb }}">{{ $historyVerb }}</p>
                                @if ($trackingChanges !== [])
                                    <ul class="fc-changes">
                                        @foreach ($trackingChanges as $change)
                                            @php
                                                $longChange = $message->trackingChangeIsLong($change['old'], $change['new']);
                                            @endphp
                                            <li class="fc-change {{ $longChange ? 'is-long' : 'is-short' }}">
                                                <span class="fc-change-field">{{ $change['label'] }}</span>
                                                @if ($longChange)
                                                    <span class="fc-change-old fc-clamp" title="{{ $change['old'] }}">{{ $change['old'] }}</span>
                                                    <span class="fc-change-new fc-clamp" title="{{ $change['new'] }}">{{ $change['new'] }}</span>
                                                @else
                                                    <span class="fc-change-pill">
                                                        <span class="fc-change-old" title="{{ $change['old'] }}">{{ $change['old'] }}</span>
                                                        <span class="fc-change-arrow" aria-hidden="true">→</span>
                                                        <span class="fc-change-new" title="{{ $change['new'] }}">{{ $change['new'] }}</span>
                                                    </span>
                                                @endif
                                            </li>
                                        @endforeach
                                    </ul>
                                @endif
                                @include('chatter::components.message-reactions', ['message' => $message])
                            </div>
                        </div>
                    </li>
                @else
                    <li
                        id="message-{{ $message->id }}"
                        wire:key="message-{{ $message->id }}"
                        x-data="{ actionsOpen: false }"
                        @class(['fc-message', 'is-jump' => (int) $jumpTo === (int) $message->id, 'is-note' => $message->kind === 'note', 'is-mail' => $isMail, 'is-internal' => $isInternalComment])
                        :class="{ 'is-actions-open': actionsOpen }"
                    >
                        <div class="fc-entry">
                            @include('chatter::components.avatar', ['name' => $authorName, 'system' => $systemAuthor])
                            <div class="fc-entry-main">
                                <header class="fc-message-meta">
                                    <strong>{{ $authorName }}</strong>
                                    @if ($isYou)
                                        <span class="fc-you-badge">{{ __('filament-chatter::chatter.messages.you') }}</span>
                                    @endif
                                    <time>{{ $message->created_at?->format('M j, g:i A') }}</time>
                                    @if ($isMail)
                                        <span class="fc-envelope" title="{{ __('filament-chatter::chatter.messages.email') }}" aria-hidden="true">
                                            <svg class="fc-icon" viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="1.8">
                                                <rect x="3" y="6" width="18" height="12" rx="1.5"></rect>
                                                <path d="M4 7l8 6 8-6"></path>
                                            </svg>
                                        </span>
                                    @endif
                                    @if ($message->kind === 'note')
                                        <span class="fc-kind-label is-note">{{ __('filament-chatter::chatter.messages.note') }}</span>
                                    @elseif ($isInternalComment)
                                        <span class="fc-kind-label is-internal">{{ __('filament-chatter::chatter.messages.internal') }}</span>
                                    @endif
                                    @if ($message->edited_at)
                                        <em>{{ __('filament-chatter::chatter.messages.edited') }}</em>
                                    @endif
                                    @if ($message->notifications->contains(fn ($notification) => in_array($notification->status, ['failed', 'bounced'], true)))
                                        <span class="fc-warning is-failed">{{ __('filament-chatter::chatter.messages.delivery_failed') }}</span>
                                    @endif
                                    @include('chatter::components.message-actions', ['message' => $message])
                                </header>
                                @if ($isMail)
                                    <div class="fc-mail-card">
                                        @if (filled($message->mail_subject))
                                            <p class="fc-mail-subject">{{ __('filament-chatter::chatter.messages.subject', ['subject' => $message->mail_subject]) }}</p>
                                        @endif
                                        <div class="fc-body">
                                            {!! $translations[$message->id] ?? $message->body !!}
                                        </div>
                                    </div>
                                @elseif ($message->kind === 'note')
                                    <div class="fc-note-card">
                                        <div class="fc-body">
                                            {!! $translations[$message->id] ?? $message->body !!}
                                        </div>
                                    </div>
                                @elseif ($isInternalComment)
                                    <div class="fc-internal-card">
                                        <div class="fc-body">
                                            {!! $translations[$message->id] ?? $message->body !!}
                                        </div>
                                    </div>
                                @else
                                    <div class="fc-body">
                                        {!! $translations[$message->id] ?? $message->body !!}
                                    </div>
                                @endif
                                @foreach ($message->linkPreviews->where('hidden', false)->where('status', 'ready') as $preview)
                                    <aside class="fc-preview">
                                        <strong>{{ $preview->title }}</strong>
                                        <p>{{ $preview->description }}</p>
                                        <button type="button" wire:click="hidePreview({{ $preview->id }})">{{ __('filament-chatter::chatter.messages.hide_preview') }}</button>
                                    </aside>
                                @endforeach
                                @if ($message->attachments->isNotEmpty())
                                    <div class="fc-file-grid">
                                        @foreach ($message->attachments as $file)
                                            @include('chatter::components.attachment', ['attachment' => $file, 'fileKey' => 'message-'.$message->id.'-'.$file->id])
                                        @endforeach
                                    </div>
                                @endif
                                @include('chatter::components.message-reactions', ['message' => $message])
                            </div>
                        </div>
                    </li>
                @endif
            @endforeach
            @if ($hasOlder && ! $showedOlder)
                <li class="fc-older-wrap">
                    <button type="button" class="fc-older" wire:key="fc-older-{{ $contiguousFloor ?? 'end' }}" x-on:click="loadOlder()">{{ __('filament-chatter::chatter.activities.older_messages') }}</button>
                </li>
            @endif
        </ol>
    </div>
    </div>

    @include('chatter::components.preview')

    {{-- Outside .fc-panel; action-modal override teleports past .fi-layout overflow-x-clip. --}}
    <x-filament-actions::modals />
</div>
