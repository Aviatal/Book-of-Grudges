<?php

namespace App\Support;

use App\Models\Armor;
use App\Models\Hero;

/**
 * Ile bohater odejmuje od obrażeń w każdej lokacji: Wt + punkty zbroi — liczone tak samo jak na karcie postaci.
 */
class DamageReduction
{
    private const array LOCATIONS = ['Głowa', 'Ręce', 'Korpus', 'Nogi'];

    /**
     * @return array{toughness: int, locations: list<array{name: string, armor: int, total: int}>}
     */
    public static function forHero(Hero $hero): array
    {
        $hero->loadMissing(['characteristic', 'armors.locations']);

        // Wt to cyfra dziesiątek Odporności
        $resilience = $hero->characteristic['Odp'] ?? null;
        $toughness = $resilience
            ? intdiv($resilience->pivot->start_value + $resilience->pivot->advancement, 10)
            : 0;

        return [
            'toughness' => $toughness,
            'locations' => array_map(function (string $name) use ($hero, $toughness): array {
                $armor = (int) $hero->armors
                    ->filter(fn (Armor $armor): bool => $armor->locations->contains('name', $name))
                    ->sum('armor_points');

                return ['name' => $name, 'armor' => $armor, 'total' => $toughness + $armor];
            }, self::LOCATIONS),
        ];
    }
}
