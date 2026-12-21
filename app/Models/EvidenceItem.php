<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\EvidenceKind;
use App\Enums\EvidenceSourceClass;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EvidenceItem extends BaseModel
{
    protected $table = 'evidence_items';

    /** @var list<string> */
    protected $fillable = [
        'source_record_version_id',
        'url',
        'evidence_kind',
        'source_class',
        'observed_at',
        'published_at',
        'excerpt_or_note',
    ];

    protected function casts(): array
    {
        return array_merge(parent::casts(), [
            'source_record_version_id' => 'integer',
            'evidence_kind' => EvidenceKind::class,
            'source_class' => EvidenceSourceClass::class,
            'observed_at' => 'immutable_datetime',
            'published_at' => 'immutable_datetime',
        ]);
    }

    public function sourceRecordVersion(): BelongsTo
    {
        return $this->belongsTo(SourceRecordVersion::class, 'source_record_version_id', 'id');
    }

    public function memberMemberships(): HasMany
    {
        return $this->hasMany(MemberMembership::class, 'evidence_item_id', 'id');
    }

    public function crownReviewedPrograms(): HasMany
    {
        return $this->hasMany(Program::class, 'crown_review_evidence_id', 'id');
    }

    public function programCrowns(): HasMany
    {
        return $this->hasMany(ProgramCrown::class, 'evidence_item_id', 'id');
    }

    public function memberProgramRoles(): HasMany
    {
        return $this->hasMany(MemberProgramRole::class, 'evidence_item_id', 'id');
    }

    public function firstTvEpisodes(): HasMany
    {
        return $this->hasMany(Episode::class, 'first_tv_evidence_item_id', 'id');
    }

    public function crownOverrideEpisodes(): HasMany
    {
        return $this->hasMany(Episode::class, 'crown_override_evidence_item_id', 'id');
    }

    public function broadcastLinks(): HasMany
    {
        return $this->hasMany(BroadcastEvidenceLink::class, 'evidence_item_id', 'id');
    }

    public function candidateLinks(): HasMany
    {
        return $this->hasMany(CandidateEvidenceLink::class, 'evidence_item_id', 'id');
    }

    public function appearanceLinks(): HasMany
    {
        return $this->hasMany(AppearanceEvidenceLink::class, 'evidence_item_id', 'id')
            ->whereRaw(AppearanceEvidenceLink::CONNECTED_SQL);
    }

    public function groupPerformances(): HasMany
    {
        return $this->hasMany(GroupPerformance::class, 'evidence_item_id', 'id');
    }
}
