<?php

namespace App\Support;

use App\Models\Hero;
use App\Models\Weapon;
use Illuminate\Support\Str;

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
    public static function crushingCondition(Hero $hero, Weapon $weapon): ?string
    {
        return match (true) {
            !self::isTrainedFor($hero, $weapon) => null,
            $weapon->traits->contains('name', 'Ciężki') => 'first_round',
            $weapon->traits->contains('name', 'Specjalny (halabarda)') => 'two_handed',
            default => null,
        };
    }

    /** Nazwa własna z karty („Kordelas”) wygrywa z nazwą z katalogu. */
    public static function name(Weapon $weapon): string
    {
        return trim((string) $weapon->pivot->additional_weapon_name) ?: $weapon->name;
    }

    /**
     * Lista broni do wyboru ataku: najpierw biała, potem dystansowa.
     *
     * @param Hero $hero z relacjami `characteristic`, `talents` i `weapons.traits`
     * @param (\Closure(Weapon): int)|null $id czym front wskaże broń; domyślnie jej id z katalogu
     * @return list<array{id: int, name: string, is_ranged: bool, attack: int, crushing_condition: ?string}>
     */
    public static function options(Hero $hero, ?\Closure $id = null): array
    {
        return $hero->weapons
            ->sortBy('is_ranged')
            ->map(fn (Weapon $weapon): array => [
                'id'        => $id ? $id($weapon) : $weapon->id,
                'name'      => self::name($weapon),
                'is_ranged' => (bool) $weapon->is_ranged,
                'attack'    => self::value($hero, $weapon),
                'crushing_condition' => self::crushingCondition($hero, $weapon),
            ])
            ->values()
            ->all();
    }

    /**
     * Rzut k10 + bonus ataku — treść wiadomości typu `attack`.
     *
     * @return array<string, mixed>
     */
    public static function roll(Hero $hero, Weapon $weapon, bool $conditionMet): array
    {
        $bonus = self::value($hero, $weapon);
        $rolls = [random_int(1, 10)];
        if (self::isCrushing($hero, $weapon, $conditionMet)) {
            $rolls[] = random_int(1, 10);
        }
        $roll = max($rolls);

        return [
            'weapon'    => self::name($weapon),
            'is_ranged' => (bool) $weapon->is_ranged,
            'bonus'     => $bonus,
            'rolls'     => $rolls,
            'roll'      => $roll,
            'total'     => $roll + $bonus,
        ];
    }

    /**
     * Broń druzgocząca rzuca 2k10 na obrażenia i bierze wyższy wynik.
     */
    public static function isCrushing(Hero $hero, Weapon $weapon, bool $conditionMet): bool
    {
        // Bez wyszkolenia broń specjalna traci swoje cechy
        if (!self::isTrainedFor($hero, $weapon)) {
            return false;
        }

        if (self::crushingCondition($hero, $weapon) !== null) {
            return $conditionMet;
        }

        return $weapon->traits->contains('name', 'Druzgoczący');
    }

    /**
     * Broń spoza kategorii „zwykła” wymaga zdolności „Broń specjalna” z tą specjalizacją.
     * Specjalizacja to wolny tekst, stąd porównanie bez wielkości liter i polskich znaków,
     * po początku słowa („korbacze” dla kategorii „korbacz”).
     */
    private static function isTrainedFor(Hero $hero, Weapon $weapon): bool
    {
        $normalize = fn (?string $value): string => Str::lower(Str::ascii(trim((string) $value)));
        $category = $normalize($weapon->category);

        if ($category === '' || $category === 'zwykla') {
            return true;
        }

        return $hero->talents->contains(
            fn ($talent): bool => $talent->name === 'Broń specjalna'
                && str_starts_with($normalize($talent->pivot->additional_talent_name), $category),
        );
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
