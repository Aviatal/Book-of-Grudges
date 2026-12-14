<?php

namespace App\Support;

use App\Models\Hero;
use App\Models\Weapon;

/**
 * Bonus ataku bronią bohatera — to samo, co kolumna „Atak” na karcie postaci
 * (HeroWeaponsSection.vue). Rzut na obrażenia to k10 + ta wartość.
 */
class WeaponAttack
{
    /**
     * Warunek, pod którym broń działa jak druzgocząca — gracz włącza go przełącznikiem, bo czat
     * nie wie, która jest runda ani jak trzymana jest broń. „Ciężki” ma pierwszeństwo przed cechą
     * „Druzgoczący” (kopia i lanca mają obie, a druzgoczące są tylko w pierwszej rundzie).
     */
    public static function crushingCondition(Weapon $weapon): ?string
    {
        return match (true) {
            $weapon->traits->contains('name', 'Ciężki') => 'first_round',
            $weapon->traits->contains('name', 'Specjalny (halabarda)') => 'two_handed',
            default => null,
        };
    }

    /**
     * Broń druzgocząca rzuca 2k10 na obrażenia i bierze wyższy wynik.
     */
    public static function isCrushing(Weapon $weapon, bool $conditionMet): bool
    {
        if (self::crushingCondition($weapon) !== null) {
            return $conditionMet;
        }

        return $weapon->traits->contains('name', 'Druzgoczący');
    }

    /**
     * @param Hero   $hero   z załadowanymi relacjami `characteristic` i `talents`
     * @param Weapon $weapon broń pobrana przez relację bohatera (z pivotem)
     */
    public static function value(Hero $hero, Weapon $weapon): int
    {
        $strength = $hero->characteristic['K'] ?? null;
        $strengthBonus = $strength ? intdiv($strength->pivot->start_value + $strength->pivot->advancement, 10) : 0;

        // Siłę bohatera dolicza się tylko do broni białej
        $attack = (int) $weapon->power + ($weapon->is_ranged ? 0 : $strengthBonus);

        $talent = match (true) {
            $weapon->name === 'Bez broni' => 'Bijatyka',
            !$weapon->is_ranged => 'Silny cios',
            $attack > 0 => 'Strzał precyzyjny',
            default => null,
        };

        if ($talent !== null && $hero->talents->contains('name', $talent)) {
            $attack++;
        }

        return $attack + (int) ($weapon->pivot->damage_bonus ?? 0);
    }
}
