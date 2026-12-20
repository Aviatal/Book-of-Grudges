<?php

namespace App\Support;

use App\Models\Hero;
use App\Models\Skill;

/**
 * Drobne, czysto funkcyjne wyliczenia dotyczące pojedynczego rzutu k100 na cechę/umiejętność —
 * wydzielone z ChatService, żeby dało się je przetestować bez losowości i bez HTTP.
 */
class SkillTestOutcome
{
    private const FUMBLE_THRESHOLD = 97;

    private const POINTS_PER_LEVEL = 10;

    /**
     * Premia do progu za poziomy wykupionej umiejętności. Poziomy się nie sumują: drugi daje łącznie +20.
     */
    public static function skillBonus(?Skill $heroSkill): int
    {
        return match (true) {
            (bool) $heroSkill?->pivot->second_level => 20,
            (bool) $heroSkill?->pivot->first_level => 10,
            default => 0,
        };
    }

    /**
     * Premia ze zdolności do konkretnej umiejętności — na razie tylko „Zmysł magii”.
     *
     * @param Hero $hero z relacją `talents`
     */
    public static function talentBonus(Hero $hero, Skill $skill): int
    {
        $magicSense = in_array($skill->name, ['Splatanie magii', 'Wykrywanie magii'], true)
            && $hero->talents->contains('name', 'Zmysł magii');

        return $magicSense ? 10 : 0;
    }

    /**
     * Pech — rzut 97, 98, 99 lub 100. Niezależnie od tego, czy test formalnie wyszedł.
     */
    public static function isFumble(int $roll): bool
    {
        return $roll >= self::FUMBLE_THRESHOLD;
    }

    /**
     * Test wyszedł tylko wtedy, gdy rzut mieści się w progu i nie jest pechem — pech (97-100)
     * liczy się jako porażka nawet wtedy, gdy próg jest wysoki i test formalnie „zdany".
     */
    public static function isSuccess(int $roll, int $effectiveValue): bool
    {
        return $roll <= $effectiveValue && !self::isFumble($roll);
    }

    /**
     * O ile pełnych poziomów (10 punktów) rzut różni się od progu — 0, gdy różnica jest
     * mniejsza niż 10 (wtedy nie ma czego pokazywać jako dodatkowej informacji o poziomie).
     */
    public static function levels(int $roll, int $effectiveValue): int
    {
        return intdiv(abs($roll - $effectiveValue), self::POINTS_PER_LEVEL);
    }
}
