<?php

namespace App\Support;

use App\Models\Armor;
use App\Models\Hero;
use App\Models\Skill;
use App\Models\Spell;
use App\Models\Talent;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Zasady rzucania zaklęć: kto może, z jakimi modyfikatorami i co wynika z kości.
 * Metody oczekują bohatera z załadowanymi relacjami `characteristic`, `skills`, `talents`,
 * `armors` i `weapons`.
 */
class SpellCasting
{
    public const string CHANNELLING_SKILL = 'Splatanie magii';

    private const string LANGUAGE_SKILL = 'Język tajemny';

    private const string HEDGE_TALENT = 'Gusła';

    private const string HEDGE_SPECIALIZATION = 'Gusła';

    private const array ARMOR_PENALTIES = ['SKÓRZANA' => 1, 'KOLCZA' => 3, 'PŁYTOWA' => 5];

    private const int FAITH_ARMOR_RELIEF = 3;

    private Closure $die;

    /** @param (Closure(int): int)|null $die rzut kością o podanej liczbie ścian — podmieniany w testach */
    public function __construct(?Closure $die = null)
    {
        $this->die = $die ?? fn (int $sides): int => random_int(1, $sides);
    }

    public static function magic(Hero $hero): int
    {
        return self::characteristic($hero, 'Mag');
    }

    /**
     * Zaklęcia, które bohater może teraz rzucić (str. 147). Pusta lista = nie jest czarującym.
     *
     * @return Collection<int, Spell>
     */
    public static function castableSpells(Hero $hero): Collection
    {
        if (self::magic($hero) < 1
            || self::hasTalent($hero, 'Odporność na Chaos')
            || !self::hasSkill($hero, self::CHANNELLING_SKILL)) {
            return collect();
        }

        $speaksArcane = self::hasSkill($hero, self::LANGUAGE_SKILL);
        $isHedge = self::hasTalent($hero, self::HEDGE_TALENT);

        if (!$speaksArcane && !$isHedge) {
            return collect();
        }

        return self::knownSpells($hero)
            // Gusła zwalniają z języka tajemnego tylko przy zaklęciach guseł
            ->filter(fn (Spell $spell): bool => $speaksArcane || self::isHedgeSpell($spell))
            ->filter(fn (Spell $spell): bool => $spell->type !== 'CZARNOKSIĘSKA' || self::hasTalent($hero, 'Czarnoksięstwo'))
            ->values();
    }

    /**
     * Zaklęcia ze zdolności bohatera, bez sprawdzania, czy może je teraz rzucić.
     *
     * @return Collection<int, Spell>
     */
    public static function knownSpells(Hero $hero): Collection
    {
        $names = self::talentKeys($hero);

        $talentIds = Talent::query()->where('name', 'like', 'Magia%')->get()
            ->filter(fn (Talent $talent): bool => $names->contains(self::talentKey($talent->name)))
            ->pluck('id');

        return Spell::query()
            ->whereIn('talent_id', $talentIds)
            ->orderBy('casting_number')
            ->orderBy('name')
            ->get();
    }

    public static function hasShield(Hero $hero): bool
    {
        return $hero->weapons->contains('name', 'Tarcza');
    }

    /**
     * Kara do poziomu mocy (str. 151): liczy się najcięższa noszona zbroja, tarcza dochodzi osobno.
     */
    public static function armorPenalty(Hero $hero, bool $useShield): int
    {
        $penalty = (int) $hero->armors
            ->map(fn (Armor $armor): int => self::ARMOR_PENALTIES[$armor->category] ?? 0)
            ->max();

        if ($useShield && self::hasShield($hero)) {
            $penalty++;
        }

        if (self::hasTalent($hero, 'Pancerz wiary')) {
            $penalty = max(0, $penalty - self::FAITH_ARMOR_RELIEF);
        }

        return $penalty;
    }

    /** Bonus składnika zapisany w jego nazwie, np. „ptasie pióro (+1)”. */
    public static function ingredientBonus(Spell $spell): int
    {
        return preg_match('/\(\+(\d)\)/', (string) $spell->ingredient, $matches) ? (int) $matches[1] : 0;
    }

