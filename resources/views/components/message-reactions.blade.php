@php
    $reactionGroups = collect($message->reactions->groupBy('emoji'));
@endphp
@if ($reactionGroups->isNotEmpty())
    <div class="fc-msg-reactions">
        @foreach ($reactionGroups as $emoji => $rows)
            <button
                type="button"
                class="fc-msg-reaction"
                wire:click="toggleReaction({{ $message->id }}, @js($emoji))"
                aria-label="{{ $emoji }} ({{ $rows->count() }})"
            >{{ $emoji }} {{ $rows->count() }}</button>
        @endforeach
    </div>
@endif
