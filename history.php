<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
header('Content-Type: application/json');

require_once __DIR__ . '/vendor/autoload.php';

if (!isset($_SESSION['user_id'])) {
    echo json_encode([]);
    exit;
}

// Принимаем chat_id строго как СТРОКУ (например, "5-7")
$chatId = (string)($_GET['chat_id'] ?? '');

try {
    $db = \App\Core\Database::getConnection();
    
    // Вытаскиваем сообщения для текстового идентификатора приватного чата
    $stmt = $db->prepare("SELECT message_id, chat_id, sender_id, text, parent_id 
                          FROM messages 
                          WHERE chat_id = :chat_id AND is_deleted = 0 
                          ORDER BY message_id ASC");
    
    // Привязываем параметр как СТРОКУ (PDO::PARAM_STR)
    $stmt->bindParam(':chat_id', $chatId, \PDO::PARAM_STR);
    $stmt->execute();
    
    $messages = $stmt->fetchAll(\PDO::FETCH_ASSOC);
    
    foreach ($messages as &$msg) {
        $msg['text'] = htmlspecialchars($msg['text'], ENT_QUOTES, 'UTF-8');
    }
    
    echo json_encode($messages);
} catch (\PDOException $e) {
    echo json_encode([]);
}