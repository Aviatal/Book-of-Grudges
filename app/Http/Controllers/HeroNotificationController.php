<?php

namespace App\Http\Controllers;

use App\Exceptions\NotEnoughMoneyException;
use App\Models\Hero;
use App\Models\HeroNotification;
use App\Services\HeroNotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class HeroNotificationController extends Controller
{
    public function __construct(private readonly HeroNotificationService $notificationService) {}

    public function index(Hero $hero): JsonResponse
    {
        abort_unless($hero->user_id === Auth::id(), 403);

        $notifications = HeroNotification::query()
            ->where('hero_id', $hero->id)
            ->whereNull('read_at')
            ->orderBy('id')
            ->get(['id', 'type', 'payload']);

        // Aktualne wartości zamiast przyrostów — zaległy popup nie doliczy PD drugi raz.
        return response()->json([
            'notifications' => $notifications,
            'hero' => $hero->only(['current_experience', 'all_experience', 'fortune_points']),
        ]);
    }

    public function read(Hero $hero, HeroNotification $notification): JsonResponse
    {
        $this->authorizeNotification($hero, $notification);
        // Zakup rozlicza wyłącznie accept().
        abort_if($notification->type === HeroNotification::TYPE_PURCHASE, Response::HTTP_UNPROCESSABLE_ENTITY);

        if ($notification->read_at === null) {
            $notification->update(['read_at' => now()]);
        }

        return response()->json('ok');
    }

    public function accept(Request $request, Hero $hero, HeroNotification $notification): JsonResponse
    {
        $this->authorizeNotification($hero, $notification);
        abort_unless($notification->type === HeroNotification::TYPE_PURCHASE, Response::HTTP_UNPROCESSABLE_ENTITY);

        try {
            return response()->json(
                $this->notificationService->acceptPurchase($hero, $notification, $request->boolean('keep'))
            );
        } catch (NotEnoughMoneyException $exception) {
            return response()->json(['message' => $exception->getMessage()], Response::HTTP_PAYMENT_REQUIRED);
        }
    }

    private function authorizeNotification(Hero $hero, HeroNotification $notification): void
    {
        abort_unless($hero->user_id === Auth::id(), 403);
        abort_unless($notification->hero_id === $hero->id, 404);
    }
}
