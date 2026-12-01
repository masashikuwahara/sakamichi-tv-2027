<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use DateTimeInterface;
use App\Support\QueryTime;

use App\Enums\MasterVerificationStatus;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProgramCrown extends BaseModel
{
    protected $table = 'program_crowns';

    /** @var list<string> */
    protected $fillable = [
        'program_id',
        'group_id',
        'member_id',
        'starts_at',
        'ends_at',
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
            'program_id' => 'integer',
            'group_id' => 'integer',
            'member_id' => 'integer',
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
            'verification_status' => MasterVerificationStatus::class,
            'evidence_item_id' => 'integer',
            'lock_version' => 'integer',
        ]);
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class, 'program_id', 'id');
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class, 'group_id', 'id');
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class, 'member_id', 'id');
    }

    public function evidenceItem(): BelongsTo
    {
        return $this->belongsTo(EvidenceItem::class, 'evidence_item_id', 'id');
    }

    #[Scope]
    protected function effectiveAt(Builder $query, DateTimeInterface $instant): void
    {
        QueryTime::effectiveAt($query, $this->qualifyColumn('starts_at'), $this->qualifyColumn('ends_at'), $instant);
    }

    #[Scope]
    protected function verified(Builder $query): void
    {
        $query->where($this->qualifyColumn('verification_status'), MasterVerificationStatus::Verified->value);
    }
}
