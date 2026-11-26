<?php
require_once 'config/db.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Загружаем зоны из БД
$zones = $pdo->query("SELECT id, name, specs, price_per_hour, pc_count FROM zones ORDER BY price_per_hour ASC")->fetchAll();

// Данные текущего пользователя (если авторизован)
$user = null;
if (!empty($_SESSION['user_id'])) {
    $stmt = $pdo->prepare("SELECT id, login, phone, balance FROM users WHERE id = ? LIMIT 1");
    $stmt->execute([$_SESSION['user_id']]);
    $user = $stmt->fetch();
}

// Выбранные параметры (из POST, GET или по умолчанию)
$selectedZoneId = (int)($_POST['zone_id'] ?? $_GET['zone_id'] ?? ($zones[0]['id'] ?? 0));
$bookingDate    = $_POST['booking_date'] ?? $_GET['date'] ?? date('Y-m-d');
$startTime      = $_POST['start_time'] ?? date('H:00', strtotime('+1 hour'));
$hours          = max(1, min(12, (int)($_POST['hours'] ?? $_GET['hours'] ?? 2)));
$selectedPc     = (int)($_POST['pc_number'] ?? 0);

// Находим массив выбранной зоны
$currentZone = null;
foreach ($zones as $z) {
    if ((int)$z['id'] === $selectedZoneId) {
        $currentZone = $z;
        break;
    }
}
if (!$currentZone && !empty($zones)) {
    $currentZone = $zones[0];
    $selectedZoneId = (int)$currentZone['id'];
}

$errors = [];
$success = '';

// Получаем занятые ПК в выбранной зоне на выбранную дату
$occupiedPcs = [];
if ($currentZone) {
    $stmt = $pdo->prepare("
        SELECT pc_number FROM bookings
        WHERE zone_id = ? AND booking_date = ? AND status = 'active'
    ");
    $stmt->execute([$selectedZoneId, $bookingDate]);
    $occupiedPcs = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
}

// Обработка отправки формы
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$user) {
        $errors[] = 'Для бронирования и оплаты с баланса необходимо войти в аккаунт.';
    }
    if (!$currentZone) {
        $errors[] = 'Выберите игровую зону.';
    }
    if ($selectedPc < 1 || ($currentZone && $selectedPc > (int)$currentZone['pc_count'])) {
        $errors[] = 'Выберите свободный компьютер на схеме справа.';
    }
    if (in_array($selectedPc, $occupiedPcs, true)) {
        $errors[] = 'Этот компьютер уже занят на выбранную дату.';
    }
    if (empty($_POST['rules'])) {
        $errors[] = 'Необходимо принять правила клуба.';
    }

    if (empty($errors)) {
        $totalPrice = (float)$currentZone['price_per_hour'] * $hours;

        if ((float)$user['balance'] < $totalPrice) {
            $errors[] = 'Недостаточно средств на балансе. Пополните счёт в личном кабинете.';
        } else {
            try {
                $pdo->beginTransaction();

                // Списываем баланс
                $stmt = $pdo->prepare("UPDATE users SET balance = balance - ? WHERE id = ?");
                $stmt->execute([$totalPrice, $user['id']]);

                // Создаём бронь
                $stmt = $pdo->prepare("
                    INSERT INTO bookings (user_id, zone_id, pc_number, booking_date, start_time, hours, total_price, status)
                    VALUES (?, ?, ?, ?, ?, ?, ?, 'active')
                ");
                $stmt->execute([
                    $user['id'],
                    $selectedZoneId,
                    $selectedPc,
                    $bookingDate,
                    $startTime,
                    $hours,
                    $totalPrice
                ]);

                $pdo->commit();

                // Обновляем локальные данные после успеха
                $user['balance'] -= $totalPrice;
                $occupiedPcs[] = $selectedPc;
                $success = "Место ПК №{$selectedPc} ({$currentZone['name']}) успешно забронировано на {$bookingDate} с {$startTime} ({$hours} ч.). Списано " . (int)$totalPrice . " ₽.";
                $selectedPc = 0;
            } catch (PDOException $e) {
                $pdo->rollBack();
                $errors[] = 'Ошибка при сохранении брони: ' . $e->getMessage();
            }
        }
    }
}

