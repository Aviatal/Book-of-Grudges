<?php

namespace App\Services;

use App\Events\Session\MessageSentEvent;
use App\Models\Hero;
use App\Models\Message;
use App\Models\Skill;
use App\Models\Token;
use App\Models\User;
use App\Models\Weapon;
use App\Repositories\ChatRepository;
use App\Support\NpcCombatant;
use App\Support\SkillTestOutcome;
use App\Support\SpellCasting;
use App\Support\WeaponAttack;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Log;

/**
 * Akcje czatu wykonywane przez MG tokenem NPC. Wiadomość idzie pod nazwą i obrazkiem tokenu.
 */
class NpcActionService
{
    private const array TESTABLE_CHARACTERISTICS = ['WW', 'US', 'K', 'Odp', 'Zr', 'Int', 'SW', 'Ogd'];

    public function __construct(
        private readonly ChatRepository $chatRepository,
        private readonly SpellCasting $spellCasting,
    ) {}

    /**
     * Wszystko, czego panel NPC potrzebuje do wyboru rzutu.
     *
     * @return array<string, mixed>
     */
    public function actions(Token $token): array
    {
        $hero = NpcCombatant::hero($token);
        $book = SpellCasting::book($hero);

        if (!$book['can_cast']) {
            // Braki pokazujemy tylko przy NPC z Magią — przy zwykłym zbirze byłyby szumem
            $book['missing'] = SpellCasting::magic($hero) > 0 ? SpellCasting::missingRequirements($hero) : [];
        }

        $characteristics = [];
        foreach (self::TESTABLE_CHARACTERISTICS as $key) {
            if (isset($hero->characteristic[$key])) {
                $characteristics[] = ['key' => $key, 'val' => $hero->characteristic[$key]->pivot->start_value];
            }
        }

        return [
            'characteristics' => $characteristics,
            'skills' => $this->skillOptions($token, $hero),
            'weapons' => WeaponAttack::options($hero, fn (Weapon $weapon): int => $weapon->pivot->id),
            'spells' => $book,
        ];
    }

    /** @throws ModelNotFoundException gdy na karcie NPC nie ma broni pod tym numerem */
    public function rollAttack(User $gm, Token $token, int $weaponIndex, bool $conditionMet): Message
    {
        $hero = NpcCombatant::hero($token);
        $weapon = $hero->weapons->first(fn (Weapon $weapon): bool => $weapon->pivot->id === $weaponIndex)
            ?? throw (new ModelNotFoundException())->setModel(Weapon::class);

        return $this->publish($gm, $token, 'attack', WeaponAttack::roll($hero, $weapon, $conditionMet));
    }

    /**
     * @param array{dice: int, channelled: bool, ingredient: bool, shield: bool, dhar: bool, wind: int} $options
     * @throws AuthorizationException gdy NPC nie może rzucić tego zaklęcia
     */
    public function rollSpell(User $gm, Token $token, int $spellId, array $options): Message
    {
        $hero = NpcCombatant::hero($token);
        $spell = SpellCasting::castableSpells($hero)->firstWhere('id', $spellId)
            ?? throw new AuthorizationException('Ten NPC nie może rzucić tego zaklęcia.');

        return $this->publish($gm, $token, 'spell_cast', $this->spellCasting->cast(
            $hero,
            $spell,
            $options['dice'],
            $options['channelled'],
            $options['ingredient'],
            $options['shield'],
            $options['dhar'],
            $options['wind'],
        ));
    }

    /**
     * Umiejętności z karty NPC jako „wykupione”, reszta katalogu jako „pozostałe”.
     * `hero_skill_id` to pozycja na karcie — po niej serwer dolicza premię przy teście.
     *
     * @return list<array<string, mixed>>
     */
    private function skillOptions(Token $token, Hero $hero): array
    {
        $values = $token->sheet['characteristics'] ?? [];
        $option = fn (Skill $skill, ?Skill $owned): array => [
            'key' => $owned ? "owned-{$owned->pivot->id}" : "skill-{$skill->id}",
            'id' => $skill->id,
            'name' => $skill->name,
            'type' => $skill->type,
            'characteristic' => $skill->characteristic,
            'characteristic_value' => (int) ($values[$skill->characteristic] ?? 0),
            'is_purchased' => $owned !== null,
            'additional_name' => $owned?->pivot->additional_skill_name,
            'hero_skill_id' => $owned?->pivot->id,
            'skill_bonus' => SkillTestOutcome::skillBonus($owned) + SkillTestOutcome::talentBonus($hero, $skill),
        ];

        // Umiejętność przypisana tylko ze specjalizacją nadal jest dostępna jako „pozostała”
        $plain = $hero->skills
            ->filter(fn (Skill $skill): bool => trim((string) $skill->pivot->additional_skill_name) === '')
            ->pluck('id');

        return Skill::query()->orderBy('name')->get()
            ->reject(fn (Skill $skill): bool => $plain->contains($skill->id))
            ->map(fn (Skill $skill): array => $option($skill, null))
            ->concat($hero->skills->sortBy('name')->map(fn (Skill $skill): array => $option($skill, $skill)))
            // Bez cechy na karcie nie ma czego testować
            ->filter(fn (array $skill): bool => isset($values[$skill['characteristic']]))
            ->values()
            ->all();
    }

    /** @param array<string, mixed> $payload */
    private function publish(User $gm, Token $token, string $type, array $payload): Message
    {
        $message = $this->chatRepository->saveMessage(
            $gm->id,
            $token->name,
            json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            $token->campaign_id,
            $type,
            $token->image,
        );

        // Wiadomość jest już zapisana — niedostępny Reverb nie może zamienić rzutu w błąd
        try {
            broadcast(new MessageSentEvent($message, $token->campaign_id));
        } catch (\Throwable $exception) {
            Log::warning('Broadcast of an NPC roll failed', ['exception' => $exception]);
        }

        return $message;
    }
}
