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

$playerId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($playerId === null || $playerId === false) {
    http_response_code(400);
    $pageTitle = 'Қате сұраныс — Football Scouting Hub';
    require_once __DIR__ . '/includes/header.php';
    echo '<p>Ойыншы ID-і көрсетілмеген немесе қате.</p>';
    require_once __DIR__ . '/includes/footer.php';
    exit;
}

$currentUser = $_SESSION['user'] ?? null;
$errors = [];
$successMessage = '';

$allowedRecommendations = ['Бақылау', 'Ұсынылады', 'Қажет емес'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($currentUser === null) {
        $errors[] = 'Есеп қалдыру үшін жүйеге кіріңіз.';
    } else {
        $matchContext   = trim((string) ($_POST['match_context'] ?? ''));
        $technicalScore = filter_input(INPUT_POST, 'technical_score', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 10]]);
        $tacticalScore  = filter_input(INPUT_POST, 'tactical_score', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 10]]);
        $recommendation = trim((string) ($_POST['recommendation'] ?? 'Бақылау'));
        $comment        = trim((string) ($_POST['comment'] ?? ''));

        if ($matchContext === '' || mb_strlen($matchContext) > 150) {
            $errors[] = 'Матч контексін толтырыңыз (макс. 150 таңба).';
        }
        if ($technicalScore === null || $technicalScore === false) {
            $errors[] = 'Техникалық баға 1 мен 10 аралығында болуы керек.';
        }
        if ($tacticalScore === null || $tacticalScore === false) {
            $errors[] = 'Тактикалық баға 1 мен 10 аралығында болуы керек.';
        }
        if (!in_array($recommendation, $allowedRecommendations, true)) {
            $errors[] = 'Ұсыныс мәні қате таңдалған.';
        }
        if ($comment === '') {
            $errors[] = 'Скаут пікірін жазыңыз.';
        }

        if (empty($errors)) {
            $insertSql = '
                INSERT INTO scouting_reports
                    (player_id, user_id, match_context, technical_score, tactical_score, comment, recommendation)
                VALUES
                    (:player_id, :user_id, :match_context, :technical_score, :tactical_score, :comment, :recommendation)
            ';
            $insertStmt = $pdo->prepare($insertSql);
            $insertStmt->execute([
                ':player_id'       => $playerId,
                ':user_id'         => (int) $currentUser['id'],
                ':match_context'   => $matchContext,
                ':technical_score' => $technicalScore,
                ':tactical_score'  => $tacticalScore,
                ':comment'         => $comment,
                ':recommendation'  => $recommendation,
            ]);

            header("Location: player.php?id={$playerId}&created=1");
            exit;
        }
    }
}

if (isset($_GET['created']) && $_GET['created'] === '1') {
    $successMessage = 'Скауттық есеп сәтті сақталды.';
}

