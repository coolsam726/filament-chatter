@php
    use Coolsam\Chatter\Services\ChatterAuthorizer;

    $starred = $message->pinned_at !== null;
    $canEdit = app(ChatterAuthorizer::class)->canEditMessage(auth()->user(), $message);
    $isExternal = $message->kind === 'email'
        || (
            $message->kind === 'comment'
            && ! (bool) ($message->subtype?->internal)
            && filled($message->to_recipients)
        );
@endphp
<button
    type="button"
    class="fc-msg-more"
    x-on:click.stop="actionsOpen = ! actionsOpen"
    :aria-expanded="actionsOpen ? 'true' : 'false'"
    aria-label="{{ __('filament-chatter::chatter.actions.message_actions') }}"
>
    <svg class="fc-icon" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
        <circle cx="5" cy="12" r="1.5" fill="currentColor" stroke="none"></circle>
        <circle cx="12" cy="12" r="1.5" fill="currentColor" stroke="none"></circle>
        <circle cx="19" cy="12" r="1.5" fill="currentColor" stroke="none"></circle>
    </svg>
</button>
<div
    class="fc-msg-actions fc-message-actions"
    role="toolbar"
    aria-label="{{ __('filament-chatter::chatter.actions.message_actions') }}"
    x-on:click.outside="actionsOpen = false"
>
    {{-- TangoDev EmojiPickerAction is form-field-only; reuse its Alpine/JS popup on this trigger. --}}
    <div
        class="fc-emoji-picker"
        x-load-js="[@js(\Filament\Support\Facades\FilamentAsset::getScriptSrc('filament-emoji-picker-scripts', package: 'tangodev-it/filament-emoji-picker'))]"
        x-data="{
            open: false,
            toggle() {
                this.open = ! this.open;
            },
            pick(emoji) {
                if (! emoji) {
                    return;
                }

                this.open = false;
                $wire.toggleReaction({{ $message->id }}, emoji);
            },
        }"
        x-init="$watch('open', () => $dispatch('emoji-picker-toggle', { element: $el, data: $data }))"
    >
        <button
            type="button"
            class="fc-msg-action emoji-picker-button"
            x-on:click.stop="actionsOpen = true; toggle()"
            aria-label="{{ __('filament-chatter::chatter.actions.react') }}"
            title="{{ __('filament-chatter::chatter.actions.react') }}"
            :aria-expanded="open ? 'true' : 'false'"
        >
            @svg('heroicon-o-face-smile', 'fc-icon', ['width' => 15, 'height' => 15, 'aria-hidden' => 'true', 'data-fc-icon' => 'heroicon-o-face-smile'])
        </button>

        <div
            class="emoji-picker-popup"
            style="z-index: 1000"
            data-popup-placement="bottom-end"
            data-popup-offset-x="0"
            data-popup-offset-y="8"
            x-cloak
            x-show="open"
            x-on:click.outside="open = false"
            x-on:emoji-click="pick($event.detail.unicode)"
        ></div>
    </div>
    <button
        type="button"
        @class(['fc-msg-action', 'is-starred' => $starred])
        wire:click="togglePin({{ $message->id }})"
        aria-label="{{ $starred ? __('filament-chatter::chatter.actions.unstar') : __('filament-chatter::chatter.actions.star') }}"
        title="{{ $starred ? __('filament-chatter::chatter.actions.unstar') : __('filament-chatter::chatter.actions.star') }}"
    >
        @if ($starred)
            @svg('heroicon-s-star', 'fc-icon', ['width' => 15, 'height' => 15, 'aria-hidden' => 'true', 'data-fc-icon' => 'heroicon-s-star'])
        @else
            @svg('heroicon-o-star', 'fc-icon', ['width' => 15, 'height' => 15, 'aria-hidden' => 'true', 'data-fc-icon' => 'heroicon-o-star'])
        @endif
    </button>
    @if ($isExternal)
        <button
            type="button"
            class="fc-msg-action"
            wire:click="reply({{ $message->id }})"
            aria-label="{{ __('filament-chatter::chatter.actions.reply') }}"
            title="{{ __('filament-chatter::chatter.actions.reply') }}"
        >
            @svg('heroicon-o-arrow-uturn-left', 'fc-icon', ['width' => 15, 'height' => 15, 'aria-hidden' => 'true', 'data-fc-icon' => 'heroicon-o-arrow-uturn-left'])
        </button>
        <button
            type="button"
            class="fc-msg-action"
            wire:click="forward({{ $message->id }})"
            aria-label="{{ __('filament-chatter::chatter.actions.forward') }}"
            title="{{ __('filament-chatter::chatter.actions.forward') }}"
        >
            @svg('heroicon-o-arrow-uturn-right', 'fc-icon', ['width' => 15, 'height' => 15, 'aria-hidden' => 'true', 'data-fc-icon' => 'heroicon-o-arrow-uturn-right'])
        </button>
    @endif
    @if ($canEdit)
        <button
            type="button"
            class="fc-msg-action"
            wire:click="openEditMessage({{ $message->id }})"
            aria-label="{{ __('filament-chatter::chatter.actions.edit') }}"
            title="{{ __('filament-chatter::chatter.actions.edit') }}"
        >
            @svg('heroicon-o-pencil-square', 'fc-icon', ['width' => 15, 'height' => 15, 'aria-hidden' => 'true', 'data-fc-icon' => 'heroicon-o-pencil-square'])
        </button>
    @endif
    <button
        type="button"
        class="fc-msg-action"
        wire:click="copyMessageLink({{ $message->id }})"
        aria-label="{{ __('filament-chatter::chatter.actions.copy_link') }}"
        title="{{ __('filament-chatter::chatter.actions.copy_link') }}"
    >
        @svg('heroicon-o-link', 'fc-icon', ['width' => 15, 'height' => 15, 'aria-hidden' => 'true', 'data-fc-icon' => 'heroicon-o-link'])
    </button>
</div>
