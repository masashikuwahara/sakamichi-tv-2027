# STEP 3-B-01 / 02 実装パッケージ v1.0

2026-11-29 JST。DB物理設計v0.4を継承。元の schema_manifest.json SHA-256: `aede44035813f07d223bdfa32f4943dec78824659d8442240c0ccf0f97301784`

## 配置
ZIPを一時フォルダに展開し、app/Enums、app/Models/BaseModel.php、tests/Unit/SakamichiEnumTest.php、tests/Fixtures/sakamichi_enum_manifest.json、docs/validation を Laravel プロジェクトに相対パスを保ってコピー。既存同名ファイルがあれば差分確認。User.php、既存Migration、Seeder、.env、phpunit.xmlは上書きしない。

## 方針
- String Backed Enum 24 クラス、DBのENUM 31 カラムに対応。値・順序・大小文字を変更しない。
- 意味が同一の値域のみ共用。収集と集計の状態、出典種別と証拠の出典分類、マスタ確認と出演確認は別クラス。
- DBのdefault/nullはModelキャスト実装時に尊重する。Enumに仮値や業務判定を追加しない。
- BaseModelは日時形式Y-m-d H:i:s.u、created_at/updated_atのimmutable_datetimeを定義。各Modelのcastsはparent::casts()を継承する。review_actions/exportsはUPDATED_AT=nullとし、その他の日時・JST日付・JSONは個別定義。UTC入力正規化は別途実装。

## 対応表
| DBカラム | Enum | NULL | DB default | 値 |
|---|---|---|---|---|
| channels.broadcast_type | BroadcastType | 不可 | なし | terrestrial, bs, cs |
| source_definitions.source_type | SourceType | 不可 | なし | group_official, broadcaster, program_official, epg, official_sns, official_video, manual, other |
| collection_runs.status | CollectionRunStatus | 不可 | なし | queued, running, succeeded, partial, failed, cancelled |
| evidence_items.evidence_kind | EvidenceKind | 不可 | なし | appearance, broadcast, first_air, rerun, membership, crown, role, performance, other |
| evidence_items.source_class | EvidenceSourceClass | 不可 | なし | group_official, broadcaster, program_official, epg, official_sns, official_video, other |
| member_memberships.verification_status | MasterVerificationStatus | 不可 | 'pending' | verified, pending |
| programs.default_genre | ProgramGenre | 不可 | 'unknown' | variety, news_info, quiz, talk, drama, music, documentary, sports, other, unknown |
| programs.crown_review_status | CrownReviewStatus | 不可 | 'pending' | pending, reviewed |
| program_crowns.verification_status | MasterVerificationStatus | 不可 | 'pending' | verified, pending |
| member_program_roles.role_kind | MemberProgramRoleKind | 不可 | なし | mc, regular, recurring_cast, other |
| episodes.content_variant | EpisodeContentVariant | 不可 | 'unknown' | standard, new_revision, special, unknown |
| episodes.first_tv_verification | FirstTvVerification | 不可 | 'unknown' | confirmed, provisional, unknown |
| episodes.genre_override | ProgramGenre | 可 | なし | variety, news_info, quiz, talk, drama, music, documentary, sports, other, unknown |
| episodes.crown_override | CrownOverride | 不可 | 'inherit' | inherit, exclude, include |
| broadcasts.air_status | AirStatus | 不可 | 'unknown' | scheduled, aired, cancelled, postponed, unknown |
| broadcasts.broadcast_kind | BroadcastKind | 不可 | 'unknown' | original, simulcast, delayed, rerun, revised, unknown |
| broadcast_evidence_links.evidence_role | EvidenceRole | 不可 | 'supporting' | primary, supporting, contradicting, first_air, rerun, membership, role, crown |
| appearances.appearance_type | AppearanceType | 不可 | なし | regular, guest, pending_type |
| appearances.verification_status | AppearanceVerificationStatus | 不可 | なし | confirmed, provisional |
| appearances.lifecycle_status | LifecycleStatus | 不可 | 'active' | active, revoked |
| appearances.content_basis | ContentBasis | 不可 | なし | studio, location, new_vtr, new_comment, drama_scene, voice, independent_music_segment, archival_only, still_photo, name_only, unknown |
| appearance_candidates.review_status | CandidateReviewStatus | 不可 | 'new' | new, awaiting_evidence, accepted_confirmed, accepted_provisional, rejected, duplicate |
| appearance_candidates.content_basis | ContentBasis | 不可 | 'unknown' | studio, location, new_vtr, new_comment, drama_scene, voice, independent_music_segment, archival_only, still_photo, name_only, unknown |
| candidate_evidence_links.evidence_role | EvidenceRole | 不可 | 'supporting' | primary, supporting, contradicting, first_air, rerun, membership, role, crown |
| appearance_evidence_links.evidence_role | EvidenceRole | 不可 | 'supporting' | primary, supporting, contradicting, first_air, rerun, membership, role, crown |
| group_performances.verification_status | AppearanceVerificationStatus | 不可 | なし | confirmed, provisional |
| group_performances.lifecycle_status | LifecycleStatus | 不可 | 'active' | active, revoked |
| aggregation_runs.status | AggregationRunStatus | 不可 | なし | queued, running, succeeded, failed |
| aggregation_results.scope | AggregationScope | 不可 | なし | member_total, member_by_group, group_total, group_music |
| coverage_days.coverage_status | CoverageStatus | 不可 | なし | not_checked, complete, complete_no_items, partial, failed, unavailable |
| exports.file_type | ExportFileType | 不可 | なし | csv, xlsx |

## ローカル確認
```cmd
php artisan config:clear
php artisan test --filter=SakamichiEnumTest
php artisan test --filter=SakamichiSchemaTest
```
Enumテスト1件、既存Schemaテスト3件19 assertionsを期待。Schemaテスト前にテスト専用DB接続・phpunit.xmlを確認。Enumテスト単体はDB不要。

## 検証範囲
PHP CLI 8.4.24でlint、全Enum値の原本マニフェスト照合・from/tryFromを確認。ローカルLaravel/PHPUnit実行は未実施。BaseModelの実DB挙動、個別Modelキャスト、リレーション、Scopeは後工程。DBの変更なし。
