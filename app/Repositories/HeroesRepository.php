<?php

namespace App\Repositories;

use App\Models\Characteristic;
use App\Models\Hero;
use App\Support\SpellCasting;
use Auth;
use DB;
use Illuminate\Support\Collection;

class HeroesRepository
{
    public function getHero(int $userId, int $campaignId): ?Hero
    {
        if ($userId !== Auth::user()->getAuthIdentifier()) {
            abort(404);
        }

        $hero = Hero::with([
            'previousProfession', 'currentProfession', 'description',
            'characteristic', 'coldWeapons.traits', 'rangedWeapons.traits', 'armors.locations',
            'skills', 'talents', 'inventory',
        ])
            ->where('user_id', $userId)
            ->where('campaign_id', $campaignId)
            ->first();

        // Nie relacja `spells`: ona nie widzi zdolności zapisanej ogólnie z dopiskiem
        $hero?->setRelation('spells', SpellCasting::knownSpells($hero));

        return $hero;
    }
    public function getHeroes(int $campaignId, array $select = ['*'], bool $onlyActive = true): Collection
    {
        return Hero::select($select)
            ->where('campaign_id', $campaignId)
            ->when($onlyActive, fn($query) => $query->onlyActiveUsers())
            ->get();
    }
    public function spendFortunePoint(Hero $hero): void
    {
        $hero->decrement('fortune_points');
    }
    public function spendFatePoint(Hero $hero): void
    {
        $hero->characteristic()->updateExistingPivot(Characteristic::FATE_POINTS_CHARACTERISTIC_ID, [
            'advancement' => DB::raw('advancement - 1')
        ]);
    }
}
