<?php
require_once 'config/db.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Если уже залогинен — кидаем сразу в профиль
if (!empty($_SESSION['user_id'])) {
    header('Location: profile.php');
    exit;
}

$errors = [];
$login = '';
$email = '';
$phone = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $login = is_string($_POST['login'] ?? null) ? trim($_POST['login']) : '';
    $email = is_string($_POST['email'] ?? null) ? trim($_POST['email']) : '';
    $phone = is_string($_POST['phone'] ?? null) ? trim($_POST['phone']) : '';
    $password = $_POST['password'] ?? '';
    $passwordConfirm = $_POST['password_confirm'] ?? '';
    $rulesAccepted = isset($_POST['rules']);

    // Базовая валидация
    if (mb_strlen($login) < 3 || mb_strlen($login) > 50) {
        $errors[] = 'Логин должен быть от 3 до 50 символов.';
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Введите корректный Email.';
    }
    if (empty($phone)) {
        $errors[] = 'Укажите номер телефона.';
    }
    if (!preg_match('/^\+?[0-9\s\-(\)]{7,20}$/', $phone) || mb_strlen($phone) > 20){
        $errors[] = 'Введите корректный номер телефона (от 7 до 20 символов).';
    }
    if (mb_strlen($password) < 6) {
        $errors[] = 'Пароль должен быть не короче 6 символов.';
    }
    if ($password !== $passwordConfirm) {
        $errors[] = 'Пароли не совпадают.';
    }
    if (!$rulesAccepted) {
        $errors[] = 'Нужно принять правила клуба.';
    }

    // Проверка, не занят ли логин или email
    if (empty($errors)) {
        $stmt = $pdo->prepare("SELECT id FROM users WHERE login = ? OR email = ? LIMIT 1");
        $stmt->execute([$login, $email]);
        if ($stmt->fetch()) {
            $errors[] = 'Пользователь с таким логином или Email уже существует.';
        }
    }

    // Создаём аккаунт
    if (empty($errors)) {
        $passwordHash = password_hash($password, PASSWORD_DEFAULT);

        $stmt = $pdo->prepare("
            INSERT INTO users (login, email, phone, password_hash, balance, role, created_at)
            VALUES (?, ?, ?, ?, 500.00, 'user', NOW())
        ");
        $stmt->execute([$login, $email, $phone, $passwordHash]);

        // Сразу авторизуем после регистрации
        session_regenerate_id(true);
        $_SESSION['user_id'] = $pdo->lastInsertId();
        $_SESSION['login'] = $login;
        $_SESSION['role'] = 'user';

        header('Location: profile.php');
        exit;
    }
}

$pageTitle = 'Регистрация — CyberArena';
require_once 'includes/header.php';
?>

<section class="py-5">
    <div class="container">
        <div class="cyber-card mx-auto p-4 p-md-5" style="max-width: 480px;">
            <h1 class="text-center h3 fw-bold mb-4">Создание аккаунта</h1>

            <?php if (!empty($errors)): ?>
                <div class="alert alert-danger py-2 px-3 small">
                    <ul class="mb-0 ps-3">
                        <?php foreach ($errors as $error): ?>
                            <li><?= htmlspecialchars($error) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <form method="POST" action="register.php" novalidate>
                <div class="mb-3">
                    <label for="login" class="form-label cyber-label">Логин</label>
                    <input type="text" id="login" name="login" class="form-control cyber-input" value="<?= htmlspecialchars($login) ?>" required>
                </div>

                <div class="mb-3">
                    <label for="email" class="form-label cyber-label">Email</label>
                    <input type="email" id="email" name="email" class="form-control cyber-input" value="<?= htmlspecialchars($email) ?>" required>
                </div>

                <div class="mb-3">
                    <label for="phone" class="form-label cyber-label">Телефон</label>
                    <input type="tel" id="phone" name="phone" class="form-control cyber-input" placeholder="+7 999 000 00 00" value="<?= htmlspecialchars($phone) ?>" required>
                </div>

                <div class="mb-3">
                    <label for="password" class="form-label cyber-label">Пароль</label>
                    <input type="password" id="password" name="password" class="form-control cyber-input" required>
                </div>

                <div class="mb-3">
                    <label for="password_confirm" class="form-label cyber-label">Повторите пароль</label>
                    <input type="password" id="password_confirm" name="password_confirm" class="form-control cyber-input" required>
                </div>

                <div class="form-check mb-4">
                    <input class="form-check-input" type="checkbox" id="rules" name="rules" <?= isset($_POST['rules']) ? 'checked' : '' ?> required>
                    <label class="form-check-label small text-secondary" for="rules">
                        Я принимаю <a href="#" class="text-decoration-none" style="color: var(--accent);">правила клуба</a>
                    </label>
                </div>

                <button type="submit" class="btn btn-cyber w-100 py-2 mb-3">Регистрация</button>

                <p class="text-center small text-secondary mb-0">
                    Есть аккаунт? <a href="login.php" class="text-decoration-none" style="color: var(--accent);">Войти</a>
                </p>
            </form>
        </div>
    </div>
</section>

<?php require_once 'includes/footer.php'; ?>