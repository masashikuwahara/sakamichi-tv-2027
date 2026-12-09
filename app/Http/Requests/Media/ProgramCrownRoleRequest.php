<?php

declare(strict_types=1);
namespace App\Http\Requests\Media;

use Illuminate\Foundation\Http\FormRequest;

final class ProgramCrownRoleRequest extends FormRequest
{
    public function authorize(): bool { return true; } // LocalMediaOnly is applied by the parent route group.
    protected function prepareForValidation(): void
    {
        if ($this->routeIs('media.crown-roles.preview-create','media.crown-roles.preview-edit')) {
            $this->session()->forget(\App\Http\Controllers\Media\ProgramCrownRoleController::TICKET);
        }
    }
    public function rules(): array
    {
        if ($this->routeIs('media.crown-roles.confirm')) {
            return ['preview_token'=>['required','string','size:64','regex:/\A[0-9a-f]{64}\z/'],'intent'=>['required','in:save,edit']];
        }
        $reason=['required','string','max:2000'];
        if ($this->routeIs('media.crown-roles.evidence.store')) {
            return ['url'=>['required','string','max:2048','url:http,https'],'source_class'=>['required','in:group_official,broadcaster,program_official,official_sns,official_video,epg,other'],
                'excerpt_or_note'=>['required','string','max:10000'],'published_at'=>['present','nullable','string','max:26'],'reason'=>$reason,
                'id'=>['missing'],'evidence_kind'=>['missing'],'source_record_version_id'=>['missing']];
        }
        $op=$this->route('operation');
        $version=['required','integer','min:1','max:4294967295'];
        $optionalId=['present','nullable','integer','min:1']; $requiredId=['required','integer','min:1'];
        $rules=['expected_lock_version'=>$version,'reason'=>$reason,'id'=>['missing'],'program_id'=>['missing'],'lock_version'=>['missing'],
            'expected_row_lock_version'=>str_ends_with($op,'_update')?$version:['missing']];
        if ($op==='review') {
            return $rules+['crown_review_status'=>['required','in:pending,reviewed'],'crown_review_evidence_id'=>$optionalId,
                'group_id'=>['missing'],'member_id'=>['missing'],'starts_at'=>['missing'],'ends_at'=>['missing'],'role_kind'=>['missing'],'verification_status'=>['missing'],'evidence_item_id'=>['missing']];
        }
        $rules+=['starts_at'=>['required','string','max:26'],'ends_at'=>['present','nullable','string','max:26'],
            'crown_review_status'=>['missing'],'crown_review_evidence_id'=>['missing']];
        if (str_starts_with($op,'crown_')) {
            return $rules+['group_id'=>$optionalId,'member_id'=>$optionalId,'verification_status'=>['required','in:pending,verified'],'evidence_item_id'=>$optionalId,'role_kind'=>['missing']];
        }
        return $rules+['member_id'=>$requiredId,'role_kind'=>['required','in:mc,regular,recurring_cast,other'],'evidence_item_id'=>$requiredId,'group_id'=>['missing'],'verification_status'=>['missing']];
    }
}
