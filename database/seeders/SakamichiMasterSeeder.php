<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class SakamichiMasterSeeder extends Seeder
{
    public function run(): void
    {
        $rules = [
            'timezone' => 'Asia/Tokyo',
            'start_jst' => '2027-01-01T00:00:00+09:00',
            'media' => ['terrestrial', 'bs', 'cs'],
            'quality' => ['confirmed', 'provisional'],
            'exclude_group_crown' => true,
            'exclude_target_member_crown' => true,
            'active_membership_at_first_air' => true,
            'count_unit' => 'episode_member',
            'reruns' => 'exclude_same_content',
            'group_singing' => 'separate_episode_group',
            'drama' => 'episode_appearance_only',
            'appearance_types' => ['regular', 'guest', 'pending_type'],
            'rank_method' => 'competition',
        ];
        // Ordered, compact UTF-8 JSON is the canonical seed representation.
        $json = json_encode($rules, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $hash = hash('sha256', $json);
        DB::transaction(function () use ($json, $hash) {
            $now = now('UTC')->format('Y-m-d H:i:s.u');
            foreach (['nogi'=>'乃木坂46', 'sakura'=>'櫻坂46', 'hinata'=>'日向坂46', 'aoba'=>'青葉坂46'] as $code=>$name) {
                if (!DB::table('groups')->where('code', $code)->exists()) {
                    DB::table('groups')->insert(['code'=>$code, 'name'=>$name, 'created_at'=>$now, 'updated_at'=>$now]);
                }
            }
            foreach (['nogi','sakura','hinata','aoba'] as $code) {
                $key = $code.'_official_schedule';
                if (!DB::table('source_definitions')->where('code', $key)->exists()) {
                    DB::table('source_definitions')->insert(['code'=>$key, 'source_type'=>'group_official', 'enabled'=>0, 'notes'=>'実装・利用条件確認後にURLとCollectorを設定する。', 'created_at'=>$now, 'updated_at'=>$now]);
                }
            }
            $existing = DB::table('rule_versions')->where('code','2027-v1')->lockForUpdate()->first();
            if ($existing && $existing->definition_hash !== $hash) {
                throw new RuntimeException('Existing 2027-v1 differs. Do not overwrite; create a new rule version.');
            }
            if (!$existing) {
                DB::table('rule_versions')->insert(['code'=>'2027-v1', 'definition_json'=>$json, 'definition_hash'=>$hash, 'locked_at'=>$now, 'description'=>'要件定義 Ver.1.0 確定ルール', 'created_at'=>$now, 'updated_at'=>$now]);
            }
        });
    }
}
