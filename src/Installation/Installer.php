<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Installation;

use Closure;

class Installer
{
    /**
     * @param  Closure(bool): void  $publishConfig
     * @param  Closure(): void  $publishMigrations
     * @param  Closure(): int  $migrate
     */
    public function __construct(
        private ApplicationScanner $scanner,
        private Closure $publishConfig,
        private Closure $publishMigrations,
        private Closure $migrate,
    ) {}

    public function scanner(): ApplicationScanner
    {
        return $this->scanner;
    }

    public function run(InstallationRequest $request): InstallationReport
    {
        $report = new InstallationReport;

        $this->publishConfiguration($request, $report);
        $this->publishAndRunMigrations($request, $report);
        $this->registerPanels($request, $report);
        $this->addModelTraits($request, $report);
        $this->configureResources($request, $report);
        $this->writeEnvironment($request, $report);

        if ($request->writeInboundToken && $request->inboundToken !== null) {
            $report->note('Inbound webhook: POST /chatter/inbound-email');
            $report->note('Send the token in the X-Chatter-Token header. Bounces use POST /chatter/bounces.');
        }

        $report->note('Scheduled messages are posted by chatter:send-scheduled, which runs every minute.');

        return $report;
    }

    private function publishConfiguration(InstallationRequest $request, InstallationReport $report): void
    {
        $path = $this->scanner->configPath();
        $existed = is_file($path);

        if ($request->publishConfig || ($request->writeConfigValues && ! $existed)) {
            ($this->publishConfig)($request->overwriteConfig && $existed);
        }

        if ($request->writeConfigValues && is_file($path)) {
            $this->patchConfig($path, $request);
        }

        if (! $request->publishConfig && ! $request->writeConfigValues) {
            $report->add('Config', 'Skipped');

            return;
        }

        if (! is_file($path)) {
            $report->add('Config', 'Could not publish');
            $report->failed = true;

            return;
        }

        if ($request->writeConfigValues) {
            $report->add('Config', $existed && $request->overwriteConfig ? 'Replaced' : ($existed ? 'Updated' : 'Published'));

            return;
        }

        $report->add('Config', $existed && ! $request->overwriteConfig ? 'Already present' : 'Published');
    }

    private function publishAndRunMigrations(InstallationRequest $request, InstallationReport $report): void
    {
        $before = $this->scanner->migrationFiles();

        if ($request->publishMigrations) {
            ($this->publishMigrations)();
        }

        $after = $this->scanner->migrationFiles();

        if (! $request->publishMigrations) {
            $report->add('Migration files', 'Skipped');
        } elseif (count($after) > count($before)) {
            $report->add('Migration files', 'Published');
        } elseif ($after !== []) {
            $report->add('Migration files', 'Already present');
        } else {
            $report->add('Migration files', 'Could not publish');
            $report->failed = true;
        }

        if (! $request->migrate) {
            $report->add('Database', 'Skipped');

            return;
        }

        $code = ($this->migrate)();
        $report->add('Database', $code === 0 ? 'Migrated' : 'Migration failed');
        $report->failed = $report->failed || $code !== 0;
    }

    private function registerPanels(InstallationRequest $request, InstallationReport $report): void
    {
        $discovered = $this->scanner->panels();
        $paths = $request->panels ?? array_keys($discovered);
        $expression = PluginCall::expression($request);

        if ($paths === []) {
            $report->add('Panels', 'None registered');
            $report->note("Add this inside the panel provider:\n\n->plugin(\n    ".$expression."\n)");

            return;
        }

        $installed = 0;
        $already = 0;
        $unsupported = 0;

        foreach ($paths as $path) {
            $contents = $this->read($path);

            if ($contents === null) {
                $unsupported++;
                $report->note('Could not read '.$path);

                continue;
            }

            $result = PhpSource::insertPlugin($contents, $expression);
            $name = $discovered[$path] ?? basename($path);

            if ($result['status'] === 'installed') {
                $this->write($path, $result['contents']);
                $installed++;

                continue;
            }

            if ($result['status'] === 'already') {
                $already++;

                continue;
            }

            $unsupported++;
            $report->note($name.' has no return $panel chain. Add ->plugin('.$expression.') yourself.');
        }

        $report->add('Panels', $this->panelSummary($installed, $already, $unsupported));
    }

    private function addModelTraits(InstallationRequest $request, InstallationReport $report): void
    {
        if ($request->models === []) {
            $report->add('Models', 'Skipped');

            return;
        }

        $updated = 0;
        $already = 0;

        foreach ($request->models as $path) {
            $contents = $this->read($path);

            if ($contents === null) {
                $report->note('Could not read '.$path);

                continue;
            }

            $next = PhpSource::addClassTrait(
                $contents,
                'InteractsWithChatter',
                'Coolsam\Chatter\\Models\\Concerns\\InteractsWithChatter',
            );

            if ($next === $contents) {
                $already++;

                continue;
            }

            $this->write($path, $next);
            $updated++;
        }

        $report->add('Models', trim($updated.' updated'.($already > 0 ? ', '.$already.' already set up' : '')));
    }

    private function configureResources(InstallationRequest $request, InstallationReport $report): void
    {
        if ($request->resources === []) {
            $report->add('Resources', 'Skipped');

            return;
        }

        $updated = 0;

        foreach ($request->resources as $plan) {
            $contents = $this->read($plan->path);

            if ($contents === null) {
                $report->note('Could not read '.$plan->path);

                continue;
            }

            $next = PhpSource::insertChatterMethod($contents, $plan->method());

            if ($next !== $contents) {
                $this->write($plan->path, $next);
                $updated++;
            }

            $this->configurePages($plan, $report);
        }

        $report->add('Resources', $updated.' configured');
    }

