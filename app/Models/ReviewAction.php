<?php

declare(strict_types=1);

namespace App\Models;

class ReviewAction extends BaseModel
{
    protected $table = 'review_actions';

    public const UPDATED_AT = null;

    /** @var list<string> */
    protected $fillable = [
        'target_type',
        'target_id',
        'action',
        'old_values',
        'new_values',
        'reason',
        'actor',
    ];

    /** DB defaults; service-managed values must still be changed explicitly. */
    protected $attributes = [
        'actor' => 'local_admin',
    ];

    protected function casts(): array
    {
        $casts = parent::casts();
        unset($casts['updated_at']);
        return array_merge($casts, [
            'target_id' => 'integer',
            'old_values' => 'array',
            'new_values' => 'array',
        ]);
    }
}
