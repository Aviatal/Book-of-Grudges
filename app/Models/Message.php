<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;

class Message extends Model
{
    use SoftDeletes;

    protected $fillable = ['user_id', 'recipient_id', 'author_name', 'text', 'type', 'campaign_id', 'avatar'];
    protected $appends = ['avatar_url'];

    public function avatarUrl(): Attribute
    {
        return Attribute::make(
            get: fn (): ?string => $this->avatar
                ? Storage::disk(config('filesystems.media'))->url('tokens/' . $this->avatar)
                : null
        );
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function recipient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recipient_id');
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }
}
