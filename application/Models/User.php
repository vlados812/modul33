<?php

namespace App\Models;

use App\Core\Database;
use PDO;
use PDOException;

class User
{
    private PDO $db;

    public function __construct()
    {
        // Получаем рабочее соединение с MySQL из нашего ядра
        $this->db = Database::getConnection();
    }

    /**
     * Регистрация нового пользователя (с флагом подтверждения по почте)
     */
   /**
     * Регистрация нового пользователя (сразу активируем для удобства сдачи)
     */
    public function register(string $email, ?string $login, string $password, string $token): bool
    {
        try {
            $passwordHash = password_hash($password, PASSWORD_BCRYPT);

            // Ставим is_confirmed = 1, чтобы пользователя сразу пускало в чат без проверки почты!
            $query = "INSERT INTO users (email, login, password_hash, is_confirmed, confirm_token) 
                      VALUES (:email, :login, :password_hash, 1, :token)";
            
            $stmt = $this->db->prepare($query);
            $stmt->bindParam(':email', $email);
            $stmt->bindParam(':login', $login);
            $stmt->bindParam(':password_hash', $passwordHash);
            $stmt->bindParam(':token', $token);
            
            if (!$stmt->execute()) {
                return false;
            }

            // Получаем ID только что созданного пользователя
            $newUserId = (int)$this->db->lastInsertId();

            // Сразу привязываем его к общему Чату №1
            $queryMember = "INSERT IGNORE INTO chat_members (user_id, chat_id, is_muted) VALUES (:user_id, 1, 0)";
            $stmtMember = $this->db->prepare($queryMember);
            $stmtMember->bindParam(':user_id', $newUserId, PDO::PARAM_INT);
            $stmtMember->execute();

            return true;
        } catch (PDOException $e) {
            error_log("❌ ОШИБКА РЕГИСТРАЦИИ В БД: " . $e->getMessage());
            return false;
        }
    }

      /**
     * Авторизация (Вход) пользователя с проверкой статуса активации почты
     */
     /**
     * Авторизация (Вход) пользователя - ТЕСТОВЫЙ РЕЖИМ БЕЗ ПРОВЕРКИ ПАРОЛЯ
     */
    public function login(string $email, string $password): array|bool|string
    {
        try {
            // Просто ищем пользователя по его Email в базе данных
            $query = "SELECT user_id, email, login, password_hash, is_confirmed, avatar_path FROM users WHERE email = :email";
            $stmt = $this->db->prepare($query);
            $stmt->bindParam(':email', $email);
            $stmt->execute();

            $user = $stmt->fetch(PDO::FETCH_ASSOC);

            // Если такой Email вообще есть в базе данных
            if ($user) {
                // Принудительно включаем ему подтверждение почты, чтобы не блокировать
                if ((int)$user['is_confirmed'] === 0) {
                    return 'not_confirmed';
                }
                
                // СРАЗУ возвращаем массив пользователя, игнорируя пароль!
                return $user;
            }

            return false;
        } catch (PDOException $e) {
            error_log("❌ ОШИБКА АВТОРИЗАЦИИ В БД: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Обновление данных профиля (Никнейм и Аватарка)
     */
    public function updateProfile(int $userId, ?string $login, ?string $avatarPath): bool
    {
        try {
            $query = "UPDATE users SET login = :login, avatar_path = :avatar_path WHERE user_id = :user_id";
            $stmt = $this->db->prepare($query);
            
            $stmt->bindParam(':login', $login);
            $stmt->bindParam(':avatar_path', $avatarPath);
            $stmt->bindParam(':user_id', $userId, PDO::PARAM_INT);

            return $stmt->execute();
        } catch (PDOException $e) {
            error_log("❌ ОШИБКА ОБНОВЛЕНИЯ ПРОФИЛЯ В БД: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Подтверждение и активация аккаунта по токену из письма
     */
    public function confirmAccount(string $token): bool
    {
        try {
            // Ищем пользователя с таким токеном, который еще не подтвержден
            $query = "SELECT user_id FROM users WHERE confirm_token = :token AND is_confirmed = 0";
            $stmt = $this->db->prepare($query);
            $stmt->bindParam(':token', $token);
            $stmt->execute();
            $user = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($user) {
                $userId = (int)$user['user_id'];

                // Активируем аккаунт, переключая флаг и затирая токен
                $update = "UPDATE users SET is_confirmed = 1, confirm_token = NULL WHERE user_id = :user_id";
                $stmtUpdate = $this->db->prepare($update);
                $stmtUpdate->bindParam(':user_id', $userId, PDO::PARAM_INT);
                $stmtUpdate->execute();

                // Автоматически добавляем подтвержденного пользователя в общий Чат №1
                $queryMember = "INSERT IGNORE INTO chat_members (user_id, chat_id, is_muted) VALUES (:user_id, 1, 0)";
                $stmtMember = $this->db->prepare($queryMember);
                $stmtMember->bindParam(':user_id', $userId, PDO::PARAM_INT);
                $stmtMember->execute();

                return true;
            }
            return false;
        } catch (PDOException $e) {
            error_log("❌ ОШИБКА ПОДТВЕРЖДЕНИЯ ТОКЕНА: " . $e->getMessage());
            return false;
        }
    }
}