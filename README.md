# 🏢 PHP会社経営シミュレーション（組織マネジメント＆ランキング機能付き）

PHPとMySQLで構築した、ブラウザ上で遊べるWebベースの会社経営シミュレーションゲームです。
プレイヤーは社長となり、「採用」「広告」「設備投資」のバランスを取りながら、12ヶ月間生存し、資金1,000万円の達成を目指します。
<img width="1918" height="986" alt="スクリーンショット 2026-05-22 035640" src="https://github.com/user-attachments/assets/a235e6d3-6265-4297-b9fb-23c753f8d8d8" />

## 🚀 特徴と実装した機能

* **セッションによる状態管理**: `$_SESSION` を用いて、リロードやターン進行時にもゲームのステータス（月数、資金、知名度など）を正確に維持。
* **データ構造化（多次元配列）**: 社員一人ひとりが個別のステータスを持つ設計。`array_column` や `array_sum` を用いて組織全体の数値を動的に集計。
* **人事システム（ガチャ要素）**: 採用時にランダムな名前と能力（技術力・営業力）を持つ社員が生成され、組織の強みが変化。
* **シナジーロジック（経営バランス）**: 
  * 営業力の合計値 ＝ 毎月の知名度自動アップ
  * 技術力の合計値 × 知名度 ＝ 基礎売上
  * 機材投資レベル ＝ 売上に対する複利的な倍率補正（`pow` 関数による乗算）
* **MySQLによる永続化＆ランキング**: 
  * PDOとプリペアドステートメントを用いたセキュアなデータ挿入（SQLインジェクション対策）。
  * クリアまたは倒産時に最終スコアを保存し、歴代トップ10の「社長ランキング」を常時表示。
* **二重送信防止**: `header("Location: ...")` によるリダイレクト処理（PRGパターン）を導入し、ブラウザのリロードによる誤動作を防止。

## 🛠️ 開発環境（動作確認済み）

* **言語**: PHP 8.x
* **データベース**: MySQL 8.x
* **環境ツール**: XAMPP v3.3.0 (Apache, MySQL)
* **管理ツール**: phpMyAdmin

## 📦 セットアップ・起動方法

### 1. データベースの準備
phpMyAdmin等で、以下のSQLを実行してデータベースとテーブルを作成します。

```sql
CREATE DATABASE IF NOT EXISTS management_game CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
USE management_game;

CREATE TABLE IF NOT EXISTS rankings (
    id INT AUTO_INCREMENT PRIMARY KEY,
    company_name VARCHAR(50) NOT NULL,
    final_money BIGINT NOT NULL,
    achieved_month INT NOT NULL,
    status VARCHAR(20) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
2. 環境設定
game.php の上部にあるデータベース接続情報を、ご自身の環境に合わせて書き換えてください。
※MySQLのポート番号を変更している場合（例: 3307）は、ホスト名を以下のように指定します。

PHP
$db_host = 'localhost:3307'; // 環境に応じて変更
$db_name = 'management_game';
$db_user = 'root';
$db_pass = '';
3. ゲームの実行
XAMPP等で Apache / MySQL を起動し、ブラウザから該当ファイルへアクセスします。
http://localhost/（保存先フォルダ）/game.php

📊 ゲームルール・戦略
勝利条件: 12ヶ月目終了時点で、資金 1,000万円 以上を達成。

敗北条件: 途中で資金が 0円以下 になる（黒字倒産含む資金ショート）。

戦略のヒント: 序盤に営業力を高めて「知名度」の地盤を作り、中盤に「機材投資」の倍率を乗せ、即戦力の「技術者」を投入することで、終盤に爆発的な売上を叩き出すことが可能です。
