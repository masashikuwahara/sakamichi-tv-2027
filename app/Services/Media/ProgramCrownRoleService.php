<?php

declare(strict_types=1);

namespace App\Services\Media;

use App\Models\{Program, ProgramCrown, MemberProgramRole, EvidenceItem, Member, Group, Episode, Appearance, ReviewAction};
use App\Services\Media\Rules\CrownExclusionPolicy;
use App\Support\{MembershipPeriod, BroadcastDateTime};
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\{DB, Validator};
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use InvalidArgumentException;
use RuntimeException;

/** Program parent lock first. All crown/role mutations are audited and versioned. */
final class ProgramCrownRoleService
{
    private const MAX = 4294967295;

    public function createEvidence(string $kind,array $input): EvidenceItem
    {
        if (!in_array($kind,['crown','role'],true)) { throw new InvalidArgumentException('Invalid evidence kind'); }
        $d=$this->validated($input,[
            'url'=>['required','string','max:2048','url:http,https'],
            'source_class'=>['required','in:group_official,broadcaster,program_official,official_sns,official_video,epg,other'],
            'excerpt_or_note'=>['required','string','max:10000'], 'published_at'=>['present','nullable','string'], 'reason'=>['required','string','max:2000'],
        ]);
        $url=parse_url($d['url']);
        if (!$url || empty($url['host']) || isset($url['user']) || isset($url['pass'])) { $this->invalid('url','認証情報なしのHTTP(S) URLが必要です。'); }
        $published=$this->utc($d['published_at'],'published_at');
        $note=$this->nonblank($d['excerpt_or_note'],'excerpt_or_note');
        $reason=$this->nonblank($d['reason'],'reason');
        return DB::transaction(function() use($kind,$d,$published,$note,$reason): EvidenceItem {
            $e=new EvidenceItem(['evidence_kind'=>$kind,'source_class'=>$d['source_class'],'url'=>$d['url'],
                'source_record_version_id'=>null,'observed_at'=>now('UTC')->format('Y-m-d H:i:s.u'),'published_at'=>$published,'excerpt_or_note'=>$note]);
            $this->persist($e); $this->audit($e,'create',null,$reason); return $e;
        });
    }

    public function createCrown(int $programId,array $input): ProgramCrown { return $this->execute($programId,'crown_create',null,$input,false)['saved']; }
    public function updateCrown(int $programId,int $id,array $input): ProgramCrown { return $this->execute($programId,'crown_update',$id,$input,false)['saved']; }
    public function createRole(int $programId,array $input): MemberProgramRole { return $this->execute($programId,'role_create',null,$input,false)['saved']; }
    public function updateRole(int $programId,int $id,array $input): MemberProgramRole { return $this->execute($programId,'role_update',$id,$input,false)['saved']; }
    public function reviewCrown(int $programId,array $input): Program { return $this->execute($programId,'review',null,$input,false)['saved']; }
    public function preview(int $programId,string $operation,?int $id,array $input): array { return $this->execute($programId,$operation,$id,$input,true); }

