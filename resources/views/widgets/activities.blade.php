<x-filament-widgets::widget>
    <h2>{{ __('filament-chatter::chatter.my_activities') }}</h2>
    <h3>{{ __('filament-chatter::chatter.overdue') }}</h3>
    <ul>
        @foreach ($late as $activity)
            <li>{{ $activity->summary }}</li>
        @endforeach
    </ul>
    <h3>{{ __('filament-chatter::chatter.today') }}</h3>
    <ul>
        @foreach ($today as $activity)
            <li>{{ $activity->summary }}</li>
        @endforeach
    </ul>
    <h3>{{ __('filament-chatter::chatter.planned') }}</h3>
    <ul>
        @foreach ($future as $activity)
            <li>{{ $activity->summary }}</li>
        @endforeach
    </ul>
</x-filament-widgets::widget>
