<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;

use App\Enums\CrownReviewStatus;
use App\Enums\ProgramGenre;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Program extends BaseModel
{
    protected $table = 'programs';

    /** @var list<string> */
    protected $fillable = [
        'canonical_name',
        'default_genre',
        'crown_review_status',
        'crown_review_evidence_id',
        'notes',
    ];

    /** DB defaults; service-managed values must still be changed explicitly. */
    protected $attributes = [
        'default_genre' => 'unknown',
        'crown_review_status' => 'pending',
        'lock_version' => 1,
    ];

    protected function casts(): array
    {
        return array_merge(parent::casts(), [
            'default_genre' => ProgramGenre::class,
            'crown_review_status' => CrownReviewStatus::class,
            'crown_review_evidence_id' => 'integer',
            'lock_version' => 'integer',
        ]);
    }

    public function crownReviewEvidence(): BelongsTo
    {
        return $this->belongsTo(EvidenceItem::class, 'crown_review_evidence_id', 'id');
    }

    public function aliases(): HasMany
    {
        return $this->hasMany(ProgramAlias::class, 'program_id', 'id');
    }

    public function crowns(): HasMany
    {
        return $this->hasMany(ProgramCrown::class, 'program_id', 'id');
    }

    public function memberRoles(): HasMany
    {
        return $this->hasMany(MemberProgramRole::class, 'program_id', 'id');
    }

    public function episodes(): HasMany
    {
        return $this->hasMany(Episode::class, 'program_id', 'id');
    }

    #[Scope]
    protected function crownReviewed(Builder $query): void
    {
        $query->where($this->qualifyColumn('crown_review_status'), CrownReviewStatus::Reviewed->value);
    }
}
