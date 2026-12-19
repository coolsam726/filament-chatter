<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Resources\Pages;

use Coolsam\Chatter\Chatter\Chatter;
use Coolsam\Chatter\Chatter\ChatterRegistry;
use Coolsam\Chatter\Chatter\ChatterThread;
use Coolsam\Chatter\Resources\Concerns\HasChatter;
use Coolsam\Chatter\Services\ChatterService;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\On;

trait HasChatterPanel
{
    public string $sidePaneMode = 'activity';

    public function content(Schema $schema): Schema
    {
        return $this->chatterLayout($schema);
    }

    /**
     * Record body only. The Odoo-style split (header/actions + body | chatter)
     * lives in chatter::pages.record so maxWidth never wraps the chatter.
     */
    public function chatterLayout(Schema $schema): Schema
    {
        return $schema->components($this->chatterRecordColumn());
    }

    public function defaultForm(Schema $schema): Schema
    {
        $schema = parent::defaultForm($schema);

        // Resource forms default to two columns, and a section spans one of them.
        // Next to chatter that leaves the record card at half of the left pane.
        // One column lets the card fill that pane; nested columns() on a section
        // still lay out its fields.
        if ($this->chatterIsEnabled()) {
            $schema->columns(['default' => 1, 'lg' => 1]);
        }

        return $schema;
    }

    public function defaultInfolist(Schema $schema): Schema
    {
        // parent:: skips this trait; get_parent_class($this) re-entered it and OOMed.
        // EditRecord has no defaultInfolist — keep the callable guard for that host.
        if (is_callable([parent::class, 'defaultInfolist'])) {
            $schema = parent::defaultInfolist($schema);
        }

        if ($this->chatterIsEnabled()) {
            $schema->columns(['default' => 1, 'lg' => 1]);
        }

        return $schema;
    }

    /**
     * Full-bleed fi-main so the split can pin chatter to the extreme right.
     * Body maxWidth is applied inside .fc-split-body instead.
     */
    public function getMaxContentWidth(): Width|string|null
    {
        if ($this->chatterIsEnabled()) {
            return Width::Full;
        }

        return $this->maxContentWidth;
    }

    /**
     * Max width for the main (left) column only — page header, actions, form.
     */
    public function getChatterBodyMaxContentWidth(): Width|string
    {
        return $this->maxContentWidth
            ?? Filament::getMaxContentWidth()
            ?? Width::SevenExtraLarge;
    }

    /**
     * @return array<int, mixed>
     */
    protected function chatterRecordColumn(): array
    {
        // EditRecord and ViewRecord share this trait but expose different content
        // helpers. Probe at runtime so either host page stays valid.
        if (method_exists($this, 'hasCombinedRelationManagerTabsWithContent') && $this->hasCombinedRelationManagerTabsWithContent()) {
            return [$this->getRelationManagersContentComponent()];
        }

        $primary = method_exists($this, 'hasInfolist') && $this->hasInfolist()
            ? $this->getInfolistContentComponent()
            : $this->getFormContentComponent();

        $components = [$primary];

        if (method_exists($this, 'getRelationManagersContentComponent')) {
            $components[] = $this->getRelationManagersContentComponent();
        }

        return $components;
    }

    /**
     * @return array<string>
     */
    public function getPageClasses(): array
    {
        return [
            ...parent::getPageClasses(),
            ...($this->chatterIsEnabled() ? ['fc-split-page'] : []),
        ];
    }

    /**
     * @return array<int, Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            ...parent::getHeaderActions(),
            ...$this->chatterPlanActions(),
        ];
    }

    /**
     * @return array<int, Action>
     */
    protected function chatterPlanActions(): array
    {
        $configuration = $this->chatterConfiguration();

        if ($configuration === null) {
            return [];
        }

        app(ChatterService::class)->syncPlans($this->getRecord());

        $actions = [];

        foreach (array_keys($configuration->activityPlans) as $key) {
            $actions[] = Action::make('chatterPlan'.$key)
                ->label(__('filament-chatter::chatter.actions.launch_plan', ['plan' => str_replace('_', ' ', $key)]))
                ->action(function () use ($key): void {
                    app(ChatterThread::class, ['record' => $this->getRecord()])->launchPlan($key);
                    $this->dispatch('chatter-updated', reason: 'post');
                });
        }

        return $actions;
    }

    #[On('chatter-updated')]
    public function refreshRecordFromChatter(string $reason = 'post'): void
    {
        $configuration = $this->chatterConfiguration();

        if ($configuration === null) {
            return;
        }

        $shouldRefresh = match ($reason) {
            'attachment' => $configuration->reloadOnAttachment,
            'follower' => $configuration->reloadOnFollower,
            default => $configuration->reloadOnPost,
        };

        if (! $shouldRefresh) {
            return;
        }

        $this->record = $this->getRecord()->refresh();

        if (method_exists($this, 'fillForm')) {
            $this->fillForm();
        }
    }

    public function chatterIsEnabled(): bool
    {
        $resource = static::getResource();

        return in_array(HasChatter::class, class_uses_recursive($resource), true);
    }

    /**
     * Host-provided pane content, such as a document preview.
     * Chatter does not interpret the view; the page supplies it.
     */
    public function sidePanePreview(): View|string|null
    {
        return null;
    }

    public function hasSidePanePreview(): bool
    {
        return $this->chatterIsEnabled() && $this->sidePanePreview() !== null;
    }

    public function sidePaneShowsPreview(): bool
    {
        return $this->hasSidePanePreview() && $this->sidePaneMode === 'preview';
    }

    public function showSidePanePreview(): void
    {
        if (! $this->hasSidePanePreview()) {
            return;
        }

        $this->sidePaneMode = 'preview';
    }

    public function showSidePaneActivity(): void
    {
        $this->sidePaneMode = 'activity';
    }

    public function sidePanePreviewHtml(): string
    {
        $preview = $this->sidePanePreview();

        if ($preview instanceof View) {
            return $preview->render();
        }

        return is_string($preview) ? $preview : '';
    }

    protected function chatterConfiguration(): ?Chatter
    {
        if (! $this->chatterIsEnabled()) {
            return null;
        }

        return ChatterRegistry::get($this->getRecord()) ?? static::getResource()::getChatterConfiguration();
    }
}
