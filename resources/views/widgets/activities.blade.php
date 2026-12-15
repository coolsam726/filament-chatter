<x-filament-widgets::widget>
    <div class="fc-widget-activities">
        <h2>{{ __('filament-chatter::chatter.activities.my_activities') }}</h2>

        <h3>{{ __('filament-chatter::chatter.states.overdue') }}</h3>
        <ul class="fc-widget-activity-list">
            @forelse ($late as $activity)
                <li class="fc-widget-activity is-overdue">
                    <div>
                        <strong>{{ $activity->summary ?: ($activity->type?->getLabel() ?: __('filament-chatter::chatter.activities.activity')) }}</strong>
                        <span>{{ $activity->due_at?->diffForHumans() }}</span>
                    </div>
                    <div class="fc-widget-activity-actions">
                        <button type="button" wire:click="complete({{ $activity->id }})">{{ __('filament-chatter::chatter.actions.mark_done') }}</button>
                        <button type="button" wire:click="reschedule({{ $activity->id }}, 'today')">{{ __('filament-chatter::chatter.actions.today') }}</button>
                    </div>
                </li>
            @empty
                <li class="fc-widget-empty">{{ __('filament-chatter::chatter.activities.none') }}</li>
            @endforelse
        </ul>

        <h3>{{ __('filament-chatter::chatter.states.today') }}</h3>
        <ul class="fc-widget-activity-list">
            @forelse ($today as $activity)
                <li class="fc-widget-activity is-today">
                    <div>
                        <strong>{{ $activity->summary ?: ($activity->type?->getLabel() ?: __('filament-chatter::chatter.activities.activity')) }}</strong>
                        <span>{{ $activity->due_at?->format('g:i A') }}</span>
                    </div>
                    <div class="fc-widget-activity-actions">
                        <button type="button" wire:click="complete({{ $activity->id }})">{{ __('filament-chatter::chatter.actions.mark_done') }}</button>
                        <button type="button" wire:click="reschedule({{ $activity->id }}, 'tomorrow')">{{ __('filament-chatter::chatter.actions.tomorrow') }}</button>
                    </div>
                </li>
            @empty
                <li class="fc-widget-empty">{{ __('filament-chatter::chatter.activities.none') }}</li>
            @endforelse
        </ul>

        <h3>{{ __('filament-chatter::chatter.states.planned') }}</h3>
        <ul class="fc-widget-activity-list">
            @forelse ($future as $activity)
                <li class="fc-widget-activity is-planned">
                    <div>
                        <strong>{{ $activity->summary ?: ($activity->type?->getLabel() ?: __('filament-chatter::chatter.activities.activity')) }}</strong>
                        <span>{{ $activity->due_at?->toFormattedDateString() }}</span>
                    </div>
                    <div class="fc-widget-activity-actions">
                        <button type="button" wire:click="complete({{ $activity->id }})">{{ __('filament-chatter::chatter.actions.mark_done') }}</button>
                        <button type="button" wire:click="reschedule({{ $activity->id }}, 'today')">{{ __('filament-chatter::chatter.actions.today') }}</button>
                    </div>
                </li>
            @empty
                <li class="fc-widget-empty">{{ __('filament-chatter::chatter.activities.none') }}</li>
            @endforelse
        </ul>
    </div>
</x-filament-widgets::widget>
