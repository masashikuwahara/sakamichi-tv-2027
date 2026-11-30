<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\EvidenceRole;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AppearanceEvidenceLink extends BaseModel
{
    protected $table = 'appearance_evidence_links';

    /** @var list<string> */
    protected $fillable = [
        'appearance_id',
        'evidence_item_id',
        'evidence_role',
    ];

    /** DB defaults; service-managed values must still be changed explicitly. */
    protected $attributes = [
        'evidence_role' => 'supporting',
    ];

    protected function casts(): array
    {
        return array_merge(parent::casts(), [
            'appearance_id' => 'integer',
            'evidence_item_id' => 'integer',
            'evidence_role' => EvidenceRole::class,
        ]);
    }

    public function appearance(): BelongsTo
    {
        return $this->belongsTo(Appearance::class, 'appearance_id', 'id');
    }

    public function evidenceItem(): BelongsTo
    {
        return $this->belongsTo(EvidenceItem::class, 'evidence_item_id', 'id');
    }
}
