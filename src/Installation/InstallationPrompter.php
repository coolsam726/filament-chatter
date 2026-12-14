<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Installation;

use Illuminate\Support\Str;
use Laravel\Prompts\FormBuilder;

use function Laravel\Prompts\confirm;
use function Laravel\Prompts\form;
use function Laravel\Prompts\intro;
use function Laravel\Prompts\multiselect;
use function Laravel\Prompts\note;
use function Laravel\Prompts\number;
use function Laravel\Prompts\select;
use function Laravel\Prompts\text;

/**
 * Interactive Laravel Prompts wizard. Installer behaviour is covered by
 * InstallationTest (InstallationRequest + Installer) and InstallCommand.
 *
 * @codeCoverageIgnore
 */
class InstallationPrompter
{
    public function __construct(private ApplicationScanner $scanner) {}

    /**
     * Short path for existing apps: publish, migrate, register panels.
     */
    public function askQuick(bool $migrate = true, bool $registerPanels = true): ?InstallationRequest
    {
        intro('Filament Chatter');
        note("Publish assets, run migrations, and register the plugin.\nUse --advanced for config, models, and resources.\nPress Ctrl+U to go back one question.");

        $panels = $registerPanels ? $this->scanner->panels() : [];

        $wizard = form()
            ->confirm(
                label: 'Publish config/chatter.php?',
                default: true,
                name: 'publishConfig',
            );

        if (is_file($this->scanner->configPath())) {
            $wizard->addIf(
                fn (array $answers): bool => (bool) $answers['publishConfig'],
                fn (): bool => confirm('Replace the existing config file?', false),
                name: 'overwriteConfig',
            );
        }

        $wizard
            ->confirm('Publish the migrations?', true, name: 'publishMigrations')
            ->confirm('Run the migrations now?', $migrate, name: 'migrate');

        if ($registerPanels) {
            $this->askPanels($wizard, $panels);
        }

        $wizard->confirm(
            label: 'Advanced setup (mail, models, resources)?',
            default: false,
            hint: 'Skip this on an existing app unless you want the installer to wire models and resources.',
            name: 'advanced',
        );

        $answers = $wizard->submit();
        $request = $this->requestFrom($answers, $panels);

        if (! $registerPanels) {
            $request->panels = [];
        }

        if ((bool) ($answers['advanced'] ?? false)) {
            $this->askAdvanced($request, $panels);
        }

        note($this->preview($request, $panels));

        if (! confirm('Apply these changes?', true)) {
            return null;
        }

        return $request;
    }

    public function ask(): ?InstallationRequest
    {
        intro('Filament Chatter');
        note("Publish the config, run the migrations, and wire the plugin into your app.\nPress Ctrl+U to go back one question.");

        $panels = $this->scanner->panels();
        $answers = $this->questions($panels)->submit();
        $request = $this->requestFrom($answers, $panels);

        $this->askMentionables($request, $answers['mentionables'] ?? []);
        $this->askResources($request, $answers['resourceChoices'] ?? []);

        note($this->preview($request, $panels));

        if (! confirm('Apply these changes?', true)) {
            return null;
        }

        return $request;
    }

