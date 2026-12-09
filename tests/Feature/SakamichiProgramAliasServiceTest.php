<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\ProgramGenre;
use App\Models\Episode;
use App\Models\EvidenceItem;
use App\Models\Program;
use App\Models\ProgramAlias;
use App\Models\ReviewAction;
use App\Services\Media\ProgramAliasService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Tests\TestCase;

final class SakamichiProgramAliasServiceTest extends TestCase
{
    private function inTestTransaction(callable $test): void
    {
        self::assertTrue(app()->environment('testing'));
        self::assertSame('mysql', config('database.default'));
        self::assertSame('sakamichi_tv_2027_test', DB::selectOne('SELECT DATABASE() AS db')->db);
        self::assertSame('UTC', config('app.timezone'));
        self::assertSame('+00:00', DB::selectOne('SELECT @@session.time_zone AS tz')->tz);
        DB::beginTransaction();
        try {
            $test(new ProgramAliasService());
        } finally {
            DB::rollBack();
        }
    }

    private function programInput(string $genre = 'variety'): array
    {
        return ['canonical_name' => '番組検証'.bin2hex(random_bytes(8)), 'default_genre' => $genre,
            'notes' => null, 'reason' => '検証登録'];
    }

    private function aliasInput(int $version, string $name): array
    {
        return ['alias' => $name, 'reason' => '別名検証', 'expected_lock_version' => $version];
    }

    private function rejected(callable $fn, string $field): void
    {
        try {
            $fn();
            self::fail('Expected validation error: '.$field);
        } catch (ValidationException $e) {
            self::assertArrayHasKey($field, $e->errors());
        }
    }

    private function conflict(callable $fn): void
    {
        try {
            $fn();
            self::fail('Expected conflict');
        } catch (ConflictHttpException $e) {
            self::assertSame(409, $e->getStatusCode());
        }
    }

    public function test_program_create_update_genres_audit_and_noop(): void
    {
        $this->inTestTransaction(function (ProgramAliasService $s): void {
            $before = ReviewAction::count();
            foreach (ProgramGenre::cases() as $genre) {
                $p = $s->createProgram($this->programInput($genre->value));
                self::assertSame($genre, $p->default_genre);
                self::assertSame('pending', $p->crown_review_status->value);
                self::assertNull($p->crown_review_evidence_id);
                self::assertSame(1, $s->version($p));
            }
            $input = $this->programInput();
            $p = $s->createProgram($input);
            $audit = ReviewAction::where('target_type','programs')->where('target_id',$p->id)->latest('id')->firstOrFail();
            self::assertSame('create', $audit->action);
            self::assertNull($audit->old_values);
            self::assertSame('pending', $audit->new_values['crown_review_status']);
            $edit = array_replace($input, ['notes'=>'訂正','default_genre'=>'talk','reason'=>'修正','expected_lock_version'=>1]);
            $u = $s->updateProgram($p->id, $edit);
            self::assertSame(2, $u->lock_version);
            self::assertSame('talk', $u->default_genre->value);
            self::assertSame('訂正', $u->notes);
            $audit = ReviewAction::where('target_type','programs')->where('target_id',$p->id)->latest('id')->firstOrFail();
            self::assertSame('update', $audit->action);
            self::assertSame('local_admin', $audit->actor);
            self::assertSame('修正', $audit->reason);
            self::assertSame('variety', $audit->old_values['default_genre']);
            self::assertSame('talk', $audit->new_values['default_genre']);
            $this->conflict(fn() => $s->updateProgram($p->id, $edit));
            self::assertSame(2, $s->updateProgram($p->id, array_replace($edit, ['expected_lock_version'=>2]))->lock_version);
            self::assertSame($before + count(ProgramGenre::cases()) + 2, ReviewAction::count());
        });
    }

