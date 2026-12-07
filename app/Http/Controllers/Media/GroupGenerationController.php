<?php

declare(strict_types=1);

namespace App\Http\Controllers\Media;

use App\Http\Controllers\Controller;
use App\Http\Requests\Media\GroupGenerationRequest;
use App\Models\Generation;
use App\Models\Group;
use App\Services\Media\GroupGenerationService;
use App\Support\BroadcastDateTime;
use DateTimeInterface;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class GroupGenerationController extends Controller
{
    public function __construct(private readonly GroupGenerationService $service) {}

    private function supportedGroups()
    {
        return Group::query()->whereIn('code', GroupGenerationService::GROUP_CODES);
    }

    private function group(int $id): Group
    {
        return $this->supportedGroups()->findOrFail($id);
    }

    private function generation(int $id): Generation
    {
        return Generation::query()->with('group')->whereHas('group', fn ($q) => $q->whereIn('code', GroupGenerationService::GROUP_CODES))->findOrFail($id);
    }

    private function missingCodes(): array
    {
        return array_values(array_diff(GroupGenerationService::GROUP_CODES, $this->supportedGroups()->pluck('code')->all()));
    }

    private function pageSize(Request $request): int
    {
        $value = $request->query('per_page');
        return in_array($value, ['20','50','100'], true) ? (int) $value : 50;
    }

    public function groups(Request $request)
    {
        $sort = $request->query('sort') === 'name' ? 'name' : 'code';
        $groups = $this->supportedGroups()->withCount('generations')->orderBy($sort)->orderBy('id')->paginate($this->pageSize($request))->appends(['sort'=>$sort, 'per_page'=>$this->pageSize($request)]);
        return view('media.groups.index', ['groups'=>$groups, 'missing'=>$this->missingCodes(), 'sort'=>$sort, 'perPage'=>$this->pageSize($request)]);
    }

    public function showGroup(int $group)
    {
        return view('media.groups.show', ['group'=>$this->group($group)->loadCount('generations')]);
    }

    public function createGroup()
    {
        return view('media.groups.form', ['group'=>null, 'missing'=>$this->missingCodes(), 'version'=>null, 'from'=>'', 'to'=>'']);
    }

    public function storeGroup(GroupGenerationRequest $request)
    {
        $group = $this->service->createGroup($request->validated());
        return redirect()->route('media.groups.show', $group)->with('status', 'グループを復元しました。');
    }

    private function jstInput(?DateTimeInterface $value): string
    {
        return $value === null ? '' : BroadcastDateTime::toJst($value)->format('Y-m-d\TH:i:s.u');
    }

    public function editGroup(int $group)
    {
        $group = $this->group($group);
        return view('media.groups.form', ['group'=>$group, 'missing'=>[], 'version'=>$this->service->version($group), 'from'=>$this->jstInput($group->active_from), 'to'=>$this->jstInput($group->active_to)]);
    }

    public function updateGroup(GroupGenerationRequest $request, int $group)
    {
        $group = $this->group($group);
        try {
            $updated = $this->service->updateGroup($group->id, $request->validated());
        } catch (ConflictHttpException $e) {
            return response()->view('media.master.conflict', ['reloadUrl'=>route('media.groups.edit', $group)], 409);
        }
        return redirect()->route('media.groups.show', $updated)->with('status', 'グループ情報を保存しました。');
    }

    public function generations(Request $request)
    {
        $groups = $this->supportedGroups()->orderBy('code')->get();
        $filter = $request->query('group_id');
        $selected = null;
        if ($filter !== null && $filter !== '') {
            abort_unless(is_string($filter) && ctype_digit($filter), 404);
            $selected = $this->group((int) $filter)->id;
        }
        $sort = $request->query('sort') === 'label' ? 'label' : 'sort_order';
        $generations = Generation::query()->with('group')->whereIn('group_id', $groups->modelKeys())
            ->when($selected !== null, fn ($q) => $q->where('group_id', $selected))
            ->orderBy('group_id')->orderBy($sort)->orderBy('id')->paginate($this->pageSize($request))
            ->appends(['group_id'=>$selected, 'sort'=>$sort, 'per_page'=>$this->pageSize($request)]);
        return view('media.generations.index', ['groups'=>$groups, 'generations'=>$generations, 'selected'=>$selected, 'sort'=>$sort, 'perPage'=>$this->pageSize($request)]);
    }

    public function showGeneration(int $generation)
    {
        return view('media.generations.show', ['generation'=>$this->generation($generation)]);
    }

    public function createGeneration(Request $request)
    {
        $groups = $this->supportedGroups()->orderBy('code')->get();
        $selected = $request->query('group_id');
        if ($selected !== null && $selected !== '') {
            abort_unless(is_string($selected) && ctype_digit($selected), 404);
            $selected = $this->group((int) $selected)->id;
        }
        return view('media.generations.form', ['generation'=>null, 'groups'=>$groups, 'selected'=>$selected, 'version'=>null]);
    }

    public function storeGeneration(GroupGenerationRequest $request)
    {
        $data = $request->validated();
        $groupId = (int) $data['group_id'];
        unset($data['group_id']); // Scope is passed separately; the service rejects group_id in attributes.
        $generation = $this->service->createGeneration($groupId, $data);
        return redirect()->route('media.generations.show', $generation)->with('status', '期別情報を登録しました。');
    }

    public function editGeneration(int $generation)
    {
        $generation = $this->generation($generation);
        return view('media.generations.form', ['generation'=>$generation, 'groups'=>[], 'selected'=>$generation->group_id, 'version'=>$this->service->version($generation)]);
    }

    public function updateGeneration(GroupGenerationRequest $request, int $generation)
    {
        $generation = $this->generation($generation);
        try {
            $updated = $this->service->updateGeneration($generation->group_id, $generation->id, $request->validated());
        } catch (ConflictHttpException $e) {
            return response()->view('media.master.conflict', ['reloadUrl'=>route('media.generations.edit', $generation)], 409);
        }
        return redirect()->route('media.generations.show', $updated)->with('status', '期別情報を保存しました。');
    }
}
