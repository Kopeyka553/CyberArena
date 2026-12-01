<?php
require_once 'config/db.php';
require_once 'includes/csrf.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION['user_id'])) {
    header('Location: index.php');
    exit;
}

// Всегда сверяем актуальную роль из БД
$stmtRole = $pdo->prepare("SELECT role, login FROM users WHERE id = ? LIMIT 1");
$stmtRole->execute([(int)$_SESSION['user_id']]);
$authUser = $stmtRole->fetch();

$currentRole = $authUser['role'] ?? 'user';
$_SESSION['role'] = $currentRole;

if (!in_array($currentRole, ['admin', 'editor'], true)) {
    header('Location: index.php');
    exit;
}

$isAdmin = ($currentRole === 'admin');

$xmlPath      = __DIR__ . '/data/schedule.xml';
$xsdPath      = __DIR__ . '/data/schedule.xsd';
$contactsPath = __DIR__ . '/data/contacts.json';
$backupsDir   = __DIR__ . '/backups';

$message = $_SESSION['admin_msg'] ?? '';
$messageType = $_SESSION['admin_msg_type'] ?? 'success';
unset($_SESSION['admin_msg'], $_SESSION['admin_msg_type']);

function redirectAdmin(string $msg, string $type = 'success'): void
{
    $_SESSION['admin_msg'] = $msg;
    $_SESSION['admin_msg_type'] = $type;
    header('Location: admin.php');
    exit;
}

