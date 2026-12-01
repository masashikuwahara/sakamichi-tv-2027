# STEP 3-B-07 Model・リレーション実DBテスト v1.0

対象：坂道グループテレビ出演集計システム2027。STEP 3-B-06（20 passed / 1891 assertions）合格後の追加テスト。物理設計v0.4および3-B-03/04/05/06の既存実装を変更しない。

## 配置

プロジェクト直下に相対パスを維持してコピーする。追加するPHPは tests/Fixtures/SakamichiRelationGraph.php と tests/Feature/SakamichiModelRelationRoundTripTest.php の2本。既存の tests/Fixtures/sakamichi_model_class_map.json と sakamichi_relation_map_v04.json を利用する。既存ファイルの上書きは不要。

## テスト範囲

1. all thirty models insert and reload with casts and timestamps：30業務Model全件に合成データをEloquentのfillable経由で保存、主キー・指定した属性・キャスト後の値・タイムスタンプを再取得して照合。updated_atのないreview_actions/exportsも確認。Groupのnotes更新を検証し、トランザクション終了後に挿入行が残っていないことを確認する。
2. all fifty two foreign keys resolve in both directions and nullable links：独立した2組のグラフ（合計86行）を作成する。52外部キーに対してbelongsTo/hasManyの直接取得およびwith()による一括取得を照合する。親ID・子IDの集合を検証するため、別グラフの関連混入や子が0件のケースにも対応する。複合FKは2番目の構成カラムも照合。全52件に非NULL例、19件のNULL許容FKにNULL例を含める。
3. nested eager loading and self references：2人分の出演実績から所属・期別・放送回・番組・放送局・出典までの多段階Eager Loadingと放送回統合、再放送元を検証する。物理設計の2自己参照FKを確認する。

## 実行方法（Windows CMD）

- php artisan config:clear
- php artisan tinker --env=testing --execute="dump(app()->environment(), DB::selectOne('SELECT DATABASE() AS db'));"
- testing / sakamichi_tv_2027_test の表示を確認後、php artisan test --filter=SakamichiModelRelationRoundTripTest
- php artisan test --filter=Sakamichi

合格条件：新規3テスト成功、全業務23テスト成功、失敗・スキップ0。アサーション数はローカル実行結果を記録する。

## 安全対策

テストはAPP_ENV、接続名、実接続DB名、PHP・アプリ・DBのUTC設定、FK/CHECK有効状態を確認した後にのみトランザクションを開始する。finallyでrollback。既存のマスタは参照・更新せず、固有のID・キーを持つ合成データのみを使用する。通常運用DBに接続していた場合は書き込み前に失敗する。MariaDBのAUTO_INCREMENTはrollbackでも進むことがある。外部ファイル、ネット通信、Migration/Seeder再実行は不要。

## 検証済み・未検証

PHP 8.4.24のlint、既存Modelのfillableを用いたスタブ実行、物理設計マニフェストを変換したSQLite簡易スキーマ上でのフィクスチャ整合性を確認した。これはテストデータの事前確認のみで、MariaDB・Laravel本体のテストではない。実際のEloquent処理、型、制約の動作はローカル実行で判定する。

全30Modelの代表的なINSERT/SELECT、全104関連の直接・一括取得を検証するが、全カラムの全値パターン、全Modelの更新・削除、競合・楽観ロック、サービス層の業務ルール、クエリ性能測定、実際のCSV/XLSX出力は対象外。監査ログは外部キーを持たず、関連の自動解決は未実装。

要件定義v1.0、論理設計v0.2、画面・サービス設計v0.3、物理設計v0.4、Migration、Seeder、Model、Enum、Cast、Scope、設定ファイルには変更なし。
