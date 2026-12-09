<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\BroadcastType;
use App\Models\Broadcast;
use App\Models\Channel;
use App\Models\Episode;
use App\Models\Program;
use App\Models\ReviewAction;
use App\Services\Media\ChannelService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Tests\TestCase;

final class SakamichiChannelServiceTest extends TestCase
{
    private function runInTestDb(callable $fn): void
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
        try {
            $fn(new ChannelService());
        } finally {
            DB::rollBack();
        }
        self::assertSame(0, DB::transactionLevel());
    }

    private function input(array $overrides = []): array
    {
        return array_replace([
            'code' => 'test_'.bin2hex(random_bytes(8)),
            'name' => '検証放送局', 'broadcast_type' => 'terrestrial',
            'region' => '関東', 'network_key' => 'test_network', 'reason' => '検証登録',
        ], $overrides);
    }

    private function edit(ChannelService $s, Channel $c, array $overrides = []): array
    {
        return array_replace([
            'name' => $c->name, 'broadcast_type' => $c->broadcast_type->value,
            'region' => $c->region, 'network_key' => $c->network_key,
            'reason' => '検証訂正', 'expected_updated_at' => $s->version($c),
        ], $overrides);
    }

    private function reject(callable $fn, string $field): void
    {
        try {
            $fn(); self::fail('Expected validation: '.$field);
        } catch (ValidationException $e) {
            self::assertArrayHasKey($field, $e->errors());
        }
    }

    private function audit(Channel $c): ReviewAction
    {
        return ReviewAction::query()->where('target_type', 'channels')->where('target_id', $c->id)->latest('id')->firstOrFail();
    }

    public function test_create_three_types_with_audit_and_nullable_fields(): void
    {
        $this->runInTestDb(function (ChannelService $s): void {
            $count = Channel::count(); $audits = ReviewAction::count();
            foreach (BroadcastType::cases() as $type) {
                $input = $this->input(['broadcast_type' => $type->value, 'name' => '　検証放送局　', 'region' => null, 'network_key' => null]);
                $c = $s->createChannel($input);
                self::assertSame($input['code'], $c->code);
                self::assertSame('検証放送局', $c->name);
                self::assertSame($type, $c->broadcast_type);
                self::assertNull($c->region); self::assertNull($c->network_key);
                self::assertMatchesRegularExpression('/\A\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}\.\d{6}\z/', $s->version($c));
                $a = $this->audit($c);
                self::assertSame('create', $a->action);
                self::assertSame('local_admin', $a->actor);
                self::assertSame('検証登録', $a->reason);
                self::assertNull($a->old_values);
                self::assertSame($type->value, $a->new_values['broadcast_type']);
                self::assertSame($input['code'], $a->new_values['code']);
            }
            self::assertSame($count + 3, Channel::count());
            self::assertSame($audits + 3, ReviewAction::count());
        });
    }

    public function test_duplicate_code_and_invalid_inputs_do_not_write(): void
    {
        $this->runInTestDb(function (ChannelService $s): void {
            $input = $this->input(); $c = $s->createChannel($input);
            $count = Channel::count(); $audits = ReviewAction::count();
            $this->reject(fn () => $s->createChannel($input), 'code');
            foreach ([
                ['code', 'ＡＢＣ'], ['code', 'a b'], ['code', str_repeat('x', 65)],
                ['name', '　'], ['name', str_repeat('局', 151)], ['broadcast_type', 'streaming'],
                ['region', str_repeat('地', 101)], ['network_key', str_repeat('x', 65)],
                ['network_key', 'a b'], ['reason', '　'], ['reason', str_repeat('理', 2001)],
                ['id', 99], ['updated_at', '2027-01-01'], ['actor', 'other'], ['expected_updated_at', 'fake'],
            ] as [$field, $value]) {
                $this->reject(fn () => $s->createChannel(array_replace($this->input(), [$field => $value])), $field);
            }
            $missing = $this->input(); unset($missing['region']);
            $this->reject(fn () => $s->createChannel($missing), 'region');
            $this->reject(fn () => $s->updateChannel($c->id, $this->edit($s, $c) + ['code' => 'new_code']), 'code');
            $this->reject(fn () => $s->updateChannel($c->id, $this->edit($s, $c, ['expected_updated_at' => 'bad'])), 'expected_updated_at');
            self::assertSame($count, Channel::count()); self::assertSame($audits, ReviewAction::count());
            self::assertSame($c->getRawOriginal(), $c->fresh()->getRawOriginal());
            // Names and network keys are not globally unique.
            $other = $s->createChannel($this->input());
            self::assertNotSame($c->id, $other->id);
            self::assertSame($c->name, $other->name);
            self::assertSame($c->network_key, $other->network_key);
        });
    }

    public function test_update_monotonic_version_audit_noop_and_stale_conflict(): void
    {
        $this->runInTestDb(function (ChannelService $s): void {
            $c = $s->createChannel($this->input());
            // Test-only fixture: future timestamp proves monotonicity independently of system clock.
            DB::table('channels')->where('id', $c->id)->update(['updated_at' => '2099-01-01 00:00:00.123456']);
            $c->refresh(); $old = $s->version($c); $audits = ReviewAction::count();
            $edit = $this->edit($s, $c, ['name' => '訂正局', 'broadcast_type' => 'bs', 'region' => '　', 'network_key' => 'JNN']);
            $updated = $s->updateChannel($c->id, $edit);
            self::assertSame($c->id, $updated->id); self::assertSame($c->code, $updated->code);
            self::assertSame('訂正局', $updated->name); self::assertSame(BroadcastType::BS, $updated->broadcast_type);
            self::assertNull($updated->region); self::assertSame('JNN', $updated->network_key);
            self::assertSame('2099-01-01 00:00:00.123457', $s->version($updated));
            $a = $this->audit($updated);
            self::assertSame('update', $a->action); self::assertSame('検証訂正', $a->reason);
            self::assertSame('terrestrial', $a->old_values['broadcast_type']); self::assertSame('bs', $a->new_values['broadcast_type']);
            self::assertSame($old, $a->old_values['updated_at']);
            self::assertSame($s->version($updated), $a->new_values['updated_at']);
            $noop = $s->updateChannel($updated->id, $this->edit($s, $updated));
            self::assertSame($s->version($updated), $s->version($noop));
            try {
                $s->updateChannel($updated->id, $edit); self::fail('Expected conflict');
            } catch (ConflictHttpException $e) { self::assertSame(409, $e->getStatusCode()); }
            try {
                $s->updateChannel((int) Channel::max('id') + 1, $edit); self::fail('Expected not found');
            } catch (ModelNotFoundException $e) { self::assertSame(Channel::class, $e->getModel()); }
            self::assertSame($audits + 1, ReviewAction::count());
            self::assertSame($updated->getRawOriginal(), $updated->fresh()->getRawOriginal());
        });
    }

    public function test_referenced_channel_type_is_protected_but_metadata_is_editable(): void
    {
        $this->runInTestDb(function (ChannelService $s): void {
            $c = $s->createChannel($this->input());
            $p = Program::create(['canonical_name' => '検証番組']);
            $ep = Episode::create(['program_id' => $p->id, 'logical_episode_key' => hash('sha256', random_bytes(16))]);
            $b = Broadcast::create(['episode_id' => $ep->id, 'channel_id' => $c->id,
                'broadcast_key' => hash('sha256', random_bytes(16)), 'air_status' => 'scheduled']);
            $b->refresh();
            $audits = ReviewAction::count();
            $this->reject(fn () => $s->updateChannel($c->id, $this->edit($s, $c, ['broadcast_type' => 'cs'])), 'broadcast_type');
            self::assertSame($audits, ReviewAction::count());
            self::assertSame($c->getRawOriginal(), $c->fresh()->getRawOriginal());
            $updated = $s->updateChannel($c->id, $this->edit($s, $c, ['name' => '局名訂正', 'region' => '全国']));
            self::assertSame('局名訂正', $updated->name);
            self::assertSame(BroadcastType::Terrestrial, $updated->broadcast_type);
            self::assertSame($c->id, $b->fresh()->channel_id);
            self::assertSame($b->getRawOriginal(), $b->fresh()->getRawOriginal());
            self::assertSame($audits + 1, ReviewAction::count());
        });
    }

    public function test_audit_failure_rolls_back_create_and_update(): void
    {
        $this->runInTestDb(function (ChannelService $s): void {
            $c = $s->createChannel($this->input()); $count = Channel::count(); $audits = ReviewAction::count();
            $dispatcher = ReviewAction::getEventDispatcher();
            ReviewAction::setEventDispatcher(clone $dispatcher);
            ReviewAction::creating(function (ReviewAction $a): void {
                if ($a->target_type === 'channels') { throw new RuntimeException('injected channel audit failure'); }
            });
            try {
                foreach ([fn () => $s->createChannel($this->input()), fn () => $s->updateChannel($c->id, $this->edit($s, $c, ['name' => '失敗検証']))] as $op) {
                    try { $op(); self::fail('Expected audit failure'); }
                    catch (RuntimeException $e) { self::assertSame('injected channel audit failure', $e->getMessage()); }
                    self::assertSame($count, Channel::count()); self::assertSame($audits, ReviewAction::count());
                    self::assertSame($c->getRawOriginal(), $c->fresh()->getRawOriginal());
                }
            } finally { ReviewAction::setEventDispatcher($dispatcher); }
        });
    }
}
