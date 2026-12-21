<?php

declare(strict_types=1);

namespace App\Services\Media;

use App\Enums\{AirStatus, BroadcastKind, EpisodeContentVariant, FirstTvVerification, ProgramGenre};
use App\Models\{Broadcast, BroadcastEvidenceLink, Channel, Episode, EvidenceItem, Program, ReviewAction};
use App\Support\BroadcastDateTime;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\{DB, Validator};
use Illuminate\Validation\{Rule, ValidationException};
use InvalidArgumentException;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class EpisodeWriteService
{
    public const OFFICIAL = ['group_official','broadcaster','program_official','official_sns','official_video'];

    public function createEpisode(array $input): Episode
    {
        return $this->episode(null, $input);
    }

    public function updateEpisode(int $id, array $input): Episode
    {
        return $this->episode($id, $input);
    }

    public function createBroadcast(int $episodeId, array $input): Broadcast
    {
        return $this->broadcast($episodeId, null, $input);
    }

    public function updateBroadcast(int $episodeId, int $id, array $input): Broadcast
    {
        return $this->broadcast($episodeId, $id, $input);
    }

    private function invalid(string $key, string $message): never
    {
        throw ValidationException::withMessages([$key=>$message]);
    }

    private function data(array $input, bool $airing, bool $new): array
    {
        $id = ['required','integer','min:1','max:9223372036854775807','regex:/\A[1-9][0-9]*\z/'];
        $optionalId = ['nullable',...array_slice($id,1)];
        $time = ['present','nullable','string','max:26'];
        $enum = static fn(string $class)=>['required','string',Rule::in(array_column($class::cases(),'value'))];
        $rules = [
            'reason'=>['required','string','max:2000'],
            'evidence_id'=>$optionalId, 'evidence_url'=>['nullable','string','max:2048','url:http,https'],
            'evidence_note'=>['nullable','string','max:10000'],
            'evidence_source'=>['nullable','string',Rule::in([...self::OFFICIAL,'epg','other'])],
            'checked'=>['sometimes','accepted'],
        ];
        if ($airing || !$new) { $rules['expected_lock_version']=$id; }
        if ($new) { $rules['identifier']=['required','string']; }
        if ($airing) {
            if (!$new) { $rules['expected_row_lock_version']=$id; }
            $rules += [
                'channel_id'=>$id,'air_status'=>$enum(AirStatus::class),'broadcast_kind'=>$enum(BroadcastKind::class),
                'scheduled_start_at'=>$time,'actual_start_at'=>$time,'actual_end_at'=>$time,
                'original_schedule_text'=>['present','nullable','string','max:255'],
                'rerun_of_broadcast_id'=>['present',...$optionalId],
            ];
        } else {
            if ($new) { $rules['program_id']=$id; }
            $rules += [
                'episode_no'=>['present','nullable','string','max:64'],'title'=>['present','nullable','string','max:255'],
                'notes'=>['present','nullable','string','max:10000'],'content_variant'=>$enum(EpisodeContentVariant::class),
                'genre_override'=>['present','nullable','string',Rule::in(array_column(ProgramGenre::cases(),'value'))],
                'first_tv_verification'=>$enum(FirstTvVerification::class),'first_tv_aired_at'=>$time,
            ];
        }
        if (array_diff_key($input,$rules)) { $this->invalid('input','指定できない項目があります。'); }
        foreach ($input as $key=>$value) {
            if ($value !== null && !is_string($value) && !is_int($value)) {
                $this->invalid($key,'単一の値を指定してください。');
            }
            if (is_string($value)) {
                $value = preg_replace('/\A[\s\p{Z}]+|[\s\p{Z}]+\z/u','',$value);
                if ($value === null || preg_match('/[\p{Cc}\p{Cf}]/u',str_replace(["\r","\n"],'',$value))
                    || (!in_array($key,['notes','evidence_note','reason'],true) && strpbrk($value,"\r\n") !== false)) {
                    $this->invalid($key,'制御文字は使用できません。');
                }
                $input[$key] = $value === '' ? null : $value;
            }
        }
        $d = Validator::make($input,$rules)->validate();
        foreach (['program_id','channel_id','rerun_of_broadcast_id','evidence_id','expected_lock_version','expected_row_lock_version'] as $key) {
            if (isset($d[$key])) { $d[$key]=(int)$d[$key]; }
        }
        foreach (['scheduled_start_at','actual_start_at','actual_end_at','first_tv_aired_at'] as $key) {
            if (!isset($d[$key])) { continue; }
            $parts = preg_split('/[ T]/',$d[$key]);
            try {
                if (count($parts)!==2) { throw new InvalidArgumentException(); }
                $d[$key]=BroadcastDateTime::formatUtc(BroadcastDateTime::fromJstBroadcast(...$parts));
            } catch (InvalidArgumentException) {
                $this->invalid($key,'日時は YYYY-MM-DD HH:mm（JST、00〜47時）で指定してください。');
            }
        }
        return $d;
    }

    private function lockedEpisode(int $id, int $version): Episode
    {
        $row = Episode::query()->lockForUpdate()->findOrFail($id);
        $this->expect($row,$version);
        if ($row->merged_into_episode_id !== null) { $this->invalid('episode','統合済みです。統合先を開いてください。'); }
        return $row;
    }

    private function expect(Model $row, int $version): void
    {
        if ($row->lock_version !== $version) { throw new ConflictHttpException('更新競合'); }
    }

    private function persist(Model $row): void
    {
        if (!$row->saveOrFail()) { throw new RuntimeException('保存が中止されました。'); }
    }

    private function save(Model $row, string $reason, bool $force=false): void
    {
        $old = $row->exists ? $row->getRawOriginal() : null;
        if ($old !== null) {
            if (!$force && !$row->isDirty()) { return; }
            if ($row->lock_version >= 4294967295) { throw new ConflictHttpException('更新番号の上限です。'); }
            $row->lock_version++;
        }
        try { $this->persist($row); }
        catch (UniqueConstraintViolationException $e) {
            if ($row instanceof Episode || $row instanceof Broadcast) {
                $this->invalid('identifier','同じ識別子がすでに登録されています。');
            }
            throw $e;
        }
        $row->refresh();
        $this->persist(new ReviewAction([
            'target_type'=>$row->getTable(),'target_id'=>$row->getKey(),'action'=>$old===null?'create':'update',
            'old_values'=>$old,'new_values'=>$row->getRawOriginal(),'actor'=>'local_admin','reason'=>$reason,
        ]));
    }

    private function evidence(array $d, string $kind): ?int
    {
        $id = $d['evidence_id'] ?? null;
        $new = isset($d['evidence_url']) || isset($d['evidence_source']) || isset($d['evidence_note']);
        if ($id && $new) { $this->invalid('evidence_id','既存の根拠と新規入力のどちらか一方を指定してください。'); }
        if (!$new && !$id) { return null; }
        if ($id) {
            $item = EvidenceItem::query()->lockForUpdate()->find($id);
            $kinds = $kind === 'first_air' ? ['first_air'] : ($kind==='rerun' ? ['rerun','broadcast'] : ['broadcast']);
            if (!$item || !in_array($item->evidence_kind->value,$kinds,true)) {
                $this->invalid('evidence_id','該当する種類の根拠を選んでください。');
            }
            $source = $item->source_class->value;
        } else {
            if (!isset($d['evidence_url'],$d['evidence_source'],$d['evidence_note'])) {
                $this->invalid('evidence_url','新規根拠には出典区分、URL、確認内容が必要です。');
            }
            $parts = parse_url($d['evidence_url']);
            if (empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
                $this->invalid('evidence_url','認証情報を含まないHTTP(S) URLを入力してください。');
            }
            $source = $d['evidence_source'];
        }
        if ($kind==='first_air' && !in_array($source,self::OFFICIAL,true)) {
            $this->invalid('evidence_source','初回放送の確認には公式根拠が必要です。');
        }
        if (!isset($d['checked'])) { $this->invalid('checked','出典と入力内容の一致を確認してください。'); }
        if ($id) { return $id; }
        $item = new EvidenceItem(['evidence_kind'=>$kind,'source_class'=>$source,'url'=>$d['evidence_url'],
            'observed_at'=>now('UTC'),'excerpt_or_note'=>$d['evidence_note']]);
        $this->save($item,$d['reason']);
        return $item->id;
    }

    private function episode(?int $id,array $input): Episode
    {
        $d = $this->data($input,false,$id===null);
        return DB::transaction(function () use ($id,$d) {
            if ($id===null) {
                $program = Program::query()->lockForUpdate()->findOrFail($d['program_id']);
                $row = new Episode(['program_id'=>$program->id,'logical_episode_key'=>hash('sha256',$d['identifier'])]);
            } else {
                $row = $this->lockedEpisode($id,$d['expected_lock_version']);
            }
            $row->fill(array_intersect_key($d,array_flip(['episode_no','title','content_variant','genre_override',
                'notes','first_tv_verification','first_tv_aired_at'])));
            $known = $d['first_tv_verification'] !== 'unknown';
            if (!$known && (isset($d['first_tv_aired_at']) || isset($d['evidence_id']) || isset($d['evidence_url'])
                || isset($d['evidence_source']) || isset($d['evidence_note']))) {
                $this->invalid('first_tv_verification','未確認に戻す場合は初回日時と根拠入力を空にしてください。');
            }
            $proof = $known ? $this->evidence($d,'first_air') : null;
            if ($known && (!$proof || !$d['first_tv_aired_at'])) {
                $this->invalid('first_tv_aired_at','確認済み・簡易採用には初回実放送日時と公式根拠が必要です。');
            }
            $row->first_tv_evidence_item_id=$proof;
            if ($id && $row->isDirty(['first_tv_verification','first_tv_aired_at','first_tv_evidence_item_id','content_variant','genre_override'])) {
                if ($row->appearances()->exists() || $row->groupPerformances()->exists()) {
                    $this->invalid('episode','出演・歌唱の登録済み回です。集計条件の変更には再審査が必要です。');
                }
                foreach ($row->broadcasts()->aired()->lockForUpdate()->get() as $airing) {
                    $this->checkFirst($row,$airing);
                }
            }
            $this->save($row,$d['reason']);
            return $row;
        });
    }

    public function checkFirst(Episode $episode,Broadcast $airing): void
    {
        if ($episode->first_tv_verification->value==='unknown' || !$episode->first_tv_aired_at
            || $airing->air_status->value!=='aired') { return; }
        $first=BroadcastDateTime::formatUtc($episode->first_tv_aired_at);
        $actual=BroadcastDateTime::formatUtc($airing->actual_start_at);
        $kind=$airing->broadcast_kind->value;
        if ($actual < $first || ($kind==='original' && $actual!==$first)
            || (in_array($kind,['rerun','delayed'],true) && $actual===$first)) {
            $this->invalid('actual_start_at','初回TV放送と局別の実放送が矛盾します。日時と種別を確認してください。');
        }
    }

    private function checkRerun(Episode $episode, Broadcast $airing): void
    {
        $parent=$airing->rerun_of_broadcast_id;
        if ($parent !== null && $airing->broadcast_kind->value!=='rerun') {
            $this->invalid('rerun_of_broadcast_id','再放送のときだけ元の放送を指定できます。');
        }
        $seen=$airing->exists ? [$airing->id=>true] : [];
        $child=$airing;
        while ($parent!==null) {
            if (isset($seen[$parent])) { $this->invalid('rerun_of_broadcast_id','再放送元が循環します。'); }
            $seen[$parent]=true;
            $original=$episode->broadcasts()->lockForUpdate()->find($parent);
            if (!$original || $original->air_status->value!=='aired' ||
                ($child->actual_start_at && $original->actual_start_at >= $child->actual_start_at)) {
                $this->invalid('rerun_of_broadcast_id','同じ放送回で、先に放送された実績を指定してください。');
            }
            $child=$original;
            $parent=$original->rerun_of_broadcast_id;
        }
        if ($airing->exists) {
            foreach ($airing->reruns()->lockForUpdate()->get() as $rerun) {
                if ($airing->air_status->value!=='aired' || ($rerun->actual_start_at && $airing->actual_start_at >= $rerun->actual_start_at)) {
                    $this->invalid('actual_start_at','登録済みの再放送と矛盾します。');
                }
            }
        }
    }

    private function broadcast(int $episodeId, ?int $id, array $input): Broadcast
    {
        $d=$this->data($input,true,$id===null);
        $d['_schedule_text']=$input['scheduled_start_at'] ?? null;
        return DB::transaction(function () use ($episodeId,$id,$d) {
            $episode=$this->lockedEpisode($episodeId,$d['expected_lock_version']);
            if ($id===null) {
                $row=new Broadcast(['episode_id'=>$episodeId,'broadcast_key'=>hash('sha256',$d['identifier'])]);
            } else {
                $row=$episode->broadcasts()->lockForUpdate()->findOrFail($id);
                $this->expect($row,$d['expected_row_lock_version']);
            }
            Channel::query()->lockForUpdate()->findOrFail($d['channel_id']);
            $aired=$d['air_status']==='aired';
            if ($aired && (!$d['actual_start_at'] || !$d['actual_end_at'] || $d['actual_start_at'] >= $d['actual_end_at'])) {
                $this->invalid('actual_start_at','放送済みには実開始・実終了が必要です。終了は開始より後にしてください。');
            }
            if (!$aired && ($d['actual_start_at'] || $d['actual_end_at'])) {
                $this->invalid('air_status','実放送日時を入力する場合は放送済みを選択してください。');
            }
            if ($d['scheduled_start_at'] && $d['original_schedule_text'] === null) {
                $d['original_schedule_text']=$id && $row->getRawOriginal('scheduled_start_at') === $d['scheduled_start_at']
                    ? $row->original_schedule_text : trim($d['_schedule_text']);
            }
            $row->fill(array_intersect_key($d,array_flip(['channel_id','air_status','broadcast_kind','scheduled_start_at',
                'actual_start_at','actual_end_at','original_schedule_text','rerun_of_broadcast_id'])));
            $this->checkFirst($episode,$row);
            $this->checkRerun($episode,$row);
            $kind=$d['broadcast_kind']==='rerun' ? 'rerun' : 'broadcast';
            $proof=$this->evidence($d,$kind);
            $changed=!$id || $row->isDirty();
            if ($aired && !$proof && (!$id || $row->isDirty(['channel_id','air_status','broadcast_kind','actual_start_at','actual_end_at','rerun_of_broadcast_id'])
                || !$row->evidenceLinks()->exists())) {
                $this->invalid('evidence_id','放送済みの登録・実績変更には対応する根拠を指定してください。');
            }
            $link=$proof && (!$id || !$row->evidenceLinks()->where('evidence_item_id',$proof)->exists());
            if (!$changed && !$link) { return $row; }
            $this->save($row,$d['reason'],true);
            if ($link) {
                $this->save(new BroadcastEvidenceLink(['broadcast_id'=>$row->id,'evidence_item_id'=>$proof,
                    'evidence_role'=>$kind==='rerun'?'rerun':'supporting']),$d['reason']);
            }
            $this->save($episode,$d['reason'],true);
            return $row;
        });
    }
}