$pcCount = $currentZone ? (int)$currentZone['pc_count'] : 0;
$initialPrice = $currentZone ? (int)$currentZone['price_per_hour'] * $hours : 0;

$pageTitle = 'Бронирование места — CyberArena';
require_once 'includes/header.php';
?>

<section class="py-5">
    <div class="container">
        <h1 class="section-title mb-4">ВЫБОР ИГРОВОЙ ЗОНЫ</h1>

        <div class="cyber-card p-4 p-md-5">
            <h2 class="text-center h3 fw-bold mb-4">Форма бронирования</h2>

            <?php if (!$user): ?>
                <div class="alert alert-warning py-2 px-3 small mb-4">
                    Чтобы забронировать ПК и оплатить с баланса, <a href="login.php" class="alert-link">войдите в аккаунт</a>.
                </div>
            <?php endif; ?>

            <?php if ($success): ?>
                <div class="alert alert-success py-2 px-3 small mb-4">
                    <?= htmlspecialchars($success) ?>
                    <a href="profile.php" class="alert-link ms-2">Перейти в личный кабинет</a>
                </div>
            <?php endif; ?>

            <?php if (!empty($errors)): ?>
                <div class="alert alert-danger py-2 px-3 small mb-4">
                    <ul class="mb-0 ps-3">
                        <?php foreach ($errors as $err): ?>
                            <li><?= htmlspecialchars($err) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <form method="POST" action="booking.php" id="bookingForm">
                <input type="hidden" name="pc_number" id="pc_number" value="<?= $selectedPc ?>">

                <div class="row g-5 align-items-start">
                    <!-- Левая колонка: форма -->
                    <div class="col-lg-5">
                        <div class="mb-3">
                            <label for="login" class="form-label cyber-label">Логин</label>
                            <input type="text" id="login" class="form-control cyber-input"
                                   value="<?= htmlspecialchars($user['login'] ?? '') ?>"
                                   placeholder="Войдите в аккаунт" readonly>
                        </div>

                        <div class="mb-3">
                            <label for="phone" class="form-label cyber-label">Телефон</label>
                            <input type="text" id="phone" class="form-control cyber-input"
                                   value="<?= htmlspecialchars($user['phone'] ?? '') ?>"
                                   placeholder="+7 999 000 00 00" readonly>
                        </div>

                        <div class="row g-3 mb-3">
                            <div class="col-7">
                                <label for="zone_id" class="form-label cyber-label">Выбор зоны</label>
                                <select id="zone_id" name="zone_id" class="form-select cyber-input">
                                    <?php foreach ($zones as $z): ?>
                                        <option value="<?= (int)$z['id'] ?>"
                                                data-price="<?= (int)$z['price_per_hour'] ?>"
                                                <?= (int)$z['id'] === $selectedZoneId ? 'selected' : '' ?>>
                                            <?= htmlspecialchars($z['name']) ?> (<?= (int)$z['price_per_hour'] ?> ₽/ч)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-5">
                                <label for="hours" class="form-label cyber-label">Кол-во часов</label>
                                <input type="number" id="hours" name="hours" class="form-control cyber-input"
                                       min="1" max="12" value="<?= $hours ?>" required>
                            </div>
                        </div>

                        <div class="row g-3 mb-3">
                            <div class="col-7">
                                <label for="booking_date" class="form-label cyber-label">Дата</label>
                                <input type="date" id="booking_date" name="booking_date" class="form-control cyber-input"
                                       value="<?= htmlspecialchars($bookingDate) ?>" min="<?= date('Y-m-d') ?>" required>
                            </div>
                            <div class="col-5">
                                <label for="start_time" class="form-label cyber-label">Начало</label>
                                <input type="time" id="start_time" name="start_time" class="form-control cyber-input"
                                       value="<?= htmlspecialchars($startTime) ?>" required>
                            </div>
                        </div>

                        <div class="form-check mb-4">
                            <input class="form-check-input" type="checkbox" id="rules" name="rules" required>
                            <label class="form-check-label small text-secondary" for="rules">
                                Я принимаю <a href="#" class="text-decoration-none" style="color: var(--accent);">правила клуба</a>
                            </label>
                        </div>

                        <button type="submit" class="btn btn-cyber w-100 py-2 mb-3" <?= !$user ? 'disabled' : '' ?>>
                            Перейти к оформлению
                        </button>

                        <div class="d-flex justify-content-between align-items-center">
                            <div class="fs-5 fw-bold">
                                Итого: <span id="totalPrice"><?= $initialPrice ?></span> ₽
                            </div>
                            <?php if ($user): ?>
                                <div class="small text-secondary">
                                    Баланс: <?= number_format($user['balance'], 0, '.', ' ') ?> ₽
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Правая колонка: схема ПК -->
                    <div class="col-lg-7">
                        <h3 class="text-center h5 fw-bold mb-3">
                            Игровая зона<?= $currentZone ? ': ' . htmlspecialchars($currentZone['name']) : '' ?>
                        </h3>

                        <div class="pc-map-wrapper p-4">
                            <?php if ($pcCount === 0): ?>
                                <p class="text-center text-secondary mb-0">
                                    Зоны не найдены. Добавьте записи в таблицу <code>zones</code> в phpMyAdmin.
                                </p>
                            <?php else: ?>
                                <div class="pc-grid">
                                    <?php for ($i = 1; $i <= $pcCount; $i++): ?>
                                        <?php
                                        $isOccupied = in_array($i, $occupiedPcs, true);
                                        $isSelected = ($i === $selectedPc);
                                        $cls = 'pc-seat';
                                        if ($isOccupied) $cls .= ' occupied';
                                        elseif ($isSelected) $cls .= ' selected';
                                        ?>
                                        <button type="button"
                                                class="<?= $cls ?>"
                                                data-pc="<?= $i ?>"
                                                title="ПК №<?= $i ?>"
                                                <?= $isOccupied ? 'disabled' : '' ?>>
                                            <?= $i ?>
                                        </button>
                                    <?php endfor; ?>
                                </div>
                            <?php endif; ?>
                        </div>

                        <!-- Легенда + выбранный ПК -->
                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mt-3 px-1">
                            <div class="d-flex flex-wrap gap-3 small text-secondary">
                                <span class="d-inline-flex align-items-center gap-2">
                                    <span class="pc-legend-dot free"></span> Свободно
                                </span>
                                <span class="d-inline-flex align-items-center gap-2">
                                    <span class="pc-legend-dot occupied"></span> Занято
                                </span>
                                <span class="d-inline-flex align-items-center gap-2">
                                    <span class="pc-legend-dot selected"></span> Выбрано
                                </span>
                            </div>
                            <div class="small fw-semibold" id="selectedPcLabel">
                                <?= $selectedPc > 0 ? "Выбран: ПК №{$selectedPc}" : "Место не выбрано" ?>
                            </div>
                        </div>
                    </div>
                </div>
            </form>
        </div>
    </div>
