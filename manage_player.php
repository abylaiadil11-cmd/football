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

$allowedPositions = [
    'Қорғаушы',
    'Орталық жартылай қорғаушы',
    'Вингер',
    'Шабуылшы',
    'Қақпашы',
];

$uploadDirRel = 'uploads/players';
$uploadDirAbs = __DIR__ . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'players';

$editId = null;
if (isset($_GET['id'])) {
    $parsedId = filter_var($_GET['id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($parsedId === false) {
        http_response_code(400);
        $pageTitle = 'Қате сұраныс — Football Scouting Hub';
        require_once __DIR__ . '/includes/header.php';
        echo '<p>Ойыншы ID-і қате көрсетілген.</p>';
        require_once __DIR__ . '/includes/footer.php';
        exit;
    }
    $editId = (int) $parsedId;
}

$player = null;
if ($editId !== null) {
    $stmt = $pdo->prepare('SELECT * FROM players WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $editId]);
    $player = $stmt->fetch();

    if (!$player) {
        http_response_code(404);
        $pageTitle = 'Ойыншы табылмады — Football Scouting Hub';
        require_once __DIR__ . '/includes/header.php';
        echo '<p>Өңдеуге арналған ойыншы табылмады.</p>';
        require_once __DIR__ . '/includes/footer.php';
        exit;
    }
}

$errors = [];

/**
 * Ойыншы суретін қауіпсіз жүктеу
 *
 * @param array<string, mixed>|null $file
 * @param array<int, string> $errors
 * @return array{0: ?string, 1: bool} [салыстырмалы_жол, файл_таңдалды_ма]
 */
function handlePlayerPhotoUpload(?array $file, string $uploadDirRel, string $uploadDirAbs, array &$errors): array
{
    if ($file === null || !isset($file['error']) || (int) $file['error'] === UPLOAD_ERR_NO_FILE) {
        return [null, false];
    }

    if ((int) $file['error'] !== UPLOAD_ERR_OK) {
        $errors[] = 'Суретті жүктеу кезінде қате пайда болды.';
        return [null, true];
    }

    $maxBytes = 3 * 1024 * 1024; // 3 МБ
    if ((int) $file['size'] <= 0 || (int) $file['size'] > $maxBytes) {
        $errors[] = 'Сурет көлемі 3 МБ-тан аспауы керек.';
        return [null, true];
    }

    $tmpName = (string) ($file['tmp_name'] ?? '');
    if ($tmpName === '' || !is_uploaded_file($tmpName)) {
        $errors[] = 'Жүктелген файл тексерілмеді.';
        return [null, true];
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime  = (string) $finfo->file($tmpName);

    $mimeToExt = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
    ];

    if (!isset($mimeToExt[$mime])) {
        $errors[] = 'Тек JPG, PNG немесе WEBP форматындағы суреттерге рұқсат етіледі.';
        return [null, true];
    }

    if (!is_dir($uploadDirAbs) && !mkdir($uploadDirAbs, 0775, true) && !is_dir($uploadDirAbs)) {
        $errors[] = 'Сурет сақталатын uploads/players папкасын құру мүмкін болмады.';
        return [null, true];
    }

    $ext      = $mimeToExt[$mime];
    $fileName = 'player_' . bin2hex(random_bytes(8)) . '.' . $ext;
    $destAbs  = $uploadDirAbs . DIRECTORY_SEPARATOR . $fileName;

    if (!move_uploaded_file($tmpName, $destAbs)) {
        $errors[] = 'Суретті uploads/players папкасына сақтау сәтсіз аяқталды.';
        return [null, true];
    }

    return [$uploadDirRel . '/' . $fileName, true];
}

function deleteOldPhoto(?string $relPath, string $projectRoot): void
{
    if ($relPath === null || $relPath === '') {
        return;
    }
    $cleanRel = ltrim(str_replace(['\\', '/'], DIRECTORY_SEPARATOR, $relPath), DIRECTORY_SEPARATOR);
    if (!str_starts_with($cleanRel, 'uploads' . DIRECTORY_SEPARATOR . 'players' . DIRECTORY_SEPARATOR)) {
        return;
    }
    $absPath = $projectRoot . DIRECTORY_SEPARATOR . $cleanRel;
    if (is_file($absPath)) {
        @unlink($absPath);
    }
}

// Ойыншыны жою (POST action=delete)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (string) ($_POST['action'] ?? '') === 'delete') {
    $deleteId = filter_input(INPUT_POST, 'player_id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($deleteId === null || $deleteId === false) {
        $errors[] = 'Жоюға арналған ойыншы ID-і қате.';
    } else {
        $findStmt = $pdo->prepare('SELECT id, photo_path FROM players WHERE id = :id LIMIT 1');
        $findStmt->execute([':id' => $deleteId]);
        $target = $findStmt->fetch();

        if (!$target) {
            $errors[] = 'Жойылатын ойыншы табылмады.';
        } else {
            $delStmt = $pdo->prepare('DELETE FROM players WHERE id = :id');
            $delStmt->execute([':id' => $deleteId]);
            deleteOldPhoto((string) ($target['photo_path'] ?? ''), __DIR__);

            header('Location: index.php?deleted=1');
            exit;
        }
    }
}

// Форма деректерінің бастапқы мәндері
$formValues = [
    'full_name' => (string) ($player['full_name'] ?? ''),
    'age'       => isset($player['age']) ? (string) $player['age'] : '20',
    'position'  => (string) ($player['position'] ?? $allowedPositions[0]),
    'league'    => (string) ($player['league'] ?? ''),
    'club'      => (string) ($player['club'] ?? ''),
    'rating'    => isset($player['rating']) ? (string) $player['rating'] : '7.5',
];

// Ойыншыны қосу немесе жаңарту (POST action=save)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (string) ($_POST['action'] ?? 'save') === 'save') {
    $formValues['full_name'] = trim((string) ($_POST['full_name'] ?? ''));
    $formValues['age']       = trim((string) ($_POST['age'] ?? ''));
    $formValues['position']  = trim((string) ($_POST['position'] ?? ''));
    $formValues['league']    = trim((string) ($_POST['league'] ?? ''));
    $formValues['club']      = trim((string) ($_POST['club'] ?? ''));
    $formValues['rating']    = trim((string) ($_POST['rating'] ?? ''));

    $age = filter_var($formValues['age'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 14, 'max_range' => 50]]);
    $ratingRaw = str_replace(',', '.', $formValues['rating']);
    $rating = is_numeric($ratingRaw) ? (float) $ratingRaw : null;

    if ($formValues['full_name'] === '' || mb_strlen($formValues['full_name']) > 120) {
        $errors[] = 'Ойыншының аты-жөнін енгізіңіз (макс. 120 таңба).';
    }
    if ($age === false) {
        $errors[] = 'Жасы 14 пен 50 аралығындағы бүтін сан болуы керек.';
    }
    if (!in_array($formValues['position'], $allowedPositions, true)) {
        $errors[] = 'Позиция қате таңдалған.';
    }
    if ($formValues['league'] === '' || mb_strlen($formValues['league']) > 100) {
        $errors[] = 'Лига атауын енгізіңіз (макс. 100 таңба).';
    }
    if ($formValues['club'] === '' || mb_strlen($formValues['club']) > 100) {
        $errors[] = 'Клуб атауын енгізіңіз (макс. 100 таңба).';
    }
    if ($rating === null || is_nan($rating) || is_infinite($rating) || $rating < 0.0 || $rating > 10.0) {
        $errors[] = 'Рейтинг 0.0 мен 10.0 аралығында болуы керек.';
    }

    [$uploadedPhotoRel, $photoAttempted] = handlePlayerPhotoUpload(
        $_FILES['photo'] ?? null,
        $uploadDirRel,
        $uploadDirAbs,
        $errors
    );

    if (empty($errors)) {
        $ratingRounded = round((float) $rating, 1);

        if ($editId !== null && $player !== null) {
            $newPhotoPath = $uploadedPhotoRel ?? (string) ($player['photo_path'] ?? '');
            $updateSql = '
                UPDATE players
                SET
                    full_name  = :full_name,
                    age        = :age,
                    position   = :position,
                    league     = :league,
                    club       = :club,
                    rating     = :rating,
                    photo_path = :photo_path
                WHERE id = :id
            ';
            $updateStmt = $pdo->prepare($updateSql);
            $updateStmt->execute([
                ':full_name'  => $formValues['full_name'],
                ':age'        => (int) $age,
                ':position'   => $formValues['position'],
                ':league'     => $formValues['league'],
                ':club'       => $formValues['club'],
                ':rating'     => $ratingRounded,
                ':photo_path' => $newPhotoPath !== '' ? $newPhotoPath : null,
                ':id'         => $editId,
            ]);

            if ($uploadedPhotoRel !== null) {
                deleteOldPhoto((string) ($player['photo_path'] ?? ''), __DIR__);
            }

            header("Location: player.php?id={$editId}&updated=1");
            exit;
        }

        $insertSql = '
            INSERT INTO players
                (full_name, age, position, league, club, rating, photo_path, created_by)
            VALUES
                (:full_name, :age, :position, :league, :club, :rating, :photo_path, :created_by)
        ';
        $insertStmt = $pdo->prepare($insertSql);
        $insertStmt->execute([
            ':full_name'  => $formValues['full_name'],
            ':age'        => (int) $age,
            ':position'   => $formValues['position'],
            ':league'     => $formValues['league'],
            ':club'       => $formValues['club'],
            ':rating'     => $ratingRounded,
            ':photo_path' => $uploadedPhotoRel,
            ':created_by' => (int) $currentUser['id'],
        ]);

        $newId = (int) $pdo->lastInsertId();
        header("Location: player.php?id={$newId}&created=1");
        exit;
    }

    if ($uploadedPhotoRel !== null && $photoAttempted) {
        deleteOldPhoto($uploadedPhotoRel, __DIR__);
    }
}

