# CLAUDE.md

このリポジトリで作業する Claude Code 向けのガイド。

## プロジェクト概要

動物病院の診察予約アプリ。飼い主が Web から予約し、病院スタッフが管理画面で予約表・電話予約の代理登録・臨時休診日を扱う。

- バックエンド: Laravel 13（PHP 8.5）
- フロントエンド: Vue 3 + TypeScript（Vite）の SPA。`resources/js` に置く
- 仕様: `docs/spec.md`

## 現在の状態

- 開発環境、CI、ログイン、飼い主の予約機能（空き状況・予約・一覧・キャンセル）、スタッフの予約表・キャンセル・電話予約の代理登録まで。臨時休診日の画面はまだない。

## 実行環境

- ホスト（Windows）には PHP も Node も入っていない。**ホストに PHP や Node をインストールしないこと。** composer・artisan・npm はすべて Docker コンテナの中で実行する。
- 起動は `docker compose up -d`。初回の手順とコンテナの構成は `README.md` の「開発環境の起動」を参照。
- よく使うコマンド:
  - `docker compose exec app php artisan test`（テスト）
  - `docker compose exec app ./vendor/bin/pint`（コードの整形）
  - `docker compose exec app ./vendor/bin/phpstan analyse --memory-limit=1G`（静的解析。Larastan）
  - `docker compose exec app php artisan <コマンド>` / `docker compose exec app composer <コマンド>`
  - `docker compose exec node npm <コマンド>`（画面のテストは `npm test`、型の確認は `npm run type-check`、ビルドは `npm run build`、ESLint は `npm run lint`、Prettier での整形は `npm run format`）
- AI がコマンドを実行するときは、色や進み具合の表示を省くオプションを付ける（読む量を減らすため）。例: `docker compose exec -T app php artisan test --compact --colors=never`、`composer install --no-ansi --no-progress`。人が実行するときは付けなくてよい。
- AI がテストなどの確認を動かすときは、出力の全文をファイルに保存してから、要約だけを表示する（例: `... > "$TEMP/test.log" 2>&1; tail -20 "$TEMP/test.log"`）。`grep` や `tail` に直接つなぐと、失敗したときの詳しい内容が残らない。たまにしか起きない失敗は、二度と調べられなくなる。
- Windows のフォルダをコンテナに直接マウントすると、ファイルの読み書きが非常に遅い（`composer install` の展開がタイムアウトした）。そのため `vendor` と `node_modules` は Docker の名前付きボリュームに置いている。ホスト側の `vendor` は空なので、ライブラリの中身はコンテナの中で見る。
- テストは専用のデータベース `testing` を使う（`phpunit.xml` で指定）。開発用のデータベースに向けないこと。
- `git push` は、毎回ユーザーの確認が出る（`.claude/settings.json` の `ask`）。ほかのコマンドとつなげず、単独で実行する。
- 強制 push、`git reset --hard`、`git clean -f`、`docker compose down -v` など、変更やデータが消えるコマンドは `.claude/settings.json` で禁止している。書き方を変えて実行することもしない。必要なときは理由を伝えて、ユーザーに実行してもらう。
- `.env` には本物の秘密が入ることがあるので、AI は読まない・書き換えない（`.claude/settings.json` でも禁止している）。コマンドやアプリを通して値を表示することもしない。項目を増やすときは `.env.example` に見本の値で追加し、`.env` への反映はユーザーに頼む。

## 仕様の扱い

- 仕様に関わる変更の前に `docs/spec.md` を読む。仕様書を正とする。
- 「8. 未決定事項」にあることや、仕様書に書かれていないことは、推測で決めずにユーザーに確認する。
- 仕様が決まったら `docs/spec.md` を更新し、重要な判断は「9. 決定の記録」に日付と理由を追記する。
- 仕様書には「どう動くべきか」だけを書く。実装の進み具合は GitHub の Issue で管理し、仕様書には書かない。

## 作業の進め方

