<?php

namespace Tests\Feature;

use App\Models\Campaign;
use App\Models\CampaignMember;
use App\Models\Hero;
use App\Models\User;
use App\Models\Weapon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class HeroWeaponBonusTest extends TestCase
{
    use RefreshDatabase;

    private Hero $hero;
    private Weapon $weapon;

    protected function setUp(): void
    {
        parent::setUp();

        $user = User::factory()->create(['is_active' => true]);
        $campaign = Campaign::create(['name' => 'Test', 'owner_id' => $user->id, 'invite_code' => Str::random(10)]);
        CampaignMember::create([
            'campaign_id' => $campaign->id,
            'user_id' => $user->id,
            'role' => CampaignMember::ROLE_GM,
            'joined_at' => now(),
        ]);
        $this->hero = Hero::create([
            'user_id' => $user->id,
            'campaign_id' => $campaign->id,
            'name' => 'Bohater',
            'race' => 'Człowiek',
        ]);
        $this->weapon = Weapon::create(['name' => 'Miecz testowy', 'is_ranged' => 0, 'power' => 0]);

        $this->actingAs($user)->withSession(['current_campaign_id' => $campaign->id]);
    }

    private function send(string $action, array $data)
    {
        return $this->postJson("/karta-postaci/{$this->hero->id}/{$action}", $data);
    }

    public function test_weapon_can_be_added_and_edited_with_attack_bonus(): void
    {
        $this->send('add-weapon', ['weaponId' => $this->weapon->id, 'damageBonus' => 2])
            ->assertOk()
            ->assertJsonPath('pivot.damage_bonus', 2);

        $this->send('edit-weapon', ['weaponId' => $this->weapon->id, 'additionalWeaponName' => 'Kieł', 'damageBonus' => 3])
            ->assertOk();

        $this->assertDatabaseHas('hero_weapons', [
            'hero_id' => $this->hero->id,
            'additional_weapon_name' => 'Kieł',
            'damage_bonus' => 3,
        ]);
    }

    public function test_invalid_bonus_is_rejected(): void
    {
        $this->send('add-weapon', ['weaponId' => $this->weapon->id, 'damageBonus' => 99])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['damageBonus']);
    }

    public function test_stowed_weapon_keeps_bonus_in_description(): void
    {
        $this->send('add-weapon', ['weaponId' => $this->weapon->id, 'damageBonus' => 1])
            ->assertOk();

        $this->send('unequip-weapon', ['weapon' => ['id' => $this->weapon->id, 'name' => 'Miecz testowy', 'loading' => 50]])
            ->assertOk()
            ->assertJsonPath('inventory.description', 'bonus do ataku +1');
    }
}
