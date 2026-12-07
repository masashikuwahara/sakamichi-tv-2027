# STEP 3-C-02B グループ・期別管理画面 v1.0

## 前提と配置
STEP3C01正式版のoverlayとSTEP3C02A v1.0（37 tests / 4386 assertions合格）を配置済みの環境が対象。ZIPの相対パスを維持してプロジェクト直下へコピーする。BASELINE_SHA256.txt は正式版で上書き対象となる4本の原本ハッシュ。バックアップを取り、現行と相違する場合は上書きせず差分を確認する。新規ファイルも同名が存在した場合は差分確認。既存preview、web.php、共通レイアウト、LocalMediaOnly、Service、Model、Migration、Seederは変更しない。

## 追加ルート（既存media middleware内）
各 groups / generations: GET index, GET create, POST store, GET {id}, GET {id}/edit, PATCH {id}（12本）。名称 media.groups.* / media.generations.*。削除ルートなし。/master の2リンクのみ有効化。未実装の6マスタは無効。

## 入力・保存
固定4グループの復元のみ。期別コード・所属グループは編集不可。新規期別のgroup_idはHTTP層で検証してService引数として渡し、属性から除外。更新対象の所属グループはDBから決定する。入力値はFormRequestで検証し、Serviceが再検証・トランザクション・監査・競合判定を担当。理由必須。更新トークンはDBのUTC文字列そのまま。入力エラー後も旧トークンを再表示し、409画面では再読込を案内。JST日時は6桁の小数秒を保持するテキスト欄、空欄は標準web middlewareによりNULL。入力表示はBladeのエスケープ。ページ件数20/50/100、既定50、並び順許可リスト、期別グループ絞込、ページリンクへの条件継承。期別の登録/編集成功後は詳細へ移動（一覧の絞込条件をそのまま編集往復で引き継ぐ機能は今回未実装）。

## テスト手順（Windows CMD、プロジェクト直下）
1. `php artisan config:clear`
2. `php artisan route:clear`
3. `php artisan route:list --name=media.groups` と `php artisan route:list --name=media.generations`（各6本）
4. `php artisan tinker --env=testing --execute="dump(app()->environment(), DB::selectOne('SELECT DATABASE() AS db'));"` が testing / sakamichi_tv_2027_test 以外なら中止。
5. `php artisan test --filter=SakamichiGroupGenerationWebTest`（6 passed予定）
6. `php artisan test --filter=Sakamichi`（43 passed予定、assertionsは実測）。既存MediaShellTest/MediaNavigationTestは2リンク有効・残り6無効に期待値を変更、元のDB無クエリ・ローカル制限・POST拒否・エスケープ検証を保持。
7. `npm run build` → `php artisan serve --host=127.0.0.1 --port=8000` → http://127.0.0.1:8000/master を開く。
8. 3-C-02Cでブラウザの画面遷移と実操作を検証。通常DBに検証用の期別や変更理由を登録しない。書込検証はテスト専用DBに限定する。通常DBの読取・構造監査を再実行。

## 検証範囲と残事項
新規6テストはtest DBを検査してからトランザクションを開始、Seederでマスタ確認、終了時Rollback。復元成功は既存グループのコードをテスト内で一時変更して欠損を模擬し、FKを削除しない。通常運用で既存コードを変更する機能はない。検証環境ではAUTO_INCREMENTが進む場合あり。LaravelのFeatureテストではCSRFミドルウェアが通常無効なので、トークン出力確認のみで拒否動作は別途ローカル確認。独立並行セッション、監査失敗時、画面・Vite実動作は未検証。PHP構文・静的参照照合のみ実施。DB設計変更なし。既存正式版の補助ルート候補を具体化したもので、確定設計55ルートを変更しない。
