@auth
    @php
        $panel = filament()->getCurrentOrDefaultPanel();
        $enabled = $panel !== null
            && in_array(\Coolsam\Chatter\Filament\Pages\MyActivities::class, $panel->getPages(), true);
    @endphp

    @if ($enabled)
        @php
            $count = \Coolsam\Chatter\Models\Activity::query()
                ->open()
                ->where('assignee_type', auth()->user()->getMorphClass())
                ->where('assignee_id', auth()->id())
                ->where('due_at', '<', now()->startOfDay())
                ->count();
        @endphp
        <a
            class="fc-activity-hook"
            href="{{ \Coolsam\Chatter\Filament\Pages\MyActivities::getUrl(panel: $panel->getId()) }}"
        >
            {{ __('filament-chatter::chatter.navigation.activities') }}
            @if ($count > 0)
                <span>{{ $count }}</span>
            @endif
        </a>
    @endif
@endauth
