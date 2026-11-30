<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SourceRecordVersion extends BaseModel
{
    protected $table = 'source_record_versions';

    /** @var list<string> */
    protected $fillable = [
        'source_record_id',
        'version_no',
        'content_hash',
        'normalized_payload',
        'raw_path',
        'first_seen_at',
        'collection_run_id',
    ];

    protected function casts(): array
    {
        return array_merge(parent::casts(), [
            'source_record_id' => 'integer',
            'version_no' => 'integer',
            'normalized_payload' => 'array',
            'first_seen_at' => 'immutable_datetime',
            'collection_run_id' => 'integer',
        ]);
    }

    public function sourceRecord(): BelongsTo
    {
        return $this->belongsTo(SourceRecord::class, 'source_record_id', 'id');
    }

    public function collectionRun(): BelongsTo
    {
        return $this->belongsTo(CollectionRun::class, 'collection_run_id', 'id');
    }

    public function evidenceItems(): HasMany
    {
        return $this->hasMany(EvidenceItem::class, 'source_record_version_id', 'id');
    }
}
