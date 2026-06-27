<?php

ini_set('display_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/vendor/autoload.php';

use Workerman\Worker;
use App\Models\Message;

$wsServer = new Worker("websocket://0.0.0.0:8080");
$wsServer->count = 1; // Строго 1 для Windows

$wsServer->onMessage = function($connection, $data) use ($wsServer) {
    $payload = json_decode($data, true);
    
    if (!$payload || !isset($payload['action'])) {
        return; 
    }

    $action = $payload['action'];
    $messageModel = new Message();

    if ($action === 'auth' && isset($payload['user_id'])) {
        $connection->userId = (int)$payload['user_id'];
        echo "➔ Пользователь {$connection->userId} открыл вкладку чата\n";
        return;
    }

    if (!isset($payload['sender_id'])) return;
    $senderId = (int)$payload['sender_id'];

    // =========================================================================
    // СЦЕНАРИЙ 1: ОТПРАВКА СООБЩЕНИЯ
    // =========================================================================
    if ($action === 'send_message' && isset($payload['chat_id'], $payload['text'])) {
        // ИСПРАВЛЕНО: Принимаем chat_id строго как СТРОКУ для парных приватных чатов (например, "5-7")
        $chatId = (string)$payload['chat_id'];
        $parentId = isset($payload['parent_id']) ? (int)$payload['parent_id'] : null;
        
        echo "----> Сообщение в приватный чат {$chatId} от юзера {$senderId}: {$payload['text']}\n";
        
        $messageId = $messageModel->create($chatId, $senderId, $payload['text'], $parentId);
        
        if ($messageId) {
            $response = [
                'action' => 'new_message',
                'message_id' => $messageId,
                'chat_id' => $chatId,
                'sender_id' => $senderId,
                'text' => htmlspecialchars($payload['text'], ENT_QUOTES, 'UTF-8'),
                'parent_id' => $parentId
            ];
            
            // Отправляем сообщение абсолютно всем открытым вкладкам браузера
            $json = json_encode($response);
            foreach ($wsServer->connections as $clientConnection) {
                $clientConnection->send($json);
            }
        }
    }
    
    // =========================================================================
    // СЦЕНАРИЙ 2: РЕДАКТИРОВАНИЕ СООБЩЕНИЯ
    // =========================================================================
    elseif ($action === 'edit_message' && isset($payload['message_id'], $payload['text'])) {
        $messageId = (int)$payload['message_id'];
        $success = $messageModel->update($messageId, $senderId, $payload['text']);
        
        if ($success) {
            $response = [
                'action' => 'message_edited',
                'message_id' => $messageId,
                'text' => htmlspecialchars($payload['text'], ENT_QUOTES, 'UTF-8')
            ];
            
            $json = json_encode($response);
            foreach ($wsServer->connections as $clientConnection) {
                $clientConnection->send($json);
            }
        }
    }
    
    // =========================================================================
    // СЦЕНАРИЙ 3: УДАЛЕНИЕ СООБЩЕНИЯ
    // =========================================================================
    elseif ($action === 'delete_message' && isset($payload['message_id'])) {
        $messageId = (int)$payload['message_id'];
        $success = $messageModel->delete($messageId, $senderId);
        
        if ($success) {
            $response = [
                'action' => 'message_deleted',
                'message_id' => $messageId
            ];
            
            $json = json_encode($response);
            foreach ($wsServer->connections as $clientConnection) {
                $clientConnection->send($json);
            }
        }
    }
};

Worker::runAll();