# CLAUDE.md

このリポジトリで作業する Claude Code 向けのガイド。

## プロジェクト概要

動物病院の診察予約アプリ。飼い主が Web から予約し、病院スタッフが管理画面で予約表・電話予約の代理登録・臨時休診日を扱う。

- バックエンド: Laravel 13（PHP 8.5）
- フロントエンド: Vue 3 + TypeScript（Vite）の SPA（未導入）
- 仕様: `docs/spec.md`

## 現在の状態

- `composer create-project` で作った Laravel 13 の初期状態に、ドキュメントを足しただけ。
- **Docker の開発環境はまだない**（次の PR で作る）。できたら、この章と「実行環境」の章を更新する。
- Vue / TypeScript はまだ入れていない。

## 実行環境

- ホスト（Windows）には PHP も Node も入っていない。**ホストに PHP や Node をインストールしないこと。** composer・artisan・npm はすべて Docker コンテナの中で実行する。
- Windows のフォルダをコンテナに直接マウントすると、ファイルの読み書きが非常に遅い（`composer install` の展開がタイムアウトした）。`vendor` と `node_modules` は Docker の名前付きボリュームに置く方針。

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
- 機能を追加・変更するときはテストも書く（PHPUnit。`tests/Feature` に API 単位で置く）。

## 決まっている技術方針

- **認証**: Laravel Sanctum の SPA 認証（Cookie のセッション）。JWT やトークンを `localStorage` に置く方式は使わない。
- **日時**: 予約に関わる日付・時刻の判定はすべて日本時間（Asia/Tokyo）で行う。
- **構成**: Laravel 13 の標準構成に従う。ミドルウェアやルートの設定は `bootstrap/app.php` で行い、`app/Http/Kernel.php` や `RouteServiceProvider` のような古い構成のファイルは作らない。
- **Laravel Boost**: Laravel が自動で入れた Boost 用の `CLAUDE.md` / `AGENTS.md` は、この文書に置き換えた。Boost を導入するかは未定（導入するときはユーザーに確認する）。