    /**
     * @param  array<string, string>  $panels
     */
    private function askAdvanced(InstallationRequest $request, array $panels): void
    {
        $models = $this->scanner->models();

        $answers = form()
            ->confirm(
                label: 'Configure the system author, mail, and rate limits?',
                default: false,
                name: 'configure',
            )
            ->addIf(
                fn (array $a): bool => (bool) $a['configure'],
                fn (): string => text(
                    label: 'Name shown on automatic messages',
                    default: (string) config('chatter.system_author', 'System'),
                    required: true,
                ),
                name: 'systemAuthor',
            )
            ->addIf(
                fn (array $a): bool => (bool) $a['configure'],
                fn (): string => text(
                    label: 'Mail domain for reply addresses',
                    placeholder: 'acme.com',
                    hint: 'Leave blank to skip.',
                ),
                name: 'mailDomain',
            )
            ->addIf(
                fn (array $a): bool => (bool) $a['configure'],
                fn (): string => select(
                    label: 'Inbound email webhook',
                    options: [
                        'generate' => 'Generate a token and store it in .env',
                        'paste' => 'I already have a token',
                        'skip' => 'Skip inbound email for now',
                    ],
                    default: 'skip',
                ),
                name: 'inbound',
            )
            ->addIf(
                fn (array $a): bool => ($a['inbound'] ?? null) === 'paste',
                fn (): string => text(label: 'Inbound token', required: true),
                name: 'inboundToken',
            )
            ->addIf(
                fn (array $a): bool => (bool) $a['configure'],
                fn (): int|string => number(
                    label: 'How many posts can one person make per minute?',
                    default: (string) config('chatter.rate_limit', 30),
                    min: 1,
                ),
                name: 'rateLimit',
            )
            ->addIf(
                fn (array $a): bool => (bool) $a['configure'],
                fn (): string => select(
                    label: 'How should mail notifications be sent?',
                    options: [
                        'immediate' => 'Send small batches during the request',
                        'queue' => 'Always queue them',
                    ],
                    default: 'immediate',
                ),
                name: 'delivery',
            )
            ->addIf(
                fn (array $a): bool => ($a['delivery'] ?? null) === 'immediate',
                fn (): int|string => number(
                    label: 'Queue mail once a message has this many recipients',
                    default: (string) config('chatter.immediate_threshold', 50),
                    min: 1,
                ),
                name: 'threshold',
            )
            ->submit();

        $this->applyConfigureAnswers($request, $answers);

        if ($panels !== [] && $request->panels !== []) {
            $this->askAdvancedMentionables($request, $models);
        }

        $this->askAdvancedModels($request, $models);
        $this->askAdvancedResources($request);
    }

    /**
     * @param  array<string, string>  $models
     */
    private function askAdvancedMentionables(InstallationRequest $request, array $models): void
    {
        if ($models === []) {
            return;
        }

        $options = [];

        foreach ($models as $class) {
            $options[$class] = $class;
        }

        $selected = multiselect(
            label: 'Which other models can be @mentioned?',
            options: $options,
            scroll: 8,
            hint: 'The signed-in user is already mentionable as @user.',
        );

        $external = select(
            label: 'Which model is the external contact?',
            options: ['none' => 'No external contact', ...$options],
            default: 'none',
            scroll: 8,
        );

        if ($external !== 'none') {
            $request->externalContact = $external;
            $request->externalContactEmail = text('Email column', default: 'email', required: true);
            $request->externalContactName = text('Name column', default: 'name', required: true);
        }

        $this->askMentionables($request, $selected);
    }

    /**
     * @param  array<string, string>  $models
     */
    private function askAdvancedModels(InstallationRequest $request, array $models): void
    {
        if ($models === []) {
            note('No classes were found in app/Models. You can add the InteractsWithChatter trait yourself.');

            return;
        }

        if (! confirm('Add chatter tracking to Eloquent models?', false)) {
            return;
        }

        $modelFiles = [];

        foreach ($models as $path => $class) {
            $modelFiles[$path] = $class;
        }

        $request->models = multiselect(
            label: 'Which models should record chatter?',
            options: $modelFiles,
            scroll: 8,
            required: 'Choose a model.',
        );
    }

    private function askAdvancedResources(InstallationRequest $request): void
    {
        $resources = $this->scanner->resources();

        if ($resources === []) {
            note('No Filament resources were found.');

            return;
        }

        if (! confirm('Set up resources that should show the chatter panel?', false)) {
            return;
        }

        $options = [];

        foreach ($resources as $path => $class) {
            $model = $this->scanner->modelForResource($path);
            $options[$path] = class_basename($class).($model !== null ? ' ('.class_basename($model).')' : '');
        }

        $selected = multiselect(
            label: 'Which resources?',
            options: $options,
            scroll: 8,
            required: 'Choose a resource.',
        );

        $this->askResources($request, $selected);
    }

