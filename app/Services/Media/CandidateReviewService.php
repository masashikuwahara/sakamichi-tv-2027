<?php

declare(strict_types=1);

namespace App\Services\Media;

use App\Enums\EvidenceSourceClass;
use App\Models\{Member,Program,Episode,Appearance,AppearanceEvidenceLink};
use App\Services\Media\Rules\CrownExclusionPolicy;
use App\Support\BroadcastDateTime;
use Illuminate\Support\Facades\Crypt;
use App\Models\{AppearanceCandidate as Candidate, CandidateEvidenceLink, EvidenceItem, ReviewAction};
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\{Rule,ValidationException};
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class CandidateReviewService
{
    public const REASONS=['crown'=>'冠番組','rerun_only'=>'再放送のみ','no_appearance'=>'出演なし',
        'outside_media'=>'対象媒体外','archival_only'=>'過去映像のみ','unofficial_only'=>'非公式情報のみ','other'=>'その他'];

    private function invalid(string $field,string $message): never
    {
        throw ValidationException::withMessages([$field=>$message]);
    }

    private function text(mixed $value,string $key,int $limit,bool $required=true): ?string
    {
        if ($value===null && !$required) { return null; }
        if (!is_string($value)) { $this->invalid($key,'文字列を入力してください。'); }
        $v=preg_replace('/\A[\s\p{Z}]+|[\s\p{Z}]+\z/u','',str_replace(["\r\n","\r"],"\n",$value));
        if ($v===null || ($required && $v==='') || mb_strlen($v)>$limit
            || preg_match('/[\p{Cc}\p{Cf}]/u',str_replace("\n",'',$v))) {
            $this->invalid($key,"空白・制御文字を確認し、{$limit}文字以内で入力してください。");
        }
        return $v==='' ? null : $v;
    }

    private function record(Model $row,string $action,string $reason,array $extra=[]): int
    {
        $old=$row->exists ? $row->getRawOriginal() : null;
        if (!$row->saveOrFail()) { throw new \RuntimeException('保存中止'); }
        $audit=new ReviewAction(['target_type'=>$row->getTable(),'target_id'=>$row->id,'action'=>$action,
            'old_values'=>$old,'new_values'=>$row->refresh()->getRawOriginal()+$extra,'actor'=>'local_admin','reason'=>$reason]);
        if (!$audit->saveOrFail()) { throw new \RuntimeException('監査記録の保存中止'); }
        return $audit->id;
    }

    private function proof(array $p): array
    {
        if (array_diff_key($p,array_flip(['url','source_class','excerpt_or_note']))) { $this->invalid('input','指定できない項目です。'); }
        $p['url']=$this->text($p['url']??null,'url',2048);
        $p['excerpt_or_note']=$this->text($p['excerpt_or_note']??null,'excerpt_or_note',10000);
        $v=validator($p,['url'=>['required','url:http,https'],'source_class'=>['required','string',Rule::in(array_column(EvidenceSourceClass::cases(),'value'))]]);
        $parts=parse_url($p['url']);
        if ($v->fails() || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
            $this->invalid('url','出典区分と認証情報を含まないHTTP(S) URLを指定してください。');
        }
        return $p;
    }

    private function attach(Candidate $candidate,array $proof,string $reason): void
    {
        $item=new EvidenceItem($proof+['evidence_kind'=>'appearance','observed_at'=>now('UTC')]);
        $this->record($item,'create',$reason);
        $this->record(new CandidateEvidenceLink(['candidate_id'=>$candidate->id,'evidence_item_id'=>$item->id,
            'evidence_role'=>'supporting']),'create',$reason);
    }

    public function storeManual(array $data): Candidate
    {
        $fields=['raw_member_text','raw_program_text','raw_schedule_text'];
        $reason=$this->text($data['reason']??null,'reason',2000);
        $raw=[];
        foreach ($fields as $key) { $raw[$key]=$this->text($data[$key]??null,$key,10000,false); }
        if (!array_filter($raw,fn($v)=>$v!==null)) { $this->invalid('raw','元情報を1項目以上入力してください。'); }
        $proof=$this->proof(array_diff_key($data,$raw,['reason'=>true]));
        // Idempotency for manual submissions only. No identity or episode inference.
        $key=hash('sha256',json_encode(['manual-v1',$proof['url'],$raw],JSON_THROW_ON_ERROR));
        try {
            return DB::transaction(function() use ($key,$raw,$proof,$reason) {
                $c=new Candidate($raw+['candidate_key'=>$key,'reason'=>$reason]);
                $this->record($c,'create',$reason);
                $this->attach($c,$proof,$reason);
                return $c;
            });
        } catch (UniqueConstraintViolationException $ex) {
            $id=Candidate::where('candidate_key',$key)->value('id');
            if (!$id) { throw $ex; }
            throw new ConflictHttpException("同じURLと原表記の候補 #$id が登録済みです。既存候補で根拠を確認してください。");
        }
    }

    public function hold(int $id,string $reason,int $revision,array $proof=[]): array
    {
        return $this->change($id,'hold',$reason,$revision,null,$proof ? $this->proof($proof) : []);
    }

    public function reject(int $candidate_id,string $reason_code,string $reason,int $expected_revision): array
    {
        if (!isset(self::REASONS[$reason_code])) { $this->invalid('reason_code','除外理由を選択してください。'); }
        return $this->change($candidate_id,'reject',$reason,$expected_revision,$reason_code);
    }

    public function markDuplicate(int $id,int $other,int $otherRevision,string $reason,int $revision): array
    {
        if ($id===$other || $other<1) { $this->invalid('target','別の候補を指定してください。'); }
        return $this->change($id,'duplicate',$reason,$revision,'duplicate',[],$other,$otherRevision);
    }

    private function change(int $id,string $action,string $reason,int $revision,?string $code=null,
        array $proof=[],?int $other=null,?int $otherRevision=null): array
    {
        $reason=$this->text($reason,'reason',2000);
        return DB::transaction(function() use ($id,$action,$reason,$revision,$code,$proof,$other,$otherRevision) {
            $ids=$other ? [$id,$other] : [$id];
            sort($ids,SORT_NUMERIC);
            $rows=[];
            foreach ($ids as $key) { $rows[$key]=Candidate::lockForUpdate()->findOrFail($key); }
            $c=$rows[$id];
            if ($revision!==$c->review_revision || $revision>=4294967295 || ($other && $rows[$other]->review_revision!==$otherRevision)) {
                throw new ConflictHttpException('STALE_REVIEW　候補の確認版が変わりました。再読込してください。');
            }
            $status=$c->review_status->value;
            $extra=[];
            if ($action==='hold') {
                if ($status==='duplicate' || (str_starts_with($status,'accepted_') && !$c->requires_recheck_at)) {
                    throw new ConflictHttpException('現在の状態では保留できません。');
                }
                if ($status==='rejected' && !$proof) { $this->invalid('proof','除外済み候補の再審査には新しい根拠が必要です。'); }
                if ($proof) {
                    foreach ($c->evidenceLinks()->with('evidenceItem')->get() as $link) {
                        $item=$link->evidenceItem;
                        if ($item->url===$proof['url'] && $item->excerpt_or_note===$proof['excerpt_or_note']) {
                            $this->invalid('proof','同じURLと確認内容の根拠が既にあります。');
                        }
                    }
                    $this->attach($c,$proof,$reason);
                }
                $next='awaiting_evidence';
            } else {
                if ($status!=='awaiting_evidence') { throw new ConflictHttpException('根拠待ちの候補のみ処理できます。'); }
                $next=$action==='reject'?'rejected':'duplicate';
                if ($other) {
                    $t=$rows[$other];
                    if (in_array($t->review_status->value,['duplicate','rejected'],true)) {
                        throw new ConflictHttpException('重複・除外済みの候補は参照先に指定できません。');
                    }
                    foreach (['member_id','episode_id','appearance_id'] as $field) {
                        if ($c->$field && $t->$field && $c->$field!==$t->$field) {
                            throw new ConflictHttpException('本人・放送回・実績の紐付けが一致しません。');
                        }
                    }
                    $extra=['duplicate_of_candidate_id'=>$other,'target_revision'=>$otherRevision];
                    $reason="候補 #$other と重複　".$reason;
                }
                $c->requires_recheck_at=null;
                $c->recheck_reason=null;
            }
            $c->review_status=$next;
            $c->review_revision=$revision+1;
            $c->reason_code=$code;
            $c->reason=$reason;
            $audit=$this->record($c,$action,$reason,$extra);
            return ['candidate_id'=>$id,'status'=>$next,'audit_id'=>$audit];
        });
    }

    public const TYPES=['guest'=>'ゲスト','regular'=>'レギュラー','pending_type'=>'形態保留'];
    public const QUALITY=['confirmed'=>'確認済み','provisional'=>'簡易採用'];
    public const BASIS=['studio'=>'スタジオ','location'=>'ロケ','new_vtr'=>'新規VTR','new_comment'=>'新撮コメント',
        'drama_scene'=>'ドラマ・当該話の出演','voice'=>'声の出演','independent_music_segment'=>'音楽番組の独立した個人企画',
        'archival_only'=>'過去映像のみ','still_photo'=>'写真のみ','name_only'=>'氏名のみ','unknown'=>'未確認'];

    public function matches(Candidate $c): array
    {
        return ['member'=>(new MemberResolver())->resolve($c->raw_member_text),
            'program'=>(new ProgramResolver())->resolve($c->raw_program_text)];
    }

    private function plan(int $id,array $input,bool $lock): array
    {
        $positive=['required','integer','min:1','max:9223372036854775807','regex:/\A[1-9][0-9]*\z/'];
        $rules=['expected_revision'=>$positive,'episode_id'=>$positive,'member_id'=>$positive,
            'evidence_ids'=>'required|array|list|min:1','evidence_ids.*'=>[...$positive,'distinct']];
        foreach (['type'=>self::TYPES,'quality'=>self::QUALITY,'basis'=>self::BASIS] as $key=>$values) {
            $rules[$key]=['required','string',Rule::in(array_keys($values))];
        }
        if (array_diff_key($input,$rules) || validator($input,$rules)->fails()) {
            $this->invalid('input','本人・放送回・出演形態・品質・内容・根拠をすべて指定してください。');
        }
        $episodeId=(int)$input['episode_id'];
        $memberId=(int)$input['member_id'];
        $get=static function($query) use ($lock) { return $lock ? $query->lockForUpdate() : $query; };
        $e=$get(Episode::query())->findOrFail($episodeId);
        $member=$get(Member::query())->findOrFail($memberId);
        $a=$get(Appearance::where('episode_id',$episodeId)->where('member_id',$memberId))->first();
        $c=$get(Candidate::query())->findOrFail($id);
        if ($c->review_revision!==(int)$input['expected_revision'] || $c->review_revision>=4294967295
            || $c->review_status->value!=='awaiting_evidence') {
            throw new ConflictHttpException("STALE_REVIEW　候補 #$id の現在の確認版は $c->review_revision です。再確認してください。");
        }
        if ($e->merged_into_episode_id || ($c->member_id && $c->member_id!==$memberId)
            || ($c->episode_id && $c->episode_id!==$episodeId) || ($c->appearance_id && $c->appearance_id!==$a?->id)) {
            throw new ConflictHttpException('候補の本人・放送回・出演先に矛盾があります。');
        }
        $ids=array_map('intval',$input['evidence_ids']);
        sort($ids);
        $links=$get(CandidateEvidenceLink::where('candidate_id',$id)->whereIn('evidence_item_id',$ids)
            ->whereIn('evidence_role',['primary','supporting'])->orderBy('evidence_item_id'))->get();
        if ($links->count()!==count($ids)) { $this->invalid('evidence_ids','この候補の主根拠・補足根拠だけを選んでください。'); }
        $items=$get(EvidenceItem::whereIn('id',$ids)->orderBy('id'))->get();
        if ($a && $get(AppearanceEvidenceLink::where('appearance_id',$a->id)->whereIn('evidence_item_id',$ids)
            ->whereRaw('NOT ('.AppearanceEvidenceLink::CONNECTED_SQL.')'))->first()) {
            throw new ConflictHttpException("出演実績 #{$a->id} で解除済みの出典です。実績詳細で再接続するか、別の根拠を選択してください。");
        }
        $proof=$items->contains(fn($item)=>CrownExclusionPolicy::official($item,'appearance'));
        $result=(new AppearanceEligibilityService())->inspect($episodeId,$memberId,$input['basis'],$proof,BroadcastDateTime::yearBounds(2027));
        if ($a && $a->lifecycle_status->value==='active' && ($a->appearance_type->value!==$input['type']
            || $a->verification_status->value!==$input['quality'] || $a->content_basis->value!==$input['basis']
            || $a->member_membership_id!==$result['membership_id'])) {
            throw new ConflictHttpException("DUPLICATE_APPEARANCE　既存の出演 #$a->id と形態・品質・内容・所属が異なります。既存実績は変更していません。");
        }
        $mode=!$a?'create':($a->lifecycle_status->value==='revoked'?'reactivate':'attach');
        $matches=$this->matches($c);
        $warnings=[];
        foreach (['member'=>[$memberId,'本人'],'program'=>[$e->program_id,'番組']] as $key=>[$selected,$label]) {
            $ids=$matches[$key]['candidates'];
            if ($ids && !in_array($selected,$ids,true)) { $warnings[]=$label.'の選択が原表記の一致候補と異なります。'; }
            elseif (count($ids)>1) { $warnings[]=$label.'の一致候補が複数あります。'; }
        }
        $signature=hash('sha256',json_encode([$matches,$result,$e->getRawOriginal(),$e->program->getRawOriginal(),
            $member->getRawOriginal(),$a?->getRawOriginal(),$c->getRawOriginal(),$items->toArray(),
            $e->broadcasts()->orderBy('id')->get()->toArray()],JSON_THROW_ON_ERROR));
        return compact('id','input','e','member','a','c','items','links','result','mode','signature','matches','warnings');
    }

    public function previewApproval(int $id,array $input): array
    {
        return DB::transaction(function() use ($id,$input) {
            $p=$this->plan($id,$input,false);
            $p['ticket']=$p['result']['pending'] ? null : Crypt::encryptString(json_encode([
                'scope'=>'candidate-approval-1','id'=>$id,'input'=>$input,'signature'=>$p['signature'],
            ],JSON_THROW_ON_ERROR));
            return $p;
        });
    }

    public function approve(int $candidate_id,array $confirmation): array
    {
        $reason=$this->text($confirmation['reason']??null,'reason',2000);
        $rules=['ticket'=>'required|string','checked'=>'accepted','quality_checked'=>'accepted',
            'reason'=>'required|string','resolved'=>'sometimes|accepted','existing'=>'sometimes|accepted','excluded'=>'sometimes|accepted'];
        if (array_diff_key($confirmation,$rules) || validator($confirmation,$rules)->fails()) {
            $this->invalid('checked','放送後の本人照合と採用品質を確認してください。');
        }
        try { $token=json_decode(Crypt::decryptString($confirmation['ticket']),true,512,JSON_THROW_ON_ERROR); }
        catch (\Illuminate\Contracts\Encryption\DecryptException|\JsonException) {
            throw new ConflictHttpException('プレビューをやり直してください。');
        }
        if (($token['scope']??null)!=='candidate-approval-1' || $token['id']!==$candidate_id) {
            throw new ConflictHttpException('承認対象が異なります。');
        }
        $d=$token['input'];
        $program=Episode::findOrFail($d['episode_id'])->program_id;
        try {
            $out=DB::transaction(function() use ($candidate_id,$confirmation,$program,$token,$reason,$d) {
                Program::lockForUpdate()->findOrFail($program);
                $p=$this->plan($candidate_id,$d,true);
                $c=$p['c'];
                $a=$p['a'];
                $r=$p['result'];
                if ($p['e']->program_id!==$program || $r['pending'] || !hash_equals($p['signature'],$token['signature'])) {
                    throw new ConflictHttpException('照合結果が変わりました。再確認してください。');
                }
                if ($p['warnings'] && !isset($confirmation['resolved'])) {
                    $this->invalid('resolved','本人と番組を出典で特定できない場合は、根拠待ちにしてください。');
                }
                if ($a && !isset($confirmation['existing'])) { $this->invalid('existing','既存出演の利用を確認してください。'); }
                if ($r['decision']==='excluded' && !isset($confirmation['excluded'])) {
                    $this->invalid('excluded','集計対象外の履歴として保存する確認が必要です。');
                }
                if (!$a) { $a=new Appearance(['episode_id'=>$p['e']->id,'member_id'=>$p['member']->id]); }
                else {
                    if ($a->lock_version>=4294967295) { throw new ConflictHttpException('出演の更新番号が上限です。'); }
                    $a->lock_version++;
                }
                if ($p['mode']!=='attach') {
                    $a->fill(['member_membership_id'=>$r['membership_id'],'appearance_type'=>$d['type'],
                        'verification_status'=>$d['quality'],'content_basis'=>$d['basis'],
                        'lifecycle_status'=>'active','approved_at'=>now('UTC')]);
                }
                $this->record($a,$p['mode'],$reason);
                foreach ($p['links'] as $link) {
                    $existing=$a->evidenceLinks()->where('evidence_item_id',$link->evidence_item_id)->lockForUpdate()->first();
                    if ($existing) {
                        if (!in_array($existing->evidence_role->value,['primary','supporting'],true)) {
                            throw new ConflictHttpException('既存の出演根拠と役割が矛盾します。');
                        }
                        continue;
                    }
                    $this->record(new AppearanceEvidenceLink(['appearance_id'=>$a->id,'evidence_item_id'=>$link->evidence_item_id,
                        'evidence_role'=>$link->evidence_role->value]),'create',$reason);
                }
                $status='accepted_'.$d['quality'];
                $c->fill(['member_id'=>$a->member_id,'episode_id'=>$a->episode_id,'appearance_id'=>$a->id,
                    'review_status'=>$status,'content_basis'=>$d['basis'],'requires_recheck_at'=>null,'recheck_reason'=>null,
                    'reason_code'=>null,'reason'=>$reason]);
                $c->review_revision++;
                $audit=$this->record($c,'approve',$reason,['approval_evidence_ids'=>$d['evidence_ids'],
                    'eligibility_at_review'=>$r,'mode'=>$p['mode'],
                    'name_matches'=>$p['matches'],'resolution_confirmed'=>(bool)$p['warnings']]);
                return ['appearance_id'=>$a->id,'candidate_status'=>$status,'audit_id'=>$audit];
            });
        } catch (UniqueConstraintViolationException $ex) {
            throw new ConflictHttpException('DUPLICATE_APPEARANCE　既存出演を確認してください。');
        }
        $out['eligibility_preview']=(new AppearanceEligibilityService())->evaluate($out['appearance_id'],BroadcastDateTime::yearBounds(2027),'2027-v1');
        return $out;
    }
}
