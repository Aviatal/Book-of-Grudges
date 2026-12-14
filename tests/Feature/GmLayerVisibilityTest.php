<?php

namespace Tests\Feature;

use App\Events\Session\DrawingCreateEvent;
use App\Events\Session\DrawingUpdateEvent;
use App\Models\Campaign;
use App\Models\CampaignMember;
use App\Models\Drawing;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Tests\TestCase;

class GmLayerVisibilityTest extends TestCase
{
    use RefreshDatabase;

    private Campaign $campaign;
    private User $gm;
    private User $player;

    protected function setUp(): void
    {
        parent::setUp();

        $this->gm = User::factory()->create(['is_active' => true]);
        $this->player = User::factory()->create(['is_active' => true]);
        $this->campaign = Campaign::create([
            'name'        => 'Kampania testowa',
            'owner_id'    => $this->gm->id,
            'invite_code' => Str::random(10),
        ]);
        foreach ([[$this->gm, CampaignMember::ROLE_GM], [$this->player, CampaignMember::ROLE_PLAYER]] as [$user, $role]) {
            CampaignMember::create([
                'campaign_id' => $this->campaign->id,
                'user_id'     => $user->id,
                'role'        => $role,
                'joined_at'   => now(),
            ]);
        }
    }

    private function asMember(User $user): static
    {
        return $this->actingAs($user)->withSession(['current_campaign_id' => $this->campaign->id]);
    }

    private function createDrawing(string $layer): Drawing
    {
        return Drawing::create(['type' => 'rect', 'layer' => $layer, 'data' => ['x' => 1], 'campaign_id' => $this->campaign->id]);
    }

    public function test_only_the_gm_receives_drawings_from_the_gm_layer(): void
    {
        $visible = $this->createDrawing('map');
        $hidden = $this->createDrawing('gm');

        $this->asMember($this->player)->getJson('/session/drawings')
            ->assertOk()
            ->assertJsonPath('*.id', [$visible->id]);

        $this->asMember($this->gm)->getJson('/session/drawings')
            ->assertOk()
            ->assertJsonCount(2)
            ->assertJsonFragment(['id' => $hidden->id]);
    }

    public function test_gm_layer_changes_are_broadcast_on_the_gm_channel_only(): void
    {
        Event::fake([DrawingCreateEvent::class, DrawingUpdateEvent::class]);

        $this->asMember($this->gm)
            ->postJson('/session/drawings/store', ['type' => 'rect', 'layer' => 'gm', 'data' => ['x' => 1]])
            ->assertCreated();
        $this->asMember($this->gm)
            ->patchJson('/session/drawings/' . $this->createDrawing('gm')->id, ['data' => ['x' => 2]])
            ->assertNoContent();

        $expected = ['private-drawings-gm.' . $this->campaign->id];
        $onExpectedChannel = fn ($event): bool => array_map('strval', $event->broadcastOn()) === $expected;

        Event::assertDispatched(DrawingCreateEvent::class, $onExpectedChannel);
        Event::assertDispatched(DrawingUpdateEvent::class, $onExpectedChannel);
    }

    public function test_player_cannot_subscribe_to_the_gm_channel(): void
    {
        config([
            'broadcasting.default'                 => 'reverb',
            'broadcasting.connections.reverb.key'  => 'test-key',
            'broadcasting.connections.reverb.secret' => 'test-secret',
            'broadcasting.connections.reverb.app_id' => 'test-app',
        ]);
        require base_path('routes/channels.php');

        $payload = ['socket_id' => '1234.5678', 'channel_name' => 'private-drawings-gm.' . $this->campaign->id];

        $this->actingAs($this->player)->postJson('/broadcasting/auth', $payload)->assertForbidden();
        $this->actingAs($this->gm)->postJson('/broadcasting/auth', $payload)->assertOk();
    }
}
