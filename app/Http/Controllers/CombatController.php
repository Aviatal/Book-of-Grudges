<?php

namespace App\Http\Controllers;

use App\Events\Session\CombatEvent;
use App\Events\Session\MessageSentEvent;
use App\Models\Hero;
use App\Models\Skill;
use App\Models\Token;
use App\Repositories\ChatRepository;
use App\Support\CurrentCampaign;
use App\Support\DamageReduction;
use App\Support\HitLocation;
use App\Support\NpcCombatant;
use App\Support\SkillTestOutcome;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

class CombatController extends Controller
{
    private const string CACHE_KEY              = 'combat_state';
    private const string BOARD_CACHE_KEY        = 'combat_board_positions';
    private const string BOARD_VISIBLE_CACHE_KEY = 'combat_board_visible';
    private const int CACHE_TTL              = 3600; // 1 godzina

    public function __construct(private readonly ChatRepository $chatRepository) {}

    private function cacheKey(string $baseKey): string
    {
        return $baseKey . ':' . $this->currentCampaign()->id();
    }

    // ── GET /session/combat ──────────────────────────────────────────────────
    public function state(): JsonResponse
    {
        $state = Cache::get($this->cacheKey(self::CACHE_KEY));

        if (!$state || (isset($state['active']) && !$state['active'])) {
            return response()->json(null);
        }

        return response()->json($state);
    }

    // ── POST /session/combat/start ───────────────────────────────────────────
    public function start(Request $request): JsonResponse
    {
        $this->abortUnlessGm();

        $request->validate([
            'token_ids'   => ['required', 'array', 'min:1'],
            'token_ids.*' => ['integer'],
        ]);

        $participants = $this->participantsFromTokens($request->input('token_ids'));

        $state = [
            'active'        => true,
            'round'         => 1,
            'current_index' => 0,
            'participants'  => $participants,
        ];

        Cache::put($this->cacheKey(self::CACHE_KEY), $state, self::CACHE_TTL);
        broadcast(new CombatEvent('updated', $state, $this->currentCampaign()->id()));

        return response()->json($state, Response::HTTP_CREATED);
    }

    // ── POST /session/combat/roll-npc ────────────────────────────────────────
    // Opcjonalnie: token_id → rzut tylko dla konkretnego NPC
    //              brak token_id → rzut dla wszystkich nierolniętych NPC
    public function rollNpcInitiative(Request $request): JsonResponse
    {
        $this->abortUnlessGm();

        $state = Cache::get($this->cacheKey(self::CACHE_KEY));
        if (!$state) {
            return response()->json(['error' => 'Brak aktywnej walki'], Response::HTTP_NOT_FOUND);
        }

        $tokenId = $request->integer('token_id', 0); // 0 = wszyscy NPC

        foreach ($state['participants'] as &$p) {
            if ($p['is_npc'] && $p['initiative'] === null) {
                if ($tokenId === 0 || (int) $p['token_id'] === $tokenId) {
                    $roll          = random_int(1, 10);
                    $p['roll']       = $roll;
                    $p['initiative'] = $p['zr'] + $roll;
                }
            }
        }
        unset($p);

        $state['participants'] = $this->sortParticipants($state['participants']);

        Cache::put($this->cacheKey(self::CACHE_KEY), $state, self::CACHE_TTL);
        broadcast(new CombatEvent('updated', $state, $this->currentCampaign()->id()));

        // Wiadomości czatu dla każdego rzuconego NPC
        foreach ($state['participants'] as $p) {
            if ($p['is_npc'] && $p['initiative'] !== null) {
                if ($tokenId === 0 || (int) $p['token_id'] === $tokenId) {
                    $text    = "🎲 Rzut na inicjatywę: Zr ({$p['zr']}) + k10 [{$p['roll']}] = {$p['initiative']}";
                    $message = $this->chatRepository->saveMessage($request->user()->id, $p['name'], $text, $this->currentCampaign()->id(), 'roll', $this->tokenImage($p['token_id']));
                    broadcast(new MessageSentEvent($message, $this->currentCampaign()->id()));
                }
            }
        }

        return response()->json($state);
    }

