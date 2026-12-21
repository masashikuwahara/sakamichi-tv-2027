<?php

declare(strict_types=1);

namespace App\Http\Requests\Media;

use Illuminate\Foundation\Http\FormRequest;

final class EpisodeWriteRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    // Keep write validation in the same Service for Web and direct callers.
    public function rules(): array { return []; }

    public function payload(): array
    {
        abort_if($this->query()!==[] || $this->isJson() || $this->allFiles()!==[],422);
        return $this->except(['_token','_method']);
    }

    public function retryInput(string $target): array
    {
        $input=$this->only(['identifier','program_id','episode_no','title','notes','content_variant','genre_override',
            'first_tv_verification','first_tv_aired_at','channel_id','air_status','broadcast_kind','rerun_of_broadcast_id',
            'scheduled_start_at','actual_start_at','actual_end_at','original_schedule_text','evidence_id','reason',
            'expected_lock_version','expected_row_lock_version']);
        return ['edit_target'=>$target]+array_filter($input,static fn($x)=>$x===null || is_string($x) || is_int($x));
    }
}
