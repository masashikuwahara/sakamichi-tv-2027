<?php
namespace Tests\Fixtures;

use Illuminate\Support\Facades\DB;
use Database\Seeders\SakamichiMasterSeeder;

final class SakamichiTvFixture
{
    public static function insert(string $table, array $data): int
    {
        $now = '2027-01-10 00:00:00.000000';
        return DB::table($table)->insertGetId($data + ['created_at'=>$now, 'updated_at'=>$now]);
    }
    public static function create(): array
    {
        (new SakamichiMasterSeeder())->run();
        $g = DB::table('groups')->pluck('id','code');
        $ev = self::insert('evidence_items', ['url'=>'https://example.invalid/fixture','evidence_kind'=>'appearance','source_class'=>'program_official','observed_at'=>'2027-02-01 00:00:00','excerpt_or_note'=>'架空テスト専用']);
        $member = self::insert('members',['canonical_name'=>'テスト出演者A']);
        $member2 = self::insert('members',['canonical_name'=>'テスト出演者B']);
        $before = self::insert('member_memberships',['member_id'=>$member,'group_id'=>$g['aoba'],'started_at'=>'2026-11-01 00:00:00','ended_at'=>'2027-01-15 15:00:00','verification_status'=>'verified','evidence_item_id'=>$ev]);
        $after = self::insert('member_memberships',['member_id'=>$member,'group_id'=>$g['nogi'],'started_at'=>'2027-01-15 15:00:00','verification_status'=>'verified','evidence_item_id'=>$ev]);
        $other = self::insert('member_memberships',['member_id'=>$member2,'group_id'=>$g['sakura'],'started_at'=>'2026-11-01 00:00:00','verification_status'=>'verified','evidence_item_id'=>$ev]);
        $program = self::insert('programs',['canonical_name'=>'架空テスト外番組','default_genre'=>'variety','crown_review_status'=>'reviewed','crown_review_evidence_id'=>$ev]);
        $ch = self::insert('channels',['code'=>'fixture_terrestrial','name'=>'架空局','broadcast_type'=>'terrestrial']);
        $bs = self::insert('channels',['code'=>'fixture_bs','name'=>'架空BS局','broadcast_type'=>'bs']);
        $episode = static function (string $key,string $at,?string $genre=null) use ($program,$ev,$ch): int {
            $e = self::insert('episodes',['program_id'=>$program,'logical_episode_key'=>hash('sha256',$key),'first_tv_aired_at'=>$at,'first_tv_verification'=>'confirmed','first_tv_evidence_item_id'=>$ev,'genre_override'=>$genre]);
            $b = self::insert('broadcasts',['episode_id'=>$e,'channel_id'=>$ch,'broadcast_key'=>hash('sha256',$key.'-original'),'actual_start_at'=>$at,'air_status'=>'aired','broadcast_kind'=>'original']);
            self::insert('broadcast_evidence_links',['broadcast_id'=>$b,'evidence_item_id'=>$ev]);
            return $e;
        };
        // UTC 2026-12-31 15:30 = JST 2027-01-01 00:30.
        $e1 = $episode('boundary','2026-12-31 15:30:00');
        $e2 = $episode('after-transfer','2027-01-16 01:00:00','drama');
        $old = $episode('old','2026-12-20 02:00:00');
        $b = self::insert('broadcasts',['episode_id'=>$e1,'channel_id'=>$bs,'broadcast_key'=>hash('sha256','simulcast'),'actual_start_at'=>'2026-12-31 15:30:00','air_status'=>'aired','broadcast_kind'=>'simulcast']);
        self::insert('broadcast_evidence_links',['broadcast_id'=>$b,'evidence_item_id'=>$ev]);
        $b = self::insert('broadcasts',['episode_id'=>$old,'channel_id'=>$bs,'broadcast_key'=>hash('sha256','old-rerun'),'actual_start_at'=>'2027-01-03 02:00:00','air_status'=>'aired','broadcast_kind'=>'rerun']);
        self::insert('broadcast_evidence_links',['broadcast_id'=>$b,'evidence_item_id'=>$ev]);
        $appearance = static function (int $e,int $m,int $membership,string $type,string $quality,string $basis) use ($ev): int {
            $a=self::insert('appearances',['episode_id'=>$e,'member_id'=>$m,'member_membership_id'=>$membership,'appearance_type'=>$type,'verification_status'=>$quality,'content_basis'=>$basis,'approved_at'=>'2027-02-01 00:00:00']);
            self::insert('appearance_evidence_links',['appearance_id'=>$a,'evidence_item_id'=>$ev]);
            return $a;
        };
        $a1=$appearance($e1,$member,$before,'guest','confirmed','studio');
        $a2=$appearance($e2,$member,$after,'regular','provisional','drama_scene');
        $a3=$appearance($old,$member,$before,'guest','confirmed','studio');
        $a4=$appearance($e1,$member2,$other,'pending_type','confirmed','studio');
        $performance=self::insert('group_performances',['episode_id'=>$e1,'group_id'=>$g['aoba'],'verification_status'=>'confirmed','evidence_item_id'=>$ev]);
        foreach (['架空曲1','架空曲2','架空曲3'] as $i=>$song) {
            self::insert('group_performance_songs',['group_performance_id'=>$performance,'song_title'=>$song,'normalized_song_title'=>$song,'performance_order'=>$i+1]);
        }
        return compact('g','ev','member','member2','before','after','other','program','ch','bs','e1','e2','old','a1','a2','a3','a4','performance');
    }
}
