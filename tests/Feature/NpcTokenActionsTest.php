<?php

namespace Tests\Feature;

use App\Models\Armor;
use App\Models\ArmorLocation;
use App\Models\Campaign;
use App\Models\CampaignMember;
use App\Models\Message;
use App\Models\Skill;
use App\Models\Spell;
use App\Models\Talent;
use App\Models\Token;
use App\Models\User;
use App\Models\Weapon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class NpcTokenActionsTest extends TestCase
{
    use RefreshDatabase;

    private User $gm;
    private User $player;
    private Campaign $campaign;

    protected function setUp(): void
    {
        parent::setUp();

        $this->gm = User::factory()->create(['is_active' => true]);
        $this->player = User::factory()->create(['is_active' => true]);
        $this->campaign = Campaign::create(['name' => 'Test', 'owner_id' => $this->gm->id, 'invite_code' => Str::random(10)]);
        foreach ([[$this->gm, CampaignMember::ROLE_GM], [$this->player, CampaignMember::ROLE_PLAYER]] as [$user, $role]) {
            CampaignMember::create(['campaign_id' => $this->campaign->id, 'user_id' => $user->id, 'role' => $role, 'joined_at' => now()]);
        }
    }

    public function test_attack_uses_the_weapon_entry_and_talents_from_the_npc_sheet(): void
    {
        $sword = Weapon::forceCreate(['name' => 'Miecz', 'power' => 0, 'add_hero_power' => true, 'is_ranged' => false, 'price' => 1, 'loading' => 1, 'availability' => 'Mała']);
        $talent = $this->talent('Silny cios');
        $token = $this->token([
            'characteristics' => ['K' => 42],
            'weapons' => [['weapon_id' => $sword->id], ['weapon_id' => $sword->id, 'custom_name' => 'Kordelas']],
            'talents' => [['talent_id' => $talent->id]],
        ]);

        // Ta sama broń dwa razy — front wskazuje wpis na karcie, nie broń z katalogu
        $this->asGm()->getJson("/session/tokens/{$token->id}/actions")
            ->assertOk()
            ->assertJsonPath('weapons.1.id', 1)
            ->assertJsonPath('weapons.1.name', 'Kordelas')
            ->assertJsonPath('weapons.1.attack', 5);

        $this->asGm()->postJson("/session/tokens/{$token->id}/roll-attack", ['weapon_id' => 1])->assertCreated();

        $message = Message::where('type', 'attack')->sole();
        $payload = json_decode($message->text, true);
        $this->assertSame(['Zbój', 'Kordelas', 5], [$message->author_name, $payload['weapon'], $payload['bonus']]);
        $this->assertStringEndsWith('tokens/zboj.webp', $message->avatar_url);

        $this->asGm()->postJson("/session/tokens/{$token->id}/roll-attack", ['weapon_id' => 7])->assertNotFound();
    }

    public function test_damage_reduction_adds_toughness_to_the_armor_from_the_sheet(): void
    {
        $armor = Armor::create(['name' => 'Kaftan', 'category' => 'SKÓRZANA', 'price' => 1, 'loading' => 1, 'armor_points' => 1, 'availability' => 'Mała']);
        $body = ArmorLocation::forceCreate(['name' => 'Korpus']);
        $armor->locations()->attach($body->id);
        $token = $this->token(['characteristics' => ['Odp' => 35], 'armor' => [['armor_id' => $armor->id]]]);

        $response = $this->asGm()->getJson("/session/tokens/{$token->id}/damage-reduction")->assertOk();

        $totals = array_column($response->json('locations'), 'total', 'name');
        $this->assertSame([4, 3], [$totals['Korpus'], $totals['Głowa']]);
    }

    public function test_npc_casts_spells_only_when_the_sheet_meets_the_requirements(): void
    {
        $magic = $this->talent('Magia prosta (tajemna)');
        $spell = Spell::forceCreate(['name' => 'Magiczne żądło', 'type' => 'PROSTA', 'specialization' => 'Tajemna', 'casting_number' => 3, 'casting_duration' => 'akcja', 'effect_duration' => 'x', 'ingredient' => 'pióro (+1)', 'description' => 'x', 'talent_id' => $magic->id]);
        $channelling = $this->skill('Splatanie magii', 'SW');
        $language = $this->skill('Język tajemny', 'Int');
        $sheet = [
            'characteristics' => ['Mag' => 1, 'SW' => 40, 'Int' => 40],
            'skills' => [['skill_id' => $channelling->id]],
            'talents' => [['talent_id' => $magic->id]],
        ];
        $token = $this->token($sheet);
        $options = ['spell_id' => $spell->id, 'dice' => 1];

        $this->asGm()->getJson("/session/tokens/{$token->id}/actions")
            ->assertJsonPath('spells.can_cast', false)
            ->assertJsonCount(1, 'spells.missing');
        $this->asGm()->postJson("/session/tokens/{$token->id}/roll-spell", $options)->assertForbidden();

        $token->update(['sheet' => ['skills' => [['skill_id' => $channelling->id], ['skill_id' => $language->id]]] + $sheet]);

        $this->asGm()->getJson("/session/tokens/{$token->id}/actions")
            ->assertJsonPath('spells.can_cast', true)
            ->assertJsonPath('spells.channelling.hero_skill_id', 0);
        $this->asGm()->postJson("/session/tokens/{$token->id}/roll-spell", $options)->assertCreated();

        $this->assertSame('Zbój', Message::where('type', 'spell_cast')->sole()->author_name);
    }

    public function test_skill_list_and_tests_apply_npc_talents(): void
    {
        $channelling = $this->skill('Splatanie magii', 'SW');
        $sense = $this->talent('Zmysł magii');
        $token = $this->token(['characteristics' => ['SW' => 40], 'talents' => [['talent_id' => $sense->id]]]);

        $this->asGm()->getJson("/session/tokens/{$token->id}/actions")
            ->assertJsonPath('skills.0.skill_bonus', 10)
            ->assertJsonPath('characteristics.0', ['key' => 'SW', 'val' => 40]);

        $this->asGm()->postJson("/session/tokens/{$token->id}/roll", ['characteristic' => 'SW', 'skill_id' => $channelling->id])->assertCreated();

        $this->assertSame(50, json_decode(Message::where('type', 'skill_test')->sole()->text, true)['effective_value']);
    }

    public function test_players_cannot_use_npc_actions(): void
    {
        $token = $this->token(null);
        $url = "/session/tokens/{$token->id}";

        $player = fn () => $this->actingAs($this->player)->withSession(['current_campaign_id' => $this->campaign->id]);
        $player()->getJson("{$url}/actions")->assertForbidden();
        $player()->getJson("{$url}/damage-reduction")->assertForbidden();
        $player()->postJson("{$url}/roll-attack", ['weapon_id' => 0])->assertForbidden();
        $player()->postJson("{$url}/roll-spell", ['spell_id' => 1, 'dice' => 1])->assertForbidden();
    }

    private function asGm(): static
    {
        return $this->actingAs($this->gm)->withSession(['current_campaign_id' => $this->campaign->id]);
    }

    /** @param array<string, mixed>|null $sheet */
    private function token(?array $sheet): Token
    {
        return Token::create(['name' => 'Zbój', 'x' => 0, 'y' => 0, 'campaign_id' => $this->campaign->id, 'sheet' => $sheet, 'image' => 'zboj.webp']);
    }

    private function talent(string $name): Talent
    {
        Talent::insert(['name' => $name, 'description' => 'x']);

        return Talent::where('name', $name)->sole();
    }

    private function skill(string $name, string $characteristic): Skill
    {
        return Skill::forceCreate(['name' => $name, 'characteristic' => $characteristic, 'description' => 'x', 'type' => 'PODSTAWOWA']);
    }
}
