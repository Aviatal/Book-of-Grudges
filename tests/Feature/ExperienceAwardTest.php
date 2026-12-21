<?php

namespace Tests\Feature;

use App\Events\HeroNotificationCreated;
use App\Models\Campaign;
use App\Models\CampaignMember;
use App\Models\Hero;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ExperienceAwardTest extends TestCase
{
    use RefreshDatabase;

    public static function totalExperienceProvider(): array
    {
        return [
            'bohater z dotychczasowymi PD' => [500, 650],
            'bohater bez zapisanej sumy PD' => [null, 150],
        ];
    }

    #[DataProvider('totalExperienceProvider')]
    public function test_award_increases_current_and_total_experience(?int $total, int $expectedTotal): void
    {
        Event::fake([HeroNotificationCreated::class]);
        $gm = User::factory()->create(['is_active' => true]);
        $campaign = Campaign::create([
            'name' => 'Kampania testowa',
            'owner_id' => $gm->id,
            'invite_code' => Str::random(10),
        ]);
        CampaignMember::create([
            'campaign_id' => $campaign->id,
            'user_id' => $gm->id,
            'role' => CampaignMember::ROLE_GM,
            'joined_at' => now(),
        ]);
        $hero = Hero::create([
            'user_id' => $gm->id,
            'campaign_id' => $campaign->id,
            'name' => 'Bohater',
            'race' => 'Człowiek',
        ]);
        $hero->forceFill(['current_experience' => 100, 'all_experience' => $total])->save();

        $this->actingAs($gm)
            ->withSession(['current_campaign_id' => $campaign->id])
            ->post('/panel/experience/save-experience', [
                'commonExperience' => 100,
                'heroesExperience' => [$hero->id => 50],
                'heroesNotes' => [],
            ])
            ->assertOk();

        $this->assertSame(250, $hero->fresh()->current_experience);
        $this->assertSame($expectedTotal, $hero->fresh()->all_experience);
        Event::assertDispatched(HeroNotificationCreated::class);
    }

    public function test_common_experience_reaches_heroes_without_individual_entry(): void
    {
        Event::fake([HeroNotificationCreated::class]);
        $gm = User::factory()->create(['is_active' => true]);
        $campaign = Campaign::create([
            'name' => 'Kampania testowa',
            'owner_id' => $gm->id,
            'invite_code' => Str::random(10),
        ]);
        $heroes = [];
        foreach ([CampaignMember::ROLE_GM, CampaignMember::ROLE_PLAYER, CampaignMember::ROLE_PLAYER] as $role) {
            $user = $role === CampaignMember::ROLE_GM ? $gm : User::factory()->create(['is_active' => true]);
            CampaignMember::create([
                'campaign_id' => $campaign->id,
                'user_id' => $user->id,
                'role' => $role,
                'joined_at' => now(),
            ]);
            if ($role === CampaignMember::ROLE_PLAYER) {
                $heroes[] = Hero::create([
                    'user_id' => $user->id,
                    'campaign_id' => $campaign->id,
                    'name' => 'Bohater '.$user->id,
                    'race' => 'Człowiek',
                ]);
            }
        }

        $this->actingAs($gm)
            ->withSession(['current_campaign_id' => $campaign->id])
            ->post('/panel/experience/save-experience', [
                'commonExperience' => 100,
                'heroesExperience' => [$heroes[0]->id => 20],
            ])
            ->assertOk();

        $this->assertSame(120, $heroes[0]->fresh()->all_experience);
        $this->assertSame(100, $heroes[1]->fresh()->current_experience);
        $this->assertSame(100, $heroes[1]->fresh()->all_experience);
        Event::assertDispatchedTimes(HeroNotificationCreated::class, 2);
    }
}
