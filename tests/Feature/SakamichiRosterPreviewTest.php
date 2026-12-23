<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Member;
use App\Services\Media\MemberAliasService;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class SakamichiRosterPreviewTest extends TestCase
{
    private const HEADER="\xEF\xBB\xBFgroup_code,source_id,name,furigana,generation,joined_at,left_at,is_graduated\r\n";

    private function preview(string $csv, int $code, string $message): void
    {
        $file=tempnam(sys_get_temp_dir(),'sktv');
        try {
            file_put_contents($file,$csv);
            $this->artisan('sktv:roster-preview',['csv'=>$file])->expectsOutputToContain($message)->assertExitCode($code)->execute();
        } finally { unlink($file); }
    }

    public function test_read_only_matching_and_holds(): void
    {
        self::assertTrue(app()->environment('testing'));
        self::assertSame('sakamichi_tv_2027_test', DB::selectOne('SELECT DATABASE() AS db')->db);
        DB::beginTransaction();
        try {
            $name='架空'.bin2hex(random_bytes(4));
            $member=(new MemberAliasService())->createMember(['canonical_name'=>$name,'name_kana'=>null,'notes'=>null,'reason'=>'検証']);
            $before=Member::count();
            $csv=self::HEADER."nogi,1,$name,,1,2022-01-01,,0\nsakura,1,試験 花子,,2,2022-01-01,,0\nhinata,1,試験花子,,2,2022-01-01,,0\nnogi,2,試験日付,,1,2023-02-29,,0\nnogi,3,試験卒業,,1,2023-01-01,,1\nhinata,2,別人$name,,1,2024-02-29,NULL,0\n";
            $this->preview($csv,0,'既存候補ID='.$member->id);
            $this->preview($csv,0,'入力 6 件 / 保留 5 件 / 根拠確認待ち 1 件 / DB保存なし');
            self::assertSame($before,Member::count());
        } finally { DB::rollBack(); }
    }

    public function test_invalid_source_or_duplicate_aborts(): void
    {
        $row="nogi,1,架空,,1,NULL,NULL,0\n";
        $this->preview(self::HEADER.$row.$row,2,'ID重複');
        $this->preview(self::HEADER.str_replace('nogi','aoba',$row),2,'グループ');
        $this->preview($row,2,'ヘッダー');
    }
}
