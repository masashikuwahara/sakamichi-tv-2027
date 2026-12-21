<?php

declare(strict_types=1);

namespace App\Services\Media;

use App\Models\{Appearance,AppearanceEvidenceLink,Episode,EvidenceItem,Member,Program,ReviewAction};
use App\Services\Media\Rules\CrownExclusionPolicy as Crown;
use App\Support\BroadcastDateTime;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class AppearanceMutationService
{
    public function revoke(int $appearance_id,string $reason,int $expected_revision): array
    {
        return $this->change($appearance_id,'revoke',$reason,$expected_revision);
    }

    private function check(bool $valid,string $message): void
    {
        if (!$valid) { throw ValidationException::withMessages(['appearance'=>$message]); }
    }

    public function change(int $id,string $action,string $reason,int $version,array $data=[]): array
    {
        $this->check(in_array($action,['correct','revoke','reactivate','attach','detach','reconnect'],true),'操作を選択してください。');
        $this->check(mb_strlen($reason)<=2000 && preg_match('/[^\s\p{Z}\p{C}]/u',$reason)===1,'操作理由を入力してください。');
        $hint=Appearance::with('episode')->findOrFail($id);
        return DB::transaction(function () use ($hint,$id,$action,$reason,$version,$data) {
            Program::lockForUpdate()->findOrFail($hint->episode->program_id);
            $episode=Episode::lockForUpdate()->findOrFail($hint->episode_id);
            Member::lockForUpdate()->findOrFail($hint->member_id);
            $a=Appearance::lockForUpdate()->findOrFail($id);
            if ($a->lock_version!==$version || $version>=4294967295 || $a->episode_id!==$episode->id
                || $episode->program_id!==$hint->episode->program_id || $a->member_id!==$hint->member_id) {
                throw new ConflictHttpException('別の操作で変更されました。詳細を開き直してください。');
            }
            $active=$a->lifecycle_status->value==='active';
            $this->check(in_array($action,['attach','detach','reconnect'],true) || ($action==='reactivate' ? !$active : $active),'現在の状態では実行できません。');
            $old=$a->getRawOriginal();
            $extra=[];
            if ($action==='revoke') {
                $a->lifecycle_status='revoked';
            } else {
                $proof=EvidenceItem::lockForUpdate()->find((int)($data['proof']??0));
                $toggle=in_array($action,['detach','reconnect'],true);
                $this->check($proof && ($toggle || Crown::official($proof,'appearance')),'公式の出演根拠を選択してください。');
                $link=AppearanceEvidenceLink::where('appearance_id',$a->id)->where('evidence_item_id',$proof->id)->lockForUpdate()->first();
                $extra=['review_evidence_id'=>$proof->id];
                $connected=$link && $a->evidenceLinks()->whereKey($link->id)->exists();
                if ($toggle) {
                    $this->check($link!==null && $connected===($action==='detach'),'対象リンクの状態を確認してください。');
                    if ($active && $connected && Crown::official($proof,'appearance')
                        && in_array($link->evidence_role->value,['primary','supporting'],true)) {
                        $other=$a->evidenceLinks()->where('id','<>',$link->id)->whereIn('evidence_role',['primary','supporting'])
                            ->whereHas('evidenceItem',fn($q)=>$q->where('evidence_kind','appearance')->whereIn('source_class',Crown::OFFICIAL))->exists();
                        $this->check($other,'最後の公式出演根拠です。別の公式根拠を追加するか、先に出演を取り消してください。');
                    }
                    $snapshot=$link->getRawOriginal();
                    $this->save(new ReviewAction(['target_type'=>$link->getTable(),'target_id'=>$link->id,'action'=>$action,
                        'old_values'=>$snapshot+['connected'=>$connected],'new_values'=>$snapshot+['connected'=>!$connected],
                        'reason'=>trim($reason)]));
                    $extra['evidence_link_id']=$link->id;
                } elseif ($action==='attach') {
                    $this->check(!$link || $connected,'解除済みです。実績詳細から再接続してください。');
                    $this->check(!$link,'この根拠は登録済みです。');
                    $link=new AppearanceEvidenceLink(['appearance_id'=>$id,'evidence_item_id'=>$proof->id,'evidence_role'=>'supporting']);
                    $this->save($link);
                    $this->save(new ReviewAction(['target_type'=>$link->getTable(),'target_id'=>$link->id,
                        'action'=>'create','new_values'=>$link->getAttributes(),'reason'=>$reason]));
                } else {
                    $this->check($connected && in_array($link->evidence_role->value,['primary','supporting'],true),'紐づく出演根拠が必要です。');
                    if ($action==='correct') {
                        $this->check(isset(CandidateReviewService::TYPES[$data['type']??''],CandidateReviewService::QUALITY[$data['quality']??'']),'形態と品質を確認してください。');
                        $a->appearance_type=$data['type'];
                        $a->verification_status=$data['quality'];
                        $this->check($a->isDirty(),'変更がありません。');
                    } else {
                        $a->lifecycle_status='active';
                        $a->approved_at=now('UTC');
                    }
                    $r=(new AppearanceEligibilityService())->inspect($episode->id,$a->member_id,$a->content_basis->value,true,
                        BroadcastDateTime::yearBounds(2027),'2027-v1',$a);
                    $this->check(!$r['pending'],'不足している判定項目を先に確認してください。');
                    $this->check($r['decision']!=='excluded' || ($data['excluded']??null)==='1','対象外の履歴保存には確認が必要です。');
                    $extra['eligibility_at_review']=$r;
                }
            }
            $a->lock_version++;
            $this->save($a);
            $audit=new ReviewAction(['target_type'=>'appearances','target_id'=>$id,'action'=>$action,
                'old_values'=>$old,'new_values'=>$a->refresh()->getRawOriginal()+$extra,'reason'=>trim($reason)]);
            $this->save($audit);
            return ['appearance_id'=>$id,'lifecycle_status'=>$a->lifecycle_status->value,'audit_id'=>$audit->id];
        });
    }

    private function save(\Illuminate\Database\Eloquent\Model $row): void
    {
        if (!$row->saveOrFail()) { throw new \RuntimeException('実績・履歴の保存中止'); }
    }
}
