<?php
require_once 'config/db.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Пускаем только авторизованных админов
if (empty($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'admin') {
    header('Location: index.php');
    exit;
}

$stmt = $pdo->prepare("SELECT role FROM users WHERE id = ? LIMIT 1");
$stmt->execute([$_SESSION['user_id']]);
$currentRole = $stmt->fetchColumn();

if ($currentRole !== 'admin'){
    $_SESSION['role'] = $currentRole ?: 'user';
    header('Location: index.php');
    exit;
}

$xmlPath = __DIR__ . '/data/schedule.xml';
$message = '';
$messageType = 'success';

// Обработка всех действий админки
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];

    // 1. Изменение статуса бронирования
    if ($action === 'booking_status') {
        $bookingId = (int)($_POST['booking_id'] ?? 0);
        $newStatus = $_POST['status'] ?? '';
        if ($bookingId > 0 && in_array($newStatus, ['active', 'completed', 'canceled'], true)) {
            $stmt = $pdo->prepare("UPDATE bookings SET status = ? WHERE id = ?");
            $stmt->execute([$newStatus, $bookingId]);
            $message = "Статус заявки №{$bookingId} обновлён.";
        }
    }

    // 2. Добавление турнира в XML
    elseif ($action === 'add_tournament') {
        $dateRaw    = trim($_POST['date'] ?? '');
        $date       = $dateRaw ? date('d.m.Y', strtotime($dateRaw)) : date('d.m.Y');
        $time       = trim($_POST['time'] ?? '18:00');
        $day        = trim($_POST['day'] ?? 'Суббота');
        $discipline = trim($_POST['discipline'] ?? '');
        $title      = trim($_POST['title'] ?? '');
        $format     = trim($_POST['format'] ?? '5x5');
        $entryFee   = trim($_POST['entry_fee'] ?? 'Бесплатно');
        $prize      = trim($_POST['prize'] ?? '10 000 ₽');
        $status     = trim($_POST['status'] ?? 'Открыта');

        if ($discipline !== '' && $title !== '' && file_exists($xmlPath)) {
            $dom = new DOMDocument('1.0', 'UTF-8');
            $dom->preserveWhiteSpace = false;
            $dom->formatOutput = true;
            $dom->load($xmlPath);

            $root = $dom->documentElement;
            $newId = time();

            $tour = $dom->createElement('tournament');
            $tour->setAttribute('id', (string)$newId);

            $fields = [
                'date'       => $date,
                'time'       => $time,
                'day'        => $day,
                'discipline' => $discipline,
                'title'      => $title,
                'format'     => $format,
                'entry_fee'  => $entryFee,
                'prize'      => $prize,
                'status'     => $status,
            ];

            foreach ($fields as $tag => $val) {
                $el = $dom->createElement($tag);
                $el->appendChild($dom->createTextNode($val));
                $tour->appendChild($el);
            }

            $root->appendChild($tour);
            $dom->save($xmlPath);
            $message = "Турнир «{$title}» добавлен в расписание (XML).";
        }
    }

    // 3. Удаление турнира из XML
    elseif ($action === 'delete_tournament') {
        $tourId = (string)($_POST['tour_id'] ?? '');
        if ($tourId !== '' && file_exists($xmlPath)) {
            $dom = new DOMDocument('1.0', 'UTF-8');
            $dom->preserveWhiteSpace = false;
            $dom->formatOutput = true;
            $dom->load($xmlPath);

            foreach ($dom->getElementsByTagName('tournament') as $node) {
                if ($node->getAttribute('id') === $tourId) {
                    $node->parentNode->removeChild($node);
                    break;
                }
            }
            $dom->save($xmlPath);
            $message = "Турнир удалён из расписания.";
        }
    }

    // 4. Обновление цены игровой зоны
    elseif ($action === 'update_zone') {
        $zoneId = (int)($_POST['zone_id'] ?? 0);
        $price  = (float)($_POST['price_per_hour'] ?? 0);
        if ($zoneId > 0 && $price > 0) {
            $stmt = $pdo->prepare("UPDATE zones SET price_per_hour = ? WHERE id = ?");
            $stmt->execute([$price, $zoneId]);
            $message = "Тариф игровой зоны обновлён.";
        }
    }

    // 5. Добавление новости
    elseif ($action === 'add_news') {
        $title   = trim($_POST['title'] ?? '');
        $content = trim($_POST['content'] ?? '');
        if ($title !== '' && $content !== '') {
            $stmt = $pdo->prepare("INSERT INTO news (title, content) VALUES (?, ?)");
            $stmt->execute([$title, $content]);
            $message = "Новость опубликована.";
        }
    }

    // 6. Удаление новости
    elseif ($action === 'delete_news') {
        $newsId = (int)($_POST['news_id'] ?? 0);
        if ($newsId > 0) {
            $stmt = $pdo->prepare("DELETE FROM news WHERE id = ?");
            $stmt->execute([$newsId]);
            $message = "Новость удалена.";
        }
    }
}

