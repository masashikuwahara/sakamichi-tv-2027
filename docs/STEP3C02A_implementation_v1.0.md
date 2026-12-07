# STEP 3-C-02A グループ・期別管理：Service層 v1.0

## 位置づけ
STEP 3-C-01正式版の共通画面を維持する。STEP 3-C-02を Service層と画面統合に分割した今回の追加パッケージ。基準は物理設計v0.4（schema_manifest.json）、論理設計v0.2、STEP 3-BのGroup/Generation/ReviewAction/BroadcastDateTime。Migration、Seeder、既存Model、環境設定、既存ルート・ナビゲーションを変更しない。STEP 3-C-01正式版の実ファイル未確認のため画面統合は含めない。

## 新規サービス
`App\Services\Media\GroupGenerationService`
- createGroup(array $input): Group — 4つの既定コードのみ、未登録の場合に限る。5番目のコードは禁止。
- updateGroup(int $id, array $input): Group — code変更不可。
- createGeneration(int $groupId, array $input): Generation — 同一グループ内のコード重複不可。
- updateGeneration(int $groupId, int $id, array $input): Generation — 所属グループとgeneration_code変更不可。別グループのIDは404相当。
- version(Model $model): string — DBのupdated_at生値（UTC、マイクロ秒6桁）。編集フォームでは非表示フィールドに保持する。

グループ：name必須100文字以内、colorはNULLまたは#RRGGBB、active_from/active_toはNULLまたはJSTの`YYYY-MM-DDTHH:mm[:ss[.ffffff]]`（実時計00〜23時）、notesはNULLまたは10000文字以内。color/active_from/active_to/notesはキー必須（意図的なNULL設定のみ許可）。開始を含み終了を含まない期間、両方存在する場合は開始<終了。期別：generation_codeは英小文字・数字・ハイフン・アンダースコア、先頭は英小文字または数字、32文字以内、label必須100文字以内、sort_order必須0〜65535。更新時は全編集可能項目を渡す。更新時のexpected_updated_at必須。登録/更新のreason必須2000文字以内。

更新は行ロック取得後にトークン照合、不一致は409。時刻が同一または逆行した場合は旧値+1マイクロ秒。変更なしは監査なし（ただし古いトークンは拒否）。期別登録/更新は親Groupの行を先にロックする。DB UNIQUEは並行登録に対する最終防御。監査は同一トランザクションでReviewActionに追記し、対象種別はテーブル名(groups/generations)、action=create/update、actor=local_admin、旧新値はDB属性スナップショット、reason必須。物理削除なし。監査対象を削除する機能は作らない。

## 実装上の判断・残事項
4グループ固定のためcreateGroupは欠損時のみ。generation_codeも識別子として固定した。既存所属・集計への影響評価や運用後のマスタ訂正ポリシーは今後のService設計対象。監査ログのtarget_type/action命名は今回の採用案。入力制限はUI側Form Requestにも反映する。テストは古いトークンを用いた競合の再現で、実際の並列セッション検証ではない。createGroup成功（欠損復元）はテストデータを削除して作る方法を避けたため未検証。監査失敗時の原子性は同一トランザクション設計だが異常注入テストは未実施。

## 導入
ZIPの相対パスで新規ファイルを配置。既存の同名ファイルがある場合は比較してから配置。DB構造の変更なし。テスト接続確認後 `php artisan test --filter=SakamichiGroupGenerationServiceTest`（4テスト期待）および `php artisan test --filter=Sakamichi`。テストは実DB検査を先に実施し、外側トランザクション内で既存Seederとテスト操作を行って終了時にRollback。AUTO_INCREMENTは進むことがある。PHPUnit本体およびMariaDBでの実行は配布前未実施。

## 画面統合（次の小工程）
既存routes/media.php、ナビゲーション定義、media.layouts.app、LocalMediaOnlyの実コードを照合したうえでForm Request、Controller、Blade、GET/POST/PATCHルート、ナビゲーション更新、Featureテストを追加する。DELETEルートは追加しない。既存ルートGET /master・media.master.indexは維持。専用URLの確定は統合時に行う。
