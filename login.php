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

$loginInput = '';
$errors = [];
$registeredNotice = isset($_GET['registered']) && $_GET['registered'] === '1';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $loginInput = trim((string) ($_POST['login'] ?? ''));
    $password   = (string) ($_POST['password'] ?? '');

    if ($loginInput === '') {
        $errors[] = 'Введите имя пользователя или email.';
    }
    if ($password === '') {
        $errors[] = 'Введите пароль.';
    }

    if (empty($errors)) {
        $stmt = $pdo->prepare('
            SELECT id, username, email, password_hash, role
            FROM users
            WHERE username = :login_user OR email = :login_email
            LIMIT 1
        ');
        $stmt->execute([
            ':login_user'  => $loginInput,
            ':login_email' => $loginInput,
        ]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($password, (string) $user['password_hash'])) {
            $errors[] = 'Неверный логин/email или пароль.';
        } else {
            session_regenerate_id(true);
            $_SESSION['user'] = [
                'id'       => (int) $user['id'],
                'username' => (string) $user['username'],
                'email'    => (string) $user['email'],
                'role'     => (string) $user['role'],
            ];

            header('Location: index.php');
            exit;
        }
    }
}

$pageTitle = 'Вход — Football Scouting Hub';
require_once __DIR__ . '/includes/header.php';
?>

<style>
    .auth-card {
        max-width: 420px;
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
    .form-group input {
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
    .alert-ok {
        background: #dcfce7;
        color: #166534;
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
    <h1>Вход в систему</h1>

    <?php if ($registeredNotice): ?>
        <div class="alert-ok">Регистрация прошла успешно. Войдите с помощью своих данных.</div>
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

    <form method="POST" action="login.php">
        <div class="form-group">
            <label for="login">Имя пользователя или Email</label>
            <input type="text" id="login" name="login" required
                   value="<?= e($loginInput) ?>"
                   placeholder="scout_admin или scout@example.com">
        </div>

        <div class="form-group">
            <label for="password">Пароль</label>
            <input type="password" id="password" name="password" required>
        </div>

        <button type="submit" class="btn-auth">Войти</button>
    </form>

    <p class="auth-footer">
        Нет аккаунта? <a href="register.php">Зарегистрироваться</a>
    </p>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>