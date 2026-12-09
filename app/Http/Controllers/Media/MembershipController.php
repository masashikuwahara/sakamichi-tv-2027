<?php

declare(strict_types=1);

namespace App\Http\Controllers\Media;

use App\Http\Controllers\Controller;
use App\Http\Requests\Media\MembershipSaveRequest;
use App\Models\{EvidenceItem, Generation, Group, Member, MemberMembership};
use App\Services\Media\{GroupGenerationService, MembershipService};
use App\Services\Media\Rules\MembershipAtAirTime;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class MembershipController extends Controller
{
    public const TICKET = 'media.membership_preview';
    public const LABELS = ['create'=>'所属履歴登録','update'=>'所属履歴訂正','transfer'=>'移籍','graduate'=>'卒業・所属終了'];
    public const SOURCES = ['group_official'=>'グループ公式','broadcaster'=>'放送局','program_official'=>'番組公式','official_sns'=>'公式SNS','official_video'=>'公式動画','epg'=>'番組表','other'=>'その他'];

    public function __construct(private readonly MembershipService $service) {}

    private function groups() { return Group::query()->whereIn('code',GroupGenerationService::GROUP_CODES)->orderBy('code')->get(); }
    private function owned(int $member, int $membership): MemberMembership
    {
        return MemberMembership::query()->where('member_id',$member)->findOrFail($membership);
    }
    private function formUrl(int $member, string $operation, ?int $membership): string
    {
        return $operation === 'create' ? route('media.memberships.create',$member) : route('media.memberships.form',[$member,$membership,$operation]);
    }
    private function conflict(string $url)
    {
        return response()->view('media.master.conflict',['reloadUrl'=>$url],409)->header('Cache-Control','no-store');
    }
    public function index(Request $request, MembershipAtAirTime $resolver)
    {
        $groups = $this->groups();
        $group = ($request->query('group_id') ?? ''); $memberId = ($request->query('member_id') ?? '');
        $status = ($request->query('verification_status') ?? ''); $at = ($request->query('at') ?? '');
        abort_unless(is_string($group) && ($group === '' || $groups->contains(fn($g)=>(string)$g->id===$group)),422);
        abort_unless(is_string($memberId) && ($memberId === '' || (ctype_digit($memberId) && strlen($memberId)<=19 && (int)$memberId>0)),422);
        abort_unless(is_string($status) && in_array($status,['','verified','pending'],true),422);
        abort_unless(is_string($at) && strlen($at)<=26,422);
        $selectedMember = $memberId === '' ? null : Member::query()->findOrFail($memberId);
        $resolution = null;
        if ($at !== '') {
            abort_unless($selectedMember !== null,422,'在籍判定にはメンバーIDが必要です。');
            try { $resolution = $resolver->resolve($selectedMember->id,$at); }
            catch (InvalidArgumentException) { abort(422,'有効なJST日時を入力してください。'); }
        }
        $rows = MemberMembership::query()->with(['member','group','generation','evidenceItem'])
            ->when($group!=='',fn($q)=>$q->where('group_id',$group))
            ->when($selectedMember!==null,fn($q)=>$q->where('member_id',$selectedMember->id))
            ->when($status!=='',fn($q)=>$q->where('verification_status',$status))
            ->orderBy('member_id')->orderBy('started_at')->orderBy('id')->paginate(50)
            ->appends(['group_id'=>$group,'member_id'=>$memberId,'verification_status'=>$status,'at'=>$at]);
        return view('media.memberships.index',compact('groups','group','memberId','status','at','selectedMember','resolution','rows'));
    }
    public function create(int $member) { return $this->renderForm($member,'create',null); }
    public function form(int $member,int $membership,string $operation) { return $this->renderForm($member,$operation,$membership); }
    private function renderForm(int $memberId,string $operation,?int $membershipId)
    {
        $member = Member::query()->findOrFail($memberId);
        $membership = $membershipId === null ? null : $this->owned($memberId,$membershipId);
        if (in_array($operation,['transfer','graduate'],true)) {
            abort_unless($membership->verification_status->value==='verified' && $membership->ended_at===null,409,'確認済み・終了日時なしの所属のみ操作できます。');
        }
        $groups = $this->groups();
        $generations = Generation::query()->whereIn('group_id',$groups->modelKeys())->with('group')->orderBy('group_id')->orderBy('sort_order')->orderBy('id')->get();
        $evidences = EvidenceItem::query()->where('evidence_kind','membership')->orderByDesc('id')->get();
        $label = self::LABELS[$operation]; $sources = self::SOURCES;
        return response()->view('media.memberships.form',compact('member','membership','operation','groups','generations','evidences','label','sources'))->header('Cache-Control','no-store');
    }
    public function previewCreate(MembershipSaveRequest $request,int $member) { return $this->preview($request,$member,'create',null); }
    public function previewExisting(MembershipSaveRequest $request,int $member,int $membership,string $operation) { return $this->preview($request,$member,$operation,$membership); }
    private function preview(MembershipSaveRequest $request,int $member,string $operation,?int $membership)
    {
        $request->session()->forget(self::TICKET);
        $input = $request->validated(); $url = $this->formUrl($member,$operation,$membership);
        try { $report = $this->service->preview($member,$operation,$membership,$input); }
        catch (ConflictHttpException) { return $this->conflict(in_array($operation,['transfer','graduate'],true) ? route('media.members.show',$member) : $url); }
        catch (ValidationException $e) { return redirect()->to($url)->withErrors($e->errors())->withInput($input); }
        $token = bin2hex(random_bytes(32));
        $request->session()->put(self::TICKET,['token'=>$token,'member'=>$member,'operation'=>$operation,'membership'=>$membership,'input'=>$input,'can_save'=>$report['can_save'],'expires'=>time()+900]);
        $person = Member::query()->findOrFail($member);
        $groupNames = Group::query()->pluck('name','id'); $generationNames = Generation::query()->pluck('label','id');
        $label = self::LABELS[$operation]; $reason = $input['reason'];
        return response()->view('media.memberships.preview',compact('report','token','person','groupNames','generationNames','label','reason'))->header('Cache-Control','no-store');
    }
    public function confirm(MembershipSaveRequest $request,int $member)
    {
        $ticket = $request->session()->get(self::TICKET);
        $data = $request->validated();
        if (!is_array($ticket) || $ticket['member']!==$member || $ticket['expires']<=time() || !hash_equals($ticket['token'],$data['preview_token'])) {
            return $this->conflict(route('media.members.show',$member));
        }
        $request->session()->forget(self::TICKET);
        $op = $ticket['operation']; $id = $ticket['membership']; $input = $ticket['input'];
        $url = $this->formUrl($member,$op,$id);
        if ($data['intent']==='edit') { return redirect()->to($url)->withInput($input); }
        if (!$ticket['can_save']) { return redirect()->to($url)->withErrors(['membership'=>'影響のある変更は保存できません。'])->withInput($input); }
        try {
            match ($op) {
                'create'=>$this->service->createMembership($member,$input),
                'update'=>$this->service->updateMembership($member,$id,$input),
                'transfer'=>$this->service->transfer($member,$id,$input),
                'graduate'=>$this->service->graduate($member,$id,$input),
            };
        } catch (ConflictHttpException) { return $this->conflict(in_array($op,['transfer','graduate'],true) ? route('media.members.show',$member) : $url); }
        catch (ValidationException $e) { return redirect()->to($url)->withErrors($e->errors())->withInput($input); }
        return redirect()->route('media.members.show',$member)->with('status',self::LABELS[$op].'を保存しました。');
    }
    public function evidenceCreate()
    {
        $sources=self::SOURCES;
        $evidences=EvidenceItem::query()->where('evidence_kind','membership')->orderByDesc('id')->paginate(30);
        return view('media.memberships.evidence',compact('sources','evidences'));
    }
    public function evidenceStore(MembershipSaveRequest $request)
    {
        $evidence=$this->service->createEvidence($request->validated());
        return redirect()->route('media.memberships.evidence.create')->with('status','所属根拠を登録しました。根拠ID：'.$evidence->id);
    }
}
