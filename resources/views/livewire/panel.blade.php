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
            <section class="fc-pinned">
                @foreach ($pinned as $message)
                    <button type="button" wire:click="focusMessage({{ $message->id }})">Starred: {{ \Illuminate\Support\Str::limit(trim(strip_tags($message->body)), 80) }}</button>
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
                                'done' => 'Done',
                                'planned' => 'Planned',
                                'overdue' => 'Overdue',
                                'today' => 'Today',
                                'cancelled' => 'Cancelled',
                                default => ucfirst($state),
                            };
                            $typeName = $activity->type?->name ?: 'Activity';
                            $summary = trim((string) $activity->summary);
                        @endphp
                        <article class="fc-activity is-{{ $state }}">
                            <strong>{{ $typeName }}</strong>
                            @if ($summary !== '' && strcasecmp($summary, $typeName) !== 0)
                                <span>{{ $summary }}</span>
                            @endif
                            <span>{{ $activity->due_at?->toDayDateTimeString() }}</span>
                            <span class="fc-state is-{{ $state }}">{{ $stateLabel }}</span>
                            <button type="button" wire:click="complete({{ $activity->id }})">Mark done</button>
                            <button type="button" wire:click="reschedule({{ $activity->id }}, 'today')">Today</button>
                            <button type="button" wire:click="reschedule({{ $activity->id }}, 'tomorrow')">Tomorrow</button>
                            <button type="button" wire:click="reschedule({{ $activity->id }}, 'next week')">Next week</button>
                            <button type="button" wire:click="cancelActivity({{ $activity->id }})">Cancel</button>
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
                        <button type="button" class="fc-older" wire:key="fc-older-{{ $contiguousFloor }}" x-on:click="loadOlder()">Older messages</button>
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
                                        <span class="fc-warning is-failed">Delivery failed</span>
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
                                        <span class="fc-event-original-note-label">Original note:</span>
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
                                        <span class="fc-warning is-failed">Delivery failed</span>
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
                                                    <span class="fc-change-pair">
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
                                    <time>{{ $message->created_at?->format('M j, g:i A') }}</time>
                                    @if ($isMail)
                                        <span class="fc-envelope" title="Email" aria-hidden="true">
                                            <svg class="fc-icon" viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="1.8">
                                                <rect x="3" y="6" width="18" height="12" rx="1.5"></rect>
                                                <path d="M4 7l8 6 8-6"></path>
                                            </svg>
                                        </span>
                                    @endif
                                    @if ($message->kind === 'note')
                                        <span class="fc-note-label">Note</span>
                                    @elseif ($isInternalComment)
                                        <span class="fc-note-label">Internal</span>
                                    @endif
                                    @if ($message->edited_at)
                                        <em>edited</em>
                                    @endif
                                    @if ($message->notifications->contains(fn ($notification) => in_array($notification->status, ['failed', 'bounced'], true)))
                                        <span class="fc-warning is-failed">Delivery failed</span>
                                    @endif
                                    @include('chatter::components.message-actions', ['message' => $message])
                                </header>
                                @if ($isMail)
                                    <div class="fc-mail-card">
                                        @if (filled($message->mail_subject))
                                            <p class="fc-mail-subject">Subject: {{ $message->mail_subject }}</p>
                                        @endif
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
                                        <button type="button" wire:click="hidePreview({{ $preview->id }})">Hide</button>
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
                                @if ($editingId === $message->id)
                                    <div class="fc-edit">
                                        <textarea wire:model="editBody">{{ strip_tags($message->body) }}</textarea>
                                        <button type="button" class="fc-primary" wire:click="saveEdit">Save</button>
                                    </div>
                                @endif
                            </div>
                        </div>
                    </li>
                @endif
            @endforeach
            @if ($hasOlder && ! $showedOlder)
                <li class="fc-older-wrap">
                    <button type="button" class="fc-older" wire:key="fc-older-{{ $contiguousFloor ?? 'end' }}" x-on:click="loadOlder()">Older messages</button>
                </li>
            @endif
        </ol>
    </div>
    </div>

    @include('chatter::components.preview')

    {{-- Outside .fc-panel; action-modal override teleports past .fi-layout overflow-x-clip. --}}
    <x-filament-actions::modals />
</div>
