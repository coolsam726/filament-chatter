<?php

declare(strict_types=1);

namespace FilamentChatter\Jobs;

use FilamentChatter\Models\LinkPreview;
use FilamentChatter\Services\LinkPreviewFetcher;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class FetchLinkPreview implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public function __construct(public int $previewId) {}

    public function handle(LinkPreviewFetcher $fetcher): void
    {
        $preview = LinkPreview::query()->find($this->previewId);

        if ($preview === null) {
            return;
        }

        $fetcher->fill($preview);
    }
}
