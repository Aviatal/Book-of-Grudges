<?php

namespace Tests\Feature;

use App\Models\Armor;
use App\Models\ArmorLocation;
use App\Models\Campaign;
use App\Models\CampaignMember;
use App\Models\Characteristic;
use App\Models\Hero;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class HeroDamageReductionTest extends TestCase
{
    use RefreshDatabase;

    public function test_reduction_sums_toughness_and_armor_per_location(): void
    {
        [$user, $campaign] = $this->member();
        $hero = Hero::create(['user_id' => $user->id, 'campaign_id' => $campaign->id, 'name' => 'Bohater', 'race' => 'Człowiek']);
        $resilience = Characteristic::forceCreate(['short_name' => 'Odp', 'name' => 'Odporność']);
        $hero->characteristic()->attach($resilience->id, ['start_value' => 34, 'advancement' => 5]);
        $torso = ArmorLocation::forceCreate(['name' => 'Korpus']);

        foreach (['Kaftan' => 1, 'Napierśnik' => 2] as $name => $points) {
            $armor = Armor::forceCreate(['name' => $name, 'category' => 'SKÓRZANA', 'price' => 1, 'loading' => 1, 'armor_points' => $points, 'availability' => 'Mała']);
            $armor->locations()->attach($torso->id);
            $hero->armors()->attach($armor->id);
        }

        $this->actingAs($user)->withSession(['current_campaign_id' => $campaign->id]);

        $this->getJson("/session/heroes/{$hero->id}/damage-reduction")
            ->assertOk()
            ->assertExactJson([
                'toughness' => 3,
                'locations' => [
                    ['name' => 'Głowa', 'armor' => 0, 'total' => 3],
                    ['name' => 'Ręce', 'armor' => 0, 'total' => 3],
                    ['name' => 'Korpus', 'armor' => 3, 'total' => 6],
                    ['name' => 'Nogi', 'armor' => 0, 'total' => 3],
                ],
            ]);
    }

    public function test_player_cannot_read_another_players_hero(): void
    {
        [$owner, $campaign] = $this->member();
        [$other] = $this->member($campaign);
        $hero = Hero::create(['user_id' => $owner->id, 'campaign_id' => $campaign->id, 'name' => 'Bohater', 'race' => 'Człowiek']);

        $this->actingAs($other)->withSession(['current_campaign_id' => $campaign->id]);

        $this->getJson("/session/heroes/{$hero->id}/damage-reduction")->assertForbidden();
    }

    /**
     * @return array{User, Campaign}
     */
    private function member(?Campaign $campaign = null): array
    {
        $user = User::factory()->create(['is_active' => true]);
        $campaign ??= Campaign::create(['name' => 'Test', 'owner_id' => $user->id, 'invite_code' => Str::random(10)]);
        CampaignMember::create([
            'campaign_id' => $campaign->id,
            'user_id' => $user->id,
            'role' => CampaignMember::ROLE_PLAYER,
            'joined_at' => now(),
        ]);

        return [$user, $campaign];
    }
}
