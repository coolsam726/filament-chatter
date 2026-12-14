<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Tests;

use Coolsam\Chatter\Installation\ApplicationScanner;
use Coolsam\Chatter\Installation\InstallationReport;
use Coolsam\Chatter\Installation\InstallationRequest;
use Coolsam\Chatter\Installation\Installer;
use Coolsam\Chatter\Installation\ResourcePlan;
use FilesystemIterator;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

class InstallationTest extends TestCase
{
    private string $root = '';

    protected function tearDown(): void
    {
        if ($this->root !== '' && is_dir($this->root)) {
            $this->deleteTree($this->root);
        }

        parent::tearDown();
    }

    public function test_unattended_install_publishes_files_and_registers_every_panel(): void
    {
        $this->root = $this->scaffold();
        $report = $this->installer()->run(InstallationRequest::unattended());

        $admin = file_get_contents($this->root.'/app/Providers/Filament/AdminPanelProvider.php');
        $simple = file_get_contents($this->root.'/app/Providers/Filament/SimplePanelProvider.php');

        $this->assertIsString($admin);
        $this->assertIsString($simple);
        $this->assertStringContainsString("use Coolsam\Chatter\\ChatterPlugin;\n", $admin);
        $this->assertStringContainsString("        return \$panel\n            ->plugin(ChatterPlugin::make())\n            ->id('admin')", $admin);
        $this->assertStringContainsString("        return \$panel\n            ->plugin(ChatterPlugin::make())\n            ->id('simple')", $simple);
        $this->assertFileExists($this->root.'/config/chatter.php');
        $this->assertCount(5, glob($this->root.'/database/migrations/*chatter*.php') ?: []);
        $this->assertSame('2 registered', $this->step($report, 'Panels'));
        $this->assertSame('Skipped', $this->step($report, 'Models'));
        $this->assertSame('Skipped', $this->step($report, 'Resources'));
        $this->assertSame('Skipped', $this->step($report, 'Environment'));
        $this->assertSame('Published', $this->step($report, 'Config'));
        $this->assertSame('Published', $this->step($report, 'Migration files'));
        $this->assertSame('Migrated', $this->step($report, 'Database'));
        $this->assertStringNotContainsString('InteractsWithChatter', (string) file_get_contents($this->root.'/app/Models/Order.php'));
        $this->assertFalse($report->failed);
        $this->assertPhpFilesLint($this->root);

        $again = $this->installer()->run(InstallationRequest::unattended());

        $this->assertSame(1, substr_count((string) file_get_contents($this->root.'/app/Providers/Filament/AdminPanelProvider.php'), '->plugin('));
        $this->assertSame('Already present', $this->step($again, 'Config'));
        $this->assertSame('Already present', $this->step($again, 'Migration files'));
        $this->assertSame('2 already registered', $this->step($again, 'Panels'));
    }

    public function test_quick_install_can_skip_migrate_and_panels(): void
    {
        $this->root = $this->scaffold();
        $migrated = false;
        $package = dirname(__DIR__);
        $installer = new Installer(
            scanner: new ApplicationScanner($this->root),
            publishConfig: function (bool $force) use ($package): void {
                $target = $this->root.'/config/chatter.php';

                if (is_file($target) && ! $force) {
                    return;
                }

                if (! is_dir(dirname($target))) {
                    mkdir(dirname($target), 0777, true);
                }

                copy($package.'/config/chatter.php', $target);
            },
            publishMigrations: function () use ($package): void {
                $target = $this->root.'/database/migrations';

                if (! is_dir($target)) {
                    mkdir($target, 0777, true);
                }

                foreach (glob($package.'/database/migrations/*.php') ?: [] as $source) {
                    copy($source, $target.'/'.basename($source));
                }
            },
            migrate: function () use (&$migrated): int {
                $migrated = true;

                return 0;
            },
        );

        $report = $installer->run(InstallationRequest::quick(migrate: false, registerPanels: false));

        $this->assertFalse($migrated);
        $this->assertSame('Skipped', $this->step($report, 'Database'));
        $this->assertSame('None registered', $this->step($report, 'Panels'));
        $this->assertFileExists($this->root.'/config/chatter.php');
        $this->assertStringNotContainsString(
            '->plugin(',
            (string) file_get_contents($this->root.'/app/Providers/Filament/AdminPanelProvider.php'),
        );
    }

