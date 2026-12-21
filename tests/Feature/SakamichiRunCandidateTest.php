<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\{AppearanceCandidate,SourceDefinition};
use App\Services\Media\OfflineCollectionService;
use Illuminate\Support\Facades\{DB,Http};
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Tests\TestCase;

final class SakamichiRunCandidateTest extends TestCase
{
    private const DAY='2027-01-01';

    private function isolated(callable $test): void
    {
        self::assertTrue(app()->environment('testing'));
        self::assertSame('mysql',DB::connection()->getDriverName());
        self::assertSame('sakamichi_tv_2027_test',DB::selectOne('SELECT DATABASE() AS db')->db);
        self::assertSame('+00:00',DB::selectOne('SELECT @@session.time_zone AS tz')->tz);
        self::assertSame(1,(int)DB::selectOne('SELECT @@foreign_key_checks AS enabled')->enabled);
        self::assertSame(0,DB::transactionLevel());
        $this->withoutVite();
        config(["session.driver"=>"array","cache.default"=>"array"]);
        Http::preventStrayRequests();
        Http::fake();
        DB::beginTransaction();
        try {
            $this->travelTo(new \DateTimeImmutable("2027-01-04 15:00:00 UTC"));
            $s=SourceDefinition::create(['code'=>'fixture_'.bin2hex(random_bytes(6)),'source_type'=>'other']);
            $test(new OfflineCollectionService(),$s);
            self::assertFalse($s->refresh()->enabled);
            Http::assertNothingSent();
        } finally { $this->travelBack(); DB::rollBack(); }
        self::assertSame(0,DB::transactionLevel());
    }

    private function item(string $text='A'): array
    {
        return ['id'=>'article1','url'=>'https://example.invalid/show','text'=>$text,
            'slots'=>['guest1'=>['raw_member_text'=>'架空出演者','raw_program_text'=>'架空番組','raw_schedule_text'=>$text]]];
    }

    public function test_changed_cast_and_return_are_scoped_to_the_saved_version(): void
    {
        $this->isolated(function($service,$source) {
            $a=$this->item('A');
            $b=$this->item('B');
            $b['slots']=['guest2'=>['raw_member_text'=>'別の架空出演者']];
            $runs=[];
            foreach ([$a,$b,$a] as $item) {
                $runs[]=$service->replay($source->code,self::DAY,'complete',[$item])['run_id'];
            }
            $ids=AppearanceCandidate::whereIn('source_record_id',$source->sourceRecords()->select('id'))
                ->orderBy('id')->pluck('id')->all();
            self::assertCount(2,$ids);
            foreach ($runs as $index=>$run) {
                $id=$ids[$index%2];
                $link=route('media.candidates.show',$id);
                $this->get('/collection-runs/'.$run)->assertOk()->assertSee('第'.($index+1).'版')
                    ->assertSee('href="'.$link.'"',false)->assertDontSee('候補 #'.$ids[1-$index%2]);
                $this->get($link)->assertOk()->assertSee('第3版');
            }
        });
    }

    public function test_empty_version_and_unchanged_replay_do_not_borrow_links(): void
    {
        $this->isolated(function($service,$source) {
            $item=$this->item();
            $service->replay($source->code,self::DAY,'complete',[$item]);
            $same=$service->replay($source->code,self::DAY,'complete',[$item]);
            $this->get('/collection-runs/'.$same['run_id'])->assertOk()
                ->assertSee('この実行に紐づく新版はありません')->assertDontSee('候補 #');
            $item['slots']=[];
            $empty=$service->replay($source->code,self::DAY,'complete',[$item]);
            $this->get('/collection-runs/'.$empty['run_id'])->assertOk()->assertSee('紐づけなし')->assertDontSee('候補 #');
        });
    }
}