    /**
     * @param int  $diceCount ile k10 gracz chce rzucić (1…Magia)
     * @param bool $useDhar   czarnoksięstwo: dodatkowa kość, najniższa odpada (przy czarnej magii obowiązkowe)
     * @return array<string, mixed> treść wiadomości typu `spell_cast`
     */
    public function cast(
        Hero $hero,
        Spell $spell,
        int $diceCount,
        bool $channelled = false,
        bool $useIngredient = false,
        bool $useShield = false,
        bool $useDhar = false,
        int $windModifier = 0,
    ): array {
        $magic = self::magic($hero);
        $diceCount = max(1, min($diceCount, $magic));
        $isDark = $spell->type === 'CZARNOKSIĘSKA';
        $useDhar = $isDark || ($useDhar && self::hasTalent($hero, 'Czarnoksięstwo'));

        $dice = $this->rollPool($diceCount, $useDhar);
        // Guślarz bez języka tajemnego dokłada kość, która liczy się tylko do Przekleństwa Tzeentcha
        if (self::isHedgeSpell($spell) && !self::hasSkill($hero, self::LANGUAGE_SKILL)) {
            $dice[] = ['value' => $this->roll(10), 'counted' => false, 'note' => 'gusła'];
        }

        $counted = array_column(array_filter($dice, fn (array $die): bool => $die['counted']), 'value');
        $modifiers = array_values(array_filter([
            ['label' => 'Splatanie magii', 'value' => $channelled ? $magic : 0],
            ['label' => 'Składnik', 'value' => $useIngredient ? self::ingredientBonus($spell) : 0],
            ['label' => 'Zbroja', 'value' => -self::armorPenalty($hero, $useShield)],
            ['label' => 'Wiatry Magii', 'value' => $windModifier * count($counted)],
        ], fn (array $modifier): bool => $modifier['value'] !== 0));

        $total = array_sum($counted) + array_sum(array_column($modifiers, 'value'));
        $allOnes = max($counted) === 1;
        $success = !$allOnes && $total >= $spell->casting_number;

        $isPriest = $this->isPriestly($hero, $spell);
        $manifestations = $this->manifestations(array_column($dice, 'value'), $isPriest, $isDark ? $spell : null);

        $failure = config('magic.divine_failure');
        if ($isPriest && collect($manifestations)->contains(
            fn (array $result): bool => $result['table'] === 'divine' && $result['roll'] >= $failure['from'] && $result['roll'] <= $failure['to'],
        )) {
            $success = false;
        }

        return [
            'spell' => $spell->name,
            'casting_number' => (int) $spell->casting_number,
            'dice' => $dice,
            'modifiers' => $modifiers,
            'total' => $total,
            'success' => $success,
            'misfire' => $allOnes ? $this->willTest($hero) : null,
            'manifestations' => $manifestations,
            'damage' => $success ? $this->damage($hero, $spell, $magic) : null,
        ];
    }

    /** @return list<array{value: int, counted: bool, note: ?string}> */
    private function rollPool(int $count, bool $useDhar): array
    {
        $dice = [];
        for ($i = 0; $i < $count + ($useDhar ? 1 : 0); $i++) {
            $dice[] = ['value' => $this->roll(10), 'counted' => true, 'note' => null];
        }

        if ($useDhar) {
            $values = array_column($dice, 'value');
            $lowest = array_search(min($values), $values, true);
            $dice[$lowest] = ['value' => $values[$lowest], 'counted' => false, 'note' => 'Dhar'];
        }

        return $dice;
    }

    /**
     * Przekleństwo Tzeentcha (str. 149) albo Gniew Boży dla kapłanów.
     *
     * @param list<int> $values wszystkie rzucone kości, także te nieliczone do mocy
     * @return list<array{table: string, label: string, roll: int, name: string, effect: string, side_effect: ?array{roll: int, name: string}}>
     */
    private function manifestations(array $values, bool $isPriest, ?Spell $darkSpell): array
    {
        $repeats = array_values(array_filter(array_count_values($values), fn (int $count): bool => $count >= 2));

        // Kapłan rzuca w tabeli raz, niezależnie od liczby dubletów
        $tables = $isPriest
            ? ($repeats ? ['divine'] : [])
            : array_map(fn (int $count): string => match (true) {
                $count >= 4 => 'catastrophic',
                $count === 3 => 'major',
                default => 'minor',
            }, $repeats);

        $results = [];
        while ($table = array_shift($tables)) {
            $roll = $this->roll(100);
            $config = config("magic.manifestations.{$table}");
            [$name, $effect, $next] = $this->lookup($config['results'], $roll) + [2 => null];

            $results[] = [
                'table' => $table,
                'label' => $config['label'],
                'roll' => $roll,
                'name' => $name,
                'effect' => $effect,
                'side_effect' => $darkSpell && $this->isDouble($roll) ? $this->darkSideEffect($darkSpell) : null,
            ];

            if ($next) {
                array_unshift($tables, $next);
            }
        }

        return $results;
    }

    /** @return array{roll: int, name: string} */
    private function darkSideEffect(Spell $spell): array
    {
        $tradition = str_contains(mb_strtolower((string) $spell->specialization), 'nekromanc') ? 'necromancy' : 'chaos';
        $roll = $this->roll(100);

        return ['roll' => $roll, 'name' => $this->lookup(config("magic.dark_side_effects.{$tradition}"), $roll)];
    }

