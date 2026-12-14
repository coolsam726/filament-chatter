<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Services;

use Coolsam\Chatter\Chatter\Chatter;
use Coolsam\Chatter\Chatter\ChatterRegistry;
use Coolsam\Chatter\Chatter\ChatterSettings;
use Coolsam\Chatter\Models\Message;
use Filament\Exceptions\NoDefaultPanelSetException;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;

class ChatterAuthorizer
{
    public function canView(?Authenticatable $user, Model $record): bool
    {
        if ($user === null) {
            return false;
        }

        if ($this->policyAllows($user, $record, 'viewChatter')) {
            return true;
        }

        // Gate::check() denies a missing view() method. Filament allows that
        // view unless strict authorization is on, and the record page uses
        // Filament's check. Follow that so the chatter panel does not 403 a
        // record the view page is allowed to open.
        return $this->filamentAllows($user, $record, 'view');
    }

    public function canPost(?Authenticatable $user, Model $record): bool
    {
        if ($user === null) {
            return false;
        }

        $policy = Gate::getPolicyFor($record);

        if ($policy !== null && method_exists($policy, 'postChatter')) {
            return Gate::forUser($user)->check('postChatter', $record);
        }

        // Gate::check() denies a missing update() method. Filament still opens
        // the record unless strict authorization is on. Follow that, the same
        // way canView() does, so the composer is on the pages the user can open.
        $configuration = ChatterRegistry::get($record);
        $ability = $configuration !== null ? $configuration->postAbility : 'update';

        return $this->filamentAllows($user, $record, $ability);
    }

    public function canPostNote(?Authenticatable $user, Model $record): bool
    {
        return $this->canPost($user, $record) && $this->isInternal($user);
    }

    public function canViewInternal(?Authenticatable $user, Model $record): bool
    {
        if (! $this->isInternal($user)) {
            return false;
        }

        return $this->canView($user, $record);
    }

    public function canManageFollowers(?Authenticatable $user, Model $record): bool
    {
        if ($user === null) {
            return false;
        }

        if ($this->policyAllows($user, $record, 'manageChatterFollowers')) {
            return true;
        }

        return Gate::forUser($user)->check('update', $record);
    }

    public function canEditMessage(?Authenticatable $user, Message $message): bool
    {
        if ($user === null) {
            return false;
        }

        if ($this->policyAllows($user, $message, 'updateAny')) {
            return true;
        }

        return $this->isAuthor($user, $message);
    }

    public function canDeleteMessage(?Authenticatable $user, Message $message): bool
    {
        if ($user === null) {
            return false;
        }

        if ($this->policyAllows($user, $message, 'deleteAny')) {
            return true;
        }

        return $this->isAuthor($user, $message);
    }

    public function canMention(?Authenticatable $user, Model $target): bool
    {
        if ($user === null) {
            return false;
        }

        if (ChatterSettings::$canMention instanceof \Closure) {
            return (bool) (ChatterSettings::$canMention)($user, $target);
        }

        $policy = Gate::getPolicyFor($target);

        if ($policy !== null && method_exists($policy, 'view')) {
            return Gate::forUser($user)->check('view', $target);
        }

        return true;
    }

    public function isInternal(?Authenticatable $user): bool
    {
        if (! $user instanceof Model) {
            return false;
        }

        if (ChatterSettings::$internalUsing instanceof \Closure) {
            return (bool) (ChatterSettings::$internalUsing)($user);
        }

        if (array_key_exists('is_internal', $user->getAttributes())) {
            return (bool) $user->getAttribute('is_internal');
        }

        return true;
    }

    public function configuration(Model $record): ?Chatter
    {
        return ChatterRegistry::get($record);
    }

    protected function filamentAllows(Authenticatable $user, Model $record, string $ability): bool
    {
        $policy = Gate::getPolicyFor($record);

        if ($policy !== null && method_exists($policy, $ability)) {
            return Gate::forUser($user)->check($ability, $record);
        }

        if ($this->authorizationIsStrict()) {
            return false;
        }

        $gate = Gate::forUser($user);
        $callBeforeCallbacks = \Closure::bind(
            fn (Authenticatable $user, string $ability, array $arguments) => $this->callBeforeCallbacks($user, $ability, $arguments),
            $gate,
            $gate,
        );
        $response = $callBeforeCallbacks($user, $ability, [$record]);

        if (($response !== null) && (! $response)) {
            return false;
        }

        if ($response instanceof Response) {
            return $response->allowed();
        }

        return true;
    }

    protected function authorizationIsStrict(): bool
    {
        // @codeCoverageIgnoreStart
        // Filament is a hard dependency; this guard is for non-Filament hosts only.
        if (! class_exists(Filament::class)) {
            return false;
        }
        // @codeCoverageIgnoreEnd

        // isAuthorizationStrict() does not declare NoDefaultPanelSetException, but
        // resolving the default panel can still throw when none is configured.
        try {
            return Filament::isAuthorizationStrict();
        } catch (\Throwable $exception) {
            if ($exception instanceof NoDefaultPanelSetException) {
                return false;
            }

            // @codeCoverageIgnoreStart
            // Unexpected failures from Filament panel resolution should surface.
            throw $exception;
            // @codeCoverageIgnoreEnd
        }
    }

    protected function isAuthor(Authenticatable $user, Message $message): bool
    {
        if (! $user instanceof Model || $message->author_id === null) {
            return false;
        }

        return $message->author_type === $user->getMorphClass()
            && (string) $message->author_id === (string) $user->getKey();
    }

    protected function policyAllows(Authenticatable $user, Model $model, string $ability): bool
    {
        $policy = Gate::getPolicyFor($model);

        if ($policy === null || ! method_exists($policy, $ability)) {
            return false;
        }

        return Gate::forUser($user)->check($ability, $model);
    }
}
