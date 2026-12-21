<?php

namespace Tests\Feature;

use App\Models\Campaign;
use App\Models\Characteristic;
use App\Models\Hero;
use App\Models\User;
use App\Repositories\CreateHeroRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class HeroFreeAdvanceTest extends TestCase
{
    use RefreshDatabase;

    public static function freeAdvanceProvider(): array
    {
        return [
            'cecha główna' => ['WW', 30, 5],
            'cecha główna zapisana małymi literami' => ['Int', 30, 5],
            'atak' => ['A', 1, 1],
            'żywotność' => ['Żyw', 12, 1],
        ];
    }

    protected function setUp(): void
    {
        parent::setUp();

        // Migracje zakładają „Zyw”, a produkcja i kod używają „Żyw”.
        Characteristic::where('short_name', 'Zyw')->update(['short_name' => 'Żyw']);
    }

    #[DataProvider('freeAdvanceProvider')]
    public function test_free_advance_is_stored_as_advancement(string $key, int $startValue, int $advancement): void
    {
        $hero = $this->createHero('Kampania testowa');

        (new CreateHeroRepository)->attachCharacteristics(
            $hero,
            ['WW' => 30, 'Int' => 30],
            ['wounds' => 12, 'fate' => 3],
            ['key' => $key],
        );

        $pivot = $hero->characteristic()->where('short_name', $key)->firstOrFail()->pivot;
        $this->assertSame($startValue, $pivot->start_value);
        $this->assertSame($advancement, $pivot->advancement);
    }

    public function test_migration_fixes_only_heroes_from_talabheim(): void
    {
        $fixed = $this->createHero('Groza w Talabheiim');
        $untouched = $this->createHero('Kampania oryginalna');
        $attackId = Characteristic::where('short_name', 'A')->value('id');
        foreach ([$fixed, $untouched] as $hero) {
            $hero->characteristic()->attach($attackId, ['start_value' => 2, 'advancement' => 0]);
        }

        $migration = require database_path('migrations/2026_12_21_100000_move_free_advance_to_advancement_in_talabheim.php');
        $migration->up();
        $migration->up();

        $this->assertDatabaseHas('hero_characteristics', ['hero_id' => $fixed->id, 'start_value' => 1, 'advancement' => 1]);
        $this->assertDatabaseHas('hero_characteristics', ['hero_id' => $untouched->id, 'start_value' => 2, 'advancement' => 0]);
    }

    private function createHero(string $campaignName): Hero
    {
        $user = User::factory()->create(['is_active' => true]);
        $campaign = Campaign::create([
            'name' => $campaignName,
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
