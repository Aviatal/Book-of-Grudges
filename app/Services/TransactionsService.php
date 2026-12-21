<?php

namespace App\Services;

use App\Exceptions\NotEnoughMoneyException;
use App\Models\Hero;
use App\Models\HeroInventory;
use App\Models\MarketplaceItem;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

class TransactionsService
{
    /**
     * Pobiera opłatę i wydaje przedmiot. $keep = false oznacza zwykły towar zużyty od razu.
     *
     * @throws NotEnoughMoneyException
     * @throws \Throwable
     */
    public function equipMarketplaceItem(Hero $hero, int $itemId, int $price, string $customName, bool $keep): array
    {
        return DB::transaction(function () use ($hero, $itemId, $price, $customName, $keep) {
            $marketplaceItem = MarketplaceItem::query()->findOrFail($itemId);
            $hero->pay($price);

            $item = match ($marketplaceItem->tradeable_type) {
                'App\Models\Armor' => $this->giveArmor($hero, $marketplaceItem),
                'App\Models\Weapon' => $this->giveWeapon($hero, $marketplaceItem, $customName),
                'App\Models\CommonItems' => [
                    'item' => $keep ? $this->addToInventory($hero, $customName, $marketplaceItem->tradeable->getAttribute('loading')) : null,
                    'type' => 'marketplace',
                ],
                default => throw new BadRequestHttpException('Unknown item type: '.$marketplaceItem->tradeable_type),
            };

            return [
                'item' => $item,
                'wealth' => [
                    'goldCrowns' => $hero->gold_crowns,
                    'silverShillings' => $hero->silver_shillings,
                    'brassPennies' => $hero->brass_pennies,
                ],
            ];
        });
    }

    private function giveArmor(Hero $hero, MarketplaceItem $marketplaceItem): array
    {
        $armor = $marketplaceItem->tradeable;
        $armor->loadMissing('locations');

        if (DB::table('hero_armors')->where('hero_id', $hero->id)->where('armor_id', $armor->id)->exists()) {
            return [
                'message' => 'Już nosisz taką zbroję! Dodano ją do ekwipunku.',
                'item' => $this->addToInventory($hero, $armor->name, $armor->loading),
                'type' => 'marketplace',
            ];
        }
        $hero->armors()->syncWithoutDetaching($armor->id);

        return ['item' => $armor, 'type' => 'armor'];
    }

    private function giveWeapon(Hero $hero, MarketplaceItem $marketplaceItem, string $customName): array
    {
        $weapon = $marketplaceItem->tradeable;
        $weapon->loadMissing('traits');

        if (DB::table('hero_weapons')->where('hero_id', $hero->id)->where('weapon_id', $weapon->id)->exists()) {
            return [
                'message' => 'Już posiadasz taką broń! Broń została schowana do ekwipunku',
                'item' => $this->addToInventory($hero, $weapon->name.' '.$customName, $weapon->loading),
                'type' => 'marketplace',
            ];
        }
        $hero->weapons()->syncWithoutDetaching([$weapon->id => ['additional_weapon_name' => $customName]]);

        return [
            'item' => [
                'id' => $weapon->id,
                'is_ranged' => $weapon->is_ranged,
                'name' => $weapon->name,
                'loading' => $weapon->loading,
                'category' => $weapon->category,
                'power' => $weapon->power,
                'short_range' => $weapon->short_range,
                'long_range' => $weapon->long_range,
                'reload_time' => $weapon->reload_time,
                'traits' => $weapon->traits,
                'pivot' => ['additional_weapon_name' => $customName],
            ],
            'type' => 'weapon',
        ];
    }

    private function addToInventory(Hero $hero, string $name, mixed $loading): HeroInventory
    {
        return HeroInventory::query()->create(['hero_id' => $hero->id, 'name' => $name, 'loading' => $loading]);
    }
}
