<?php

declare(strict_types=1);

namespace App\Http\Controllers\Media;

use App\Models\SourceDefinition;
use App\Services\Media\RecoveryPreview;
use Illuminate\Http\Request;

final class RecoveryPreviewController
{
    public function __invoke(Request $request,RecoveryPreview $preview)
    {
        $q=$request->query();
        abort_if(array_diff_key($q,array_flip(['source','from','to','limit','states','preview'])),422);
        $plan=$error=null;
        if (isset($q['preview']) || array_key_exists('limit',$q) || array_key_exists('states',$q)) {
            unset($q['preview']);
            try { $plan=$preview->inspect($q); }
            catch (\InvalidArgumentException $e) { $error=$e->getMessage(); }
        }
        $sources=SourceDefinition::orderBy('code')->get(['id','code','enabled']);
        $labels=RecoveryPreview::LABELS;
        $states=is_array($q['states']??null)?$q['states']:[];
        $fields=array_filter($q,'is_string');
        return response()->view('media.recovery-preview',compact('sources','labels','plan','error','fields','states'),$error?422:200);
    }
}
