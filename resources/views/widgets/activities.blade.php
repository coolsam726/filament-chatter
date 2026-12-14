<x-filament-widgets::widget>
    <div class="fc-widget-activities">
        <h2>{{ __('filament-chatter::chatter.my_activities') }}</h2>

        <h3>{{ __('filament-chatter::chatter.overdue') }}</h3>
        <ul class="fc-widget-activity-list">
            @forelse ($late as $activity)
                <li class="fc-widget-activity is-overdue">
                    <div>
                        <strong>{{ $activity->summary ?: ($activity->type?->name ?: 'Activity') }}</strong>
                        <span>{{ $activity->due_at?->diffForHumans() }}</span>
                    </div>
                    <div class="fc-widget-activity-actions">
                        <button type="button" wire:click="complete({{ $activity->id }})">Mark done</button>
                        <button type="button" wire:click="reschedule({{ $activity->id }}, 'today')">Today</button>
                    </div>
                </li>
            @empty
                <li class="fc-widget-empty">None</li>
            @endforelse
        </ul>

        <h3>{{ __('filament-chatter::chatter.today') }}</h3>
        <ul class="fc-widget-activity-list">
            @forelse ($today as $activity)
                <li class="fc-widget-activity is-today">
                    <div>
                        <strong>{{ $activity->summary ?: ($activity->type?->name ?: 'Activity') }}</strong>
                        <span>{{ $activity->due_at?->format('g:i A') }}</span>
                    </div>
                    <div class="fc-widget-activity-actions">
                        <button type="button" wire:click="complete({{ $activity->id }})">Mark done</button>
                        <button type="button" wire:click="reschedule({{ $activity->id }}, 'tomorrow')">Tomorrow</button>
                    </div>
                </li>
            @empty
                <li class="fc-widget-empty">None</li>
            @endforelse
        </ul>

        <h3>{{ __('filament-chatter::chatter.planned') }}</h3>
        <ul class="fc-widget-activity-list">
            @forelse ($future as $activity)
                <li class="fc-widget-activity is-planned">
                    <div>
                        <strong>{{ $activity->summary ?: ($activity->type?->name ?: 'Activity') }}</strong>
                        <span>{{ $activity->due_at?->toFormattedDateString() }}</span>
                    </div>
                    <div class="fc-widget-activity-actions">
                        <button type="button" wire:click="complete({{ $activity->id }})">Mark done</button>
                        <button type="button" wire:click="reschedule({{ $activity->id }}, 'today')">Today</button>
                    </div>
                </li>
            @empty
                <li class="fc-widget-empty">None</li>
            @endforelse
        </ul>
    </div>
</x-filament-widgets::widget>
