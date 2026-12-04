<?php
// api/cart_action.php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/csrf.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header('Content-Type: application/json; charset=UTF-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'message' => 'Метод не поддерживается.'], JSON_UNESCAPED_UNICODE);
    exit;
}

if (!verify_csrf()) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'message' => 'Ошибка безопасности (CSRF). Обновите страницу.'], JSON_UNESCAPED_UNICODE);
    exit;
}

if (!isset($_SESSION['cart']) || !is_array($_SESSION['cart'])) {
    $_SESSION['cart'] = [];
}

$action = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';
$productId = is_scalar($_POST['product_id'] ?? null) ? (int)$_POST['product_id'] : 0;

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

$items = [];
$totalKopecks = 0;
$totalCount = 0;

try {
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
            if (!isset($productsMap[$id]) || $qty <= 0) {
                unset($_SESSION['cart'][$id]);
                continue;
            }
            $p = $productsMap[$id];
            $priceKopecks = (int)round((float)$p['price'] * 100);
            $sumKopecks = $priceKopecks * (int)$qty;

            $totalKopecks += $sumKopecks;
            $totalCount += (int)$qty;

            $items[] = [
                'id'             => (int)$p['id'],
                'name'           => $p['name'],
                'price'          => $priceKopecks / 100,
                'priceFormatted' => number_format($priceKopecks / 100, 2, '.', ' '),
                'qty'            => (int)$qty,
                'sum'            => $sumKopecks / 100,
                'sumFormatted'   => number_format($sumKopecks / 100, 2, '.', ' '),
            ];
        }
    }

    echo json_encode([
        'ok'             => true,
        'items'          => $items,
        'totalPrice'     => $totalKopecks / 100,
        'totalFormatted' => number_format($totalKopecks / 100, 2, '.', ' '),
        'totalCount'     => $totalCount,
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    error_log('Cart action error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'ok'      => false,
        'message' => 'Не удалось обновить корзину. Попробуйте позже.'
    ], JSON_UNESCAPED_UNICODE);
}