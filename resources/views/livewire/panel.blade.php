<div
    class="fc-panel"
    wire:poll.15s.visible
    @if ($broadcasting)
        wire:key="chatter-live-{{ $channel }}"
    @endif
>
    <header class="fc-toolbar">
        @unless ($portal)
            <button type="button" wire:click="setMode('message')" class="{{ $mode === 'message' ? 'is-active' : '' }}">Send message</button>
            @if ($canNote)
                <button type="button" wire:click="setMode('note')" class="{{ $mode === 'note' ? 'is-active' : '' }}">Log note</button>
            @endif
            <button type="button" wire:click="$toggle('showActivity')">Activities</button>
            <button type="button" wire:click="toggleFollow">{{ $following ? 'Following' : 'Follow' }}</button>
        @endunless
        <button type="button" wire:click="$toggle('search')">Search</button>
        <button type="button" wire:click="toggleFiles">Files ({{ $files->count() }})</button>
    </header>

    @if ($search !== '' || $search === '0')
        <div class="fc-search">
            <input type="search" wire:model.live.debounce.300ms="search" placeholder="Search this thread" />
            @foreach ($searchHits as $hit)
                <button type="button" wire:click="$set('jumpTo', {{ $hit->id }})">
                    {!! $this->highlight($hit->body, $search) !!}
                </button>
            @endforeach
        </div>
    @else
        <div class="fc-search">
            <input type="search" wire:model.live.debounce.300ms="search" placeholder="Search this thread" />
        </div>
    @endif

    @if ($assistantEnabled)
        <div class="fc-assistant">
            <input type="text" wire:model="assistantPrompt" placeholder="Describe the message" />
            <button type="button" wire:click="draftWithAssistant">Draft</button>
            <button type="button" wire:click="summarize">Summarize</button>
            @if ($assistantResult)
                <p>{{ $assistantResult }}</p>
            @endif
        </div>
    @endif

    @if ($canPost)
        <form wire:submit="send" class="fc-composer" x-on:keydown.ctrl.enter.prevent="$wire.send()" x-on:keydown.meta.enter.prevent="$wire.send()">
            @if ($mode === 'message')
                <div class="fc-recipients">
                    <span>To</span>
                    @foreach ($to as $index => $recipient)
                        <button type="button" wire:click="$set('to', {{ json_encode(array_values(array_filter($to, fn ($row, $i) => $i !== $index, ARRAY_FILTER_USE_BOTH))) }})">
                            {{ $recipient['type'] }} #{{ $recipient['id'] }} ×
                        </button>
                    @endforeach
                </div>
            @endif
            {{ $this->form }}
            @if ($expanded)
                <label>Subject <input type="text" wire:model="mailSubject" /></label>
                <label>Cc
                    <select wire:change="addCc($event.target.value)">
                        <option value="">Add recipient</option>
                        @foreach ($suggestions as $suggestion)
                            <option value="{{ $suggestion->getMorphClass() }}|{{ $suggestion->getKey() }}">{{ \FilamentChatter\Support\ActorRef::name($suggestion) }}</option>
                        @endforeach
                    </select>
                </label>
                <label>Send later <input type="datetime-local" wire:model="scheduledAt" /></label>
                <label>Template
                    <select wire:change="applyTemplate($event.target.value)">
                        <option value="">Choose</option>
                        @foreach ($templates as $template)
                            <option value="{{ $template->id }}">{{ $template->name }}</option>
                        @endforeach
                    </select>
                </label>
            @endif
            @if ($canned->isNotEmpty())
                <label>Canned
                    <select wire:change="insertCanned($event.target.value)">
                        <option value="">Insert</option>
                        @foreach ($canned as $response)
                            <option value="{{ $response->id }}">/{{ $response->shortcut }}</option>
                        @endforeach
                    </select>
                </label>
            @endif
            <div
                class="fc-drop"
                x-data
                x-on:dragover.prevent
                x-on:drop.prevent="
                    const input = $refs.files;
                    const transfer = new DataTransfer();
                    for (const file of $event.dataTransfer.files) transfer.items.add(file);
                    input.files = transfer.files;
                    input.dispatchEvent(new Event('change', { bubbles: true }));
                "
            >
                <input x-ref="files" type="file" wire:model="uploads" multiple />
                <span>Drop files or browse</span>
            </div>
            @foreach ($blacklistWarnings as $email)
                <p class="fc-warning">{{ $email }} is blacklisted and will not be emailed.</p>
            @endforeach
            <div class="fc-composer-actions">
                <button type="submit">{{ $mode === 'note' ? 'Log' : 'Send' }}</button>
                @unless ($portal)
                    <button type="button" wire:click="$toggle('expanded')">Expand</button>
                @endunless
            </div>
        </form>
    @endif

    @if ($showActivity && ! $portal)
        <form wire:submit="scheduleActivity('schedule')" class="fc-activity-form">
            <select wire:model="activityType">
                @foreach ($activityTypes as $type)
                    <option value="{{ $type->key }}">{{ $type->name }}</option>
                @endforeach
            </select>
            <input type="text" wire:model="activitySummary" placeholder="Summary" />
            <input type="datetime-local" wire:model="activityDue" />
            <textarea wire:model="activityNote" placeholder="Log a note"></textarea>
            <button type="submit">Schedule</button>
            <button type="button" wire:click="scheduleActivity('schedule_done')">Schedule & mark done</button>
            <button type="button" wire:click="scheduleActivity('done_next')">Done & schedule next</button>
            <button type="button" wire:click="$set('showActivity', false)">Cancel</button>
        </form>
    @endif

    @unless ($portal)
        <section class="fc-activities">
            @foreach ($activities as $activity)
                <article class="fc-activity is-{{ $activity->displayState() }}">
                    <strong>{{ $activity->summary }}</strong>
                    <span>{{ $activity->due_at?->toDayDateTimeString() }}</span>
                    <button type="button" wire:click="complete({{ $activity->id }})">Mark done</button>
                    <button type="button" wire:click="reschedule({{ $activity->id }}, 'today')">Today</button>
                    <button type="button" wire:click="reschedule({{ $activity->id }}, 'tomorrow')">Tomorrow</button>
                    <button type="button" wire:click="reschedule({{ $activity->id }}, 'next week')">Next week</button>
                    <button type="button" wire:click="cancelActivity({{ $activity->id }})">Cancel</button>
                </article>
            @endforeach
        </section>

        <section class="fc-followers">
            @foreach ($followerRows as $follower)
                <div>
                    <span>{{ $follower->actor ? \FilamentChatter\Support\ActorRef::name($follower->actor) : 'Unknown' }}</span>
                    <button type="button" wire:click="removeFollowerById({{ $follower->id }})">Remove</button>
                    @foreach ($subtypes as $subtype)
                        <label>
                            <input
                                type="checkbox"
                                @checked($follower->subtypes->contains('id', $subtype->id))
                                wire:click="toggleSubtype({{ $follower->id }}, '{{ $subtype->key }}')"
                            />
                            {{ $subtype->name }}
                        </label>
                    @endforeach
                </div>
            @endforeach
        </section>
    @endunless

    @if ($showFiles || $files->isNotEmpty())
        <section class="fc-files">
            <h3>Files</h3>
            @foreach ($files as $file)
                <div>
                    <a href="{{ route('chatter.attachments.download', $file) }}">{{ $file->name }}</a>
                    @if ($file->isPreviewable())
                        <a href="{{ route('chatter.attachments.preview', $file) }}" target="_blank">Preview</a>
                    @endif
                    @if ($file->is_primary)
                        <em>Main</em>
                    @endif
                </div>
            @endforeach
            <button type="button" wire:click="uploadFiles">Attach files</button>
        </section>
    @endif

    @if ($pinned->isNotEmpty())
        <section class="fc-pinned">
            @foreach ($pinned as $message)
                <button type="button" wire:click="$set('jumpTo', {{ $message->id }})">Pinned: {{ \Illuminate\Support\Str::limit(trim(strip_tags($message->body)), 80) }}</button>
            @endforeach
        </section>
    @endif

    <ol class="fc-thread">
        @foreach ($messages->limit(100)->get() as $message)
            <li id="message-{{ $message->id }}" @class(['is-jump' => $jumpTo === $message->id])>
                <header>
                    <strong>{{ $message->authorName() }}</strong>
                    <time>{{ $message->created_at?->diffForHumans() }}</time>
                    @if ($message->edited_at)
                        <em>edited</em>
                    @endif
                    @if ($message->notifications->contains(fn ($notification) => in_array($notification->status, ['failed', 'bounced'], true)))
                        <span class="fc-warning">Delivery failed</span>
                    @endif
                </header>
                <div class="fc-body">
                    {!! $translations[$message->id] ?? $message->body !!}
                </div>
                @if ($message->trackingValues->isNotEmpty())
                    <ul>
                        @foreach ($message->trackingValues as $change)
                            <li>{{ $change->label }}: {{ $change->old_display ?? 'empty' }} → {{ $change->new_display ?? 'empty' }}</li>
                        @endforeach
                    </ul>
                @endif
                @foreach ($message->linkPreviews->where('hidden', false)->where('status', 'ready') as $preview)
                    <aside>
                        <strong>{{ $preview->title }}</strong>
                        <p>{{ $preview->description }}</p>
                        <button type="button" wire:click="hidePreview({{ $preview->id }})">Hide</button>
                    </aside>
                @endforeach
                <div class="fc-message-actions">
                    @foreach ($message->reactions->groupBy('emoji') as $emoji => $rows)
                        <button type="button" wire:click="toggleReaction({{ $message->id }}, '{{ $emoji }}')">{{ $emoji }} {{ $rows->count() }}</button>
                    @endforeach
                    <button type="button" wire:click="toggleReaction({{ $message->id }}, '👍')">👍</button>
                    <button type="button" wire:click="reply({{ $message->id }})">Reply</button>
                    <button type="button" wire:click="forward({{ $message->id }})">Forward</button>
                    <button type="button" wire:click="togglePin({{ $message->id }})">{{ $message->pinned_at ? 'Unpin' : 'Pin' }}</button>
                    @if ($translatorEnabled)
                        <button type="button" wire:click="translate({{ $message->id }})">Translate</button>
                    @endif
                    <button type="button" wire:click="$set('editingId', {{ $message->id }})">Edit</button>
                    <button type="button" wire:click="deleteMessage({{ $message->id }})">Delete</button>
                </div>
                @if ($editingId === $message->id)
                    <textarea wire:model="editBody">{{ strip_tags($message->body) }}</textarea>
                    <button type="button" wire:click="saveEdit">Save</button>
                @endif
            </li>
        @endforeach
    </ol>
</div>
