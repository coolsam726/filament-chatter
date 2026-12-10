<?php

declare(strict_types=1);

namespace FilamentChatter\Services;

use FilamentChatter\Chatter\Chatter;
use FilamentChatter\Chatter\ChatterRegistry;
use FilamentChatter\Chatter\ChatterSettings;
use FilamentChatter\Models\Message;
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

        return Gate::forUser($user)->check('view', $record);
    }

    public function canPost(?Authenticatable $user, Model $record): bool
    {
        if ($user === null) {
            return false;
        }

        if ($this->policyAllows($user, $record, 'postChatter')) {
            return true;
        }

        $ability = ChatterRegistry::get($record)?->postAbility ?? 'update';

        return Gate::forUser($user)->check($ability, $record);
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
