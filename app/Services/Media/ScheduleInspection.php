<?php

declare(strict_types=1);

namespace App\Services\Media;

use Dom\HTMLDocument;

final class ScheduleInspection
{
    public const SOURCES=['nogi'=>'www.nogizaka46.com','sakura'=>'sakurazaka46.com','hinata'=>'www.hinatazaka46.com'];

    public function inspect(string $source,string $month,string $html): array
    {
        if (!isset(self::SOURCES[$source]) || !preg_match('/^20\d\d-(0[1-9]|1[0-2])$/D',$month)) {
            throw new \InvalidArgumentException('INVALID_TARGET');
        }
        if ($source==='nogi') { $html=NogiSchedule::document($html); }
        if (!$html || strlen($html)>HinataSchedule::MAX || !mb_check_encoding($html,'UTF-8')
            || !preg_match('~</html\s*>~i',$html)) {
            throw new \UnexpectedValueException('INVALID_HTML');
        }
        $doc=HTMLDocument::createFromString($html,LIBXML_NOERROR,'UTF-8');
        foreach ($doc->querySelectorAll('script,style,template,noscript,svg,footer,nav,form,iframe,[hidden]') as $skip) {
            $skip->remove();
        }
        $xpath=new \Dom\XPath($doc);
        $paths=[];
        $signals=['tv'=>0,'times'=>0,'links'=>0,'more'=>0];
        $text='';
        // Emit structural signals only. Never echo page content, attributes or URLs.
        foreach ($xpath->query('.//text()',$doc->body) as $node) {
            $part=trim(preg_replace('/[\p{Z}\s\p{C}]+/u',' ',$node->textContent));
            if ($part==='') { continue; }
            $text.=' '.$part;
            $signals['times']+=preg_match_all('/(?<!\d)(?:[0-3]?\d|4[0-7]):[0-5]\d(?!\d)/u',$part);
            if (strtoupper($part)==='MORE') { $signals['more']++; }
            if (!preg_match('/^テレビ(?:$|\s|\d)/u',$part)) { continue; }
            $signals['tv']++;
            $tags=[];
            for ($p=$node->parentElement;$p && $p->localName!=='html' && count($tags)<6;$p=$p->parentElement) {
                $tags[]=in_array($p->localName,['main','body','section','article','div','li','ul','a','span','p','dt','dd','dl','time','td','tr','table','b','strong'],true)?$p->localName:'other';
            }
            $path=implode('>',array_reverse($tags));
            $paths[$path]=($paths[$path]??0)+1;
        }
        $host=preg_quote(self::SOURCES[$source],'~');
        foreach ($doc->querySelectorAll('a[href]') as $a) {
            if (preg_match('~^(?:https://'.$host.')?/s/[a-z0-9]+/media/detail/[0-9]+(?:[?#].*)?$~Di',$a->getAttribute('href'))) {
                $signals['links']++;
            }
        }
        [$y,$m]=explode('-',$month);
        $monthSeen=(bool)preg_match('/(?<!\d)'.$y.'(?:\s*[年.\/-]\s*|\s+)0?'.(int)$m.'(?!\d)/u',$text);
        $nogi=$source==='nogi'?$doc->querySelector('.js-apischedule-list'):null;
        if ($nogi) {
            $year=$doc->querySelector('.na--nv__y__n [data-src]')?->getAttribute('data-src')??'';
            $number=$doc->querySelector('.na--nv__m__n [data-src]')?->getAttribute('data-src')??'';
            $monthSeen=str_ends_with($year,'/'.$y.'.png') && preg_match('~/0?'.(int)$m.'\.png$~D',$number);
            // Category controls outside the listing are not scheduled entries.
            $signals['tv']=0;
            foreach ($xpath->query('.//text()',$nogi) as $node) {
                if (preg_match('/^テレビ(?:$|\s|\d)/u',trim($node->textContent))) { $signals['tv']++; }
            }
            $paths=[];
        }
        arsort($paths);
        $result=['source'=>$source,'month_signal'=>$monthSeen,'signals'=>$signals,
            'tv_paths'=>array_slice($paths,0,6,true),'preview'=>'UNIMPLEMENTED','warnings'=>[]];
        if (!$monthSeen) { $result['warnings'][]='MONTH_UNVERIFIED'; }
        if (!$signals['tv'] || !$signals['times']) { $result['warnings'][]='TV_OR_TIME_UNVERIFIED'; }
        if ($nogi && !$signals['tv']) {
            $result['preview']='RENDER_REQUIRED';
            $result['warnings'][]='NOGI_LIST_NOT_POPULATED';
        }
        $sakura=$source==='sakura' && ($doc->querySelector('.js-schedule-detail') || $doc->querySelector('#schedule_area'));
        if ($nogi && $signals['tv']) {
            try {
                $r=(new NogiSchedule())->parse($html,$month);
                $result['preview']=count($r['items']);
                $result['month_signal']=true;
                $result['warnings']=array_values(array_diff($result['warnings'],['MONTH_UNVERIFIED']));
            } catch (\UnexpectedValueException $e) {
                $result['warnings'][]=$e->getMessage();
                $result['preview']='UNVERIFIED';
            }
        }
        if ($source==='hinata' || $sakura) {
            try {
                $r=($sakura?new SakuraSchedule():new HinataSchedule())->parse($html,$month);
                $result['preview']=count($r['items']);
                array_push($result['warnings'],...array_keys($r['warnings']));
            } catch (\UnexpectedValueException $e) {
                $result['warnings'][]=$e->getMessage();
                $result['preview']='UNVERIFIED';
            }
        }
        return $result;
    }
}
