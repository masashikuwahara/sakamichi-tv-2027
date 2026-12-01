<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use DateTimeInterface;
use App\Support\QueryTime;

use App\Enums\AirStatus;
use App\Enums\BroadcastKind;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Broadcast extends BaseModel
{
    protected $table = 'broadcasts';

    /** @var list<string> */
    protected $fillable = [
        'episode_id',
        'channel_id',
        'broadcast_key',
        'scheduled_start_at',
        'actual_start_at',
        'actual_end_at',
        'original_schedule_text',
        'air_status',
        'broadcast_kind',
        'rerun_of_broadcast_id',
    ];

    /** DB defaults; service-managed values must still be changed explicitly. */
    protected $attributes = [
        'air_status' => 'unknown',
        'broadcast_kind' => 'unknown',
        'lock_version' => 1,
    ];

    protected function casts(): array
    {
        return array_merge(parent::casts(), [
            'episode_id' => 'integer',
            'channel_id' => 'integer',
            'scheduled_start_at' => 'immutable_datetime',
            'actual_start_at' => 'immutable_datetime',
            'actual_end_at' => 'immutable_datetime',
            'air_status' => AirStatus::class,
            'broadcast_kind' => BroadcastKind::class,
            'rerun_of_broadcast_id' => 'integer',
            'lock_version' => 'integer',
        ]);
    }

    public function episode(): BelongsTo
    {
        return $this->belongsTo(Episode::class, 'episode_id', 'id');
    }

    public function channel(): BelongsTo
    {
        return $this->belongsTo(Channel::class, 'channel_id', 'id');
    }

    public function rerunOfBroadcast(): BelongsTo
    {
        return $this->belongsTo(Broadcast::class, 'rerun_of_broadcast_id', 'id');
    }

    public function reruns(): HasMany
    {
        return $this->hasMany(Broadcast::class, 'rerun_of_broadcast_id', 'id');
    }

    public function evidenceLinks(): HasMany
    {
        return $this->hasMany(BroadcastEvidenceLink::class, 'broadcast_id', 'id');
    }

    #[Scope]
    protected function aired(Builder $query): void
    {
        $query->where($this->qualifyColumn('air_status'), AirStatus::Aired->value);
    }

    #[Scope]
    protected function ofKind(Builder $query, BroadcastKind $kind): void
    {
        $query->where($this->qualifyColumn('broadcast_kind'), $kind->value);
    }

    #[Scope]
    protected function actualBetween(Builder $query, DateTimeInterface $from, DateTimeInterface $to): void
    {
        QueryTime::between($query, $this->qualifyColumn('actual_start_at'), $from, $to);
    }
}
