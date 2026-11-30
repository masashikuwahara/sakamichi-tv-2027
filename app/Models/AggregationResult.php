<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AggregationScope;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AggregationResult extends BaseModel
{
    protected $table = 'aggregation_results';

    /** @var list<string> */
    protected $fillable = [
        'aggregation_run_id',
        'result_key',
        'scope',
        'member_id',
        'group_id',
        'display_name',
        'group_label',
        'rank',
        'total',
        'regular',
        'guest',
        'pending_type',
        'confirmed',
        'provisional',
        'drama',
        'distinct_programs',
        'distinct_episodes',
        'extra_json',
    ];

    /** DB defaults; service-managed values must still be changed explicitly. */
    protected $attributes = [
        'total' => 0,
        'regular' => 0,
        'guest' => 0,
        'pending_type' => 0,
        'confirmed' => 0,
        'provisional' => 0,
        'drama' => 0,
        'distinct_programs' => 0,
        'distinct_episodes' => 0,
    ];

    protected function casts(): array
    {
        return array_merge(parent::casts(), [
            'aggregation_run_id' => 'integer',
            'scope' => AggregationScope::class,
            'member_id' => 'integer',
            'group_id' => 'integer',
            'rank' => 'integer',
            'total' => 'integer',
            'regular' => 'integer',
            'guest' => 'integer',
            'pending_type' => 'integer',
            'confirmed' => 'integer',
            'provisional' => 'integer',
            'drama' => 'integer',
            'distinct_programs' => 'integer',
            'distinct_episodes' => 'integer',
            'extra_json' => 'array',
        ]);
    }

    public function aggregationRun(): BelongsTo
    {
        return $this->belongsTo(AggregationRun::class, 'aggregation_run_id', 'id');
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class, 'member_id', 'id');
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class, 'group_id', 'id');
    }
}
