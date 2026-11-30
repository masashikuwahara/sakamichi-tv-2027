<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class RuleVersion extends BaseModel
{
    protected $table = 'rule_versions';

    /** @var list<string> */
    protected $fillable = [
        'code',
        'definition_json',
        'definition_hash',
        'locked_at',
        'description',
    ];

    protected function casts(): array
    {
        return array_merge(parent::casts(), [
            'definition_json' => 'array',
            'locked_at' => 'immutable_datetime',
        ]);
    }

    public function aggregationRuns(): HasMany
    {
        return $this->hasMany(AggregationRun::class, 'rule_version_id', 'id');
    }
}
