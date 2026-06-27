<?php

namespace App\Models;

use App\Core\Database;
use PDO;
use PDOException;

class Chat
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::getConnection();
    }

    /**
     * Получить ID всех пользователей, которые состоят в конкретном чате
     */
    public function getMembers(int $chatId): array
    {
        try {
            $query = "SELECT user_id FROM chat_members WHERE chat_id = :chat_id";
            $stmt = $this->db->prepare($query);
            $stmt->bindParam(':chat_id', $chatId, PDO::PARAM_INT);
            $stmt->execute();

            // Возвращаем простой плоский массив с ID пользователей [1, 5, 12...]
            return $stmt->fetchAll(PDO::FETCH_COLUMN);
        } catch (PDOException $e) {
            echo "❌ ОШИБКА ПОЛУЧЕНИЯ УЧАСТНИКОВ ЧАТА: " . $e->getMessage() . "\n";
            return [];
        }
    }
}