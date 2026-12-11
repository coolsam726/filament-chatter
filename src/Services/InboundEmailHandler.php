<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Services;

use Coolsam\Chatter\Chatter\ChatterSettings;
use Coolsam\Chatter\Models\Alias;
use Coolsam\Chatter\Models\Message;
use Coolsam\Chatter\Support\ActorRef;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class InboundEmailHandler
{
    public function ingest(string $raw): ?Message
    {
        $parsed = $this->parse($raw);
        $from = $parsed['from_email'] ?? null;

        if ($from === null) {
            return null;
        }

        $sender = $this->resolveSender($from, $parsed['from_name'] ?? $from);
        $existing = $this->matchThread($parsed);

        if ($existing instanceof Message && $existing->subject instanceof Model) {
            $record = $existing->subject;

            if (method_exists($record, 'chatterUpdateFromEmail')) {
                $record->chatterUpdateFromEmail($parsed);
                $record->refresh();
            }

            $message = $record->chatter()->post(
                $parsed['body'] !== '' ? $parsed['body'] : '(empty message)',
                recipients: [],
                subject: $parsed['subject'] ?? null,
                parent: $existing,
                kind: 'email',
                author: $sender,
                emailFrom: $from,
                authorize: false,
            );

            if ($sender instanceof Model) {
                $record->chatter()->subscribe($sender);
            }

            return $message;
        }

        $alias = $this->matchAlias($parsed['to'] ?? []);

        if ($alias === null) {
            return null;
        }

        if (! $this->allows($alias, $sender, $from)) {
            return null;
        }

        $record = $this->recordForAlias($alias, $parsed, $sender);

        if (! $record instanceof Model) {
            return null;
        }

        $message = $record->chatter()->post(
            $parsed['body'] !== '' ? $parsed['body'] : '(empty message)',
            subject: $parsed['subject'] ?? null,
            kind: 'email',
            author: $sender,
            emailFrom: $from,
            authorize: false,
        );

        if ($sender instanceof Model) {
            $record->chatter()->subscribe($sender);
        }

        return $message;
    }

    /**
     * @return array{from_email: ?string, from_name: ?string, subject: ?string, body: string, message_id: ?string, in_reply_to: ?string, references: ?string, to: array<int, string>}
     */
    public function parse(string $raw): array
    {
        $split = preg_split("/\r?\n\r?\n/", $raw, 2);
        $header = $split[0] ?? '';
        $body = trim($split[1] ?? '');
        $headers = [];
        $current = null;

        foreach (preg_split("/\r?\n/", $header) ?: [] as $line) {
            if (preg_match('/^([A-Za-z0-9\-]+):\s*(.*)$/', $line, $matches) === 1) {
                $current = strtolower($matches[1]);
                $headers[$current] = $matches[2];
            } elseif ($current !== null) {
                $headers[$current] .= ' '.trim($line);
            }
        }

        $from = $this->address($headers['from'] ?? '');

        return [
            'from_email' => $from['email'],
            'from_name' => $from['name'],
            'subject' => $headers['subject'] ?? null,
            'body' => $body,
            'message_id' => $headers['message-id'] ?? null,
            'in_reply_to' => $headers['in-reply-to'] ?? null,
            'references' => $headers['references'] ?? null,
            'to' => $this->addresses($headers['to'] ?? ''),
        ];
    }

    /**
     * @param  array{message_id: ?string, in_reply_to: ?string, references: ?string, to: array<int, string>}  $parsed
     */
    protected function matchThread(array $parsed): ?Message
    {
        $candidates = array_filter([
            $parsed['in_reply_to'] ?? null,
            $parsed['references'] ?? null,
        ]);

        foreach ($candidates as $header) {
            if (preg_match_all('/<([^>]+)>/', (string) $header, $matches) !== false) {
                foreach ($matches[1] as $id) {
                    $message = Message::query()->where('email_message_id', '<'.$id.'>')->orWhere('email_message_id', $id)->first();

                    if ($message instanceof Message) {
                        return $message;
                    }

                    if (str_starts_with($id, 'reply+')) {
                        $uuid = Str::before(Str::after($id, 'reply+'), '@');
                        $message = Message::query()->where('uuid', $uuid)->first();

                        if ($message instanceof Message) {
                            return $message;
                        }
                    }
                }
            }
        }

        foreach ($parsed['to'] as $address) {
            $local = Str::before($address, '@');

            if (str_starts_with($local, 'reply+')) {
                $message = Message::query()->where('uuid', Str::after($local, 'reply+'))->first();

                if ($message instanceof Message) {
                    return $message;
                }
            }
        }

        return null;
    }

    /**
     * @param  array<int, string>  $to
     */
    protected function matchAlias(array $to): ?Alias
    {
        foreach ($to as $address) {
            $alias = Alias::query()->where('local_part', Str::before($address, '@'))->first();

            if ($alias instanceof Alias) {
                return $alias;
            }
        }

        return null;
    }

    protected function allows(Alias $alias, ?Model $sender, string $from): bool
    {
        return match ($alias->policy) {
            'followers' => $sender instanceof Model && $alias->subject_id !== null && $alias->subject instanceof Model
                && $alias->subject->chatter()->followers()->contains(fn (Model $actor): bool => ActorRef::key($actor) === ActorRef::key($sender)),
            'contacts' => $sender instanceof Model,
            default => true,
        };
    }

    /**
     * @param  array<string, mixed>  $parsed
     */
    protected function recordForAlias(Alias $alias, array $parsed, ?Model $sender): ?Model
    {
        if ($alias->subject_id !== null && $alias->subject instanceof Model) {
            $pinned = $alias->subject;
            $target = $alias->target_subject_type;

            if ($target === '' || $target === $pinned::class || $target === $pinned->getMorphClass()) {
                return $pinned;
            }
        }

        $class = $alias->target_subject_type;

        if (! class_exists($class) || ! is_subclass_of($class, Model::class)) {
            return null;
        }

        if (method_exists($class, 'chatterCreateFromEmail')) {
            $record = $class::chatterCreateFromEmail($parsed, $alias);

            return $record instanceof Model ? $record : null;
        }

        $defaults = $alias->alias_defaults ?? [];

        if (! isset($defaults['name']) && filled($parsed['subject'] ?? null)) {
            $defaults['name'] = $parsed['subject'];
        }

        if ($sender instanceof Model && $alias->owner_id === null) {
            // Owner stays unset. The created record uses alias defaults only.
        }

        return $class::query()->create($defaults);
    }

    protected function resolveSender(string $email, string $name): ?Model
    {
        if (ChatterSettings::$resolveSender instanceof \Closure) {
            $resolved = (ChatterSettings::$resolveSender)($email, $name);

            if ($resolved instanceof Model) {
                return $resolved;
            }
        }

        $userModel = config('auth.providers.users.model');

        if (is_string($userModel) && class_exists($userModel) && is_subclass_of($userModel, Model::class)) {
            $user = $userModel::query()->where('email', $email)->first();

            if ($user instanceof Model) {
                return $user;
            }
        }

        $contactModel = ChatterSettings::$externalContactModel;

        if (is_string($contactModel) && class_exists($contactModel) && is_subclass_of($contactModel, Model::class)) {
            return $contactModel::query()->firstOrCreate(
                [ChatterSettings::$externalContactEmail => $email],
                [ChatterSettings::$externalContactName => $name],
            );
        }

        return null;
    }

    /**
     * @return array{email: ?string, name: ?string}
     */
    protected function address(string $value): array
    {
        if (preg_match('/^\s*"?([^"<]*)"?\s*<([^>]+)>/', $value, $matches) === 1) {
            return [
                'name' => trim($matches[1]) !== '' ? trim($matches[1]) : null,
                'email' => strtolower(trim($matches[2])),
            ];
        }

        if (preg_match('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', $value, $matches) === 1) {
            return ['name' => null, 'email' => strtolower($matches[0])];
        }

        return ['name' => null, 'email' => null];
    }

    /**
     * @return array<int, string>
     */
    protected function addresses(string $value): array
    {
        preg_match_all('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', $value, $matches);

        return array_values(array_unique(array_map('strtolower', $matches[0] ?? [])));
    }
}
