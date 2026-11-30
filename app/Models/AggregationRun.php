<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AggregationRunStatus;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AggregationRun extends BaseModel
{
    protected $table = 'aggregation_runs';

    /** @var list<string> */
    protected $fillable = [
        'rule_version_id',
        'period_from',
        'period_to',
        'filters_json',
        'dataset_fingerprint',
        'input_manifest_json',
        'generated_at',
        'status',
        'summary_json',
        'error_message',
    ];

    protected function casts(): array
    {
        return array_merge(parent::casts(), [
            'rule_version_id' => 'integer',
            'period_from' => 'immutable_datetime',
            'period_to' => 'immutable_datetime',
            'filters_json' => 'array',
            'input_manifest_json' => 'array',
            'generated_at' => 'immutable_datetime',
            'status' => AggregationRunStatus::class,
            'summary_json' => 'array',
        ]);
    }

    public function ruleVersion(): BelongsTo
    {
        return $this->belongsTo(RuleVersion::class, 'rule_version_id', 'id');
    }

    public function results(): HasMany
    {
        return $this->hasMany(AggregationResult::class, 'aggregation_run_id', 'id');
    }

    public function exports(): HasMany
    {
        return $this->hasMany(Export::class, 'aggregation_run_id', 'id');
    }
}
