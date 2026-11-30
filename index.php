<?php
require_once 'config/db.php';

$pageTitle = 'CyberArena — Киберспортивное пространство 24/7';
$pageDescription = 'Игровой компьютерный клуб в Тюмени: RTX 5060–5070Ti, мониторы до 360 Гц, онлайн-бронирование мест и турниры.';

// 1. Загружаем игровые зоны из БД
$zones = [];
if (isset($pdo)) {
    try {
        $stmt = $pdo->query("SELECT id, name, specs, price_per_hour FROM zones ORDER BY price_per_hour ASC");
        $zones = $stmt->fetchAll();
    } catch (Throwable $e) {
        error_log('Ошибка загрузки зон на главной: ' . $e->getMessage());
        $zones = [];
    }
}

if (empty($zones)) {
    $zones = [
        ['id' => 1, 'name' => 'STANDARD', 'specs' => 'RTX 5060, 144Hz',   'price_per_hour' => 120],
        ['id' => 2, 'name' => 'VIP',      'specs' => 'RTX 5070, 240Hz',   'price_per_hour' => 180],
        ['id' => 3, 'name' => 'BOOTCAMP', 'specs' => 'RTX 5070Ti, 360Hz', 'price_per_hour' => 250],
    ];
}

// 2. Загружаем юудущие турниры из data/schedule.xml и сортируем по дате
$tournaments = [];
$xmlPath = __DIR__ . '/data/schedule.xml';
if (file_exists($xmlPath)) {
    libxml_use_internal_errors(true);
    $xml = simplexml_load_file($xmlPath);
    if ($xml && isset($xml->tournament)) {
        $now = new DateTime();
        foreach ($xml->tournament as $t) {
            $dateStr = trim((string)$t->date);
            $timeStr = trim((string)$t->time);
            $dt = DateTime::createFromFormat('d.m.Y H:i', "$dateStr $timeStr");

            if ($dt && $dt >= $now){
                $tournaments[] = [
                    'timestamp' => $dt->getTimestamp(),
                    'date' => $dateStr,
                    'discipline' => (string)$t->discipline,
                ];
            }
        }
        usort($tournaments, function ($a, $b){
            return $a['timestamp'] <=> $b['timestamp'];
        });
        $tournaments = array_slice($tournaments, 0, 5);
    }
    libxml_clear_errors();
}

require_once 'includes/header.php';
?>

<!-- HERO-БЛОК -->
<section class="hero-section d-flex align-items-center">
    <div class="container">
        <div class="row align-items-center">
            <div class="col-lg-7">
                <h1 class="hero-title mb-3">
                    КИБЕРСПОРТИВНОЕ<br>
                    ПРОСТРАНСТВО 24/7
                </h1>
                <p class="hero-subtitle mb-4">
                    Топовое железо, 360 Гц мониторы, лаунж-зона и регулярные турниры с призовым фондом
                </p>
                <div class="d-flex flex-wrap gap-3">
                    <a href="booking.php" class="btn btn-cyber px-4 py-2">ЗАБРОНИРОВАТЬ МЕСТО</a>
                    <a href="#zones" class="btn btn-cyber-outline px-4 py-2">Смотреть тарифы</a>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- ИГРОВЫЕ ЗОНЫ -->
<section id="zones" class="py-5 mt-3">
    <div class="container">
        <h2 class="section-title mb-4">ИГРОВЫЕ ЗОНЫ</h2>
        <div class="row g-4">
                <?php foreach ($zones as $zone): ?>
                    <div class="col-md-4">
                        <div class="cyber-card zone-card text-center h-100 d-flex flex-column justify-content-between p-4">
                            <div>
                                <h3 class="zone-name mb-2"><?= htmlspecialchars($zone['name']) ?></h3>
                                <p class="zone-specs mb-1"><?= htmlspecialchars($zone['specs']) ?></p>
                                <p class="zone-price mb-4">от <?= (int)$zone['price_per_hour'] ?> ₽/час</p>
                            </div>
                            <a href="booking.php?zone_id=<?= (int)$zone['id'] ?>" class="btn btn-cyber-outline w-100">
                                Выбрать
                            </a>
                        </div>
                    </div>
                <?php endforeach; ?>
                <?php if(empty($zones)):?>
                    <div class="cyber-card p-4 text-center text-secondary">Игровые зоны пока не добавлены</div>
                <?php endif;?>
        </div>
    </div>
</section>

<!-- БЛИЖАЙШИЕ ТУРНИРЫ -->
<section class="py-5">
    <div class="container">
        <h2 class="section-title mb-4">БЛИЖАЙШИЕ ТУРНИРЫ</h2>
        <div class="d-flex flex-column gap-3">
            <?php foreach ($tournaments as $item): ?>
                <div class="tournament-row d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-2 px-4 py-3">
                    <div class="tournament-date"><?= htmlspecialchars($item['date']) ?></div>
                    <div class="tournament-game text-md-center flex-grow-1"><?= htmlspecialchars($item['discipline']) ?></div>
                    <div>
                        <a href="schedule.php" class="btn btn-cyber-outline btn-sm px-4 w-100">Регистрация</a>
                    </div>
                </div>
            <?php endforeach; ?>
            <?php if(empty($tournaments)):?>
                    <div class="cyber-card p-4 text-center text-secondary">Ближайших турниров не запланировано</div>
                <?php endif;?>
        </div>
    </div>
</section>

<!-- БЫСТРОЕ БРОНИРОВАНИЕ -->
<section id="quick-booking" class="py-5">
    <div class="container">
        <h2 class="section-title mb-4">ЗАБРОНИРУЙ МЕСТО</h2>
        <div class="cyber-card quick-booking-card mx-auto p-4 p-md-5">
            <h3 class="text-center quick-booking-title mb-4">
                БЫСТРОЕ<br>БРОНИРОВАНИЕ
            </h3>

            <form action="booking.php" method="GET">
                <div class="mb-3">
                    <label for="qb-zone" class="form-label cyber-label">ИГРОВАЯ ЗОНА</label>
                    <select id="qb-zone" name="zone_id" class="form-select cyber-input">
                        <?php foreach ($zones as $zone): ?>
                            <option value="<?= (int)$zone['id'] ?>">
                                <?= htmlspecialchars($zone['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="row g-3 mb-4">
                    <div class="col-6">
                        <label for="qb-date" class="form-label cyber-label">ДАТА</label>
                        <input type="date" id="qb-date" name="date" class="form-control cyber-input" value="<?= date('Y-m-d') ?>" required>
                    </div>
                    <div class="col-6">
                        <label for="qb-hours" class="form-label cyber-label">ВРЕМЯ</label>
                        <select id="qb-hours" name="hours" class="form-select cyber-input">
                            <option value="1">1 ЧАС</option>
                            <option value="2" selected>2 ЧАСА</option>
                            <option value="3">3 ЧАСА</option>
                            <option value="5">5 ЧАСОВ</option>
                        </select>
                    </div>
                </div>

                <button type="submit" class="btn btn-cyber w-100 py-2">
                    ЗАБРОНИРОВАТЬ МЕСТО
                </button>
            </form>
        </div>
    </div>
</section>

<?php require_once 'includes/footer.php'; ?>