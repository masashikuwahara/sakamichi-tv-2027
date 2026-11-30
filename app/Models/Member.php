<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class Member extends BaseModel
{
    protected $table = 'members';

    /** @var list<string> */
    protected $fillable = [
        'canonical_name',
        'name_kana',
        'notes',
    ];

    /** DB defaults; service-managed values must still be changed explicitly. */
    protected $attributes = [
        'lock_version' => 1,
    ];

    protected function casts(): array
    {
        return array_merge(parent::casts(), [
            'lock_version' => 'integer',
        ]);
    }

    public function aliases(): HasMany
    {
        return $this->hasMany(MemberAlias::class, 'member_id', 'id');
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(MemberMembership::class, 'member_id', 'id');
    }

    public function programCrowns(): HasMany
    {
        return $this->hasMany(ProgramCrown::class, 'member_id', 'id');
    }

    public function programRoles(): HasMany
    {
        return $this->hasMany(MemberProgramRole::class, 'member_id', 'id');
    }

    public function appearances(): HasMany
    {
        return $this->hasMany(Appearance::class, 'member_id', 'id');
    }

    public function appearanceCandidates(): HasMany
    {
        return $this->hasMany(AppearanceCandidate::class, 'member_id', 'id');
    }

    public function aggregationResults(): HasMany
    {
        return $this->hasMany(AggregationResult::class, 'member_id', 'id');
    }
}
