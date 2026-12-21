<?php

namespace App\Http\Controllers;

use App\Models\Token;
use App\Services\NpcActionService;
use App\Support\DamageReduction;
use App\Support\NpcCombatant;
use App\Support\SpellCasting;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Akcje tokenu NPC dostępne tylko dla Mistrza Gry. Testy cech i umiejętności
 * obsługuje CombatController::rollNpcTest.
 */
class NpcActionsController extends Controller
{
    public function __construct(private readonly NpcActionService $npcActionService) {}

    public function show(Token $token): JsonResponse
    {
        $this->abortUnlessNpcOfGm($token);

        return response()->json($this->npcActionService->actions($token));
    }

    public function damageReduction(Token $token): JsonResponse
    {
        $this->abortUnlessNpcOfGm($token);

        return response()->json(DamageReduction::forHero(NpcCombatant::hero($token)));
    }

    public function rollAttack(Request $request, Token $token): JsonResponse
    {
        $this->abortUnlessNpcOfGm($token);
        $request->validate([
            'weapon_id' => ['required', 'integer', 'min:0'],
            'condition_met' => ['boolean'],
        ]);

        $message = $this->npcActionService->rollAttack(
            $request->user(),
            $token,
            $request->integer('weapon_id'),
            $request->boolean('condition_met'),
        );

        return response()->json(['message' => $message], Response::HTTP_CREATED);
    }

    public function rollSpell(Request $request, Token $token): JsonResponse
    {
        $this->abortUnlessNpcOfGm($token);
        $request->validate(['spell_id' => ['required', 'integer']] + SpellCasting::OPTION_RULES);

        try {
            $message = $this->npcActionService->rollSpell(
                $request->user(),
                $token,
                $request->integer('spell_id'),
                SpellCasting::options($request->all()),
            );
        } catch (AuthorizationException $exception) {
            return response()->json(['error' => $exception->getMessage()], Response::HTTP_FORBIDDEN);
        }

        return response()->json(['message' => $message], Response::HTTP_CREATED);
    }

    // Token bohatera gracza ma własne akcje na czacie — tu tylko NPC
    private function abortUnlessNpcOfGm(Token $token): void
    {
        $this->abortUnlessGm();
        abort_if($token->hero_id !== null, Response::HTTP_UNPROCESSABLE_ENTITY, 'To nie jest token NPC.');
    }
}
