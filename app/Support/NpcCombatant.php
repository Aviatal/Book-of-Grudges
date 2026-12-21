<?php

namespace App\Support;

use App\Models\Armor;
use App\Models\Characteristic;
use App\Models\Hero;
use App\Models\Skill;
use App\Models\Talent;
use App\Models\Token;
use App\Models\Weapon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * Bohater złożony w pamięci z karty NPC, żeby broń, pancerz i zaklęcia liczyły się dla NPC
 * tymi samymi klasami zasad co dla graczy. Nigdy nie jest zapisywany w bazie.
 *
 * `pivot->id` umiejętności i broni to pozycja wpisu na karcie NPC — ten sam wpis katalogowy
 * może się na niej powtarzać pod różnymi nazwami.
 */
class NpcCombatant
{
    public static function hero(Token $token): Hero
    {
        $sheet = $token->sheet ?? [];
        $hero = new Hero(['name' => $token->name]);

        $characteristics = new Collection();
        foreach ($sheet['characteristics'] ?? [] as $shortName => $value) {
            if ($value === null) {
                continue;
            }

            $characteristic = (new Characteristic())->forceFill(['short_name' => $shortName]);
            $characteristics->put($shortName, self::withPivot($characteristic, ['start_value' => (int) $value, 'advancement' => 0]));
        }
        $hero->setRelation('characteristic', $characteristics);

        $hero->setRelation('skills', self::entries(Skill::query(), $sheet['skills'] ?? [], 'skill_id', fn (array $entry, int $index): array => [
            'id' => $index,
            'additional_skill_name' => $entry['specialization'] ?? null,
            'hurdled' => true,
            'first_level' => (int) ($entry['level'] ?? 0) === 10,
            'second_level' => (int) ($entry['level'] ?? 0) === 20,
        ]));

        $hero->setRelation('talents', self::entries(Talent::query(), $sheet['talents'] ?? [], 'talent_id', fn (array $entry): array => [
            'additional_talent_name' => $entry['specialization'] ?? null,
        ]));

        $hero->setRelation('weapons', self::entries(Weapon::query()->with('traits'), $sheet['weapons'] ?? [], 'weapon_id', fn (array $entry, int $index): array => [
            'id' => $index,
            'additional_weapon_name' => $entry['custom_name'] ?? null,
            'damage_bonus' => 0,
        ]));

        $hero->setRelation('armors', self::entries(Armor::query()->with('locations'), $sheet['armor'] ?? [], 'armor_id', fn (): array => []));

        return $hero;
    }

    /**
     * Wpisy karty jako modele katalogowe, każdy z własnym pivotem. Wpisy usunięte z katalogu są pomijane.
     *
     * @param \Illuminate\Database\Eloquent\Builder<covariant Model> $query
     * @param array<int, array<string, mixed>> $entries
     * @param \Closure(array<string, mixed>, int): array<string, mixed> $pivot
     */
    private static function entries($query, array $entries, string $key, \Closure $pivot): Collection
    {
        $catalog = $query->findMany(array_column($entries, $key))->keyBy('id');
        $models = new Collection();

        foreach (array_values($entries) as $index => $entry) {
            $model = $catalog->get($entry[$key] ?? null);

            if ($model) {
                $models->push(self::withPivot(clone $model, $pivot($entry, $index)));
            }
        }

        return $models;
    }

    /** @param array<string, mixed> $attributes */
    private static function withPivot(Model $model, array $attributes): Model
    {
        return $model->setRelation('pivot', (object) $attributes);
    }
}
