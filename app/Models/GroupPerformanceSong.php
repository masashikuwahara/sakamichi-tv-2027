<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GroupPerformanceSong extends BaseModel
{
    protected $table = 'group_performance_songs';

    /** @var list<string> */
    protected $fillable = [
        'group_performance_id',
        'song_title',
        'normalized_song_title',
        'performance_order',
    ];

    protected function casts(): array
    {
        return array_merge(parent::casts(), [
            'group_performance_id' => 'integer',
            'performance_order' => 'integer',
        ]);
    }

    public function groupPerformance(): BelongsTo
    {
        return $this->belongsTo(GroupPerformance::class, 'group_performance_id', 'id');
    }
}