$pageTitle = $editId !== null
    ? 'Ойыншыны өңдеу — Football Scouting Hub'
    : 'Жаңа ойыншы қосу — Football Scouting Hub';

require_once __DIR__ . '/includes/header.php';

$currentPhoto = (string) ($player['photo_path'] ?? '');
$hasCurrentPhoto = $currentPhoto !== '' && is_file(__DIR__ . '/' . ltrim($currentPhoto, '/'));
?>

<style>
    .back-link { display: inline-block; margin-bottom: 14px; color: #0284c7; text-decoration: none; font-weight: 600; }
    .manage-card {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 10px;
        padding: 20px;
        max-width: 680px;
    }
    .manage-card h1 { margin: 0 0 16px; font-size: 1.4rem; }
    .form-group { margin-bottom: 14px; }
    .form-group label { display: block; font-size: 0.85rem; font-weight: 600; margin-bottom: 4px; color: #334155; }
    .form-group input, .form-group select {
        width: 100%;
        padding: 8px 10px;
        border: 1px solid #cbd5e1;
        border-radius: 6px;
        font-size: 0.92rem;
        box-sizing: border-box;
    }
    .form-grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
    .alert-err { background: #fee2e2; color: #991b1b; padding: 12px; border-radius: 8px; margin-bottom: 16px; }
    .current-photo { margin-bottom: 12px; display: flex; align-items: center; gap: 12px; }
    .current-photo img { width: 72px; height: 72px; object-fit: cover; border-radius: 8px; border: 1px solid #cbd5e1; }
    .btn-save {
        background: #0ea5e9;
        color: #ffffff;
        border: none;
        padding: 10px 18px;
        border-radius: 6px;
        font-weight: 600;
        cursor: pointer;
    }
    .btn-save:hover { background: #0284c7; }
    .delete-box {
        margin-top: 24px;
        padding-top: 18px;
        border-top: 1px solid #e2e8f0;
    }
    .btn-delete {
        background: #dc2626;
        color: #ffffff;
        border: none;
        padding: 9px 16px;
        border-radius: 6px;
        font-weight: 600;
        cursor: pointer;
    }
    .btn-delete:hover { background: #b91c1c; }
</style>

<a href="<?= $editId !== null ? 'player.php?id=' . (int) $editId : 'index.php' ?>" class="back-link">
    &larr; <?= $editId !== null ? 'Ойыншы профиліне оралу' : 'Каталогқа оралу' ?>
</a>

<section class="manage-card">
    <h1><?= e($editId !== null ? 'Ойыншы деректерін өңдеу' : 'Жаңа ойыншы қосу') ?></h1>

    <?php if (!empty($errors)): ?>
        <div class="alert-err">
            <ul style="margin:0; padding-left:18px;">
                <?php foreach ($errors as $err): ?>
                    <li><?= e($err) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <form method="POST"
          action="<?= $editId !== null ? 'manage_player.php?id=' . (int) $editId : 'manage_player.php' ?>"
          enctype="multipart/form-data">
        <input type="hidden" name="action" value="save">

        <div class="form-group">
            <label for="full_name">Аты-жөні</label>
            <input type="text" id="full_name" name="full_name" maxlength="120" required
                   value="<?= e($formValues['full_name']) ?>"
                   placeholder="Мысалы: Әлихан Сәрсенов">
        </div>

        <div class="form-grid-2">
            <div class="form-group">
                <label for="age">Жасы</label>
                <input type="number" id="age" name="age" min="14" max="50" required
                       value="<?= e($formValues['age']) ?>">
            </div>
            <div class="form-group">
                <label for="rating">Рейтинг (0.0–10.0)</label>
                <input type="number" id="rating" name="rating" min="0" max="10" step="0.1" required
                       value="<?= e($formValues['rating']) ?>">
            </div>
        </div>

        <div class="form-group">
            <label for="position">Позиция</label>
            <select id="position" name="position" required>
                <?php foreach ($allowedPositions as $pos): ?>
                    <option value="<?= e($pos) ?>" <?= $formValues['position'] === $pos ? 'selected' : '' ?>>
                        <?= e($pos) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="form-grid-2">
            <div class="form-group">
                <label for="club">Клуб</label>
                <input type="text" id="club" name="club" maxlength="100" required
                       value="<?= e($formValues['club']) ?>"
                       placeholder="Мысалы: Қайрат">
            </div>
            <div class="form-group">
                <label for="league">Лига</label>
                <input type="text" id="league" name="league" maxlength="100" required
                       value="<?= e($formValues['league']) ?>"
                       placeholder="Мысалы: ҚПЛ">
            </div>
        </div>

        <?php if ($editId !== null && $hasCurrentPhoto): ?>
            <div class="current-photo">
                <img src="<?= e($currentPhoto) ?>" alt="<?= e($formValues['full_name']) ?>">
                <span style="font-size:0.85rem; color:#64748b;">Ағымдағы сурет (жаңа файл таңдалса, ауыстырылады)</span>
            </div>
        <?php endif; ?>

        <div class="form-group">
            <label for="photo">Ойыншы суреті (JPG, PNG, WEBP — макс. 3 МБ)</label>
            <input type="file" id="photo" name="photo" accept="image/jpeg,image/png,image/webp">
        </div>

        <button type="submit" class="btn-save">
            <?= $editId !== null ? 'Өзгерістерді сақтау' : 'Ойыншыны қосу' ?>
        </button>
    </form>

    <?php if ($editId !== null): ?>
        <div class="delete-box">
            <form method="POST" action="manage_player.php?id=<?= (int) $editId ?>"
                  onsubmit="return confirm('Бұл ойыншыны және оған қатысты есептерді жоюға сенімдісіз бе?');">
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="player_id" value="<?= (int) $editId ?>">
                <button type="submit" class="btn-delete">Ойыншыны жою</button>
            </form>
        </div>
    <?php endif; ?>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>