<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Tests\Resources;

use Coolsam\Chatter\Chatter\Chatter;
use Coolsam\Chatter\Resources\Concerns\HasChatter;
use Coolsam\Chatter\Tests\Models\Order;
use Coolsam\Chatter\Tests\Resources\Pages\EditOrder;
use Coolsam\Chatter\Tests\Resources\Pages\ListOrders;
use Coolsam\Chatter\Tests\Resources\RelationManagers\OrderItemsRelationManager;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;

class OrderResource extends Resource
{
    use HasChatter;

    protected static ?string $model = Order::class;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('reference'),
            TextInput::make('status'),
        ]);
    }

    public static function chatter(Chatter $chatter): Chatter
    {
        return $chatter
            ->track(['reference', 'status', 'assignee_id', 'customer_id', 'total'])
            ->trackMoney('total', 'currency')
            ->trackRelation('customer_id', 'name')
            ->trackRelations([
                'items' => [
                    'fields' => ['name', 'quantity', 'unit_price'],
                    'title' => 'name',
                    'label' => 'Order item',
                ],
            ])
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

    public static function getRelations(): array
    {
        return [
            OrderItemsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListOrders::route('/'),
            'edit' => EditOrder::route('/{record}/edit'),
        ];
    }
}
