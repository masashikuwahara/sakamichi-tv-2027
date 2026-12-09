<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Broadcast;
use App\Models\Channel;
use App\Models\Episode;
use App\Models\Program;
use App\Models\ReviewAction;
use App\Services\Media\ChannelService;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class SakamichiChannelWebTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['session.driver'=>'array', 'cache.default'=>'array']);
        $this->withoutVite();
    }

    private function inTestDb(callable $test): void
    {
        self::assertTrue(app()->environment('testing'));
        self::assertSame('mysql', config('database.default'));
        self::assertSame('sakamichi_tv_2027_test', DB::selectOne('SELECT DATABASE() AS db')->db);
        self::assertSame('UTC', config('app.timezone'));
        self::assertSame('UTC', date_default_timezone_get());
        self::assertSame('+00:00', DB::selectOne('SELECT @@session.time_zone AS tz')->tz);
        self::assertSame(1, (int) DB::selectOne('SELECT @@session.foreign_key_checks AS enabled')->enabled);
        self::assertSame(0, DB::transactionLevel());
        DB::beginTransaction();
        try { $test(); } finally { DB::rollBack(); }
        self::assertSame(0, DB::transactionLevel());
    }

    private function input(array $overrides = []): array
    {
        return array_replace(['code'=>'web_'.bin2hex(random_bytes(8)), 'name'=>'検証放送局', 'broadcast_type'=>'terrestrial', 'region'=>'関東', 'network_key'=>'web_network', 'reason'=>'Web登録検証'], $overrides);
    }

    private function createChannel(array $overrides = []): Channel
    {
        return app(ChannelService::class)->createChannel($this->input($overrides));
    }

    private function editInput(Channel $c, array $overrides = []): array
    {
        return array_replace(['name'=>$c->name,'broadcast_type'=>$c->broadcast_type->value,'region'=>$c->region,'network_key'=>$c->network_key,'reason'=>'Web訂正検証','expected_updated_at'=>app(ChannelService::class)->version($c)], $overrides);
    }

    private function url(string $path = ''): string { return 'http://localhost/channels'.$path; }
    private function path(Channel $c): string { return $this->url('/'.$c->id); }
    private function audit(Channel $c): ReviewAction
    {
        return ReviewAction::query()->where('target_type','channels')->where('target_id',$c->id)->latest('id')->firstOrFail();
    }

    private function broadcast(Channel $c): Broadcast
    {
        $p = Program::create(['canonical_name'=>'放送局Web検証番組']);
        $ep = Episode::create(['program_id'=>$p->id, 'logical_episode_key'=>hash('sha256',random_bytes(16))]);
        return Broadcast::create(['episode_id'=>$ep->id,'channel_id'=>$c->id,'broadcast_key'=>hash('sha256',random_bytes(16)),'air_status'=>'scheduled'])->refresh();
    }

    public function test_lists_search_filters_counts_pagination_and_forms_render(): void
    {
        $this->inTestDb(function (): void {
            $suffix = bin2hex(random_bytes(5));
            $a = $this->createChannel(['name'=>'地上波'.$suffix, 'network_key'=>'net_'.$suffix, 'region'=>'地域'.$suffix]);
            $b = $this->createChannel(['name'=>'BS局'.$suffix, 'broadcast_type'=>'bs']);
            $c = $this->createChannel(['name'=>'CS局'.$suffix, 'broadcast_type'=>'cs']);
            $this->broadcast($a);
            $this->get($this->url('?q='.$suffix))->assertOk()->assertSee($a->name)->assertSee($b->name)->assertSee($c->name)->assertSee('検索結果：3件')->assertSee('放送実績参照件数');
            $this->get($this->url('?q='.$suffix.'&broadcast_type=bs'))->assertOk()->assertSee($b->name)->assertDontSee($a->name)->assertDontSee($c->name)->assertViewHas('counts', fn ($counts)=>$counts['bs']===Channel::where('broadcast_type','bs')->count());
            foreach ([$a->code, $a->network_key, $a->region] as $q) {
                $this->get($this->url('?'.http_build_query(['q'=>$q])))->assertOk()->assertSee($a->name)->assertDontSee($b->name);
            }
            $this->get($this->url('?q='.urlencode('%'.$suffix)))->assertOk()->assertSee('該当する放送局はありません。');
            $this->get($this->url('?q=&broadcast_type=&sort=&per_page='))->assertOk();
            $this->get($this->path($a))->assertOk()->assertSee($a->name)->assertSee('放送実績から参照されているため、放送区分は変更できません。')->assertViewHas('channel', fn ($row)=>(int) $row->broadcasts_count===1);
            $this->get($this->url('/create'))->assertOk()->assertSee('放送局新規登録')->assertSee('name="_token"',false);
            $this->get($this->path($b).'/edit')->assertOk()->assertSee('name="_method" value="PATCH"',false)->assertSee($b->getRawOriginal('updated_at'))->assertSee('変更不可');
            // A separate unique search scope proves page size, ordering and filter propagation.
            $tag = 'p_'.bin2hex(random_bytes(5));
            for ($i=0; $i<21; $i++) { $this->createChannel(['code'=>$tag.'_'.sprintf('%02d',$i),'name'=>'頁'.$tag,'broadcast_type'=>'cs']); }
            $r = $this->get($this->url('?'.http_build_query(['q'=>$tag,'broadcast_type'=>'cs','sort'=>'code','per_page'=>20])))->assertOk();
            $pages = $r->viewData('channels');
            self::assertSame(21,$pages->total()); self::assertCount(20,$pages->items()); self::assertSame($tag.'_00',$pages->items()[0]->code);
            parse_str(parse_url($pages->nextPageUrl(),PHP_URL_QUERY),$next);
            self::assertEquals(['q'=>$tag,'broadcast_type'=>'cs','sort'=>'code','per_page'=>'20','page'=>'2'],$next);
            $this->get($this->url('?'.http_build_query($next)))->assertOk()->assertViewHas('channels', fn ($page)=>$page->count()===1 && $page->items()[0]->code===$tag.'_20');
        });
    }

    public function test_create_redirects_nullable_values_and_audit_and_escapes(): void
    {
        $this->inTestDb(function (): void {
            $input = $this->input(['name'=>'<script>channel</script>','region'=>'','network_key'=>'','broadcast_type'=>'bs']);
            $count = ReviewAction::count();
            $response = $this->post($this->url(),$input);
            $row = Channel::where('code',$input['code'])->firstOrFail();
            $response->assertRedirect(route('media.channels.show',$row))->assertSessionHas('status');
            self::assertNull($row->region); self::assertNull($row->network_key);
            self::assertSame('bs',$row->broadcast_type->value); self::assertSame($count+1,ReviewAction::count());
            $a = $this->audit($row); self::assertSame('create',$a->action); self::assertSame($input['reason'],$a->reason); self::assertSame('local_admin',$a->actor);
            $this->get($this->path($row))->assertOk()->assertSee($input['name'])->assertDontSee($input['name'],false);
        });
    }

    public function test_update_audit_microseconds_noop_and_stale_conflict(): void
    {
        $this->inTestDb(function (): void {
            $row = $this->createChannel();
            DB::table('channels')->where('id',$row->id)->update(['updated_at'=>'2099-01-01 00:00:00.123456']);
            $row->refresh(); $count = ReviewAction::count();
            $input = $this->editInput($row,['name'=>'訂正局','broadcast_type'=>'cs']);
            $this->post($this->path($row),$input+['_method'=>'PATCH'])->assertRedirect(route('media.channels.show',$row))->assertSessionHas('status');
            $fresh = $row->fresh(); self::assertSame('訂正局',$fresh->name); self::assertSame('cs',$fresh->broadcast_type->value); self::assertSame($row->code,$fresh->code);
            self::assertSame('2099-01-01 00:00:00.123457',$fresh->getRawOriginal('updated_at'));
            $audit = $this->audit($fresh); self::assertSame('update',$audit->action); self::assertSame($row->name,$audit->old_values['name']); self::assertSame('訂正局',$audit->new_values['name']);
            $this->patch($this->path($row),$this->editInput($fresh))->assertRedirect();
            self::assertSame($fresh->getRawOriginal(),$row->fresh()->getRawOriginal());
            $this->patch($this->path($row),$input)->assertStatus(409)->assertSee('最新情報で編集し直す')->assertSee(route('media.channels.edit',$row));
            self::assertSame($count+1,ReviewAction::count());
            self::assertSame($fresh->getRawOriginal(),$row->fresh()->getRawOriginal());
        });
    }

    public function test_validation_duplicate_and_old_token_are_safe(): void
    {
        $this->inTestDb(function (): void {
            $input = $this->input(); $row = $this->createChannel($input); $count = ReviewAction::count(); $rows = Channel::count();
            $this->from($this->url('/create'))->post($this->url(),$input)->assertRedirect($this->url('/create'))->assertSessionHasErrors('code');
            foreach (['code'=>'ＡＢＣ','broadcast_type'=>'streaming','name'=>str_repeat('局',151),'region'=>str_repeat('地',101),'network_key'=>'a b','reason'=>'','expected_updated_at'=>'fake'] as $field=>$bad) {
                $this->from($this->url('/create'))->post($this->url(),array_replace($this->input(),[$field=>$bad]))->assertSessionHasErrors($field);
            }
            $this->from($this->url('/create'))->post($this->url(),$this->input()+['actor'=>'other'])->assertSessionHasErrors('input');
            $edit = $this->editInput($row);
            $this->from($this->path($row).'/edit')->patch($this->path($row),$edit+['code'=>'other'])->assertSessionHasErrors('code');
            $this->from($this->path($row).'/edit')->patch($this->path($row),array_replace($edit,['name'=>'']))->assertSessionHasErrors('name');
            self::assertSame($count,ReviewAction::count()); self::assertSame($rows,Channel::count());
            $updated = app(ChannelService::class)->updateChannel($row->id,array_replace($edit,['name'=>'別操作更新']));
            $this->get($this->path($row).'/edit')->assertOk()->assertSee('name="expected_updated_at" value="'.$edit['expected_updated_at'].'"',false)->assertDontSee('name="expected_updated_at" value="'.$updated->getRawOriginal('updated_at').'"',false);
            $this->patch($this->path($row),array_replace($edit,['name'=>'上書き禁止']))->assertStatus(409);
            self::assertSame('別操作更新',$row->fresh()->name); self::assertSame($count+1,ReviewAction::count());
        });
    }

    public function test_referenced_channel_type_is_locked_in_form_and_service(): void
    {
        $this->inTestDb(function (): void {
            $row = $this->createChannel(); $b = $this->broadcast($row); $count = ReviewAction::count();
            $this->get($this->path($row).'/edit')->assertOk()->assertSee('放送実績から参照されているため変更不可')->assertSee('type="hidden" name="broadcast_type" value="terrestrial"',false)->assertDontSee('<select name="broadcast_type"',false);
            $edit = $this->editInput($row,['name'=>'名称訂正']);
            $this->from($this->path($row).'/edit')->patch($this->path($row),array_replace($edit,['broadcast_type'=>'bs']))->assertSessionHasErrors('broadcast_type');
            self::assertSame($count,ReviewAction::count()); self::assertSame($row->getRawOriginal(),$row->fresh()->getRawOriginal());
            $this->patch($this->path($row),$edit)->assertRedirect(route('media.channels.show',$row));
            self::assertSame('名称訂正',$row->fresh()->name); self::assertSame('terrestrial',$row->fresh()->broadcast_type->value);
            self::assertSame($b->getRawOriginal(),$b->fresh()->getRawOriginal()); self::assertSame($count+1,ReviewAction::count());
        });
    }

    public function test_invalid_filters_missing_rows_local_only_and_no_delete_routes(): void
    {
        $this->inTestDb(function (): void {
            $row = $this->createChannel(); $count = ReviewAction::count(); $rows = Channel::count();
            foreach (['q[]=x','broadcast_type=bad','sort=unsafe','per_page=21','page=0'] as $query) { $this->get($this->url('?'.$query))->assertStatus(422); }
            $missing = (int) Channel::max('id')+1;
            $this->get($this->url('/'.$missing))->assertNotFound();
            $this->get($this->url('/'.$missing.'/edit'))->assertNotFound();
            $this->patch($this->url('/'.$missing),$this->editInput($row))->assertNotFound();
            $this->get($this->url('/not_a_number'))->assertNotFound();
            $this->withServerVariables(['REMOTE_ADDR'=>'192.0.2.10'])->withHeaders(['X-Forwarded-For'=>'127.0.0.1'])->get($this->url())->assertForbidden();
            $this->post($this->url(),$this->input())->assertForbidden();
            $this->patch($this->path($row),$this->editInput($row))->assertForbidden();
            $this->withServerVariables(['REMOTE_ADDR'=>'127.0.0.1'])->get('http://example.invalid/channels')->assertForbidden();
            $this->delete($this->path($row))->assertStatus(405);
            self::assertSame($count,ReviewAction::count()); self::assertSame($rows,Channel::count());
        });
    }
}