    /**
     * @param  array<string, string>  $panels
     */
    private function questions(array $panels): FormBuilder
    {
        $models = $this->scanner->models();
        $resources = $this->scanner->resources();

        $wizard = form()
            ->confirm(
                label: 'Publish config/chatter.php?',
                default: true,
                hint: 'The published file holds the system author, rate limit, and queue threshold.',
                name: 'publishConfig',
            );

        if (is_file($this->scanner->configPath())) {
            $wizard->addIf(
                fn (array $answers): bool => (bool) $answers['publishConfig'],
                fn (): bool => confirm('Replace the existing config file?', false),
                name: 'overwriteConfig',
            );
        }

        $wizard
            ->confirm('Publish the migrations?', true, name: 'publishMigrations')
            ->confirm('Run the migrations now?', true, name: 'migrate')
            ->confirm(
                label: 'Configure the system author, mail, and rate limits?',
                default: false,
                name: 'configure',
            )
            ->addIf(
                fn (array $answers): bool => (bool) $answers['configure'],
                fn (): string => text(
                    label: 'Name shown on automatic messages',
                    default: (string) config('chatter.system_author', 'System'),
                    required: true,
                    hint: 'Tracked changes and other system lines use this name.',
                ),
                name: 'systemAuthor',
            )
            ->addIf(
                fn (array $answers): bool => (bool) $answers['configure'],
                fn (): string => text(
                    label: 'Mail domain for reply addresses',
                    placeholder: 'acme.com',
                    hint: 'Leave blank to skip. Replies look like record-id@this-domain.',
                ),
                name: 'mailDomain',
            )
            ->addIf(
                fn (array $answers): bool => (bool) $answers['configure'],
                fn (): string => select(
                    label: 'Inbound email webhook',
                    options: [
                        'generate' => 'Generate a token and store it in .env',
                        'paste' => 'I already have a token',
                        'skip' => 'Skip inbound email for now',
                    ],
                    default: 'skip',
                    hint: 'The token is sent as the X-Chatter-Token header.',
                ),
                name: 'inbound',
            )
            ->addIf(
                fn (array $answers): bool => ($answers['inbound'] ?? null) === 'paste',
                fn (): string => text(
                    label: 'Inbound token',
                    required: true,
                    hint: 'Stored as CHATTER_INBOUND_TOKEN.',
                ),
                name: 'inboundToken',
            )
            ->addIf(
                fn (array $answers): bool => (bool) $answers['configure'],
                fn (): int|string => number(
                    label: 'How many posts can one person make per minute?',
                    default: (string) config('chatter.rate_limit', 30),
                    min: 1,
                    hint: 'System tracking is not limited.',
                ),
                name: 'rateLimit',
            )
            ->addIf(
                fn (array $answers): bool => (bool) $answers['configure'],
                fn (): string => select(
                    label: 'How should mail notifications be sent?',
                    options: [
                        'immediate' => 'Send small batches during the request',
                        'queue' => 'Always queue them',
                    ],
                    default: 'immediate',
                ),
                name: 'delivery',
            )
            ->addIf(
                fn (array $answers): bool => ($answers['delivery'] ?? null) === 'immediate',
                fn (): int|string => number(
                    label: 'Queue mail once a message has this many recipients',
                    default: (string) config('chatter.immediate_threshold', 50),
                    min: 1,
                ),
                name: 'threshold',
            );

        $this->askPanels($wizard, $panels);
        $this->askModels($wizard, $models, $panels);
        $this->askResourceSelection($wizard, $resources);

        return $wizard;
    }