// Атомарная запись XML с проверкой XSD
function saveScheduleDom(DOMDocument $dom, string $xmlPath, string $xsdPath): bool
{
    if (file_exists($xsdPath)) {
        libxml_use_internal_errors(true);
        $valid = $dom->schemaValidate($xsdPath);
        libxml_clear_errors();
        if (!$valid) {
            return false;
        }
    }
    $tmpFile = $xmlPath . '.tmp.' . uniqid('', true);
    if ($dom->save($tmpFile) === false) {
        return false;
    }
    if (!@rename($tmpFile, $xmlPath)) {
        @unlink($tmpFile);
        return false;
    }
    return true;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if (!verify_csrf()) {
        redirectAdmin('Ошибка безопасности (CSRF). Обновите страницу.', 'danger');
    }

    $action = (string)$_POST['action'];

    // 1. Статус бронирования (только admin)
    if ($action === 'booking_status') {
        if (!$isAdmin) {
            redirectAdmin('Недостаточно прав для управления бронями.', 'danger');
        }
        $bookingId = (int)($_POST['booking_id'] ?? 0);
        $newStatus = (string)($_POST['status'] ?? '');
        if ($bookingId > 0 && in_array($newStatus, ['active', 'completed', 'canceled'], true)) {
            $stmt = $pdo->prepare("UPDATE bookings SET status = ? WHERE id = ?");
            $stmt->execute([$newStatus, $bookingId]);
            redirectAdmin("Статус заявки №{$bookingId} обновлён.");
        }
    }

    // 2. Добавление или редактирование турнира (admin + editor)
    elseif ($action === 'save_tournament') {
        $editId     = is_string($_POST['tour_id'] ?? null) ? trim($_POST['tour_id']) : '';
        $dateRaw    = is_string($_POST['date'] ?? null) ? trim($_POST['date']) : '';
        $time       = is_string($_POST['time'] ?? null) ? trim($_POST['time']) : '';
        $day        = is_string($_POST['day'] ?? null) ? trim($_POST['day']) : '';
        $discipline = is_string($_POST['discipline'] ?? null) ? trim($_POST['discipline']) : '';
        $title      = is_string($_POST['title'] ?? null) ? trim($_POST['title']) : '';
        $format     = is_string($_POST['format'] ?? null) ? trim($_POST['format']) : '';
        $entryFee   = is_string($_POST['entry_fee'] ?? null) ? trim($_POST['entry_fee']) : '';
        $prize      = is_string($_POST['prize'] ?? null) ? trim($_POST['prize']) : '';
        $status     = is_string($_POST['status'] ?? null) ? trim($_POST['status']) : 'Открыта';

        $dt = DateTime::createFromFormat('Y-m-d', $dateRaw);
        $tm = DateTime::createFromFormat('H:i', $time);

        if (!$dt || $dt->format('Y-m-d') !== $dateRaw) {
            redirectAdmin('Укажите корректную дату турнира.', 'danger');
        }
        if (!$tm || $tm->format('H:i') !== $time) {
            redirectAdmin('Укажите корректное время в формате ЧЧ:ММ.', 'danger');
        }
        if ($discipline === '' || $title === '' || $format === '' || $entryFee === '' || $prize === '') {
            redirectAdmin('Заполните все поля турнира.', 'danger');
        }
        if (!in_array($status, ['Открыта', 'Скоро', 'Завершен'], true)) {
            redirectAdmin('Недопустимый статус турнира.', 'danger');
        }

        $formattedDate = $dt->format('d.m.Y');

        $dom = new DOMDocument('1.0', 'UTF-8');
        $dom->preserveWhiteSpace = false;
        $dom->formatOutput = true;

        if (!file_exists($xmlPath) || !$dom->load($xmlPath)) {
            redirectAdmin('Не удалось прочитать schedule.xml.', 'danger');
        }

        $targetNode = null;
        if ($editId !== '') {
            foreach ($dom->getElementsByTagName('tournament') as $node) {
                if ($node->getAttribute('id') === $editId) {
                    $targetNode = $node;
                    break;
                }
            }
        }

        if ($targetNode) {
            while ($targetNode->firstChild) {
                $targetNode->removeChild($targetNode->firstChild);
            }
        } else {
            $targetNode = $dom->createElement('tournament');
            $targetNode->setAttribute('id', bin2hex(random_bytes(4)));
            $dom->documentElement->appendChild($targetNode);
        }

        $fields = [
            'date'       => $formattedDate,
            'time'       => $time,
            'day'        => $day ?: 'Суббота',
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
            $targetNode->appendChild($el);
        }

        if (!saveScheduleDom($dom, $xmlPath, $xsdPath)) {
            redirectAdmin('Ошибка сохранения XML (проверьте права записи и формат полей).', 'danger');
        }

        redirectAdmin($editId !== '' ? "Турнир «{$title}» обновлён." : "Турнир «{$title}» добавлен в расписание.");
    }

    // 3. Удаление турнира (admin + editor)
    elseif ($action === 'delete_tournament') {
        $tourId = is_string($_POST['tour_id'] ?? null) ? trim($_POST['tour_id']) : '';
        $dom = new DOMDocument('1.0', 'UTF-8');
        $dom->preserveWhiteSpace = false;
        $dom->formatOutput = true;

        if ($tourId === '' || !file_exists($xmlPath) || !$dom->load($xmlPath)) {
            redirectAdmin('Ошибка чтения файла расписания.', 'danger');
        }

        $removed = false;
        foreach ($dom->getElementsByTagName('tournament') as $node) {
            if ($node->getAttribute('id') === $tourId) {
                $node->parentNode->removeChild($node);
                $removed = true;
                break;
            }
        }

        if (!$removed || !saveScheduleDom($dom, $xmlPath, $xsdPath)) {
            redirectAdmin('Не удалось удалить турнир из файла.', 'danger');
        }
        redirectAdmin('Турнир удалён из расписания.');
    }

    // 4. Обновление зоны (admin + editor)
    elseif ($action === 'update_zone') {
        $zoneId = (int)($_POST['zone_id'] ?? 0);
        $price  = (float)($_POST['price_per_hour'] ?? 0);
        $specs  = is_string($_POST['specs'] ?? null) ? trim($_POST['specs']) : '';
        if ($zoneId > 0 && $price > 0 && $specs !== '') {
            $stmt = $pdo->prepare("UPDATE zones SET price_per_hour = ?, specs = ? WHERE id = ?");
            $stmt->execute([$price, $specs, $zoneId]);
            redirectAdmin('Параметры игровой зоны обновлены.');
        }
        redirectAdmin('Некорректные данные игровой зоны.', 'danger');
    }

    // 5. Добавление или редактирование новости (admin + editor)
    elseif ($action === 'save_news') {
        $newsId  = (int)($_POST['news_id'] ?? 0);
        $title   = is_string($_POST['title'] ?? null) ? trim($_POST['title']) : '';
        $content = is_string($_POST['content'] ?? null) ? trim($_POST['content']) : '';

        if ($title === '' || $content === '') {
            redirectAdmin('Заполните заголовок и текст новости.', 'danger');
        }

        if ($newsId > 0) {
            $stmt = $pdo->prepare("UPDATE news SET title = ?, content = ? WHERE id = ?");
            $stmt->execute([$title, $content, $newsId]);
            redirectAdmin('Новость обновлена.');
        } else {
            $stmt = $pdo->prepare("INSERT INTO news (title, content) VALUES (?, ?)");
            $stmt->execute([$title, $content]);
            redirectAdmin('Новость опубликована.');
        }
    }

    // 6. Удаление новости (admin + editor)
    elseif ($action === 'delete_news') {
        $newsId = (int)($_POST['news_id'] ?? 0);
        if ($newsId > 0) {
            $stmt = $pdo->prepare("DELETE FROM news WHERE id = ?");
            $stmt->execute([$newsId]);
            redirectAdmin('Новость удалена.');
        }
    }

    // 7. Обновление контактов клуба (admin + editor)
    elseif ($action === 'save_contacts') {
        $data = [
            'address'  => trim((string)($_POST['address'] ?? '')),
            'phone'    => trim((string)($_POST['phone'] ?? '')),
            'schedule' => trim((string)($_POST['schedule'] ?? '')),
            'email'    => trim((string)($_POST['email'] ?? '')),
            'vk'       => trim((string)($_POST['vk'] ?? 'https://vk.com/')),
            'tg'       => trim((string)($_POST['tg'] ?? 'https://t.me/')),
        ];
        if (file_put_contents($contactsPath, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), LOCK_EX) === false) {
            redirectAdmin('Не удалось сохранить контакты.', 'danger');
        }
        redirectAdmin('Контактная информация клуба обновлена.');
    }

    // 8. Резервное копирование материалов (только admin)
    elseif ($action === 'create_backup') {
        if (!$isAdmin) {
            redirectAdmin('Резервное копирование доступно только администратору.', 'danger');
        }
        if (!is_dir($backupsDir) && !@mkdir($backupsDir, 0755, true)) {
            redirectAdmin('Не удалось создать каталог backups/.', 'danger');
        }

        $stamp = date('Y-m-d_H-i-s');
        $targetDir = $backupsDir . '/backup_' . $stamp;
        if (!@mkdir($targetDir, 0755, true)) {
            redirectAdmin('Ошибка создания папки бэкапа.', 'danger');
        }

        if (file_exists($xmlPath)) {
            copy($xmlPath, $targetDir . '/schedule.xml');
        }
        if (file_exists($contactsPath)) {
            copy($contactsPath, $targetDir . '/contacts.json');
        }

        // Сохраняем дамп контентных таблиц БД в JSON
        $dbSnapshot = [
            'zones'    => $pdo->query("SELECT * FROM zones")->fetchAll(),
            'products' => $pdo->query("SELECT * FROM products")->fetchAll(),
            'news'     => $pdo->query("SELECT * FROM news")->fetchAll(),
        ];
        file_put_contents($targetDir . '/db_materials.json', json_encode($dbSnapshot, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), LOCK_EX);

        redirectAdmin("Резервная копия backup_{$stamp} успешно создана.");
    }

    // 9. Восстановление из резервной копии (только admin)
    elseif ($action === 'restore_backup') {
        if (!$isAdmin) {
            redirectAdmin('Восстановление доступно только администратору.', 'danger');
        }
        $backupName = basename((string)($_POST['backup_name'] ?? ''));
        $sourceDir = $backupsDir . '/' . $backupName;

        if ($backupName === '' || !is_dir($sourceDir)) {
            redirectAdmin('Выбранная резервная копия не найдена.', 'danger');
        }

        if (file_exists($sourceDir . '/schedule.xml')) {
            copy($sourceDir . '/schedule.xml', $xmlPath);
        }
        if (file_exists($sourceDir . '/contacts.json')) {
            copy($sourceDir . '/contacts.json', $contactsPath);
        }
        if (file_exists($sourceDir . '/db_materials.json')) {
            $snap = json_decode(file_get_contents($sourceDir . '/db_materials.json'), true);
            if (is_array($snap) && isset($snap['news'])) {
                $pdo->exec("DELETE FROM news");
                $stmtIns = $pdo->prepare("INSERT INTO news (id, title, content, created_at) VALUES (?, ?, ?, ?)");
                foreach ($snap['news'] as $n) {
                    $stmtIns->execute([$n['id'], $n['title'], $n['content'], $n['created_at']]);
                }
            }
        }

        redirectAdmin("Материалы восстановлены из копии {$backupName}.");
    }
}

