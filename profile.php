<?php
require_once 'config/db.php';
require_once 'includes/csrf.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$userId = (int)$_SESSION['user_id'];
$message = $_SESSION['profile_msg'] ?? '';
$messageType = $_SESSION['profile_msg_type'] ?? 'success';
unset($_SESSION['profile_msg'], $_SESSION['profile_msg_type']);

// Обработка пополнения баланса / промокода
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if (!verify_csrf()) {
        $_SESSION['profile_msg'] = 'Ошибка безопасности (CSRF). Попробуйте снова.';
        $_SESSION['profile_msg_type'] = 'danger';
        header('Location: profile.php');
        exit;
    }

    if ($_POST['action'] === 'topup') {
        $amount = is_scalar($_POST['amount'] ?? null) ? (float)$_POST['amount'] : 0;
        if ($amount >= 50 && $amount <= 50000) {
            $stmt = $pdo->prepare("UPDATE users SET balance = balance + ? WHERE id = ?");
            $stmt->execute([$amount, $userId]);
            $_SESSION['profile_msg'] = "Учебный баланс пополнен на " . number_format($amount, 2, '.', ' ') . " ₽.";
            $_SESSION['profile_msg_type'] = 'success';
        } else {
            $_SESSION['profile_msg'] = "Сумма пополнения должна быть от 50 до 50 000 ₽.";
            $_SESSION['profile_msg_type'] = 'danger';
        }
    } elseif ($_POST['action'] === 'promo') {
        $code = is_string($_POST['promo_code'] ?? null) ? strtoupper(trim($_POST['promo_code'])) : '';
        $promos = [
            'CYBER2026' => 300,
            'WELCOME'   => 200,
        ];
        if (!isset($promos[$code])) {
            $_SESSION['profile_msg'] = "Неверный или недействительный промокод.";
            $_SESSION['profile_msg_type'] = 'danger';
        } else {
            try {
                $pdo->beginTransaction();
                $stmtPromo = $pdo->prepare("INSERT INTO promo_uses (user_id, promo_code) VALUES (?, ?)");
                $stmtPromo->execute([$userId, $code]);

                $bonus = $promos[$code];
                $stmtBal = $pdo->prepare("UPDATE users SET balance = balance + ? WHERE id = ?");
                $stmtBal->execute([$bonus, $userId]);

                $pdo->commit();
                $_SESSION['profile_msg'] = "Промокод {$code} активирован! Начислено {$bonus} ₽.";
                $_SESSION['profile_msg_type'] = 'success';
            } catch (PDOException $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                if ($e->getCode() === '23000') {
                    $_SESSION['profile_msg'] = "Вы уже активировали промокод {$code} ранее.";
                } else {
                    error_log('Promo error: ' . $e->getMessage());
                    $_SESSION['profile_msg'] = "Ошибка при активации промокода.";
                }
                $_SESSION['profile_msg_type'] = 'danger';
            }
        }
    }

    header('Location: profile.php');
    exit;
}

// Получаем актуальные данные пользователя
$stmt = $pdo->prepare("SELECT login, email, phone, balance, role FROM users WHERE id = ? LIMIT 1");
$stmt->execute([$userId]);
$user = $stmt->fetch();

if (!$user) {
    header('Location: logout.php');
    exit;
}