    public function test_same_names_and_cross_program_aliases_remain_separate_candidates(): void
    {
        $this->inTestTransaction(function (ProgramAliasService $s): void {
            $input = $this->programInput();
            $a = $s->createProgram($input); $b = $s->createProgram($input);
            self::assertNotSame($a->id, $b->id);
            self::assertSame([$a->id, $b->id], $s->candidateProgramIds($input['canonical_name']));
            $name = 'ＡＢ　ＳＰ'.bin2hex(random_bytes(8));
            $s->createAlias($a->id, $this->aliasInput(1, $name));
            $s->createAlias($b->id, $this->aliasInput(1, $name));
            self::assertSame([$a->id, $b->id], $s->candidateProgramIds($name));
            self::assertSame([], $s->candidateProgramIds('未登録'.bin2hex(random_bytes(8))));
            $s->createAlias($a->id, $this->aliasInput(2, $input['canonical_name']));
            self::assertSame([$a->id, $b->id], $s->candidateProgramIds($input['canonical_name']));
        });
    }

    public function test_alias_normalization_unique_scope_parent_revision_and_stale_edit(): void
    {
        $this->inTestTransaction(function (ProgramAliasService $s): void {
            $p = $s->createProgram($this->programInput());
            $before = ReviewAction::count();
            $a = $s->createAlias($p->id, $this->aliasInput(1, ' ＡＢ　ﾊﾟ！ '));
            self::assertSame('ＡＢ　ﾊﾟ！', $a->alias);
            self::assertSame('abパ!', $a->normalized_alias);
            self::assertSame(2, $p->fresh()->lock_version);
            $this->rejected(fn() => $s->createAlias($p->id, $this->aliasInput(2,'abパ!')), 'alias');
            $this->conflict(fn() => $s->updateAlias($p->id,$a->id,$this->aliasInput(1,'別名')));
            $a = $s->updateAlias($p->id,$a->id,$this->aliasInput(2,'別名'));
            self::assertSame('別名',$a->normalized_alias);
            self::assertSame(3,$p->fresh()->lock_version);
            $s->updateAlias($p->id,$a->id,$this->aliasInput(3,'別名'));
            self::assertSame(3,$p->fresh()->lock_version);
            self::assertSame($before+4,ReviewAction::count());
            $s->createAlias($p->id,$this->aliasInput(3,'café'));
            // utf8mb4_unicode_ci compares these keys equal, despite binary inequality.
            $this->rejected(fn() => $s->createAlias($p->id,$this->aliasInput(4,'cafe')), 'alias');
        });
    }

    public function test_invalid_fields_and_other_program_alias_are_rejected(): void
    {
        $this->inTestTransaction(function (ProgramAliasService $s): void {
            $input=$this->programInput(); $p=$s->createProgram($input); $q=$s->createProgram($input);
            $a=$s->createAlias($p->id,$this->aliasInput(1,'別名'));
            $before=ReviewAction::count();
            foreach (['crown_review_status'=>'reviewed','crown_review_evidence_id'=>1,'lock_version'=>2,'id'=>1] as $k=>$v) {
                $this->rejected(fn()=>$s->createProgram($input+[$k=>$v]),$k);
                $this->rejected(fn()=>$s->updateProgram($p->id,$input+['expected_lock_version'=>2,$k=>$v]),$k);
            }
            $this->rejected(fn()=>$s->createProgram(array_replace($input,['default_genre'=>'invalid'])),'default_genre');
            $this->rejected(fn()=>$s->createProgram(array_replace($input,['canonical_name'=>'　'])),'canonical_name');
            $this->rejected(fn()=>$s->createProgram(array_replace($input,['canonical_name'=>str_repeat('あ',256)])),'canonical_name');
            $this->rejected(fn()=>$s->createProgram(array_replace($input,['reason'=>'　'])),'reason');
            $this->rejected(fn()=>$s->createAlias($p->id,$this->aliasInput(2,'別名')+['normalized_alias'=>'fake']),'normalized_alias');
            $this->rejected(fn()=>$s->createAlias($p->id,$this->aliasInput(2,'別名')+['program_id'=>$q->id]),'program_id');
            try {
                $s->updateAlias($q->id,$a->id,$this->aliasInput(1,'別名2'));
                self::fail('Expected missing alias');
            } catch (ModelNotFoundException $e) {
                self::assertSame(ProgramAlias::class,$e->getModel());
            }
            self::assertSame($before,ReviewAction::count());
            self::assertSame(2,$p->fresh()->lock_version);
            self::assertSame(1,$q->fresh()->lock_version);
        });
    }

