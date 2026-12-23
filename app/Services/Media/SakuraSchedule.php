<?php

declare(strict_types=1);

namespace App\Services\Media;

use App\Support\BroadcastDateTime;
use Dom\HTMLDocument;

final class SakuraSchedule
{
    public const SOURCE='sakura_official_schedule';

    private function clean(string $text): string
    {
        return trim(preg_replace('/[\p{Z}\s\p{C}]+/u',' ',$text));
    }

    public function parse(string $html,string $month): array
    {
        if (!preg_match('/^20\d\d-(0[1-9]|1[0-2])$/D',$month)) { throw new \InvalidArgumentException('INVALID_MONTH'); }
        if (strlen($html)>HinataSchedule::MAX || !mb_check_encoding($html,'UTF-8') || !preg_match('~</html\s*>~i',$html)) {
            throw new \UnexpectedValueException('HTML_INCOMPLETE');
        }
        $doc=HTMLDocument::createFromString($html,LIBXML_NOERROR,'UTF-8');
        $year=trim($doc->querySelector('.com-calendindinav .year')?->textContent??'');
        $num=trim($doc->querySelector('.com-calendindinav .month')?->textContent??'');
        if (!ctype_digit($num) || sprintf('%s-%02d',$year,(int)$num)!==$month) {
            throw new \UnexpectedValueException('MONTH_MISMATCH');
        }
        $url='https://sakurazaka46.com/s/s46/media/list?dy='.str_replace('-','',$month);
        $items=$warnings=[];
        // The list is partial and repeats detail modals. A show can recur with the same ID.
        foreach ($doc->querySelectorAll('.module-modal.js-schedule-detail') as $modal) {
            $type=$this->clean($modal->querySelector('p.type')?->textContent??'');
            if ($type==='') { $warnings[]='MISSING_CATEGORY'; continue; }
            if ($type!=='テレビ') { continue; }
            $date=$this->clean($modal->querySelector('p.date')?->textContent??'');
            $title=$this->clean($modal->querySelector('h2.title')?->textContent??'');
            if (!preg_match('/(?:^|\s)count_(\d{1,18})_(\d{2})(?:\s|$)/',$modal->className,$id)
                || !preg_match('/^(\d{4})\.(\d\d)\.(\d\d)\s+(\d{1,2}):([0-5]\d)\s*[～〜~\-](?:\s*\d{1,2}:[0-5]\d)?$/uD',$date,$m)
                || !$title || strlen($title)>4096 || (int)$m[4]>47 || $id[2]!==$m[3]
                || !checkdate((int)$m[2],(int)$m[3],(int)$m[1]) || $m[1].'-'.$m[2]!==$month) {
                throw new \UnexpectedValueException('INVALID_TV_DETAIL');
            }
            $day=$month.'-'.$m[3];
            $time=sprintf('%02d:%s',(int)$m[4],$m[5]);
            $key='sakura_'.$id[1].'_'.str_replace('-','',$day);
            $raw=['raw_program_text'=>$title,'raw_schedule_text'=>$day.' '.$time];
            $slots=[];
            $groupOnly=false;
            foreach ($modal->querySelectorAll('.members li') as $li) {
                $a=$li->querySelector('a');
                $name=$this->clean($a?->textContent??'');
                $href=$a?->getAttribute('href')??'';
                if ($name==='櫻坂46' && preg_match('~^/s/s46/artist/kanji(?:\?|$)~',$href)) {
                    $groupOnly=true;
                    continue;
                }
                if (!$name || !preg_match('~^/s/s46/artist/(\d{1,18})(?:\?|$)~',$href,$person)) {
                    $warnings[]='UNKNOWN_ARTIST';
                    continue;
                }
                $slot='artist_'.$person[1];
                if (isset($slots[$slot]) && $slots[$slot]['raw_member_text']!==$name) {
                    throw new \UnexpectedValueException('CONFLICTING_ARTIST');
                }
                $slots[$slot]=$raw+['raw_member_text'=>$name];
            }
            ksort($slots,SORT_STRING);
            $entry=['id'=>$key,'url'=>$url.'#count_'.$id[1].'_'.$id[2],
                'text'=>'テレビ '.$date.' '.$title,'listing_day'=>$day,
                'scheduled_utc'=>BroadcastDateTime::formatUtc(BroadcastDateTime::fromJstBroadcast($day,$time)),
                'group_credited'=>$groupOnly,'slots'=>$slots?:['listing'=>$raw]];
            if (isset($items[$key]) && $items[$key]!==$entry) { throw new \UnexpectedValueException('CONFLICTING_LISTING'); }
            $items[$key]=$entry;
        }
        if (!$items) { throw new \UnexpectedValueException('MONTH_OR_TV_UNVERIFIED'); }
        foreach ($doc->querySelectorAll('#schedule_area li') as $li) {
            if ($this->clean($li->querySelector('p.type')?->textContent??'')!=='テレビ') { continue; }
            $ref=$li->querySelector('a.js-schedule-detail-modal')?->getAttribute('href')??'';
            if (!in_array($url.$ref,array_column($items,'url'),true)) { $warnings[]='DETAIL_MISSING'; }
        }
        return ['source'=>self::SOURCE,'url'=>$url,'month'=>$month,
            'listing_days'=>count(array_unique(array_column($items,'listing_day'))),
            'warnings'=>array_count_values($warnings),'items'=>array_values($items)];
    }
}
