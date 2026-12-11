<?php

declare(strict_types=1);

namespace FilamentChatter\Installation;

class ResourcePlan
{
    /**
     * @param  array<int, string>  $features
     * @param  array<int, string>  $tracked
     * @param  array<int, string>  $subscribeUsers
     */
    public function __construct(
        public string $path,
        public string $class,
        public array $features,
        public array $tracked,
        public bool $subscribeOnCreate,
        public array $subscribeUsers,
        public bool $attachmentsOpen,
        public string $pages,
    ) {}

    public function method(): string
    {
        $calls = ['$chatter'];

        if ($this->tracked !== []) {
            $fields = implode(', ', array_map(fn (string $field): string => var_export($field, true), $this->tracked));
            $calls[] = "->track([{$fields}])";
        }

        foreach (['messages', 'notes', 'followers', 'activities'] as $feature) {
            $calls[] = in_array($feature, $this->features, true)
                ? "->{$feature}()"
                : "->{$feature}(false)";
        }

        if (in_array('files', $this->features, true)) {
            $calls[] = $this->attachmentsOpen ? '->attachments(open: true)' : '->attachments()';
        } else {
            $calls[] = '->withoutAttachments()';
        }

        if ($this->subscribeOnCreate) {
            $calls[] = '->subscribeOnCreate()';
        }

        if ($this->subscribeUsers !== []) {
            $fields = implode(', ', array_map(fn (string $field): string => var_export($field, true), $this->subscribeUsers));
            $calls[] = "->subscribeUsers({$fields})";
        }

        $body = '        return '.$calls[0];

        if (count($calls) === 1) {
            return <<<PHP
    public static function chatter(Chatter \$chatter): Chatter
    {
        return \$chatter;
    }
PHP;
        }

        $last = array_key_last($calls);

        foreach ($calls as $index => $call) {
            if ($index === 0) {
                continue;
            }

            $body .= "\n            ".$call.($index === $last ? ';' : '');
        }

        return <<<PHP
    public static function chatter(Chatter \$chatter): Chatter
    {
{$body}
    }
PHP;
    }
}
