<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Generation extends BaseModel
{
    protected $table = 'generations';

    /** @var list<string> */
    protected $fillable = [
        'group_id',
        'generation_code',
        'label',
        'sort_order',
    ];

    /** DB defaults; service-managed values must still be changed explicitly. */
    protected $attributes = [
        'sort_order' => 0,
    ];

    protected function casts(): array
    {
        return array_merge(parent::casts(), [
            'group_id' => 'integer',
            'sort_order' => 'integer',
        ]);
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class, 'group_id', 'id');
    }

    /** ID-based navigation; the composite FK is enforced by the database. */
    public function memberships(): HasMany
    {
        return $this->hasMany(MemberMembership::class, 'generation_id', 'id');
    }
}
