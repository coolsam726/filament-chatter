<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Tests\Resources\Pages;

use Illuminate\Contracts\View\View;

class ViewTicketWithPreview extends ViewTicket
{
    public bool $previewAsView = false;

    public function sidePanePreview(): View|string|null
    {
        if ($this->previewAsView) {
            return view('chatter-preview-probe');
        }

        return '<div class="preview-probe">Ticket preview</div>';
    }
}