    public function test_install_writes_the_choices_into_the_app(): void
    {
        $this->root = $this->scaffold();
        file_put_contents($this->root.'/.env', "APP_NAME=Acme\n");
        file_put_contents($this->root.'/.env.example', "APP_NAME=\n");

        $request = new InstallationRequest;
        $request->writeConfigValues = true;
        $request->systemAuthor = 'Acme';
        $request->mailDomain = 'acme.com';
        $request->inboundToken = 'secret-token';
        $request->writeInboundToken = true;
        $request->rateLimit = 12;
        $request->forceQueue = true;
        $request->immediateThreshold = 8;
        $request->panels = [$this->root.'/app/Providers/Filament/AdminPanelProvider.php'];
        $request->settingsNavigation = false;
        $request->mentionables = [
            ['alias' => 'contact', 'class' => 'App\\Models\\Contact', 'columns' => ['name', 'email']],
        ];
        $request->externalContact = 'App\\Models\\Contact';
        $request->externalContactEmail = 'email';
        $request->externalContactName = 'name';
        $request->models = [
            $this->root.'/app/Models/Order.php',
            $this->root.'/app/Models/Contact.php',
        ];
        $request->resources = [
            new ResourcePlan(
                path: $this->root.'/app/Filament/Resources/OrderResource.php',
                class: 'App\\Filament\\Resources\\OrderResource',
                features: ['messages', 'notes', 'files'],
                tracked: ['reference', 'status'],
                subscribeOnCreate: true,
                subscribeUsers: ['assignee_id'],
                attachmentsOpen: true,
                pages: 'edit_and_view',
            ),
            new ResourcePlan(
                path: $this->root.'/app/Filament/Resources/ProjectResource.php',
                class: 'App\\Filament\\Resources\\ProjectResource',
                features: ['messages'],
                tracked: [],
                subscribeOnCreate: false,
                subscribeUsers: [],
                attachmentsOpen: false,
                pages: 'edit',
            ),
        ];

        $report = $this->installer()->run($request);

        $admin = (string) file_get_contents($this->root.'/app/Providers/Filament/AdminPanelProvider.php');
        $simple = (string) file_get_contents($this->root.'/app/Providers/Filament/SimplePanelProvider.php');
        $config = (string) file_get_contents($this->root.'/config/chatter.php');
        $order = (string) file_get_contents($this->root.'/app/Models/Order.php');
        $contact = (string) file_get_contents($this->root.'/app/Models/Contact.php');
        $orderResource = (string) file_get_contents($this->root.'/app/Filament/Resources/OrderResource.php');
        $editOrder = (string) file_get_contents($this->root.'/app/Filament/Resources/OrderResource/Pages/EditOrder.php');
        $viewOrder = (string) file_get_contents($this->root.'/app/Filament/Resources/OrderResource/Pages/ViewOrder.php');
        $editProject = (string) file_get_contents($this->root.'/app/Filament/Resources/ProjectResource/Pages/EditProject.php');

        $this->assertStringContainsString(<<<'PHP'
            ->plugin(
                ChatterPlugin::make()
                    ->systemAuthor('Acme')
                    ->mailDomain('acme.com')
                    ->settingsNavigation(false)
                    ->mentionable('contact', \App\Models\Contact::class)
                    ->externalContact(\App\Models\Contact::class, 'email', 'name'),
            )
PHP, $admin);
        $this->assertStringNotContainsString('ChatterPlugin', $simple);
        $this->assertStringContainsString("'system_author' => 'Acme'", $config);
        $this->assertStringContainsString("'rate_limit' => 12", $config);
        $this->assertStringContainsString("'force_queue' => true", $config);
        $this->assertStringContainsString("'immediate_threshold' => 8", $config);
        $this->assertStringContainsString("use Coolsam\Chatter\\Models\\Concerns\\InteractsWithChatter;\n", $order);
        $this->assertStringContainsString("use HasFactory;\n    use InteractsWithChatter;", $order);
        $this->assertStringContainsString("use InteractsWithChatter;\n", $contact);
        $this->assertStringContainsString(<<<'PHP'
    public static function chatter(Chatter $chatter): Chatter
    {
        return $chatter
            ->track(['reference', 'status'])
            ->messages()
            ->notes()
            ->followers(false)
            ->activities(false)
            ->attachments(open: true)
            ->subscribeOnCreate()
            ->subscribeUsers('assignee_id');
    }
PHP, $orderResource);
        $this->assertStringContainsString('use HasChatter;', $orderResource);
        $this->assertStringContainsString('class EditOrder extends ChatterEditRecord', $editOrder);
        $this->assertStringNotContainsString('Pages\\EditRecord', $editOrder);
        $this->assertStringContainsString('class ViewOrder extends ChatterViewRecord', $viewOrder);
        $this->assertStringContainsString('class EditProject extends BaseEdit', $editProject);
        $this->assertStringContainsString('use HasChatterPanel;', $editProject);
        $this->assertStringContainsString('CHATTER_MAIL_DOMAIN=acme.com', (string) file_get_contents($this->root.'/.env'));
        $this->assertStringContainsString('CHATTER_INBOUND_TOKEN=secret-token', (string) file_get_contents($this->root.'/.env'));
        $this->assertStringContainsString("CHATTER_INBOUND_TOKEN=\n", (string) file_get_contents($this->root.'/.env.example'));
        $this->assertStringNotContainsString('secret-token', (string) file_get_contents($this->root.'/.env.example'));
        $this->assertSame('Published', $this->step($report, 'Config'));
        $this->assertFalse($report->failed);
        $this->assertPhpFilesLint($this->root);

        $this->installer()->run($request);

        $this->assertSame(1, substr_count((string) file_get_contents($this->root.'/app/Providers/Filament/AdminPanelProvider.php'), '->plugin('));
        $this->assertSame(1, substr_count((string) file_get_contents($this->root.'/app/Models/Order.php'), 'use InteractsWithChatter;'));
        $this->assertSame(1, substr_count((string) file_get_contents($this->root.'/.env'), 'CHATTER_INBOUND_TOKEN='));
        $this->assertSame(1, substr_count((string) file_get_contents($this->root.'/app/Filament/Resources/OrderResource.php'), 'function chatter('));
    }