    /** @return array{roll: int, willpower: int, passed: bool} */
    private function willTest(Hero $hero): array
    {
        $willpower = self::characteristic($hero, 'SW');
        $roll = $this->roll(100);

        return ['roll' => $roll, 'willpower' => $willpower, 'passed' => SkillTestOutcome::isSuccess($roll, $willpower)];
    }

    /**
     * Obrażenia k10 + Siła czaru (str. 151). Wytrzymałość i zbroję celu odejmuje MG.
     *
     * @return array{strength: int, note: ?string, hits: list<array<string, mixed>>}|null
     */
    private function damage(Hero $hero, Spell $spell, int $magic): ?array
    {
        $config = config('magic.damage_spells')[$spell->name] ?? null;
        if (!$config) {
            return null;
        }

        $count = match ($config['hits']) {
            'magic' => $magic,
            'k10_min_magic' => max($magic, $this->roll(10)),
            default => $config['hits'],
        };
        $bonus = $config['missile'] && self::hasTalent($hero, 'Morderczy pocisk') ? 1 : 0;

        $hits = [];
        for ($i = 0; $i < $count; $i++) {
            $rolls = [$this->roll(10)];
            $fury = null;

            // Furia Ulryka: przy czarach potwierdza ją test Siły Woli zamiast Walki Wręcz
            if ($rolls[0] === 10) {
                $fury = $this->willTest($hero);
                if ($fury['passed']) {
                    do {
                        $rolls[] = $extra = $this->roll(10);
                    } while ($extra === 10);
                }
            }

            $hits[] = [
                'rolls' => $rolls,
                'fury' => $fury,
                'bonus' => $bonus,
                'total' => array_sum($rolls) + $config['strength'] + $bonus,
                'location' => HitLocation::at($this->roll(100)),
            ];
        }

        return ['strength' => $config['strength'], 'note' => $config['note'], 'hits' => $hits];
    }

    private function isPriestly(Hero $hero, Spell $spell): bool
    {
        return match ($spell->type) {
            'KAPŁAŃSKA' => true,
            'PROSTA' => $spell->specialization === 'Kapłańska',
            // Magię powszechną znają jedni i drudzy — decyduje to, kim jest rzucający
            'POWSZECHNA' => self::talentKeys($hero)->contains(
                fn (string $key): bool => str_starts_with($key, 'magia kaplanska') || $key === 'magia prosta (kaplanska)',
            ),
            default => false,
        };
    }

    /**
     * Zdolność bywa zapisana pełną nazwą („Magia prosta (tajemna)”) albo ogólną z dopiskiem
     * („Magia prosta” + „tajemna” — tak przydzielają ją profesje i karta postaci).
     *
     * @return Collection<int, string>
     */
    private static function talentKeys(Hero $hero): Collection
    {
        return $hero->talents->map(function (Talent $talent): string {
            $specialization = trim((string) $talent->pivot->additional_talent_name);

            return self::talentKey($specialization === '' ? $talent->name : "{$talent->name} ({$specialization})");
        });
    }

    /** Dopisek to wolny tekst: bez wielkości liter, polskich znaków i słów „tradycja”/„dziedzina”. */
    private static function talentKey(string $name): string
    {
        return Str::of($name)->ascii()->lower()->replaceMatches('/\b(tradycja|dziedzina)\b/', '')->squish()->replace('( ', '(')->value();
    }

    private static function isHedgeSpell(Spell $spell): bool
    {
        return $spell->type === 'PROSTA' && $spell->specialization === self::HEDGE_SPECIALIZATION;
    }

    private function isDouble(int $roll): bool
    {
        return $roll % 11 === 0 || $roll === 100;
    }

    /** @param array<int, mixed> $table górna granica rzutu => wynik */
    private function lookup(array $table, int $roll): mixed
    {
        return collect($table)->first(fn (mixed $result, int $upTo): bool => $roll <= $upTo);
    }

    private function roll(int $sides): int
    {
        return ($this->die)($sides);
    }

    private static function characteristic(Hero $hero, string $shortName): int
    {
        $characteristic = $hero->characteristic[$shortName] ?? null;

        return $characteristic ? $characteristic->pivot->start_value + $characteristic->pivot->advancement : 0;
    }

    private static function hasSkill(Hero $hero, string $name): bool
    {
        return $hero->skills->contains(fn (Skill $skill): bool => $skill->name === $name && $skill->pivot->hurdled);
    }

    private static function hasTalent(Hero $hero, string $name): bool
    {
        return $hero->talents->contains('name', $name);
    }
}
