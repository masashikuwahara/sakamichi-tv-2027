<?php

declare(strict_types=1);

namespace App\Models;

use App\Casts\JstCalendarDate;
use App\Enums\CoverageStatus;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CoverageDay extends BaseModel
{
    protected $table = 'coverage_days';

    /** @var list<string> */
    protected $fillable = [
        'source_definition_id',
        'target_date_jst',
        'coverage_status',
        'checked_at',
        'collection_run_id',
        'notes',
    ];

    protected function casts(): array
    {
        return array_merge(parent::casts(), [
            'source_definition_id' => 'integer',
            'target_date_jst' => JstCalendarDate::class,
            'coverage_status' => CoverageStatus::class,
            'checked_at' => 'immutable_datetime',
            'collection_run_id' => 'integer',
        ]);
    }

    public function sourceDefinition(): BelongsTo
    {
        return $this->belongsTo(SourceDefinition::class, 'source_definition_id', 'id');
    }

    public function collectionRun(): BelongsTo
    {
        return $this->belongsTo(CollectionRun::class, 'collection_run_id', 'id');
    }
}