// Получаем все брони пользователя
$stmt = $pdo->prepare("
    SELECT b.*, z.name AS zone_name
    FROM bookings b
    JOIN zones z ON b.zone_id = z.id
    WHERE b.user_id = ?
    ORDER BY b.booking_date DESC, b.start_time DESC
");
$stmt->execute([$userId]);
$allBookings = $stmt->fetchAll();

$activeBookings = [];
$historyBookings = [];

foreach ($allBookings as $b) {
    if ($b['status'] === 'active') {
        $activeBookings[] = $b;
    } else {
        $historyBookings[] = $b;
    }
}

function formatBookingTime($date, $startTime, $hours) {
    $startTs = strtotime("$date $startTime");
    $endTs = $startTs + ($hours * 3600);
    return date('d.m.Y', $startTs) . ' | ' . date('H:i', $startTs) . ' - ' . date('H:i', $endTs);
}

function formatStatus($status) {
    $map = [
        'active' => 'Идёт сеанс',
        'completed' => 'Завершен',
        'canceled' => 'Отменен'
    ];
    return $map[$status] ?? $status;
}

$pageTitle = 'Личный кабинет — CyberArena';
require_once 'includes/header.php';
?>

<section class="py-5">
    <div class="container" style="max-width: 960px;">

        <?php if ($message): ?>
            <div class="alert alert-<?= $messageType ?> py-2 px-3 small mb-4">
                <?= htmlspecialchars($message) ?>
            </div>
        <?php endif; ?>

        <!-- Шапка профиля -->
        <div class="cyber-card p-4 mb-4">
            <div class="d-flex flex-column flex-md-row align-items-center justify-content-between gap-3">
                <div class="d-flex align-items-center gap-3">
                    <div class="profile-avatar">
                        <?= mb_strtoupper(mb_substr($user['login'], 0, 1)) ?>
                    </div>
                    <div>
                        <div class="fw-bold fs-5"><?= htmlspecialchars($user['login']) ?></div>
                        <div class="small text-secondary"><?= htmlspecialchars($user['email']) ?></div>
                    </div>
                </div>

                <div class="fs-5 fw-semibold">
                    Баланс: <span style="color: #fff;"><?= number_format($user['balance'], 0, '.', ' ') ?> ₽</span>
                </div>

                <div class="d-flex align-items-center gap-2">
                    <button type="button" class="btn btn-cyber btn-sm px-3 py-2" data-bs-toggle="modal" data-bs-target="#topupModal">
                        Пополнить баланс
                    </button>
                    <form method="POST" action="logout.php" class="d-inline">
                        <?= csrf_field() ?>
                        <button type="submit" class="btn btn-cyber-outline btn-sm px-3 py-2">Выйти</button>
                    </form>
                </div>
            </div>
        </div>

        <!-- Основной блок: Активная бронь + История -->
        <div class="cyber-card p-4 p-md-5">

            <!-- АКТИВНАЯ БРОНЬ -->
            <h2 class="section-title text-center mb-4">АКТИВНАЯ БРОНЬ</h2>

            <?php if (empty($activeBookings)): ?>
                <div class="booking-item-card text-center py-4 mb-5 text-secondary">
                    Активных бронирований пока нет.
                    <a href="booking.php" class="text-decoration-none ms-1" style="color: var(--accent);">Забронировать место</a>
                </div>
            <?php else: ?>
                <div class="d-flex flex-column gap-3 mb-5">
                    <?php foreach ($activeBookings as $b): ?>
                        <div class="booking-item-card d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3 px-4 py-3">
                            <div>
                                <div class="fw-bold fs-5">ПК №<?= (int)$b['pc_number'] ?></div>
                                <div class="booking-sublabel"><?= htmlspecialchars($b['zone_name']) ?></div>
                            </div>
                            <div>
                                <div class="fw-semibold"><?= formatBookingTime($b['booking_date'], $b['start_time'], $b['hours']) ?></div>
                                <div class="booking-sublabel">ДАТА И ВРЕМЯ</div>
                            </div>
                            <div>
                                <div class="fw-semibold" style="color: var(--accent);"><?= formatStatus($b['status']) ?></div>
                                <div class="booking-sublabel">СТАТУС</div>
                            </div>
                            <div class="text-md-end">
                                <div class="fw-bold"><?= (int)$b['total_price'] ?> ₽</div>
                                <div class="booking-sublabel">СТОИМОСТЬ</div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <!-- ИСТОРИЯ БРОНИРОВАНИЙ -->
            <h2 class="section-title text-center mb-4">ИСТОРИЯ БРОНИРОВАНИЙ</h2>

            <?php if (empty($historyBookings)): ?>
                <div class="booking-item-card text-center py-4 text-secondary">
                    История посещений пока пуста.
                </div>
            <?php else: ?>
                <div class="d-flex flex-column gap-3">
                    <?php foreach ($historyBookings as $b): ?>
                        <div class="booking-item-card d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3 px-4 py-3">
                            <div>
                                <div class="fw-bold fs-5">ПК №<?= (int)$b['pc_number'] ?></div>
                                <div class="booking-sublabel"><?= htmlspecialchars($b['zone_name']) ?></div>
                            </div>
                            <div>
                                <div class="fw-semibold"><?= formatBookingTime($b['booking_date'], $b['start_time'], $b['hours']) ?></div>
                                <div class="booking-sublabel">ДАТА И ВРЕМЯ</div>
                            </div>
                            <div>
                                <div class="fw-semibold"><?= formatStatus($b['status']) ?></div>
                                <div class="booking-sublabel">СТАТУС</div>
                            </div>
                            <div class="text-md-end">
                                <div class="fw-bold"><?= (int)$b['total_price'] ?> ₽</div>
                                <div class="booking-sublabel">СТОИМОСТЬ</div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

        </div>
    </div>
</section>

<!-- Модалка пополнения баланса и промокода -->
<div class="modal fade" id="topupModal" tabindex="-1" aria-hidden="true">
    <?= csrf_field() ?>
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content cyber-card border-secondary">
            <div class="modal-header border-bottom border-secondary border-opacity-25">
                <h5 class="modal-title fw-bold">Пополнение баланса</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Закрыть"></button>
            </div>
            <div class="modal-body">
                <form method="POST" action="profile.php" class="mb-4">
                    <input type="hidden" name="action" value="topup">
                    <label for="amount" class="form-label cyber-label">СУММА (₽)</label>
                    <div class="input-group">
                        <input type="number" id="amount" name="amount" class="form-control cyber-input" value="500" min="50" max="50000" required>
                        <button type="submit" class="btn btn-cyber px-4">Зачислить</button>
                    </div>
                </form>

                <hr class="border-secondary border-opacity-25">

                <form method="POST" action="profile.php">
                    <input type="hidden" name="action" value="promo">
                    <label for="promo_code" class="form-label cyber-label">ЕСТЬ ПРОМОКОД?</label>
                    <div class="input-group">
                        <input type="text" id="promo_code" name="promo_code" class="form-control cyber-input" placeholder="Например, CYBER2026" required>
                        <button type="submit" class="btn btn-cyber-outline px-3">Активировать</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<?php require_once 'includes/footer.php'; ?>