<?php

namespace Tests\Feature;

use App\Models\Armor;
use App\Models\Campaign;
use App\Models\CampaignMember;
use App\Models\Characteristic;
use App\Models\Hero;
use App\Models\Skill;
use App\Models\Spell;
use App\Models\Talent;
use App\Models\User;
use App\Services\ChatService;
use App\Support\SpellCasting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class ChatSpellCastTest extends TestCase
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
            'name' => 'Czarodziej',
            'race' => 'Człowiek',
        ]);
        $this->characteristic('Mag', 2);
        $this->characteristic('SW', 40);
    }

    public function test_only_a_hero_meeting_every_requirement_sees_spells(): void
    {
        $this->spell('Magiczne żądło', 'PROSTA', 'Tajemna', 6);
        $canCast = fn (): bool => app(ChatService::class)->getSpellsForHero($this->user, $this->campaign->id)['can_cast'];

        $this->skill('Splatanie magii');
        $this->assertFalse($canCast(), 'bez języka tajemnego');

        $this->skill('Język tajemny');
        $this->assertTrue($canCast());

        $this->talent('Odporność na Chaos');
        $this->assertFalse($canCast());
    }

    public function test_generic_talent_with_specialization_grants_the_matching_spells(): void
    {
        $this->spell('Magiczne żądło', 'PROSTA', 'Tajemna', 6, 'Magia prosta (tajemna)');
        $this->spell('Ognista kula', 'TAJEMNA', 'Tradycja Ognia', 12, 'Magia tajemna (tradycja ognia)');
        $this->spell('Podmuch', 'PROSTA', 'Gusła', 4, 'Magia prosta (gusła)');
        $this->skill('Splatanie magii');
        $this->skill('Język tajemny');
        foreach (['Magia prosta' => ' Tajemna', 'Magia tajemna' => 'ognia'] as $name => $specialization) {
            Talent::insert(['name' => $name, 'description' => 'x']);
            $this->hero->talents()->attach(Talent::where('name', $name)->value('id'), ['additional_talent_name' => $specialization]);
        }

        $spells = app(ChatService::class)->getSpellsForHero($this->user, $this->campaign->id)['spells'];

        $this->assertSame(['Magiczne żądło', 'Ognista kula'], array_column($spells, 'name'));
    }

    public function test_hedge_talent_replaces_the_language_only_for_hedge_spells_and_adds_a_curse_die(): void
    {
        $hedge = $this->spell('Podmuch', 'PROSTA', 'Gusła', 4);
        $this->spell('Magiczne żądło', 'PROSTA', 'Tajemna', 6);
        $this->skill('Splatanie magii');
        $this->talent('Gusła');

        $spells = app(ChatService::class)->getSpellsForHero($this->user, $this->campaign->id)['spells'];
        $this->assertSame(['Podmuch'], array_column($spells, 'name'));

        // Dublet z kością guseł wywołuje manifestację, choć ta kość nie liczy się do mocy
        $result = $this->cast($hedge, [3, 2, 3, 55], diceCount: 2);

        $this->assertSame([5, true], [$result['total'], $result['success']]);
        $this->assertSame(['gusła', false], [$result['dice'][2]['note'], $result['dice'][2]['counted']]);
        $this->assertSame('Nienaturalna aura', $result['manifestations'][0]['name']);
    }

    public function test_channelling_ingredient_armor_and_winds_change_the_casting_total(): void
    {
        $spell = $this->caster('Magiczne żądło', 'PROSTA', 'Tajemna', 12);
        $armor = Armor::create(['name' => 'Kaftan', 'category' => 'KOLCZA', 'price' => 1, 'loading' => 1, 'armor_points' => 2, 'availability' => 'Mała']);
        $this->hero->armors()->attach($armor->id);

        // 4 + 5 kości, +2 splatanie, +1 składnik, -3 kolczuga, +2 wiatry (po 1 na kość) = 11
        $result = $this->cast($spell, [4, 5], diceCount: 2, channelled: true, useIngredient: true, windModifier: 1);

        $this->assertSame([11, false, null], [$result['total'], $result['success'], $result['damage']]);
    }

    public function test_magic_missile_rolls_damage_with_ulric_fury_and_talent(): void
    {
        $spell = $this->caster('Magiczne żądło', 'PROSTA', 'Tajemna', 6);
        $this->talent('Morderczy pocisk');

        // moc 9 i 8; obrażenia: 10, test SW 20 zdany, 10, 4; lokacja 70
        $result = $this->cast($spell, [9, 8, 10, 20, 10, 4, 70], diceCount: 2);
        $hit = $result['damage']['hits'][0];

        $this->assertSame([[10, 10, 4], 28], [$hit['rolls'], $hit['total']]);
        $this->assertTrue($hit['fury']['passed']);
        $this->assertSame(70, $hit['location']['roll']);
    }

    public function test_all_ones_fail_the_spell_and_force_a_willpower_test(): void
    {
        $spell = $this->caster('Magiczne żądło', 'PROSTA', 'Tajemna', 1);

        $result = $this->cast($spell, [1, 90], diceCount: 1);

        $this->assertFalse($result['success']);
        $this->assertSame([90, false], [$result['misfire']['roll'], $result['misfire']['passed']]);
    }

    public function test_priest_suffers_divine_wrath_that_can_void_a_successful_spell(): void
    {
        $spell = $this->caster('Błogosławieństwo odwagi', 'PROSTA', 'Kapłańska', 3);

        $result = $this->cast($spell, [7, 7, 50], diceCount: 2);

        $this->assertSame([14, false], [$result['total'], $result['success']]);
        $this->assertSame('divine', $result['manifestations'][0]['table']);
    }

    public function test_dark_magic_drops_the_lowest_die_and_chains_manifestations(): void
    {
        $this->characteristic('Mag', 3);
        $this->talent('Czarnoksięstwo');
        $spell = $this->caster('Paląca krew', 'CZARNOKSIĘSKA', 'Tradycja Chaosu', 30);

        // 6,6,6 i 2: poważna manifestacja 100 (dublet → efekt uboczny 30), potem katastrofalna 40
        $result = $this->cast($spell, [6, 6, 6, 2, 100, 30, 40], diceCount: 3);

        $this->assertSame(18, $result['total']);
        $this->assertSame(['major', 'catastrophic'], array_column($result['manifestations'], 'table'));
        $this->assertSame('Mutacja', $result['manifestations'][0]['side_effect']['name']);
    }

    public function test_cannot_cast_a_spell_the_hero_does_not_know(): void
    {
        $this->caster('Magiczne żądło', 'PROSTA', 'Tajemna', 6);
        Talent::insert(['name' => 'Obca magia', 'description' => 'x']);
        $foreign = $this->spell('Błyskawica', 'TAJEMNA', 'Tradycja Niebios', 10, 'Obca magia');

        $this->actingAs($this->user)
            ->withSession(['current_campaign_id' => $this->campaign->id])
            ->postJson('/session/chat/roll-spell', ['spell_id' => $foreign->id, 'dice' => 2])
            ->assertForbidden();

        $this->assertDatabaseCount('messages', 0);
    }

    public function test_magic_sense_adds_ten_to_channelling_tests(): void
    {
        $this->skill('Splatanie magii');
        $this->talent('Zmysł magii');
        $skill = Skill::where('name', 'Splatanie magii')->firstOrFail();

        $result = json_decode(app(ChatService::class)->rollSkill($this->user, $skill->id, $this->campaign->id)->text, true);

        $this->assertSame([10, 50], [$result['skill_bonus'], $result['effective_value']]);
    }

    /** @param list<int> $rolls kolejne wyniki wszystkich kości */
    private function cast(
        Spell $spell,
        array $rolls,
        int $diceCount,
        bool $channelled = false,
        bool $useIngredient = false,
        int $windModifier = 0,
    ): array {
        $casting = new SpellCasting(function () use (&$rolls): int {
            return array_shift($rolls) ?? $this->fail('Zabrakło podstawionych rzutów');
        });
        $hero = $this->hero->fresh(['characteristic', 'skills', 'talents', 'armors', 'weapons']);

        return $casting->cast($hero, $spell, $diceCount, $channelled, $useIngredient, windModifier: $windModifier);
    }

    private function caster(string $name, string $type, string $specialization, int $castingNumber): Spell
    {
        $this->skill('Splatanie magii');
        $this->skill('Język tajemny');

        return $this->spell($name, $type, $specialization, $castingNumber);
    }

    private function spell(string $name, string $type, string $specialization, int $castingNumber, ?string $talent = null): Spell
    {
        $talentName = $talent ?? 'Magia testowa';
        $talentId = Talent::where('name', $talentName)->value('id') ?? $this->talent($talentName);
        if ($talent !== null) {
            $this->hero->talents()->detach($talentId);
        }

        Spell::insert([
            'name' => $name,
            'type' => $type,
            'specialization' => $specialization,
            'talent_id' => $talentId,
            'casting_number' => $castingNumber,
            'ingredient' => 'strzałka (+1)',
            'casting_duration' => 'akcja',
            'effect_duration' => 'natychmiastowy',
            'description' => 'x',
        ]);

        return Spell::where('name', $name)->firstOrFail();
    }

    private function characteristic(string $shortName, int $value): void
    {
        $characteristic = Characteristic::firstOrCreate(['short_name' => $shortName], ['name' => $shortName]);
        $this->hero->characteristic()->syncWithoutDetaching([$characteristic->id => ['start_value' => $value, 'advancement' => 0]]);
    }

    private function skill(string $name): void
    {
        Skill::insert(['name' => $name, 'type' => 'ZAAWANSOWANA', 'characteristic' => 'SW', 'description' => 'x']);
        $this->hero->skills()->attach(Skill::where('name', $name)->value('id'), ['hurdled' => true]);
    }

    private function talent(string $name): int
    {
        if (!Talent::where('name', $name)->exists()) {
            Talent::insert(['name' => $name, 'description' => 'x']);
        }
        $id = Talent::where('name', $name)->value('id');
        $this->hero->talents()->attach($id);

        return $id;
    }
}