    public function test_a_panel_without_a_panel_chain_is_left_for_the_developer(): void
    {
        $this->root = $this->scaffold();
        $path = $this->root.'/app/Providers/Filament/ManualPanelProvider.php';
        file_put_contents($path, <<<'PHP'
        <?php

        namespace App\Providers\Filament;

        use Filament\Panel;
        use Filament\PanelProvider;

        class ManualPanelProvider extends PanelProvider
        {
            public function panel(Panel $panel): Panel
            {
                return $this->configure($panel);
            }
        }
        PHP);

        $request = new InstallationRequest;
        $request->publishConfig = false;
        $request->publishMigrations = false;
        $request->migrate = false;
        $request->panels = [$path];

        $report = $this->installer()->run($request);

        $this->assertStringContainsString('1 need a manual edit', $this->step($report, 'Panels'));
        $this->assertStringContainsString('return $this->configure($panel);', (string) file_get_contents($path));
        $this->assertStringContainsString('->plugin(', implode("\n", $report->notes));
    }

    public function test_crlf_files_keep_their_line_endings(): void
    {
        $this->root = $this->scaffold();
        $path = $this->root.'/app/Models/Contact.php';
        file_put_contents($path, str_replace("\n", "\r\n", (string) file_get_contents($path)));

        $request = new InstallationRequest;
        $request->publishConfig = false;
        $request->publishMigrations = false;
        $request->migrate = false;
        $request->panels = [];
        $request->models = [$path];

        $this->installer()->run($request);

        $contents = (string) file_get_contents($path);
        $this->assertStringContainsString("use InteractsWithChatter;\r\n", $contents);
        $this->assertDoesNotMatchRegularExpression("/(?<!\r)\n/", $contents);
    }

    private function installer(): Installer
    {
        $package = dirname(__DIR__);

        return new Installer(
            scanner: new ApplicationScanner($this->root),
            publishConfig: function (bool $force) use ($package): void {
                $target = $this->root.'/config/chatter.php';

                if (is_file($target) && ! $force) {
                    return;
                }

                if (! is_dir(dirname($target))) {
                    mkdir(dirname($target), 0777, true);
                }

                copy($package.'/config/chatter.php', $target);
            },
            publishMigrations: function () use ($package): void {
                $target = $this->root.'/database/migrations';

                if (! is_dir($target)) {
                    mkdir($target, 0777, true);
                }

                $existing = glob($target.'/*chatter*.php') ?: [];
                $have = array_map(
                    fn (string $file): string => (string) preg_replace('/^\d{4}_\d{2}_\d{2}_\d{6}_/', '', basename($file)),
                    $existing,
                );

                foreach (glob($package.'/database/migrations/*.php') ?: [] as $source) {
                    $name = (string) preg_replace('/^\d{4}_\d{2}_\d{2}_\d{6}_/', '', basename($source));

                    if (in_array($name, $have, true)) {
                        continue;
                    }

                    copy($source, $target.'/'.basename($source));
                }
            },
            migrate: fn (): int => 0,
        );
    }

