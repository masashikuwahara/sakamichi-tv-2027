<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SourceRecord extends BaseModel
{
    protected $table = 'source_records';

    /** @var list<string> */
    protected $fillable = [
        'source_definition_id',
        'item_key',
        'canonical_url',
        'first_seen_at',
        'last_seen_at',
        'missing_since_at',
    ];

    protected function casts(): array
    {
        return array_merge(parent::casts(), [
            'source_definition_id' => 'integer',
            'first_seen_at' => 'immutable_datetime',
            'last_seen_at' => 'immutable_datetime',
            'missing_since_at' => 'immutable_datetime',
        ]);
    }

    public function sourceDefinition(): BelongsTo
    {
        return $this->belongsTo(SourceDefinition::class, 'source_definition_id', 'id');
    }

    public function versions(): HasMany
    {
        return $this->hasMany(SourceRecordVersion::class, 'source_record_id', 'id');
    }

    public function appearanceCandidates(): HasMany
    {
        return $this->hasMany(AppearanceCandidate::class, 'source_record_id', 'id');
    }
}
