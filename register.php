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

if (isset($_SESSION['user'])) {
    header('Location: index.php');
    exit;
}

$allowedRoles = ['scout', 'analyst'];
$formValues = [
    'username' => '',
    'email'    => '',
    'role'     => 'scout',
];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $formValues['username'] = trim((string) ($_POST['username'] ?? ''));
    $formValues['email']    = trim((string) ($_POST['email'] ?? ''));
    $formValues['role']     = trim((string) ($_POST['role'] ?? 'scout'));
    $password               = (string) ($_POST['password'] ?? '');
    $passwordConfirm        = (string) ($_POST['password_confirm'] ?? '');

    if ($formValues['username'] === '' || mb_strlen($formValues['username']) < 3 || mb_strlen($formValues['username']) > 50) {
        $errors[] = 'Имя пользователя должно содержать от 3 до 50 символов.';
    } elseif (!preg_match('/^[a-zA-Z0-9_.-]+$/', $formValues['username'])) {
        $errors[] = 'Имя пользователя может содержать только латинские буквы, цифры, точки, дефисы и подчёркивания.';
    }

    if ($formValues['email'] === '' || mb_strlen($formValues['email']) > 120 || filter_var($formValues['email'], FILTER_VALIDATE_EMAIL) === false) {
        $errors[] = 'Введите корректный email адрес.';
    }

    if (!in_array($formValues['role'], $allowedRoles, true)) {
        $errors[] = 'Выбрана недопустимая роль.';
    }

    if (strlen($password) < 6) {
        $errors[] = 'Пароль должен быть не короче 6 символов.';
    } elseif ($password !== $passwordConfirm) {
        $errors[] = 'Пароли не совпадают.';
    }

    if (empty($errors)) {
        $checkStmt = $pdo->prepare('
            SELECT id
            FROM users
            WHERE username = :username OR email = :email
            LIMIT 1
        ');
        $checkStmt->execute([
            ':username' => $formValues['username'],
            ':email'    => $formValues['email'],
        ]);

        if ($checkStmt->fetch()) {
            $errors[] = 'Пользователь с таким именем или email уже зарегистрирован.';
        }
    }

    if (empty($errors)) {
        $passwordHash = password_hash($password, PASSWORD_DEFAULT);

        $insertStmt = $pdo->prepare('
            INSERT INTO users (username, email, password_hash, role)
            VALUES (:username, :email, :password_hash, :role)
        ');
        $insertStmt->execute([
            ':username'      => $formValues['username'],
            ':email'         => $formValues['email'],
            ':password_hash' => $passwordHash,
            ':role'          => $formValues['role'],
        ]);

        header('Location: login.php?registered=1');
        exit;
    }
}

$pageTitle = 'Регистрация — Football Scouting Hub';
require_once __DIR__ . '/includes/header.php';
?>

<style>
    .auth-card {
        max-width: 440px;
        margin: 24px auto;
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 10px;
        padding: 24px;
    }
    .auth-card h1 {
        margin: 0 0 16px;
        font-size: 1.4rem;
    }
    .form-group {
        margin-bottom: 14px;
    }
    .form-group label {
        display: block;
        font-size: 0.85rem;
        font-weight: 600;
        margin-bottom: 4px;
        color: #334155;
    }
    .form-group input, .form-group select {
        width: 100%;
        padding: 8px 10px;
        border: 1px solid #cbd5e1;
        border-radius: 6px;
        font-size: 0.92rem;
        box-sizing: border-box;
    }
    .btn-auth {
        width: 100%;
        background: #0ea5e9;
        color: #ffffff;
        border: none;
        padding: 10px 16px;
        border-radius: 6px;
        font-weight: 600;
        cursor: pointer;
    }
    .btn-auth:hover {
        background: #0284c7;
    }
    .alert-err {
        background: #fee2e2;
        color: #991b1b;
        padding: 12px;
        border-radius: 8px;
        margin-bottom: 16px;
    }
    .auth-footer {
        margin-top: 14px;
        font-size: 0.9rem;
        color: #64748b;
    }
</style>

<section class="auth-card">
    <h1>Регистрация</h1>

    <?php if (!empty($errors)): ?>
        <div class="alert-err">
            <ul style="margin:0; padding-left:18px;">
                <?php foreach ($errors as $err): ?>
                    <li><?= e($err) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <form method="POST" action="register.php">
        <div class="form-group">
            <label for="username">Имя пользователя</label>
            <input type="text" id="username" name="username" minlength="3" maxlength="50" required
                   value="<?= e($formValues['username']) ?>"
                   placeholder="scout_ivanov">
        </div>

        <div class="form-group">
            <label for="email">Email</label>
            <input type="email" id="email" name="email" maxlength="120" required
                   value="<?= e($formValues['email']) ?>"
                   placeholder="scout@example.com">
        </div>

        <div class="form-group">
            <label for="role">Роль</label>
            <select id="role" name="role">
                <option value="scout" <?= $formValues['role'] === 'scout' ? 'selected' : '' ?>>Скаут (scout)</option>
                <option value="analyst" <?= $formValues['role'] === 'analyst' ? 'selected' : '' ?>>Аналитик (analyst)</option>
            </select>
        </div>

        <div class="form-group">
            <label for="password">Пароль (минимум 6 символов)</label>
            <input type="password" id="password" name="password" minlength="6" required>
        </div>

        <div class="form-group">
            <label for="password_confirm">Повторите пароль</label>
            <input type="password" id="password_confirm" name="password_confirm" minlength="6" required>
        </div>

        <button type="submit" class="btn-auth">Создать аккаунт</button>
    </form>

    <p class="auth-footer">
        Уже есть аккаунт? <a href="login.php">Войти</a>
    </p>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>