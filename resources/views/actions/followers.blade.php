@php
    /** @var \Illuminate\Support\Collection<int, \Coolsam\Chatter\Models\Follower> $followerRows */
    /** @var \Illuminate\Support\Collection<int, \Coolsam\Chatter\Models\Subtype> $subtypes */
    /** @var bool $canManage */
@endphp

<section class="fc-followers-action">
    @forelse ($followerRows as $follower)
        <div class="fc-followers-action-row">
            <span>{{ $follower->actor ? \Coolsam\Chatter\Support\ActorRef::name($follower->actor) : __('filament-chatter::chatter.followers.unknown') }}</span>
            @if ($canManage)
                <button type="button" wire:click="removeFollowerById({{ $follower->id }})">{{ __('filament-chatter::chatter.followers.remove') }}</button>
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
            @endif
        </div>
    @empty
        <p>{{ __('filament-chatter::chatter.followers.no_followers_yet') }}</p>
    @endforelse
</section>
