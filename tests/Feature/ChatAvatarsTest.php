<?php

namespace Tests\Feature;

use App\Models\Campaign;
use App\Models\Hero;
use App\Models\Token;
use App\Models\User;
use App\Repositories\ChatRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class ChatAvatarsTest extends TestCase
{
    use RefreshDatabase;

    public function test_avatars_come_from_hero_tokens_with_an_image(): void
    {
        $withImage = User::factory()->create();
        $withoutImage = User::factory()->create();
        $withoutToken = User::factory()->create();
        $campaign = Campaign::create(['name' => 'Test', 'owner_id' => $withImage->id, 'invite_code' => Str::random(10)]);

        $hero = fn (User $user): Hero => Hero::create([
            'user_id' => $user->id,
            'campaign_id' => $campaign->id,
            'name' => "Bohater {$user->id}",
            'race' => 'Człowiek',
        ]);
        $token = fn (Hero $hero, ?string $image) => Token::create([
            'campaign_id' => $campaign->id,
            'hero_id' => $hero->id,
            'name' => $hero->name,
            'x' => 0,
            'y' => 0,
            'image' => $image,
        ]);

        $token($hero($withImage), 'bohater.png');
        $token($hero($withoutImage), null);
        $hero($withoutToken);

        $avatars = app(ChatRepository::class)->getAvatars($campaign->id);

        $this->assertSame([$withImage->id], array_keys($avatars));
        $this->assertStringEndsWith('tokens/bohater.png', $avatars[$withImage->id]);
    }
}
