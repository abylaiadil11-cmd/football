<?php

declare(strict_types=1);

require_once __DIR__ . '/config/db.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function e(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

$currentUser = $_SESSION['user'] ?? null;
if ($currentUser === null) {
    header('Location: login.php');
    exit;
}

$userId = (int) $currentUser['id'];

// Актуальные данные пользователя из БД
$userStmt = $pdo->prepare('
    SELECT id, username, email, role, created_at
    FROM users
    WHERE id = :id
    LIMIT 1
');
$userStmt->execute([':id' => $userId]);
$userProfile = $userStmt->fetch();

if (!$userProfile) {
    $_SESSION = [];
    session_destroy();
    header('Location: login.php');
    exit;
}

// Отчёты текущего пользователя с данными игроков
$reportsStmt = $pdo->prepare('
    SELECT
        sr.id,
        sr.player_id,
        sr.match_context,
        sr.technical_score,
        sr.tactical_score,
        sr.comment,
        sr.recommendation,
        sr.created_at,
        p.full_name AS player_name,
        p.position AS player_position,
        p.club AS player_club
    FROM scouting_reports sr
    INNER JOIN players p ON p.id = sr.player_id
    WHERE sr.user_id = :user_id
    ORDER BY sr.created_at DESC, sr.id DESC
');
$reportsStmt->execute([':user_id' => $userId]);
$reports = $reportsStmt->fetchAll();

$totalReports = count($reports);
$avgTech = 0.0;
$avgTact = 0.0;

if ($totalReports > 0) {
    $avgTech = array_sum(array_column($reports, 'technical_score')) / $totalReports;
    $avgTact = array_sum(array_column($reports, 'tactical_score')) / $totalReports;
}

$pageTitle = 'Кабинет скаута — Football Scouting Hub';
require_once __DIR__ . '/includes/header.php';
?>

<style>
    .profile-card {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 10px;
        padding: 20px;
        margin-bottom: 24px;
    }
    .profile-card h1 {
        margin: 0 0 8px;
        font-size: 1.5rem;
    }
    .profile-meta {
        color: #64748b;
        margin: 0 0 14px;
        font-size: 0.92rem;
    }
    .profile-actions {
        display: flex;
        flex-wrap: wrap;
        gap: 10px;
        margin-bottom: 14px;
    }
    .btn-link {
        display: inline-block;
        background: #0ea5e9;
        color: #ffffff;
        text-decoration: none;
        padding: 8px 14px;
        border-radius: 6px;
        font-size: 0.9rem;
        font-weight: 600;
    }
    .btn-link:hover {
        background: #0284c7;
    }
    .btn-logout {
        display: inline-block;
        background: #f1f5f9;
        color: #334155;
        border: 1px solid #cbd5e1;
        text-decoration: none;
        padding: 8px 14px;
        border-radius: 6px;
        font-size: 0.9rem;
        font-weight: 600;
    }
    .btn-logout:hover {
        background: #e2e8f0;
    }
    .stats-row {
        display: flex;
        flex-wrap: wrap;
        gap: 12px;
    }
    .stat-pill {
        background: #f8fafc;
        border: 1px solid #cbd5e1;
        border-radius: 8px;
        padding: 8px 12px;
        font-size: 0.88rem;
    }
    .report-card {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 10px;
        padding: 16px;
        margin-bottom: 12px;
    }
    .report-head {
        display: flex;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 8px;
        margin-bottom: 6px;
    }
    .report-head a {
        color: #0284c7;
        text-decoration: none;
        font-weight: 700;
    }
    .report-head a:hover {
        text-decoration: underline;
    }
</style>

<section class="profile-card">
    <h1><?= e((string) $userProfile['username']) ?></h1>
    <p class="profile-meta">
        Роль: <strong><?= e((string) $userProfile['role']) ?></strong> ·
        Email: <strong><?= e((string) $userProfile['email']) ?></strong> ·
        Регистрация: <?= e((string) $userProfile['created_at']) ?>
    </p>

    <div class="profile-actions">
        <a href="manage_player.php" class="btn-link">+ Добавить игрока</a>
        <a href="index.php" class="btn-logout">Каталог игроков</a>
        <a href="logout.php" class="btn-logout">Выйти</a>
    </div>

    <div class="stats-row">
        <div class="stat-pill">Всего отчётов: <strong><?= $totalReports ?></strong></div>
        <?php if ($totalReports > 0): ?>
            <div class="stat-pill">Средняя техника: <strong><?= number_format($avgTech, 1) ?>/10</strong></div>
            <div class="stat-pill">Средняя тактика: <strong><?= number_format($avgTact, 1) ?>/10</strong></div>
        <?php endif; ?>
    </div>
</section>

<section>
    <h2>Мои скаутские отчёты (<?= $totalReports ?>)</h2>

    <?php if ($totalReports === 0): ?>
        <p style="color:#64748b;">
            Вы пока не оставили ни одного отчёта. Откройте <a href="index.php">каталог игроков</a> и перейдите в карточку нужного футболиста.
        </p>
    <?php else: ?>
        <?php foreach ($reports as $report): ?>
            <article class="report-card">
                <div class="report-head">
                    <div>
                        <a href="player.php?id=<?= (int) $report['player_id'] ?>">
                            <?= e((string) $report['player_name']) ?>
                        </a>
                        <span>(<?= e((string) $report['player_position']) ?>, <?= e((string) $report['player_club']) ?>)</span>
                        <span>— <?= e((string) $report['match_context']) ?></span>
                    </div>
                    <span><strong><?= e((string) $report['recommendation']) ?></strong></span>
                </div>
                <div style="font-size:0.85rem; color:#64748b; margin-bottom:8px;">
                    Техника: <strong><?= (int) $report['technical_score'] ?>/10</strong> ·
                    Тактика: <strong><?= (int) $report['tactical_score'] ?>/10</strong> ·
                    <?= e((string) $report['created_at']) ?>
                </div>
                <p style="margin:0;"><?= nl2br(e((string) $report['comment'])) ?></p>
            </article>
        <?php endforeach; ?>
    <?php endif; ?>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>