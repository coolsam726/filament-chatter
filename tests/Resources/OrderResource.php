<?php

declare(strict_types=1);

namespace FilamentChatter\Tests\Resources;

use Filament\Resources\Resource;
use FilamentChatter\Chatter\Chatter;
use FilamentChatter\Resources\Concerns\HasChatter;
use FilamentChatter\Tests\Models\Order;

class OrderResource extends Resource
{
    use HasChatter;

    protected static ?string $model = Order::class;

    public static function chatter(Chatter $chatter): Chatter
    {
        return $chatter
            ->track(['reference', 'status', 'assignee_id', 'customer_id', 'total'])
            ->trackMoney('total', 'currency')
            ->subtype(
                'confirmed',
                'Order confirmed',
                default: true,
                when: fn (Order $order, array $before): bool => ($before['status'] ?? null) !== 'confirmed' && $order->status === 'confirmed',
            )
            ->subscribeOnCreate()
            ->subscribeUsers('assignee_id')
            ->suggestRecipients('customer_id')
            ->messages()
            ->notes()
            ->followers()
            ->activities()
            ->attachments(open: true)
            ->reloadRecordOnPost();
    }
}
