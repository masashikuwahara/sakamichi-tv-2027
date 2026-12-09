<?php

declare(strict_types=1);

namespace App\Http\Requests\Media;

use Illuminate\Foundation\Http\FormRequest;

final class MembershipSaveRequest extends FormRequest
{
    public function authorize(): bool { return true; } // LocalMediaOnly protects all routes.

    public function rules(): array
    {
        if ($this->routeIs('media.memberships.evidence.store')) {
            return [
                'id'=>['missing'], 'evidence_kind'=>['missing'], 'source_record_version_id'=>['missing'],
                'url'=>['required','string','max:2048','url:http,https'],
                'source_class'=>['required','in:group_official,broadcaster,program_official,official_sns,official_video,epg,other'],
                'excerpt_or_note'=>['required','string','max:10000'], 'published_at'=>['present','nullable','string','max:26'],
                'reason'=>['required','string','max:2000'],
            ];
        }
        if ($this->routeIs('media.memberships.confirm')) {
            return ['preview_token'=>['required','string','size:64','regex:/\A[0-9a-f]{64}\z/'], 'intent'=>['required','in:save,edit']];
        }
        $op = $this->routeIs('media.memberships.preview-create') ? 'create' : $this->route('operation');
        $normal = in_array($op,['create','update'],true);
        $group = $normal || $op === 'transfer';
        $version = ['required','integer','min:1','max:4294967295'];
        return [
            'id'=>['missing'], 'member_id'=>['missing'], 'lock_version'=>['missing'],
            'created_at'=>['missing'], 'updated_at'=>['missing'],
            'expected_lock_version'=>$version,
            'expected_membership_lock_version'=>$op === 'create' ? ['missing'] : $version,
            'reason'=>['required','string','max:2000'],
            'group_id'=>$group ? ['required','integer','min:1'] : ['missing'],
            'generation_id'=>$group ? ['present','nullable','integer','min:1'] : ['missing'],
            'started_at'=>$normal ? ['required','string','max:26'] : ['missing'],
            'ended_at'=>$normal ? ['present','nullable','string','max:26'] : ['missing'],
            'verification_status'=>$normal ? ['required','in:verified,pending'] : ['missing'],
            'effective_at'=>$normal ? ['missing'] : ['required','string','max:26'],
            'evidence_item_id'=>$group ? ($normal ? ['present','nullable','integer','min:1'] : ['required','integer','min:1']) : ['missing'],
            'ending_evidence_item_id'=>$normal ? ['missing'] : ['required','integer','min:1'],
        ];
    }

    protected function getRedirectUrl(): string
    {
        if ($this->routeIs('media.memberships.evidence.store')) { return route('media.memberships.evidence.create'); }
        if ($this->routeIs('media.memberships.confirm')) { return route('media.members.show', $this->route('member')); }
        if ($this->routeIs('media.memberships.preview-create')) { return route('media.memberships.create', $this->route('member')); }
        return route('media.memberships.form', [$this->route('member'), $this->route('membership'), $this->route('operation')]);
    }

    public function attributes(): array
    {
        return ['expected_lock_version'=>'メンバー更新番号','expected_membership_lock_version'=>'所属更新番号','group_id'=>'グループ','generation_id'=>'期別','started_at'=>'開始日時','ended_at'=>'終了日時','effective_at'=>'移籍・卒業日時','verification_status'=>'確認状態','evidence_item_id'=>'所属根拠','ending_evidence_item_id'=>'終了根拠','reason'=>'変更理由','url'=>'根拠URL','source_class'=>'情報源分類','excerpt_or_note'=>'確認内容','published_at'=>'公開日時'];
    }
}
