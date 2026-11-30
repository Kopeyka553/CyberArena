<?php
require_once 'config/db.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['cart']) || !is_array($_SESSION['cart'])) {
    $_SESSION['cart'] = [];
}

// Текущий пользователь
$user = null;
if (!empty($_SESSION['user_id'])) {
    $stmt = $pdo->prepare("SELECT id, login, balance FROM users WHERE id = ? LIMIT 1");
    $stmt->execute([$_SESSION['user_id']]);
    $user = $stmt->fetch();
}

// Загружаем все товары из БД
$products = $pdo->query("SELECT id, name, category, price, image FROM products ORDER BY id ASC")->fetchAll();
$productsById = [];
foreach ($products as $p) {
    $productsById[(int)$p['id']] = $p;
}

$errors = [];
$success = '';

// Оформление заказа
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'checkout') {
    $pcNumber = trim($_POST['pc_number'] ?? '');
    $comment  = trim($_POST['comment'] ?? '');

    if (!$user) {
        $errors[] = 'Для оформления заказа и оплаты с баланса необходимо войти в аккаунт.';
    }
    if (empty($_SESSION['cart'])) {
        $errors[] = 'Корзина пуста. Добавьте хотя бы один товар.';
    }
    if ($pcNumber === '') {
        $errors[] = 'Укажите номер ПК, к которому принести заказ (или напишите «Стойка»).';
    }

    if (empty($errors)) {
        $orderTotal = 0;
        $orderItems = [];

        foreach ($_SESSION['cart'] as $pid => $qty) {
            if (!isset($productsById[$pid]) || $qty <= 0) continue;
            $price = (float)$productsById[$pid]['price'];
            $orderTotal += $price * $qty;
            $orderItems[] = [
                'product_id' => (int)$pid,
                'quantity'   => (int)$qty,
                'price'      => $price,
            ];
        }

        if (empty($orderItems)) {
            $errors[] = 'Товары из корзины больше недоступны.';
        } elseif ((float)$user['balance'] < $orderTotal) {
            $errors[] = 'Недостаточно средств на балансе. Пополните счёт в личном кабинете.';
        } else {
            try {
                $pdo->beginTransaction();

                // Списываем деньги с баланса
                $stmt = $pdo->prepare("UPDATE users SET balance = balance - ? WHERE id = ?");
                $stmt->execute([$orderTotal, $user['id']]);

                // Создаём заказ
                $stmt = $pdo->prepare("
                    INSERT INTO orders (user_id, pc_number, comment, total_price, status)
                    VALUES (?, ?, ?, ?, 'new')
                ");
                $stmt->execute([$user['id'], $pcNumber, $comment, $orderTotal]);
                $orderId = (int)$pdo->lastInsertId();

                // Записываем состав заказа
                $stmtItem = $pdo->prepare("
                    INSERT INTO order_items (order_id, product_id, quantity, price)
                    VALUES (?, ?, ?, ?)
                ");
                foreach ($orderItems as $item) {
                    $stmtItem->execute([$orderId, $item['product_id'], $item['quantity'], $item['price']]);
                }

                $pdo->commit();

                $user['balance'] -= $orderTotal;
                $_SESSION['cart'] = [];
                $success = "Заказ №{$orderId} оформлен! Списано " . (int)$orderTotal . " ₽. Скоро принесём к ПК {$pcNumber}.";
            } catch (PDOException $e) {
                $pdo->rollBack();
                $errors[] = 'Ошибка при оформлении заказа: ' . $e->getMessage();
            }
        }
    }
}

// Собираем начальное состояние корзины для первого рендера
$cartItems = [];
$cartTotal = 0;
foreach ($_SESSION['cart'] as $pid => $qty) {
    if (!isset($productsById[$pid])) continue;
    $p = $productsById[$pid];
    $cartTotal += (float)$p['price'] * $qty;
    $cartItems[] = [
        'id'    => (int)$p['id'],
        'name'  => $p['name'],
        'price' => (int)$p['price'],
        'qty'   => (int)$qty,
    ];
}

$pageTitle = 'Магазин — CyberArena';
require_once 'includes/header.php';
?>

<section class="py-5">
    <div class="container">
        <h1 class="section-title mb-4">
            МАГАЗИН МЕРЧА, ДЕВАЙСОВ<br>И СНЕКОВ
        </h1>

        <!-- Фильтры категорий -->
        <div class="shop-tabs d-inline-flex flex-wrap mb-4">
            <button type="button" class="shop-tab active" data-category="all">Все товары</button>
            <button type="button" class="shop-tab" data-category="merch">Мерч</button>
            <button type="button" class="shop-tab" data-category="peripherals">Девайсы</button>
            <button type="button" class="shop-tab" data-category="snacks">Напитки и снеки</button>
        </div>

        <!-- Сетка товаров -->
        <?php if (empty($products)): ?>
            <div class="cyber-card p-5 text-center text-secondary mb-5">
                Товаров пока нет.
            </div>
        <?php else: ?>
            <div class="row g-4 mb-5" id="productsGrid">
                <?php foreach ($products as $p): ?>
                    <div class="col-md-6 col-lg-4 product-col" data-category="<?= htmlspecialchars($p['category']) ?>">
                        <div class="cyber-card product-card h-100 d-flex flex-column p-4 text-center">
                            <div class="product-img-wrap mb-3">
                                <?php if(!empty($p['image']) && file_exists(__DIR__ . "/" . $p['image'])):?>
                                    <img src="<?= htmlspecialchars($p['image']) ?>"
                                        alt="<?= htmlspecialchars($p['name']) ?>"
                                        class="img-fluid">
                                <?php else: ?>
                                    <span class="text-secondary small">Нет фото</span>
                                <?php endif; ?>
                            </div>
                            <h2 class="h6 fw-bold mb-1"><?= htmlspecialchars($p['name']) ?></h2>
                            <div class="text-secondary mb-3"><?= number_format($p['price'], 0, '.', ' ') ?> ₽</div>
                            <button type="button"
                                    class="btn btn-cyber-outline w-100 mt-auto js-add-to-cart"
                                    data-id="<?= (int)$p['id'] ?>">
                                Добавить в корзину
                            </button>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <!-- Блок Корзины и Оформления -->
        <div class="cyber-card p-4 p-md-5" id="cartSection">
            <h2 class="text-center h3 fw-bold mb-4">Корзина</h2>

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

            <div class="row g-4 align-items-start">
                <!-- Список товаров в корзине -->
                <div class="col-lg-7">
                    <div class="cart-list-box p-3" id="cartItemsContainer">
                        <?php if (empty($cartItems)): ?>
                            <div class="text-center text-secondary py-5 small">
                                Корзина пока пуста
                            </div>
                        <?php else: ?>
                            <div class="d-flex flex-column gap-3">
                                <?php foreach ($cartItems as $item): ?>
                                    <div class="cart-item-row d-flex align-items-center justify-content-between gap-2">
                                        <div class="fw-medium flex-grow-1"><?= htmlspecialchars($item['name']) ?></div>
                                        <div class="text-secondary text-nowrap me-2">
                                            <?= number_format($item['price'], 0, '.', ' ') ?> ₽
                                        </div>
                                        <div class="d-flex align-items-center gap-2">
                                            <button type="button" class="cart-qty-btn js-cart-action" data-action="dec" data-id="<?= $item['id'] ?>">−</button>
                                            <span class="cart-qty-val"><?= $item['qty'] ?></span>
                                            <button type="button" class="cart-qty-btn js-cart-action" data-action="inc" data-id="<?= $item['id'] ?>">+</button>
                                            <button type="button" class="cart-qty-btn ms-1 js-cart-action" data-action="remove" data-id="<?= $item['id'] ?>" title="Удалить">×</button>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Форма оформления -->
                <div class="col-lg-5">
                    <h3 class="h4 fw-bold text-center mb-3">Оформление</h3>

                    <?php if (!$user): ?>
                        <div class="alert alert-warning py-2 px-3 small mb-3">
                            Для оплаты с баланса <a href="login.php" class="alert-link">войдите в аккаунт</a>.
                        </div>
                    <?php endif; ?>

                    <form method="POST" action="shop.php#cartSection">
                        <input type="hidden" name="action" value="checkout">

                        <div class="mb-3">
                            <label for="pc_number" class="form-label cyber-label">Номер ПК</label>
                            <input type="text" id="pc_number" name="pc_number" class="form-control cyber-input"
                                   placeholder="Например, ПК №14 или Стойка" required>
                        </div>

                        <div class="mb-3">
                            <label for="comment" class="form-label cyber-label">Комментарий</label>
                            <textarea id="comment" name="comment" rows="3" class="form-control cyber-input"
                                      placeholder="Пожелания к заказу (размер худи, вкус и т.д.)"></textarea>
                        </div>

                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <div class="fs-5 fw-bold">
                                Итого: <span id="cartTotal"><?= number_format($cartTotal, 0, '.', ' ') ?></span> ₽
                            </div>
                            <?php if ($user): ?>
                                <div class="small text-secondary">
                                    Баланс: <?= number_format($user['balance'], 0, '.', ' ') ?> ₽
                                </div>
                            <?php endif; ?>
                        </div>

                        <button type="submit" class="btn btn-cyber w-100 py-2" <?= !$user ? 'disabled' : '' ?>>
                            ОФОРМИТЬ ЗАКАЗ
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</section>

<script>
document.addEventListener('DOMContentLoaded', () => {
    // 1. Фильтрация карточек по категориям
    const tabs = document.querySelectorAll('.shop-tab');
    const productCols = document.querySelectorAll('.product-col');

    tabs.forEach(tab => {
        tab.addEventListener('click', () => {
            tabs.forEach(t => t.classList.remove('active'));
            tab.classList.add('active');
            const cat = tab.dataset.category;

            productCols.forEach(col => {
                col.style.display = (cat === 'all' || col.dataset.category === cat) ? '' : 'none';
            });
        });
    });

    // 2. AJAX-работа с корзиной
    const cartContainer = document.getElementById('cartItemsContainer');
    const cartTotalEl   = document.getElementById('cartTotal');

    function formatRub(num) {
        return Number(num).toLocaleString('ru-RU');
    }

    function updateCart(action, productId) {
        const body = new URLSearchParams({ action, product_id: productId });

        fetch('api/cart_action.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: body.toString()
        })
        .then(res => res.json())
        .then(data => {
            renderCart(data);
        });
    }

    function renderCart(data) {
        cartTotalEl.textContent = formatRub(data.totalPrice);

        // Обновляем бейдж в шапке
        const shopNavLink = document.querySelector('a.nav-link[href="shop.php"]');
        if (shopNavLink) {
            let badge = shopNavLink.querySelector('.badge');
            if (data.totalCount > 0) {
                if (!badge) {
                    badge = document.createElement('span');
                    badge.className = 'badge rounded-pill bg-danger ms-1';
                    shopNavLink.appendChild(badge);
                }
                badge.textContent = data.totalCount;
            } else if (badge) {
                badge.remove();
            }
        }

        if (!data.items || data.items.length === 0) {
            cartContainer.innerHTML = '<div class="text-center text-secondary py-5 small">Корзина пока пуста</div>';
            return;
        }

        const rows = data.items.map(item => `
            <div class="cart-item-row d-flex align-items-center justify-content-between gap-2">
                <div class="fw-medium flex-grow-1">${escapeHtml(item.name)}</div>
                <div class="text-secondary text-nowrap me-2">${formatRub(item.price)} ₽</div>
                <div class="d-flex align-items-center gap-2">
                    <button type="button" class="cart-qty-btn js-cart-action" data-action="dec" data-id="${item.id}">−</button>
                    <span class="cart-qty-val">${item.qty}</span>
                    <button type="button" class="cart-qty-btn js-cart-action" data-action="inc" data-id="${item.id}">+</button>
                    <button type="button" class="cart-qty-btn ms-1 js-cart-action" data-action="remove" data-id="${item.id}" title="Удалить">×</button>
                </div>
            </div>
        `).join('');

        cartContainer.innerHTML = `<div class="d-flex flex-column gap-3">${rows}</div>`;
    }

    function escapeHtml(str) {
        const div = document.createElement('div');
        div.textContent = str;
        return div.innerHTML;
    }

    document.querySelectorAll('.js-add-to-cart').forEach(btn => {
        btn.addEventListener('click', () => {
            updateCart('add', btn.dataset.id);
        });
    });

    cartContainer.addEventListener('click', (e) => {
        const btn = e.target.closest('.js-cart-action');
        if (!btn) return;
        updateCart(btn.dataset.action, btn.dataset.id);
    });
});
</script>

<?php require_once 'includes/footer.php'; ?>