    /**
     * @param  array<string, string>  $panels
     */
    private function askPanels(FormBuilder $wizard, array $panels): void
    {
        if ($panels === []) {
            $wizard->note('No panel providers were found. The summary will include the plugin line to paste.');

            return;
        }

        $registering = fn (array $answers): bool => (bool) ($answers['registerPanel'] ?? $answers['registerPanels'] ?? false);

        if (count($panels) === 1) {
            $class = array_values($panels)[0];
            $wizard->confirm(
                label: 'Register Chatter on '.class_basename($class).'?',
                default: true,
                hint: $class,
                name: 'registerPanel',
            );
        } else {
            $options = [];

            foreach ($panels as $path => $class) {
                $options[$path] = class_basename($class);
            }

            $wizard
                ->confirm('Register Chatter on your panels?', true, name: 'registerPanels')
                ->addIf(
                    fn (array $answers): bool => (bool) $answers['registerPanels'],
                    fn (): array => multiselect(
                        label: 'Which panels?',
                        options: $options,
                        default: array_keys($options),
                        scroll: 8,
                        required: 'Choose a panel.',
                    ),
                    name: 'panelChoices',
                );
        }

        $wizard->addIf(
            $registering,
            fn (): bool => confirm(
                label: 'Show chatter settings in the panel navigation?',
                default: true,
                hint: 'Activity types, templates, canned responses, aliases, and the blacklist.',
            ),
            name: 'settingsNavigation',
        );
    }

    /**
     * @param  array<string, string>  $models
     * @param  array<string, string>  $panels
     */
    private function askModels(FormBuilder $wizard, array $models, array $panels): void
    {
        if ($models === []) {
            $wizard->note('No classes were found in app/Models. You can add the InteractsWithChatter trait yourself.');

            return;
        }

        $options = [];

        foreach ($models as $class) {
            $options[$class] = $class;
        }

        if ($panels !== []) {
            $wizard
                ->addIf(
                    fn (array $answers): bool => (bool) ($answers['registerPanel'] ?? $answers['registerPanels'] ?? false),
                    fn (): array => multiselect(
                        label: 'Which other models can be @mentioned?',
                        options: $options,
                        scroll: 8,
                        hint: 'The signed-in user is already mentionable as @user.',
                    ),
                    name: 'mentionables',
                )
                ->addIf(
                    fn (array $answers): bool => (bool) ($answers['registerPanel'] ?? $answers['registerPanels'] ?? false),
                    fn (): string => select(
                        label: 'Which model is the external contact?',
                        options: ['none' => 'No external contact', ...$options],
                        default: 'none',
                        scroll: 8,
                        hint: 'Inbound mail from an unknown address can create or match this contact.',
                    ),
                    name: 'externalContact',
                )
                ->addIf(
                    fn (array $answers): bool => ($answers['externalContact'] ?? 'none') !== 'none',
                    fn (): string => text('Email column', default: 'email', required: true),
                    name: 'externalEmail',
                )
                ->addIf(
                    fn (array $answers): bool => ($answers['externalContact'] ?? 'none') !== 'none',
                    fn (): string => text('Name column', default: 'name', required: true),
                    name: 'externalName',
                );
        }

        $modelFiles = [];

        foreach ($models as $path => $class) {
            $modelFiles[$path] = $class;
        }

        $wizard
            ->confirm(
                label: 'Add chatter tracking to Eloquent models?',
                default: false,
                hint: 'Adds the InteractsWithChatter trait so creates and field changes are recorded.',
                name: 'trackModels',
            )
            ->addIf(
                fn (array $answers): bool => (bool) $answers['trackModels'],
                fn (): array => multiselect(
                    label: 'Which models should record chatter?',
                    options: $modelFiles,
                    scroll: 8,
                    required: 'Choose a model.',
                ),
                name: 'models',
            );
    }