    // ── POST /session/combat/roll-hero-proxy ─────────────────────────────────
    // MG rzuca inicjatywę za bohatera gracza (zastępstwo)
    public function rollHeroAsGm(Request $request): JsonResponse
    {
        $this->abortUnlessGm();

        $request->validate(['token_id' => ['required', 'integer']]);

        $state = Cache::get($this->cacheKey(self::CACHE_KEY));
        if (!$state || !($state['active'] ?? false)) {
            return response()->json(['error' => 'Brak aktywnej walki'], Response::HTTP_NOT_FOUND);
        }

        $tokenId = $request->integer('token_id');
        $rolled  = false;
        $rolledP = null;

        foreach ($state['participants'] as &$p) {
            if (!$p['is_npc'] && (int) $p['token_id'] === $tokenId && $p['initiative'] === null) {
                $roll            = random_int(1, 10);
                $p['roll']       = $roll;
                $p['initiative'] = $p['zr'] + $roll;
                $rolled          = true;
                $rolledP         = $p;
            }
        }
        unset($p);

        if (!$rolled) {
            return response()->json(
                ['error' => 'Już rzucono lub brak uczestnika'],
                Response::HTTP_UNPROCESSABLE_ENTITY
            );
        }

        $state['participants'] = $this->sortParticipants($state['participants']);
        Cache::put($this->cacheKey(self::CACHE_KEY), $state, self::CACHE_TTL);
        broadcast(new CombatEvent('updated', $state, $this->currentCampaign()->id()));

        if ($rolledP) {
            $text    = "🎲 Rzut na inicjatywę: Zr ({$rolledP['zr']}) + k10 [{$rolledP['roll']}] = {$rolledP['initiative']}";
            $message = $this->chatRepository->saveMessage($request->user()->id, $rolledP['name'], $text, $this->currentCampaign()->id(), 'roll', $this->tokenImage($rolledP['token_id']));
            broadcast(new MessageSentEvent($message, $this->currentCampaign()->id()));
        }

        return response()->json($state);
    }

    // ── POST /session/combat/roll-hero ───────────────────────────────────────
    public function rollHeroInitiative(Request $request): JsonResponse
    {
        $state = Cache::get($this->cacheKey(self::CACHE_KEY));
        if (!$state) {
            return response()->json(['error' => 'Brak aktywnej walki'], Response::HTTP_NOT_FOUND);
        }

        $heroId = (int) $request->user()->heroes()->where('campaign_id', $this->currentCampaign()->id())->value('id');
        $rolled = false;

        foreach ($state['participants'] as &$p) {
            if (!$p['is_npc'] && (int) $p['hero_id'] === $heroId && $p['initiative'] === null) {
                $roll          = random_int(1, 10);
                $p['roll']       = $roll;
                $p['initiative'] = $p['zr'] + $roll;
                $rolled        = true;
            }
        }
        unset($p);

        if (!$rolled) {
            return response()->json(
                ['error' => 'Już rzucono lub brak uczestnika'],
                Response::HTTP_UNPROCESSABLE_ENTITY
            );
        }

        $state['participants'] = $this->sortParticipants($state['participants']);

        Cache::put($this->cacheKey(self::CACHE_KEY), $state, self::CACHE_TTL);
        broadcast(new CombatEvent('updated', $state, $this->currentCampaign()->id()));

        // Wiadomość czatu dla rzutu bohatera
        foreach ($state['participants'] as $p) {
            if (!$p['is_npc'] && (int) $p['hero_id'] === $heroId) {
                $text    = "🎲 Rzut na inicjatywę: Zr ({$p['zr']}) + k10 [{$p['roll']}] = {$p['initiative']}";
                $message = $this->chatRepository->saveMessage($request->user()->id, $p['name'], $text, $this->currentCampaign()->id(), 'roll', $this->tokenImage($p['token_id']));
                broadcast(new MessageSentEvent($message, $this->currentCampaign()->id()));
                break;
            }
        }

        return response()->json($state);
    }

