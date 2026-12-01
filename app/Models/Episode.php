<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use DateTimeInterface;
use App\Support\QueryTime;

use App\Enums\CrownOverride;
use App\Enums\EpisodeContentVariant;
use App\Enums\FirstTvVerification;
use App\Enums\ProgramGenre;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Episode extends BaseModel
{
    protected $table = 'episodes';

    /** @var list<string> */
    protected $fillable = [
        'program_id',
        'logical_episode_key',
        'episode_no',
        'title',
        'content_variant',
        'first_tv_aired_at',
        'first_tv_verification',
        'first_tv_evidence_item_id',
        'genre_override',
        'crown_override',
        'crown_override_evidence_item_id',
        'merged_into_episode_id',
        'notes',
    ];

    /** DB defaults; service-managed values must still be changed explicitly. */
    protected $attributes = [
        'content_variant' => 'unknown',
        'first_tv_verification' => 'unknown',
        'crown_override' => 'inherit',
        'lock_version' => 1,
    ];

    protected function casts(): array
    {
        return array_merge(parent::casts(), [
            'program_id' => 'integer',
            'content_variant' => EpisodeContentVariant::class,
            'first_tv_aired_at' => 'immutable_datetime',
            'first_tv_verification' => FirstTvVerification::class,
            'first_tv_evidence_item_id' => 'integer',
            'genre_override' => ProgramGenre::class,
            'crown_override' => CrownOverride::class,
            'crown_override_evidence_item_id' => 'integer',
            'merged_into_episode_id' => 'integer',
            'lock_version' => 'integer',
        ]);
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class, 'program_id', 'id');
    }

    public function firstTvEvidence(): BelongsTo
    {
        return $this->belongsTo(EvidenceItem::class, 'first_tv_evidence_item_id', 'id');
    }

    public function crownOverrideEvidence(): BelongsTo
    {
        return $this->belongsTo(EvidenceItem::class, 'crown_override_evidence_item_id', 'id');
    }

    public function mergedIntoEpisode(): BelongsTo
    {
        return $this->belongsTo(Episode::class, 'merged_into_episode_id', 'id');
    }

    public function mergedEpisodes(): HasMany
    {
        return $this->hasMany(Episode::class, 'merged_into_episode_id', 'id');
    }

    public function broadcasts(): HasMany
    {
        return $this->hasMany(Broadcast::class, 'episode_id', 'id');
    }

    public function appearances(): HasMany
    {
        return $this->hasMany(Appearance::class, 'episode_id', 'id');
    }

    public function appearanceCandidates(): HasMany
    {
        return $this->hasMany(AppearanceCandidate::class, 'episode_id', 'id');
    }

    public function groupPerformances(): HasMany
    {
        return $this->hasMany(GroupPerformance::class, 'episode_id', 'id');
    }

    #[Scope]
    protected function firstTvBetween(Builder $query, DateTimeInterface $from, DateTimeInterface $to): void
    {
        QueryTime::between($query, $this->qualifyColumn('first_tv_aired_at'), $from, $to);
    }

    #[Scope]
    protected function firstTvVerified(Builder $query): void
    {
        $query->whereIn($this->qualifyColumn('first_tv_verification'), [FirstTvVerification::Confirmed->value, FirstTvVerification::Provisional->value])
            ->whereNotNull($this->qualifyColumn('first_tv_aired_at'))
            ->whereNotNull($this->qualifyColumn('first_tv_evidence_item_id'));
    }

    #[Scope]
    protected function unmerged(Builder $query): void
    {
        $query->whereNull($this->qualifyColumn('merged_into_episode_id'));
    }

    #[Scope]
    protected function withCrownOverride(Builder $query, CrownOverride $override): void
    {
        $query->where($this->qualifyColumn('crown_override'), $override->value);
    }
}