    /**
     * @param  array<string, string>  $resources
     */
    private function askResourceSelection(FormBuilder $wizard, array $resources): void
    {
        if ($resources === []) {
            $wizard->note('No Filament resources were found.');

            return;
        }

        $options = [];

        foreach ($resources as $path => $class) {
            $model = $this->scanner->modelForResource($path);
            $options[$path] = class_basename($class).($model !== null ? ' ('.class_basename($model).')' : '');
        }

        $wizard
            ->confirm(
                label: 'Set up resources that should show the chatter panel?',
                default: false,
                name: 'setupResources',
            )
            ->addIf(
                fn (array $answers): bool => (bool) $answers['setupResources'],
                fn (): array => multiselect(
                    label: 'Which resources?',
                    options: $options,
                    scroll: 8,
                    required: 'Choose a resource.',
                ),
                name: 'resourceChoices',
            );
    }

    /**
     * @param  array<string, string>  $panels
     * @param  array<mixed>  $answers
     */
    private function requestFrom(array $answers, array $panels): InstallationRequest
    {
        $request = new InstallationRequest;
        $request->publishConfig = (bool) ($answers['publishConfig'] ?? false);
        $request->overwriteConfig = (bool) ($answers['overwriteConfig'] ?? false);
        $request->publishMigrations = (bool) ($answers['publishMigrations'] ?? false);
        $request->migrate = (bool) ($answers['migrate'] ?? false);

        $this->applyConfigureAnswers($request, $answers);

        $request->panels = $this->chosenPanels($answers, $panels);
        $request->settingsNavigation = (bool) ($answers['settingsNavigation'] ?? true);

        $external = $answers['externalContact'] ?? 'none';
        $request->externalContact = is_string($external) && $external !== 'none' ? $external : null;
        $request->externalContactEmail = trim((string) ($answers['externalEmail'] ?? 'email')) ?: 'email';
        $request->externalContactName = trim((string) ($answers['externalName'] ?? 'name')) ?: 'name';
        $request->models = array_values(is_array($answers['models'] ?? null) ? $answers['models'] : []);

        return $request;
    }

    /**
     * @param  array<mixed>  $answers
     */
    private function applyConfigureAnswers(InstallationRequest $request, array $answers): void
    {
        $request->writeConfigValues = (bool) ($answers['configure'] ?? false);

        if (! $request->writeConfigValues) {
            return;
        }

        $request->systemAuthor = trim((string) ($answers['systemAuthor'] ?? 'System'));
        $domain = trim((string) ($answers['mailDomain'] ?? ''));
        $request->mailDomain = $domain !== '' ? $domain : null;
        $inbound = (string) ($answers['inbound'] ?? 'skip');

        if ($inbound === 'generate') {
            $request->inboundToken = Str::random(40);
            $request->writeInboundToken = true;
        } elseif ($inbound === 'paste') {
            $request->inboundToken = trim((string) ($answers['inboundToken'] ?? ''));
            $request->writeInboundToken = $request->inboundToken !== '';
        }

        $request->rateLimit = (int) ($answers['rateLimit'] ?? 30);
        $request->forceQueue = ($answers['delivery'] ?? 'immediate') === 'queue';
        $request->immediateThreshold = (int) ($answers['threshold'] ?? 50);

        if (! $request->publishConfig && ! is_file($this->scanner->configPath())) {
            $request->publishConfig = true;
        }
    }

    /**
     * @param  array<mixed>  $selected
     */
    private function askMentionables(InstallationRequest $request, mixed $selected): void
    {
        if (! is_array($selected)) {
            return;
        }

        $used = ['user' => true];

        foreach ($selected as $class) {
            if (! is_string($class) || $class === '') {
                continue;
            }

            $default = Str::snake(class_basename($class));

            if ($default === 'user' || isset($used[$default])) {
                $default = $default === 'user' ? 'member' : $default.'_2';
            }

            $detail = form()
                ->note('Mentionable: '.$class)
                ->text(
                    label: 'Alias used after @',
                    default: $default,
                    required: true,
                    validate: function (string $value) use (&$used): ?string {
                        if (preg_match('/^[a-z][a-z0-9_]*$/', $value) !== 1) {
                            return 'Use a short lowercase alias, such as contact.';
                        }

                        if ($value === 'user' || isset($used[$value])) {
                            return 'That alias is already used. The user alias belongs to the signed-in user.';
                        }

                        return null;
                    },
                    name: 'alias',
                )
                ->text(
                    label: 'Columns to search, separated by commas',
                    default: 'name, email',
                    required: true,
                    validate: fn (string $value): ?string => $this->csv($value) === [] ? 'Name at least one column.' : null,
                    name: 'columns',
                )
                ->submit();

            $alias = (string) $detail['alias'];
            $used[$alias] = true;
            $request->mentionables[] = [
                'alias' => $alias,
                'class' => $class,
                'columns' => $this->csv((string) $detail['columns']),
            ];
        }
    }

