<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Tests\Unit;

use Coolsam\Chatter\Installation\ApplicationScanner;
use Coolsam\Chatter\Installation\InstallationRequest;
use Coolsam\Chatter\Installation\Installer;
use Coolsam\Chatter\Installation\PhpSource;
use Coolsam\Chatter\Installation\PluginCall;
use Coolsam\Chatter\Installation\ResourcePlan;
use Illuminate\Support\Str;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

class InstallationGapsTest extends TestCase
{
    private string $root = '';

    protected function tearDown(): void
    {
        if ($this->root !== '' && is_dir($this->root)) {
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($this->root, \FilesystemIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::CHILD_FIRST,
            );
            foreach ($iterator as $file) {
                @chmod($file->getPathname(), 0777);
                $file->isDir() ? @rmdir($file->getPathname()) : @unlink($file->getPathname());
            }
            @rmdir($this->root);
        }

        parent::tearDown();
    }

    public function test_php_source_edge_branches(): void
    {
        $this->assertSame('unsupported', PhpSource::insertPlugin('<?php class X {}', 'ChatterPlugin::make()')['status']);

        $noClass = '<?php // no class';
        $this->assertSame($noClass, PhpSource::addClassTrait($noClass, 'HasChatter', 'Coolsam\\Chatter\\Resources\\Concerns\\HasChatter'));

        $brokenOpen = "<?php\nclass Foo {\n";
        $this->assertSame($brokenOpen, PhpSource::addClassTrait($brokenOpen, 'HasChatter', 'Coolsam\\Chatter\\Resources\\Concerns\\HasChatter'));

        $already = "<?php\nuse Foo\\Bar;\nclass X {}\n";
        $this->assertSame($already, PhpSource::addImport($already, 'Foo\\Bar'));

        $noNs = "<?php\nclass Alone {}\n";
        $this->assertStringStartsWith('use Coolsam\\Chatter\\ChatterPlugin;', PhpSource::addImport($noNs, 'Coolsam\\Chatter\\ChatterPlugin'));

        $classOpen = new ReflectionMethod(PhpSource::class, 'classOpen');
        $classOpen->setAccessible(true);
        $this->assertNull($classOpen->invoke(null, '<?php trait T {}'));

        $classClose = new ReflectionMethod(PhpSource::class, 'classClose');
        $classClose->setAccessible(true);
        $this->assertNull($classClose->invoke(null, '<?php', null));
        $this->assertNull($classClose->invoke(null, '<?php class X {', 18));

        $withTraitNoClose = "<?php\nnamespace App;\nuse Coolsam\\Chatter\\Resources\\Concerns\\HasChatter;\nclass Foo {\n    use HasChatter;\n";
        $updated = PhpSource::insertChatterMethod($withTraitNoClose, "    public static function chatter(\$c) { return \$c; }\n");
        $this->assertStringContainsString('use Coolsam\\Chatter\\Chatter\\Chatter;', $updated);
        $this->assertStringNotContainsString('function chatter', $updated);
    }

    public function test_plugin_call_custom_mentionable_columns(): void
    {
        $request = new InstallationRequest;
        $request->mentionables = [
            ['alias' => 'user', 'class' => 'App\\Models\\User', 'columns' => ['name']],
        ];

        $expression = PluginCall::expression($request);
        $this->assertStringContainsString("->mentionable('user', \\App\\Models\\User::class, ['name'])", $expression);
    }

