<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ExportFileType;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Export extends BaseModel
{
    protected $table = 'exports';

    public const UPDATED_AT = null;

    /** @var list<string> */
    protected $fillable = [
        'aggregation_run_id',
        'file_type',
        'file_path',
        'checksum',
    ];

    protected function casts(): array
    {
        $casts = parent::casts();
        unset($casts['updated_at']);
        return array_merge($casts, [
            'aggregation_run_id' => 'integer',
            'file_type' => ExportFileType::class,
        ]);
    }

    public function aggregationRun(): BelongsTo
    {
        return $this->belongsTo(AggregationRun::class, 'aggregation_run_id', 'id');
    }
}
