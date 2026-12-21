<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Powiadomienie dla gracza, czekające aż potwierdzi je w popupie.
 */
class HeroNotification extends Model
{
    public const string TYPE_EXPERIENCE = 'experience';
    public const string TYPE_FORTUNE_POINT = 'fortune_point';
    public const string TYPE_PURCHASE = 'purchase';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'read_at' => 'datetime',
        ];
    }
}
