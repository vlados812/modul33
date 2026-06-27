<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
ini_set('display_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/vendor/autoload.php';

use App\Models\User;

$userModel = new User();
$error = '';
$currentAction = $_GET['action'] ?? 'chat';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

if (in_array($currentAction, ['chat', 'profile']) && !isset($_SESSION['user_id'])) {
    header('Location: index.php?action=login');
    exit;
}

// =========================================================================
// ОБРАБОТКА POST-ФОРМ
// =========================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        die("Ошибка безопасности: неверный CSRF-токен.");
    }

    $formType = $_POST['form_type'] ?? '';

    // 1. РЕГИСТРАЦИЯ
    if ($formType === 'register') {
        $email = trim($_POST['email'] ?? '');
        $login = trim($_POST['login'] ?? '');
        $password = $_POST['password'] ?? '';

        if (!empty($email) && !empty($password)) {
            $token = bin2hex(random_bytes(32));
            if ($userModel->register($email, $login ?: null, $password, $token)) {
                header('Location: index.php?action=login&success=2');
                exit;
            } else {
                $error = "Этот Email или Никнейм уже заняты.";
            }
        }
    }

    // 2. ВХОД (АВТОРИЗАЦИЯ ПО EMAIL)
    elseif ($formType === 'login') {
        $email = trim($_POST['email'] ?? '');
        if (!empty($email)) {
            $db = \App\Core\Database::getConnection();
            $stmt = $db->prepare("SELECT user_id, email, login, avatar_path FROM users WHERE email = :email");
            $stmt->bindParam(':email', $email);
            $stmt->execute();
            $user = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($user) {
                $_SESSION['user_id'] = (int)$user['user_id'];
                $_SESSION['email'] = $user['email'];
                $_SESSION['nickname'] = $user['login'] ?: $user['email'];
                $_SESSION['avatar_path'] = $user['avatar_path'] ?? null;

                header('Location: index.php?action=chat');
                exit;
            } else {
                $error = "Пользователь с таким Email не найден!";
            }
        }
    }

    // 3. ОБНОВЛЕНИЕ ПРОФИЛЯ
    elseif ($formType === 'update_profile') {
        $userId = (int)$_SESSION['user_id'];
        $login = trim($_POST['login'] ?? '');
        $avatarPath = $_SESSION['avatar_path'] ?? null;

        if (isset($_FILES['avatar']) && $_FILES['avatar']['error'] === UPLOAD_ERR_OK) {
            $fileTmpPath = $_FILES['avatar']['tmp_name'];
            if ($_FILES['avatar']['size'] <= 2 * 1024 * 1024) {
                $imageInfo = @getimagesize($fileTmpPath);
                if ($imageInfo && in_array($imageInfo['mime'], ['image/jpeg', 'image/png'])) {
                    $extension = ($imageInfo['mime'] === 'image/png') ? 'png' : 'jpg';
                    $newFileName = md5(uniqid((string)$userId, true)) . '.' . $extension;
                    $uploadFileDir = __DIR__ . '/uploads/';
                    if (!is_dir($uploadFileDir)) {
                        mkdir($uploadFileDir, 0755, true);
                    }
                    if (move_uploaded_file($fileTmpPath, $uploadFileDir . $newFileName)) {
                        $avatarPath = '/uploads/' . $newFileName;
                    }
                }
            }
        }

        if ($userModel->updateProfile($userId, $login ?: null, $avatarPath)) {
            $_SESSION['nickname'] = $login;
            $_SESSION['avatar_path'] = $avatarPath;
            header('Location: index.php?action=profile&success=1');
            exit;
        }
    }

    // 4. СОЗДАНИЕ НОВОЙ ГРУППЫ
    elseif ($formType === 'create_chat') {
        $chatName = trim($_POST['chat_name'] ?? '');
        if (!empty($chatName)) {
            try {
                $db = \App\Core\Database::getConnection();
                $stmtNewChat = $db->prepare("INSERT INTO chats (type, name) VALUES ('group', :name)");
                $stmtNewChat->bindParam(':name', $chatName);
                if ($stmtNewChat->execute()) {
                    header('Location: index.php?action=chat');
                    exit;
                }
            } catch (PDOException $e) {
                $error = "Ошибка создания комнаты чата.";
            }
        }
    }
}

