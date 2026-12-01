<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use DateTimeInterface;
use App\Support\QueryTime;

use App\Enums\MasterVerificationStatus;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MemberMembership extends BaseModel
{
    protected $table = 'member_memberships';

    /** @var list<string> */
    protected $fillable = [
        'member_id',
        'group_id',
        'generation_id',
        'started_at',
        'ended_at',
        'verification_status',
        'evidence_item_id',
    ];

    /** DB defaults; service-managed values must still be changed explicitly. */
    protected $attributes = [
        'verification_status' => 'pending',
        'lock_version' => 1,
    ];

    protected function casts(): array
    {
        return array_merge(parent::casts(), [
            'member_id' => 'integer',
            'group_id' => 'integer',
            'generation_id' => 'integer',
            'started_at' => 'immutable_datetime',
            'ended_at' => 'immutable_datetime',
            'verification_status' => MasterVerificationStatus::class,
            'evidence_item_id' => 'integer',
            'lock_version' => 'integer',
        ]);
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class, 'member_id', 'id');
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class, 'group_id', 'id');
    }

    /** ID-based navigation; the composite FK is enforced by the database. */
    public function generation(): BelongsTo
    {
        return $this->belongsTo(Generation::class, 'generation_id', 'id');
    }

    public function evidenceItem(): BelongsTo
    {
        return $this->belongsTo(EvidenceItem::class, 'evidence_item_id', 'id');
    }

    /** ID-based navigation; the composite FK is enforced by the database. */
    public function appearances(): HasMany
    {
        return $this->hasMany(Appearance::class, 'member_membership_id', 'id');
    }

    #[Scope]
    protected function effectiveAt(Builder $query, DateTimeInterface $instant): void
    {
        QueryTime::effectiveAt($query, $this->qualifyColumn('started_at'), $this->qualifyColumn('ended_at'), $instant);
    }

    #[Scope]
    protected function verified(Builder $query): void
    {
        $query->where($this->qualifyColumn('verification_status'), MasterVerificationStatus::Verified->value);
    }

    #[Scope]
    protected function forGroup(Builder $query, int $groupId): void
    {
        $query->where($this->qualifyColumn('group_id'), $groupId);
    }
}
