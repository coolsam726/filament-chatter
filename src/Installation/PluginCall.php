<?php

declare(strict_types=1);

namespace FilamentChatter\Installation;

class PluginCall
{
    public static function expression(InstallationRequest $request): string
    {
        $lines = ['ChatterPlugin::make()'];

        if ($request->systemAuthor !== 'System') {
            $lines[] = '->systemAuthor('.var_export($request->systemAuthor, true).')';
        }

        if ($request->mailDomain !== null && $request->mailDomain !== '') {
            $lines[] = '->mailDomain('.var_export($request->mailDomain, true).')';
        }

        if (! $request->settingsNavigation) {
            $lines[] = '->settingsNavigation(false)';
        }

        foreach ($request->mentionables as $mentionable) {
            $class = '\\'.ltrim($mentionable['class'], '\\').'::class';
            $alias = var_export($mentionable['alias'], true);
            $columns = array_values($mentionable['columns']);

            if ($columns === ['name', 'email']) {
                $lines[] = "->mentionable({$alias}, {$class})";
            } else {
                $exported = implode(', ', array_map(fn (string $column): string => var_export($column, true), $columns));
                $lines[] = "->mentionable({$alias}, {$class}, [{$exported}])";
            }
        }

        if ($request->externalContact !== null && $request->externalContact !== '') {
            $class = '\\'.ltrim($request->externalContact, '\\').'::class';
            $lines[] = '->externalContact('
                .$class.', '
                .var_export($request->externalContactEmail, true).', '
                .var_export($request->externalContactName, true)
                .')';
        }

        if (count($lines) === 1) {
            return $lines[0];
        }

        return $lines[0]."\n    ".implode("\n    ", array_slice($lines, 1));
    }
}
