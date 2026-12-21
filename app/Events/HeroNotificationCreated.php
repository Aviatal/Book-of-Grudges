<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Sam sygnał „masz coś nowego” — treść przeglądarka pobiera z kolejki w bazie.
 */
class HeroNotificationCreated implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets;

    public function __construct(public int $heroId) {}

    public function broadcastOn(): Channel
    {
        return new PrivateChannel('hero.'.$this->heroId);
    }

    public function broadcastAs(): string
    {
        return 'hero.notification';
    }
}
