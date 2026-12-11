<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $email
 * @property string|null $reason
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Blacklist extends Model
{
    protected $table = 'chatter_blacklists';

    protected $guarded = [];

    public static function normalize(string $email): string
    {
        return strtolower(trim($email));
    }

    public static function contains(?string $email): bool
    {
        if ($email === null || trim($email) === '') {
            return false;
        }

        return static::query()->where('email', static::normalize($email))->exists();
    }
}
