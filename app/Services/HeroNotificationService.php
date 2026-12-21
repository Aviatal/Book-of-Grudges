<?php

namespace App\Services;

use App\Events\HeroNotificationCreated;
use App\Exceptions\NotEnoughMoneyException;
use App\Models\Hero;
use App\Models\HeroNotification;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class HeroNotificationService
{
    public function __construct(private readonly TransactionsService $transactionsService) {}

    public function send(int $heroId, string $type, array $payload = []): void
    {
        HeroNotification::create(['hero_id' => $heroId, 'type' => $type, 'payload' => $payload]);

        // Powiadomienie już czeka w bazie, więc awaria Reverba nie może przerwać rozdawania.
        rescue(fn () => event(new HeroNotificationCreated($heroId)));
    }

    /**
     * Realizuje zakup dokładnie raz, po cenie ustalonej przez MG.
     *
     * @throws NotEnoughMoneyException
     */
    public function acceptPurchase(Hero $hero, HeroNotification $notification, bool $keep): array
    {
        $result = DB::transaction(function () use ($hero, $notification, $keep) {
            $pending = HeroNotification::query()->whereNull('read_at')->lockForUpdate()->find($notification->id);
            abort_if($pending === null, Response::HTTP_CONFLICT, 'Ten zakup został już rozliczony.');

            try {
                $result = $this->transactionsService->equipMarketplaceItem(
                    Hero::query()->lockForUpdate()->findOrFail($hero->id),
                    $pending->payload['item_id'],
                    $pending->payload['price'],
                    $pending->payload['custom_name'],
                    $keep,
                );
            } catch (NotEnoughMoneyException $exception) {
                // Bez pieniędzy transakcja przepada — inaczej popup wracałby w nieskończoność.
                $result = $exception;
            }

            $pending->update(['read_at' => now()]);

            return $result;
        });

        if ($result instanceof NotEnoughMoneyException) {
            throw $result;
        }

        return $result;
    }
}
