<?php

namespace Tests\Feature;

use App\Models\Campaign;
use App\Models\CampaignMember;
use App\Models\User;
use App\Providers\AppServiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Tests\TestCase;

class SuperadminGateTest extends TestCase
{
    use RefreshDatabase;

    public function test_superadmin_passes_every_superadmin_ability(): void
    {
        $superadmin = User::factory()->create(['is_superadmin' => true]);

        foreach (AppServiceProvider::SUPERADMIN_ABILITIES as $ability) {
            $this->assertTrue(Gate::forUser($superadmin)->allows($ability), $ability);
        }
    }

    public function test_regular_user_and_gm_fail_every_superadmin_ability(): void
    {
        $gm = User::factory()->create(['is_superadmin' => false]);
        $campaign = Campaign::create(['name' => 'Kampania', 'owner_id' => $gm->id, 'invite_code' => Str::random(10)]);
        CampaignMember::create([
            'campaign_id' => $campaign->id,
            'user_id' => $gm->id,
            'role' => CampaignMember::ROLE_GM,
            'joined_at' => now(),
        ]);

        foreach (AppServiceProvider::SUPERADMIN_ABILITIES as $ability) {
            $this->assertTrue(Gate::forUser($gm)->denies($ability), $ability);
        }
    }

    public function test_superadmin_flag_does_not_grant_undefined_abilities(): void
    {
        $superadmin = User::factory()->create(['is_superadmin' => true]);

        $this->assertTrue(Gate::forUser($superadmin)->denies('campaign.gm-anything'));
    }
}
