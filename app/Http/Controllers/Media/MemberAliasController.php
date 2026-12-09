<?php

declare(strict_types=1);

namespace App\Http\Controllers\Media;

use App\Http\Controllers\Controller;
use App\Http\Requests\Media\MemberAliasRequest;
use App\Models\Group;
use App\Models\Member;
use App\Models\MemberAlias;
use App\Services\Media\GroupGenerationService;
use App\Services\Media\MemberAliasService;
use App\Support\MemberNameNormalizer;
use Illuminate\Http\Request;
use InvalidArgumentException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class MemberAliasController extends Controller
{
    public function __construct(private readonly MemberAliasService $service) {}

    private function member(int $id): Member
    {
        return Member::query()->findOrFail($id);
    }

    private function alias(int $member, int $alias): MemberAlias
    {
        return MemberAlias::query()->where('member_id', $member)->findOrFail($alias);
    }

    private function groups()
    {
        return Group::query()->whereIn('code', GroupGenerationService::GROUP_CODES)->orderBy('code')->get();
    }

    private function key(?string $text): ?string
    {
        if ($text === null) { return null; }
        try { return MemberNameNormalizer::normalize($text); }
        catch (InvalidArgumentException) { return null; }
    }

    /** Small local master: normalized substring search, not automatic identity matching. */
    private function searchIds(string $key): array
    {
        $ids = [];
        foreach (Member::query()->select(['id','canonical_name','name_kana'])->lazyById(200) as $m) {
            foreach ([$m->canonical_name, $m->name_kana] as $name) {
                $normalized = $this->key($name);
                if ($normalized !== null && str_contains($normalized, $key)) { $ids[$m->id] = true; }
            }
        }
        foreach (MemberAlias::query()->select(['id','member_id','normalized_alias'])->lazyById(200) as $a) {
            if (str_contains($a->normalized_alias, $key)) { $ids[$a->member_id] = true; }
        }
        return array_keys($ids);
    }

    public function index(Request $request)
    {
        $q = $request->query('q', '');
        abort_unless(is_string($q) && mb_strlen($q) <= 100, 422, '検索語は100文字以内で指定してください。');
        $q = preg_replace('/\A[\p{Z}\s]+|[\p{Z}\s]+\z/u', '', $q);
        abort_if($q === null, 422);
        $key = $q === '' ? null : $this->key($q);
        abort_if($q !== '' && $key === null, 422, '有効な検索語を指定してください。');
        $groups = $this->groups();
        $groupId = $request->query('group_id');
        $selected = null;
        if ($groupId !== null && $groupId !== '') {
            abort_unless(is_string($groupId) && ctype_digit($groupId), 404);
            $selected = $groups->first(fn ($g) => (string) $g->id === $groupId)?->id;
            abort_if($selected === null, 404);
        }
        $sort = $request->query('sort');
        $sort = in_array($sort, ['name','kana','id'], true) ? $sort : 'name';
        $column = ['name'=>'canonical_name','kana'=>'name_kana','id'=>'id'][$sort];
        $size = $request->query('per_page');
        $perPage = in_array($size, ['20','50','100'], true) ? (int) $size : 50;
        $members = Member::query()->withCount('aliases')->with(['memberships'=>fn ($m) => $m->orderBy('started_at')->orderBy('id'), 'memberships.group','memberships.generation'])
            ->when($key !== null, fn ($builder) => $builder->whereIntegerInRaw('id', $this->searchIds($key)))
            ->when($selected !== null, fn ($builder) => $builder->whereHas('memberships', fn ($m) => $m->where('group_id', $selected)))
            ->orderBy($column)->orderBy('id')->paginate($perPage)
            ->appends(['q'=>$q,'group_id'=>$selected,'sort'=>$sort,'per_page'=>$perPage]);
        $asOf = now('UTC');
        return view('media.members.index', compact('members','q','groups','selected','sort','perPage','asOf'));
    }

    public function show(int $member)
    {
        $member = $this->member($member)->load(['aliases'=>fn ($q) => $q->orderBy('id'), 'aliases.groupHint', 'memberships'=>fn ($q) => $q->orderBy('started_at')->orderBy('id'), 'memberships.group','memberships.generation']);
        $keys = [];
        foreach ([$member->canonical_name, $member->name_kana, ...$member->aliases->pluck('alias')->all()] as $text) {
            $key = $this->key($text);
            if ($key !== null) { $keys[$key] = $key; }
        }
        $collisions = [];
        foreach ($keys as $key) {
            $ids = array_values(array_diff($this->service->candidateMemberIds($key), [$member->id]));
            if ($ids !== []) { $collisions[] = ['key'=>$key, 'ids'=>$ids]; }
        }
        return view('media.members.show', compact('member','collisions'));
    }

    public function create() { return view('media.members.form', ['member'=>null, 'version'=>null]); }

    public function store(MemberAliasRequest $request)
    {
        $member = $this->service->createMember($request->validated());
        return redirect()->route('media.members.show', $member)->with('status', 'メンバーを登録しました。');
    }

    public function edit(int $member)
    {
        $member = $this->member($member);
        return view('media.members.form', ['member'=>$member, 'version'=>$this->service->version($member)]);
    }

    public function update(MemberAliasRequest $request, int $member)
    {
        try { $updated = $this->service->updateMember($member, $request->validated()); }
        catch (ConflictHttpException $e) { return response()->view('media.master.conflict', ['reloadUrl'=>route('media.members.edit', $member)], 409); }
        return redirect()->route('media.members.show', $updated)->with('status', 'メンバー情報を保存しました。');
    }

    public function createAlias(int $member)
    {
        $member = $this->member($member);
        return view('media.member-aliases.form', ['member'=>$member, 'alias'=>null, 'groups'=>$this->groups(), 'version'=>$this->service->version($member)]);
    }

    public function storeAlias(MemberAliasRequest $request, int $member)
    {
        try { $this->service->createAlias($member, $request->validated()); }
        catch (ConflictHttpException $e) { return response()->view('media.master.conflict', ['reloadUrl'=>route('media.members.aliases.create', $member)], 409); }
        return redirect()->route('media.members.show', $member)->with('status', '別名を登録しました。');
    }

    public function editAlias(int $member, int $alias)
    {
        $member = $this->member($member);
        $alias = $this->alias($member->id, $alias);
        return view('media.member-aliases.form', ['member'=>$member, 'alias'=>$alias, 'groups'=>$this->groups(), 'version'=>$this->service->version($member)]);
    }

    public function updateAlias(MemberAliasRequest $request, int $member, int $alias)
    {
        $this->alias($member, $alias); // Owner is checked again inside the service transaction.
        try { $this->service->updateAlias($member, $alias, $request->validated()); }
        catch (ConflictHttpException $e) { return response()->view('media.master.conflict', ['reloadUrl'=>route('media.members.aliases.edit', [$member,$alias])], 409); }
        return redirect()->route('media.members.show', $member)->with('status', '別名を保存しました。');
    }
}
