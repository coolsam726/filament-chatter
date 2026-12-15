@auth
    @php
        $count = \Coolsam\Chatter\Models\Activity::query()
            ->open()
            ->where('assignee_type', auth()->user()->getMorphClass())
            ->where('assignee_id', auth()->id())
            ->where('due_at', '<', now()->startOfDay())
            ->count();
    @endphp
    <a class="fc-activity-hook" href="{{ \Coolsam\Chatter\Filament\Pages\MyActivities::getUrl() }}">
        {{ __('filament-chatter::chatter.navigation.activities') }}
        @if ($count > 0)
            <span>{{ $count }}</span>
        @endif
    </a>
@endauth