- 重要な設計（データベース、認証・権限、使う技術、同時予約の扱いなど）は、2〜3 案と推奨を示し、ユーザーが決めてから実装する。決めた理由は `docs/spec.md` の「決定の記録」に残す。
- `main` に直接コミットしない。1 つの機能・変更ごとにブランチを切り、PR を作る。
- ブランチ名: `feature/<内容>`、`fix/<内容>`、`docs/<内容>`、`chore/<内容>`
- コミットメッセージは日本語で、先頭に種類を付ける: `feat:`（機能）、`fix:`（不具合修正）、`docs:`（文書）、`test:`（テスト）、`refactor:`（整理）、`chore:`（設定・環境）
- PR の説明は `.github/pull_request_template.md` に沿って書く。特に「AI に任せたこと」「人が確認したこと」を省略しない。
- 機能を追加・変更するときはテストも書く（API は PHPUnit で `tests/Feature` に、画面は Vitest でコードの隣に `*.test.ts` として置く）。不具合を直すときは、再発を防ぐテストを書く。
- 頼まれた場所以外のコードは直さない。気づいたことがあれば、直さずにユーザーに伝える。
- PR を出すと、GitHub Actions（`.github/workflows/ci.yml`）がテスト・Pint・Larastan・画面側のテスト・型の確認・ビルド・ESLint・Prettier を自動で動かす。push する前に、すべてコンテナで実行して通ることを確かめる。
- Larastan と ESLint の指摘は、コードを直して解決する。`@phpstan-ignore` や `eslint-disable` などで黙らせるときは、理由を書き、ユーザーに確認する。
- ライブラリや Docker イメージなどの更新は、Dependabot（`.github/dependabot.yml`）が週 1 回 PR を作る。CI は Docker のイメージを確認していないので、その更新 PR はブランチを手元に取り込み、動かして確かめてからマージする。PostgreSQL と Node のバージョンを変えるときは、`compose.yaml` と `ci.yml` を合わせる。
- PHP のバージョンは、`docker/php/Dockerfile`・`.github/workflows/ci.yml`・`composer.json` の `require.php` の 3 か所をそろえる。Dependabot は `composer.json` の条件を見てライブラリを選ぶので、ずれていると古いバージョンに下げられる。
- ライブラリの更新 PR は、CI が成功していても `composer.lock` などのバージョンの変化を一覧にし、下がっているものがないか確かめる。

## 決まっている技術方針

- **認証**: Laravel Sanctum の SPA 認証（Cookie のセッション）。JWT やトークンを `localStorage` に置く方式は使わない。
- **権限**: 種類ごとの API は、`routes/api.php` で `can:act-as-owner` / `can:act-as-staff` で確かめる（定義は `AppServiceProvider`）。画面側の出し分けだけに頼らない。
- **データベース**: PostgreSQL 18。二重予約はプログラムの確認だけに頼らず、条件付きのユニークインデックスでも防ぐ。「1 人 1 件まで」は会員の行をロックして守るので、予約を追加する処理は `app/Services/ReservationService.php` を通す。同時に予約されたときのテストは `tests/Feature/ConcurrentReservationTest.php`。
- **日時**: 予約に関わる日付・時刻の判定はすべて日本時間（Asia/Tokyo）で行う。アプリの時刻の設定（`config/app.php`）も日本時間。休診日・枠・予約できる期間の判定は `app/Services/Availability.php` にまとめる。
- **画面**: 画面の切り替えは Vue Router で行い、Laravel は `resources/views/app.blade.php` を返すだけにする。データのやり取りは `/api` で行う。API の呼び出しは `resources/js/api/client.ts` を通す。
- **構成**: Laravel 13 の標準構成に従う。ミドルウェアやルートの設定は `bootstrap/app.php` で行い、`app/Http/Kernel.php` や `RouteServiceProvider` のような古い構成のファイルは作らない。
- **Laravel Boost**: Laravel が自動で入れた Boost 用の `CLAUDE.md` / `AGENTS.md` は、この文書に置き換えた。Boost を導入するかは未定（導入するときはユーザーに確認する）。
