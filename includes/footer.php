</main>
<?php
$visitsFile = __DIR__ . '/../data/visits.json';
$visitsCount = 1;
if (file_exists($visitsFile)) {
    $vData = json_decode(file_get_contents($visitsFile), true);
    $visitsCount = (int)($vData['hits'] ?? 0) + 1;
}
@file_put_contents($visitsFile, json_encode(['hits' => $visitsCount]), LOCK_EX);
?>
<div class="small text-secondary mt-2" id="visitor-counter">
    Просмотров сайта: <span class="text-white fw-semibold"><?= $visitsCount ?></span>
</div>

<footer class="site-footer py-5 mt-5">
    <div class="container">
        <div class="row gy-4 align-items-start">
            <!-- Левая колонка: лого + слоган -->
            <div class="col-md-4">
                <a href="index.php" class="d-inline-block mb-3">
                    <img src="assets/img/logo.png" alt="CyberArena" height="auto" width="auto">
                </a>
                <p class="footer-slogan mb-0">
                    КРУГЛОСУТОЧНЫЙ<br>
                    КИБЕРСПОРТИВНЫЙ<br>
                    КЛУБ
                </p>
            </div>

            <!-- Центр: ссылки в 2 колонки -->
            <div class="col-md-4">
                <div class="row">
                    <div class="col-6">
                        <ul class="list-unstyled footer-links d-flex flex-column gap-2 mb-0">
                            <li><a href="index.php">Главная</a></li>
                            <li><a href="index.php#zones">Игровые зоны</a></li>
                            <li><a href="schedule.php">Расписание</a></li>
                        </ul>
                    </div>
                    <div class="col-6">
                        <ul class="list-unstyled footer-links d-flex flex-column gap-2 mb-0">
                            <li><a href="shop.php">Магазин</a></li>
                            <li><a href="news.php">Новости</a></li>
                            <li><a href="contacts.php">Контакты</a></li>
                        </ul>
                    </div>
                </div>
            </div>

            <!-- Правая колонка: соцсети и контакты -->
            <div class="col-md-4 text-md-end">
                <div class="d-flex justify-content-md-end gap-2 mb-3">
                    <a href="https://vk.com/" class="social-icon social-vk" ><img src="assets/img/vk.png" alt=""></a>
                    <a href="https://t.me/" class="social-icon social-tg" ><img src="assets/img/tg.png" alt=""></a>
                </div>
                <div class="footer-contacts d-flex flex-column gap-1">
                    <a href="tel:+79998887766">+7 999 888 77 66</a>
                    <span>Режим работы: 24/7</span>
                    <span>г. Тюмень, ул. Луначарского 19</span>
                </div>
            </div>
        </div>
    </div>
</footer>

<!-- jQuery + Bootstrap JS + кастомный JS -->
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script>
if (window.jQuery) {
    $.ajaxSetup({
        headers: {
            'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
        }
    });
}
</script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>