    public function test_scanner_fillable_and_resolve_class_gaps(): void
    {
        $this->root = sys_get_temp_dir().'/chatter-scan-gaps-'.Str::random(6);
        mkdir($this->root.'/app/Models', 0777, true);
        mkdir($this->root.'/app/Filament/Resources', 0777, true);
        mkdir($this->root.'/app/Providers/Filament', 0777, true);
        mkdir($this->root.'/app/extra', 0777, true);

        file_put_contents($this->root.'/app/Models/Thing.php', "<?php\nnamespace App\\Models;\nclass Thing extends \\Illuminate\\Database\\Eloquent\\Model { protected \$fillable = ['name']; }\n");
        file_put_contents($this->root.'/app/Filament/Resources/OtherResource.php', "<?php\nnamespace App\\Filament\\Resources;\nuse Filament\\Resources\\Resource;\nclass OtherResource extends Resource { protected static ?string \$model = MissingModel::class; }\n");
        file_put_contents($this->root.'/app/Filament/Resources/LocalResource.php', "<?php\nnamespace App\\Filament\\Resources;\nuse Filament\\Resources\\Resource;\nclass LocalResource extends Resource { protected static ?string \$model = LocalThing::class; }\nclass LocalThing {}\n");
        file_put_contents($this->root.'/app/Filament/Resources/BareResource.php', "<?php\nclass BareResource { protected static \$model = Thing::class; }\n");
        file_put_contents($this->root.'/app/extra/readme.txt', 'skip');
        file_put_contents($this->root.'/app/Providers/Filament/NoClassProvider.php', "<?php\nnamespace App\\Providers\\Filament;\n// no class keyword\n");
        file_put_contents($this->root.'/app/Providers/Filament/OkPanelProvider.php', "<?php\nnamespace App\\Providers\\Filament;\nuse Filament\\PanelProvider;\nclass OkPanelProvider extends PanelProvider { public function panel(\$panel) { return \$panel; } }\n");

        $scanner = new ApplicationScanner($this->root);
        $this->assertSame([], $scanner->fillableForResource($this->root.'/app/Filament/Resources/OtherResource.php'));
        $this->assertSame('App\\Filament\\Resources\\LocalThing', $scanner->modelForResource($this->root.'/app/Filament/Resources/LocalResource.php'));
        $this->assertSame('Thing', $scanner->modelForResource($this->root.'/app/Filament/Resources/BareResource.php'));
        $this->assertNotEmpty($scanner->panels());
    }

