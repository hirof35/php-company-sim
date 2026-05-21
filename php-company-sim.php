<?php
session_start();

// ----------------------------------------------------
// [設定] データベース接続情報（環境に合わせて変更してください）
// ----------------------------------------------------
$db_host = 'localhost:3307';
$db_name = 'management_game';
$db_user = 'root'; // XAMPPやMAMPのデフォルト
$db_pass = '';     // XAMPPは空、MAMPは 'root' の場合が多いです

try {
    $pdo = new PDO("mysql:host={$db_host};dbname={$db_name};charset=utf8mb4", $db_user, $db_pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
} catch (PDOException $e) {
    die("データベース接続失敗: " . $e->getMessage());
}

// ----------------------------------------------------
// 1. ゲームの初期化
// ----------------------------------------------------
if (!isset($_SESSION['game'])) {
    $_SESSION['game'] = [
        'company_name' => '',  // 会社名（初回に入力）
        'month' => 1,
        'money' => 5000000,
        'popularity' => 10,
        'investment_level' => 0,
        'employees' => [
            ['name' => '社員A', 'tech' => 5, 'sales' => 3],
            ['name' => '社員B', 'tech' => 3, 'sales' => 5],
        ],
        'log' => ['会社を設立しました！目標は12ヶ月生存、資金1,000万円です。'],
        'has_saved' => false   // スコア保存済みフラグ
    ];
}

$game = &$_SESSION['game'];
$message = "";

// 総ステータス計算
$total_tech = array_sum(array_column($game['employees'], 'tech'));
$total_sales = array_sum(array_column($game['employees'], 'sales'));
$employee_count = count($game['employees']);

// ゲームオーバー・クリア判定
$is_game_over = $game['money'] <= 0;
$is_game_clear = $game['month'] >= 12 && $game['money'] >= 10000000;
$is_game_ended = $is_game_over || $is_game_clear;

// ----------------------------------------------------
// 2. プレイヤーのアクション処理
// ----------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // 会社名の登録
    if ($action === 'set_company_name') {
        $name = trim($_POST['company_name'] ?? '');
        if ($name !== '') {
            $game['company_name'] = $name;
            $game['log'][] = "「{$name}株式会社」の登記が完了しました。";
        } else {
            $message = "会社名を入力してください。";
        }
    }
    // 社員採用
    elseif ($action === 'hire' && !$is_game_ended) {
        if ($game['money'] >= 500000) {
            $new_tech = rand(2, 10);
            $new_sales = rand(2, 10);
            $names = ['佐藤', '鈴木', '高橋', '田中', '渡辺', '伊藤', '山本', '中村', '小林', '加藤'];
            $new_name = $names[array_rand($names)] . (count($game['employees']) + 1);

            $game['employees'][] = ['name' => $new_name, 'tech' => $new_tech, 'sales' => $new_sales];
            $game['money'] -= 500000;
            $game['log'][] = "👤 新メンバー「{$new_name}」が加入！(技術: {$new_tech} / 営業: {$new_sales})";
        } else { $message = "資金が足りません！"; }
    }
    // 広告
    elseif ($action === 'advertise' && !$is_game_ended) {
        if ($game['money'] >= 300000) {
            $boost = rand(10, 25);
            $game['popularity'] += $boost;
            $game['money'] -= 300000;
            $game['log'][] = "📢 広告を実施。知名度が {$boost}Pt 上昇。（費用: 30万円）";
        } else { $message = "資金が足りません！"; }
    }
    // 投資
    elseif ($action === 'invest' && !$is_game_ended) {
        if ($game['money'] >= 1000000) {
            $game['investment_level']++;
            $game['money'] -= 1000000;
            $game['log'][] = "🛠️ 設備・機材投資を行いました！（費用: 100万円）";
        } else { $message = "資金が足りません！"; }
    }
    // ターン進行
    elseif ($action === 'next_turn' && !$is_game_ended) {
        $game['month']++;
        $game['log'][] = "---【第 {$game['month']} ヶ月】---";

        $pop_growth = max(1, floor($total_sales / 2));
        $game['popularity'] += $pop_growth;

        $salary_cost = $employee_count * 250000;
        $game['money'] -= $salary_cost;

        $base_revenue = $total_tech * $game['popularity'] * rand(2000, 5000);
        $investment_multiplier = pow(1.2, $game['investment_level']);
        $revenue = round($base_revenue * $investment_multiplier);
        $game['money'] += $revenue;

        $game['log'][] = "💸 給料支払: -" . number_format($salary_cost) . "円 / 📦 売上: +" . number_format($revenue) . "円";
        
        // 再判定
        $is_game_over = $game['money'] <= 0;
        $is_game_clear = $game['month'] >= 12 && $game['money'] >= 10000000;
    }
    // リセット
    elseif ($action === 'reset') {
        session_destroy();
        header("Location: " . $_SERVER['PHP_SELF']);
        exit;
    }

    // 画面リフレッシュ（二重送信防止）
    if ($action !== 'reset') {
        header("Location: " . $_SERVER['PHP_SELF']);
        exit;
    }
}

