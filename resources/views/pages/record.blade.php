{{--
    Chatter record page: full-bleed split under fi-main.
    Left column = Filament page chrome (header/actions) + body under maxWidth.
    Right column = ChatterPanel only, flush to the extreme right.
--}}
@php
    use Filament\Pages\Enums\SubNavigationPosition;
    use Filament\Support\Enums\Width;
    use Filament\Support\Facades\FilamentView;
    use Filament\Tables\Contracts\HasTable;
    use Filament\View\PanelsRenderHook;
    use Coolsam\Chatter\Livewire\ChatterPanel;
    use Illuminate\Contracts\Support\Htmlable;

    $chatterEnabled = $this->chatterIsEnabled();
@endphp

@if (! $chatterEnabled)
    <x-filament-panels::page>
        {{ $this->content }}
    </x-filament-panels::page>
@else
    @php
        $subNavigation = $this->getCachedSubNavigation();
        $subNavigationPosition = $this->getSubNavigationPosition();
        $bodyMaxWidth = $this->getChatterBodyMaxContentWidth();

        if (is_string($bodyMaxWidth)) {
            $bodyMaxWidth = Width::tryFrom($bodyMaxWidth) ?? $bodyMaxWidth;
        }

        $bodyWidthClass = ($bodyMaxWidth instanceof Width)
            ? "fi-width-{$bodyMaxWidth->value}"
            : $bodyMaxWidth;
    @endphp

    <div
        @class([
            'fi-page',
            'fi-height-full',
            'fc-split-page',
            'fi-page-has-sub-navigation' => $subNavigation,
            "fi-page-has-sub-navigation-{$subNavigationPosition->value}" => $subNavigation,
            ...$this->getPageClasses(),
        ])
    >
        {{ FilamentView::renderHook(PanelsRenderHook::PAGE_START, scopes: $this->getRenderHookScopes()) }}

        <div class="fc-split" style="--fc-chatter-width: 36%;">
            <div class="fc-split-main">
                <div @class(['fc-split-body', $bodyWidthClass])>
                    <div class="fi-page-header-main-ctn">
                        @if ($subNavigation)
                            <div class="fi-page-main-sub-navigation-mobile-menu-render-hook-ctn">
                                {{ FilamentView::renderHook(PanelsRenderHook::PAGE_SUB_NAVIGATION_MOBILE_MENU_BEFORE, scopes: $this->getRenderHookScopes()) }}
                            </div>

                            <x-filament-panels::page.sub-navigation.mobile-menu
                                :navigation="$subNavigation"
                            />

                            <div class="fi-page-main-sub-navigation-mobile-menu-render-hook-ctn">
                                {{ FilamentView::renderHook(PanelsRenderHook::PAGE_SUB_NAVIGATION_MOBILE_MENU_AFTER, scopes: $this->getRenderHookScopes()) }}
                            </div>
                        @endif

                        @if ($header = $this->getHeader())
                            {{ $header }}
                        @else
                            @php
                                $heading = $this->getHeading();
                                $headerActions = $this->getCachedHeaderActions();
                                $headerActionsAlignment = $this->getHeaderActionsAlignment();
                                $breadcrumbs = filament()->hasBreadcrumbs() ? $this->getBreadcrumbs() : [];
                                $subheading = $this->getSubheading();
                            @endphp

                            @if (filled($headerActions) || $breadcrumbs || filled($heading) || filled($subheading))
                                <x-filament-panels::header
                                    :actions="$headerActions"
                                    :actions-alignment="$headerActionsAlignment"
                                    :breadcrumbs="$breadcrumbs"
                                    :heading="$heading"
                                    :subheading="$subheading"
                                >
                                    @if ($heading instanceof Htmlable)
                                        <x-slot name="heading">
                                            {{ $heading }}
                                        </x-slot>
                                    @endif

                                    @if ($subheading instanceof Htmlable)
                                        <x-slot name="subheading">
                                            {{ $subheading }}
                                        </x-slot>
                                    @endif
                                </x-filament-panels::header>
                            @endif
                        @endif

                        <div class="fi-page-main">
                            @if ($subNavigation)
                                @if ($subNavigationPosition === SubNavigationPosition::Start)
                                    {{ FilamentView::renderHook(PanelsRenderHook::PAGE_SUB_NAVIGATION_START_BEFORE, scopes: $this->getRenderHookScopes()) }}

                                    <x-filament-panels::page.sub-navigation.sidebar
                                        :navigation="$subNavigation"
                                    />

                                    {{ FilamentView::renderHook(PanelsRenderHook::PAGE_SUB_NAVIGATION_START_AFTER, scopes: $this->getRenderHookScopes()) }}
                                @endif

                                @if ($subNavigationPosition === SubNavigationPosition::Top)
                                    {{ FilamentView::renderHook(PanelsRenderHook::PAGE_SUB_NAVIGATION_TOP_BEFORE, scopes: $this->getRenderHookScopes()) }}

                                    <x-filament-panels::page.sub-navigation.tabs
                                        :navigation="$subNavigation"
                                    />

                                    {{ FilamentView::renderHook(PanelsRenderHook::PAGE_SUB_NAVIGATION_TOP_AFTER, scopes: $this->getRenderHookScopes()) }}
                                @endif
                            @endif

                            <div class="fi-page-content">
                                {{ FilamentView::renderHook(PanelsRenderHook::PAGE_HEADER_WIDGETS_BEFORE, scopes: $this->getRenderHookScopes()) }}

                                {{ $this->headerWidgets }}

                                {{ FilamentView::renderHook(PanelsRenderHook::PAGE_HEADER_WIDGETS_AFTER, scopes: $this->getRenderHookScopes()) }}

                                {{ $this->content }}

                                {{ FilamentView::renderHook(PanelsRenderHook::PAGE_FOOTER_WIDGETS_BEFORE, scopes: $this->getRenderHookScopes()) }}

                                {{ $this->footerWidgets }}

                                {{ FilamentView::renderHook(PanelsRenderHook::PAGE_FOOTER_WIDGETS_AFTER, scopes: $this->getRenderHookScopes()) }}
                            </div>

                            @if ($subNavigation && $subNavigationPosition === SubNavigationPosition::End)
                                {{ FilamentView::renderHook(PanelsRenderHook::PAGE_SUB_NAVIGATION_END_BEFORE, scopes: $this->getRenderHookScopes()) }}

                                <x-filament-panels::page.sub-navigation.sidebar
                                    :navigation="$subNavigation"
                                />

                                {{ FilamentView::renderHook(PanelsRenderHook::PAGE_SUB_NAVIGATION_END_AFTER, scopes: $this->getRenderHookScopes()) }}
                            @endif
                        </div>

                        @if ($footer = $this->getFooter())
                            {{ $footer }}
                        @endif
                    </div>
                </div>
            </div>

            @include('chatter::components.resizer')

            <aside class="fc-split-chatter fc-chatter-column">
                @livewire(ChatterPanel::class, [
                    'subjectType' => $this->getRecord()->getMorphClass(),
                    'subjectId' => $this->getRecord()->getKey(),
                    'portal' => false,
                ], key('chatter-'.$this->getRecord()->getKey()))
            </aside>
        </div>

        @if (! ($this instanceof HasTable))
            <x-filament-actions::modals />
        @endif

        {{ FilamentView::renderHook(PanelsRenderHook::PAGE_END, scopes: $this->getRenderHookScopes()) }}

        @if (method_exists($this, 'hasUnsavedDataChangesAlert') && $this->hasUnsavedDataChangesAlert())
            @if (FilamentView::hasSpaMode())
                @script
                    <script>
                        setUpFilamentSpaModeUnsavedDataChangesAlert({
                            body: @js(__('filament-panels::unsaved-changes-alert.body')),
                            resolveLivewireComponentUsing: () => @this,
                            $wire,
                        })
                    </script>
                @endscript
            @else
                @script
                    <script>
                        setUpFilamentUnsavedDataChangesAlert({ $wire })
                    </script>
                @endscript
            @endif
        @endif

        @if (! app()->hasDebugModeEnabled())
            @script
                <script>
                    window.filamentErrorNotifications = @js($this->hasErrorNotifications() ? $this->getErrorNotifications() : null)
                </script>
            @endscript
        @endif

        <x-filament-panels::unsaved-action-changes-alert />
    </div>
@endif
