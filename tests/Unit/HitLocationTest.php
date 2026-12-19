<?php

namespace Tests\Unit;

use App\Support\HitLocation;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class HitLocationTest extends TestCase
{
    #[DataProvider('rolls')]
    public function test_location_comes_from_the_reversed_roll(int $roll, int $reversed, string $label): void
    {
        $this->assertSame(['roll' => $reversed, 'label' => $label], HitLocation::fromRoll($roll));
    }

    public static function rolls(): array
    {
        return [
            [56, 65, 'Korpus'],
            [10, 1, 'Głowa'],
            [51, 15, 'Głowa'],
            [61, 16, 'Prawa ręka'],
            [63, 36, 'Lewa ręka'],
            [5, 50, 'Lewa ręka'],
            [18, 81, 'Prawa noga'],
            [19, 91, 'Lewa noga'],
            [100, 100, 'Lewa noga'],
        ];
    }

    public function test_only_a_successful_attack_test_has_a_location(): void
    {
        $this->assertSame('Korpus', HitLocation::forTest('WW', 56, 60)['label']);
        $this->assertNull(HitLocation::forTest('WW', 56, 40));
        $this->assertNull(HitLocation::forTest('WW', 98, 100));
        $this->assertSame('Korpus', HitLocation::forTest('US', 56, 60)['label']);
        $this->assertNull(HitLocation::forTest('US', 56, 40));
        $this->assertNull(HitLocation::forTest('Zr', 56, 60));
    }
}
