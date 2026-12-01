<?php
require_once 'config/db.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!empty($_SESSION['user_id'])) {
    header('Location: profile.php');
    exit;
}

$error = '';
$login = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $login = is_string($_POST['login'] ?? null) ? trim($_POST['login']) : '';
    $password = is_string($_POST['password'] ?? null) ? trim($_POST['password']) : '';

    if (empty($login) || empty($password)) {
        $error = 'Заполните логин и пароль.';
    } else {
        $stmt = $pdo->prepare("SELECT id, login, password_hash, role FROM users WHERE login = ? LIMIT 1");
        $stmt->execute([$login]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password_hash'])) {
            session_regenerate_id(true);
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['login']   = $user['login'];
            $_SESSION['role']    = $user['role'];

            header('Location: profile.php');
            exit;
        } else {
            $error = 'Неверный логин или пароль.';
        }
    }
}

$pageTitle = 'Вход — CyberArena';
require_once 'includes/header.php';
?>

<section class="py-5">
    <div class="container">
        <div class="cyber-card mx-auto p-4 p-md-5" style="max-width: 440px;">
            <h1 class="text-center h3 fw-bold mb-4">Вход в аккаунт</h1>

            <?php if ($error): ?>
                <div class="alert alert-danger py-2 px-3 small">
                    <?= htmlspecialchars($error) ?>
                </div>
            <?php endif; ?>

            <form method="POST" action="login.php">
                <div class="mb-3">
                    <label for="login" class="form-label cyber-label">Логин</label>
                    <input type="text" id="login" name="login" class="form-control cyber-input" value="<?= htmlspecialchars($login) ?>" required>
                </div>

                <div class="mb-4">
                    <label for="password" class="form-label cyber-label">Пароль</label>
                    <input type="password" id="password" name="password" class="form-control cyber-input" required>
                </div>

                <button type="submit" class="btn btn-cyber w-100 py-2 mb-3">Войти</button>

                <p class="text-center small text-secondary mb-0">
                    Нет аккаунта? <a href="register.php" class="text-decoration-none" style="color: var(--accent);">Создай его!</a>
                </p>
            </form>
        </div>
    </div>
</section>

<?php require_once 'includes/footer.php'; ?>