    // ── PATCH /session/combat/turn ───────────────────────────────────────────
    public function setTurn(Request $request): JsonResponse
    {
        $this->abortUnlessGm();

        $request->validate(['direction' => ['required', 'in:next,prev']]);

        $state = Cache::get($this->cacheKey(self::CACHE_KEY));
        if (!$state) {
            return response()->json(['error' => 'Brak aktywnej walki'], Response::HTTP_NOT_FOUND);
        }

        $count     = count($state['participants']);
        $direction = $request->input('direction');

        if ($direction === 'next') {
            $newIndex = $state['current_index'] + 1;

            if ($newIndex >= $count) {
                // Koniec rundy → nowa runda, kolejność inicjatywy bez zmian
                $state['round']++;
                $state['current_index'] = 0;
            } else {
                $state['current_index'] = $newIndex;
            }
        } else {
            // Cofnięcie — nie wychodzimy poza rundę
            $state['current_index'] = max(0, $state['current_index'] - 1);
        }

        Cache::put($this->cacheKey(self::CACHE_KEY), $state, self::CACHE_TTL);
        broadcast(new CombatEvent('updated', $state, $this->currentCampaign()->id()));

        return response()->json($state);
    }

    // ── POST /session/combat/participants ────────────────────────────────────
    // MG dołącza tokeny z mapy do trwającej walki
    public function addParticipants(Request $request): JsonResponse
    {
        $this->abortUnlessGm();

        $request->validate([
            'token_ids'   => ['required', 'array', 'min:1'],
            'token_ids.*' => ['integer'],
        ]);

        $state = Cache::get($this->cacheKey(self::CACHE_KEY));
        if (!$state || !($state['active'] ?? false)) {
            return response()->json(['error' => 'Brak aktywnej walki'], Response::HTTP_NOT_FOUND);
        }

        $present = array_column($state['participants'], 'token_id');
        $added   = $this->participantsFromTokens(array_diff($request->input('token_ids'), $present));

        if ($added === []) {
            return response()->json(
                ['error' => 'Brak nowych tokenów do dodania'],
                Response::HTTP_UNPROCESSABLE_ENTITY
            );
        }

        // W fazie walki nowy uczestnik od razu rzuca, żeby nie cofać wszystkich do fazy inicjatywy
        $inTurnPhase = $this->allRolled($state['participants']);
        $currentId   = $state['participants'][$state['current_index']]['token_id'] ?? null;

        if ($inTurnPhase) {
            foreach ($added as &$p) {
                $roll            = random_int(1, 10);
                $p['roll']       = $roll;
                $p['initiative'] = $p['zr'] + $roll;
            }
            unset($p);
        }

        $state['participants'] = $this->sortParticipants([...$state['participants'], ...$added]);

        if ($inTurnPhase) {
            // Tura zostaje u tej samej postaci, nawet jeśli ktoś wskoczył przed nią
            $state['current_index'] = (int) array_search($currentId, array_column($state['participants'], 'token_id'), true);
        }

        Cache::put($this->cacheKey(self::CACHE_KEY), $state, self::CACHE_TTL);
        broadcast(new CombatEvent('updated', $state, $this->currentCampaign()->id()));

        if ($inTurnPhase) {
            foreach ($added as $p) {
                $text    = "🎲 Dołącza do walki: Zr ({$p['zr']}) + k10 [{$p['roll']}] = {$p['initiative']}";
                $message = $this->chatRepository->saveMessage($request->user()->id, $p['name'], $text, $this->currentCampaign()->id(), 'roll', $this->tokenImage($p['token_id']));
                broadcast(new MessageSentEvent($message, $this->currentCampaign()->id()));
            }
        }

        return response()->json($state);
    }