    private function execute(int $programId,string $op,?int $id,array $input,bool $preview): array
    {
        if (!in_array($op,['crown_create','crown_update','role_create','role_update','review'],true) || (str_ends_with($op,'_update') !== ($id !== null))) { throw new InvalidArgumentException('Invalid operation'); }
        $d=$this->input($op,$input);
        return DB::transaction(function() use($programId,$op,$id,$d,$preview): array {
            $p=Program::query()->lockForUpdate()->findOrFail($programId);
            $this->expect($p,$d['expected_lock_version']);
            $crowns=ProgramCrown::query()->where('program_id',$programId)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $crowns->load(['evidenceItem','group']);
            $before=$crowns->map(fn($r)=>CrownExclusionPolicy::snapshot($r))->all(); $after=$before;
            $reviewBefore=['status'=>$p->crown_review_status->value,'evidence_id'=>$p->crown_review_evidence_id]; $reviewAfter=$reviewBefore;
            $row=null; $values=[]; $oldRow=null; $newRow=null; $changed=false; $role=str_starts_with($op,'role_');
            if ($op==='review') {
                $reviewAfter=['status'=>$d['crown_review_status'],'evidence_id'=>$d['crown_review_evidence_id']];
                $this->proof($reviewAfter['evidence_id'],'crown',$reviewAfter['status']==='reviewed','crown_review_evidence_id');
                if ($reviewAfter['status']==='reviewed') {
                    foreach ($after as $r) { if ($r['verification_status']!=='verified' || !$r['official']) { $this->invalid('crown_review_status','未確認の冠期間を審査してください。'); } }
                    $this->checkCrowns($after);
                }
                $changed=$reviewAfter!==$reviewBefore;
            } elseif (!$role) {
                $row=$id===null ? new ProgramCrown(['program_id'=>$programId]) : $crowns->get($id);
                if (!$row) { throw (new \Illuminate\Database\Eloquent\ModelNotFoundException())->setModel(ProgramCrown::class,[$id]); }
                if ($id!==null) { $this->expect($row,$d['expected_row_lock_version']); }
                $values=$this->crownValues($d);
                if ($id!==null && ($row->group_id!==$values['group_id'] || $row->member_id!==$values['member_id'])) { $this->invalid('group_id','冠所有者は変更できません。'); }
                $oldRow=$id===null ? null : $before[$id];
                $newRow=['id'=>$id??0]+$values+['official'=>CrownExclusionPolicy::official($values['evidence_item_id']===null ? null : EvidenceItem::find($values['evidence_item_id']),'crown')];
                $after[$id??0]=$newRow; $this->checkCrowns($after);
                $changed=$oldRow!==$newRow;
                if ($changed) { $reviewAfter=['status'=>'pending','evidence_id'=>null]; }
            } else {
                $rows=MemberProgramRole::query()->where('program_id',$programId)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
                $row=$id===null ? new MemberProgramRole(['program_id'=>$programId]) : $rows->get($id);
                if (!$row) { throw (new \Illuminate\Database\Eloquent\ModelNotFoundException())->setModel(MemberProgramRole::class,[$id]); }
                if ($id!==null) { $this->expect($row,$d['expected_row_lock_version']); }
                $values=$this->roleValues($d);
                if ($id!==null && $row->member_id!==$values['member_id']) { $this->invalid('member_id','役割のメンバーは変更できません。'); }
                $oldRow=$id===null ? null : $this->roleSnapshot($row); $newRow=['id'=>$id??0]+$values;
                foreach ($rows as $r) { if ($r->id!==$id && $r->member_id===$values['member_id'] && $r->role_kind->value===$values['role_kind'] && MembershipPeriod::overlaps(BroadcastDateTime::formatUtc($r->starts_at),$r->ends_at?BroadcastDateTime::formatUtc($r->ends_at):null,$values['starts_at'],$values['ends_at'])) { $this->invalid('starts_at','同一人物・同一役割の期間が重複しています。'); } }
                $changed=$oldRow!==$newRow;
            }
            $impact=$changed ? $this->impacts($programId,$role,$before,$after,$reviewBefore,$reviewAfter,$oldRow,$newRow) : [];
            $report=['operation'=>$op,'changed'=>$changed,'before'=>array_values($before),'after'=>array_values($after),
                'review_before'=>$reviewBefore,'review_after'=>$reviewAfter,'row_before'=>$oldRow,'row_after'=>$newRow,
                'affected_appearance_ids'=>$impact,'affected_count'=>count($impact),'can_save'=>$role || $impact===[]];
            if ($preview) { return $report; }
            if (!$report['can_save']) { $this->invalid('impact','既存の有効出演に影響するため保存できません。対象ID: '.implode(',',$impact)); }
            if (!$changed) { return $report+['saved'=>$row??$p]; }
            $parentBefore=$p->getRawOriginal();
            if ($row!==null) {
                $old=$id===null ? null : $row->getRawOriginal(); $row->fill($values);
                if ($id!==null) { $this->advance($row); }
                $this->persist($row); $this->audit($row,$id===null?'create':'update',$old,$d['reason']);
            }
            $p->fill(['crown_review_status'=>$reviewAfter['status'],'crown_review_evidence_id'=>$reviewAfter['evidence_id']]);
            $this->advance($p); $this->persist($p); $this->audit($p,'update',$parentBefore,$d['reason']);
            return $report+['saved'=>$row??$p];
        },3);
    }

