<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Http\Controllers;

use Coolsam\Chatter\Models\Attachment;
use Coolsam\Chatter\Services\ChatterAuthorizer;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AttachmentController
{
    public function download(Attachment $attachment, ChatterAuthorizer $authorizer): StreamedResponse
    {
        $this->authorize($attachment, $authorizer);

        return Storage::disk($attachment->disk)->download($attachment->path, $attachment->name);
    }

    public function preview(Attachment $attachment, ChatterAuthorizer $authorizer): Response | StreamedResponse
    {
        $this->authorize($attachment, $authorizer);
        abort_unless($attachment->isPreviewable(), 404);

        $filename = str_replace(['"', "\r", "\n"], '', (string) $attachment->name);

        return Storage::disk($attachment->disk)->response($attachment->path, $attachment->name, [
            'Content-Type' => $attachment->mime ?: 'application/octet-stream',
            'Content-Disposition' => 'inline; filename="'.$filename.'"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    protected function authorize(Attachment $attachment, ChatterAuthorizer $authorizer): void
    {
        $subject = $attachment->subject;
        abort_unless($subject !== null && $authorizer->canView(auth()->user(), $subject), 403);
    }
}
