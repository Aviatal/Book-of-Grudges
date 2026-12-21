<?php

namespace App\Services;

use App\Models\Hero;
use App\Models\HeroNotification;
use App\Models\MarketplaceItem;
use Illuminate\Http\Request;

class PurchaseService
{
    public function __construct(private readonly HeroNotificationService $notificationService) {}

    public function sendPurchaseToPlayer(Request $request, int $campaignId): void
    {
        $hero = Hero::where('campaign_id', $campaignId)->findOrFail($request->input('hero_id'));
        $item = MarketplaceItem::findOrFail($request->input('item_id'));
        $customName = $request->input('custom_name') ?: $item->tradeable->name;

        $this->notificationService->send($hero->id, HeroNotification::TYPE_PURCHASE, [
            'item_id' => $item->id,
            'price' => max(0, $request->integer('price')),
            'custom_name' => $customName,
            'consumable' => $item->tradeable_type === 'App\Models\CommonItems',
        ]);
    }
}
