<?php

namespace App\Core;

use PDO;
use PDOException;

class Database
{
    private static ?PDO $instance = null;

    public static function getConnection(): PDO
    {
        if (self::$instance === null) {
            try {
                // Поменял dbname на messanger, как мы создавали в MySQL
                self::$instance = new PDO(
                    "mysql:host=127.0.0.1;dbname=messanger;charset=utf8mb4", 
                    "root", 
                    ""
                );
                
                self::$instance->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            } catch (PDOException $e) {
                // В реальных приложениях лучше логировать, но для ТЗ die() подойдет
                die("Ошибка подключения: " . $e->getMessage());
            }
        }
        return self::$instance; 
    }
}