    // ── PATCH /session/combat/participants/{tokenId} ─────────────────────────
    // MG ręcznie ustawia inicjatywę uczestnika (zastępuje wynik rzutu)
    public function setInitiative(Request $request, int $tokenId): JsonResponse
    {
        $this->abortUnlessGm();

        $request->validate(['initiative' => ['required', 'integer', 'min:0', 'max:999']]);

        $state = Cache::get($this->cacheKey(self::CACHE_KEY));
        if (!$state || !($state['active'] ?? false)) {
            return response()->json(['error' => 'Brak aktywnej walki'], Response::HTTP_NOT_FOUND);
        }

        $index = array_search($tokenId, array_column($state['participants'], 'token_id'), true);
        if ($index === false) {
            return response()->json(['error' => 'Brak uczestnika'], Response::HTTP_NOT_FOUND);
        }

        $inTurnPhase = $this->allRolled($state['participants']);
        $currentId   = $state['participants'][$state['current_index']]['token_id'] ?? null;

        $state['participants'][$index]['initiative'] = $request->integer('initiative');
        $state['participants'][$index]['roll']       = null;
        $state['participants'] = $this->sortParticipants($state['participants']);

        if ($inTurnPhase) {
            $state['current_index'] = (int) array_search($currentId, array_column($state['participants'], 'token_id'), true);
        }

        Cache::put($this->cacheKey(self::CACHE_KEY), $state, self::CACHE_TTL);
        broadcast(new CombatEvent('updated', $state, $this->currentCampaign()->id()));

        return response()->json($state);
    }

    // ── DELETE /session/combat/participants/{tokenId} ────────────────────────
    // MG usuwa uczestnika z trwającej walki (token zostaje na mapie)
    public function removeParticipant(int $tokenId): JsonResponse
    {
        $this->abortUnlessGm();

        $state = Cache::get($this->cacheKey(self::CACHE_KEY));
        if (!$state || !($state['active'] ?? false)) {
            return response()->json(['error' => 'Brak aktywnej walki'], Response::HTTP_NOT_FOUND);
        }

        $index = array_search($tokenId, array_column($state['participants'], 'token_id'), true);
        if ($index === false) {
            return response()->json(['error' => 'Brak uczestnika'], Response::HTTP_NOT_FOUND);
        }

        if (count($state['participants']) === 1) {
            return response()->json(
                ['error' => 'To ostatni uczestnik — zakończ walkę'],
                Response::HTTP_UNPROCESSABLE_ENTITY
            );
        }

        $inTurnPhase = $this->allRolled($state['participants']);
        array_splice($state['participants'], $index, 1);

        if ($inTurnPhase) {
            if ($index < $state['current_index']) {
                $state['current_index']--;
            } elseif ($state['current_index'] >= count($state['participants'])) {
                // Usunięto ostatniego w kolejce w jego turze → nowa runda
                $state['round']++;
                $state['current_index'] = 0;
            }
        } else {
            $state['current_index'] = 0;
        }

        Cache::put($this->cacheKey(self::CACHE_KEY), $state, self::CACHE_TTL);
        broadcast(new CombatEvent('updated', $state, $this->currentCampaign()->id()));

        return response()->json($state);
    }

    // ── GET /session/combat/board-visible ───────────────────────────────────
    public function boardVisible(): JsonResponse
    {
        return response()->json(['is_open' => (bool) Cache::get($this->cacheKey(self::BOARD_VISIBLE_CACHE_KEY), false)]);
    }

    // ── POST /session/combat/board-toggle ────────────────────────────────────
    public function toggleBoard(Request $request): JsonResponse
    {
        $this->abortUnlessGm();

        $request->validate(['is_open' => ['required', 'boolean']]);

        $isOpen = $request->boolean('is_open');
        Cache::put($this->cacheKey(self::BOARD_VISIBLE_CACHE_KEY), $isOpen, self::CACHE_TTL);
        broadcast(new CombatEvent('board-visibility', ['is_open' => $isOpen], $this->currentCampaign()->id()));

        return response()->json(['is_open' => $isOpen]);
    }

    // ── GET /session/combat/board ────────────────────────────────────────────
    public function boardPositions(): JsonResponse
    {
        $positions = Cache::get($this->cacheKey(self::BOARD_CACHE_KEY), []);
        return response()->json($positions);
    }

