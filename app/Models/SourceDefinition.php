<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;

use App\Enums\SourceType;

use Illuminate\Database\Eloquent\Relations\HasMany;

class SourceDefinition extends BaseModel
{
    protected $table = 'source_definitions';

    /** @var list<string> */
    protected $fillable = [
        'code',
        'source_type',
        'base_url',
        'collector_class',
        'enabled',
        'settings_json',
        'notes',
    ];

    /** DB defaults; service-managed values must still be changed explicitly. */
    protected $attributes = [
        'enabled' => 0,
    ];

    protected function casts(): array
    {
        return array_merge(parent::casts(), [
            'source_type' => SourceType::class,
            'enabled' => 'boolean',
            'settings_json' => 'array',
        ]);
    }

    public function collectionRuns(): HasMany
    {
        return $this->hasMany(CollectionRun::class, 'source_definition_id', 'id');
    }

    public function sourceRecords(): HasMany
    {
        return $this->hasMany(SourceRecord::class, 'source_definition_id', 'id');
    }

    public function coverageDays(): HasMany
    {
        return $this->hasMany(CoverageDay::class, 'source_definition_id', 'id');
    }

    #[Scope]
    protected function enabled(Builder $query): void
    {
        $query->where($this->qualifyColumn('enabled'), 1);
    }
}
