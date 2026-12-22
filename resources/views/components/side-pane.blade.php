{{--
    Right column of a chatter record page.
    Activity stays mounted so a host preview can hide it without dropping the thread.
--}}
@php
    use Coolsam\Chatter\Livewire\ChatterPanel;

    $showsPreview = $this->sidePaneShowsPreview();
@endphp

<aside class="fc-split-chatter fc-chatter-column">
    @if ($this->hasSidePanePreview())
        <div class="fc-side-pane-modes" role="tablist" aria-label="{{ __('filament-chatter::chatter.panel.modes') }}">
            <button
                type="button"
                role="tab"
                class="fc-side-pane-mode {{ $showsPreview ? '' : 'is-active' }}"
                aria-selected="{{ $showsPreview ? 'false' : 'true' }}"
                wire:click="showSidePaneActivity"
            >
                {{ __('filament-chatter::chatter.panel.activity') }}
            </button>
            <button
                type="button"
                role="tab"
                class="fc-side-pane-mode {{ $showsPreview ? 'is-active' : '' }}"
                aria-selected="{{ $showsPreview ? 'true' : 'false' }}"
                wire:click="showSidePanePreview"
            >
                {{ __('filament-chatter::chatter.panel.preview') }}
            </button>
        </div>
    @endif

    <div
        class="fc-side-pane-activity {{ $showsPreview ? 'is-hidden' : '' }}"
        @if ($showsPreview) hidden @endif
    >
        @livewire(ChatterPanel::class, [
            'subjectType' => $this->getRecord()->getMorphClass(),
            'subjectId' => $this->getRecord()->getKey(),
            'portal' => false,
        ], key('chatter-'.$this->getRecord()->getKey()))
    </div>

    @if ($this->hasSidePanePreview())
        <div
            class="fc-side-pane-preview {{ $showsPreview ? '' : 'is-hidden' }}"
            @if (! $showsPreview) hidden @endif
        >
            {!! $this->sidePanePreviewHtml() !!}
        </div>
    @endif
</aside>
