<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class Group extends BaseModel
{
    protected $table = 'groups';

    /** @var list<string> */
    protected $fillable = [
        'code',
        'name',
        'color',
        'active_from',
        'active_to',
        'notes',
    ];

    protected function casts(): array
    {
        return array_merge(parent::casts(), [
            'active_from' => 'immutable_datetime',
            'active_to' => 'immutable_datetime',
        ]);
    }

    public function generations(): HasMany
    {
        return $this->hasMany(Generation::class, 'group_id', 'id');
    }

    public function hintedMemberAliases(): HasMany
    {
        return $this->hasMany(MemberAlias::class, 'group_hint_id', 'id');
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(MemberMembership::class, 'group_id', 'id');
    }

    public function programCrowns(): HasMany
    {
        return $this->hasMany(ProgramCrown::class, 'group_id', 'id');
    }

    public function groupPerformances(): HasMany
    {
        return $this->hasMany(GroupPerformance::class, 'group_id', 'id');
    }

    public function aggregationResults(): HasMany
    {
        return $this->hasMany(AggregationResult::class, 'group_id', 'id');
    }
}
