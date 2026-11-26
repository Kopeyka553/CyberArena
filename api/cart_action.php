<?php
// api/cart_action.php
require_once __DIR__ . '/../config/db.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header('Content-Type: application/json; charset=UTF-8');

if (!isset($_SESSION['cart']) || !is_array($_SESSION['cart'])) {
    $_SESSION['cart'] = [];
}

$action = $_POST['action'] ?? '';
$productId = (int)($_POST['product_id'] ?? 0);

if ($productId > 0) {
    switch ($action) {
        case 'add':
        case 'inc':
            $_SESSION['cart'][$productId] = ($_SESSION['cart'][$productId] ?? 0) + 1;
            break;

        case 'dec':
            if (isset($_SESSION['cart'][$productId])) {
                $_SESSION['cart'][$productId]--;
                if ($_SESSION['cart'][$productId] <= 0) {
                    unset($_SESSION['cart'][$productId]);
                }
            }
            break;

        case 'remove':
            unset($_SESSION['cart'][$productId]);
            break;
    }
}

// Собираем актуальные данные по товарам в корзине из БД
$items = [];
$totalPrice = 0;
$totalCount = 0;

if (!empty($_SESSION['cart'])) {
    $ids = array_keys($_SESSION['cart']);
    $placeholders = implode(',', array_fill(0, count($ids), '?'));

    $stmt = $pdo->prepare("SELECT id, name, price FROM products WHERE id IN ($placeholders)");
    $stmt->execute($ids);
    $productsMap = [];
    foreach ($stmt->fetchAll() as $row) {
        $productsMap[(int)$row['id']] = $row;
    }

    foreach ($_SESSION['cart'] as $id => $qty) {
        if (!isset($productsMap[$id])) {
            unset($_SESSION['cart'][$id]);
            continue;
        }
        $p = $productsMap[$id];
        $sum = (float)$p['price'] * $qty;
        $totalPrice += $sum;
        $totalCount += $qty;

        $items[] = [
            'id'    => (int)$p['id'],
            'name'  => $p['name'],
            'price' => (int)$p['price'],
            'qty'   => (int)$qty,
            'sum'   => (int)$sum,
        ];
    }
}

echo json_encode([
    'items'      => $items,
    'totalPrice' => (int)$totalPrice,
    'totalCount' => (int)$totalCount,
], JSON_UNESCAPED_UNICODE);