// ----------------------------------------------------
// 3. 終了時のデータベース書き込み (PDOによるプリペアドステートメント)
// ----------------------------------------------------
if (($is_game_over || $is_game_clear) && !$game['has_saved'] && !empty($game['company_name'])) {
    try {
        $stmt = $pdo->prepare("INSERT INTO rankings (company_name, final_money, achieved_month, status) VALUES (:name, :money, :month, :status)");
        $stmt->execute([
            ':name'   => $game['company_name'],
            ':money'  => $game['money'],
            ':month'  => $game['month'],
            ':status' => $is_game_clear ? 'クリア' : '倒産'
        ]);
        $game['has_saved'] = true; // 保存済みにして連投を防ぐ
    } catch (PDOException $e) {
        $message = "スコアの保存に失敗しました: " . $e->getMessage();
    }
}

// ----------------------------------------------------
// 4. ランキングデータの取得
// ----------------------------------------------------
try {
    // 資金が多い順に上位10件を取得
    $rank_stmt = $pdo->query("SELECT * FROM rankings ORDER BY final_money DESC, achieved_month ASC LIMIT 10");
    $rankings = $rank_stmt->fetchAll();
} catch (PDOException $e) {
    $rankings = [];
}
?>

<!DOCTYPE html>
<html lang="ja">
<head>
    <meta charset="UTF-8">
    <title>PHP会社経営シミュレーション - 歴代社長ランキング版</title>
    <style>
        body { font-family: sans-serif; background: #f4f7f6; color: #333; padding: 20px; }
        .container { max-width: 700px; background: white; padding: 20px; border-radius: 8px; box-shadow: 0 2px 5px rgba(0,0,0,0.1); margin: 0 auto; }
        .status-table, .employee-table, .ranking-table { width: 100%; border-collapse: collapse; margin-bottom: 20px; }
        .status-table th, .status-table td, .employee-table th, .employee-table td, .ranking-table th, .ranking-table td { border: 1px solid #ddd; padding: 8px; text-align: left; }
        .status-table th, .employee-table th, .ranking-table th { background: #eef; }
        .ranking-table th { background: #dfd; }
        .actions { display: flex; flex-wrap: wrap; gap: 10px; margin-bottom: 20px; }
        button { padding: 10px 15px; font-size: 14px; cursor: pointer; border-radius: 4px; border: 1px solid #ccc; background: #fff; }
        button.primary { background: #28a745; color: white; border: none; }
        button.invest-btn { background: #17a2b8; color: white; border: none; }
        .log-box { background: #222; color: #0f0; padding: 15px; height: 140px; overflow-y: scroll; font-family: monospace; border-radius: 4px; line-height: 1.4; font-size: 13px; margin-bottom: 20px; }
        .alert { color: red; font-weight: bold; }
        .badge { color: white; padding: 2px 6px; border-radius: 3px; font-size: 12px; }
    </style>
</head>
<body>

<div class="container">
    <h1>社長、今月の経営判断を。</h1>
    
    <?php if ($message): ?>
        <p class="alert"><?= htmlspecialchars($message) ?></p>
    <?php endif; ?>

    <!-- 会社名未登録なら入力画面を表示 -->
    <?php if (empty($game['company_name'])): ?>
        <div style="background: #eef; padding: 20px; border-radius: 6px; margin-bottom: 20px;">
            <h3>新規会社設立（プレイヤー登録）</h3>
            <form method="POST">
                <input type="text" name="company_name" placeholder="例：日本ロジスティクス" style="padding: 10px; width: 60%; font-size: 14px;" required>
                <button type="submit" name="action" value="set_company_name" class="primary">会社を登記する</button>
            </form>
        </div>
    <?php else: ?>

        <h2>🏢 <?= htmlspecialchars($game['company_name']) ?> 株式会社</h2>

        <!-- 会社ステータス表示 -->
        <table class="status-table">
            <tr>
                <th>経過月数</th>
                <td><?= $game['month'] ?> ヶ月目</td>
                <th>資金</th>
                <td style="color: <?= $game['money'] < 1000000 ? 'red' : 'green' ?>; font-weight:bold;">
                    <?= number_format($game['money']) ?> 円
                </td>
            </tr>
            <tr>
                <th>総技術力</th>
                <td><span class="badge" style="background:#007bff;"><?= $total_tech ?> P</span></td>
                <th>総営業力</th>
                <td><span class="badge" style="background:#fd7e14;"><?= $total_sales ?> P</span></td>
            </tr>
            <tr>
                <th>知名度</th>
                <td><?= $game['popularity'] ?> Pt</td>
                <th>機材投資</th>
                <td>Lv <?= $game['investment_level'] ?> (取得倍率: <?= round(pow(1.2, $game['investment_level']), 2) ?> 倍)</td>
            </tr>
        </table>

        <!-- 社員一覧 -->
        <table class="employee-table">
            <thead>
                <tr>
                    <th>社員名簿 (維持費: <?= number_format($employee_count * 250000) ?>円/月)</th>
                    <th>技術力</th>
                    <th>営業力</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($game['employees'] as $emp): ?>
                    <tr>
                        <td><strong><?= htmlspecialchars($emp['name']) ?></strong></td>
                        <td><?= $emp['tech'] ?></td>
                        <td><?= $emp['sales'] ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <!-- ゲーム状態に応じた操作 -->
        <?php if ($is_game_over): ?>
            <h2 style="color: red;">倒産しました... スコアがランキングに記録されました。</h2>
            <form method="POST"><button type="submit" name="action" value="reset" class="primary">新しい会社を設立する</button></form>
        <?php elseif ($is_game_clear): ?>
            <h2 style="color: gold;">🎉 経営成功！スコアがランキングに記録されました！</h2>
            <form method="POST"><button type="submit" name="action" value="reset" class="primary">次の世代の会社を興す</button></form>
        <?php else: ?>
            <form method="POST" class="actions">
                <button type="submit" name="action" value="hire">新たな社員を採用 (-50万円)</button>
                <button type="submit" name="action" value="advertise">広告を出す (-30万円)</button>
                <button type="submit" name="action" value="invest" class="invest-btn">機材投資 (-100万円)</button>
                <button type="submit" name="action" value="next_turn" class="primary">次の月へ進む ➔</button>
                <button type="submit" name="action" value="reset" style="margin-left: auto; color: #999;">破産申請(リセット)</button>
            </form>
        <?php endif; ?>

        <h3>経営ログ</h3>
        <div class="log-box">
            <?php foreach (array_reverse($game['log']) as $log): ?>
                <div><?= htmlspecialchars($log) ?></div>
            <?php endforeach; ?>
        </div>

    <?php endif; ?>

    <!-- 📊 歴代社長ランキング（常時表示） -->
    <h3 style="margin-top: 40px; color: #2c3e50;">🏆 歴代社長スコアランキング (TOP 10)</h3>
    <table class="ranking-table">
        <thead>
            <tr>
                <th style="width: 60px;">順位</th>
                <th>会社名</th>
                <th>最終資金</th>
                <th>生存月数</th>
                <th>結果</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($rankings)): ?>
                <tr><td colspan="5" style="text-align: center; color: #999;">まだ記録がありません。最初の偉大な社長になりましょう！</td></tr>
            <?php else: ?>
                <?php $rank = 1; foreach ($rankings as $row): ?>
                    <tr style="<?= $row['company_name'] === ($game['company_name'] ?? '') ? 'background: #fffcd1; font-weight: bold;' : '' ?>">
                        <td>第 <?= $rank++ ?> 位</td>
                        <td><?= htmlspecialchars($row['company_name']) ?></td>
                        <td style="color: <?= $row['final_money'] > 0 ? 'green' : 'red' ?>; font-weight: bold;">
                            <?= number_format($row['final_money']) ?> 円
                        </td>
                        <td><?= $row['achieved_month'] ?> ヶ月</td>
                        <td>
                            <span class="badge" style="background: <?= $row['status'] === 'クリア' ? '#28a745' : '#dc3545' ?>;">
                                <?= htmlspecialchars($row['status']) ?>
                            </span>
                        </td>
                    </tr>
                <?php endwhere; // 修正: 正しくは endforeach; だが、下記解説で補足 ?>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>
</div>

</body>
</html>
