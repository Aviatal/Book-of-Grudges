<?php

namespace Tests\Feature;

use App\Models\Campaign;
use App\Models\CampaignMember;
use App\Models\Message;
use App\Models\Token;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class CombatParticipantsTest extends TestCase
{
    use RefreshDatabase;

    private User $gm;
    private Campaign $campaign;

    protected function setUp(): void
    {
        parent::setUp();

        $this->gm = User::factory()->create(['is_active' => true]);
        $this->campaign = Campaign::create(['name' => 'Test', 'owner_id' => $this->gm->id, 'invite_code' => Str::random(10)]);
        CampaignMember::create([
            'campaign_id' => $this->campaign->id,
            'user_id' => $this->gm->id,
            'role' => CampaignMember::ROLE_GM,
            'joined_at' => now(),
        ]);

        $this->actingAs($this->gm)->withSession(['current_campaign_id' => $this->campaign->id]);
    }

    public function test_token_added_during_initiative_phase_waits_for_its_roll(): void
    {
        $first = $this->token('Zbój', 30);
        $late = $this->token('Herszt', 40);
        $this->postJson('/session/combat/start', ['token_ids' => [$first->id]])->assertCreated();

        $this->postJson('/session/combat/participants', ['token_ids' => [$first->id, $late->id]])
            ->assertOk()
            ->assertJsonCount(2, 'participants')
            ->assertJsonPath('participants.1.initiative', null);
    }

    public function test_token_added_during_turns_rolls_at_once_and_keeps_current_turn(): void
    {
        $slow = $this->token('Wolny', 20);
        $fast = $this->token('Szybki', 90);
        $this->startRolled([$slow]);

        $state = $this->postJson('/session/combat/participants', ['token_ids' => [$fast->id]])
            ->assertOk()
            ->json();

        $this->assertSame([$fast->id, $slow->id], array_column($state['participants'], 'token_id'));
        $this->assertNotNull($state['participants'][0]['initiative']);
        $this->assertSame(1, $state['current_index']);
        $this->assertSame(2, Message::where('type', 'roll')->count());
    }

    public function test_removing_an_earlier_participant_keeps_current_turn(): void
    {
        [$a, $b, $c] = [$this->token('A', 90), $this->token('B', 50), $this->token('C', 10)];
        $this->startRolled([$a, $b, $c]);
        $this->patchJson('/session/combat/turn', ['direction' => 'next'])->assertOk();

        $this->deleteJson("/session/combat/participants/{$a->id}")
            ->assertOk()
            ->assertJsonPath('current_index', 0)
            ->assertJsonPath('round', 1)
            ->assertJsonPath('participants.0.token_id', $b->id);
    }

    public function test_removing_the_last_in_order_during_their_turn_starts_new_round(): void
    {
        [$a, $b] = [$this->token('A', 90), $this->token('B', 10)];
        $this->startRolled([$a, $b]);
        $this->patchJson('/session/combat/turn', ['direction' => 'next'])->assertOk();

        $this->deleteJson("/session/combat/participants/{$b->id}")
            ->assertOk()
            ->assertJsonPath('current_index', 0)
            ->assertJsonPath('round', 2);
    }

    public function test_gm_overrides_initiative_and_current_turn_stays(): void
    {
        [$a, $b, $c] = [$this->token('A', 90), $this->token('B', 50), $this->token('C', 10)];
        $this->startRolled([$a, $b, $c]);

        $this->patchJson("/session/combat/participants/{$c->id}", ['initiative' => 200])
            ->assertOk()
            ->assertJsonPath('participants.0.token_id', $c->id)
            ->assertJsonPath('participants.0.roll', null)
            ->assertJsonPath('current_index', 1);
    }

    public function test_last_participant_cannot_be_removed(): void
    {
        $token = $this->token('Zbój', 30);
        $this->startRolled([$token]);

        $this->deleteJson("/session/combat/participants/{$token->id}")->assertUnprocessable();
    }

    public function test_player_cannot_change_participants(): void
    {
        $token = $this->token('Zbój', 30);
        $player = User::factory()->create(['is_active' => true]);
        CampaignMember::create([
            'campaign_id' => $this->campaign->id,
            'user_id' => $player->id,
            'role' => CampaignMember::ROLE_PLAYER,
            'joined_at' => now(),
        ]);

        $this->actingAs($player)->withSession(['current_campaign_id' => $this->campaign->id]);

        $this->postJson('/session/combat/participants', ['token_ids' => [$token->id]])->assertForbidden();
        $this->deleteJson("/session/combat/participants/{$token->id}")->assertForbidden();
        $this->patchJson("/session/combat/participants/{$token->id}", ['initiative' => 50])->assertForbidden();
    }

    private function token(string $name, int $agility): Token
    {
        $token = Token::create(['name' => $name, 'x' => 0, 'y' => 0, 'campaign_id' => $this->campaign->id, 'on_map' => true]);
        $token->sheet = ['characteristics' => ['Zr' => $agility]];
        $token->save();

        return $token;
    }

    /** @param Token[] $tokens */
    private function startRolled(array $tokens): void
    {
        $this->postJson('/session/combat/start', ['token_ids' => array_column($tokens, 'id')])->assertCreated();
        $this->postJson('/session/combat/roll-npc')->assertOk();
    }
}