    private function input(string $op,array $input): array
    {
        $rules=['expected_lock_version'=>['required','integer','min:1','max:'.self::MAX],'reason'=>['required','string','max:2000']];
        if ($op==='review') { $rules+=['crown_review_status'=>['required','in:pending,reviewed'],'crown_review_evidence_id'=>['present','nullable','integer','min:1']]; }
        else {
            $rules+=['starts_at'=>['required','string'],'ends_at'=>['present','nullable','string'],'member_id'=>[str_starts_with($op,'role_')?'required':'present','nullable','integer','min:1'],
                'evidence_item_id'=>[str_starts_with($op,'role_')?'required':'present','nullable','integer','min:1']];
            if (str_starts_with($op,'crown_')) { $rules+=['group_id'=>['present','nullable','integer','min:1'],'verification_status'=>['required','in:verified,pending']]; }
            else { $rules+=['role_kind'=>['required','in:mc,regular,recurring_cast,other']]; }
            if (str_ends_with($op,'_update')) { $rules['expected_row_lock_version']=['required','integer','min:1','max:'.self::MAX]; }
        }
        $d=$this->validated($input,$rules);
        foreach (['expected_lock_version','expected_row_lock_version','group_id','member_id','evidence_item_id','crown_review_evidence_id'] as $key) { if (isset($d[$key])) { $d[$key]=(int)$d[$key]; } }
        $d['reason']=$this->nonblank($d['reason'],'reason');
        if ($op!=='review') {
            $d['starts_at']=$this->utc($d['starts_at'],'starts_at'); $d['ends_at']=$this->utc($d['ends_at'],'ends_at');
            if ($d['ends_at']!==null && $d['starts_at'] >= $d['ends_at']) { $this->invalid('ends_at','終了日時は開始日時より後にしてください。'); }
        }
        return $d;
    }

    private function crownValues(array $d): array
    {
        if (($d['group_id']===null)===($d['member_id']===null)) { $this->invalid('group_id','グループと個人のどちらか一方を指定してください。'); }
        if ($d['group_id']!==null && !Group::query()->whereKey($d['group_id'])->whereIn('code',GroupGenerationService::GROUP_CODES)->exists()) { $this->invalid('group_id','対象4グループを指定してください。'); }
        if ($d['member_id']!==null && !Member::query()->whereKey($d['member_id'])->exists()) { $this->invalid('member_id','登録済みメンバーを指定してください。'); }
        $this->proof($d['evidence_item_id'],'crown',$d['verification_status']==='verified','evidence_item_id');
        return ['group_id'=>$d['group_id'],'member_id'=>$d['member_id'],'starts_at'=>$d['starts_at'],'ends_at'=>$d['ends_at'],'verification_status'=>$d['verification_status'],'evidence_item_id'=>$d['evidence_item_id']];
    }

    private function roleValues(array $d): array
    {
        if (!Member::query()->whereKey($d['member_id'])->exists()) { $this->invalid('member_id','登録済みメンバーを指定してください。'); }
        $this->proof($d['evidence_item_id'],'role',true,'evidence_item_id');
        return ['member_id'=>$d['member_id'],'role_kind'=>$d['role_kind'],'starts_at'=>$d['starts_at'],'ends_at'=>$d['ends_at'],'evidence_item_id'=>$d['evidence_item_id']];
    }

    private function roleSnapshot(MemberProgramRole $r): array
    {
        return ['id'=>$r->id,'member_id'=>$r->member_id,'role_kind'=>$r->role_kind->value,'starts_at'=>BroadcastDateTime::formatUtc($r->starts_at),
            'ends_at'=>$r->ends_at?BroadcastDateTime::formatUtc($r->ends_at):null,'evidence_item_id'=>$r->evidence_item_id];
    }

    private function checkCrowns(array $rows): void
    {
        $verified=array_values(array_filter($rows,fn($r)=>$r['verification_status']==='verified'));
        foreach ($verified as $i=>$a) { for ($j=$i+1;$j<count($verified);$j++) {
            $b=$verified[$j];
            if ($a['group_id']===$b['group_id'] && $a['member_id']===$b['member_id'] && MembershipPeriod::overlaps($a['starts_at'],$a['ends_at'],$b['starts_at'],$b['ends_at'])) { $this->invalid('starts_at','同一冠所有者の確認済み期間が重複しています。'); }
        } }
    }

