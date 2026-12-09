<?php

declare(strict_types=1);
namespace App\Http\Controllers\Media;

use App\Http\Controllers\Controller;
use App\Http\Requests\Media\ProgramCrownRoleRequest;
use App\Models\{Program,ProgramCrown,MemberProgramRole,Group,Member,EvidenceItem};
use App\Services\Media\{ProgramCrownRoleService,GroupGenerationService};
use App\Support\ProgramNameNormalizer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB,Validator};
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use InvalidArgumentException;

final class ProgramCrownRoleController extends Controller
{
    public const TICKET='media.crown_role_preview';
    public const LABELS=['crown_create'=>'冠属性登録','crown_update'=>'冠属性訂正','review'=>'番組全体の冠審査','role_create'=>'役割登録','role_update'=>'役割訂正'];
    public const ROLES=['mc'=>'MC・司会','regular'=>'レギュラー','recurring_cast'=>'継続出演者','other'=>'その他'];
    public const SOURCES=['group_official'=>'グループ公式','broadcaster'=>'放送局','program_official'=>'番組公式','official_sns'=>'公式SNS','official_video'=>'公式動画','epg'=>'番組表','other'=>'その他'];
    public function __construct(private readonly ProgramCrownRoleService $service) {}

    public function index(Request $request)
    {
        $v=Validator::make($request->query(),['q'=>['nullable','string','max:255'],'status'=>['nullable','string','in:pending,reviewed'],'per_page'=>['nullable','integer','in:20,50,100'],'page'=>['nullable','integer','min:1','max:1000000']]);
        abort_if($v->fails(),422,'検索条件が不正です。'); $d=$v->validated();
        $q=trim($d['q']??''); $status=$d['status']??null; $perPage=(int)($d['per_page']??50);
        $ids=null;
        if ($q!=='') {
            try { $key=ProgramNameNormalizer::normalize($q); } catch (InvalidArgumentException) { abort(422,'有効な検索語を指定してください。'); }
            $ids=[];
            foreach (Program::query()->select(['id','canonical_name'])->lazyById(200) as $p) {
                try { $name=ProgramNameNormalizer::normalize($p->canonical_name); } catch (InvalidArgumentException) { continue; }
                if (str_contains($name,$key)) { $ids[]=$p->id; }
            }
        }
        $programs=Program::query()->withCount(['crowns','memberRoles'])->when($ids!==null,fn($b)=>$b->whereIntegerInRaw('id',$ids))->when($status!==null,fn($b)=>$b->where('crown_review_status',$status))->orderBy('canonical_name')->orderBy('id')->paginate($perPage)->appends(['q'=>$q,'status'=>$status,'per_page'=>$perPage]);
        return view('media.crown-roles.index',compact('programs','q','status','perPage'));
    }
    private function formUrl(int $program,string $operation,?int $row): string
    { return $row===null?route('media.crown-roles.create',[$program,$operation]):route('media.crown-roles.edit',[$program,$operation,$row]); }
    private function conflict(int $program)
    { return response()->view('media.master.conflict',['reloadUrl'=>route('media.programs.show',$program)],409)->header('Cache-Control','no-store'); }
    private function owned(int $program,string $op,int $id): ProgramCrown|MemberProgramRole
    { return (str_starts_with($op,'crown_')?ProgramCrown::query():MemberProgramRole::query())->where('program_id',$program)->findOrFail($id); }
    public function createForm(int $program,string $operation) { return $this->renderForm($program,$operation,null); }
    public function editForm(int $program,string $operation,int $row) { return $this->renderForm($program,$operation,$row); }
    private function renderForm(int $programId,string $operation,?int $rowId)
    {
        $program=Program::query()->findOrFail($programId); $row=$rowId===null?null:$this->owned($programId,$operation,$rowId);
        $kind=str_starts_with($operation,'role_')?'role':'crown'; $groups=Group::query()->whereIn('code',GroupGenerationService::GROUP_CODES)->orderBy('code')->get();
        $members=Member::query()->orderBy('canonical_name')->orderBy('id')->get(['id','canonical_name']);
        $evidences=EvidenceItem::query()->where('evidence_kind',$kind)->orderByDesc('id')->get();
        $label=self::LABELS[$operation]; $roles=self::ROLES; $sources=self::SOURCES;
        return response()->view('media.crown-roles.form',compact('program','row','operation','kind','groups','members','evidences','label','roles','sources'))->header('Cache-Control','no-store');
    }
    public function previewCreate(ProgramCrownRoleRequest $request,int $program,string $operation) { return $this->preview($request,$program,$operation,null); }
    public function previewEdit(ProgramCrownRoleRequest $request,int $program,string $operation,int $row) { return $this->preview($request,$program,$operation,$row); }
    private function preview(ProgramCrownRoleRequest $request,int $program,string $op,?int $row)
    {
        $request->session()->forget(self::TICKET); $input=$request->validated(); $url=$this->formUrl($program,$op,$row);
        if ($row!==null) { $this->owned($program,$op,$row); }
        try { $report=$this->service->preview($program,$op,$row,$input); }
        catch (ConflictHttpException) { return $this->conflict($program); }
        catch (ValidationException $e) { return redirect()->to($url)->withErrors($e->errors())->withInput($input); }
        $token=bin2hex(random_bytes(32));
        $request->session()->put(self::TICKET,['token'=>$token,'program'=>$program,'operation'=>$op,'row'=>$row,'input'=>$input,'report'=>$report,'expires'=>time()+900]);
        $program=Program::query()->findOrFail($program); $label=self::LABELS[$op]; $reason=$input['reason']; $roles=self::ROLES;
        $groups=Group::query()->pluck('name','id'); $members=Member::query()->pluck('canonical_name','id');
        return response()->view('media.crown-roles.preview',compact('program','report','token','label','reason','roles','groups','members'))->header('Cache-Control','no-store');
    }
    public function confirm(ProgramCrownRoleRequest $request,int $program)
    {
        $data=$request->validated(); $ticket=$request->session()->get(self::TICKET);
        if (!is_array($ticket) || $ticket['program']!==$program || $ticket['expires']<=time() || !hash_equals($ticket['token'],$data['preview_token'])) { return $this->conflict($program); }
        $request->session()->forget(self::TICKET);
        $op=$ticket['operation']; $row=$ticket['row']; $input=$ticket['input']; $url=$this->formUrl($program,$op,$row);
        if ($data['intent']==='edit') { return redirect()->to($url)->withInput($input); }
        if (!$ticket['report']['can_save']) { return redirect()->to($url)->withErrors(['impact'=>'既存出演への影響があるため保存できません。'])->withInput($input); }
        try {
            // Retain the parent lock acquired by preview until the service write commits.
            // Future appearance writers must participate in the same parent-lock convention.
            $saved=DB::transaction(function() use($program,$op,$row,$input,$ticket): bool {
                $current=$this->service->preview($program,$op,$row,$input);
                if ($current!==$ticket['report']) { return false; }
                match($op) {
                    'crown_create'=>$this->service->createCrown($program,$input), 'crown_update'=>$this->service->updateCrown($program,$row,$input),
                    'role_create'=>$this->service->createRole($program,$input), 'role_update'=>$this->service->updateRole($program,$row,$input), 'review'=>$this->service->reviewCrown($program,$input),
                };
                return true;
            },3);
            if (!$saved) { return redirect()->to($url)->withErrors(['impact'=>'プレビュー後に影響または状態が変わりました。再度プレビューしてください。'])->withInput($input); }
        } catch (ConflictHttpException) { return $this->conflict($program); }
        catch (ValidationException $e) { return redirect()->to($url)->withErrors($e->errors())->withInput($input); }
        return redirect()->route('media.programs.show',$program)->with('status',self::LABELS[$op].'を保存しました。');
    }
    public function evidence(string $kind)
    {
        $sources=self::SOURCES; $evidences=EvidenceItem::query()->where('evidence_kind',$kind)->orderByDesc('id')->paginate(30);
        return view('media.crown-roles.evidence',compact('kind','sources','evidences'));
    }
    public function evidenceStore(ProgramCrownRoleRequest $request,string $kind)
    {
        $e=$this->service->createEvidence($kind,$request->validated());
        return redirect()->route('media.crown-roles.evidence',$kind)->with('status','根拠を登録しました。根拠ID：'.$e->id);
    }
}
