# STEP 3-B-04 リレーション実装 v1.0

基準: DB物理設計 v0.4 / STEP3B03_eloquent_models_v1.0.zip。52 FKに対し belongsTo 52 / hasMany 52。29 Modelを更新。review_actionsはFKなしのため変更しない。

## 方針
- 外部キーおよび参照キーは明示。nullable FKにwithDefaultを使わず未設定をnullとして扱う。
- 2複合FKは一意なidを利用して読み取る。保存済み整合データが前提。generation_id/group_idおよびmember_membership_id/member_idの一致はDB複合FKで保証し、未保存・変更中の値や関連の代入時はService層でも照合する。複合条件を個別インスタンスから追加しない（eager loadingとの互換性）。
- self FKは直接の親子のみ。循環防止、統合先解決、同回判定はService層。
- 逆方向は一対多。履歴・取消・採用などでフィルタしない。現役所属、冠、集計適格性は後続のScope/Serviceで扱う。
- review_actions.target_type/target_id はFKなし。許可対象・型の規約を決めるまでmorphTo等を作らない。
- 既存Modelの属性、キャスト、デフォルト値を変更しない。既存DB・Migration・Seeder・Enum・BaseModel・環境設定は変更なし。
- 本パッケージはSTEP3B03のModel全体にメソッドを追加したもの。同ファイルへの独自編集があれば差分を統合する。

## FK対応一覧
| 子 | FK | 親 | 参照 | belongsTo | hasMany |
|---|---|---|---|---|---|
| Generation | group_id | Group | id | group | generations |
| MemberAlias | member_id | Member | id | member | aliases |
| MemberAlias | group_hint_id | Group | id | groupHint | hintedMemberAliases |
| CollectionRun | source_definition_id | SourceDefinition | id | sourceDefinition | collectionRuns |
| SourceRecord | source_definition_id | SourceDefinition | id | sourceDefinition | sourceRecords |
| SourceRecordVersion | source_record_id | SourceRecord | id | sourceRecord | versions |
| SourceRecordVersion | collection_run_id | CollectionRun | id | collectionRun | sourceRecordVersions |
| EvidenceItem | source_record_version_id | SourceRecordVersion | id | sourceRecordVersion | evidenceItems |
| MemberMembership | member_id | Member | id | member | memberships |
| MemberMembership | group_id | Group | id | group | memberships |
| MemberMembership | generation_id, group_id | Generation | id, group_id | generation | memberships |
| MemberMembership | evidence_item_id | EvidenceItem | id | evidenceItem | memberMemberships |
| Program | crown_review_evidence_id | EvidenceItem | id | crownReviewEvidence | crownReviewedPrograms |
| ProgramAlias | program_id | Program | id | program | aliases |
| ProgramCrown | program_id | Program | id | program | crowns |
| ProgramCrown | group_id | Group | id | group | programCrowns |
| ProgramCrown | member_id | Member | id | member | programCrowns |
| ProgramCrown | evidence_item_id | EvidenceItem | id | evidenceItem | programCrowns |
| MemberProgramRole | member_id | Member | id | member | programRoles |
| MemberProgramRole | program_id | Program | id | program | memberRoles |
| MemberProgramRole | evidence_item_id | EvidenceItem | id | evidenceItem | memberProgramRoles |
| Episode | program_id | Program | id | program | episodes |
| Episode | first_tv_evidence_item_id | EvidenceItem | id | firstTvEvidence | firstTvEpisodes |
| Episode | crown_override_evidence_item_id | EvidenceItem | id | crownOverrideEvidence | crownOverrideEpisodes |
| Episode | merged_into_episode_id | Episode | id | mergedIntoEpisode | mergedEpisodes |
| Broadcast | episode_id | Episode | id | episode | broadcasts |
| Broadcast | channel_id | Channel | id | channel | broadcasts |
| Broadcast | rerun_of_broadcast_id | Broadcast | id | rerunOfBroadcast | reruns |
| BroadcastEvidenceLink | broadcast_id | Broadcast | id | broadcast | evidenceLinks |
| BroadcastEvidenceLink | evidence_item_id | EvidenceItem | id | evidenceItem | broadcastLinks |
| Appearance | episode_id | Episode | id | episode | appearances |
| Appearance | member_id | Member | id | member | appearances |
| Appearance | member_membership_id, member_id | MemberMembership | id, member_id | memberMembership | appearances |
| AppearanceCandidate | source_record_id | SourceRecord | id | sourceRecord | appearanceCandidates |
| AppearanceCandidate | member_id | Member | id | member | appearanceCandidates |
| AppearanceCandidate | episode_id | Episode | id | episode | appearanceCandidates |
| AppearanceCandidate | appearance_id | Appearance | id | appearance | candidates |
| CandidateEvidenceLink | candidate_id | AppearanceCandidate | id | candidate | evidenceLinks |
| CandidateEvidenceLink | evidence_item_id | EvidenceItem | id | evidenceItem | candidateLinks |
| AppearanceEvidenceLink | appearance_id | Appearance | id | appearance | evidenceLinks |
| AppearanceEvidenceLink | evidence_item_id | EvidenceItem | id | evidenceItem | appearanceLinks |
| GroupPerformance | episode_id | Episode | id | episode | groupPerformances |
| GroupPerformance | group_id | Group | id | group | groupPerformances |
| GroupPerformance | evidence_item_id | EvidenceItem | id | evidenceItem | groupPerformances |
| GroupPerformanceSong | group_performance_id | GroupPerformance | id | groupPerformance | songs |
| AggregationRun | rule_version_id | RuleVersion | id | ruleVersion | aggregationRuns |
| AggregationResult | aggregation_run_id | AggregationRun | id | aggregationRun | results |
| AggregationResult | member_id | Member | id | member | aggregationResults |
| AggregationResult | group_id | Group | id | group | aggregationResults |
| CoverageDay | source_definition_id | SourceDefinition | id | sourceDefinition | coverageDays |
| CoverageDay | collection_run_id | CollectionRun | id | collectionRun | coverageDays |
| Export | aggregation_run_id | AggregationRun | id | aggregationRun | exports |

## 適用とテスト
プロジェクト直下に相対パスを維持してコピー。app/Modelsの29個は上書き対象。変更前にバックアップを取る。
```cmd
php artisan config:clear
php artisan test --filter=SakamichiRelationDefinitionTest
php artisan test --filter=SakamichiModelDefinitionTest
php artisan test --filter=SakamichiEnumTest
php artisan test --filter=SakamichiSchemaTest
```
新規テストは2件、既存8件、合計10件成功が受入条件。SQLを発行しない関連定義検査と、既存のDB回帰テスト。SchemaTestは専用テストDBでのみ実行する。
実データでのlazy/eager loading、nullable FK・自己参照・複合FKのEloquent実DB動作はSTEP 3-B-07で確認。Laravel/PHPUnitはこの生成環境で未実行。
