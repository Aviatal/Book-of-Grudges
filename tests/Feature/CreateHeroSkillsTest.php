<?php

namespace Tests\Feature;

use App\Models\Campaign;
use App\Models\Hero;
use App\Models\Skill;
use App\Models\Talent;
use App\Models\User;
use App\Repositories\CreateHeroRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CreateHeroSkillsTest extends TestCase
{
    use RefreshDatabase;

    public static function advancesProvider(): array
    {
        return [
            'jedno źródło - tylko wykupiona' => [1, false, false],
            'dwa źródła - +10' => [2, true, false],
            'trzy źródła - +20' => [3, true, true],
        ];
    }

    #[DataProvider('advancesProvider')]
    public function test_skill_levels_depend_on_number_of_advances(int $advances, bool $firstLevel, bool $secondLevel): void
    {
        $hero = $this->createHero();
        Skill::insert([
            'name' => 'Skradanie testowe',
            'type' => 'PODSTAWOWA',
            'characteristic' => 'Zr',
            'description' => 'Opis testowy',
        ]);
        $skill = Skill::where('name', 'Skradanie testowe')->firstOrFail();

        (new CreateHeroRepository)->attachSkills($hero, [
            ['id' => $skill->id, 'specialization' => null, 'advances' => $advances],
        ]);

        $this->assertDatabaseHas('hero_skill', [
            'hero_id' => $hero->id,
            'skill_id' => $skill->id,
            'first_level' => $firstLevel,
            'second_level' => $secondLevel,
        ]);
    }

    public function test_keeps_every_specialization_of_the_same_skill(): void
    {
        $hero = $this->createHero();
        Skill::insert([
            'name' => 'Wiedza testowa',
            'type' => 'ZAAWANSOWANA',
            'characteristic' => 'Int',
            'description' => 'Opis testowy',
        ]);
        $skill = Skill::where('name', 'Wiedza testowa')->firstOrFail();

        (new CreateHeroRepository)->attachSkills($hero, [
            ['id' => $skill->id, 'specialization' => 'Imperium', 'advances' => 1],
            ['id' => $skill->id, 'specialization' => 'Kislev', 'advances' => 2],
        ]);

        $this->assertDatabaseHas('hero_skill', ['hero_id' => $hero->id, 'additional_skill_name' => 'Imperium', 'first_level' => false]);
        $this->assertDatabaseHas('hero_skill', ['hero_id' => $hero->id, 'additional_skill_name' => 'Kislev', 'first_level' => true]);
    }

    public function test_adds_remaining_skills_as_not_purchased(): void
    {
        $hero = $this->createHero();
        Skill::insert([
            'name' => 'Niewybrana testowa',
            'type' => 'PODSTAWOWA',
            'characteristic' => 'Zr',
            'description' => 'Opis testowy',
        ]);

        (new CreateHeroRepository)->attachSkills($hero, []);

        $this->assertSame(Skill::count(), $hero->skills()->wherePivot('hurdled', false)->count());
    }

    public function test_keeps_talent_specializations_and_skips_duplicates(): void
    {
        $hero = $this->createHero();
        $talentId = Talent::query()->insertGetId(['name' => 'Talent testowy', 'description' => 'Opis testowy']);

        (new CreateHeroRepository)->attachTalents($hero, [
            ['id' => $talentId, 'specialization' => 'Miecz'],
            ['id' => $talentId, 'specialization' => 'Topór'],
            ['id' => $talentId, 'specialization' => 'Topór'],
        ]);

        $this->assertEqualsCanonicalizing(
            ['Miecz', 'Topór'],
            $hero->talents()->get()->pluck('pivot.additional_talent_name')->all(),
        );
    }

    private function createHero(): Hero
    {
        $user = User::factory()->create(['is_active' => true]);
        $campaign = Campaign::create([
            'name' => 'Kampania testowa',
            'owner_id' => $user->id,
            'invite_code' => Str::random(10),
        ]);
        return Hero::create([
            'user_id' => $user->id,
            'campaign_id' => $campaign->id,
            'name' => 'Bohater testowy',
            'race' => 'Człowiek',
        ]);
    }
}
