<?php

declare(strict_types=1);

namespace App\Http\Controllers\Media;

use App\Http\Controllers\Controller;
use App\Http\Requests\Media\ChannelRequest;
use App\Models\Channel;
use App\Services\Media\ChannelService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class ChannelController extends Controller
{
    private const TYPES = ['terrestrial'=>'地上波', 'bs'=>'BS', 'cs'=>'CS'];
    private const SORTS = ['code'=>'code', 'name'=>'name', 'type'=>'broadcast_type', 'region'=>'region', 'network'=>'network_key', 'id'=>'id'];

    public function __construct(private readonly ChannelService $service) {}

    public function index(Request $request)
    {
        $validator = Validator::make($request->query(), [
            'q'=>['nullable','string','max:150'],
            'broadcast_type'=>['nullable','string', Rule::in(array_keys(self::TYPES))],
            'sort'=>['nullable','string', Rule::in(array_keys(self::SORTS))],
            'per_page'=>['nullable','integer', Rule::in([20,50,100])],
            'page'=>['nullable','integer','min:1','max:1000000'],
        ]);
        abort_if($validator->fails(), 422, '検索条件が不正です。');
        $data = $validator->validated();
        $q = trim($data['q'] ?? '');
        $type = ($data['broadcast_type'] ?? '') ?: null;
        $sort = ($data['sort'] ?? '') ?: 'code';
        $perPage = (int) (($data['per_page'] ?? '') ?: 50);
        $query = Channel::query()->withCount('broadcasts');
        if ($q !== '') {
            // Literal substring: treat SQL LIKE metacharacters as ordinary characters.
            $pattern = '%'.strtr($q, ['!'=>'!!', '%'=>'!%', '_'=>'!_']).'%';
            $query->where(function ($builder) use ($pattern): void {
                foreach (['name','code','network_key','region'] as $i=>$column) {
                    $builder->whereRaw("{$column} LIKE ? ESCAPE '!'", [$pattern], $i === 0 ? 'and' : 'or');
                }
            });
        }
        if ($type !== null) {
            $query->where('broadcast_type', $type);
        }
        $channels = $query->orderBy(self::SORTS[$sort])->orderBy('id')->paginate($perPage)
            ->appends(['q'=>$q, 'broadcast_type'=>$type, 'sort'=>$sort, 'per_page'=>$perPage]);
        $counts = [];
        foreach (self::TYPES as $key=>$label) {
            $counts[$key] = Channel::query()->where('broadcast_type', $key)->count();
        }
        return view('media.channels.index', compact('channels','counts','q','type','sort','perPage') + ['types'=>self::TYPES]);
    }

    public function show(int $channel)
    {
        return view('media.channels.show', ['channel'=>Channel::query()->withCount('broadcasts')->findOrFail($channel), 'types'=>self::TYPES]);
    }

    public function create()
    {
        return view('media.channels.form', ['channel'=>null, 'version'=>null, 'types'=>self::TYPES]);
    }

    public function store(ChannelRequest $request)
    {
        $channel = $this->service->createChannel($request->validated());
        return redirect()->route('media.channels.show', $channel)->with('status', '放送局を登録しました。');
    }

    public function edit(int $channel)
    {
        $channel = Channel::query()->withCount('broadcasts')->findOrFail($channel);
        return view('media.channels.form', ['channel'=>$channel, 'version'=>$this->service->version($channel), 'types'=>self::TYPES]);
    }

    public function update(ChannelRequest $request, int $channel)
    {
        try {
            $updated = $this->service->updateChannel($channel, $request->validated());
        } catch (ConflictHttpException $e) {
            return response()->view('media.master.conflict', ['reloadUrl'=>route('media.channels.edit', $channel)], 409);
        }
        return redirect()->route('media.channels.show', $updated)->with('status', '放送局情報を保存しました。');
    }
}