    /**
     * @param  array<mixed>  $selected
     */
    private function askResources(InstallationRequest $request, mixed $selected): void
    {
        if (! is_array($selected) || $selected === []) {
            return;
        }

        $resources = $this->scanner->resources();
        $paths = [];

        foreach ($selected as $path) {
            if (is_string($path) && isset($resources[$path])) {
                $paths[] = $path;
            }
        }

        if ($paths === []) {
            return;
        }

        $useDefaults = confirm(
            label: 'Use recommended chatter() defaults for all selected resources?',
            default: true,
            hint: 'All features on, edit + view pages. Choose no to customize each resource.',
        );

        foreach ($paths as $path) {
            $request->resources[] = $useDefaults
                ? $this->recommendedResourcePlan($path, $resources[$path])
                : $this->askResource($path, $resources[$path]);
        }
    }

    private function recommendedResourcePlan(string $path, string $class): ResourcePlan
    {
        return new ResourcePlan(
            path: $path,
            class: $class,
            features: ['messages', 'notes', 'followers', 'activities', 'files'],
            tracked: [],
            subscribeOnCreate: false,
            subscribeUsers: [],
            attachmentsOpen: false,
            pages: 'edit_and_view',
        );
    }

    private function askResource(string $path, string $class): ResourcePlan
    {
        $fillable = $this->scanner->fillableForResource($path);
        $userFields = array_values(array_filter(
            $fillable,
            fn (string $field): bool => str_ends_with($field, '_id'),
        ));

        $wizard = form()->note(class_basename($class), name: 'heading');

        $wizard->multiselect(
            label: 'What should this record include?',
            options: [
                'messages' => 'Messages',
                'notes' => 'Internal notes',
                'followers' => 'Followers',
                'activities' => 'Activities',
                'files' => 'Files',
            ],
            default: ['messages', 'notes', 'followers', 'activities', 'files'],
            required: 'Choose at least one.',
            scroll: 6,
            name: 'features',
        );

        if ($fillable !== []) {
            $wizard->multiselect(
                label: 'Which fields should be tracked?',
                options: array_combine($fillable, $fillable) ?: [],
                scroll: 8,
                hint: 'Parent attributes only. For hasMany lines use ->trackRelations() on chatter() after install.',
                name: 'tracked',
            );
        } else {
            $wizard->text(
                label: 'Fields to track, separated by commas',
                placeholder: 'status, total',
                hint: 'Leave blank to track nothing yet. Related lines: ->trackRelations() on chatter().',
                name: 'tracked',
            );
        }

        $wizard
            ->confirm(
                label: 'Subscribe the person who creates the record?',
                default: false,
                hint: 'Leave this off until you want the creator to follow the thread.',
                name: 'subscribeOnCreate',
            )
            ->text(
                label: 'User fields to subscribe, separated by commas',
                placeholder: $userFields !== [] ? implode(', ', $userFields) : 'assignee_id',
                hint: 'Leave blank to skip. These are columns that store a user id.',
                name: 'subscribeUsers',
            )
            ->addIf(
                fn (array $answers): bool => in_array('files', $answers['features'] ?? [], true),
                fn (): bool => confirm('Open the files section by default?', false),
                name: 'attachmentsOpen',
            )
            ->select(
                label: 'Which record pages should show the panel?',
                options: [
                    'edit_and_view' => 'Edit and view',
                    'edit' => 'Edit only',
                    'view' => 'View only',
                    'skip' => 'Leave the pages alone',
                ],
                default: 'edit_and_view',
                name: 'pages',
            );

        $answers = $wizard->submit();
        $tracked = $answers['tracked'] ?? [];

        return new ResourcePlan(
            path: $path,
            class: $class,
            features: array_values(is_array($answers['features'] ?? null) ? $answers['features'] : []),
            tracked: is_array($tracked) ? array_values($tracked) : $this->csv((string) $tracked),
            subscribeOnCreate: (bool) ($answers['subscribeOnCreate'] ?? false),
            subscribeUsers: $this->csv((string) ($answers['subscribeUsers'] ?? '')),
            attachmentsOpen: (bool) ($answers['attachmentsOpen'] ?? false),
            pages: (string) ($answers['pages'] ?? 'edit_and_view'),
        );
    }

