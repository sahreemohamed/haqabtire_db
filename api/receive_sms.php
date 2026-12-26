<?php
require_once __DIR__ . '/../config/db.php';

header('Content-Type: application/json');

$sender  = trim($_POST['sender'] ?? ($_GET['sender'] ?? 'MobileMoney'));
$message = trim($_POST['message'] ?? ($_GET['message'] ?? ''));

if ($message === '') {
    $raw = file_get_contents('php://input');
    if ($raw) {
        $json = json_decode($raw, true);
        if (is_array($json)) {
            $sender  = trim($json['sender'] ?? $sender);
            $message = trim($json['message'] ?? '');
        }
    }
}

if ($message === '') {
    echo json_encode(['ok' => false, 'error' => 'Empty message']);
    exit;
}

try {
    $stmt = $conn->prepare("INSERT INTO `mobile_money_sms` (`sender`, `message`) VALUES (?, ?)");
    $stmt->execute([$sender, $message]);
    echo json_encode(['ok' => true, 'id' => $conn->lastInsertId()]);
} catch (Exception $e) {
    echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
}