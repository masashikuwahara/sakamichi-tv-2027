<?php

declare(strict_types=1);

namespace App\Http\Controllers\Media;

use App\Http\Controllers\Controller;
use App\Http\Requests\Media\ProgramAliasRequest;
use App\Models\Program;
use App\Models\ProgramAlias;
use App\Services\Media\ProgramAliasService;
use App\Support\ProgramNameNormalizer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class ProgramAliasController extends Controller
{
    private const GENRES = ['variety'=>'バラエティ','news_info'=>'ニュース・情報','quiz'=>'クイズ','talk'=>'トーク','drama'=>'ドラマ','music'=>'音楽','documentary'=>'ドキュメンタリー','sports'=>'スポーツ','other'=>'その他','unknown'=>'不明'];
    private const REVIEWS = ['pending'=>'未審査','reviewed'=>'審査済み'];
    private const SORTS = ['name'=>'canonical_name','genre'=>'default_genre','review'=>'crown_review_status','id'=>'id'];

    public function __construct(private readonly ProgramAliasService $service) {}

    private function program(int $id): Program { return Program::query()->findOrFail($id); }
    private function alias(int $program, int $alias): ProgramAlias
    {
        return ProgramAlias::query()->where('program_id', $program)->findOrFail($alias);
    }

    private function key(string $text): ?string
    {
        try { return ProgramNameNormalizer::normalize($text); }
        catch (InvalidArgumentException) { return null; }
    }

    /** Normalized substring search for local master, not final matching. */
    private function searchIds(string $key): array
    {
        $ids = [];
        foreach (Program::query()->select(['id','canonical_name'])->lazyById(200) as $row) {
            $name = $this->key($row->canonical_name);
            if ($name !== null && str_contains($name,$key)) { $ids[$row->id] = true; }
        }
        foreach (ProgramAlias::query()->select(['id','program_id','normalized_alias'])->lazyById(200) as $row) {
            if (str_contains($row->normalized_alias,$key)) { $ids[$row->program_id] = true; }
        }
        return array_keys($ids);
    }

    public function index(Request $request)
    {
        $validator = Validator::make($request->query(), [
            'q'=>['nullable','string','max:255'],
            'default_genre'=>['nullable','string',Rule::in(array_keys(self::GENRES))],
            'crown_review_status'=>['nullable','string',Rule::in(array_keys(self::REVIEWS))],
            'sort'=>['nullable','string',Rule::in(array_keys(self::SORTS))],
            'per_page'=>['nullable','integer',Rule::in([20,50,100])],
            'page'=>['nullable','integer','min:1','max:1000000'],
        ]);
        abort_if($validator->fails(),422,'検索条件が不正です。');
        $data = $validator->validated();
        $q = preg_replace('/\A[\p{Z}\s]+|[\p{Z}\s]+\z/u','',$data['q'] ?? '');
        abort_if($q === null,422);
        $key = $q === '' ? null : $this->key($q);
        abort_if($q !== '' && $key === null,422,'有効な検索語を指定してください。');
        $genre = ($data['default_genre'] ?? '') ?: null;
        $review = ($data['crown_review_status'] ?? '') ?: null;
        $sort = ($data['sort'] ?? '') ?: 'name';
        $perPage = (int)(($data['per_page'] ?? '') ?: 50);
        $programs = Program::query()->withCount(['aliases','episodes'])
            ->when($key !== null,fn ($b) => $b->whereIntegerInRaw('id',$this->searchIds($key)))
            ->when($genre !== null,fn ($b) => $b->where('default_genre',$genre))
            ->when($review !== null,fn ($b) => $b->where('crown_review_status',$review))
            ->orderBy(self::SORTS[$sort])->orderBy('id')->paginate($perPage)
            ->appends(['q'=>$q,'default_genre'=>$genre,'crown_review_status'=>$review,'sort'=>$sort,'per_page'=>$perPage]);
        return view('media.programs.index',compact('programs','q','genre','review','sort','perPage') + ['genres'=>self::GENRES,'reviews'=>self::REVIEWS]);
    }

    public function show(int $program)
    {
        $program = $this->program($program)->loadCount(['episodes','episodes as inherited_episodes_count'=>fn ($q) => $q->whereNull('genre_override')])
            ->load(['aliases'=>fn ($q) => $q->orderBy('id'),'crowns'=>fn ($q) => $q->orderBy('starts_at')->orderBy('id'),'crowns.group','crowns.member','memberRoles'=>fn ($q) => $q->orderBy('starts_at')->orderBy('id'),'memberRoles.member']);
        $keys = [];
        foreach ([$program->canonical_name,...$program->aliases->pluck('alias')->all()] as $text) {
            $key = $this->key($text);
            if ($key !== null) { $keys[$key] = $key; }
        }
        $collisions = [];
        foreach ($keys as $key) {
            $ids = array_values(array_diff($this->service->candidateProgramIds($key),[$program->id]));
            if ($ids !== []) { $collisions[] = ['key'=>$key,'ids'=>$ids]; }
        }
        return view('media.programs.show',compact('program','collisions') + ['genres'=>self::GENRES,'reviews'=>self::REVIEWS]);
    }

    public function create() { return view('media.programs.form', ['program'=>null, 'version'=>null, 'genres'=>self::GENRES]); }

    public function store(ProgramAliasRequest $request)
    {
        $program = $this->service->createProgram($request->validated());
        return redirect()->route('media.programs.show', $program)->with('status', '番組を登録しました。');
    }

    public function edit(int $program)
    {
        $program = $this->program($program)->loadCount(['episodes as inherited_episodes_count'=>fn ($q) => $q->whereNull('genre_override')]);
        return view('media.programs.form', ['program'=>$program, 'version'=>$this->service->version($program), 'genres'=>self::GENRES]);
    }

    public function update(ProgramAliasRequest $request, int $program)
    {
        try { $updated = $this->service->updateProgram($program, $request->validated()); }
        catch (ConflictHttpException $e) { return response()->view('media.master.conflict', ['reloadUrl'=>route('media.programs.edit', $program)], 409); }
        return redirect()->route('media.programs.show', $updated)->with('status', '番組情報を保存しました。');
    }

    public function createAlias(int $program)
    {
        $program = $this->program($program);
        return view('media.program-aliases.form', ['program'=>$program, 'alias'=>null, 'version'=>$this->service->version($program)]);
    }

    public function storeAlias(ProgramAliasRequest $request, int $program)
    {
        try { $this->service->createAlias($program, $request->validated()); }
        catch (ConflictHttpException $e) { return response()->view('media.master.conflict', ['reloadUrl'=>route('media.programs.aliases.create', $program)], 409); }
        return redirect()->route('media.programs.show', $program)->with('status', '別名を登録しました。');
    }

    public function editAlias(int $program, int $alias)
    {
        $program = $this->program($program);
        $alias = $this->alias($program->id, $alias);
        return view('media.program-aliases.form', ['program'=>$program, 'alias'=>$alias, 'version'=>$this->service->version($program)]);
    }

    public function updateAlias(ProgramAliasRequest $request, int $program, int $alias)
    {
        $this->alias($program, $alias); // Owner is checked again inside the service transaction.
        try { $this->service->updateAlias($program, $alias, $request->validated()); }
        catch (ConflictHttpException $e) { return response()->view('media.master.conflict', ['reloadUrl'=>route('media.programs.aliases.edit', [$program,$alias])], 409); }
        return redirect()->route('media.programs.show', $program)->with('status', '別名を保存しました。');
    }
}