    public function test_rename_keeps_episode_identity_and_inherited_genre_is_protected(): void
    {
        $this->inTestTransaction(function (ProgramAliasService $s): void {
            $input=$this->programInput(); $p=$s->createProgram($input);
            $s->createAlias($p->id,$this->aliasInput(1,$input['canonical_name']));
            $ep=Episode::create(['program_id'=>$p->id,'logical_episode_key'=>hash('sha256',random_bytes(16))]);
            // Existing crown review fixture (future STEP 3-C-07 owns this mutation).
            $evidence = EvidenceItem::create(['url'=>'https://example.invalid/crown', 'evidence_kind'=>'crown', 'source_class'=>'program_official', 'observed_at'=>'2027-01-01 00:00:00.000000']);
            $p = $p->fresh();
            $p->crown_review_status = 'reviewed';
            $p->crown_review_evidence_id = $evidence->id;
            $p->saveOrFail();
            $edit=array_replace($input,['canonical_name'=>$input['canonical_name'].'新','expected_lock_version'=>2]);
            $u=$s->updateProgram($p->id,$edit);
            self::assertSame($p->id,$u->id);
            self::assertSame('reviewed',$u->crown_review_status->value);
            self::assertSame($evidence->id,$u->crown_review_evidence_id);
            self::assertSame($p->id,$ep->fresh()->program_id);
            self::assertSame([$p->id],$s->candidateProgramIds($input['canonical_name']));
            self::assertSame([$p->id],$s->candidateProgramIds($edit['canonical_name']));
            $before=ReviewAction::count();
            $change=array_replace($edit,['default_genre'=>'drama','expected_lock_version'=>3]);
            $this->rejected(fn()=>$s->updateProgram($p->id,$change),'default_genre');
            self::assertSame($before,ReviewAction::count());
            self::assertSame('variety',$p->fresh()->default_genre->value);
            // A fixture with explicit override does not inherit the default.
            $ep->genre_override=ProgramGenre::Talk; $ep->saveOrFail();
            self::assertSame('drama',$s->updateProgram($p->id,$change)->default_genre->value);
            self::assertSame(ProgramGenre::Talk,$ep->fresh()->genre_override);
        });
    }

    public function test_audit_failure_rolls_back_program_alias_parent_and_partial_audit(): void
    {
        $this->inTestTransaction(function (ProgramAliasService $s): void {
            $p=$s->createProgram($this->programInput());
            $before=ReviewAction::count(); $programCount=Program::count(); $aliasCount=ProgramAlias::count();
            $dispatcher=ReviewAction::getEventDispatcher();
            ReviewAction::setEventDispatcher(clone $dispatcher);
            ReviewAction::creating(function (ReviewAction $audit): void {
                if ($audit->target_type==='programs') { throw new RuntimeException('injected audit failure'); }
            });
            try {
                foreach ([fn()=>$s->createProgram($this->programInput()),fn()=>$s->createAlias($p->id,$this->aliasInput(1,'失敗検証'))] as $operation) {
                    try { $operation(); self::fail('Expected injected failure'); }
                    catch (RuntimeException $e) { self::assertSame('injected audit failure',$e->getMessage()); }
                }
            } finally {
                ReviewAction::setEventDispatcher($dispatcher);
            }
            self::assertSame($before,ReviewAction::count());
            self::assertSame($programCount,Program::count());
            self::assertSame($aliasCount,ProgramAlias::count());
            self::assertSame(1,$p->fresh()->lock_version);
        });
    }
}