    private function scaffold(): string
    {
        $root = sys_get_temp_dir().'/filament-chatter-install-'.uniqid();
        $files = [
            'app/Providers/Filament/AdminPanelProvider.php' => <<<'PHP'
            <?php

            namespace App\Providers\Filament;

            use Filament\Panel;
            use Filament\PanelProvider;

            class AdminPanelProvider extends PanelProvider
            {
                public function panel(Panel $panel): Panel
                {
                    return $panel
                        ->id('admin')
                        ->default();
                }
            }
            PHP,
            'app/Providers/Filament/SimplePanelProvider.php' => <<<'PHP'
            <?php

            namespace App\Providers\Filament;

            use Filament\Panel;
            use Filament\PanelProvider;

            class SimplePanelProvider extends PanelProvider
            {
                public function panel(Panel $panel): Panel
                {
                    return $panel->id('simple');
                }
            }
            PHP,
            'app/Models/Order.php' => <<<'PHP'
            <?php

            namespace App\Models;

            use Illuminate\Database\Eloquent\Factories\HasFactory;
            use Illuminate\Database\Eloquent\Model;

            class Order extends Model
            {
                use HasFactory;

                protected $fillable = [
                    'reference',
                    'status',
                    'assignee_id',
                ];
            }
            PHP,
            'app/Models/Contact.php' => <<<'PHP'
            <?php

            namespace App\Models;

            use Illuminate\Database\Eloquent\Model;

            class Contact extends Model
            {
                protected $guarded = [];
            }
            PHP,
            'app/Filament/Resources/OrderResource.php' => <<<'PHP'
            <?php

            namespace App\Filament\Resources;

            use App\Filament\Resources\OrderResource\Pages;
            use App\Models\Order;
            use Filament\Resources\Resource;

            class OrderResource extends Resource
            {
                protected static ?string $model = Order::class;

                public static function getPages(): array
                {
                    return [
                        'index' => Pages\ListOrders::route('/'),
                        'edit' => Pages\EditOrder::route('/{record}/edit'),
                        'view' => Pages\ViewOrder::route('/{record}'),
                    ];
                }
            }
            PHP,
            'app/Filament/Resources/OrderResource/Pages/EditOrder.php' => <<<'PHP'
            <?php

            namespace App\Filament\Resources\OrderResource\Pages;

            use App\Filament\Resources\OrderResource;
            use Filament\Resources\Pages\EditRecord;

            class EditOrder extends EditRecord
            {
                protected static string $resource = OrderResource::class;
            }
            PHP,
            'app/Filament/Resources/OrderResource/Pages/ViewOrder.php' => <<<'PHP'
            <?php

            namespace App\Filament\Resources\OrderResource\Pages;

            use Filament\Resources\Pages\ViewRecord;

            class ViewOrder extends ViewRecord
            {
            }
            PHP,
            'app/Filament/Resources/ProjectResource.php' => <<<'PHP'
            <?php

            namespace App\Filament\Resources;

            use App\Filament\Resources\ProjectResource\Pages\EditProject;
            use Filament\Resources\Resource;

            class ProjectResource extends Resource
            {
                public static function getPages(): array
                {
                    return [
                        'edit' => EditProject::route('/{record}/edit'),
                    ];
                }
            }
            PHP,
            'app/Filament/Resources/ProjectResource/Pages/EditProject.php' => <<<'PHP'
            <?php

            namespace App\Filament\Resources\ProjectResource\Pages;

            use App\Filament\Pages\BaseEdit;

            class EditProject extends BaseEdit
            {
            }
            PHP,
        ];

        foreach ($files as $path => $contents) {
            $directory = dirname($root.'/'.$path);

            if (! is_dir($directory)) {
                mkdir($directory, 0777, true);
            }

            file_put_contents($root.'/'.$path, $this->outdent($contents)."\n");
        }

        return $root;
    }

    private function outdent(string $contents): string
    {
        $contents = ltrim($contents, "\n");
        $indent = strspn($contents, ' ');

        return (string) preg_replace('/^ {'.$indent.'}/m', '', $contents);
    }

    private function step(InstallationReport $report, string $step): string
    {
        foreach ($report->rows as [$label, $value]) {
            if ($label === $step) {
                return $value;
            }
        }

        $this->fail('Missing install step '.$step);
    }

    private function assertPhpFilesLint(string $root): void
    {
        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
        );

        foreach ($files as $file) {
            if (! $file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }

            $output = [];
            $code = 0;
            exec('php -l '.escapeshellarg($file->getPathname()).' 2>&1', $output, $code);
            $this->assertSame(0, $code, implode("\n", $output));
        }
    }

    private function deleteTree(string $directory): void
    {
        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST,
        );

        foreach ($files as $file) {
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }

        rmdir($directory);
    }
}
