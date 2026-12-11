<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Services;

use Coolsam\Chatter\Chatter\ChatterSettings;
use Coolsam\Chatter\Support\ActorRef;
use DOMDocument;
use DOMElement;
use Illuminate\Database\Eloquent\Model;

class MentionParser
{
    /**
     * @return array<int, Model>
     */
    public function modelsFromHtml(string $html): array
    {
        if (trim($html) === '' || ! str_contains($html, 'data-type')) {
            return [];
        }

        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="utf-8" ?>'.$html);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $models = [];

        foreach (['span', 'a'] as $tag) {
            foreach ($document->getElementsByTagName($tag) as $element) {
                if (! $element instanceof DOMElement || $element->getAttribute('data-type') !== 'mention') {
                    continue;
                }

                $model = $this->resolveId($element->getAttribute('data-id'));

                if ($model instanceof Model) {
                    $models[ActorRef::key($model)] = $model;
                }
            }
        }

        return array_values($models);
    }

    /**
     * @return array<int, string>
     */
    public function channelTokens(string $html): array
    {
        $text = html_entity_decode(strip_tags($html));

        preg_match_all('/(?:^|\s)#([\w\-]+)/u', $text, $matches);

        return array_values(array_unique($matches[1] ?? []));
    }

    public function resolveId(string $id): ?Model
    {
        if (! str_contains($id, ':')) {
            return null;
        }

        [$alias, $key] = explode(':', $id, 2);
        $definition = ChatterSettings::$mentionables[$alias] ?? null;

        if ($definition === null) {
            return null;
        }

        /** @var class-string<Model> $class */
        $class = $definition['model'];

        if (! class_exists($class) || ! is_subclass_of($class, Model::class)) {
            return null;
        }

        return $class::query()->find($key);
    }
}
