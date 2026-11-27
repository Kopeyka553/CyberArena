<?php
$sent = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {$sent = true;
}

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
                            <div class="fs-6">г. Тюмень, ул. Луначарского, 19</div>
                        </div>

                        <div class="mb-3">
                            <div class="booking-sublabel mb-1">ТЕЛЕФОН</div>
                            <a href="tel:+79998887766" class="text-white text-decoration-none fs-6">+7 999 888 77 66</a>
                        </div>

                        <div class="mb-3">
                            <div class="booking-sublabel mb-1">РЕЖИМ РАБОТЫ</div>
                            <div class="fs-6">Круглосуточно, 24/7 без выходных</div>
                        </div>

                        <div class="mb-4">
                            <div class="booking-sublabel mb-1">ПОЧТА</div>
                            <a href="mailto:info@cyberarena.ru" class="text-white text-decoration-none fs-6">info@cyberarena.ru</a>
                        </div>
                    </div>

                    <div class="d-flex gap-2">
                        <a href="#" class="social-icon social-vk" aria-label="VK"><img src="assets/img/vk.png" alt=""></a>
                        <a href="#" class="social-icon social-tg" aria-label="Telegram"><img src="assets/img/tg.png" alt=""></a>
                    </div>
                </div>
            </div>

            <!-- Форма обратной связи -->
            <div class="col-lg-7">
                <div class="cyber-card p-4 p-md-5 h-100">
                    <h2 class="h4 fw-bold mb-4">Написать нам</h2>

                    <?php if ($sent): ?>
                        <div class="alert alert-success py-2 px-3 small mb-4">
                            Сообщение отправлено! Администратор свяжется с вами в ближайшее время.
                        </div>
                    <?php endif; ?>

                    <form method="POST" action="contacts.php">
                        <div class="row g-3 mb-3">
                            <div class="col-md-6">
                                <label class="form-label cyber-label">Ваше имя</label>
                                <input type="text" name="name" class="form-control cyber-input" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label cyber-label">Телефон или Telegram</label>
                                <input type="text" name="contact" class="form-control cyber-input" required>
                            </div>
                        </div>

                        <div class="mb-4">
                            <label class="form-label cyber-label">Сообщение</label>
                            <textarea name="message" rows="4" class="form-control cyber-input" placeholder="Вопрос по бронированию, турнирам или аренде зала..." required></textarea>
                        </div>

                        <button type="submit" class="btn btn-cyber px-4 py-2">Отправить сообщение</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</section>

<?php require_once 'includes/footer.php'; ?>