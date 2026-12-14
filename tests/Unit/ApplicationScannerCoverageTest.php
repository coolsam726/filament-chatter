<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Tests\Unit;

use Coolsam\Chatter\Installation\ApplicationScanner;
use Illuminate\Support\Str;
use PHPUnit\Framework\TestCase;

class ApplicationScannerCoverageTest extends TestCase
{
    public function test_scanner_discovers_panels_models_resources_and_fillable(): void
    {
        $root = sys_get_temp_dir().'/chatter-scan-'.Str::random(6);
        mkdir($root.'/app/Models', 0777, true);
        mkdir($root.'/app/Filament/Resources', 0777, true);
        mkdir($root.'/app/Providers/Filament', 0777, true);

        file_put_contents($root.'/app/Models/Thing.php', "<?php\nnamespace App\\Models;\nclass Thing extends \\Illuminate\\Database\\Eloquent\\Model { protected \$fillable = ['name', 'status']; }\n");
        file_put_contents($root.'/app/Models/AbstractThing.php', "<?php\nnamespace App\\Models;\nabstract class AbstractThing {}\n");
        file_put_contents($root.'/app/Filament/Resources/ThingResource.php', "<?php\nnamespace App\\Filament\\Resources;\nuse App\\Models\\Thing;\nuse Filament\\Resources\\Resource;\nclass ThingResource extends Resource { protected static ?string \$model = Thing::class; }\n");
        file_put_contents($root.'/app/Filament/Resources/BrokenResource.php', "<?php\nclass BrokenResource extends Resource {}\n");
        file_put_contents($root.'/app/Filament/Resources/FqcnResource.php', "<?php\nnamespace App\\Filament\\Resources;\nuse Filament\\Resources\\Resource;\nclass FqcnResource extends Resource { protected static ?string \$model = \\App\\Models\\Thing::class; }\n");
        file_put_contents($root.'/app/Providers/Filament/AdminPanelProvider.php', "<?php\nnamespace App\\Providers\\Filament;\nuse Filament\\PanelProvider;\nclass AdminPanelProvider extends PanelProvider { public function panel(\$panel) { return \$panel; } }\n");
        file_put_contents($root.'/app/noop.php', "<?php\n");

        $scanner = new ApplicationScanner($root);
        $this->assertSame($root, $scanner->root());
        $this->assertNotEmpty($scanner->models());
        $this->assertNotEmpty($scanner->resources());
        $this->assertNotEmpty($scanner->panels());
        $this->assertSame(['name', 'status'], $scanner->fillable($root.'/app/Models/Thing.php'));
        $this->assertSame([], $scanner->fillable($root.'/app/Models/AbstractThing.php'));
        $this->assertSame('App\\Models\\Thing', $scanner->modelForResource($root.'/app/Filament/Resources/ThingResource.php'));
        $this->assertSame('App\\Models\\Thing', $scanner->modelForResource($root.'/app/Filament/Resources/FqcnResource.php'));
        $this->assertSame(['name', 'status'], $scanner->fillableForResource($root.'/app/Filament/Resources/ThingResource.php'));
        $this->assertNull($scanner->modelForResource($root.'/app/Filament/Resources/BrokenResource.php'));
        $this->assertSame([], $scanner->fillableForResource($root.'/app/Filament/Resources/BrokenResource.php'));
        $this->assertSame([], (new ApplicationScanner($root.'/missing'))->models());
        $this->assertSame([], $scanner->migrationFiles());
        $this->assertSame($root.'/config/chatter.php', $scanner->configPath());
        $this->assertSame($root.'/.env', $scanner->envPath());
        $this->assertSame($root.'/.env.example', $scanner->envExamplePath());
        $this->assertSame($root.'/database/migrations', $scanner->migrationDirectory());
    }

    public function test_resources_fall_back_to_app_and_skip_non_php_files(): void
    {
        $root = sys_get_temp_dir().'/chatter-scan-fallback-'.Str::random(6);
        mkdir($root.'/app/Odd', 0777, true);

        file_put_contents($root.'/app/Odd/readme.txt', "not php\n");
        file_put_contents(
            $root.'/app/Odd/LegacyResource.php',
            "<?php\nnamespace App\\Odd;\nuse Filament\\Resources\\Resource;\nclass LegacyResource extends Resource {}\n",
        );

        $scanner = new ApplicationScanner($root);
        $resources = $scanner->resources();

        $this->assertArrayHasKey($root.'/app/Odd/LegacyResource.php', $resources);
        $this->assertSame('App\\Odd\\LegacyResource', $resources[$root.'/app/Odd/LegacyResource.php']);
        $this->assertSame([], $scanner->panels());
    }
}
