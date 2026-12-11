<?php

declare(strict_types=1);

namespace FilamentChatter\Resources\Pages;

use Filament\Actions\Action;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Livewire;
use Filament\Schemas\Schema;
use FilamentChatter\Chatter\Chatter;
use FilamentChatter\Chatter\ChatterRegistry;
use FilamentChatter\Livewire\ChatterPanel;
use FilamentChatter\Resources\Concerns\HasChatter;
use FilamentChatter\Services\ChatterService;
use Livewire\Attributes\On;

trait HasChatterPanel
{
    public function content(Schema $schema): Schema
    {
        return $this->chatterLayout($schema);
    }

    public function chatterLayout(Schema $schema): Schema
    {
        $recordColumn = $this->chatterRecordColumn();

        if (! $this->chatterIsEnabled()) {
            return $schema->components($recordColumn);
        }

        return $schema
            ->columns(1)
            ->extraAttributes(['style' => 'width: 100%; max-width: 100%;'], merge: true)
            ->components([
                Grid::make(['default' => 1, 'lg' => 12])
                    ->columnSpanFull()
                    ->extraAttributes([
                        'class' => 'fc-record-grid',
                        'style' => 'width: 100%; max-width: 100%;',
                    ], merge: true)
                    ->schema([
                        Group::make($recordColumn)
                            ->columnSpan(['default' => 'full', 'lg' => 8])
                            ->extraAttributes(['style' => 'width: 100%; max-width: 100%;'], merge: true),
                        Livewire::make(ChatterPanel::class)
                            ->data(fn (): array => [
                                'subjectType' => $this->getRecord()->getMorphClass(),
                                'subjectId' => $this->getRecord()->getKey(),
                                'portal' => false,
                            ])
                            ->key('chatter-'.$this->getRecord()->getKey())
                            ->columnSpan(['default' => 'full', 'lg' => 4])
                            ->extraAttributes([
                                'class' => 'fc-chatter-column',
                                'style' => 'width: 100%; max-width: 100%;',
                            ], merge: true),
                    ]),
            ]);
    }

    public function defaultForm(Schema $schema): Schema
    {
        $schema = parent::defaultForm($schema);

        // Resource forms default to two columns, and a section spans one of them.
        // Next to chatter that leaves the record card at half of the 8-column
        // stack. One column lets the card fill that stack; nested columns()
        // on a section still lay out its fields.
        if ($this->chatterIsEnabled()) {
            $schema->columns(['default' => 1, 'lg' => 1]);
        }

        return $schema;
    }

    public function defaultInfolist(Schema $schema): Schema
    {
        if (method_exists(get_parent_class($this) ?: '', 'defaultInfolist')) {
            $schema = parent::defaultInfolist($schema);
        }

        if ($this->chatterIsEnabled()) {
            $schema->columns(['default' => 1, 'lg' => 1]);
        }

        return $schema;
    }

    /**
     * @return array<int, mixed>
     */
    protected function chatterRecordColumn(): array
    {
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
                ->label('Launch '.str_replace('_', ' ', $key))
                ->action(function () use ($key): void {
                    $this->getRecord()->chatter()->launchPlan($key);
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

    protected function chatterIsEnabled(): bool
    {
        $resource = static::getResource();

        return in_array(HasChatter::class, class_uses_recursive($resource), true);
    }

    protected function chatterConfiguration(): ?Chatter
    {
        if (! $this->chatterIsEnabled()) {
            return null;
        }

        return ChatterRegistry::get($this->getRecord()) ?? static::getResource()::getChatterConfiguration();
    }
}
