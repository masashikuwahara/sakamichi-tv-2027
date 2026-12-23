<?php

declare(strict_types=1);

namespace App\Services\Media;

use App\Support\BroadcastDateTime;
use Dom\HTMLDocument;

final class NogiSchedule
{
    public const SOURCE='nogi_official_schedule';

    // Browser-rendered list outerHTML or a whole document. Never run the page's scripts.
    public static function document(string $html): string
    {
        $html=trim(preg_replace('/^\xEF\xBB\xBF/','',$html));
        if (!$html || strlen($html)>HinataSchedule::MAX || !mb_check_encoding($html,'UTF-8')) {
            throw new \UnexpectedValueException('INVALID_HTML');
        }
        if (preg_match('~</html>$~iD',$html)) { return $html; }
        if (!preg_match('~^<div\b[^>]*\bjs-apischedule-list\b[^>]*>~i',$html)
            || !preg_match('~</div>$~iD',$html)
            || preg_match_all('~<div\b~i',$html)!==preg_match_all('~</div\s*>~i',$html)) {
            throw new \UnexpectedValueException('INCOMPLETE_LIST');
        }
        return '<html><body>'.$html.'</body></html>';
    }

    private function field(\Dom\Element $el,string $selector): string
    {
        return trim(preg_replace('/[\x00-\x20]+/u',' ',$el->querySelector($selector)?->textContent??''));
    }

    public function parse(string $html,string $month): array
    {
        if (!preg_match('/^20\d\d-(0[1-9]|1[0-2])$/D',$month)) { throw new \InvalidArgumentException('INVALID_MONTH'); }
        $doc=HTMLDocument::createFromString(self::document($html),LIBXML_NOERROR,'UTF-8');
        $lists=$doc->querySelectorAll('.js-apischedule-list');
        if (count($lists)!==1) { throw new \UnexpectedValueException('LIST_UNVERIFIED'); }
        $items=[];
        $tv=0;
        $ym=str_replace('-','',$month);
        foreach ($lists[0]->querySelectorAll('.sc--day') as $section) {
            $dd=$this->field($section,'.sc--day__d');
            $date=$month.'-'.$dd;
            if (!preg_match('/^\d{2}$/D',$dd) || !checkdate((int)substr($month,5),(int)$dd,(int)$month)
                || $this->field($section,'.sc--day__w')!==(new \DateTimeImmutable($date))->format('D')) {
                throw new \UnexpectedValueException('DATE_MISMATCH');
            }
            foreach ($section->querySelectorAll('.m--scone') as $card) {
                $cat=$this->field($card,'.m--scone__cat__name');
                if (!$cat || ($cat==='テレビ')!==($card->querySelector('.m--scone__cat.tv')!==null)) {
                    throw new \UnexpectedValueException('CATEGORY_MISMATCH');
                }
                if ($cat!=='テレビ') { continue; }
                $tv++;
                $href=$card->querySelector('a.m--scone__a')?->getAttribute('href')??'';
                if (!preg_match('~^(?:https://www\.nogizaka46\.com)?/s/n46/media/detail/(\d{1,18})\?([^#\s]+)$~D',$href,$id)) {
                    throw new \UnexpectedValueException('INVALID_DETAIL');
                }
                foreach (['wd00'=>substr($month,0,4),'wd01'=>substr($month,5),'wd02'=>$dd,'pri1'=>$ym] as $key=>$value) {
                    if (preg_match_all('/(?:^|&)'.$key.'=([^&]*)/',$id[2],$matches)!==1 || $matches[1][0]!==$value) {
                        throw new \UnexpectedValueException('LINK_DATE_MISMATCH');
                    }
                }
                $time=$this->field($card,'.m--scone__start');
                $title=$this->field($card,'.m--scone__ttl');
                if (!$title || strlen($title)>4096 || $time!==$this->field($card,'.m--scone__st')
                    || !preg_match('/^((?:[0-3]\d|4[0-7]):[0-5]\d)[〜～](?:(?:[0-3]\d|4[0-7]):[0-5]\d)?$/uD',$time,$m)) {
                    throw new \UnexpectedValueException('INVALID_LISTING');
                }
                $raw=['raw_program_text'=>$title,'raw_schedule_text'=>$date.' '.$m[1]];
                // Preserve suffix as unverified text. Do not turn a generation or role into a member.
                $suffix=null;
                if (preg_match('/^(.+?[「『].*[」』])(.+)$/uD',$title,$parts)
                    && !preg_match('/[」』]$/uD',$title)) {
                    $raw['raw_program_text']=$parts[1];
                    $suffix=trim($parts[2]);
                    $people=trim(preg_replace('/^出演[：:]/u','',preg_split('/[　 ]*※/u',$suffix,2)[0]));
                    if (preg_match('/^[\p{Han}\p{Hiragana}\p{Katakana}々ー]+(?:、[\p{Han}\p{Hiragana}\p{Katakana}々ー]+)*$/uD',$people)) {
                        $raw['raw_member_text']=$people;
                    }
                }
                $key='nogi_'.$id[1].'_'.$ym.$dd;
                $entry=['id'=>$key,'url'=>'https://www.nogizaka46.com/s/n46/media/detail/'.$id[1],
                    'text'=>'テレビ '.$time.' '.$title,'listing_day'=>$date,'time_text'=>$time,'credit_text'=>$suffix,
                    'scheduled_utc'=>BroadcastDateTime::formatUtc(BroadcastDateTime::fromJstBroadcast($date,$m[1])),
                    'slots'=>['listing'=>$raw]];
                if (isset($items[$key]) && $items[$key]!==$entry) { throw new \UnexpectedValueException('CONFLICTING_LISTING'); }
                $items[$key]=$entry;
            }
        }
        if (!$items) { throw new \UnexpectedValueException('RENDER_REQUIRED'); }
        if ($tv!==count($lists[0]->querySelectorAll('.m--scone__cat.tv'))) { throw new \UnexpectedValueException('UNBOUND_TV'); }
        return ['source'=>self::SOURCE,'url'=>'https://www.nogizaka46.com/s/n46/media/list?dy='.$ym,
            'month'=>$month,'listing_days'=>count(array_unique(array_column($items,'listing_day'))),
            'warnings'=>[],'items'=>array_values($items)];
    }
}
