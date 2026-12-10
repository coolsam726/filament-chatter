<?php

declare(strict_types=1);

namespace FilamentChatter\Chatter;

use Closure;

class ChatterSettings
{
    public static string $systemAuthor = 'System';

    public static ?Closure $internalUsing = null;

    public static ?string $mailDomain = null;

    public static bool $settingsNavigation = true;

    public static ?Closure $channelMentions = null;

    public static ?string $assistant = null;

    public static ?string $translator = null;

    /**
     * @var array<int, class-string>
     */
    public static array $channels = [];

    /**
     * @var array<string, array{model: class-string, columns: array<int, string>}>
     */
    public static array $mentionables = [];

    public static ?Closure $canMention = null;

    public static ?Closure $resolveSender = null;

    public static ?string $externalContactModel = null;

    public static string $externalContactEmail = 'email';

    public static string $externalContactName = 'name';

    public static ?Closure $resolveHostIps = null;

    public static ?Closure $notificationActions = null;

    public static function reset(): void
    {
        self::$systemAuthor = (string) config('chatter.system_author', 'System');
        self::$internalUsing = null;
        self::$mailDomain = config('chatter.mail_domain');
        self::$settingsNavigation = true;
        self::$channelMentions = null;
        self::$assistant = null;
        self::$translator = null;
        self::$channels = [];
        self::$mentionables = [];
        self::$canMention = null;
        self::$resolveSender = null;
        self::$externalContactModel = null;
        self::$externalContactEmail = 'email';
        self::$externalContactName = 'name';
        self::$resolveHostIps = null;
        self::$notificationActions = null;
    }
}
