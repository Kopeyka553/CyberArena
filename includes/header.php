<?php
require_once __DIR__ . '/csrf.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$currentPage = basename($_SERVER['PHP_SELF']);
$pageTitle =$pageTitle ?? 'CyberArena — Киберспортивный клуб 24/7';
$pageDescription =$pageDescription ?? 'Топовое железо, 360 Гц мониторы, лаунж-зона и регулярные турниры с призовым фондом в Тюмени.';

$cartCount = 0;
if (!empty($_SESSION['cart']) && is_array($_SESSION['cart'])) {
    $cartCount = array_sum($_SESSION['cart']);
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="<?= htmlspecialchars($pageDescription) ?>">
    <meta name="csrf-token" content="<?= htmlspecialchars(csrf_token()) ?>">
    <title><?= htmlspecialchars($pageTitle) ?></title>

    <!-- Шрифты -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=Montserrat:wght@600;700;800&display=swap" rel="stylesheet">

    <!-- jQuery -->
    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>

    <!-- Bootstrap 5 -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">

    <!-- Кастомные стили -->
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body class="d-flex flex-column min-vh-100">

<header class="site-header sticky-top">
    <nav class="navbar navbar-expand-lg navbar-dark py-3">
        <div class="container">
            <a class="navbar-brand d-flex align-items-center gap-2" href="index.php">
                <img src="assets/img/logo.png" alt="CyberArena" height="auto" width="auto">
            </a>

            <button class="navbar-toggler border-0" type="button" data-bs-toggle="collapse" data-bs-target="#mainNav" aria-controls="mainNav" aria-expanded="false" aria-label="Меню">
                <span class="navbar-toggler-icon"></span>
            </button>

            <div class="collapse navbar-collapse" id="mainNav">
                <ul class="navbar-nav mx-auto mb-2 mb-lg-0 gap-lg-3">
                    <li class="nav-item">
                        <a class="nav-link <?= $currentPage === 'index.php' ? 'active' : '' ?>" href="index.php">Главная</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="index.php#zones">Игровые зоны</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?= $currentPage === 'schedule.php' ? 'active' : '' ?>" href="schedule.php">Расписание</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?= $currentPage === 'shop.php' ? 'active' : '' ?>" href="shop.php">
                            Магазин<?php if ($cartCount > 0): ?><span class="badge rounded-pill bg-danger ms-1"><?= $cartCount ?></span><?php endif; ?>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?= $currentPage === 'news.php' ? 'active' : '' ?>" href="news.php">Новости</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?= $currentPage === 'contacts.php' ? 'active' : '' ?>" href="contacts.php">Контакты</a>
                    </li>
                </ul>

                <div class="d-flex align-items-center gap-2">
                    <?php if (!empty($_SESSION['user_id'])): ?>
                        <?php if (in_array($_SESSION['role'] ?? '', ['admin', 'editor'], true)): ?>
                            <a href="admin.php" class="btn btn-cyber-outline btn-sm px-3">Панель управления</a>
                        <?php endif; ?>
                        <a href="profile.php" class="btn btn-cyber-outline btn-sm px-3">Личный кабинет</a>
                    <?php else: ?>
                        <a href="login.php" class="btn btn-cyber-outline btn-sm px-4">Войти</a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </nav>
</header>

<main class="flex-grow-1">