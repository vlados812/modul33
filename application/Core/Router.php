<?php

namespace App\Core;

class Router
{
    public static function start(): void
    {
           // Чистим и получаем чистый путь из адресной строки (например, /auth/login)
        $url = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
        $url = trim($url, '/');

        $controllerName = 'MainController';
        $actionMethod = 'index';

        if ($url === 'auth/register') {
            $controllerName = 'AuthController';
            $actionMethod = 'register';
        } elseif ($url === 'auth/login') {
            $controllerName = 'AuthController';
            $actionMethod = 'login';
        } elseif ($url === 'auth/profile') {
            $controllerName = 'AuthController';
            $actionMethod = 'profile';
             } elseif ($url === 'auth/profile/update') {
            $controllerName = 'AuthController';
            $actionMethod = 'updateProfile';
        } elseif ($url === 'auth/logout') {
            $controllerName = 'AuthController';
            $actionMethod = 'logout';
        } elseif ($url === '') {
            $controllerName = 'MainController';
            $actionMethod = 'index';
        } else {
            self::errorPage404();
            return;
        }

        $controllerClass = "App\\Controllers\\" . $controllerName;

        if (class_exists($controllerClass)) {
            $controller = new $controllerClass();
            if (method_exists($controller, $actionMethod)) {
                $controller->$actionMethod();
                return;
            }
        }

        self::errorPage404();
    }

       public static function errorPage404(): void
    {
        header('HTTP/1.1 404 Not Found');
        header("Status: 404 Not Found");
        echo "404 Not Found"; 
    }
}