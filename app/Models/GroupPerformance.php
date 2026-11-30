<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AppearanceVerificationStatus;
use App\Enums\LifecycleStatus;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GroupPerformance extends BaseModel
{
    protected $table = 'group_performances';

    /** @var list<string> */
    protected $fillable = [
        'episode_id',
        'group_id',
        'verification_status',
        'lifecycle_status',
        'evidence_item_id',
        'notes',
    ];

    /** DB defaults; service-managed values must still be changed explicitly. */
    protected $attributes = [
        'lifecycle_status' => 'active',
        'lock_version' => 1,
    ];

    protected function casts(): array
    {
        return array_merge(parent::casts(), [
            'episode_id' => 'integer',
            'group_id' => 'integer',
            'verification_status' => AppearanceVerificationStatus::class,
            'lifecycle_status' => LifecycleStatus::class,
            'evidence_item_id' => 'integer',
            'lock_version' => 'integer',
        ]);
    }

    public function episode(): BelongsTo
    {
        return $this->belongsTo(Episode::class, 'episode_id', 'id');
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class, 'group_id', 'id');
    }

    public function evidenceItem(): BelongsTo
    {
        return $this->belongsTo(EvidenceItem::class, 'evidence_item_id', 'id');
    }

    public function songs(): HasMany
    {
        return $this->hasMany(GroupPerformanceSong::class, 'group_performance_id', 'id');
    }
}
