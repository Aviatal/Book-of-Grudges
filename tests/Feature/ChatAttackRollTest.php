<?php

namespace Tests\Feature;

use App\Models\Campaign;
use App\Models\CampaignMember;
use App\Models\Characteristic;
use App\Models\Hero;
use App\Models\Talent;
use App\Models\User;
use App\Models\Weapon;
use App\Models\WeaponTrait;
use App\Services\ChatService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class ChatAttackRollTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private Campaign $campaign;
    private Hero $hero;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create(['is_active' => true]);
        $this->campaign = Campaign::create(['name' => 'Test', 'owner_id' => $this->user->id, 'invite_code' => Str::random(10)]);
        CampaignMember::create([
            'campaign_id' => $this->campaign->id,
            'user_id' => $this->user->id,
            'role' => CampaignMember::ROLE_GM,
            'joined_at' => now(),
        ]);
        $this->hero = Hero::create([
            'user_id' => $this->user->id,
            'campaign_id' => $this->campaign->id,
            'name' => 'Bohater',
            'race' => 'Człowiek',
        ]);
        $strength = Characteristic::firstOrCreate(['short_name' => 'K'], ['name' => 'Krzepa']);
        $this->hero->characteristic()->attach($strength->id, ['start_value' => 35, 'advancement' => 5]);
    }

    private function talent(string $name): int
    {
        Talent::insert(['name' => $name, 'description' => 'x']);

        return Talent::where('name', $name)->value('id');
    }

    public function test_attack_roll_adds_strength_talent_and_weapon_bonus(): void
    {
        $sword = Weapon::create(['name' => 'Miecz testowy', 'is_ranged' => 0, 'power' => 1]);
        $this->hero->weapons()->attach($sword->id, ['additional_weapon_name' => 'Kieł', 'damage_bonus' => 2]);
        $this->hero->talents()->attach($this->talent('Silny cios'));

        $message = app(ChatService::class)->rollAttack($this->user, $sword->id, $this->campaign->id);
        $payload = json_decode($message->text, true);

        // S 4 + siła broni 1 + Silny cios 1 + bonus 2
        $this->assertSame(['attack', 'Kieł', 8], [$message->type, $payload['weapon'], $payload['bonus']]);
        $this->assertSame($payload['roll'] + 8, $payload['total']);
        $this->assertContains($payload['roll'], range(1, 10));
    }

    public function test_unarmed_bonus_requires_brawling_talent(): void
    {
        $fist = Weapon::create(['name' => 'Bez broni', 'is_ranged' => 0, 'power' => -4]);
        $this->hero->weapons()->attach($fist->id);
        $service = app(ChatService::class);

        $this->assertSame(0, $service->getWeaponsForHero($this->user, $this->campaign->id)[0]['attack']);

        $this->hero->talents()->attach($this->talent('Bijatyka'));

        $this->assertSame(1, $service->getWeaponsForHero($this->user, $this->campaign->id)[0]['attack']);
    }

    public function test_crushing_weapon_rolls_two_dice_and_keeps_the_higher(): void
    {
        $flail = $this->weaponWithTraits('Korbacz', ['Druzgoczący']);
        $lance = $this->weaponWithTraits('Kopia', ['Ciężki', 'Druzgoczący']);
        $service = app(ChatService::class);
        $roll = fn (Weapon $weapon, bool $met = false): array => json_decode(
            $service->rollAttack($this->user, $weapon->id, $this->campaign->id, $met)->text,
            true,
        );

        $crushing = $roll($flail);
        $this->assertCount(2, $crushing['rolls']);
        $this->assertSame(max($crushing['rolls']), $crushing['roll']);

        // Broń ciężka jest druzgocząca tylko w pierwszej rundzie
        $this->assertCount(1, $roll($lance)['rolls']);
        $this->assertCount(2, $roll($lance, true)['rolls']);
    }

    public function test_special_weapon_is_not_crushing_without_the_matching_talent(): void
    {
        $halberd = $this->weaponWithTraits('Halabarda', ['Specjalny (halabarda)'], 'dwuręczna');
        $flail = $this->weaponWithTraits('Korbacz', ['Druzgoczący'], 'korbacz');
        $talentId = $this->talent('Broń specjalna');
        // Zdolność na inną kategorię nie wystarcza do halabardy
        $this->hero->talents()->attach($talentId, ['additional_talent_name' => 'korbacze']);
        $service = app(ChatService::class);
        $dice = fn (Weapon $weapon): int => count(json_decode(
            $service->rollAttack($this->user, $weapon->id, $this->campaign->id, true)->text,
            true,
        )['rolls']);
        $condition = fn (): ?string => collect($service->getWeaponsForHero($this->user, $this->campaign->id))
            ->firstWhere('id', $halberd->id)['crushing_condition'];

        $this->assertSame([1, 2, null], [$dice($halberd), $dice($flail), $condition()]);

        $this->hero->talents()->attach($talentId, ['additional_talent_name' => 'Dwuręczna']);

        $this->assertSame([2, 'two_handed'], [$dice($halberd), $condition()]);
    }

    private function weaponWithTraits(string $name, array $traits, string $category = 'zwykła'): Weapon
    {
        $weapon = Weapon::create(['name' => $name, 'is_ranged' => 0, 'power' => 0, 'category' => $category]);
        foreach ($traits as $trait) {
            $id = WeaponTrait::where('name', $trait)->value('id')
                ?? WeaponTrait::query()->insertGetId(['name' => $trait, 'description' => 'x']);
            $weapon->traits()->attach($id);
        }
        $this->hero->weapons()->attach($weapon->id);

        return $weapon;
    }

    public function test_cannot_attack_with_a_weapon_the_hero_does_not_own(): void
    {
        $weapon = Weapon::create(['name' => 'Cudzy miecz', 'is_ranged' => 0, 'power' => 0]);

        $this->actingAs($this->user)
            ->withSession(['current_campaign_id' => $this->campaign->id])
            ->postJson('/session/chat/roll-attack', ['weapon_id' => $weapon->id])
            ->assertServerError();

        $this->assertDatabaseCount('messages', 0);
    }
}
