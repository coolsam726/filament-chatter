<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Installation;

class PhpSource
{
    /**
     * @return array{status: string, contents: string}
     */
    public static function insertPlugin(string $contents, string $expression): array
    {
        if (preg_match('/\bChatterPlugin::/', $contents) === 1) {
            return ['status' => 'already', 'contents' => $contents];
        }

        if (preg_match('/function\s+panel\s*\(/', $contents, $method, PREG_OFFSET_CAPTURE) !== 1) {
            return ['status' => 'unsupported', 'contents' => $contents];
        }

        $slice = substr($contents, $method[0][1]);

        if (preg_match('/^([ \t]*)return[ \t]+\$panel\b([ \t]*->)?/m', $slice, $match, PREG_OFFSET_CAPTURE) !== 1) {
            return ['status' => 'unsupported', 'contents' => $contents];
        }

        $newline = self::newline($contents);
        $indent = $match[1][0];
        $hasChain = isset($match[2][0]) && str_contains($match[2][0], '->');
        $replacement = $indent.'return $panel'.$newline.self::pluginInvocation($expression, $indent, $newline);

        if ($hasChain) {
            $replacement .= $newline.$indent.'    ->';
        }

        $start = $method[0][1] + $match[0][1];
        $updated = substr($contents, 0, $start).$replacement.substr($contents, $start + strlen($match[0][0]));

        return [
            'status' => 'installed',
            'contents' => self::addImport($updated, 'Coolsam\Chatter\\ChatterPlugin'),
        ];
    }

    public static function addClassTrait(string $contents, string $trait, string $import): string
    {
        $open = self::classOpen($contents);
        $close = self::classClose($contents, $open);

        if ($open === null || $close === null) {
            return $contents;
        }

        $body = substr($contents, $open + 1, $close - $open - 1);

        if (preg_match('/\buse\s+[^;{]*\b'.preg_quote($trait, '/').'\b/', $body) === 1) {
            return $contents;
        }

        $newline = self::newline($contents);
        $indent = self::indent($body);
        $contents = self::addImport($contents, $import);
        $open = self::classOpen($contents);
        $close = self::classClose($contents, $open);

        // @codeCoverageIgnoreStart
        // Defensive: addImport only prepends use/namespace lines and cannot unbalance braces after a successful first parse.
        if ($open === null || $close === null) {
            return $contents;
        }
        // @codeCoverageIgnoreEnd

        $body = substr($contents, $open + 1, $close - $open - 1);
        $statement = $newline.$indent.'use '.$trait.';';

        if (preg_match('/^((?:\r?\n[ \t]*use\s+[^;]+;)+)/', $body, $uses) === 1) {
            $position = $open + 1 + strlen($uses[1]);

            return substr($contents, 0, $position).$statement.substr($contents, $position);
        }

        return substr($contents, 0, $open + 1).$statement.$newline.substr($contents, $open + 1);
    }

    public static function insertChatterMethod(string $contents, string $method): string
    {
        $contents = self::addClassTrait($contents, 'HasChatter', 'Coolsam\Chatter\\Resources\\Concerns\\HasChatter');

        if (preg_match('/function\s+chatter\s*\(/', $contents) === 1) {
            return $contents;
        }

        $contents = self::addImport($contents, 'Coolsam\Chatter\\Chatter\\Chatter');

        $close = self::classClose($contents, self::classOpen($contents));

        if ($close === null) {
            return $contents;
        }

        $newline = self::newline($contents);

        return substr($contents, 0, $close).$newline.$method.$newline.substr($contents, $close);
    }

    public static function preferChatterPage(string $contents, string $page): string
    {
        $from = $page === 'edit' ? 'EditRecord' : 'ViewRecord';
        $to = $page === 'edit' ? 'ChatterEditRecord' : 'ChatterViewRecord';
        $import = 'Coolsam\Chatter\\Resources\\Pages\\'.$to;

        if (preg_match('/class\s+\w+\s+extends\s+(?:\\\\?[\w\\\\]+\\\\)?'.preg_quote($to, '/').'\b/', $contents) === 1) {
            return $contents;
        }

        $pattern = '/class\s+(\w+)\s+extends\s+(?:\\\\?Filament\\\\Resources\\\\Pages\\\\)?'.preg_quote($from, '/').'\b/';

        if (preg_match($pattern, $contents) === 1) {
            $updated = preg_replace($pattern, 'class $1 extends '.$to, $contents, 1) ?? $contents;
            $updated = self::removeImport($updated, 'Filament\\Resources\\Pages\\'.$from);

            return self::addImport($updated, $import);
        }

        return self::addClassTrait($contents, 'HasChatterPanel', 'Coolsam\Chatter\\Resources\\Pages\\HasChatterPanel');
    }

    public static function addImport(string $contents, string $fqcn): string
    {
        $fqcn = ltrim($fqcn, '\\');

        if (preg_match('/^use\s+'.preg_quote($fqcn, '/').'\s*;/m', $contents) === 1) {
            return $contents;
        }

        $newline = self::newline($contents);
        $statement = 'use '.$fqcn.';';

        if (preg_match_all('/^use\s+[^;]+;/m', $contents, $matches, PREG_OFFSET_CAPTURE) > 0) {
            $last = $matches[0][count($matches[0]) - 1];
            $position = $last[1] + strlen($last[0]);

            return substr($contents, 0, $position).$newline.$statement.substr($contents, $position);
        }

        if (preg_match('/^namespace\s+[^;]+;/m', $contents, $match, PREG_OFFSET_CAPTURE) === 1) {
            $position = $match[0][1] + strlen($match[0][0]);

            return substr($contents, 0, $position).$newline.$newline.$statement.substr($contents, $position);
        }

        return $statement.$newline.$contents;
    }

    public static function removeImport(string $contents, string $fqcn): string
    {
        $newline = self::newline($contents);
        $pattern = '/^use\s+'.preg_quote(ltrim($fqcn, '\\'), '/').'\s*;'.preg_quote($newline, '/').'?/m';

        return preg_replace($pattern, '', $contents, 1) ?? $contents;
    }

    private static function pluginInvocation(string $expression, string $indent, string $newline): string
    {
        $expression = str_replace("\n", $newline, $expression);

        if (! str_contains($expression, $newline)) {
            return $indent.'    ->plugin('.$expression.')';
        }

        $body = implode($newline, array_map(
            fn (string $line): string => $indent.'        '.$line,
            explode($newline, $expression),
        ));

        return $indent.'    ->plugin('.$newline.$body.','.$newline.$indent.'    )';
    }

    private static function classOpen(string $contents): ?int
    {
        if (preg_match('/\bclass\s+[A-Za-z0-9_]+[^{]*\{/', $contents, $match, PREG_OFFSET_CAPTURE) !== 1) {
            return null;
        }

        return $match[0][1] + strlen($match[0][0]) - 1;
    }

    private static function classClose(string $contents, ?int $open): ?int
    {
        if ($open === null) {
            return null;
        }

        $depth = 0;
        $length = strlen($contents);

        for ($index = $open; $index < $length; $index++) {
            if ($contents[$index] === '{') {
                $depth++;
            } elseif ($contents[$index] === '}') {
                $depth--;

                if ($depth === 0) {
                    return $index;
                }
            }
        }

        return null;
    }

    private static function indent(string $body): string
    {
        if (preg_match('/\n([ \t]+)\S/', $body, $match) === 1) {
            return $match[1];
        }

        return '    ';
    }

    private static function newline(string $contents): string
    {
        return str_contains($contents, "\r\n") ? "\r\n" : "\n";
    }
}
