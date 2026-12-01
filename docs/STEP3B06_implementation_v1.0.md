# STEP 3-B-06 Query Scope 実装 v1.0

対象：坂道グループテレビ出演集計システム2027。前提：STEP 3-B-04/05適用済み。物理設計v0.4を変更しない。

## 方針
Laravel 13公式のローカルScope（`#[Scope]`、protected、void）を使用。グローバルScopeは追加しない。取消済み・保留・統合済みのデータを監査/管理画面から参照可能とする。既存のModel属性、キャスト、リレーションを維持する。

### Scope一覧（10 Model・28件）
|Model|Scope|条件|
|---|---|---|
|Appearance|active / revoked|lifecycle_status|
|Appearance|withQuality(appearance enum)|verification_status|
|Appearance|ofType(appearance type enum)|appearance_type|
|Appearance|forMembershipGroup(groupId)|関連所属履歴のgroup_id。現在の所属や期間判定ではない|
|Appearance|forFirstTvPeriod(from,to)|関連episodeのfirstTvBetween・firstTvVerified・unmerged|
|GroupPerformance|active / revoked / withQuality(quality)|個人出演と同じ状態・品質条件|
|GroupPerformance|forGroup(groupId)|group_id|
|GroupPerformance|forFirstTvPeriod(from,to)|個人出演と同じepisode条件。個人出演に加算しない|
|Episode|firstTvBetween(from,to)|first_tv_aired_atの半開区間|
|Episode|firstTvVerified|confirmed/provisional、日時・根拠あり|
|Episode|unmerged|merged_into_episode_id IS NULL|
|Episode|withCrownOverride(override)|crown_overrideの指定値のみ|
|MemberMembership|effectiveAt(instant)|started_at <= instant AND (ended_at IS NULL OR ended_at > instant)|
|MemberMembership|verified|verification_status=verified|
|MemberMembership|forGroup(groupId)|group_id|
|ProgramCrown|effectiveAt(instant) / verified|starts_at/ends_atの半開区間 / verified|
|MemberProgramRole|effectiveAt(instant)|starts_at/ends_atの半開区間。役割任命は実出演を保証しない|
|Broadcast|aired / ofKind(kind)|実放送状態 / 放送種別|
|Broadcast|actualBetween(from,to)|actual_start_atの半開区間。初回放送日時ではない|
|Program|crownReviewed|crown_review_status=reviewed。非冠の確定ではない|
|AppearanceCandidate|withReviewStatus(status) / requiringRecheck|審査状態 / requires_recheck_at IS NOT NULL（期限到来判定ではない）|
|SourceDefinition|enabled|enabled=1|

日時引数はDateTimeInterface。QueryTimeはBroadcastDateTime::formatUtc()でUTC文字列（6桁小数）に変換。from >= to は例外。文字列バインドにより通常のDateTimeバインドで秒未満が消えるリスクを回避。期間の終端は排他的。NULL終端は無期限。日付だけのJSTカラムは今回のScopeの対象外。

## 使用例（暫定的な検索、最終集計ではない）
```php
$period = \App\Support\BroadcastDateTime::yearBounds(2027);
$rows = \App\Models\Appearance::query()->active()
    ->forFirstTvPeriod($period['from'], $period['to'])
    ->with(['member', 'memberMembership.group', 'episode.program'])->get();
```
品質フィルタを省略した場合はconfirmed/provisional両方を取得。`forFirstTvPeriod` は明示的冠除外episode、未審査番組、所属期間外の出演も返し得る。最終集計に直接count()しない。初回実放送の根拠、番組/個人冠の有効期間、例外承認、verified所属の唯一性、ドラマ実出演、歌唱のみの分離、取消/統合・証拠整合性はServiceで検証する。未確認の番組を非冠とみなすScopeは用意しない。`effectiveAt` は重複所属を解決しない。

## 適用・検証
既存app/Modelsをバックアップし、ZIPの10 Modelを相対パス維持で上書き。QueryTime.phpとテスト・文書を追加。Migration、Seeder、環境ファイル、既存テストは変更しない。DB構造の変更なし。

1. `php artisan config:clear`
2. `php artisan tinker --env=testing --execute="dump(app()->environment(), DB::selectOne('SELECT DATABASE() AS db'));"` （testing / sakamichi_tv_2027_test必須、phpunit.xmlも維持）
3. `php artisan test --filter=SakamichiQueryScopeTest` （4 passedを期待）
4. `php artisan test --filter=Sakamichi` （既存16＋新規4＝20 passed、skipなしを期待。既存assertions 1839、新規assertionsは実行結果で確定）

テストではテストDBを検証してからトランザクションを開始し、finallyでrollbackする。架空のグループ/メンバー/番組・出典を作成し、固有IDで対象を限定する。実DBでの期間境界・マイクロ秒・UTC正規化、品質・取消・統合・冠override、所属移籍境界とNULL終端、冠・役割期間、放送種別・予定除外、候補と再確認、収集有効状態を検証。auto_increment採番の進行はrollbackで戻らない場合がある。通常DBを操作しない。全テスト成功後に工程完了。

## 検証範囲
PHP CLI構文検査・既存定義差分・参照カラムとEnum値の静的照合を実施。Laravel/PHPUnit/MariaDBの実行は未実施。ローカルの結果待ち。モデル定義/関連の保存取得を網羅するSTEP 3-B-07は未実施。

参考：Laravel 13 Eloquent Local Scopes https://laravel.com/framework/docs/eloquent
