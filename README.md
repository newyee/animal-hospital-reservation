# 動物病院 診察予約アプリ

[![CI](https://github.com/newyee/animal-hospital-reservation/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/newyee/animal-hospital-reservation/actions/workflows/ci.yml)

動物病院の診察予約を Web で受け付けるアプリです。飼い主は空いている時間枠を選んで予約・キャンセルでき、病院スタッフは管理画面で予約表の確認、電話予約の代理登録、予約のキャンセル、臨時休診日の登録ができます。

> 現在開発中です。進み具合は [Issues](https://github.com/newyee/animal-hospital-reservation/issues) と [Pull requests](https://github.com/newyee/animal-hospital-reservation/pulls) で確認できます。

<!-- TODO: 画面のスクリーンショット -->
<!-- TODO: デモ環境の URL とデモ用アカウント -->

## 主な機能

**第 1 段階（開発中）**

- 飼い主: 空き状況の確認、予約（30 分刻みの枠、1 枠 1 件）、自分の予約一覧、キャンセル
- 病院スタッフ: 日付ごとの予約表、電話予約の代理登録、予約のキャンセル、臨時休診日の登録
- 採用担当者などが登録なしで触れるデモ用アカウント

新規登録の画面はありません。初診の飼い主は電話で予約し、スタッフが代理で登録します。来院したときに病院が会員として登録し、2 回目からは Web で予約できます（理由は仕様書の「決定の記録」）。

**今後の予定**

- 会員の発行とパスワード再設定、予約確認メール（第 2 段階）
- ペット登録と多頭飼いの予約（第 3 段階）

詳しいルール（休診日、予約できる期間、同時予約の扱いなど）は [仕様書](docs/spec.md) にまとめています。

## 技術スタック

| 分類 | 使っているもの |
|---|---|
| バックエンド | PHP 8.5 / Laravel 13 |
| フロントエンド | Vue 3 / Vue Router / Pinia / TypeScript / Vite |
| 認証 | Laravel Sanctum（SPA 向けの Cookie 認証） |
| データベース | PostgreSQL 18 |
| テスト | PHPUnit / Vitest |
| 開発環境 | Docker（nginx + PHP-FPM） |
| CI | GitHub Actions（PR ごとにテスト・静的解析・画面のビルドなどを自動で実行） |

## 設計で判断したこと

主な判断とその理由は、[仕様書の「決定の記録」](docs/spec.md#9-決定の記録) に残しています。例:

- 電話予約もスタッフが同じ予約表に登録し、Web 予約との二重予約を防ぐ
- 認証はトークンを `localStorage` に置かず、Cookie のセッションで行う（XSS のときの被害を小さくするため）
- データベースは PostgreSQL にする（「キャンセルされていない予約だけ、1 枠 1 件」という制約を、条件付きのユニークインデックスでそのまま書けるため）

## 開発の進め方

AI（Claude Code）と一緒に、次の流れで開発しています。

1. 何を作るかを [仕様書](docs/spec.md) に書き、決まっていないことは「未決定事項」として分けておく
2. 1 つの機能を 1 つの Pull request にして、AI に実装させる
3. 自動テスト（CI）と人のレビューで確認してからマージする

AI に守らせるルールは [CLAUDE.md](CLAUDE.md) に書いています。各 Pull request には「AI に任せたこと」「人が確認したこと」を記録しています。

## 開発環境の起動

必要なものは Docker Desktop だけです。PHP や Node を PC に入れる必要はありません。

### 初回

```bash
# 1. 設定ファイルを作る
cp .env.example .env

# 2. コンテナを作って起動する（初回は数分かかります）
docker compose up -d --build

# 3. ライブラリのインストール、暗号化キーの作成、テーブルの作成
docker compose exec app composer setup

# 4. 祝日の一覧を取り込む（内閣府のサイトから取得します）
docker compose exec app php artisan holidays:import
```

http://localhost:8000 を開くと画面が表示されます。

### 2 回目以降

```bash
docker compose up -d    # 起動
docker compose down     # 停止（データベースの中身は残ります）
```

### よく使うコマンド

| したいこと | コマンド |
|---|---|
| テスト | `docker compose exec app php artisan test` |
| コードの書き方をそろえる | `docker compose exec app ./vendor/bin/pint` |
| 静的解析（Larastan） | `docker compose exec app ./vendor/bin/phpstan analyse --memory-limit=1G` |
| 画面側のテスト | `docker compose exec node npm test` |
| 画面側の型の確認 | `docker compose exec node npm run type-check` |
| 画面側の間違いやすい書き方を探す | `docker compose exec node npm run lint` |
| 画面側のコードの見た目をそろえる | `docker compose exec node npm run format` |
| テーブルの変更を反映する | `docker compose exec app php artisan migrate` |
| 飼い主・スタッフのアカウントを作る | `docker compose exec app php artisan user:create` |
| 祝日の一覧を取り込む（年 1 回、2 月以降） | `docker compose exec app php artisan holidays:import` |
| PHP のライブラリを更新後に入れ直す | `docker compose exec app composer install` |
| 画面側のライブラリを追加する | `docker compose exec node npm install <名前>` |
| ログを見る | `docker compose logs -f` |

### コンテナの構成

| 名前 | 役割 | PC からの接続先 |
|---|---|---|
| `web` | nginx。ブラウザからのアクセスを受け、PHP の処理が必要なものを `app` に渡す | http://localhost:8000 |
| `app` | PHP-FPM。Laravel を動かす。`composer` と `artisan` もここで実行する | なし |
| `db` | PostgreSQL。開発用とテスト用（`testing`）のデータベースを分けている | `localhost:5433` |
| `node` | Vite。JavaScript / CSS を変換し、変更をすぐ画面に反映する | http://localhost:5173 （ブラウザが自動で使う） |

この構成は開発専用です。本番環境（デモ環境）の構成は別に用意します。
