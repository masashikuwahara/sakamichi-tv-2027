<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use DateTimeInterface;

use App\Enums\AppearanceType;
use App\Enums\AppearanceVerificationStatus;
use App\Enums\ContentBasis;
use App\Enums\LifecycleStatus;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Appearance extends BaseModel
{
    protected $table = 'appearances';

    /** @var list<string> */
    protected $fillable = [
        'episode_id',
        'member_id',
        'member_membership_id',
        'appearance_type',
        'verification_status',
        'lifecycle_status',
        'content_basis',
        'approved_at',
        'notes',
    ];

    /** DB defaults; service-managed values must still be changed explicitly. */
    protected $attributes = [
        'lifecycle_status' => 'active',
        'lock_version' => 1,
    ];

    protected function casts(): array
    {
        return array_merge(parent::casts(), [
            'episode_id' => 'integer',
            'member_id' => 'integer',
            'member_membership_id' => 'integer',
            'appearance_type' => AppearanceType::class,
            'verification_status' => AppearanceVerificationStatus::class,
            'lifecycle_status' => LifecycleStatus::class,
            'content_basis' => ContentBasis::class,
            'approved_at' => 'immutable_datetime',
            'lock_version' => 'integer',
        ]);
    }

    public function episode(): BelongsTo
    {
        return $this->belongsTo(Episode::class, 'episode_id', 'id');
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class, 'member_id', 'id');
    }

    /** ID-based navigation; the composite FK is enforced by the database. */
    public function memberMembership(): BelongsTo
    {
        return $this->belongsTo(MemberMembership::class, 'member_membership_id', 'id');
    }

    public function candidates(): HasMany
    {
        return $this->hasMany(AppearanceCandidate::class, 'appearance_id', 'id');
    }

    public function evidenceLinks(): HasMany
    {
        return $this->hasMany(AppearanceEvidenceLink::class, 'appearance_id', 'id')
            ->whereRaw(AppearanceEvidenceLink::CONNECTED_SQL);
    }

    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where($this->qualifyColumn('lifecycle_status'), LifecycleStatus::Active->value);
    }

    #[Scope]
    protected function revoked(Builder $query): void
    {
        $query->where($this->qualifyColumn('lifecycle_status'), LifecycleStatus::Revoked->value);
    }

    #[Scope]
    protected function withQuality(Builder $query, AppearanceVerificationStatus $quality): void
    {
        $query->where($this->qualifyColumn('verification_status'), $quality->value);
    }

    #[Scope]
    protected function forFirstTvPeriod(Builder $query, DateTimeInterface $from, DateTimeInterface $to): void
    {
        $query->whereHas('episode', static fn (Builder $episode) => $episode->firstTvBetween($from, $to)->firstTvVerified()->unmerged());
    }

    #[Scope]
    protected function ofType(Builder $query, AppearanceType $type): void
    {
        $query->where($this->qualifyColumn('appearance_type'), $type->value);
    }

    #[Scope]
    protected function forMembershipGroup(Builder $query, int $groupId): void
    {
        $query->whereHas('memberMembership', static fn (Builder $membership) => $membership->forGroup($groupId));
    }
}
