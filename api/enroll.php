<?php
// api/enroll.php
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

if (empty($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'message' => 'Для записи на турнир необходимо войти в аккаунт.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$tournamentId = is_string($_POST['tournament_id'] ?? null) ? trim($_POST['tournament_id']) : '';
$teamName     = is_string($_POST['team_name'] ?? null) ? trim($_POST['team_name']) : '';
$contact      = is_string($_POST['contact'] ?? null) ? trim($_POST['contact']) : '';

if ($tournamentId === '' || $teamName === '' || $contact === '') {
    http_response_code(422);
    echo json_encode(['ok' => false, 'message' => 'Заполните все обязательные поля.'], JSON_UNESCAPED_UNICODE);
    exit;
}

if (mb_strlen($teamName) > 100 || mb_strlen($contact) > 100) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'message' => 'Слишком длинное значение поля (максимум 100 символов).'], JSON_UNESCAPED_UNICODE);
    exit;
}

// Проверяем, что турнир реально существует в XML и открыт для записи
$xmlPath = __DIR__ . '/../data/schedule.xml';
$foundTitle = null;

if (file_exists($xmlPath)) {
    libxml_use_internal_errors(true);
    $xml = simplexml_load_file($xmlPath);
    if ($xml && isset($xml->tournament)) {
        foreach ($xml->tournament as $t) {
            if ((string)$t['id'] === $tournamentId) {
                if ((string)$t->status !== 'Открыта') {
                    http_response_code(409);
                    echo json_encode(['ok' => false, 'message' => 'Регистрация на этот турнир закрыта.'], JSON_UNESCAPED_UNICODE);
                    exit;
                }
                $foundTitle = (string)$t->title . ' (' . (string)$t->discipline . ')';
                break;
            }
        }
    }
    libxml_clear_errors();
}

if ($foundTitle === null) {
    http_response_code(404);
    echo json_encode(['ok' => false, 'message' => 'Выбранный турнир не найден.'], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    $stmt = $pdo->prepare("
        INSERT INTO enrollments (user_id, tournament_id, tournament_title, team_name, contact)
        VALUES (?, ?, ?, ?, ?)
    ");
    $stmt->execute([(int)$_SESSION['user_id'], $tournamentId, $foundTitle, $teamName, $contact]);

    echo json_encode([
        'ok'      => true,
        'message' => 'Заявка сохранена! Ждём тебя в клубе за 30 минут до старта.'
    ], JSON_UNESCAPED_UNICODE);
} catch (PDOException $e) {
    if ($e->getCode() === '23000') {
        http_response_code(409);
        echo json_encode(['ok' => false, 'message' => 'Вы уже записаны на этот турнир.'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    error_log('Enroll error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['ok' => false, 'message' => 'Ошибка сервера при сохранении заявки.'], JSON_UNESCAPED_UNICODE);
}