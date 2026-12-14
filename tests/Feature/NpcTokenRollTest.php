<?php

namespace Tests\Feature;

use App\Models\Campaign;
use App\Models\CampaignMember;
use App\Models\Message;
use App\Models\Token;
use App\Models\User;
use App\Support\SkillTestOutcome;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class NpcTokenRollTest extends TestCase
{
    use RefreshDatabase;

    public function test_npc_roll_message_contains_fumble_and_levels(): void
    {
        $gm = User::factory()->create(['is_active' => true]);
        $campaign = Campaign::create(['name' => 'Test', 'owner_id' => $gm->id, 'invite_code' => Str::random(10)]);
        CampaignMember::create([
            'campaign_id' => $campaign->id,
            'user_id' => $gm->id,
            'role' => CampaignMember::ROLE_GM,
            'joined_at' => now(),
        ]);
        $token = Token::create(['name' => 'Zbój', 'x' => 0, 'y' => 0, 'campaign_id' => $campaign->id]);
        $token->sheet = ['characteristics' => ['WW' => 40]];
        $token->save();

        $this->actingAs($gm)
            ->withSession(['current_campaign_id' => $campaign->id])
            ->postJson("/session/tokens/{$token->id}/roll", ['characteristic' => 'WW', 'label' => 'Unik'])
            ->assertCreated();

        $payload = json_decode(Message::where('type', 'skill_test')->sole()->text, true);

        $this->assertSame(SkillTestOutcome::isFumble($payload['roll']), $payload['fumble']);
        $this->assertSame(SkillTestOutcome::levels($payload['roll'], 40), $payload['levels']);
    }
}
