<?php

namespace Tests\Feature;

use App\Models\Campaign;
use App\Models\CampaignMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class CriticalHitsPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_gm_sees_the_page_and_the_menu_link(): void
    {
        $this->actingAs($this->member(CampaignMember::ROLE_GM))
            ->get(route('critical-hits.index'))
            ->assertOk()
            ->assertSee('Jak rzucać')
            ->assertSee('Wypatroszony')
            ->assertSee('href="' . route('critical-hits.index') . '"', false);
    }

    public function test_player_has_no_access_and_no_menu_link(): void
    {
        $this->actingAs($this->member('player'))
            ->get(route('critical-hits.index'))
            ->assertRedirect(url('/'));

        $this->get(route('campaigns.index'))->assertDontSee(route('critical-hits.index'));
        $this->getJson(route('critical-hits.index'))->assertForbidden();
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('critical-hits.index'))->assertRedirect(route('login'));
    }

    public function test_tables_are_complete(): void
    {
        $tables = config('critical-hits');

        $this->assertSame(range(10, 100, 10), array_keys($tables['severity']));
        foreach ($tables['severity'] as $row) {
            $this->assertCount(10, $row);
        }

        foreach (['head', 'body', 'arm', 'leg'] as $table) {
            $this->assertCount(10, $tables['effects'][$table]);
        }

        // Przykłady ze str. 138 podręcznika: +7 i 85 => 7, +4 i 78 => 6.
        $this->assertSame(7, $tables['severity'][90][7 - 1]);
        $this->assertSame(6, $tables['severity'][80][4 - 1]);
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
