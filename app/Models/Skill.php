<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Skill extends Model
{
    public $timestamps = false;

    /** Nazwa ze specjalizacją bohatera, np. „Wiedza (Imperium)”. */
    public function nameWithSpecialization(?string $specialization): string
    {
        $specialization = trim((string) $specialization);

        return $specialization === '' ? $this->name : "{$this->name} ({$specialization})";
    }
}