if ($currentAction === 'logout') {
    session_destroy();
    header('Location: index.php?action=login');
    exit;
}

// Загрузка пользователей
$allUsers = [];
$userId = (int)($_SESSION['user_id'] ?? 0);
if ($userId > 0) {
    try {
        $db = \App\Core\Database::getConnection();
        $stmtUsers = $db->prepare("SELECT user_id, login, email FROM users WHERE user_id != :my_id AND is_confirmed = 1");
        $stmtUsers->bindParam(':my_id', $userId, PDO::PARAM_INT);
        $stmtUsers->execute();
        $allUsers = $stmtUsers->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log("Ошибка получения списка пользователей: " . $e->getMessage());
    }
}

// Загрузка групп
$allChats = [];
try {
    $db = \App\Core\Database::getConnection();
    $stmtChats = $db->prepare("SELECT chat_id, name FROM chats WHERE type = 'group' ORDER BY chat_id ASC");
    $stmtChats->execute();
    $allChats = $stmtChats->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log("Ошибка получения списка комнат: " . $e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>Асинхронный Мессенджер</title>
    <link rel="stylesheet" href="css/style.css">
</head>
<body>
<audio id="notificationSound" src="https://soundjay.com" preload="auto"></audio>


<!-- Кастомное контекстное меню -->
<div id="customContextMenu" style="display: none; position: absolute; background: white; border: 1px solid #333; box-shadow: 2px 2px 5px rgba(0,0,0,0.2); z-index: 10000; border-radius: 4px; padding: 5px 0;">
    <div id="contextMuteBtn" style="padding: 8px 15px; font-size: 13px; font-weight: bold; cursor: pointer; color: #333;">Включить/Отключить оповещения</div>
</div>
    <!-- ЭКРАН 1: ВХОД -->
    <?php if ($currentAction === 'login'): ?>
        <div class="form-container">
            <h2>Вход в мессенджер</h2>
            <?php if (isset($_GET['success']) && $_GET['success'] == 2): ?><div style="color:green;margin-bottom:15px;">Регистрация успешна! Войдите.</div><?php endif; ?>
            <?php if ($error): ?><div class="error"><?= htmlspecialchars($error) ?></div><?php endif; ?>
            <form action="index.php?action=login" method="POST">
                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                <input type="hidden" name="form_type" value="login">
                <input type="email" name="email" placeholder="Email" required>
                <input type="password" name="password" placeholder="Пароль" required>
                <button type="submit">Войти</button>
            </form>
            <p style="margin-top:15px; font-size:14px;">Нет аккаунта? <a href="index.php?action=register">Создать</a></p>
        </div>

    <!-- ЭКРАН 2: РЕГИСТРАЦИЯ -->
    <?php elseif ($currentAction === 'register'): ?>
        <div class="form-container">
            <h2>Регистрация аккаунта</h2>
            <?php if ($error): ?><div class="error"><?= htmlspecialchars($error) ?></div><?php endif; ?>
            <form action="index.php?action=register" method="POST">
                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                <input type="hidden" name="form_type" value="register">
                <input type="email" name="email" placeholder="Ваш Email" required>
                <input type="text" name="login" placeholder="Никнейм">
                <input type="password" name="password" placeholder="Пароль" required>
                <button type="submit">Зарегистрироваться</button>
            </form>
            <p style="margin-top:15px; font-size:14px;">Уже зарегистрированы? <a href="index.php?action=login">Войти</a></p>
        </div>

    <!-- ЭКРАН 3: ГЛАВНЫЙ МЕССЕНДЖЕР -->
    <?php elseif ($currentAction === 'chat'): ?>
        <div class="messenger-layout">
            
            <!-- ЛЕВАЯ ПАНЕЛЬ -->
            <div class="sidebar left-sidebar" style="display: flex; flex-direction: column; justify-content: space-between;">
                <div>
                    <h4 style="margin: 0 0 10px 0; font-size: 14px; color: #555; border-bottom: 1px solid #bbb; padding-bottom: 5px;">Групповые чаты</h4>
                    <div class="user-link active" id="chat-tab-c1" onclick="switchChat('c1', 'Общий чат')">🔊 Общий чат</div>
                    
                    <?php foreach ($allChats as $c): ?>
                        <?php if ((int)$c['chat_id'] === 1) continue; ?>
                        <div class="user-link" id="chat-tab-c<?= $c['chat_id'] ?>" onclick="switchChat('c<?= $c['chat_id'] ?>', '<?= htmlspecialchars($c['name'], ENT_QUOTES, 'UTF-8') ?>')">
                            💬 <?= htmlspecialchars($c['name'], ENT_QUOTES, 'UTF-8') ?>
                        </div>
                    <?php endforeach; ?>

                    <h4 style="margin: 20px 0 10px 0; font-size: 14px; color: #555; border-bottom: 1px solid #bbb; padding-bottom: 5px;">Пользователи</h4>
                    <?php foreach ($allUsers as $u): ?>
                        <div class="user-link" id="chat-tab-u<?= $u['user_id'] ?>" onclick="switchChat('u<?= $u['user_id'] ?>', '<?= htmlspecialchars($u['login'] ?? $u['email'], ENT_QUOTES, 'UTF-8') ?>')">
                            👤 <?= htmlspecialchars($u['login'] ?? $u['email'], ENT_QUOTES, 'UTF-8') ?>
                        </div>
                    <?php endforeach; ?>
                </div>

                <form action="index.php?action=chat" method="POST" style="margin-top: 20px; padding-top: 10px; border-top: 1px solid #bbb;">
                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                    <input type="hidden" name="form_type" value="create_chat">
                    <input type="text" name="chat_name" placeholder="Название новой группы" required style="width: 100%; padding: 6px; font-size: 12px; margin-bottom: 5px; box-sizing: border-box; border: 1px solid #aaa; border-radius: 4px;">
                    <button type="submit" style="width: 100%; padding: 6px; font-size: 12px; background: #007bff; color: white; border: none; border-radius: 4px; cursor: pointer; font-weight: bold;">+ Создать группу</button>
                </form>
            </div>

            <!-- ЦЕНТРАЛЬНАЯ ПАНЕЛЬ: ОКНО ЧАТА -->
            <div class="chat-area">
                <h3 id="chatTitle">Загрузка...</h3>
                <div id="chat"></div>
                <div class="input-area">
                    <input type="text" id="messageInput" placeholder="Наберите Ваше сообщение здесь...">
                    <button id="sendBtn">Отправить</button>
                </div>
            </div>

            <!-- ПРАВАЯ ПАНЕЛЬ: МЕНЮ НАВИГАЦИИ ПО МАКЕТУ -->
            <div class="sidebar right-sidebar">
                <div class="menu-item"><a href="index.php?action=profile" class="nav-link">Профиль</a></div>
                <div class="menu-item"><a href="index.php?action=chat" class="nav-link active">Сообщения</a></div>
                <div class="menu-item"><a href="index.php?action=logout" class="nav-link logout">Выйти</a></div>
            </div>
        </div>

          <script>
            // Инициализируем глобальные переменные в области видимости window
            window.currentUserId = <?= (int)$_SESSION['user_id'] ?>;
            window.currentChatId = "1"; // По умолчанию открыт общий чат №1

            // Загружаем список заглушенных чатов из памяти браузера (localStorage)
            window.mutedChats = JSON.parse(localStorage.getItem('mutedChats')) || [];

            console.log("Инициализация WebSocket...");
            window.socket = new WebSocket('ws://127.0.0.1:8080');
            
            const chatDiv = document.getElementById('chat');
            const input = document.getElementById('messageInput');
            const button = document.getElementById('sendBtn');
            const chatTitle = document.getElementById('chatTitle');

            let isEditMode = false;
            let editMessageId = null;
            let replyMessageId = null;

            // ФУНКЦИЯ ДИНАМИЧЕСКОГО ПЕРЕКЛЮЧЕНИЯ КОМНАТ И ПРИВАТОВ
            window.switchChat = (targetTabId, targetName) => {
                const idString = String(targetTabId);

                if (idString.startsWith('c')) {
                    // Групповой чат
                    window.currentChatId = idString.replace('c', '');
                    chatTitle.innerText = `Групповой чат: ${targetName}`;
                } else if (idString.startsWith('u')) {
                    // Приватный чат между пользователями
                    const targetUserId = parseInt(idString.replace('u', ''));
                    const ids = [window.currentUserId, targetUserId].sort((a, b) => a - b);
                    window.currentChatId = `${ids}-${ids}`;
                    chatTitle.innerText = `Чат с пользователем ${targetName}`;
                }

                chatDiv.innerHTML = ''; // Чистим рабочее поле чата
                
                // Переключаем активный CSS-класс подсветки в сайдбаре
                document.querySelectorAll('.user-link').forEach(el => el.classList.remove('active'));
                const activeTab = document.getElementById(`chat-tab-${targetTabId}`);
                if (activeTab) activeTab.classList.add('active');

                console.log(`Открыта комната ID: ${window.currentChatId}. Загрузка истории...`);

                // Асинхронно стягиваем историю сообщений по API из history.php
                fetch(`history.php?chat_id=${window.currentChatId}`)
                    .then(response => response.json())
                    .then(messages => {
                        messages.forEach(data => {
                            renderMessage(data);
                        });
                        chatDiv.scrollTop = chatDiv.scrollHeight;
                    })
                    .catch(err => console.error("Ошибка загрузки истории:", err));
            };

            // ОТРИСОВКА СООБЩЕНИЙ С КНОПКАМИ И ОТВЕТАМИ
            function renderMessage(data) {
                const msgElement = document.createElement('div');
                msgElement.className = 'msg-item';
                msgElement.id = `msg-${data.message_id}`;
                
                let replyMarkup = data.parent_id ? `<div style="font-size: 11px; color: #666; background: #e2e8f0; padding: 4px 8px; border-left: 3px solid #28a745; margin-bottom: 5px;">↪️ Ответ на сообщение #${data.parent_id}</div>` : '';
                let actionButtons = Number(data.sender_id) === window.currentUserId ? `
                    <button class="edit-btn" onclick="startEdit(${data.message_id})">Редактировать</button>
                    <button class="delete-btn" onclick="deleteMessage(${data.message_id})">Удалить</button>
                ` : '';

                msgElement.innerHTML = `
                    <span class="text">
                        ${replyMarkup}
                        <small style="color: #999;">[#${data.message_id}]</small> 
                        <b>Юзер ${data.sender_id}:</b> <span>${data.text}</span>
                    </span>
                    <div class="actions">
                        <button class="reply-btn" onclick="startReply(${data.message_id})">Ответить</button>
                        ${actionButtons}
                    </div>
                `;
                chatDiv.appendChild(msgElement);
            }

            // РЕАКЦИИ СОКЕТ СЕРВЕРА
            window.socket.onopen = () => {
                window.socket.send(JSON.stringify({ action: 'auth', user_id: window.currentUserId }));
                window.switchChat('c1', 'Общий чат'); // Автостарт в общий канал
            };

            window.socket.onmessage = (event) => {
                const data = JSON.parse(event.data);
                
                if (data.action === 'new_message') {
                    // ЗВУКОВОЕ ОПОВЕЩЕНИЕ: если чат НЕ заглушен и это сообщение прислал КТО-ТО ДРУГОЙ
                    if (!window.mutedChats.includes(String(data.chat_id)) && Number(data.sender_id) !== window.currentUserId) {
                        const audio = document.getElementById('notificationSound');
                        if (audio) {
                            audio.currentTime = 0; // Сброс плеера в начало
                            audio.play().catch(e => console.log("Браузер заблокировал автозвук до первого клика по экрану", e));
                        }
                    }

                    // Жесткий фильтр отображения на текущем экране чата
                    if (String(data.chat_id) === String(window.currentChatId)) {
                        renderMessage(data);
                        chatDiv.scrollTop = chatDiv.scrollHeight;
                    }
                }
                if (data.action === 'message_edited') {
                    const msgElement = document.getElementById(`msg-${data.message_id}`);
                    if (msgElement) msgElement.querySelector('.text span').innerText = data.text + ' (изменено)';
                }
                if (data.action === 'message_deleted') {
                    const msgElement = document.getElementById(`msg-${data.message_id}`);
                    if (msgElement) msgElement.remove();
                }
            };

            // КЛИК НА ОТПРАВКУ
            button.onclick = (event) => {
                if (event) event.preventDefault(); // Запрет на перезагрузку страницы
                const text = input.value.trim();
                if (text === '') return;

                if (isEditMode) {
                    window.socket.send(JSON.stringify({ action: 'edit_message', message_id: editMessageId, sender_id: window.currentUserId, text: text }));
                    isEditMode = false; editMessageId = null; button.innerText = 'Отправить'; button.style.background = '#28a745';
                } else {
                    window.socket.send(JSON.stringify({ action: 'send_message', chat_id: window.currentChatId, sender_id: window.currentUserId, text: text, parent_id: replyMessageId }));
                    replyMessageId = null; input.placeholder = "Наберите Ваше сообщение здесь...";
                }
                input.value = '';
            };

            window.startReply = (messageId) => { replyMessageId = messageId; input.placeholder = `Отвечаем на сообщение #${messageId}...`; input.focus(); };
            window.startEdit = (messageId) => {
                const msgElement = document.getElementById(`msg-${messageId}`);
                input.value = msgElement.querySelector('.text span').innerText.replace(' (изменено)', '');
                input.focus(); isEditMode = true; editMessageId = messageId; button.innerText = 'Сохранить'; button.style.background = '#007bff';
            };
            window.deleteMessage = (messageId) => { if (confirm('Удалить сообщение?')) window.socket.send(JSON.stringify({ action: 'delete_message', message_id: messageId, sender_id: window.currentUserId })); };

            // =========================================================================
            // МЕХАНИЗМ КОНТЕКСТНОГО МЕНЮ (MUTE / UNMUTE ОПОВЕЩЕНИЙ)
            // =========================================================================
            const contextMenu = document.getElementById('customContextMenu');
            const contextMuteBtn = document.getElementById('contextMuteBtn');
            let targetChatForMute = null;

            // Перехватываем правый клик мыши на всей левой панели сайдбара
            document.querySelector('.left-sidebar').addEventListener('contextmenu', (event) => {
                const chatElement = event.target.closest('.user-link');
                if (!chatElement) return;

                event.preventDefault(); // Отключаем стандартное меню браузера

                const tabId = chatElement.id.replace('chat-tab-', '');
                
                // Вычисляем внутренний строковый ID комнаты для массива приглушений
                if (tabId.startsWith('c')) {
                    targetChatForMute = tabId.replace('c', '');
                } else if (tabId.startsWith('u')) {
                    const targetUserId = parseInt(tabId.replace('u', ''));
                    const ids = [window.currentUserId, targetUserId].sort((a, b) => a - b);
                    targetChatForMute = `${ids}-${ids}`;
                }

                // Меняем текст кнопки в контекстном меню в зависимости от статуса чата
                if (window.mutedChats.includes(String(targetChatForMute))) {
                    contextMuteBtn.innerText = "🔊 Включить оповещения";
                } else {
                    contextMuteBtn.innerText = "🔕 Отключить оповещения";
                }

                // Всплываем кастомное контекстное меню в точке клика курсора
                contextMenu.style.display = 'block';
                contextMenu.style.left = `${event.pageX}px`;
                contextMenu.style.top = `${event.pageY}px`;
            });


      // Обработка клика по кнопке внутри контекстного меню
            contextMuteBtn.onclick = () => {
                if (!targetChatForMute) return;

                const chatStrId = String(targetChatForMute);
                const index = window.mutedChats.indexOf(chatStrId);
                
                if (index > -1) {
                    window.mutedChats.splice(index, 1); // Включаем уведомления обратно
                    console.log(`Оповещения ВКЛЮЧЕНЫ для чата: ${chatStrId}`);
                } else {
                    window.mutedChats.push(chatStrId); // Отключаем оповещения
                    console.log(`Оповещения ОТКЛЮЧЕНЫ для чата: ${chatStrId}`);
                }

                // Сохраняем массив приглушений в локальную память браузера
                localStorage.setItem('mutedChats', JSON.stringify(window.mutedChats));
                
                // Обновляем визуальные стили элементов списка
                updateMuteVisuals();
                
                contextMenu.style.display = 'none';
            };

            // Прячем меню при любом обычном клике мимо него
            document.addEventListener('click', () => {
                contextMenu.style.display = 'none';
            });

            // Функция, визуально выделяющая заглушенные чаты по ТЗ
            function updateMuteVisuals() {
                document.querySelectorAll('.left-sidebar .user-link').forEach(el => {
                    const tabId = el.id.replace('chat-tab-', '');
                    let chatId = "";

                    if (tabId.startsWith('c')) chatId = tabId.replace('c', '');
                    else if (tabId.startsWith('u')) {
                        const targetUserId = parseInt(tabId.replace('u', ''));
                        const ids = [window.currentUserId, targetUserId].sort((a, b) => a - b);
                        chatId = `${ids}-${ids}`;
                    }

                    // Если ID чата числится в списке Muted — вешаем CSS-класс .muted-chat
                    if (window.mutedChats.includes(String(chatId))) {
                        el.classList.add('muted-chat');
                    } else {
                        el.classList.remove('muted-chat');
                    }
                });
            }

            // Запускаем проверку стилей через полсекунды после старта для первоначальной отрисовки
            setTimeout(updateMuteVisuals, 500);
        </script>

    <!-- ВКЛАДКА НАСТРОЕК ПРОФИЛЯ ПО МАКЕТУ -->
    <?php elseif ($currentAction === 'profile'): ?>
        <div class="messenger-layout">
            <div class="chat-area" style="padding: 30px; background: white;">
                <h2>Настройки профиля</h2>
                <?php if (isset($_GET['success'])): ?><div style="color:green;margin-bottom:15px;font-weight:bold;">Профиль успешно сохранен!</div><?php endif; ?>
                
                <div style="display:flex; align-items:center; gap:20px; margin-bottom:30px; background:#f8fafc; padding:15px; border-radius:8px; border:1px solid #e2e8f0;">
                    <img src="<?= $_SESSION['avatar_path'] ?? 'https://placeholder.com' ?>" style="width:60px; height:60px; border-radius:50%; object-fit:cover; background:#ccc;">
                    <div>
                        <div style="font-size:16px; font-weight:bold;"><?= htmlspecialchars($_SESSION['nickname'] ?? '') ?></div>
                        <div style="font-size:13px; color:#666;"><?= htmlspecialchars($_SESSION['email'] ?? '') ?> (ID: <?= $_SESSION['user_id'] ?>)</div>
                    </div>
                </div>

                <form action="index.php?action=profile" method="POST" enctype="multipart/form-data" style="text-align:left;">
                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                    <input type="hidden" name="form_type" value="update_profile">
                    
                    <label style="display:block; margin-bottom:8px; font-weight:bold; font-size:14px;">Изменить никнейм:</label>
                    <input type="text" name="login" value="<?= htmlspecialchars($_SESSION['nickname'] ?? '', ENT_QUOTES, 'UTF-8') ?>" placeholder="Введите новый никнейм" style="display:block; width:100%; max-width:400px; padding:8px; margin-bottom:15px; border:1px solid #ccc; border-radius:4px;">
                    
                    <label style="display:block; margin-bottom:8px; font-weight:bold; font-size:14px;">Загрузить новую аватарку:</label>
                    <input type="file" name="avatar" accept="image/jpeg, image/png" style="display:block; margin-bottom:20px;">
                    
                    <button type="submit" style="padding:10px 25px; background:#007bff; color:white; border:none; border-radius:4px; cursor:pointer; font-weight:bold;">Сохранить изменения</button>
                </form>
            </div>

            <div class="sidebar right-sidebar">
                <div class="menu-item"><a href="index.php?action=profile" class="nav-link active">Профиль</a></div>
                <div class="menu-item"><a href="index.php?action=chat" class="nav-link">Сообщения</a></div>
                <div class="menu-item"><a href="index.php?action=logout" class="nav-link logout">Выйти</a></div>
            </div>
        </div>
    <?php endif; ?>

</body>
</html>