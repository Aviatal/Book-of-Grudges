<?php

namespace Tests\Feature;

use App\Models\Campaign;
use App\Models\CampaignMember;
use App\Models\Hero;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class SidebarNavigationTest extends TestCase
{
    use RefreshDatabase;

    public function test_gm_without_hero_gets_session_link_but_no_character_sheet(): void
    {
        $this->actingAs($this->member('gm'))
            ->get(route('campaigns.index'))
            ->assertOk()
            ->assertSee(route('session.index'))
            ->assertDontSee('Karta postaci')
            ->assertDontSee('Stwórz bohatera');
    }

    public function test_player_without_hero_gets_only_a_create_hero_link(): void
    {
        $this->actingAs($this->member('player'))
            ->get(route('campaigns.index'))
            ->assertOk()
            ->assertSee(route('session.index'))
            ->assertSee('Stwórz bohatera')
            ->assertDontSee('Karta postaci');
    }

    public function test_player_with_hero_gets_the_character_sheet_menu(): void
    {
        $user = $this->member('player');
        Hero::create([
            'user_id' => $user->id,
            'campaign_id' => $user->campaignMemberships()->value('campaign_id'),
            'name' => 'Bohater testowy',
            'race' => 'Człowiek',
        ]);

        $this->actingAs($user)
            ->get(route('campaigns.index'))
            ->assertOk()
            ->assertSee('Karta postaci')
            ->assertDontSee('Stwórz bohatera');
    }

    private function member(string $role): User
    {
        $this->withoutVite();

        $user = User::factory()->create(['is_active' => true]);
        $campaign = Campaign::create([
            'name' => 'Kampania testowa',
            'owner_id' => $user->id,
            'invite_code' => Str::random(10),
        ]);
        CampaignMember::create(['campaign_id' => $campaign->id, 'user_id' => $user->id, 'role' => $role, 'joined_at' => now()]);

        return $user;
    }
}
