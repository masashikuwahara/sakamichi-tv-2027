<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\BroadcastType;

use Illuminate\Database\Eloquent\Relations\HasMany;

class Channel extends BaseModel
{
    protected $table = 'channels';

    /** @var list<string> */
    protected $fillable = [
        'code',
        'name',
        'broadcast_type',
        'region',
        'network_key',
    ];

    protected function casts(): array
    {
        return array_merge(parent::casts(), [
            'broadcast_type' => BroadcastType::class,
        ]);
    }

    public function broadcasts(): HasMany
    {
        return $this->hasMany(Broadcast::class, 'channel_id', 'id');
    }
}
