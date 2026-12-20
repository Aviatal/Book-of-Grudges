<?php

namespace App\Support;

/**
 * Miejsce trafienia w walce wręcz i strzeleckiej: cyfry rzutu k100 na trafienie czytane od końca
 * (56 → 65) i porównane z zakresami lokacji — tymi samymi, co przy pancerzu na karcie postaci.
 */
class HitLocation
{
    /**
     * Lokację ma tylko udany test WW albo US — chybiony atak w nic nie trafia.
     *
     * @return array{roll: int, label: string}|null
     */
    public static function forTest(string $characteristic, int $roll, int $effectiveValue): ?array
    {
        if (!in_array($characteristic, ['WW', 'US'], true) || !SkillTestOutcome::isSuccess($roll, $effectiveValue)) {
            return null;
        }

        return self::fromRoll($roll);
    }

    /**
     * @return array{roll: int, label: string} `roll` to odwrócony rzut; 100 oznacza „00”
     */
    public static function fromRoll(int $roll): array
    {
        // Jednocyfrowe wyniki mają zero z przodu (5 = „05” → 50), a 100 to „00”
        $digits = str_pad((string) ($roll % 100), 2, '0', STR_PAD_LEFT);
        $reversed = (int) strrev($digits) ?: 100;

        return self::at($reversed);
    }

    /**
     * Lokacja z osobnego rzutu k100 (magiczne pociski) — bez odwracania cyfr.
     *
     * @return array{roll: int, label: string}
     */
    public static function at(int $value): array
    {
        $location = collect(config('critical-hits.locations'))
            ->first(fn (array $location): bool => $value >= $location['from'] && $value <= $location['to']);

        return ['roll' => $value, 'label' => $location['label']];
    }
}
