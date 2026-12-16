<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\Media\SourceDefinitionPolicy as Policy;
use PHPUnit\Framework\TestCase;

final class SakamichiSourceDefinitionPolicyTest extends TestCase
{
    public function test_https_exact_host_type_and_collector_allowlists(): void
    {
        $profile = ['source_type'=>'group_official','hosts'=>['schedule.example.org'],
            'collectors'=>['App\\Collectors\\ExampleCollector']];
        foreach (['https://schedule.example.org','https://SCHEDULE.EXAMPLE.ORG/schedule/2027','https://schedule.example.org/a-b_1'] as $url) {
            self::assertTrue(Policy::allowsUrl($url, 'group_official', $profile), $url);
        }
        foreach (['http://schedule.example.org','https://schedule.example.org.evil.example',
            'https://evil.schedule.example.org','https://schedule.example.org@evil.example',
            'https://evil.example@schedule.example.org','https://schedule.example.org:443',
            'https://schedule.example.org./','https://schedule.example.org?token=x',
            'https://schedule.example.org/#fragment','https://schedule.example.org/%2e%2e/a',
            'https://schedule.example.org/../a','https://schedule.example.org\\@evil.example',
            'https://127.0.0.1','https://[::1]','https://localhost','file:///etc/passwd',
            "https://schedule.example.org/\n",'//schedule.example.org'] as $url) {
            self::assertFalse(Policy::allowsUrl($url, 'group_official', $profile), $url);
        }
        self::assertFalse(Policy::allowsUrl('https://127.0.0.1', 'group_official', array_replace($profile,['hosts'=>['127.0.0.1']])));
        self::assertFalse(Policy::allowsUrl('https://schedule.example.org', 'manual', $profile));
        self::assertFalse(Policy::allowsUrl('https://schedule.example.org', 'group_official', []));
        self::assertTrue(Policy::allowsCollector('App\\Collectors\\ExampleCollector', 'group_official', $profile));
        self::assertFalse(Policy::allowsCollector('App\\Collectors\\ExampleCollector', 'manual', $profile));
        self::assertFalse(Policy::allowsCollector('App\\Collectors\\Unknown', 'group_official', $profile));
        self::assertFalse(Policy::allowsCollector('Illuminate\\Support\\Facades\\Http', 'group_official', array_replace($profile,['collectors'=>['Illuminate\\Support\\Facades\\Http']])));
        self::assertFalse(Policy::allowsCollector('App\\Collectors\\ExampleCollector', 'group_official', []));
    }

    public function test_only_bounded_integer_settings_are_accepted(): void
    {
        foreach ([[],['timeout_seconds'=>1],['timeout_seconds'=>60,'min_interval_seconds'=>3600,'max_days_per_run'=>31],['min_interval_seconds'=>1,'max_days_per_run'=>1]] as $settings) {
            self::assertTrue(Policy::validSettings($settings));
        }
        foreach ([['timeout_seconds'=>0],['timeout_seconds'=>61],['timeout_seconds'=>'10'],
            ['timeout_seconds'=>1.5],['timeout_seconds'=>true],['timeout_seconds'=>null],
            ['min_interval_seconds'=>3601],['max_days_per_run'=>32],['max_days_per_run'=>0],
            ['token'=>'secret'],['headers'=>['Authorization'=>'x']],['url'=>'https://example.org'],[1,2]] as $settings) {
            self::assertFalse(Policy::validSettings($settings));
        }
    }
}