    /**
     * @param  array<mixed>  $answers
     * @param  array<string, string>  $panels
     * @return array<int, string>
     */
    private function chosenPanels(array $answers, array $panels): array
    {
        if ($panels === []) {
            return [];
        }

        if (count($panels) === 1) {
            return ($answers['registerPanel'] ?? false) ? array_keys($panels) : [];
        }

        if (! ($answers['registerPanels'] ?? false)) {
            return [];
        }

        $choices = $answers['panelChoices'] ?? [];

        return is_array($choices) ? array_values($choices) : [];
    }

    /**
     * @param  array<string, string>  $panels
     */
    private function preview(InstallationRequest $request, array $panels): string
    {
        $lines = ['Review'];

        if ($request->writeConfigValues) {
            $lines[] = 'System author: '.$request->systemAuthor;
            $lines[] = 'Mail domain: '.($request->mailDomain ?? 'not set');
            $lines[] = $request->forceQueue
                ? 'Mail: always queued'
                : 'Mail: queued from '.$request->immediateThreshold.' recipients';
            $lines[] = 'Rate limit: '.$request->rateLimit.' posts per minute';
            $lines[] = $request->writeInboundToken ? 'Inbound token: write CHATTER_INBOUND_TOKEN' : 'Inbound token: unchanged';
        }

        $lines[] = 'Config file: '.($request->publishConfig ? ($request->overwriteConfig ? 'replace' : 'publish') : 'leave unchanged');
        $lines[] = 'Migrations: '.($request->publishMigrations ? 'publish' : 'skip').($request->migrate ? ', then run' : '');

        if ($request->panels === []) {
            $lines[] = 'Panels: paste the plugin yourself';
        } elseif ($request->panels === null) {
            $lines[] = 'Panels: all discovered providers';
        } else {
            $lines[] = 'Panels:';

            foreach ($request->panels as $path) {
                $lines[] = '  '.class_basename($panels[$path] ?? basename($path));
            }
        }

        $lines[] = PluginCall::expression($request);

        if ($request->models === []) {
            $lines[] = 'Models: no trait changes';
        } else {
            $lines[] = 'Models:';

            foreach ($request->models as $path) {
                $lines[] = '  '.basename($path);
            }
        }

        if ($request->resources === []) {
            $lines[] = 'Resources: no resource changes';
        } else {
            $lines[] = 'Resources:';

            foreach ($request->resources as $resource) {
                $lines[] = '  '.class_basename($resource->class).' ('.$resource->pages.')';
            }
        }

        return implode("\n", $lines);
    }

    /**
     * @return array<int, string>
     */
    private function csv(string $value): array
    {
        $parts = preg_split('/\s*,\s*/', trim($value)) ?: [];

        return array_values(array_filter(
            $parts,
            fn (string $part): bool => $part !== '',
        ));
    }
}
