<?php
require_once 'config/db.php';
require_once 'includes/csrf.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['cart']) || !is_array($_SESSION['cart'])) {
    $_SESSION['cart'] = [];
}

function formatMoney(float $amount): string
{
    return number_format($amount, 2, '.', ' ');
}

// Текущий пользователь
$user = null;
if (!empty($_SESSION['user_id'])) {
    $stmt = $pdo->prepare("SELECT id, login, balance FROM users WHERE id = ? LIMIT 1");
    $stmt->execute([(int)$_SESSION['user_id']]);
    $user = $stmt->fetch();
}

// Загружаем все товары из БД
$products = $pdo->query("SELECT id, name, category, price, image FROM products ORDER BY id ASC")->fetchAll();
$productsById = [];
foreach ($products as $p) {
    $productsById[(int)$p['id']] = $p;
}

$errors = [];
$success = $_SESSION['shop_success'] ?? '';
unset($_SESSION['shop_success']);

$deliveryLocation = '';
$comment = '';

// Оформление заказа
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'checkout') {
    $deliveryLocation = is_string($_POST['pc_number'] ?? null) ? trim($_POST['pc_number']) : '';
    $comment          = is_string($_POST['comment'] ?? null) ? trim($_POST['comment']) : '';

    if (!$user) {
        $errors[] = 'Для оформления заказа и оплаты с баланса необходимо войти в аккаунт.';
    }
    if (empty($_SESSION['cart'])) {
        $errors[] = 'Корзина пуста. Добавьте хотя бы один товар.';
    }
    if ($deliveryLocation === '') {
        $errors[] = 'Укажите номер ПК, к которому принести заказ (или напишите «Стойка»).';
    } elseif (mb_strlen($deliveryLocation) > 50) {
        $errors[] = 'Поле «Номер ПК» не должно превышать 50 символов.';
    }
    if (mb_strlen($comment) > 500) {
        $errors[] = 'Комментарий слишком длинный (максимум 500 символов).';
    }

    if (empty($errors)) {
        try {
            $pdo->beginTransaction();

            // Перечитываем актуальные цены из БД внутри транзакции
            $ids = array_keys($_SESSION['cart']);
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $stmtProd = $pdo->prepare("SELECT id, price FROM products WHERE id IN ($placeholders)");
            $stmtProd->execute($ids);

            $freshPrices = [];
            foreach ($stmtProd->fetchAll() as $row) {
                $freshPrices[(int)$row['id']] = (int)round((float)$row['price'] * 100);
            }

            $orderKopecks = 0;
            $orderItems = [];

            foreach ($_SESSION['cart'] as $pid => $qty) {
                $pid = (int)$pid;
                $qty = (int)$qty;
                if (!isset($freshPrices[$pid]) || $qty <= 0) {
                    continue;
                }
                $unitKopecks = $freshPrices[$pid];
                $orderKopecks += $unitKopecks * $qty;
                $orderItems[] = [
                    'product_id' => $pid,
                    'quantity'   => $qty,
                    'price'      => $unitKopecks / 100,
                ];
            }

            if (empty($orderItems)) {
                $pdo->rollBack();
                $errors[] = 'Товары из корзины больше недоступны.';
            } else {
                $orderTotal = $orderKopecks / 100;

                // Атомарно списываем средства только при достаточном остатке
                $stmtBal = $pdo->prepare("UPDATE users SET balance = balance - ? WHERE id = ? AND balance >= ?");
                $stmtBal->execute([$orderTotal, (int)$user['id'], $orderTotal]);

                if ($stmtBal->rowCount() === 0) {
                    $pdo->rollBack();
                    $errors[] = 'Недостаточно средств на балансе. Пополните счёт в личном кабинете.';
                } else {
                    $stmtOrder = $pdo->prepare("
                        INSERT INTO orders (user_id, pc_number, comment, total_price, status)
                        VALUES (?, ?, ?, ?, 'new')
                    ");
                    $stmtOrder->execute([(int)$user['id'], $deliveryLocation, $comment, $orderTotal]);
                    $orderId = (int)$pdo->lastInsertId();

                    $stmtItem = $pdo->prepare("
                        INSERT INTO order_items (order_id, product_id, quantity, price)
                        VALUES (?, ?, ?, ?)
                    ");
                    foreach ($orderItems as $item) {
                        $stmtItem->execute([$orderId, $item['product_id'], $item['quantity'], $item['price']]);
                    }

                    $pdo->commit();

                    $_SESSION['cart'] = [];
                    $_SESSION['shop_success'] = "Заказ №{$orderId} оформлен! Списано " . formatMoney($orderTotal) . " ₽. Скоро принесём к месту: {$deliveryLocation}.";

                    header('Location: shop.php#cartSection');
                    exit;
                }
            }
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Checkout error: ' . $e->getMessage());
            $errors[] = 'Ошибка при оформлении заказа. Попробуйте позже.';
        }
    }
}

// Собираем начальное состояние корзины для первого рендера (в копейках, как и в API)
$cartItems = [];
$cartKopecks = 0;

foreach ($_SESSION['cart'] as $pid => $qty) {
    $pid = (int)$pid;
    $qty = (int)$qty;
    if (!isset($productsById[$pid]) || $qty <= 0) {
        unset($_SESSION['cart'][$pid]);
        continue;
    }
    $p = $productsById[$pid];
    $priceKopecks = (int)round((float)$p['price'] * 100);
    $cartKopecks += $priceKopecks * $qty;

    $cartItems[] = [
        'id'    => $pid,
        'name'  => $p['name'],
        'price' => $priceKopecks / 100,
        'qty'   => $qty,
    ];
}

$cartTotal = $cartKopecks / 100;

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
                                <?php if (!empty($p['image']) && file_exists(__DIR__ . '/' . $p['image'])): ?>
                                    <img src="<?= htmlspecialchars($p['image']) ?>"
                                         alt="<?= htmlspecialchars($p['name']) ?>"
                                         class="img-fluid">
                                <?php else: ?>
                                    <span class="text-secondary small">Нет фото</span>
                                <?php endif; ?>
                            </div>
                            <h2 class="h6 fw-bold mb-1"><?= htmlspecialchars($p['name']) ?></h2>
                            <div class="text-secondary mb-3"><?= formatMoney((float)$p['price']) ?> ₽</div>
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

            <div id="cartAjaxAlert" class="alert alert-danger py-2 px-3 small mb-4 d-none"></div>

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
                                            <?= formatMoney($item['price']) ?> ₽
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
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="checkout">

                        <div class="mb-3">
                            <label for="pc_number" class="form-label cyber-label">Номер ПК</label>
                            <input type="text" id="pc_number" name="pc_number" class="form-control cyber-input"
                                   value="<?= htmlspecialchars($deliveryLocation) ?>"
                                   placeholder="Например, ПК №14 или Стойка" maxlength="50" required>
                        </div>

                        <div class="mb-3">
                            <label for="comment" class="form-label cyber-label">Комментарий</label>
                            <textarea id="comment" name="comment" rows="3" class="form-control cyber-input"
                                      maxlength="500" placeholder="Пожелания к заказу (размер худи, вкус и т.д.)"><?= htmlspecialchars($comment) ?></textarea>
                        </div>

                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <div class="fs-5 fw-bold">
                                Итого: <span id="cartTotal"><?= formatMoney($cartTotal) ?></span> ₽
                            </div>
                            <?php if ($user): ?>
                                <div class="small text-secondary">
                                    Баланс: <?= formatMoney((float)$user['balance']) ?> ₽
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
    const CSRF_TOKEN = '<?= htmlspecialchars(csrf_token(), ENT_QUOTES, "UTF-8") ?>';
    
    document.addEventListener('DOMContentLoaded', function () {
        $('.shop-tab').on('click', function () {
            $('.shop-tab').removeClass('active');
            $(this).addClass('active');
            const cat = $(this).data('category');
    
            $('.product-col').each(function () {
                const match = (cat === 'all' || $(this).data('category') === cat);
                $(this).toggle(match);
            });
        });
    
        let cartRequest = null;
    
        function escapeHtml(str) {
            return $('<div>').text(str).html();
        }
    
        function updateCart(action, productId) {
            if (cartRequest && cartRequest.readyState !== 4) {
                cartRequest.abort();
            }
    
            $('#cartAjaxAlert').addClass('d-none').text('');
    
            cartRequest = $.ajax({
                url: 'api/cart_action.php',
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': CSRF_TOKEN },
                data: {
                    action: action,
                    product_id: productId,
                    csrf_token: CSRF_TOKEN
                },
                dataType: 'json'
            })
            .done(function (data) {
                if (!data || !data.ok) {
                    $('#cartAjaxAlert').removeClass('d-none').text((data && data.message) || 'Ошибка обновления корзины.');
                    return;
                }
                renderCart(data);
            })
            .fail(function (jqXHR, textStatus) {
                if (textStatus === 'abort') return;
                const msg = (jqXHR.responseJSON && jqXHR.responseJSON.message)
                    ? jqXHR.responseJSON.message
                    : 'Ошибка соединения при обновлении корзины.';
                $('#cartAjaxAlert').removeClass('d-none').text(msg);
            });
        }
    
        function renderCart(data) {
            $('#cartTotal').text(data.totalFormatted);
    
            const $shopLink = $('a.nav-link[href="shop.php"]');
            if ($shopLink.length) {
                let $badge = $shopLink.find('.badge');
                if (data.totalCount > 0) {
                    if (!$badge.length) {
                        $badge = $('<span class="badge rounded-pill bg-danger ms-1"></span>').appendTo($shopLink);
                    }
                    $badge.text(data.totalCount);
                } else {
                    $badge.remove();
                }
            }
    
            const $container = $('#cartItemsContainer');
            if (!data.items || data.items.length === 0) {
                $container.html('<div class="text-center text-secondary py-5 small">Корзина пока пуста</div>');
                return;
            }
    
            const rows = data.items.map(function (item) {
                return `
                    <div class="cart-item-row d-flex align-items-center justify-content-between gap-2">
                        <div class="fw-medium flex-grow-1">${escapeHtml(item.name)}</div>
                        <div class="text-secondary text-nowrap me-2">${escapeHtml(item.priceFormatted)} ₽</div>
                        <div class="d-flex align-items-center gap-2">
                            <button type="button" class="cart-qty-btn js-cart-action" data-action="dec" data-id="${item.id}">−</button>
                            <span class="cart-qty-val">${item.qty}</span>
                            <button type="button" class="cart-qty-btn js-cart-action" data-action="inc" data-id="${item.id}">+</button>
                            <button type="button" class="cart-qty-btn ms-1 js-cart-action" data-action="remove" data-id="${item.id}" title="Удалить">×</button>
                        </div>
                    </div>
                `;
            }).join('');
    
            $container.html(`<div class="d-flex flex-column gap-3">${rows}</div>`);
        }
    
        $('.js-add-to-cart').on('click', function () {
            updateCart('add', $(this).data('id'));
        });
    
        $('#cartItemsContainer').on('click', '.js-cart-action', function () {
            updateCart($(this).data('action'), $(this).data('id'));
        });
    });
</script>

<?php require_once 'includes/footer.php'; ?>