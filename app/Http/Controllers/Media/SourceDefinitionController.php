<?php

declare(strict_types=1);

namespace App\Http\Controllers\Media;

use App\Http\Controllers\Controller;
use App\Http\Requests\Media\SourceDefinitionRequest;
use App\Models\SourceDefinition;
use App\Services\Media\SourceDefinitionService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Throwable;

final class SourceDefinitionController extends Controller
{
    private const TYPES = [
        'group_official'=>'グループ公式', 'broadcaster'=>'放送局', 'program_official'=>'番組公式',
        'epg'=>'電子番組表', 'official_sns'=>'公式SNS', 'official_video'=>'公式動画',
        'manual'=>'手動', 'other'=>'その他',
    ];
    private const SORTS = ['code'=>'コード順','source_type'=>'種別順','updated_at'=>'更新が新しい順'];
    private const COUNTS = ['collectionRuns','sourceRecords','coverageDays'];

    public function __construct(private readonly SourceDefinitionService $service) {}

    public function index(Request $request)
    {
        $rules = [
            'q'=>['nullable','string','max:64','regex:/\A[a-zA-Z0-9_-]+\z/'],
            'source_type'=>['nullable','string',Rule::in(array_keys(self::TYPES))],
            'enabled'=>['nullable','string','in:0,1'],
            'sort'=>['nullable','string',Rule::in(array_keys(self::SORTS))],
            'per_page'=>['nullable','integer',Rule::in([20,50,100])],
            'page'=>['nullable','integer','min:1','max:1000000'],
        ];
        $v = Validator::make($request->query(), $rules);
        if (array_diff_key($request->query(), $rules) || $v->fails()) {
            return response('検索条件が不正です。', 422);
        }
        $filters = $v->validated();
        $sort = $filters['sort'] ?? 'code';
        $query = SourceDefinition::query()->select(['id','code','source_type','enabled','updated_at'])
            ->withCount(self::COUNTS);
        if (isset($filters['q'])) { $query->whereRaw('LOCATE(?, code) > 0', [$filters['q']]); }
        foreach (['source_type','enabled'] as $field) {
            if (isset($filters[$field])) { $query->where($field, $filters[$field]); }
        }
        $sources = $query->orderBy($sort, $sort === 'updated_at' ? 'desc' : 'asc')->orderBy('id')
            ->paginate((int) ($filters['per_page'] ?? 50))->appends($filters);
        return view('media.source-definitions.index', compact('sources','filters','sort') +
            ['types'=>self::TYPES, 'sorts'=>self::SORTS]);
    }

    private function screen(?int $id, string $view)
    {
        // Read presence flags only. No raw configuration is passed to Blade.
        $source = $id === null ? null : SourceDefinition::query()
            ->select(['id','code','source_type','enabled','notes','updated_at'])
            ->selectRaw('base_url IS NOT NULL AS has_url, collector_class IS NOT NULL AS has_collector, settings_json IS NOT NULL AS has_settings')
            ->withCount(self::COUNTS)->findOrFail($id);
        $locked = $source && ($source->collection_runs_count + $source->source_records_count + $source->coverage_days_count > 0);
        $version = $source ? $this->service->version($source) : null;
        return view('media.source-definitions.'.$view, compact('source','locked','version') +
            ['types'=>self::TYPES, 'profilesAvailable'=>config('media_sources.profiles', []) !== []]);
    }

    public function create() { return $this->screen(null, 'form'); }
    public function show(int $source) { return $this->screen($source, 'show'); }
    public function edit(int $source) { return $this->screen($source, 'form'); }
    public function store(SourceDefinitionRequest $request) { return $this->save($request, null); }
    public function update(SourceDefinitionRequest $request, int $source) { return $this->save($request, $source); }

    private function save(SourceDefinitionRequest $request, ?int $id)
    {
        try {
            $saved = $id === null ? $this->service->createSource($request->payload())
                : $this->service->updateSource($id, $request->payload());
        } catch (ValidationException $e) {
            return $request->invalidForm(array_keys($e->errors()));
        } catch (ConflictHttpException) {
            return response()->view('media.master.conflict', [
                'reloadUrl'=>route('media.source-definitions.edit', $id),
            ], 409);
        } catch (ModelNotFoundException) {
            return response('収集元が見つかりません。', 404);
        } catch (Throwable) {
            // SQL bindings and debug traces may contain legacy configuration.
            return response('保存に失敗しました。詳細画面で登録状態を確認してください。', 500);
        }
        return redirect()->route('media.source-definitions.show', $saved->id)
            ->with('status', $id === null ? '収集元を無効状態で登録しました。' : '収集元を保存しました。');
    }
}