</section>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const zoneSelect = document.getElementById('zone_id');
    const dateInput  = document.getElementById('booking_date');
    const hoursInput = document.getElementById('hours');
    const totalEl    = document.getElementById('totalPrice');
    const pcInput    = document.getElementById('pc_number');
    const pcLabel    = document.getElementById('selectedPcLabel');
    const seats      = document.querySelectorAll('.pc-seat:not(.occupied)');

    function updatePrice() {
        const opt = zoneSelect.options[zoneSelect.selectedIndex];
        const price = parseInt(opt?.dataset.price || 0, 10);
        const hrs = Math.max(1, parseInt(hoursInput.value || 1, 10));
        totalEl.textContent = price * hrs;
    }

    // При смене зоны или даты перезагружаем страницу, чтобы подтянуть занятые ПК из БД
    function reloadAvailability() {
        const url = new URL(window.location.href);
        url.searchParams.set('zone_id', zoneSelect.value);
        url.searchParams.set('date', dateInput.value);
        url.searchParams.set('hours', hoursInput.value);
        window.location.href = url.toString();
    }

    zoneSelect.addEventListener('change', reloadAvailability);
    dateInput.addEventListener('change', reloadAvailability);
    hoursInput.addEventListener('input', updatePrice);

    seats.forEach(seat => {
        seat.addEventListener('click', () => {
            seats.forEach(s => s.classList.remove('selected'));
            seat.classList.add('selected');
            pcInput.value = seat.dataset.pc;
            pcLabel.textContent = 'Выбран: ПК №' + seat.dataset.pc;
        });
    });

    updatePrice();
});
</script>

<?php require_once 'includes/footer.php'; ?>