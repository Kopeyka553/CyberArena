<?php
require_once 'config/db.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Загружаем зоны из БД
$zones = $pdo->query("SELECT id, name, specs, price_per_hour, pc_count FROM zones ORDER BY price_per_hour ASC")->fetchAll();
$zonesById = [];
foreach ($zones as $z) {
    $zonesById[(int)$z['id']] = $z;
}

// Данные текущего пользователя
$user = null;
if (!empty($_SESSION['user_id'])) {
    $stmt = $pdo->prepare("SELECT id, login, phone, balance FROM users WHERE id = ? LIMIT 1");
    $stmt->execute([(int)$_SESSION['user_id']]);
    $user = $stmt->fetch();
}

$errors = [];
$success = $_SESSION['booking_success'] ?? '';
unset($_SESSION['booking_success']);

// Значения для отображения формы (из GET или POST)
$isPost = ($_SERVER['REQUEST_METHOD'] === 'POST');

$rawZoneId = $isPost ? ($_POST['zone_id'] ?? '') : ($_GET['zone_id'] ?? ($zones[0]['id'] ?? 0));
$rawDate   = $isPost ? ($_POST['booking_date'] ?? '') : ($_GET['date'] ?? date('Y-m-d'));
$rawTime   = $isPost ? ($_POST['start_time'] ?? '') : ($_GET['time'] ?? date('H:00', strtotime('+1 hour')));
$rawHours  = $isPost ? ($_POST['hours'] ?? '') : ($_GET['hours'] ?? '2');
$rawPc     = $isPost ? ($_POST['pc_number'] ?? '0') : '0';

$selectedZoneId = is_scalar($rawZoneId) ? (int)$rawZoneId : 0;
$bookingDate    = is_string($rawDate) ? trim($rawDate) : '';
$startTime      = is_string($rawTime) ? trim($rawTime) : '';
$hours          = is_scalar($rawHours) ? (int)$rawHours : 0;
$selectedPc     = is_scalar($rawPc) ? (int)$rawPc : 0;

// Для GET-запроса подставляем безопасные дефолты, если параметры не переданы или кривые
if (!$isPost) {
    if (!isset($zonesById[$selectedZoneId]) && !empty($zones)) {
        $selectedZoneId = (int)$zones[0]['id'];
    }
    if (!DateTime::createFromFormat('Y-m-d', $bookingDate)) {
        $bookingDate = date('Y-m-d');
    }
    if (!DateTime::createFromFormat('H:i', $startTime)) {
        $startTime = date('H:00', strtotime('+1 hour'));
    }
    if ($hours < 1 || $hours > 12) {
        $hours = 2;
    }
}

$currentZone = $zonesById[$selectedZoneId] ?? null;

// Вспомогательная проверка формата даты и времени
function parseBookingDateTime(string $dateStr, string $timeStr): ?DateTime
{
    $d = DateTime::createFromFormat('Y-m-d', $dateStr);
    if (!$d || $d->format('Y-m-d') !== $dateStr) {
        return null;
    }
    // Поддерживаем H:i и H:i:s
    $t = DateTime::createFromFormat('H:i', $timeStr) ?: DateTime::createFromFormat('H:i:s', $timeStr);
    if (!$t) {
        return null;
    }
    return DateTime::createFromFormat('Y-m-d H:i:s', $dateStr . ' ' . $t->format('H:i:00')) ?: null;
}

