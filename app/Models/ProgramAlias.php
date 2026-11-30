<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProgramAlias extends BaseModel
{
    protected $table = 'program_aliases';

    /** @var list<string> */
    protected $fillable = [
        'program_id',
        'alias',
        'normalized_alias',
    ];

    protected function casts(): array
    {
        return array_merge(parent::casts(), [
            'program_id' => 'integer',
        ]);
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class, 'program_id', 'id');
    }
}
