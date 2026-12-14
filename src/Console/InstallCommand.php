<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Console;

use Coolsam\Chatter\Installation\ApplicationScanner;
use Coolsam\Chatter\Installation\InstallationPrompter;
use Coolsam\Chatter\Installation\InstallationRequest;
use Coolsam\Chatter\Installation\Installer;
use Illuminate\Console\Command;

use function Laravel\Prompts\confirm;
use function Laravel\Prompts\note;

class InstallCommand extends Command
{
    protected $signature = 'filament-chatter:install
                            {--advanced : Full config, model, and resource wizard}
                            {--no-migrate : Publish migrations but do not run them}
                            {--skip-panels : Do not edit panel providers}';

    protected $description = 'Install Filament Chatter (publish, migrate, register plugin)';

    /**
     * @var array<int, string>
     */
    protected $aliases = [
        'chatter:install',
    ];

    public function handle(): int
    {
        $installer = $this->installer();

        if ($this->input->isInteractive()) {
            // @codeCoverageIgnoreStart
            $prompter = new InstallationPrompter($installer->scanner());
            $request = $this->option('advanced')
                ? $prompter->ask()
                : $prompter->askQuick(
                    migrate: ! $this->option('no-migrate'),
                    registerPanels: ! $this->option('skip-panels'),
                );

            if (! $request instanceof InstallationRequest) {
                $this->components->warn('Installation cancelled. No files were changed.');

                return self::SUCCESS;
            }

            if ($this->option('no-migrate')) {
                $request->migrate = false;
            }

            if ($this->option('skip-panels')) {
                $request->panels = [];
            }
            // @codeCoverageIgnoreEnd
        } else {
            $this->components->info('Installing Filament Chatter with the default answers.');
            $request = InstallationRequest::fromOptions(
                noMigrate: (bool) $this->option('no-migrate'),
                skipPanels: (bool) $this->option('skip-panels'),
            );
        }

        $report = $installer->run($request);

        $this->newLine();
        $this->table(['Step', 'Result'], $report->rows);

        foreach ($report->notes as $message) {
            $this->newLine();
            $this->line($message);
        }

        $this->newLine();

        if ($report->failed) {
            $this->components->error('Filament Chatter was only partly installed.');

            return self::FAILURE;
        }

        $this->components->info('Filament Chatter is installed.');

        // @codeCoverageIgnoreStart
        if ($this->input->isInteractive() && confirm('Star coolsam726/filament-chatter on GitHub?', false)) {
            $url = 'https://github.com/coolsam726/filament-chatter';
            note($url);
            $this->openBrowser($url);
        }
        // @codeCoverageIgnoreEnd

        return self::SUCCESS;
    }

    protected function installer(): Installer
    {
        return new Installer(
            scanner: new ApplicationScanner(base_path()),
            publishConfig: function (bool $force): void {
                $parameters = ['--tag' => 'filament-chatter-config'];

                if ($force) {
                    $parameters['--force'] = true;
                }

                $this->callSilently('vendor:publish', $parameters);
            },
            publishMigrations: function (): void {
                $this->callSilently('vendor:publish', [
                    '--tag' => 'filament-chatter-migrations',
                ]);
            },
            migrate: fn (): int => $this->call('migrate', [
                '--force' => true,
            ]),
        );
    }

    /**
     * OS-specific browser launch after an optional star prompt.
     *
     * @codeCoverageIgnore
     */
    private function openBrowser(string $url): void
    {
        if (PHP_OS_FAMILY === 'Windows') {
            pclose(popen('start "" '.escapeshellarg($url), 'r'));

            return;
        }

        $binary = PHP_OS_FAMILY === 'Darwin' ? 'open' : 'xdg-open';
        exec($binary.' '.escapeshellarg($url).' > /dev/null 2>&1 &');
    }
}
