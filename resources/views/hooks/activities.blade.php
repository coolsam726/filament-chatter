@auth
    @php
        $count = \FilamentChatter\Models\Activity::query()
            ->open()
            ->where('assignee_type', auth()->user()->getMorphClass())
            ->where('assignee_id', auth()->id())
            ->where('due_at', '<', now()->startOfDay())
            ->count();
    @endphp
    <a class="fc-activity-hook" href="{{ \FilamentChatter\Filament\Pages\MyActivities::getUrl() }}">
        {{ __('filament-chatter::chatter.activities') }}
        @if ($count > 0)
            <span>{{ $count }}</span>
        @endif
    </a>
@endauth
