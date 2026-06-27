<?php

namespace App\Models;

use App\Core\Database;
use PDO;
use PDOException;

class Message
{
    private PDO $db;

    public function __construct()
    {
        // Инициализируем рабочее подключение к базе данных MySQL
        $this->db = Database::getConnection();
    }

    /**
     * Создание нового сообщения или ответа в чате
     * Аргумент $chatId теперь принимает строку (например, "1-2") для приватных чатов
     */
    public function create(string $chatId, int $senderId, string $text, ?int $parentId = null): int|bool
    {
        try {
            $query = "INSERT INTO messages (chat_id, sender_id, text, parent_id, is_deleted) 
                      VALUES (:chat_id, :sender_id, :text, :parent_id, 0)";
            
            $stmt = $this->db->prepare($query);
            
            // ИСПРАВЛЕНО: Привязываем chat_id как СТРОКУ (PARAM_STR) по макету приватных чатов
            $stmt->bindParam(':chat_id', $chatId, PDO::PARAM_STR);
            $stmt->bindParam(':sender_id', $senderId, PDO::PARAM_INT);
            $stmt->bindParam(':text', $text, PDO::PARAM_STR);
            $stmt->bindParam(':parent_id', $parentId, PDO::PARAM_INT);

            if ($stmt->execute()) {
                // Возвращаем ID созданной строки для рассылки сокетами
                return (int)$this->db->lastInsertId();
            }
            
            return false;
        } catch (PDOException $e) {
            error_log("❌ ОШИБКА СОХРАНЕНИЯ СООБЩЕНИЯ: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Асинхронное редактирование сообщения автором
     */
    public function update(int $messageId, int $senderId, string $newText): bool
    {
        try {
            // Защита по ТЗ: обновить можно только свое сообщение (проверка sender_id)
            $query = "UPDATE messages SET text = :text WHERE message_id = :message_id AND sender_id = :sender_id";
            
            $stmt = $this->db->prepare($query);
            $stmt->bindParam(':text', $newText, PDO::PARAM_STR);
            $stmt->bindParam(':message_id', $messageId, PDO::PARAM_INT);
            $stmt->bindParam(':sender_id', $senderId, PDO::PARAM_INT);

            return $stmt->execute() && $stmt->rowCount() > 0;
        } catch (PDOException $e) {
            error_log("❌ ОШИБКА РЕДАКТИРОВАНИЯ СООБЩЕНИЯ: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Асинхронное мягкое удаление сообщения автором
     */
    public function delete(int $messageId, int $senderId): bool
    {
        try {
            // Мягкое удаление по ТЗ: не удаляем строку физически, а выставляем флаг is_deleted = 1
            $query = "UPDATE messages SET is_deleted = 1 WHERE message_id = :message_id AND sender_id = :sender_id";
            
            $stmt = $this->db->prepare($query);
            $stmt->bindParam(':message_id', $messageId, PDO::PARAM_INT);
            $stmt->bindParam(':sender_id', $senderId, PDO::PARAM_INT);

            return $stmt->execute() && $stmt->rowCount() > 0;
        } catch (PDOException $e) {
            error_log("❌ ОШИБКА УДАЛЕНИЯ СООБЩЕНИЯ: " . $e->getMessage());
            return false;
        }
    }
}