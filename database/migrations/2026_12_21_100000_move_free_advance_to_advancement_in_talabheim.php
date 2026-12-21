<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Kreator doliczał darmowe rozwinięcie do wartości początkowej zamiast do rozwinięć.
 * Atak i Magia zaczynają się od stałej wartości (1 i 0), więc nadwyżkę da się jednoznacznie rozpoznać.
 * Żaden talent ich nie podnosi.
 */
return new class extends Migration
{
    public function up(): void
    {
        $heroIds = DB::table('heroes')
            ->join('campaigns', 'campaigns.id', '=', 'heroes.campaign_id')
            // Bez końcówki nazwy: na produkcji jest zapisana z literówką.
            ->where('campaigns.name', 'like', 'Groza w Talab%')
            ->pluck('heroes.id');

        foreach (['A' => 1, 'Mag' => 0] as $shortName => $baseValue) {
            DB::table('hero_characteristics')
                ->whereIn('hero_id', $heroIds)
                ->where('characteristic_id', DB::table('characteristics')->where('short_name', $shortName)->value('id'))
                ->where('start_value', $baseValue + 1)
                ->update([
                    'start_value' => $baseValue,
                    'advancement' => DB::raw('COALESCE(advancement, 0) + 1'),
                ]);
        }
    }

    public function down(): void
    {
        // Nie da się odróżnić poprawionych wierszy od wykupionych później rozwinięć.
    }
};
