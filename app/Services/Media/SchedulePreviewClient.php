<?php

declare(strict_types=1);

namespace App\Services\Media;

use Illuminate\Support\Facades\DB;

class SchedulePreviewClient
{
    private const AGENT='SKTVSchedulePreview';

    public function fetch(string $month): string
    {
        return $this->fetchSource(HinataSchedule::SOURCE,$month);
    }

    public function fetchSource(string $code,string $month): string
    {
        if (!app()->environment('local') || !app()->runningInConsole() || DB::transactionLevel()!==0) {
            throw new \LogicException('LOCAL_CLI_ONLY');
        }
        $hinata=HinataSchedule::url($month);
        [$url,$key]=match ($code) {
            HinataSchedule::SOURCE=>[$hinata,'hinata'],
            SakuraSchedule::SOURCE=>['https://sakurazaka46.com/s/s46/media/list?ima=0000&dy='.str_replace('-','',$month),'sakura'],
            default=>throw new \LogicException('SAVED_HTML_ONLY'),
        };
        $base=explode('?',$url,2)[0];
        $profile=config('media_sources.profiles.'.$code);
        if (!is_array($profile) || ($profile['preview_url']??null)!==$base
            || !\App\Support\Media\SourceDefinitionPolicy::allowsUrl($base,'group_official',$profile)
            || !is_int($profile['preview_until']??null) || $profile['preview_until']<=time()
            || !is_int($profile['preview_interval']??null) || $profile['preview_interval']<43200) {
            throw new \LogicException('PREVIEW_NOT_APPROVED');
        }
        $robots='https://'.parse_url($base,PHP_URL_HOST).'/robots.txt';
        $file=storage_path('app/sktv-'.$key.'-preview.lock');
        $lock=fopen($file,'c+');
        if (!$lock || !flock($lock,LOCK_EX|LOCK_NB)) { throw new \RuntimeException('BUSY'); }
        try {
            $previous=trim(stream_get_contents($lock));
            if ($previous!=='' && (!ctype_digit($previous) || time()-(int)$previous<$profile['preview_interval'])) {
                throw new \RuntimeException('WAIT_FOR_INTERVAL');
            }
            $stamp=(string)time();
            if (!rewind($lock) || fwrite($lock,$stamp)!==strlen($stamp) || !fflush($lock)) {
                throw new \RuntimeException('LOCK_FAILED');
            }
            $this->checkRobots($this->request($robots,'text/plain'));
            sleep(2);
            if ($profile['preview_until']<=time()) { throw new \LogicException('PREVIEW_NOT_APPROVED'); }
            return $this->request($url,'text/html');
        } finally { fclose($lock); }
    }

    // Conservative subset: any applicable restriction, even for another path, stops the preview.
    public function checkRobots(string $body): void
    {
        $agents=[];
        $rules=false;
        $seen=false;
        foreach (preg_split('/\r\n?|\n/',ltrim($body,"\xEF\xBB\xBF")) as $line) {
            $line=trim(explode('#',$line,2)[0]);
            if ($line==='') { continue; }
            if (!str_contains($line,':')) { throw new \RuntimeException('ROBOTS_UNKNOWN'); }
            [$field,$value]=array_map('trim',explode(':',strtolower($line),2));
            if ($field==='user-agent') {
                if ($rules) { $agents=[]; $rules=false; }
                if ($value==='') { throw new \RuntimeException('ROBOTS_UNKNOWN'); }
                $seen=true;
                $agents[]=$value;
                continue;
            }
            if ($field==='sitemap') { continue; }
            if (!$agents || !in_array($field,['allow','disallow','crawl-delay'],true)) {
                throw new \RuntimeException('ROBOTS_UNKNOWN');
            }
            $rules=true;
            foreach ($agents as $agent) {
                if (($agent==='*' || str_contains(strtolower(self::AGENT),$agent))
                    && $field!=='allow' && $value!=='') { throw new \RuntimeException('ROBOTS_RESTRICTED'); }
            }
        }
        if (!$seen) { throw new \RuntimeException('ROBOTS_UNKNOWN'); }
    }

    protected function request(string $url,string $type): string
    {
        if (!app()->environment('local') || !app()->runningInConsole()) { throw new \LogicException('LOCAL_CLI_ONLY'); }
        $host=parse_url($url,PHP_URL_HOST);
        $ips=gethostbynamel($host);
        if (!$ips || !extension_loaded('curl')) { throw new \RuntimeException('DNS_OR_CURL'); }
        foreach ($ips as $ip) {
            if (!filter_var($ip,FILTER_VALIDATE_IP,FILTER_FLAG_IPV4|FILTER_FLAG_GLOBAL_RANGE)) {
                throw new \RuntimeException('DNS_REJECTED');
            }
        }
        $body='';
        $max=$type==='text/plain'?524288:HinataSchedule::MAX;
        $ch=curl_init($url);
        if (!$ch || !curl_setopt_array($ch,[
            CURLOPT_USERAGENT=>self::AGENT.'/1.0',CURLOPT_PROXY=>'',CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,
            CURLOPT_RESOLVE=>[$host.':443:'.$ips[0]],CURLOPT_IPRESOLVE=>CURL_IPRESOLVE_V4,
            CURLOPT_FOLLOWLOCATION=>false,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,
            CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>15,CURLOPT_WRITEFUNCTION=>
                static function($ch,string $part) use (&$body,$max): int {
                    if (strlen($body)+strlen($part)>$max) { return 0; }
                    $body.=$part;
                    return strlen($part);
                },
        ])) { throw new \RuntimeException('CURL_SETUP'); }
        $ok=curl_exec($ch);
        if ($ok && curl_getinfo($ch,CURLINFO_PRIMARY_IP)!==$ips[0]) { throw new \RuntimeException('IP_MISMATCH'); }
        return $this->validate($ok===true,(int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE),
            (string)curl_getinfo($ch,CURLINFO_CONTENT_TYPE),$body,$type);
    }

    public function validate(bool $success,int $code,string $mime,string $body,string $type): string
    {
        if ($code!==200) { throw new \RuntimeException('HTTP_'.$code); }
        if (!$success || $body==='' || strtolower(trim(explode(';',$mime)[0]))!==$type) {
            throw new \RuntimeException('TRANSFER_INCOMPLETE');
        }
        return $body;
    }
}
