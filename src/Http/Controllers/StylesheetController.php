<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Http\Controllers;

use Coolsam\Chatter\ChatterPlugin;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class StylesheetController
{
    public function __invoke(): BinaryFileResponse
    {
        $path = ChatterPlugin::stylesheetPath();

        abort_unless(is_file($path), 404);

        return response()->file($path, [
            'Content-Type' => 'text/css; charset=UTF-8',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }
}