    // ── POST /session/combat/board ───────────────────────────────────────────
    public function updateBoardPositions(Request $request): JsonResponse
    {
        $request->validate([
            'positions'           => ['required', 'array'],
            'positions.*.token_id' => ['required', 'integer'],
            'positions.*.x'        => ['required', 'numeric'],
            'positions.*.y'        => ['required', 'numeric'],
        ]);

        $incoming = $request->input('positions');
        $user     = $request->user();

        if ($this->currentCampaign()->isGm()) {
            // MG zapisuje pełny układ planszy
            $positions = $incoming;
        } else {
            // Gracz może przesunąć wyłącznie żeton własnego bohatera — resztę bierzemy z cache
            $heroId          = (int) $user->heroes()->where('campaign_id', $this->currentCampaign()->id())->value('id');
            $allowedTokenIds = Token::query()->where('campaign_id', $this->currentCampaign()->id())->where('hero_id', $heroId)->pluck('id')->all();

            $merged = collect(Cache::get($this->cacheKey(self::BOARD_CACHE_KEY), []))
                ->keyBy('token_id');

            foreach ($incoming as $pos) {
                if (in_array((int) $pos['token_id'], $allowedTokenIds, true)) {
                    $merged[$pos['token_id']] = $pos;
                }
            }

            $positions = $merged->values()->all();
        }

        Cache::put($this->cacheKey(self::BOARD_CACHE_KEY), $positions, self::CACHE_TTL);
        broadcast(new CombatEvent('board-updated', ['positions' => $positions], $this->currentCampaign()->id()));

        return response()->json($positions);
    }

    // ── DELETE /session/combat ───────────────────────────────────────────────
    public function end(): JsonResponse
    {
        $this->abortUnlessGm();

        // Nadpisujemy stan jako nieaktywny zamiast kasować klucz —
        // Cache::forget może zawodzić na Windows (blokady pliku).
        Cache::put($this->cacheKey(self::CACHE_KEY), ['active' => false], 60);
        Cache::forget($this->cacheKey(self::BOARD_CACHE_KEY));
        Cache::put($this->cacheKey(self::BOARD_VISIBLE_CACHE_KEY), false, 60);
        broadcast(new CombatEvent('ended', null, $this->currentCampaign()->id()));

        return response()->json(null, Response::HTTP_NO_CONTENT);
    }

    // ── GET /session/heroes/{hero}/proxy ─────────────────────────────────────
    // MG pobiera dane bohatera gracza (cechy + umiejętności) do podmieniania;
    // gracz pobiera w ten sam sposób dane WŁASNEGO bohatera, żeby rzucać testy z mapy
    public function heroProxySheet(Hero $hero): JsonResponse
    {
        $this->authorizeHeroAccess($hero);

        $hero->load(['characteristic', 'skills']);

        $characteristics = [];
        foreach ($hero->characteristic as $char) {
            $characteristics[$char->short_name] =
                $char->pivot->start_value + $char->pivot->advancement;
        }

        $skills = $hero->skills->map(fn($skill) => [
            'id'             => $skill->id,
            'hero_skill_id'  => $skill->pivot->id,
            'skill_bonus'    => $skill->pivot->hurdled ? SkillTestOutcome::skillBonus($skill) : 0,
            'name'           => $skill->nameWithSpecialization($skill->pivot->additional_skill_name),
            'characteristic' => $skill->characteristic,
            'value'          => $characteristics[$skill->characteristic] ?? null,
            'hurdled'        => (bool) $skill->pivot->hurdled,
        ])->sortBy('name')->values()->toArray();

        return response()->json([
            'id'              => $hero->id,
            'name'            => $hero->name,
            'characteristics' => $characteristics,
            'skills'          => $skills,
        ]);
    }

    // ── GET /session/heroes/{hero}/damage-reduction ───────────────────────────
    public function heroDamageReduction(Hero $hero): JsonResponse
    {
        $this->authorizeHeroAccess($hero);

        return response()->json(DamageReduction::forHero($hero));
    }

