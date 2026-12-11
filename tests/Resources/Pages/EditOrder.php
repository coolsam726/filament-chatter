<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Tests\Resources\Pages;

use Coolsam\Chatter\Resources\Pages\ChatterEditRecord;
use Coolsam\Chatter\Tests\Resources\OrderResource;

class EditOrder extends ChatterEditRecord
{
    protected static string $resource = OrderResource::class;
}