    private function impacts(int $programId,bool $role,array $before,array $after,array $reviewBefore,array $reviewAfter,?array $old,?array $new): array
    {
        $ids=[];
        $rows=Appearance::query()->active()->whereHas('episode',fn($q)=>$q->where('program_id',$programId))->with('episode.crownOverrideEvidence')->orderBy('id')->get();
        $beforeProof=CrownExclusionPolicy::official(($reviewBefore['evidence_id']===null ? null : EvidenceItem::find($reviewBefore['evidence_id'])),'crown');
        $afterProof=CrownExclusionPolicy::official(($reviewAfter['evidence_id']===null ? null : EvidenceItem::find($reviewAfter['evidence_id'])),'crown');
        foreach ($rows as $a) {
            $e=$a->episode;
            $unknown=$e->first_tv_aired_at===null || $e->first_tv_verification->value==='unknown' || $e->first_tv_evidence_item_id===null || $e->merged_into_episode_id!==null;
            $at=$unknown?null:BroadcastDateTime::formatUtc($e->first_tv_aired_at);
            if ($role) {
                if ($a->member_id!==$new['member_id']) { continue; }
                if ($unknown || ($old!==null && MembershipPeriod::contains($old['starts_at'],$old['ends_at'],$at)) || MembershipPeriod::contains($new['starts_at'],$new['ends_at'],$at)) { $ids[]=$a->id; }
                continue;
            }
            if ($unknown) { $ids[]=$a->id; continue; }
            $proof=CrownExclusionPolicy::official($e->crownOverrideEvidence,'crown');
            $x=CrownExclusionPolicy::decide($reviewBefore['status'],$beforeProof,$before,$at,$e->crown_override->value,$proof,$e->crown_override_evidence_item_id,$reviewBefore['evidence_id']);
            $y=CrownExclusionPolicy::decide($reviewAfter['status'],$afterProof,$after,$at,$e->crown_override->value,$proof,$e->crown_override_evidence_item_id,$reviewAfter['evidence_id']);
            if ($x['is_crown']!==$y['is_crown']) { $ids[]=$a->id; }
        }
        return $ids;
    }

    private function proof(?int $id,string $kind,bool $official,string $field): void
    {
        $e=$id===null?null:EvidenceItem::find($id);
        if (($id!==null && (!$e || $e->evidence_kind->value!==$kind)) || ($official && !CrownExclusionPolicy::official($e,$kind))) { $this->invalid($field,'該当種別の公式根拠が必要です。'); }
    }
    private function validated(array $input,array $rules): array
    {
        foreach (array_keys($input) as $key) { if (!array_key_exists($key,$rules)) { $this->invalid((string)$key,'指定できない項目です。'); } }
        return Validator::make($input,$rules)->validate();
    }
    private function utc(?string $v,string $field): ?string { if ($v===null) { return null; } try { return MembershipPeriod::utc($v); } catch (InvalidArgumentException) { $this->invalid($field,'有効なJST日時を指定してください。'); } }
    private function nonblank(string $v,string $field): string { $v=preg_replace('/\A[\p{Z}\s]+|[\p{Z}\s]+\z/u','',$v); if ($v===null || $v==='' || preg_match('/[\p{Cf}\x00]/u',$v)) { $this->invalid($field,'内容を入力してください。'); } return $v; }
    private function expect(Model $r,int $v): void { if ($r->lock_version!==$v) { throw new ConflictHttpException('別の操作で更新されています。再読込してください。'); } }
    private function advance(Model $r): void { if ($r->lock_version>=self::MAX) { throw new ConflictHttpException('更新番号の上限に達しました。'); } $r->lock_version++; }
    private function persist(Model $r): void { if (!$r->saveOrFail()) { throw new RuntimeException('保存処理が中断されました。'); } }
    private function audit(Model $r,string $action,?array $before,string $reason): void { $r->refresh(); $this->persist(new ReviewAction(['target_type'=>$r->getTable(),'target_id'=>$r->getKey(),'action'=>$action,'old_values'=>$before,'new_values'=>$r->getRawOriginal(),'reason'=>$reason,'actor'=>'local_admin'])); }
    private function invalid(string $field,string $message): never { throw ValidationException::withMessages([$field=>$message]); }
}