// Загружаем данные для отображения
$bookings = $pdo->query("
    SELECT b.*, u.login AS user_login, z.name AS zone_name
    FROM bookings b
    JOIN users u ON b.user_id = u.id
    JOIN zones z ON b.zone_id = z.id
    ORDER BY b.created_at DESC
    LIMIT 20
")->fetchAll();

$zones = $pdo->query("SELECT * FROM zones ORDER BY id ASC")->fetchAll();
$newsList = $pdo->query("SELECT * FROM news ORDER BY created_at DESC")->fetchAll();

$tournaments = [];
if (file_exists($xmlPath)) {
    $xml = simplexml_load_file($xmlPath);
    if ($xml && isset($xml->tournament)) {
        foreach ($xml->tournament as $t) {
            $tournaments[] = [
                'id'         => (string)$t['id'],
                'date'       => (string)$t->date,
                'time'       => (string)$t->time,
                'discipline' => (string)$t->discipline,
                'title'      => (string)$t->title,
                'format'     => (string)$t->format,
            ];
        }
    }
}

function adminBookingTime($date, $startTime, $hours) {
    $startTs = strtotime("$date $startTime");
    $endTs = $startTs + ($hours * 3600);
    return date('d.m.Y', $startTs) . ' | ' . date('H:i', $startTs) . ' - ' . date('H:i', $endTs);
}

function adminBookingStatus($status) {
    $map = [
        'active' => 'Активна',
        'completed' => 'Завершена',
        'canceled' => 'Отменена'
    ];
    return $map[$status] ?? $status;
}

$pageTitle = 'Панель администратора — CyberArena';
require_once 'includes/header.php';
?>

<section class="py-5">
    <div class="container" style="max-width: 1020px;">

        <?php if ($message): ?>
            <div class="alert alert-<?= $messageType ?> py-2 px-3 small mb-4">
                <?= htmlspecialchars($message) ?>
            </div>
        <?php endif; ?>

        <!-- Шапка админа -->
        <div class="cyber-card p-4 mb-4">
            <div class="d-flex flex-column flex-md-row align-items-center justify-content-between gap-3">
                <div class="d-flex align-items-center gap-3">
                    <div class="profile-avatar">A</div>
                    <div>
                        <div class="fw-bold fs-5">Администратор</div>
                        <div class="small text-secondary"><?= htmlspecialchars($_SESSION['login'] ?? '') ?></div>
                    </div>
                </div>

                <div class="d-flex align-items-center gap-2">
                    <a href="profile.php" class="btn btn-cyber btn-sm px-3 py-2">Перейти в личный кабинет</a>
                    <a href="logout.php" class="btn btn-cyber-outline btn-sm px-3 py-2">Выйти</a>
                </div>
            </div>
        </div>

        <!-- Основной контейнер -->
        <div class="cyber-card p-4 p-md-5 d-flex flex-column gap-5">

            <!-- 1. УПРАВЛЕНИЕ ЗАЯВКАМИ -->
            <div>
                <h2 class="section-title text-center mb-4">УПРАВЛЕНИЕ ЗАЯВКАМИ</h2>

                <?php if (empty($bookings)): ?>
                    <div class="booking-item-card text-center py-4 text-secondary">Заявок на бронирование пока нет.</div>
                <?php else: ?>
                    <div class="d-flex flex-column gap-3">
                        <?php foreach ($bookings as $b): ?>
                            <div class="booking-item-card p-3 px-4">
                                <div class="small text-secondary mb-2">
                                    Игрок: <strong class="text-white"><?= htmlspecialchars($b['user_login']) ?></strong>
                                </div>
                                <div class="d-flex flex-column flex-lg-row align-items-lg-center justify-content-between gap-3">
                                    <div>
                                        <div class="fw-bold">№<?= (int)$b['id'] ?></div>
                                        <div class="booking-sublabel">НОМЕР ЗАЯВКИ</div>
                                    </div>
                                    <div>
                                        <div class="fw-bold">ПК №<?= (int)$b['pc_number'] ?></div>
                                        <div class="booking-sublabel"><?= htmlspecialchars($b['zone_name']) ?></div>
                                    </div>
                                    <div>
                                        <div class="fw-semibold"><?= adminBookingTime($b['booking_date'], $b['start_time'], $b['hours']) ?></div>
                                        <div class="booking-sublabel">ДАТА И ВРЕМЯ</div>
                                    </div>
                                    <div>
                                        <div class="fw-semibold"><?= adminBookingStatus($b['status']) ?></div>
                                        <div class="booking-sublabel">СТАТУС</div>
                                    </div>
                                    <div>
                                        <div class="fw-bold"><?= (int)$b['total_price'] ?> ₽</div>
                                        <div class="booking-sublabel">СТОИМОСТЬ</div>
                                    </div>
                                    <div class="d-flex gap-2">
                                        <form method="POST" action="admin.php">
                                            <input type="hidden" name="action" value="booking_status">
                                            <input type="hidden" name="booking_id" value="<?= (int)$b['id'] ?>">
                                            <input type="hidden" name="status" value="completed">
                                            <button type="submit" class="btn btn-cyber-outline btn-sm px-3">Завершить</button>
                                        </form>
                                        <form method="POST" action="admin.php">
                                            <input type="hidden" name="action" value="booking_status">
                                            <input type="hidden" name="booking_id" value="<?= (int)$b['id'] ?>">
                                            <input type="hidden" name="status" value="canceled">
                                            <button type="submit" class="btn btn-cyber-outline btn-sm px-3">Отменить</button>
                                        </form>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <!-- 2. УПРАВЛЕНИЕ ТУРНИРАМИ (XML) -->
            <div>
                <h2 class="section-title text-center mb-4">УПРАВЛЕНИЕ ТУРНИРАМИ</h2>

                <form method="POST" action="admin.php" class="booking-item-card p-4 mb-3">
                    <input type="hidden" name="action" value="add_tournament">
                    <div class="row g-3">
                        <div class="col-md-3">
                            <label class="form-label cyber-label">Дата</label>
                            <input type="date" name="date" class="form-control cyber-input" value="<?= date('Y-m-d') ?>" required>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label cyber-label">Время</label>
                            <input type="time" name="time" class="form-control cyber-input" value="18:00" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label cyber-label">День недели</label>
                            <select name="day" class="form-select cyber-input">
                                <option>Понедельник</option>
                                <option>Вторник</option>
                                <option>Среда</option>
                                <option>Четверг</option>
                                <option>Пятница</option>
                                <option selected>Суббота</option>
                                <option>Воскресенье</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label cyber-label">Дисциплина</label>
                            <input type="text" name="discipline" class="form-control cyber-input" placeholder="CS2, Dota 2..." required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label cyber-label">Название турнира</label>
                            <input type="text" name="title" class="form-control cyber-input" placeholder="CyberArena Cup" required>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label cyber-label">Формат</label>
                            <input type="text" name="format" class="form-control cyber-input" value="5x5" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label cyber-label">Взнос</label>
                            <input type="text" name="entry_fee" class="form-control cyber-input" value="500 ₽" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label cyber-label">Призовой фонд</label>
                            <input type="text" name="prize" class="form-control cyber-input" value="20 000 ₽" required>
                        </div>
                        <div class="col-12">
                            <button type="submit" class="btn btn-cyber px-4 py-2">Добавить турнир в XML</button>
                        </div>
                    </div>
                </form>

                <?php if (!empty($tournaments)): ?>
                    <div class="d-flex flex-column gap-2">
                        <?php foreach ($tournaments as $t): ?>
                            <div class="booking-item-card d-flex flex-wrap align-items-center justify-content-between gap-2 px-4 py-2 small">
                                <div>
                                    <strong><?= htmlspecialchars($t['date']) ?> <?= htmlspecialchars($t['time']) ?></strong> —
                                    <span class="discipline-badge mx-1"><?= htmlspecialchars($t['discipline']) ?></span>
                                    <?= htmlspecialchars($t['title']) ?> (<?= htmlspecialchars($t['format']) ?>)
                                </div>
                                <form method="POST" action="admin.php">
                                    <input type="hidden" name="action" value="delete_tournament">
                                    <input type="hidden" name="tour_id" value="<?= htmlspecialchars($t['id']) ?>">
                                    <button type="submit" class="btn btn-cyber-outline btn-sm px-3">Удалить</button>
                                </form>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <!-- 3. ТАРИФЫ ЗОН И НОВОСТИ -->
            <div class="row g-4">
                <div class="col-lg-5">
                    <h3 class="h5 fw-bold mb-3">Тарифы игровых зон</h3>
                    <div class="d-flex flex-column gap-2">
                        <?php foreach ($zones as $z): ?>
                            <form method="POST" action="admin.php" class="booking-item-card p-3 d-flex align-items-center justify-content-between gap-2">
                                <input type="hidden" name="action" value="update_zone">
                                <input type="hidden" name="zone_id" value="<?= (int)$z['id'] ?>">
                                <span class="fw-bold small"><?= htmlspecialchars($z['name']) ?></span>
                                <div class="d-flex align-items-center gap-2">
                                    <input type="number" name="price_per_hour" class="form-control cyber-input form-control-sm"
                                           style="width: 90px;" value="<?= (int)$z['price_per_hour'] ?>" required>
                                    <button type="submit" class="btn btn-cyber-outline btn-sm">ОК</button>
                                </div>
                            </form>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="col-lg-7">
                    <h3 class="h5 fw-bold mb-3">Новости клуба</h3>
                    <form method="POST" action="admin.php" class="booking-item-card p-3 mb-3">
                        <input type="hidden" name="action" value="add_news">
                        <div class="mb-2">
                            <input type="text" name="title" class="form-control cyber-input form-control-sm" placeholder="Заголовок новости" required>
                        </div>
                        <div class="mb-2">
                            <textarea name="content" rows="2" class="form-control cyber-input form-control-sm" placeholder="Текст новости..." required></textarea>
                        </div>
                        <button type="submit" class="btn btn-cyber btn-sm px-3">Опубликовать</button>
                    </form>

                    <?php foreach ($newsList as $n): ?>
                        <div class="booking-item-card px-3 py-2 mb-2 d-flex align-items-center justify-content-between gap-2 small">
                            <span class="text-truncate"><?= htmlspecialchars($n['title']) ?></span>
                            <form method="POST" action="admin.php">
                                <input type="hidden" name="action" value="delete_news">
                                <input type="hidden" name="news_id" value="<?= (int)$n['id'] ?>">
                                <button type="submit" class="btn btn-cyber-outline btn-sm">Удалить</button>
                            </form>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>

        </div>
    </div>
</section>

<?php require_once 'includes/footer.php'; ?>