<?php

declare(strict_types=1);

namespace FilamentChatter\Http\Controllers;

use FilamentChatter\Models\Attachment;
use FilamentChatter\Services\ChatterAuthorizer;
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

        return Storage::disk($attachment->disk)->response($attachment->path, $attachment->name, [
            'Content-Type' => $attachment->mime ?: 'application/octet-stream',
        ]);
    }

    protected function authorize(Attachment $attachment, ChatterAuthorizer $authorizer): void
    {
        $subject = $attachment->subject;
        abort_unless($subject !== null && $authorizer->canView(auth()->user(), $subject), 403);
    }
}
