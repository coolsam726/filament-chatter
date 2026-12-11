<?php

declare(strict_types=1);

namespace FilamentChatter\Console;

use FilamentChatter\Installation\ApplicationScanner;
use FilamentChatter\Installation\InstallationPrompter;
use FilamentChatter\Installation\InstallationRequest;
use FilamentChatter\Installation\Installer;
use Illuminate\Console\Command;

use function Laravel\Prompts\confirm;
use function Laravel\Prompts\note;

class InstallCommand extends Command
{
    protected $signature = 'filament-chatter:install';

    protected $description = 'Install Filament Chatter and wire panels, models, and resources';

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
            $request = (new InstallationPrompter($installer->scanner()))->ask();

            if (! $request instanceof InstallationRequest) {
                $this->components->warn('Installation cancelled. No files were changed.');

                return self::SUCCESS;
            }
        } else {
            $this->components->info('Installing Filament Chatter with the default answers.');
            $request = InstallationRequest::unattended();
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

        if ($this->input->isInteractive() && confirm('Star coolsam726/filament-chatter on GitHub?', false)) {
            $url = 'https://github.com/coolsam726/filament-chatter';
            note($url);
            $this->openBrowser($url);
        }

        return self::SUCCESS;
    }

    private function installer(): Installer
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
