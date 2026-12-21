<?php

namespace App\Repositories;

use App\Models\Characteristic;
use App\Models\Hero;
use App\Models\Race;
use App\Models\Skill;
use http\Exception\InvalidArgumentException;
use Illuminate\Auth\Access\AuthorizationException;

class CreateHeroRepository
{
    public function createHero(array $personalDetails, int $professionId, string $race, array $secondaryCharacteristics, array $money, int $campaignId, array $freeAdvance): Hero
    {
        if(!\Auth::check()) {
            throw new AuthorizationException('NIe jesteś zalogowany');
        }
        return Hero::create([
            'user_id' => \Auth::user()->getAuthIdentifier(),
            'campaign_id' => $campaignId,
            'name' => $personalDetails['name'],
            'race' => $race,
            'current_profession_id' => $professionId,
            'current_experience' => 0,
            'all_experience' => 0,
            'gold_crowns' => $money['gc'],
            'silver_shillings' => $money['ss'],
            'brass_pennies' => $money['bp'],
            'current_wounds' => $secondaryCharacteristics['wounds'] + ($freeAdvance['key'] === 'Żyw' ? 1 : 0),
            'fortune_points' => $secondaryCharacteristics['fate'] + ($freeAdvance['key'] === 'PP' ? 1 : 0),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function attachDescription(Hero $hero, array $personalDetails): void
    {
        $hero->description()->create([
            'age' => $personalDetails['age'],
            'gender' => $personalDetails['gender'],
            'eye_color' => $personalDetails['eyeColor'],
            'hair_color' => $personalDetails['hairColor'],
            'star_sign' => $personalDetails['starSign'],
            'weight' => $personalDetails['weight'],
            'height' => $personalDetails['height'],
            'siblings' => $personalDetails['siblings'],
            'place_of_birth' => $personalDetails['birthplace'],
            'distinguishing_signs' => $personalDetails['distinguishingMark'],
        ]);
    }

    public function attachCharacteristics(Hero $hero, array $primaryCharacteristics, array $secondaryCharacteristics, array $freeAdvance)
    {
        $characteristicsModels = Characteristic::all()->pluck('id', 'short_name');
        $attachData = [];
        foreach ($primaryCharacteristics as $characteristicName => $startValue) {
            $attachData[$characteristicsModels[$characteristicName]] = [
                'start_value' => $startValue,
                'advancement' => 0,
            ];
        }
        if (!isset($secondaryCharacteristics['wounds'], $secondaryCharacteristics['fate'])) {
            throw new InvalidArgumentException('Nie podano wartości dla Żywotności i/lub Punktów Przeznaczenia');
        }
        $secondaryStartValues = [
            'A' => 1,
            'Żyw' => $secondaryCharacteristics['wounds'],
            'Sz' => Race::SPEED_VALUES[$hero->race],
            'Mag' => 0,
            'PO' => 0,
            'PP' => $secondaryCharacteristics['fate'],
        ];
        foreach ($secondaryStartValues as $characteristicName => $secondaryStartValue) {
            $attachData[$characteristicsModels[$characteristicName]] = [
                'start_value' => $secondaryStartValue,
                'advancement' => 0,
            ];
        }
        // Darmowe rozwinięcie to rozwinięcie ze schematu profesji — nie podnosi wartości początkowej.
        $isPrimary = in_array(strtoupper($freeAdvance['key']), Characteristic::PRIMARY_CHARACTERISTICS, true);
        $attachData[$characteristicsModels[$freeAdvance['key']]]['advancement'] = $isPrimary ? 5 : 1;
        $hero->characteristic()->attach($attachData);
    }

    public function attachSkills(Hero $hero, array $skills): void
    {
        // Po jednym attach na wiersz: ta sama umiejętność może wystąpić w kilku specjalizacjach.
        foreach ($skills as $skill) {
            $hero->skills()->attach($skill['id'], [
                'additional_skill_name' => $skill['specialization'],
                'hurdled' => true,
                'first_level' => $skill['advances'] >= 2,
                'second_level' => $skill['advances'] >= 3,
            ]);
        }

        // Karta postaci buduje listę „Niewykupione” z wierszy bohatera, więc reszta też musi je dostać.
        $hero->skills()->attach(
            Skill::query()->whereNotIn('id', array_column($skills, 'id'))->pluck('id'),
            ['hurdled' => false, 'first_level' => false, 'second_level' => false],
        );
    }

    public function attachTalents(Hero $hero, array $talents): void
    {
        // Ten sam talent z dwóch źródeł liczy się raz, różne specjalizacje osobno.
        $uniqueTalents = collect($talents)->unique(fn (array $talent) => $talent['id'].'|'.$talent['specialization']);

        foreach ($uniqueTalents as $talent) {
            $hero->talents()->attach($talent['id'], [
                'additional_talent_name' => $talent['specialization'],
            ]);
            if($bonus = \DB::table('talent_initial_bonuses')->where('talent_id', $talent['id'])->first()) {
                $characteristic = $hero->characteristic()->where('characteristics.id', $bonus->characteristic_id)->firstOrFail();
                $hero->characteristic()->syncWithoutDetaching([
                    $bonus->characteristic_id => [
                        'start_value' => $characteristic->pivot->start_value + $bonus->bonus,
                        'advancement' => $characteristic->pivot->advancement
                    ]
                ]);
            }
        }
    }

    public function addEquipments(Hero $hero, array $equipments): void
    {
        foreach ($equipments as $equipment) {
            switch ($equipment['item']['tradeable_type']) {
                case 'App\Models\Weapon':
                    $hero->weapons()->syncWithoutDetaching([
                        $equipment['item']['tradeable_id'] => ['additional_weapon_name' => $equipment['item_name'] ?? $equipment['item']['tradeable']['name']]
                    ]);
                    break;
                case 'App\Models\Armor':
                    $hero->armors()->syncWithoutDetaching($equipment['item']['tradeable_id']);
                    break;
                case 'App\Models\Ammunition':
                case 'App\Models\CommonItems':
                    $hero->inventory()->create([
                        'name' => $equipment['item_name'] ?? $equipment['item']['tradeable']['name'],
                        'loading' => $equipment['item']['tradeable']['loading'],
                        'description' => ''
                    ]);

            }
        }
    }
}
