<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Installation;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

class ApplicationScanner
{
    /**
     * @var array<string, string>|null
     */
    private ?array $modelsCache = null;

    public function __construct(private string $root) {}

    public function root(): string
    {
        return $this->root;
    }

    public function configPath(): string
    {
        return $this->root.'/config/chatter.php';
    }

    public function envPath(): string
    {
        return $this->root.'/.env';
    }

    public function envExamplePath(): string
    {
        return $this->root.'/.env.example';
    }

    public function migrationDirectory(): string
    {
        return $this->root.'/database/migrations';
    }

    /**
     * @return array<int, string>
     */
    public function migrationFiles(): array
    {
        $directory = $this->migrationDirectory();

        if (! is_dir($directory)) {
            return [];
        }

        $files = glob($directory.'/*chatter*.php') ?: [];
        sort($files);

        return $files;
    }

    /**
     * @return array<string, string>
     */
    public function panels(): array
    {
        $accepts = fn (string $contents): bool => preg_match('/class\s+[A-Za-z0-9_]+\s+extends\s+PanelProvider\b/', $contents) === 1;

        foreach ([
            $this->root.'/app/Providers/Filament',
            $this->root.'/app/Filament',
            $this->root.'/app/Providers',
        ] as $directory) {
            $found = $this->discover($directory, $accepts);

            if ($found !== []) {
                return $found;
            }
        }

        return $this->discover($this->root.'/app', $accepts);
    }

    /**
     * @return array<string, string>
     */
    public function models(): array
    {
        return $this->modelsCache ??= $this->discover($this->root.'/app/Models', fn (): bool => true);
    }

    /**
     * @return array<string, string>
     */
    public function resources(): array
    {
        $accepts = fn (string $contents): bool => preg_match('/class\s+[A-Za-z0-9_]+\s+extends\s+Resource\b/', $contents) === 1;

        foreach ([
            $this->root.'/app/Filament/Resources',
            $this->root.'/app/Filament',
        ] as $directory) {
            $found = $this->discover($directory, $accepts);

            if ($found !== []) {
                return $found;
            }
        }

        return $this->discover($this->root.'/app', $accepts);
    }

    /**
     * @return array<int, string>
     */
    public function fillable(string $path): array
    {
        $contents = $this->read($path);

        if (preg_match('/\$fillable\s*=\s*\[(.*?)\];/s', $contents, $match) !== 1) {
            return [];
        }

        preg_match_all("/['\"]([^'\"]+)['\"]/", $match[1], $fields);

        return array_values(array_unique($fields[1] ?? []));
    }

    /**
     * @return array<int, string>
     */
    public function fillableForResource(string $path): array
    {
        $model = $this->modelForResource($path);

        if ($model === null) {
            return [];
        }

        $models = array_flip($this->models());

        if (! isset($models[$model])) {
            return [];
        }

        return $this->fillable($models[$model]);
    }

    public function modelForResource(string $path): ?string
    {
        $contents = $this->read($path);

        if (preg_match('/\$model\s*=\s*([^\s;]+)::class/', $contents, $match) !== 1) {
            return null;
        }

        return $this->resolveClass($contents, $match[1]);
    }

    /**
     * @param  callable(string): bool  $accepts
     * @return array<string, string>
     */
    private function discover(string $directory, callable $accepts): array
    {
        if (! is_dir($directory)) {
            return [];
        }

        $found = [];
        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
        );

        foreach ($files as $file) {
            if (! $file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }

            $contents = $this->read($file->getPathname());

            if (preg_match('/\babstract\s+class\s+/', $contents) === 1 || ! $accepts($contents)) {
                continue;
            }

            if (preg_match('/^namespace\s+([^;]+);/m', $contents, $namespace) !== 1) {
                continue;
            }

            if (preg_match('/\bclass\s+([A-Za-z0-9_]+)/', $contents, $class) !== 1) {
                continue;
            }

            $found[$file->getPathname()] = trim($namespace[1]).'\\'.$class[1];
        }

        ksort($found);

        return $found;
    }

    private function resolveClass(string $contents, string $reference): string
    {
        $reference = ltrim($reference, '\\');

        if (str_contains($reference, '\\')) {
            return $reference;
        }

        if (preg_match('/^use\s+([^\s;]+\\\\'.preg_quote($reference, '/').')\s*;/m', $contents, $use) === 1) {
            return $use[1];
        }

        if (preg_match('/^namespace\s+([^;]+);/m', $contents, $namespace) === 1) {
            return trim($namespace[1]).'\\'.$reference;
        }

        return $reference;
    }

    private function read(string $path): string
    {
        $contents = @file_get_contents($path);

        return $contents === false ? '' : $contents;
    }
}
