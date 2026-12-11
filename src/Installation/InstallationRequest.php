<?php

declare(strict_types=1);

namespace FilamentChatter\Installation;

class InstallationRequest
{
    public bool $publishConfig = true;

    public bool $overwriteConfig = false;

    public bool $publishMigrations = true;

    public bool $migrate = true;

    public bool $writeConfigValues = false;

    public string $systemAuthor = 'System';

    public ?string $mailDomain = null;

    public ?string $inboundToken = null;

    public bool $writeInboundToken = false;

    public int $rateLimit = 30;

    public bool $forceQueue = false;

    public int $immediateThreshold = 50;

    /**
     * Panel provider files to update. Null registers every provider that was found.
     *
     * @var array<int, string>|null
     */
    public ?array $panels = null;

    public bool $settingsNavigation = true;

    /**
     * @var array<int, array{alias: string, class: string, columns: array<int, string>}>
     */
    public array $mentionables = [];

    public ?string $externalContact = null;

    public string $externalContactEmail = 'email';

    public string $externalContactName = 'name';

    /**
     * @var array<int, string>
     */
    public array $models = [];

    /**
     * @var array<int, ResourcePlan>
     */
    public array $resources = [];

    public static function unattended(): self
    {
        return new self;
    }
}
