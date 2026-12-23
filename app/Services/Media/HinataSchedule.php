<?php

declare(strict_types=1);

namespace App\Services\Media;

use App\Support\BroadcastDateTime;
use Dom\HTMLDocument;

final class HinataSchedule
{
    public const SOURCE='hinata_official_schedule';
    public const HOST='www.hinatazaka46.com';
    public const MAX=4194304;

    public static function url(string $month): string
    {
        if (!preg_match('/\A20\d{2}-(0[1-9]|1[0-2])\z/',$month)) {
            throw new \InvalidArgumentException('YYYY-MM を指定してください。');
        }
        return 'https://'.self::HOST.'/s/official/media/list?dy='.str_replace('-','',$month).'&ima=0000&link=ROBO004';
    }

    private function clean(string $text): string
    {
        return trim(preg_replace('/[\s\p{Z}\p{C}]+/u',' ',$text));
    }

    // Keep anchors atomic. Date headings may be split across adjacent span elements.
    private function tokens(\Dom\Node $node): \Generator
    {
        if ($node instanceof \Dom\Text) {
            $text=$this->clean($node->textContent);
            if ($text!=='') { yield [null,$text]; }
            return;
        }
        if ($node instanceof \Dom\Element) {
            if (in_array($node->localName,['script','style','template','noscript','svg','footer'],true)) { return; }
            if ($node->localName==='a') {
                $parts=[];
                foreach ($node->childNodes as $child) {
                    foreach ($this->tokens($child) as [, $part]) { $parts[]=$part; }
                }
                yield [$node->getAttribute('href')??'',implode(' ',$parts)];
                return;
            }
        }
        foreach ($node->childNodes as $child) { yield from $this->tokens($child); }
    }

    public function parse(string $html,string $month): array
    {
        $url=self::url($month);
        if ($html==='' || strlen($html)>self::MAX || !mb_check_encoding($html,'UTF-8')
            || !preg_match('~</html\s*>~i',$html)) {
            throw new \UnexpectedValueException('HTML_INCOMPLETE');
        }
        $doc=HTMLDocument::createFromString($html,LIBXML_NOERROR,'UTF-8');
        $header='';
        $day=null;
        $entries=[];
        $dates=[];
        $warnings=[];
        $pending='';
        $ready=false;
        $year=substr($month,0,4);
        $number=(int)substr($month,5);
        foreach ($this->tokens($doc->body) as [$href,$text]) {
            if (!$ready) {
                $header=mb_substr($header.str_replace(' ','',$text),-80);
                if (preg_match('/'.$year.'年0?'.$number.'月$/u',$header)) { $ready=true; }
                continue;
            }
            if ($href===null) {
                $t=str_replace(' ','',$text);
                if (preg_match('/^\d{1,2}$/u',$t)) { $pending=$t; $day=null; continue; }
                if (preg_match('/^([0-9]{1,2})日?[（(]?([日月火水木金土])[）)]?$/u',$pending.$t,$match)) {
                    $date=sprintf('%s-%02d',$month,(int)$match[1]);
                    if (!checkdate($number,(int)$match[1],(int)$year)
                        || mb_substr('日月火水木金土',(int)(new \DateTimeImmutable($date))->format('w'),1)!==$match[2]) {
                        throw new \UnexpectedValueException('DATE_MISMATCH');
                    }
                    $day=$date;
                    $dates[$day]=true;
                } elseif (str_contains($t,'テレビ') || preg_match('/^\d{1,2}[日月火水木金土]/u',$t)) {
                    $day=null;
                    $warnings[]='UNBOUND_HEADING_OR_TV';
                }
                $pending='';
                continue;
            }
            $pending='';
            if (!str_starts_with($text,'テレビ')) { continue; }
            if (!$day || !preg_match('~\A(?:https://www\.hinatazaka46\.com)?/s/official/media/detail/([0-9]{1,18})(?:\?[^#\s]*)?\z~D',$href,$id)
                || !preg_match('/^テレビ\s*(\d{1,2}):([0-5]\d)\s*[～〜~\-]\s*(?:\d{1,2}:[0-5]\d\s*)?(.+)$/u',$text,$m)
                || (int)$m[1]>47 || strlen($text)>4096) {
                $warnings[]='UNRESOLVED_TV';
                continue;
            }
            $time=sprintf('%02d:%s',(int)$m[1],$m[2]);
            $instant=BroadcastDateTime::fromJstBroadcast($day,$time);
            // A recurring programme can reuse a detail URL on different listing dates.
            $key='hinata_'.$id[1].'_'.str_replace('-','',$day);
            $entry=['id'=>$key,'url'=>'https://'.self::HOST.'/s/official/media/detail/'.$id[1],
                'text'=>$text,'listing_day'=>$day,'scheduled_utc'=>BroadcastDateTime::formatUtc($instant),
                'slots'=>['listing'=>['raw_program_text'=>$m[3],'raw_schedule_text'=>$day.' '.$time]]];
            if (isset($entries[$key]) && $entries[$key]!==$entry) {
                throw new \UnexpectedValueException('CONFLICTING_LISTING');
            }
            $entries[$key]=$entry;
        }
        if (!$ready || !$dates || !$entries) {
            throw new \UnexpectedValueException('MONTH_OR_TV_UNVERIFIED');
        }
        return ['source'=>self::SOURCE,'url'=>$url,'month'=>$month,'listing_days'=>count($dates),
            'warnings'=>array_count_values($warnings),'items'=>array_values($entries)];
    }
}
