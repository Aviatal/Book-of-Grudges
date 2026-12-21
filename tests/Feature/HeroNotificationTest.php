<?php

namespace Tests\Feature;

use App\Events\HeroNotificationCreated;
use App\Models\Campaign;
use App\Models\CampaignMember;
use App\Models\Hero;
use App\Models\HeroNotification;
use App\Models\MarketplaceItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Tests\TestCase;

class HeroNotificationTest extends TestCase
{
    use RefreshDatabase;

    private Campaign $campaign;

    private User $gm;

    private User $player;

    private Hero $hero;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([HeroNotificationCreated::class]);

        $this->gm = User::factory()->create(['is_active' => true]);
        $this->player = User::factory()->create(['is_active' => true]);
        $this->campaign = Campaign::create([
            'name' => 'Kampania testowa',
            'owner_id' => $this->gm->id,
            'invite_code' => Str::random(10),
        ]);
        foreach ([[$this->gm, CampaignMember::ROLE_GM], [$this->player, CampaignMember::ROLE_PLAYER]] as [$user, $role]) {
            CampaignMember::create([
                'campaign_id' => $this->campaign->id,
                'user_id' => $user->id,
                'role' => $role,
                'joined_at' => now(),
            ]);
        }
        $this->hero = Hero::create([
            'user_id' => $this->player->id,
            'campaign_id' => $this->campaign->id,
            'name' => 'Bohater',
            'race' => 'Człowiek',
        ]);
        $this->hero->forceFill(['gold_crowns' => 1, 'silver_shillings' => 0, 'brass_pennies' => 0, 'fortune_points' => 0])->save();
    }

    private function actingIn(User $user): static
    {
        return $this->actingAs($user)->withSession(['current_campaign_id' => $this->campaign->id]);
    }

    private function url(string $suffix = ''): string
    {
        return "/karta-postaci/{$this->hero->id}/notifications{$suffix}";
    }

    private function sendPurchase(int $price): HeroNotification
    {
        $commonId = DB::table('common_items')->insertGetId(['name' => 'Lina', 'price' => $price, 'loading' => 1]);
        $item = new MarketplaceItem;
        $item->forceFill(['tradeable_id' => $commonId, 'tradeable_type' => 'App\Models\CommonItems'])->save();

        $this->actingIn($this->gm)
            ->post('/panel/purchases', ['hero_id' => $this->hero->id, 'item_id' => $item->id, 'price' => $price])
            ->assertOk();

        return HeroNotification::query()->latest('id')->firstOrFail();
    }

    public function test_fortune_point_waits_until_player_confirms_it(): void
    {
        $this->actingIn($this->gm)
            ->post('/panel/fortune-points/assign-fortune-point', ['heroId' => $this->hero->id])
            ->assertOk();
        Event::assertDispatched(HeroNotificationCreated::class);

        $id = $this->actingIn($this->player)->getJson($this->url())
            ->assertOk()
            ->assertJsonPath('notifications.0.type', 'fortune_point')
            ->assertJsonPath('hero.fortune_points', 1)
            ->json('notifications.0.id');

        $this->actingIn($this->player)->postJson($this->url("/{$id}/read"))->assertOk();
        $this->actingIn($this->player)->getJson($this->url())->assertJsonCount(0, 'notifications');
    }

    public function test_only_owner_can_see_and_confirm_notifications(): void
    {
        $notification = $this->sendPurchase(100);

        $this->actingIn($this->gm)->getJson($this->url())->assertForbidden();
        $this->actingIn($this->gm)->postJson($this->url("/{$notification->id}/accept"), ['keep' => true])->assertForbidden();
        $this->assertNull($notification->fresh()->read_at);
    }

    public function test_purchase_is_charged_exactly_once_at_the_price_set_by_gm(): void
    {
        $notification = $this->sendPurchase(100);
        $accept = $this->url("/{$notification->id}/accept");

        $this->actingIn($this->player)->postJson($this->url("/{$notification->id}/read"))->assertUnprocessable();
        $this->actingIn($this->player)->postJson($accept, ['keep' => true, 'price' => 0])->assertOk();
        $this->actingIn($this->player)->postJson($accept, ['keep' => true])->assertConflict();

        // 240 pensów - 100 = 11 szylingów i 8 pensów
        $hero = $this->hero->fresh();
        $this->assertSame([0, 11, 8], [$hero->gold_crowns, $hero->silver_shillings, $hero->brass_pennies]);
        $this->assertSame(1, $hero->inventory()->count());
    }

    public function test_item_used_immediately_is_paid_for_but_not_stored(): void
    {
        $notification = $this->sendPurchase(100);

        $this->actingIn($this->player)->postJson($this->url("/{$notification->id}/accept"), ['keep' => false])->assertOk();

        $this->assertSame(11, $this->hero->fresh()->silver_shillings);
        $this->assertSame(0, $this->hero->inventory()->count());
    }

    public function test_purchase_without_enough_money_is_dropped(): void
    {
        $notification = $this->sendPurchase(1000);

        $this->actingIn($this->player)->postJson($this->url("/{$notification->id}/accept"), ['keep' => true])->assertStatus(402);

        $this->assertNotNull($notification->fresh()->read_at);
        $this->assertSame(1, $this->hero->fresh()->gold_crowns);
        $this->assertSame(0, $this->hero->inventory()->count());
    }
}