    // ── POST /session/heroes/{hero}/roll ──────────────────────────────────────
    // MG rzuca test cechy / umiejętności za bohatera gracza; gracz rzuca sam za siebie
    public function heroProxyRoll(Request $request, Hero $hero): JsonResponse
    {
        $this->authorizeHeroAccess($hero);

        $request->validate([
            'characteristic' => ['required', 'string', 'max:10'],
            'label'          => ['nullable', 'string', 'max:80'],
            'modifier'       => ['integer', 'min:-40', 'max:40'],
            'half'           => ['boolean'],
            'hero_skill_id'  => ['nullable', 'integer'],
        ]);

        $hero->load(['characteristic', 'skills']);
        $char = $hero->characteristic[$request->input('characteristic')] ?? null;

        if (!$char) {
            return response()->json(
                ['error' => 'Brak cechy: ' . $request->input('characteristic')],
                Response::HTTP_UNPROCESSABLE_ENTITY
            );
        }

        $rawValue  = $char->pivot->start_value + $char->pivot->advancement;
        $modifier  = $request->integer('modifier', 0);
        $half      = $request->boolean('half', false);
        $label     = $request->input('label', $request->input('characteristic'));
        $base      = $half ? intdiv($rawValue, 2) : $rawValue;
        // Premię liczymy po stronie serwera z wykupionej umiejętności tego bohatera
        $heroSkill = $hero->skills->first(
            fn($skill) => $skill->pivot->id === $request->integer('hero_skill_id')
                && $skill->pivot->hurdled
                && $skill->characteristic === $request->input('characteristic')
        );
        $skillBonus = SkillTestOutcome::skillBonus($heroSkill);
        $effective  = max(0, $base + $skillBonus + $modifier);

        $roll   = random_int(1, 100);
        $passed = $roll <= $effective;

        $text = json_encode([
            'skill'                => $label,
            'skill_bonus'          => $skillBonus,
            'characteristic'       => $request->input('characteristic'),
            'characteristic_value' => $rawValue,
            'effective_value'      => $effective,
            'modifier'             => $modifier,
            'half'                 => $half,
            'roll'                 => $roll,
            'passed'               => $passed,
            'fumble'               => SkillTestOutcome::isFumble($roll),
            'levels'               => SkillTestOutcome::levels($roll, $effective),
            'hit_location'         => HitLocation::forTest($request->input('characteristic'), $roll, $effective),
        ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

        // Wiadomość pod imieniem bohatera, user_id gracza lub MG jako fallback
        $userId  = $hero->user?->id ?? $request->user()->id;
        $message = $this->chatRepository->saveMessage($userId, $hero->name, $text, $this->currentCampaign()->id(), 'skill_test');
        broadcast(new MessageSentEvent($message, $this->currentCampaign()->id()));

        return response()->json(['message' => $message], Response::HTTP_CREATED);
    }

    // ── POST /session/tokens/{token}/roll ────────────────────────────────────
    // MG rzuca test cechy / umiejętności za NPC
    public function rollNpcTest(Request $request, Token $token): JsonResponse
    {
        $this->abortUnlessGm();

        $request->validate([
            'characteristic' => ['required', 'string', 'max:10'],
            'label'          => ['nullable', 'string', 'max:80'],
            'modifier'       => ['integer', 'min:-40', 'max:40'],
            'half'           => ['boolean'],
            'skill_index'    => ['nullable', 'integer', 'min:0'],
            'skill_id'       => ['nullable', 'integer'],
        ]);

        $sheet = $token->sheet;
        if (!$sheet || empty($sheet['characteristics'])) {
            return response()->json(['error' => 'Token nie ma karty postaci'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $char     = $request->input('characteristic');
        $rawValue = $sheet['characteristics'][$char] ?? null;

        if ($rawValue === null) {
            return response()->json(['error' => "Brak cechy: {$char}"], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $modifier  = $request->integer('modifier', 0);
        $half      = $request->boolean('half', false);
        $label     = $request->input('label', $char);
        $base      = $half ? intdiv((int) $rawValue, 2) : (int) $rawValue;
        // Premię liczymy po stronie serwera z umiejętności zapisanej na karcie NPC
        $skillBonus = $request->filled('skill_index')
            ? $this->npcSkillBonus($sheet, $request->integer('skill_index'), $char)
            : 0;
        $skillId = $request->filled('skill_index')
            ? ($sheet['skills'][$request->integer('skill_index')]['skill_id'] ?? null)
            : ($request->filled('skill_id') ? $request->integer('skill_id') : null);
        $skill = $skillId ? Skill::find($skillId) : null;
        if ($skill?->characteristic === $char) {
            $skillBonus += SkillTestOutcome::talentBonus(NpcCombatant::hero($token), $skill);
        }
        $effective = max(0, $base + $skillBonus + $modifier);

        $roll   = random_int(1, 100);
        $passed = $roll <= $effective;

        $text = json_encode([
            'skill'                => $label,
            'skill_bonus'          => $skillBonus,
            'characteristic'       => $char,
            'characteristic_value' => (int) $rawValue,
            'effective_value'      => $effective,
            'modifier'             => $modifier,
            'half'                 => $half,
            'roll'                 => $roll,
            'passed'               => $passed,
            'fumble'               => SkillTestOutcome::isFumble($roll),
            'levels'               => SkillTestOutcome::levels($roll, $effective),
            'hit_location'         => HitLocation::forTest($request->input('characteristic'), $roll, $effective),
        ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

        $message = $this->chatRepository->saveMessage($request->user()->id, $token->name, $text, $this->currentCampaign()->id(), 'skill_test', $token->image);
        broadcast(new MessageSentEvent($message, $this->currentCampaign()->id()));

        return response()->json(['message' => $message], Response::HTTP_CREATED);
    }

    // ────────────────────────────────────────────────────────────────────────
    // Nazwa pliku obrazka tokenu — czat pokazuje ją zamiast zdjęcia autora wiadomości
    private function tokenImage(int $tokenId): ?string
    {
        return Token::where('campaign_id', $this->currentCampaign()->id())->whereKey($tokenId)->value('image');
    }

    // MG ma dostęp do każdego bohatera w bieżącej kampanii; gracz wyłącznie do własnego
    private function authorizeHeroAccess(Hero $hero): void
    {
        $user = auth()->user();
        abort_unless($this->currentCampaign()->isGm() || $hero->user_id === $user?->id, 403);
    }

    // Poziom (+10/+20) liczy się tylko do testu cechy, z którą powiązana jest ta umiejętność
    private function npcSkillBonus(array $sheet, int $index, string $characteristic): int
    {
        $entry = $sheet['skills'][$index] ?? null;
        $level = (int) ($entry['level'] ?? 0);

        if (!in_array($level, [10, 20], true)) {
            return 0;
        }

        return Skill::find($entry['skill_id'])?->characteristic === $characteristic ? $level : 0;
    }

    /**
     * Uczestnicy walki zbudowani z tokenów stojących na mapie bieżącej kampanii.
     */
    private function participantsFromTokens(array $tokenIds): array
    {
        return Token::with(['hero.characteristic'])
            ->where('campaign_id', $this->currentCampaign()->id())
            ->whereIn('id', $tokenIds)
            ->where('on_map', true)
            ->get()
            ->map(function (Token $token): array {
                $isNpc = is_null($token->hero_id);

                if ($isNpc) {
                    $zr = (int) ($token->sheet['characteristics']['Zr'] ?? 0);
                } else {
                    $char = $token->hero?->characteristic['Zr'] ?? null;
                    $zr   = $char ? ($char->pivot->start_value + $char->pivot->advancement) : 0;
                }

                return [
                    'token_id'   => $token->id,
                    'name'       => $token->name,
                    'image_url'  => $token->image ? $token->image_url : null,
                    'is_npc'     => $isNpc,
                    'hero_id'    => $token->hero_id,
                    'zr'         => $zr,
                    'initiative' => null,
                    'roll'       => null,
                ];
            })
            ->values()
            ->toArray();
    }

    private function allRolled(array $participants): bool
    {
        return array_all($participants, static fn(array $p): bool => $p['initiative'] !== null);
    }

    private function sortParticipants(array $participants): array
    {
        usort($participants, static function (array $a, array $b): int {
            $ai = $a['initiative'] ?? PHP_INT_MIN;
            $bi = $b['initiative'] ?? PHP_INT_MIN;
            return $bi <=> $ai; // malejąco
        });

        return $participants;
    }
}
