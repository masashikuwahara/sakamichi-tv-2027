<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;

use App\Enums\CandidateReviewStatus;
use App\Enums\ContentBasis;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AppearanceCandidate extends BaseModel
{
    protected $table = 'appearance_candidates';

    /** @var list<string> */
    protected $fillable = [
        'candidate_key',
        'source_record_id',
        'member_id',
        'episode_id',
        'appearance_id',
        'raw_member_text',
        'raw_program_text',
        'raw_schedule_text',
        'review_status',
        'content_basis',
        'reason',
        'reason_code',
        'requires_recheck_at',
        'recheck_reason',
    ];

    /** DB defaults; service-managed values must still be changed explicitly. */
    protected $attributes = [
        'review_status' => 'new',
        'content_basis' => 'unknown',
        'review_revision' => 1,
    ];

    protected function casts(): array
    {
        return array_merge(parent::casts(), [
            'source_record_id' => 'integer',
            'member_id' => 'integer',
            'episode_id' => 'integer',
            'appearance_id' => 'integer',
            'review_status' => CandidateReviewStatus::class,
            'content_basis' => ContentBasis::class,
            'review_revision' => 'integer',
            'requires_recheck_at' => 'immutable_datetime',
        ]);
    }

    public function sourceRecord(): BelongsTo
    {
        return $this->belongsTo(SourceRecord::class, 'source_record_id', 'id');
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class, 'member_id', 'id');
    }

    public function episode(): BelongsTo
    {
        return $this->belongsTo(Episode::class, 'episode_id', 'id');
    }

    public function appearance(): BelongsTo
    {
        return $this->belongsTo(Appearance::class, 'appearance_id', 'id');
    }

    public function evidenceLinks(): HasMany
    {
        return $this->hasMany(CandidateEvidenceLink::class, 'candidate_id', 'id');
    }

    #[Scope]
    protected function withReviewStatus(Builder $query, CandidateReviewStatus $status): void
    {
        $query->where($this->qualifyColumn('review_status'), $status->value);
    }

    #[Scope]
    protected function requiringRecheck(Builder $query): void
    {
        $query->whereNotNull($this->qualifyColumn('requires_recheck_at'));
    }
}
