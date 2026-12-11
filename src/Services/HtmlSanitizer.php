<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Services;

use Symfony\Component\HtmlSanitizer\HtmlSanitizer as SymfonySanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

class HtmlSanitizer
{
    protected SymfonySanitizer $sanitizer;

    public function __construct()
    {
        $config = (new HtmlSanitizerConfig)
            ->allowSafeElements()
            ->allowElement('span', ['data-type', 'data-id', 'data-label', 'data-char', 'class'])
            ->allowElement('a', ['href', 'title', 'data-type', 'data-id', 'data-label', 'data-char'])
            ->allowAttribute('data-type', ['span', 'a'])
            ->allowAttribute('data-id', ['span', 'a'])
            ->allowAttribute('data-label', ['span', 'a'])
            ->allowAttribute('data-char', ['span', 'a']);

        $this->sanitizer = new SymfonySanitizer($config);
    }

    public function clean(?string $html): string
    {
        $html = (string) $html;

        if (trim($html) === '') {
            return '';
        }

        if ($html === strip_tags($html)) {
            $html = '<p>'.nl2br(e($html)).'</p>';
        }

        return $this->sanitizer->sanitize($html);
    }
}