// Обработка POST-запроса (строгая валидация + блокирующая транзакция)
if ($isPost) {
    if (!$user) {
        $errors[] = 'Для бронирования и оплаты с баланса необходимо войти в аккаунт.';
    }
    if (!$currentZone) {
        $errors[] = 'Выбрана несуществующая игровая зона.';
    }
    if ($hours < 1 || $hours > 12) {
        $errors[] = 'Количество часов должно быть от 1 до 12.';
    }

    $startDt = parseBookingDateTime($bookingDate, $startTime);
    if (!$startDt) {
        $errors[] = 'Укажите корректные дату и время начала бронирования.';
    } elseif ($startDt < new DateTime()) {
        $errors[] = 'Нельзя забронировать компьютер на прошедшее время.';
    }

    if ($currentZone && ($selectedPc < 1 || $selectedPc > (int)$currentZone['pc_count'])) {
        $errors[] = 'Выберите свободный компьютер на схеме справа.';
    }
    if (empty($_POST['rules'])) {
        $errors[] = 'Необходимо принять правила клуба.';
    }

    if (empty($errors) && $startDt && $currentZone) {
        $endDt = (clone $startDt)->modify("+{$hours} hours");
        $newStartStr = $startDt->format('Y-m-d H:i:s');
        $newEndStr   = $endDt->format('Y-m-d H:i:s');

        try {
            $pdo->beginTransaction();

            // 1. Блокируем строку зоны (FOR UPDATE), чтобы параллельные брони не проскочили одновременно
            $stmtZone = $pdo->prepare("SELECT id, name, price_per_hour, pc_count FROM zones WHERE id = ? FOR UPDATE");
            $stmtZone->execute([$selectedZoneId]);
            $lockedZone = $stmtZone->fetch();

            if (!$lockedZone || $selectedPc > (int)$lockedZone['pc_count']) {
                $pdo->rollBack();
                $errors[] = 'Выбранная зона или место недоступны.';
            } else {
                // 2. Проверяем пересечение интервалов (включая переход через полночь)
                $stmtOverlap = $pdo->prepare("
                    SELECT id FROM bookings
                    WHERE zone_id = ?
                      AND pc_number = ?
                      AND status = 'active'
                      AND booking_date BETWEEN DATE_SUB(?, INTERVAL 1 DAY) AND DATE_ADD(?, INTERVAL 1 DAY)
                      AND TIMESTAMP(booking_date, start_time) < ?
                      AND DATE_ADD(TIMESTAMP(booking_date, start_time), INTERVAL hours HOUR) > ?
                    LIMIT 1
                ");
                $stmtOverlap->execute([
                    $selectedZoneId,
                    $selectedPc,
                    $bookingDate,
                    $bookingDate,
                    $newEndStr,
                    $newStartStr
                ]);

                if ($stmtOverlap->fetch()) {
                    $pdo->rollBack();
                    $errors[] = 'Этот компьютер уже занят на выбранный промежуток времени.';
                } else {
                    $totalPrice = (float)$lockedZone['price_per_hour'] * $hours;

                    // 3. Атомарно списываем баланс только если денег хватает
                    $stmtBalance = $pdo->prepare("UPDATE users SET balance = balance - ? WHERE id = ? AND balance >= ?");
                    $stmtBalance->execute([$totalPrice, (int)$user['id'], $totalPrice]);

                    if ($stmtBalance->rowCount() === 0) {
                        $pdo->rollBack();
                        $errors[] = 'Недостаточно средств на балансе. Пополните счёт в личном кабинете.';
                    } else {
                        // 4. Создаём бронь
                        $stmtInsert = $pdo->prepare("
                            INSERT INTO bookings (user_id, zone_id, pc_number, booking_date, start_time, hours, total_price, status)
                            VALUES (?, ?, ?, ?, ?, ?, ?, 'active')
                        ");
                        $stmtInsert->execute([
                            (int)$user['id'],
                            $selectedZoneId,
                            $selectedPc,
                            $bookingDate,
                            $startDt->format('H:i:s'),
                            $hours,
                            $totalPrice
                        ]);

                        $pdo->commit();

                        // Post-Redirect-Get: защита от дубля при обновлении страницы
                        $_SESSION['booking_success'] = "Место ПК №{$selectedPc} ({$lockedZone['name']}) забронировано на {$bookingDate} с "
                            . $startDt->format('H:i') . " до " . $endDt->format('H:i')
                            . ". Списано " . number_format($totalPrice, 0, '.', ' ') . " ₽.";

                        $query = http_build_query([
                            'zone_id' => $selectedZoneId,
                            'date'    => $bookingDate,
                            'time'    => $startDt->format('H:i'),
                            'hours'   => $hours,
                        ]);
                        header("Location: booking.php?{$query}");
                        exit;
                    }
                }
            }
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Booking error: ' . $e->getMessage());
            $errors[] = 'Не удалось оформить бронирование из-за технической ошибки. Попробуйте позже.';
        }
    }
}

// Получаем занятые ПК именно на выбранный временной интервал
$occupiedPcs = [];
$previewStart = parseBookingDateTime($bookingDate, $startTime);
$previewHours = ($hours >= 1 && $hours <= 12) ? $hours : 2;

if ($currentZone && $previewStart) {
    $previewEnd = (clone $previewStart)->modify("+{$previewHours} hours");
    $stmt = $pdo->prepare("
        SELECT DISTINCT pc_number FROM bookings
        WHERE zone_id = ?
          AND status = 'active'
          AND booking_date BETWEEN DATE_SUB(?, INTERVAL 1 DAY) AND DATE_ADD(?, INTERVAL 1 DAY)
          AND TIMESTAMP(booking_date, start_time) < ?
          AND DATE_ADD(TIMESTAMP(booking_date, start_time), INTERVAL hours HOUR) > ?
    ");
    $stmt->execute([
        $selectedZoneId,
        $bookingDate,
        $bookingDate,
        $previewEnd->format('Y-m-d H:i:s'),
        $previewStart->format('Y-m-d H:i:s')
    ]);
    $occupiedPcs = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
}

$pcCount = $currentZone ? (int)$currentZone['pc_count'] : 0;
$initialPrice = $currentZone ? (int)$currentZone['price_per_hour'] * $previewHours : 0;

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
                <?= csrf_field() ?>
                <input type="hidden" name="pc_number" id="pc_number" value="<?= $selectedPc ?>">

                <div class="row g-5 align-items-start">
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
                                       min="1" max="12" value="<?= $previewHours ?>" required>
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
                            <input class="form-check-input" type="checkbox" id="rules" name="rules" value="1" required>
                            <label class="form-check-label small text-secondary" for="rules">
                                Я принимаю <a href="schedule.php" class="text-decoration-none" style="color: var(--accent);">правила клуба</a>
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

                    <div class="col-lg-7">
                        <h3 class="text-center h5 fw-bold mb-3">
                            Игровая зона<?= $currentZone ? ': ' . htmlspecialchars($currentZone['name']) : '' ?>
                        </h3>

                        <div class="pc-map-wrapper p-4">
                            <?php if ($pcCount === 0): ?>
                                <p class="text-center text-secondary mb-0">
                                    Игровые зоны временно недоступны.
                                </p>
                            <?php else: ?>
                                <div class="pc-grid">
                                    <?php for ($i = 1; $i <= $pcCount; $i++): ?>
                                        <?php
                                        $isOccupied = in_array($i, $occupiedPcs, true);
                                        $isSelected = ($i === $selectedPc && !$isOccupied);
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
                                <?= ($selectedPc > 0 && !in_array($selectedPc, $occupiedPcs, true)) ? "Выбран: ПК №{$selectedPc}" : "Место не выбрано" ?>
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
    const timeInput  = document.getElementById('start_time');
    const hoursInput = document.getElementById('hours');
    const totalEl    = document.getElementById('totalPrice');
    const pcInput    = document.getElementById('pc_number');
    const pcLabel    = document.getElementById('selectedPcLabel');
    const seats      = document.querySelectorAll('.pc-seat:not(.occupied)');

    function updatePrice() {
        const opt = zoneSelect.options[zoneSelect.selectedIndex];
        const price = parseInt(opt?.dataset.price || 0, 10);
        const hrs = Math.max(1, Math.min(12, parseInt(hoursInput.value || 1, 10)));
        totalEl.textContent = price * hrs;
    }

    function reloadAvailability() {
        const url = new URL(window.location.href);
        url.searchParams.set('zone_id', zoneSelect.value);
        url.searchParams.set('date', dateInput.value);
        url.searchParams.set('time', timeInput.value);
        url.searchParams.set('hours', hoursInput.value);
        window.location.href = url.toString();
    }

    zoneSelect.addEventListener('change', reloadAvailability);
    dateInput.addEventListener('change', reloadAvailability);
    timeInput.addEventListener('change', reloadAvailability);
    hoursInput.addEventListener('change', reloadAvailability);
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