$playerStmt = $pdo->prepare('
    SELECT
        p.id,
        p.full_name,
        p.age,
        p.position,
        p.league,
        p.club,
        p.rating,
        p.photo_path,
        p.created_at,
        u.username AS added_by
    FROM players p
    LEFT JOIN users u ON u.id = p.created_by
    WHERE p.id = :id
    LIMIT 1
');
$playerStmt->execute([':id' => $playerId]);
$player = $playerStmt->fetch();

if (!$player) {
    http_response_code(404);
    $pageTitle = 'Ойыншы табылмады — Football Scouting Hub';
    require_once __DIR__ . '/includes/header.php';
    echo '<p>Мұндай ID-мен ойыншы табылмады.</p>';
    require_once __DIR__ . '/includes/footer.php';
    exit;
}

$reportsStmt = $pdo->prepare('
    SELECT
        sr.id,
        sr.match_context,
        sr.technical_score,
        sr.tactical_score,
        sr.comment,
        sr.recommendation,
        sr.created_at,
        u.username AS scout_name,
        u.role AS scout_role
    FROM scouting_reports sr
    INNER JOIN users u ON u.id = sr.user_id
    WHERE sr.player_id = :player_id
    ORDER BY sr.created_at DESC, sr.id DESC
');
$reportsStmt->execute([':player_id' => $playerId]);
$reports = $reportsStmt->fetchAll();

$avgTech = 0.0;
$avgTact = 0.0;
if (!empty($reports)) {
    $avgTech = array_sum(array_column($reports, 'technical_score')) / count($reports);
    $avgTact = array_sum(array_column($reports, 'tactical_score')) / count($reports);
}

$pageTitle = (string) $player['full_name'] . ' — Football Scouting Hub';
require_once __DIR__ . '/includes/header.php';

$photoPath = (string) ($player['photo_path'] ?? '');
$hasPhoto  = $photoPath !== '' && is_file(__DIR__ . '/' . ltrim($photoPath, '/'));
?>

<style>
    .back-link { display: inline-block; margin-bottom: 14px; color: #0284c7; text-decoration: none; font-weight: 600; }
    .player-box {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 10px;
        padding: 20px;
        display: flex;
        flex-wrap: wrap;
        gap: 20px;
        margin-bottom: 24px;
    }
    .player-avatar {
        width: 140px;
        height: 140px;
        border-radius: 10px;
        background: #e2e8f0;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 2rem;
        font-weight: 700;
        color: #334155;
        overflow: hidden;
        flex-shrink: 0;
    }
    .player-avatar img { width: 100%; height: 100%; object-fit: cover; }
    .player-info { flex: 1; min-width: 240px; }
    .player-info h1 { margin: 0 0 8px; font-size: 1.5rem; }
    .player-meta { color: #64748b; margin: 0 0 12px; font-size: 0.95rem; }
    .stats-row { display: flex; flex-wrap: wrap; gap: 12px; margin-top: 10px; }
    .stat-pill {
        background: #f1f5f9;
        border: 1px solid #cbd5e1;
        border-radius: 8px;
        padding: 8px 12px;
        font-size: 0.88rem;
    }
    .alert-ok { background: #dcfce7; color: #166534; padding: 12px; border-radius: 8px; margin-bottom: 16px; }
    .alert-err { background: #fee2e2; color: #991b1b; padding: 12px; border-radius: 8px; margin-bottom: 16px; }
    .report-card {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 10px;
        padding: 16px;
        margin-bottom: 12px;
    }
    .report-head { display: flex; justify-content: space-between; flex-wrap: wrap; gap: 8px; margin-bottom: 6px; }
    .form-box {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 10px;
        padding: 20px;
        margin-top: 20px;
    }
    .form-group { margin-bottom: 12px; }
    .form-group label { display: block; font-size: 0.85rem; font-weight: 600; margin-bottom: 4px; color: #334155; }
    .form-group input, .form-group select, .form-group textarea {
        width: 100%;
        padding: 8px 10px;
        border: 1px solid #cbd5e1;
        border-radius: 6px;
        font-size: 0.92rem;
        box-sizing: border-box;
    }
    .btn-submit {
        background: #0ea5e9;
        color: #ffffff;
        border: none;
        padding: 10px 16px;
        border-radius: 6px;
        font-weight: 600;
        cursor: pointer;
    }
    .btn-submit:hover { background: #0284c7; }
</style>

<a href="index.php" class="back-link">&larr; Каталогқа оралу</a>

<?php if ($successMessage !== ''): ?>
    <div class="alert-ok"><?= e($successMessage) ?></div>
<?php endif; ?>

<?php if (!empty($errors)): ?>
    <div class="alert-err">
        <ul style="margin:0; padding-left:18px;">
            <?php foreach ($errors as $err): ?>
                <li><?= e($err) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<section class="player-box">
    <div class="player-avatar">
        <?php if ($hasPhoto): ?>
            <img src="<?= e($photoPath) ?>" alt="<?= e((string) $player['full_name']) ?>">
        <?php else: ?>
            <?= e(mb_strtoupper(mb_substr((string) $player['full_name'], 0, 2))) ?>
        <?php endif; ?>
    </div>
    <div class="player-info">
        <h1><?= e((string) $player['full_name']) ?></h1>
        <p class="player-meta">
            <strong><?= e((string) $player['position']) ?></strong> ·
            <?= e((string) $player['club']) ?> (<?= e((string) $player['league']) ?>) ·
            <?= (int) $player['age'] ?> жас
        </p>
        <div class="stats-row">
            <div class="stat-pill">Рейтинг: <strong><?= number_format((float) $player['rating'], 1) ?> / 10.0</strong></div>
            <div class="stat-pill">Есептер саны: <strong><?= count($reports) ?></strong></div>
            <?php if (!empty($reports)): ?>
                <div class="stat-pill">Орташа техника: <strong><?= number_format($avgTech, 1) ?>/10</strong></div>
                <div class="stat-pill">Орташа тактика: <strong><?= number_format($avgTact, 1) ?>/10</strong></div>
            <?php endif; ?>
        </div>
    </div>
</section>

<section>
    <h2>Скауттық есептер (<?= count($reports) ?>)</h2>

    <?php if (empty($reports)): ?>
        <p style="color:#64748b;">Бұл ойыншы бойынша әлі есеп жазылмаған.</p>
    <?php else: ?>
        <?php foreach ($reports as $report): ?>
            <article class="report-card">
                <div class="report-head">
                    <div>
                        <strong><?= e((string) $report['scout_name']) ?></strong>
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

<section class="form-box">
    <h3>Жаңа скауттық есеп қалдыру</h3>
    <?php if ($currentUser === null): ?>
        <p style="color:#64748b; margin:0;">
            Есеп қалдыру үшін <a href="login.php">жүйеге кіріңіз</a> немесе <a href="register.php">тіркеліңіз</a>.
        </p>
    <?php else: ?>
        <form method="POST" action="player.php?id=<?= (int) $playerId ?>">
            <div class="form-group">
                <label for="match_context">Матч / Контекст</label>
                <input type="text" id="match_context" name="match_context" maxlength="150" required
                       value="<?= e((string) ($_POST['match_context'] ?? '')) ?>"
                       placeholder="Мысалы: Arsenal vs Chelsea, 24-тур">
            </div>
            <div style="display:grid; grid-template-columns:1fr 1fr; gap:12px;">
                <div class="form-group">
                    <label for="technical_score">Техникалық баға (1–10)</label>
                    <input type="number" id="technical_score" name="technical_score" min="1" max="10" required
                           value="<?= e((string) ($_POST['technical_score'] ?? '8')) ?>">
                </div>
                <div class="form-group">
                    <label for="tactical_score">Тактикалық баға (1–10)</label>
                    <input type="number" id="tactical_score" name="tactical_score" min="1" max="10" required
                           value="<?= e((string) ($_POST['tactical_score'] ?? '8')) ?>">
                </div>
            </div>
            <div class="form-group">
                <label for="recommendation">Ұсыныс</label>
                <select id="recommendation" name="recommendation">
                    <?php foreach ($allowedRecommendations as $rec): ?>
                        <?php $selectedRec = (string) ($_POST['recommendation'] ?? 'Бақылау'); ?>
                        <option value="<?= e($rec) ?>" <?= $selectedRec === $rec ? 'selected' : '' ?>>
                            <?= e($rec) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label for="comment">Пікір (күшті және әлсіз жақтары)</label>
                <textarea id="comment" name="comment" rows="4" required
                          placeholder="Ойыншының алаңдағы қозғалысы, пас дәлдігі, қорғаныс пен шабуылдағы әрекеттері..."><?= e((string) ($_POST['comment'] ?? '')) ?></textarea>
            </div>
            <button type="submit" class="btn-submit">Есепті сақтау</button>
        </form>
    <?php endif; ?>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>