<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use DateTimeInterface;
use App\Support\QueryTime;

use App\Enums\MemberProgramRoleKind;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MemberProgramRole extends BaseModel
{
    protected $table = 'member_program_roles';

    /** @var list<string> */
    protected $fillable = [
        'member_id',
        'program_id',
        'role_kind',
        'starts_at',
        'ends_at',
        'evidence_item_id',
    ];

    /** DB defaults; service-managed values must still be changed explicitly. */
    protected $attributes = [
        'lock_version' => 1,
    ];

    protected function casts(): array
    {
        return array_merge(parent::casts(), [
            'member_id' => 'integer',
            'program_id' => 'integer',
            'role_kind' => MemberProgramRoleKind::class,
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
            'evidence_item_id' => 'integer',
            'lock_version' => 'integer',
        ]);
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class, 'member_id', 'id');
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class, 'program_id', 'id');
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
}
