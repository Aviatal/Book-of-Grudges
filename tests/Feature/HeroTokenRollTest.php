<?php

namespace Tests\Feature;

use App\Models\Campaign;
use App\Models\CampaignMember;
use App\Models\Characteristic;
use App\Models\Hero;
use App\Models\Message;
use App\Models\Skill;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class HeroTokenRollTest extends TestCase
{
    use RefreshDatabase;

    public function test_token_roll_adds_skill_level_bonus(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        $campaign = Campaign::create(['name' => 'Test', 'owner_id' => $user->id, 'invite_code' => Str::random(10)]);
        CampaignMember::create([
            'campaign_id' => $campaign->id,
            'user_id' => $user->id,
            'role' => CampaignMember::ROLE_PLAYER,
            'joined_at' => now(),
        ]);
        $hero = Hero::create([
            'user_id' => $user->id,
            'campaign_id' => $campaign->id,
            'name' => 'Bohater',
            'race' => 'Człowiek',
        ]);
        $characteristic = Characteristic::forceCreate(['short_name' => 'Int', 'name' => 'Inteligencja']);
        $hero->characteristic()->attach($characteristic->id, ['start_value' => 30, 'advancement' => 0]);
        $skill = Skill::forceCreate(['name' => 'Wiedza testowa', 'characteristic' => 'Int', 'type' => 'PODSTAWOWA', 'description' => 'Test']);
        $hero->skills()->attach($skill->id, ['hurdled' => true, 'first_level' => true, 'second_level' => true]);

        $this->actingAs($user)->withSession(['current_campaign_id' => $campaign->id]);

        $sheet = $this->getJson("/session/heroes/{$hero->id}/proxy")->assertOk()->assertJsonPath('skills.0.skill_bonus', 20);

        $this->postJson("/session/heroes/{$hero->id}/roll", [
            'characteristic' => 'Int',
            'label' => 'Wiedza testowa',
            'hero_skill_id' => $sheet->json('skills.0.hero_skill_id'),
        ])->assertCreated();

        $payload = json_decode(Message::where('type', 'skill_test')->sole()->text, true);

        $this->assertSame(20, $payload['skill_bonus']);
        $this->assertSame(50, $payload['effective_value']);
    }
}
