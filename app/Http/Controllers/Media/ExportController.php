<?php

declare(strict_types=1);

namespace App\Http\Controllers\Media;

use App\Models\{AggregationRun,Export};
use App\Services\Media\ExportService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

final class ExportController
{
    public function index(Request $request)
    {
        $v=$request->validate(['run'=>'nullable|integer|min:1','page'=>'sometimes|integer|min:1|max:1000000']);
        $runs=AggregationRun::where('status','succeeded')->orderByDesc('generated_at')->orderByDesc('id')
            ->get(['id','period_from','period_to','generated_at','filters_json']);
        $selected=(int)($v['run']??$runs->first()?->id);
        abort_if(isset($v['run']) && !$runs->contains('id',$selected),404);
        $items=Export::orderByDesc('id')->paginate(20)->withQueryString();
        return view('media.reports.exports',compact('runs','selected','items'));
    }

    public function create(Request $request,ExportService $service)
    {
        abort_if(array_diff_key($request->all(),array_flip(['_token','run','format'])),422);
        $v=$request->validate(['run'=>'required|integer|min:1','format'=>'required|string|in:csv,xlsx']);
        $id=(int)$v['run'];
        abort_unless(AggregationRun::where('status','succeeded')->whereKey($id)->exists(),404);
        try {
            $result=$service->generate($id,$v['format']);
        } catch (\Throwable $e) {
            Log::error('EXPORT_FAILED',['run'=>$id,'format'=>$v['format'],'type'=>get_class($e)]);
            return redirect()->route('media.aggregations.exports',['run'=>$id])->withErrors([
                'export'=>'出力できませんでした。保存先の空き容量と権限、XLSXの場合はPHPのPhar機能をご確認ください。']);
        }
        return redirect()->route('media.aggregations.exports',['run'=>$id],303)
            ->with('status','出力 #'.$result['export_id'].' を作成しました。下の履歴からダウンロードできます。');
    }

    public function download(Request $request,int $export,ExportService $service)
    {
        abort_if(array_diff_key($request->query(),['part'=>true]) || !in_array($request->query('part','ranking'),['ranking','info'],true),422);
        [$name,$bytes,$type]=$service->download(Export::findOrFail($export),$request->query('part')==='info');
        return response($bytes,200,['Content-Type'=>$type,'Content-Disposition'=>'attachment; filename="'.$name.'"',
            'Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff']);
    }
}
