<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\EvidenceRole;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BroadcastEvidenceLink extends BaseModel
{
    protected $table = 'broadcast_evidence_links';

    /** @var list<string> */
    protected $fillable = [
        'broadcast_id',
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
            'broadcast_id' => 'integer',
            'evidence_item_id' => 'integer',
            'evidence_role' => EvidenceRole::class,
        ]);
    }

    public function broadcast(): BelongsTo
    {
        return $this->belongsTo(Broadcast::class, 'broadcast_id', 'id');
    }

    public function evidenceItem(): BelongsTo
    {
        return $this->belongsTo(EvidenceItem::class, 'evidence_item_id', 'id');
    }
}
