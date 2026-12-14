<?php

namespace Tests\Feature;

use App\Models\Campaign;
use App\Models\CampaignMember;
use App\Models\Message;
use App\Models\Skill;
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

    public function test_npc_skill_level_raises_the_threshold_only_for_its_characteristic(): void
    {
        $gm = User::factory()->create(['is_active' => true]);
        $campaign = Campaign::create(['name' => 'Test', 'owner_id' => $gm->id, 'invite_code' => Str::random(10)]);
        CampaignMember::create([
            'campaign_id' => $campaign->id,
            'user_id' => $gm->id,
            'role' => CampaignMember::ROLE_GM,
            'joined_at' => now(),
        ]);
        $skill = Skill::forceCreate(['name' => 'Wiedza', 'characteristic' => 'Int', 'description' => 'Test', 'type' => 'PODSTAWOWA']);
        $token = Token::create(['name' => 'Uczony', 'x' => 0, 'y' => 0, 'campaign_id' => $campaign->id]);
        $token->sheet = [
            'characteristics' => ['Int' => 40, 'WW' => 30],
            'skills' => [['skill_id' => $skill->id, 'specialization' => 'Imperium', 'level' => 20]],
        ];
        $token->save();

        foreach (['Int' => [60, 20], 'WW' => [30, 0]] as $characteristic => [$effective, $bonus]) {
            $this->actingAs($gm)
                ->withSession(['current_campaign_id' => $campaign->id])
                ->postJson("/session/tokens/{$token->id}/roll", ['characteristic' => $characteristic, 'skill_index' => 0])
                ->assertCreated();

            $payload = json_decode(Message::where('type', 'skill_test')->latest('id')->first()->text, true);

            $this->assertSame($effective, $payload['effective_value']);
            $this->assertSame($bonus, $payload['skill_bonus']);
        }
    }
}