    private function configurePages(ResourcePlan $plan, InstallationReport $report): void
    {
        if ($plan->pages === 'skip') {
            return;
        }

        $keys = match ($plan->pages) {
            'edit' => ['edit'],
            'view' => ['view'],
            default => ['edit', 'view'],
        };

        $contents = $this->read($plan->path) ?? '';

        foreach ($keys as $key) {
            $page = $this->pagePath($plan->path, $contents, $key);

            if ($page === null) {
                $report->note(class_basename($plan->class).' has no '.$key.' page to update.');

                continue;
            }

            $pageContents = $this->read($page);

            if ($pageContents === null) {
                continue;
            }

            $next = PhpSource::preferChatterPage($pageContents, $key);

            if ($next !== $pageContents) {
                $this->write($page, $next);
            }
        }
    }

    private function writeEnvironment(InstallationRequest $request, InstallationReport $report): void
    {
        $values = [];

        if ($request->mailDomain !== null && $request->mailDomain !== '') {
            $values['CHATTER_MAIL_DOMAIN'] = $request->mailDomain;
        }

        if ($request->writeInboundToken && $request->inboundToken !== null && $request->inboundToken !== '') {
            $values['CHATTER_INBOUND_TOKEN'] = $request->inboundToken;
        }

        if ($values === []) {
            $report->add('Environment', 'Skipped');

            return;
        }

        $env = $this->putEnv($this->scanner->envPath(), $values, false);
        $example = $this->putEnv($this->scanner->envExamplePath(), [
            'CHATTER_MAIL_DOMAIN' => $values['CHATTER_MAIL_DOMAIN'] ?? '',
            'CHATTER_INBOUND_TOKEN' => '',
        ], true);

        if (! $env && ! $example) {
            $lines = [];

            foreach ($values as $key => $value) {
                $lines[] = $key.'='.$value;
            }

            $report->add('Environment', 'No .env file');
            $report->note("Add these lines to .env:\n\n".implode("\n", $lines));

            return;
        }

        $written = array_filter([
            $env ? '.env' : null,
            $example ? '.env.example' : null,
        ]);

        $report->add('Environment', 'Wrote '.implode(' and ', $written));
    }

    private function patchConfig(string $path, InstallationRequest $request): void
    {
        $contents = $this->read($path);

        if ($contents === null) {
            return;
        }

        $contents = $this->replaceConfigValue($contents, 'system_author', var_export($request->systemAuthor, true));
        $contents = $this->replaceConfigValue($contents, 'rate_limit', (string) $request->rateLimit);
        $contents = $this->replaceConfigValue($contents, 'immediate_threshold', (string) $request->immediateThreshold);
        $contents = $this->replaceConfigValue($contents, 'force_queue', $request->forceQueue ? 'true' : 'false');

        $this->write($path, $contents);
    }

    private function replaceConfigValue(string $contents, string $key, string $value): string
    {
        $pattern = "/('".preg_quote($key, '/')."'\\s*=>\\s*)([^,\\n]+)/";

        return preg_replace_callback(
            $pattern,
            fn (array $matches): string => $matches[1].$value,
            $contents,
            1,
        ) ?? $contents;
    }

    /**
     * @param  array<string, string>  $values
     */
    private function putEnv(string $path, array $values, bool $emptyToken): bool
    {
        if (! is_file($path)) {
            return false;
        }

        $contents = $this->read($path) ?? '';
        $newline = str_contains($contents, "\r\n") ? "\r\n" : "\n";

        foreach ($values as $key => $value) {
            if ($emptyToken && $key === 'CHATTER_INBOUND_TOKEN') {
                $value = '';
            }

            $line = $key.'='.$this->envLiteral($value);

            if (preg_match('/^'.preg_quote($key, '/').'=/m', $contents) === 1) {
                $contents = preg_replace('/^'.preg_quote($key, '/').'=.*/m', $line, $contents) ?? $contents;

                continue;
            }

            $contents = rtrim($contents, "\r\n").$newline.$line.$newline;
        }

        return $this->write($path, $contents);
    }

    private function envLiteral(string $value): string
    {
        if ($value === '') {
            return '';
        }

        if (preg_match('/\s|#|"|\'|=/', $value) === 1) {
            return '"'.str_replace(['\\', '"'], ['\\\\', '\\"'], $value).'"';
        }

        return $value;
    }

    private function pagePath(string $resourcePath, string $contents, string $key): ?string
    {
        if (preg_match("/['\"]{$key}['\"]\\s*=>\\s*([A-Za-z0-9_\\\\]+)::/", $contents, $match) !== 1) {
            return null;
        }

        $short = str_contains($match[1], '\\') ? substr($match[1], (int) strrpos($match[1], '\\') + 1) : $match[1];
        $directory = dirname($resourcePath);
        $filename = pathinfo($resourcePath, PATHINFO_FILENAME);

        foreach ([
            $directory.'/Pages/'.$short.'.php',
            $directory.'/'.$filename.'/Pages/'.$short.'.php',
        ] as $candidate) {
            if (is_file($candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    private function panelSummary(int $installed, int $already, int $unsupported): string
    {
        $parts = [];

        if ($installed > 0) {
            $parts[] = $installed.' registered';
        }

        if ($already > 0) {
            $parts[] = $already.' already registered';
        }

        if ($unsupported > 0) {
            $parts[] = $unsupported.' need a manual edit';
        }

        return $parts === [] ? 'None registered' : implode(', ', $parts);
    }

    private function read(string $path): ?string
    {
        if (! is_file($path)) {
            return null;
        }

        $contents = @file_get_contents($path);

        return $contents === false ? null : $contents;
    }

    private function write(string $path, string $contents): bool
    {
        return @file_put_contents($path, $contents) !== false;
    }
}