// Загрузка данных для отображения
$bookings = $isAdmin ? $pdo->query("
    SELECT b.*, u.login AS user_login, z.name AS zone_name
    FROM bookings b
    JOIN users u ON b.user_id = u.id
    JOIN zones z ON b.zone_id = z.id
    ORDER BY b.created_at DESC
    LIMIT 20
")->fetchAll() : [];

$zones = $pdo->query("SELECT * FROM zones ORDER BY id ASC")->fetchAll();
$newsList = $pdo->query("SELECT * FROM news ORDER BY created_at DESC")->fetchAll();

$contacts = [
    'address'  => 'г. Тюмень, ул. Луначарского, 19',
    'phone'    => '+7 999 888 77 66',
    'schedule' => 'Круглосуточно, 24/7 без выходных',
    'email'    => 'info@cyberarena.ru',
    'vk'       => 'https://vk.com/',
    'tg'       => 'https://t.me/',
];
if (file_exists($contactsPath)) {
    $loaded = json_decode(file_get_contents($contactsPath), true);
    if (is_array($loaded)) {
        $contacts = array_merge($contacts, $loaded);
    }
}

$tournaments = [];
if (file_exists($xmlPath)) {
    libxml_use_internal_errors(true);
    $xml = simplexml_load_file($xmlPath);
    if ($xml && isset($xml->tournament)) {
        foreach ($xml->tournament as $t) {
            $dtObj = DateTime::createFromFormat('d.m.Y', (string)$t->date);
            $tournaments[] = [
                'id'         => (string)$t['id'],
                'date'       => (string)$t->date,
                'date_iso'   => $dtObj ? $dtObj->format('Y-m-d') : date('Y-m-d'),
                'time'       => (string)$t->time,
                'day'        => (string)$t->day,
                'discipline' => (string)$t->discipline,
                'title'      => (string)$t->title,
                'format'     => (string)$t->format,
                'entry_fee'  => (string)$t->entry_fee,
                'prize'      => (string)$t->prize,
                'status'     => (string)$t->status,
            ];
        }
    }
    libxml_clear_errors();
}

$backups = [];
if ($isAdmin && is_dir($backupsDir)) {
    foreach (scandir($backupsDir, SCANDIR_SORT_DESCENDING) as $entry) {
        if ($entry !== '.' && $entry !== '..' && is_dir($backupsDir . '/' . $entry)) {
            $backups[] = $entry;
        }
    }
}

function adminBookingTime($date, $startTime, $hours)
{
    $startTs = strtotime("$date $startTime");
    $endTs = $startTs + ($hours * 3600);
    return date('d.m.Y', $startTs) . ' | ' . date('H:i', $startTs) . ' - ' . date('H:i', $endTs);
}

function adminBookingStatus($status)
{
    $map = [
        'active'    => 'Активна',
        'completed' => 'Завершена',
        'canceled'  => 'Отменена',
    ];
    return $map[$status] ?? $status;
}

$pageTitle = ($isAdmin ? 'Панель администратора' : 'Панель редактора') . ' — CyberArena';
require_once 'includes/header.php';
?>

<section class="py-5">
    <div class="container" style="max-width: 1040px;">

        <?php if ($message): ?>
            <div class="alert alert-<?= htmlspecialchars($messageType) ?> py-2 px-3 small mb-4">
                <?= htmlspecialchars($message) ?>
            </div>
        <?php endif; ?>

        <!-- Шапка панели -->
        <div class="cyber-card p-4 mb-4">
            <div class="d-flex flex-column flex-md-row align-items-center justify-content-between gap-3">
                <div class="d-flex align-items-center gap-3">
                    <div class="profile-avatar"><?= $isAdmin ? 'A' : 'E' ?></div>
                    <div>
                        <div class="fw-bold fs-5"><?= $isAdmin ? 'Администратор' : 'Редактор материалов' ?></div>
                        <div class="small text-secondary"><?= htmlspecialchars($authUser['login'] ?? '') ?></div>
                    </div>
                </div>

                <div class="d-flex align-items-center gap-2">
                    <a href="profile.php" class="btn btn-cyber btn-sm px-3 py-2">Перейти в личный кабинет</a>
                    <form method="POST" action="logout.php" class="d-inline">
                        <?= csrf_field() ?>
                        <button type="submit" class="btn btn-cyber-outline btn-sm px-3 py-2">Выйти</button>
                    </form>
                </div>
            </div>
        </div>

        <div class="cyber-card p-4 p-md-5 d-flex flex-column gap-5">

            <!-- 1. УПРАВЛЕНИЕ ЗАЯВКАМИ (Только для admin) -->
            <?php if ($isAdmin): ?>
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
                                        <div class="fw-bold"><?= number_format((float)$b['total_price'], 2, '.', ' ') ?> ₽</div>
                                        <div class="booking-sublabel">СТОИМОСТЬ</div>
                                    </div>
                                    <div class="d-flex gap-2">
                                        <form method="POST" action="admin.php">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="booking_status">
                                            <input type="hidden" name="booking_id" value="<?= (int)$b['id'] ?>">
                                            <input type="hidden" name="status" value="completed">
                                            <button type="submit" class="btn btn-cyber-outline btn-sm px-3">Завершить</button>
                                        </form>
                                        <form method="POST" action="admin.php">
                                            <?= csrf_field() ?>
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
            <?php endif; ?>

            <!-- 2. УПРАВЛЕНИЕ ТУРНИРАМИ (XML) -->
            <div>
                <h2 class="section-title text-center mb-4">УПРАВЛЕНИЕ ТУРНИРАМИ (XML)</h2>

                <form method="POST" action="admin.php" class="booking-item-card p-4 mb-3">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="save_tournament">
                    <input type="hidden" name="tour_id" id="editTourId" value="">
                    <div class="row g-3">
                        <div class="col-md-3">
                            <label class="form-label cyber-label">Дата</label>
                            <input type="date" name="date" id="tourDate" class="form-control cyber-input" value="<?= date('Y-m-d') ?>" required>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label cyber-label">Время</label>
                            <input type="time" name="time" id="tourTime" class="form-control cyber-input" value="18:00" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label cyber-label">День недели</label>
                            <select name="day" id="tourDay" class="form-select cyber-input">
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
                            <input type="text" name="discipline" id="tourDiscipline" class="form-control cyber-input" placeholder="CS2, Dota 2..." required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label cyber-label">Название турнира</label>
                            <input type="text" name="title" id="tourTitle" class="form-control cyber-input" placeholder="CyberArena Cup" required>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label cyber-label">Формат</label>
                            <input type="text" name="format" id="tourFormat" class="form-control cyber-input" value="5x5" required>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label cyber-label">Взнос</label>
                            <input type="text" name="entry_fee" id="tourFee" class="form-control cyber-input" value="500 ₽" required>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label cyber-label">Призовой</label>
                            <input type="text" name="prize" id="tourPrize" class="form-control cyber-input" value="20 000 ₽" required>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label cyber-label">Статус</label>
                            <select name="status" id="tourStatus" class="form-select cyber-input">
                                <option value="Открыта">Открыта</option>
                                <option value="Скоро">Скоро</option>
                                <option value="Завершен">Завершен</option>
                            </select>
                        </div>
                        <div class="col-12 d-flex gap-2">
                            <button type="submit" class="btn btn-cyber px-4 py-2" id="tourSubmitBtn">Добавить турнир</button>
                            <button type="button" class="btn btn-cyber-outline px-3 py-2 d-none" id="tourCancelEditBtn">Отмена</button>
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
                                    <?= htmlspecialchars($t['title']) ?> (<?= htmlspecialchars($t['format']) ?>, <?= htmlspecialchars($t['status']) ?>)
                                </div>
                                <div class="d-flex gap-2">
                                    <button type="button"
                                            class="btn btn-cyber-outline btn-sm px-3 js-edit-tour"
                                            data-tour='<?= htmlspecialchars(json_encode($t, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>'>
                                        Изменить
                                    </button>
                                    <form method="POST" action="admin.php">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="delete_tournament">
                                        <input type="hidden" name="tour_id" value="<?= htmlspecialchars($t['id']) ?>">
                                        <button type="submit" class="btn btn-cyber-outline btn-sm px-3">Удалить</button>
                                    </form>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <!-- 3. ТАРИФЫ И ОПИСАНИЯ ЗОН + КОНТАКТЫ -->
            <div class="row g-4">
                <div class="col-lg-6">
                    <h3 class="h5 fw-bold mb-3">Игровые зоны и тарифы</h3>
                    <div class="d-flex flex-column gap-2">
                        <?php foreach ($zones as $z): ?>
                            <form method="POST" action="admin.php" class="booking-item-card p-3">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="update_zone">
                                <input type="hidden" name="zone_id" value="<?= (int)$z['id'] ?>">
                                <div class="d-flex justify-content-between align-items-center mb-2">
                                    <span class="fw-bold small"><?= htmlspecialchars($z['name']) ?></span>
                                    <div class="d-flex align-items-center gap-2">
                                        <input type="number" name="price_per_hour" class="form-control cyber-input form-control-sm"
                                               style="width: 95px;" value="<?= (int)$z['price_per_hour'] ?>" required>
                                        <button type="submit" class="btn btn-cyber-outline btn-sm">ОК</button>
                                    </div>
                                </div>
                                <input type="text" name="specs" class="form-control cyber-input form-control-sm"
                                       value="<?= htmlspecialchars($z['specs']) ?>" placeholder="Описание железа" required>
                            </form>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="col-lg-6">
                    <h3 class="h5 fw-bold mb-3">Контакты клуба</h3>
                    <form method="POST" action="admin.php" class="booking-item-card p-3 d-flex flex-column gap-2">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="save_contacts">
                        <input type="text" name="address" class="form-control cyber-input form-control-sm" value="<?= htmlspecialchars($contacts['address']) ?>" placeholder="Адрес" required>
                        <input type="text" name="phone" class="form-control cyber-input form-control-sm" value="<?= htmlspecialchars($contacts['phone']) ?>" placeholder="Телефон" required>
                        <input type="text" name="schedule" class="form-control cyber-input form-control-sm" value="<?= htmlspecialchars($contacts['schedule']) ?>" placeholder="Режим работы" required>
                        <input type="email" name="email" class="form-control cyber-input form-control-sm" value="<?= htmlspecialchars($contacts['email']) ?>" placeholder="Email" required>
                        <button type="submit" class="btn btn-cyber btn-sm mt-1">Сохранить контакты</button>
                    </form>
                </div>
            </div>

            <!-- 4. УПРАВЛЕНИЕ НОВОСТЯМИ -->
            <div>
                <h3 class="h5 fw-bold mb-3">Новости клуба</h3>
                <form method="POST" action="admin.php" class="booking-item-card p-3 mb-3">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="save_news">
                    <input type="hidden" name="news_id" id="editNewsId" value="0">
                    <div class="mb-2">
                        <input type="text" name="title" id="newsTitle" class="form-control cyber-input form-control-sm" placeholder="Заголовок новости" required>
                    </div>
                    <div class="mb-2">
                        <textarea name="content" id="newsContent" rows="2" class="form-control cyber-input form-control-sm" placeholder="Текст новости..." required></textarea>
                    </div>
                    <div class="d-flex gap-2">
                        <button type="submit" class="btn btn-cyber btn-sm px-3" id="newsSubmitBtn">Опубликовать</button>
                        <button type="button" class="btn btn-cyber-outline btn-sm px-3 d-none" id="newsCancelBtn">Отмена</button>
                    </div>
                </form>

                <?php foreach ($newsList as $n): ?>
                    <div class="booking-item-card px-3 py-2 mb-2 d-flex align-items-center justify-content-between gap-2 small">
                        <span class="text-truncate"><?= htmlspecialchars($n['title']) ?></span>
                        <div class="d-flex gap-2">
                            <button type="button"
                                    class="btn btn-cyber-outline btn-sm js-edit-news"
                                    data-id="<?= (int)$n['id'] ?>"
                                    data-title="<?= htmlspecialchars($n['title'], ENT_QUOTES, 'UTF-8') ?>"
                                    data-content="<?= htmlspecialchars($n['content'], ENT_QUOTES, 'UTF-8') ?>">
                                Изменить
                            </button>
                            <form method="POST" action="admin.php">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="delete_news">
                                <input type="hidden" name="news_id" value="<?= (int)$n['id'] ?>">
                                <button type="submit" class="btn btn-cyber-outline btn-sm">Удалить</button>
                            </form>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <!-- 5. РЕЗЕРВНОЕ КОПИРОВАНИЕ И ВОССТАНОВЛЕНИЕ (Только для admin) -->
            <?php if ($isAdmin): ?>
            <div>
                <h3 class="h5 fw-bold mb-3">Резервное копирование материалов</h3>
                <div class="booking-item-card p-3">
                    <form method="POST" action="admin.php" class="mb-3">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="create_backup">
                        <button type="submit" class="btn btn-cyber btn-sm px-4">Создать резервную копию (XML + Контакты + БД)</button>
                    </form>

                    <?php if (empty($backups)): ?>
                        <div class="small text-secondary">Резервных копий пока нет.</div>
                    <?php else: ?>
                        <div class="d-flex flex-column gap-2">
                            <?php foreach ($backups as $bk): ?>
                                <div class="d-flex justify-content-between align-items-center border-top border-secondary border-opacity-25 pt-2 small">
                                    <span><?= htmlspecialchars($bk) ?></span>
                                    <form method="POST" action="admin.php">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="restore_backup">
                                        <input type="hidden" name="backup_name" value="<?= htmlspecialchars($bk) ?>">
                                        <button type="submit" class="btn btn-cyber-outline btn-sm">Восстановить</button>
                                    </form>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>

        </div>
    </div>
</section>

<script>
document.addEventListener('DOMContentLoaded', function () {
    // Подстановка турнира для редактирования
    $('.js-edit-tour').on('click', function () {
        const t = $(this).data('tour');
        $('#editTourId').val(t.id);
        $('#tourDate').val(t.date_iso);
        $('#tourTime').val(t.time);
        $('#tourDay').val(t.day);
        $('#tourDiscipline').val(t.discipline);
        $('#tourTitle').val(t.title);
        $('#tourFormat').val(t.format);
        $('#tourFee').val(t.entry_fee);
        $('#tourPrize').val(t.prize);
        $('#tourStatus').val(t.status);
        $('#tourSubmitBtn').text('Сохранить изменения');
        $('#tourCancelEditBtn').removeClass('d-none');
    });

    $('#tourCancelEditBtn').on('click', function () {
        $('#editTourId').val('');
        $('#tourSubmitBtn').text('Добавить турнир');
        $(this).addClass('d-none');
    });

    // Подстановка новости для редактирования
    $('.js-edit-news').on('click', function () {
        $('#editNewsId').val($(this).data('id'));
        $('#newsTitle').val($(this).data('title'));
        $('#newsContent').val($(this).data('content'));
        $('#newsSubmitBtn').text('Сохранить новость');
        $('#newsCancelBtn').removeClass('d-none');
    });

    $('#newsCancelBtn').on('click', function () {
        $('#editNewsId').val('0');
        $('#newsTitle').val('');
        $('#newsContent').val('');
        $('#newsSubmitBtn').text('Опубликовать');
        $(this).addClass('d-none');
    });
});
</script>

<?php require_once 'includes/footer.php'; ?>