<?php

declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$pageTitle = $pageTitle ?? 'Football Scouting Hub';
$currentUser = $_SESSION['user'] ?? null;
?>
<!DOCTYPE html>
<html lang="kk">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?></title>
    <style>
        body {
            font-family: Arial, sans-serif;
            margin: 0;
            background: #f5f7fa;
            color: #1e293b;
        }
        header {
            background: #0f172a;
            color: #ffffff;
            padding: 14px 24px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        header a {
            color: #e2e8f0;
            text-decoration: none;
            margin-right: 16px;
            font-size: 14px;
        }
        header a:hover {
            color: #38bdf8;
        }
        main {
            max-width: 1140px;
            margin: 24px auto;
            padding: 0 20px;
        }
        footer {
            max-width: 1140px;
            margin: 40px auto 24px;
            padding: 16px 20px 0;
            border-top: 1px solid #cbd5e1;
            color: #64748b;
            font-size: 13px;
            text-align: center;
        }
    </style>
</head>
<body>
<header>
    <div>
        <a href="index.php"><strong>Football Scouting Hub</strong></a>
        <a href="index.php">Ойыншылар</a>
        <?php if ($currentUser !== null): ?>
            <a href="manage_player.php">Ойыншы қосу</a>
            <a href="profile.php">Кабинет (<?= htmlspecialchars((string) $currentUser['username'], ENT_QUOTES, 'UTF-8') ?>)</a>
        <?php endif; ?>
    </div>
    <div>
        <?php if ($currentUser !== null): ?>
            <a href="logout.php">Шығу</a>
        <?php else: ?>
            <a href="login.php">Кіру</a>
            <a href="register.php">Тіркелу</a>
        <?php endif; ?>
    </div>
</header>
<main>