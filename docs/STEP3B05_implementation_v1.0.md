# STEP 3-B-05 日時・JSON・Enumキャスト詳細検証 v1.0

既存の物理設計v0.4、STEP 3-B-01〜04のコードを維持。新規PHPファイル3件のみ。Migration、Seeder、Model、Cast、Enum、環境設定の変更なし。

## 共通日時処理
`App\Support\BroadcastDateTime` は入力の日付をJSTと明示し、放送時刻をUTCのDateTimeImmutableに変換する。`fromJstBroadcast('2026-12-31','25:30')` → 2026-12-31 16:30 UTC。`toUtc()` はタイムゾーン付きDateTimeInterfaceをUTC化し、入力オブジェクトを変更しない。`formatUtc()` はDATETIME(6)相当の文字列、`toJst()` は画面表示用。`yearBounds()` と `monthBounds()` はJSTの暦に基づくUTCの半開区間 `['from'=>..., 'to'=>...]`。検索には `>= from` と `< to` を使用する。

入力方針（実装判断）：YYYY-MM-DD、HH:mm または HH:mm:ss[.1〜6桁]。00〜47時（24時以降は翌日）を受け入れ、48時以降・不正日付・分秒の範囲外・曖昧な書式は拒否。情報源固有の表記正規化は収集層で行う。DBに保存できないUTC年も拒否する。対象は2027年を中心とする現代日本の放送時刻。JSTの日付専用3カラムは既存JstCalendarDateで扱い、この共通クラスによるUTC変換の対象外。

重要：既存Eloquentのimmutable_datetimeキャストは任意のタイムゾーンの入力を自動的にUTCへ正規化する保証がない。日時入力はService/Collectorなどで本クラスを経由し、UTCオブジェクトまたはUTCのDB用文字列を渡す。直接代入全般を強制する変更はしていない。年/月集計は初回実放送日時を基準とするが、適格性判定は今後のService層。

## 検証
- `php artisan test --filter=SakamichiDateTimeTest` : 4テスト、45アサーションを予定（純PHPロジック）。
- `php artisan test --filter=SakamichiCastRoundTripTest` : 2テスト。4業務Modelの代表的な日時、Enum、JSON、boolean、NULL、JST DATEを実DBで書き込み・再取得する。テストは接続先名・環境・UTC設定を検査してからトランザクションを開始し、finallyでrollbackする。DDL、既存マスタ編集、Seeder、RefreshDatabaseは使用しない。自動採番の欠番は残り得る。全30Model・全キャストの実DB検証ではない。
- 既存4テストクラスの回帰確認。事前にphpunit.xmlと.env.testingを確認し、テスト専用DBのみ対象にする。
- PHP CLI構文検査と日時ロジックの簡易ランナーで検証済み。Laravel/PHPUnit本体・MariaDB実DBはローカル実行待ち。