    public function test_installer_failure_and_edge_paths(): void
    {
        $this->root = sys_get_temp_dir().'/chatter-install-gaps-'.Str::random(6);
        mkdir($this->root.'/app/Models', 0777, true);
        mkdir($this->root.'/app/Filament/Resources/OrderResource/Pages', 0777, true);
        mkdir($this->root.'/app/Providers/Filament', 0777, true);
        mkdir($this->root.'/config', 0777, true);
        mkdir($this->root.'/database/migrations', 0777, true);

        file_put_contents($this->root.'/app/Models/Order.php', "<?php\nnamespace App\\Models;\nclass Order extends \\Illuminate\\Database\\Eloquent\\Model {}\n");
        file_put_contents($this->root.'/app/Filament/Resources/OrderResource.php', "<?php\nnamespace App\\Filament\\Resources;\nuse App\\Models\\Order;\nuse Filament\\Resources\\Resource;\nclass OrderResource extends Resource {\n    protected static ?string \$model = Order::class;\n    public static function getPages(): array { return []; }\n}\n");
        file_put_contents($this->root.'/app/Providers/Filament/AdminPanelProvider.php', "<?php\nnamespace App\\Providers\\Filament;\nuse Filament\\PanelProvider;\nclass AdminPanelProvider extends PanelProvider {\n    public function panel(\$panel) { return \$panel->id('admin'); }\n}\n");

        $unreadableModel = $this->root.'/app/Models/Locked.php';
        file_put_contents($unreadableModel, "<?php\nnamespace App\\Models;\nclass Locked {}\n");

        $installer = new Installer(
            scanner: new ApplicationScanner($this->root),
            publishConfig: function (bool $force): void {},
            publishMigrations: function (): void {},
            migrate: fn (): int => 0,
        );

        $this->assertSame($this->root, $installer->scanner()->root());

        $failedConfig = new InstallationRequest;
        $failedConfig->publishConfig = true;
        $failedConfig->publishMigrations = true;
        $failedConfig->migrate = false;
        $failedConfig->panels = [];
        $failedConfig->models = [];
        $failedConfig->resources = [];
        $failedConfig->writeConfigValues = false;
        $report = $installer->run($failedConfig);
        $this->assertTrue($report->failed);

        $package = dirname(__DIR__, 2);
        $installer2 = new Installer(
            scanner: new ApplicationScanner($this->root),
            publishConfig: function (bool $force) use ($package): void {
                copy($package.'/config/chatter.php', $this->root.'/config/chatter.php');
            },
            publishMigrations: function (): void {},
            migrate: fn (): int => 0,
        );

        chmod($unreadableModel, 0000);
        $req = new InstallationRequest;
        $req->publishConfig = true;
        $req->publishMigrations = true;
        $req->migrate = false;
        $req->panels = [];
        $req->models = [$unreadableModel];
        $req->resources = [
            new ResourcePlan(
                path: $this->root.'/app/Filament/Resources/OrderResource.php',
                class: 'App\\Filament\\Resources\\OrderResource',
                features: ['messages'],
                tracked: [],
                subscribeOnCreate: false,
                subscribeUsers: [],
                attachmentsOpen: false,
                pages: 'skip',
            ),
            new ResourcePlan(
                path: $this->root.'/app/Filament/Resources/MissingResource.php',
                class: 'App\\Filament\\Resources\\MissingResource',
                features: ['messages'],
                tracked: [],
                subscribeOnCreate: false,
                subscribeUsers: [],
                attachmentsOpen: false,
                pages: 'view',
            ),
            new ResourcePlan(
                path: $this->root.'/app/Filament/Resources/OrderResource.php',
                class: 'App\\Filament\\Resources\\OrderResource',
                features: ['messages'],
                tracked: [],
                subscribeOnCreate: false,
                subscribeUsers: [],
                attachmentsOpen: false,
                pages: 'view',
            ),
        ];
        $req->writeEnvironment = true;
        $req->mailDomain = 'gap.com';
        $req->writeInboundToken = true;
        $req->inboundToken = 'tok with spaces';
        $report2 = $installer2->run($req);
        @chmod($unreadableModel, 0644);
        $this->assertNotEmpty($report2->notes);
        $envStep = collect($report2->rows)->first(fn (array $row): bool => $row[0] === 'Environment');
        $this->assertNotNull($envStep);

        $panelPath = $this->root.'/app/Providers/Filament/AdminPanelProvider.php';
        chmod($panelPath, 0000);
        $req3 = new InstallationRequest;
        $req3->publishConfig = false;
        $req3->publishMigrations = false;
        $req3->migrate = false;
        $req3->panels = [$panelPath];
        $req3->models = [];
        $req3->resources = [];
        $installer2->run($req3);
        @chmod($panelPath, 0644);

        file_put_contents($this->root.'/.env', "APP_NAME=Test\n");
        chmod($this->root.'/.env', 0000);
        $req4 = new InstallationRequest;
        $req4->publishConfig = false;
        $req4->publishMigrations = false;
        $req4->migrate = false;
        $req4->writeEnvironment = true;
        $req4->mailDomain = 'x.com';
        $req4->panels = [];
        $req4->models = [];
        $req4->resources = [];
        $installer2->run($req4);
        @chmod($this->root.'/.env', 0644);

        $req5 = new InstallationRequest;
        $req5->publishConfig = false;
        $req5->publishMigrations = false;
        $req5->migrate = false;
        $req5->writeEnvironment = true;
        $req5->mailDomain = 'domain with space';
        $req5->writeInboundToken = true;
        $req5->inboundToken = 'plain';
        $req5->panels = [];
        $req5->models = [];
        $req5->resources = [];
        $installer2->run($req5);
        $this->assertStringContainsString('CHATTER_MAIL_DOMAIN=', (string) file_get_contents($this->root.'/.env'));

        // patchConfig missing key + is_file false helpers via reflection
        $readFile = new ReflectionMethod(Installer::class, 'read');
        $readFile->setAccessible(true);
        $this->assertNull($readFile->invoke($installer2, $this->root.'/nope.php'));

        $findPage = new ReflectionMethod(Installer::class, 'pagePath');
        $findPage->setAccessible(true);
        $this->assertNull($findPage->invoke($installer2, $this->root.'/app/Filament/Resources/OrderResource.php', '<?php class X {}', 'edit'));
        $this->assertNull($findPage->invoke(
            $installer2,
            $this->root.'/app/Filament/Resources/OrderResource.php',
            "<?php\n'edit' => EditOrder::class,\n",
            'edit',
        ));
    }
}
