<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$contactsFile = __DIR__ . '/data/contacts.json';
$feedbackFile = __DIR__ . '/data/feedback.json';

// Контакты клуба (редактируются из админки)
$contacts = [
    'address'  => 'г. Тюмень, ул. Луначарского, 19',
    'phone'    => '+7 999 888 77 66',
    'schedule' => 'Круглосуточно, 24/7 без выходных',
    'email'    => 'info@cyberarena.ru',
    'vk'       => 'https://vk.com/',
    'tg'       => 'https://t.me/',
];

if (file_exists($contactsFile)) {
    $loaded = json_decode(file_get_contents($contactsFile), true);
    if (is_array($loaded)) {
        $contacts = array_merge($contacts, $loaded);
    }
}

$errors = [];
$success = $_SESSION['contact_success'] ?? '';
unset($_SESSION['contact_success']);

$name = '';
$contact = '';
$messageText = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name        = is_string($_POST['name'] ?? null) ? trim($_POST['name']) : '';
    $contact     = is_string($_POST['contact'] ?? null) ? trim($_POST['contact']) : '';
    $messageText = is_string($_POST['message'] ?? null) ? trim($_POST['message']) : '';

    if ($name === '' || mb_strlen($name) > 100) {
        $errors[] = 'Укажите ваше имя (до 100 символов).';
    }
    if ($contact === '' || mb_strlen($contact) > 100) {
        $errors[] = 'Укажите телефон или Telegram для связи (до 100 символов).';
    }
    if ($messageText === '' || mb_strlen($messageText) > 1000) {
        $errors[] = 'Введите текст сообщения (до 1000 символов).';
    }

    if (empty($errors)) {
        $list = [];
        if (file_exists($feedbackFile)) {
            $decoded = json_decode(file_get_contents($feedbackFile), true);
            if (is_array($decoded)) {
                $list = $decoded;
            }
        }

        $list[] = [
            'id'         => uniqid('msg_', true),
            'name'       => $name,
            'contact'    => $contact,
            'message'    => $messageText,
            'created_at' => date('Y-m-d H:i:s'),
        ];

        $written = file_put_contents(
            $feedbackFile,
            json_encode($list, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
            LOCK_EX
        );

        if ($written === false) {
            error_log('Failed to write feedback.json');
            $errors[] = 'Не удалось сохранить обращение. Попробуйте позже.';
        } else {
            $_SESSION['contact_success'] = 'Сообщение сохранено! Администратор свяжется с вами в ближайшее время.';
            header('Location: contacts.php');
            exit;
        }
    }
}

$phoneHref = preg_replace('/[^0-9\+]/', '', $contacts['phone']);

$pageTitle = 'Контакты — CyberArena';
require_once 'includes/header.php';
?>

<section class="py-5">
    <div class="container">
        <h1 class="section-title mb-4">КОНТАКТЫ</h1>

        <div class="row g-4">
            <!-- Информация -->
            <div class="col-lg-5">
                <div class="cyber-card p-4 p-md-5 h-100 d-flex flex-column justify-content-between">
                    <div>
                        <h2 class="h4 fw-bold mb-4">CyberArena Тюмень</h2>

                        <div class="mb-3">
                            <div class="booking-sublabel mb-1">АДРЕС</div>
                            <div class="fs-6"><?= htmlspecialchars($contacts['address']) ?></div>
                        </div>

                        <div class="mb-3">
                            <div class="booking-sublabel mb-1">ТЕЛЕФОН</div>
                            <a href="tel:<?= htmlspecialchars($phoneHref) ?>" class="text-white text-decoration-none fs-6">
                                <?= htmlspecialchars($contacts['phone']) ?>
                            </a>
                        </div>

                        <div class="mb-3">
                            <div class="booking-sublabel mb-1">РЕЖИМ РАБОТЫ</div>
                            <div class="fs-6"><?= htmlspecialchars($contacts['schedule']) ?></div>
                        </div>

                        <div class="mb-4">
                            <div class="booking-sublabel mb-1">ПОЧТА</div>
                            <a href="mailto:<?= htmlspecialchars($contacts['email']) ?>" class="text-white text-decoration-none fs-6">
                                <?= htmlspecialchars($contacts['email']) ?>
                            </a>
                        </div>
                    </div>

                    <div class="d-flex gap-2">
                        <a href="<?= htmlspecialchars($contacts['vk']) ?>" target="_blank" rel="noopener noreferrer" class="social-icon social-vk" aria-label="VK">VK</a>
                        <a href="<?= htmlspecialchars($contacts['tg']) ?>" target="_blank" rel="noopener noreferrer" class="social-icon social-tg" aria-label="Telegram">TG</a>
                    </div>
                </div>
            </div>

            <!-- Форма обратной связи -->
            <div class="col-lg-7">
                <div class="cyber-card p-4 p-md-5 h-100">
                    <h2 class="h4 fw-bold mb-4">Написать нам</h2>

                    <?php if ($success): ?>
                        <div class="alert alert-success py-2 px-3 small mb-4">
                            <?= htmlspecialchars($success) ?>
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

                    <form method="POST" action="contacts.php">
                        <?= csrf_field() ?>
                        <div class="row g-3 mb-3">
                            <div class="col-md-6">
                                <label class="form-label cyber-label">Ваше имя</label>
                                <input type="text" name="name" class="form-control cyber-input" value="<?= htmlspecialchars($name) ?>" maxlength="100" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label cyber-label">Телефон или Telegram</label>
                                <input type="text" name="contact" class="form-control cyber-input" value="<?= htmlspecialchars($contact) ?>" maxlength="100" required>
                            </div>
                        </div>

                        <div class="mb-4">
                            <label class="form-label cyber-label">Сообщение</label>
                            <textarea name="message" rows="4" class="form-control cyber-input" maxlength="1000" placeholder="Вопрос по бронированию, турнирам или аренде зала..." required><?= htmlspecialchars($messageText) ?></textarea>
                        </div>

                        <button type="submit" class="btn btn-cyber px-4 py-2">Отправить сообщение</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</section>

<?php require_once 'includes/footer.php'; ?>