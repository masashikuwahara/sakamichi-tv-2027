<?php

declare(strict_types=1);

namespace App\Models;

use App\Casts\JstCalendarDate;
use App\Enums\CollectionRunStatus;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CollectionRun extends BaseModel
{
    protected $table = 'collection_runs';

    /** @var list<string> */
    protected $fillable = [
        'source_definition_id',
        'period_from',
        'period_to',
        'started_at',
        'finished_at',
        'status',
        'counts_json',
        'error_message',
    ];

    protected function casts(): array
    {
        return array_merge(parent::casts(), [
            'source_definition_id' => 'integer',
            'period_from' => JstCalendarDate::class,
            'period_to' => JstCalendarDate::class,
            'started_at' => 'immutable_datetime',
            'finished_at' => 'immutable_datetime',
            'status' => CollectionRunStatus::class,
            'counts_json' => 'array',
        ]);
    }

    public function sourceDefinition(): BelongsTo
    {
        return $this->belongsTo(SourceDefinition::class, 'source_definition_id', 'id');
    }

    public function sourceRecordVersions(): HasMany
    {
        return $this->hasMany(SourceRecordVersion::class, 'collection_run_id', 'id');
    }

    public function coverageDays(): HasMany
    {
        return $this->hasMany(CoverageDay::class, 'collection_run_id', 'id');
    }
}
