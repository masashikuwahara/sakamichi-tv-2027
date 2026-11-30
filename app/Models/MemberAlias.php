<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MemberAlias extends BaseModel
{
    protected $table = 'member_aliases';

    /** @var list<string> */
    protected $fillable = [
        'member_id',
        'alias',
        'normalized_alias',
        'group_hint_id',
    ];

    protected function casts(): array
    {
        return array_merge(parent::casts(), [
            'member_id' => 'integer',
            'group_hint_id' => 'integer',
        ]);
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class, 'member_id', 'id');
    }

    public function groupHint(): BelongsTo
    {
        return $this->belongsTo(Group::class, 'group_hint_id', 'id');
    }
}
