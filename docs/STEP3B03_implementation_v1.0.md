# STEP 3-B-03 Eloquent Model 基本実装 v1.0

対象：坂道グループ テレビ出演集計システム2027。STEP 3-B-01・02の既存BaseModel・24 Enum・対応JSONを前提とする。物理設計v0.4とMigration、Seederは変更しない。

## 実装
- 30 Model、298カラムを元マニフェストから照合。全Modelで明示的テーブル名、標準id、BaseModel継承。
- fillableは200業務属性（id、created_at、updated_at、lock_version、review_revisionは除外）。サービス内部の明示的な許可済み入力のみを渡すこと。HTTP入力を直接渡さない。fillableは承認・監査・凍結・楽観ロックを保証しない。
- DBに存在する明示的デフォルト38件をraw attributesに反映。NULL許容と必須はDDLで管理、必須値の業務検証はService/FormRequestで追加。
- DATETIME(6) 85件はimmutable_datetime、UTC入力前提。BaseModelの保存書式を利用。JST→UTC変換、DB往復精度検証はSTEP 3-B-05で実施。
- DATE 3件（collection_runs.period_from/to、coverage_days.target_date_jst）はJstCalendarDateによってYYYY-MM-DD文字列を保持、時刻・タイムゾーン変換なし。1000〜9999年の実在日付以外は拒否、NULL可否はDDL。明示的にJSTの日付を渡す。
- JSON 10件はarray、NULLを維持。変更時は配列全体を再代入。正規化JSONハッシュや内容検証は後続サービス。
- ENUM 31件は既存24 Enumを利用。数値106件（id 30件はEloquent標準int、他はinteger）、enabled 1件はboolean。PHP 64bitの符号付き整数範囲内のIDを想定。
- review_actions、exportsはUPDATED_AT=null、updated_atキャストを除外。
- リレーション・Query Scope・業務ルール・監査追記専用性・集計凍結は未実装。Modelの直接削除・直接更新を管理画面から実行しない。

## 配置・テスト
ZIPの相対パスを維持して既存プロジェクトへコピー。同名ファイルがあれば差分確認。前回のEnum対応fixture（tests/Fixtures/sakamichi_enum_manifest.json）を残す。既存BaseModel、User、.env、phpunit.xml、Migration、Seederの上書きなし。

```cmd
php artisan config:clear
php artisan test --filter=SakamichiModelDefinitionTest
php artisan test --filter=SakamichiEnumTest
php artisan test --filter=SakamichiSchemaTest
```

新規テスト4件、既存1件・3件、すべてpass、skipなし。新規テストはDB書き込みなし。回帰テストはテスト専用DB設定を確認して実施。Migration不要。

## 検証の限界
32 PHPファイル構文検査成功。最小スタブ上のReflectionで30モデルのテーブル名、fillable、defaults、castsを照合。日付キャストの単体ロジックもスタブで確認。Laravel本体の動作、PHPUnit、実DBはこの環境で未実施。ローカル実行結果をもって受入とする。
