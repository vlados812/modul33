<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>Мессенджер</title>
    <!-- Подключаем наш чистый файл стилей из папки public -->
    <link rel="stylesheet" href="/css/style.css">
</head>
<body>

<div class="chat-container">
    
    <!-- Шапка профиля с аватаром и никнеймом -->
    <div class="header-area" style="flex-direction: column; gap: 15px; align-items: stretch; border-bottom: 2px solid #eee; padding-bottom: 15px;">
        <div style="display: flex; justify-content: space-between; align-items: center;">
            <div style="display: flex; align-items: center; gap: 10px;">
                <!-- Отображаем аватарку пользователя, если её нет — ставим заглушку -->
                <img src="<?php echo $_SESSION['avatar_path'] ?? 'https://placeholder.com'; ?>" alt="Аватар" style="width: 40px; height: 40px; border-radius: 50%; object-fit: cover; background: #ccc;">
                <span>Вы вошли как: <b><?php echo htmlspecialchars($_SESSION['nickname'] ?? $_SESSION['email'], ENT_QUOTES, 'UTF-8'); ?></b> (ID: <?php echo $_SESSION['user_id']; ?>)</span>
            </div>
            <a href="/index.php?url=auth/logout" class="logout-link">Выйти</a>
        </div>

        <!-- Форма обновления профиля и загрузки аватара (enctype важен для файлов!) -->
        <form action="/index.php?url=auth/profile/update" method="POST" enctype="multipart/form-data" style="display: flex; gap: 10px; background: #f8fafc; padding: 10px; border-radius: 6px; border: 1px solid #e2e8f0;">
            <input type="text" name="login" value="<?php echo htmlspecialchars($_SESSION['nickname'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" placeholder="Изменить никнейм" style="padding: 5px 10px; font-size: 13px;">
            <input type="file" name="avatar" accept="image/jpeg, image/png" style="font-size: 12px; border: none; padding: 0; background: none;">
            <button type="submit" style="width: auto; padding: 5px 15px; font-size: 13px; background: #007bff;">Обновить профиль</button>
        </form>
    </div>

    <!-- Окно асинхронного чата -->
    <div id="chat" style="margin-top: 15px;"></div>

    <div class="input-area">
        <input type="text" id="messageInput" placeholder="Введите сообщение...">
        <button id="sendBtn">Отправить</button>
    </div>
</div>

<script>
    // Забираем реальные данные из сессии PHP!
    const currentUserId = <?php echo (int)$_SESSION['user_id']; ?>;
    const currentChatId = 1; // Используем наш созданный тестовый чат №1

    const socket = new WebSocket('ws://127.0.0.1:8080');
    const chatDiv = document.getElementById('chat');
    const input = document.getElementById('messageInput');
    const button = document.getElementById('sendBtn');

    let isEditMode = false;
    let editMessageId = null;
    let replyMessageId = null;

    socket.onopen = () => {
        // Авторизуем сокет реальным ID из сессии
        socket.send(JSON.stringify({ action: 'auth', user_id: currentUserId }));
    };

    socket.onmessage = (event) => {
        const data = JSON.parse(event.data);
        
        if (data.action === 'new_message') {
            const msgElement = document.createElement('div');
            msgElement.className = 'msg-item';
            msgElement.id = `msg-${data.message_id}`;
            
            let replyMarkup = '';
            if (data.parent_id) {
                replyMarkup = `<div style="font-size: 11px; color: #666; background: #e2e8f0; padding: 4px 8px; border-left: 3px solid #28a745; margin-bottom: 5px;">↪️ Ответ на сообщение #${data.parent_id}</div>`;
            }

            // Кнопки редактирования и удаления доступны только автору сообщения (ТЗ)
            let actionButtons = '';
            if (Number(data.sender_id) === currentUserId) {
                actionButtons = `
                    <button class="edit-btn" onclick="startEdit(${data.message_id})">Редактировать</button>
                    <button class="delete-btn" onclick="deleteMessage(${data.message_id})">Удалить</button>
                `;
            }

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
            chatDiv.scrollTop = chatDiv.scrollHeight;
        }
        
        if (data.action === 'message_edited') {
            const msgElement = document.getElementById(`msg-${data.message_id}`);
            if (msgElement) {
                msgElement.querySelector('.text span').innerText = data.text + ' (изменено)';
            }
        }
        
        if (data.action === 'message_deleted') {
            const msgElement = document.getElementById(`msg-${data.message_id}`);
            if (msgElement) { msgElement.remove(); }
        }
    };

    button.onclick = () => {
        const text = input.value.trim();
        if (text === '') return;

        if (isEditMode) {
            socket.send(JSON.stringify({
                action: 'edit_message',
                message_id: editMessageId,
                sender_id: currentUserId,
                text: text
            }));
            isEditMode = false;
            editMessageId = null;
            button.innerText = 'Отправить';
            button.style.background = '#28a745';
        } else {
            socket.send(JSON.stringify({
                action: 'send_message',
                chat_id: currentChatId,
                sender_id: currentUserId,
                text: text,
                parent_id: replyMessageId
            }));
            replyMessageId = null;
            input.placeholder = "Введите сообщение...";
        }
        input.value = '';
    };

    window.startReply = (messageId) => {
        replyMessageId = messageId;
        input.placeholder = `Отвечаем на сообщение #${messageId}...`;
        input.focus();
    };

    window.startEdit = (messageId) => {
        const msgElement = document.getElementById(`msg-${messageId}`);
        const currentText = msgElement.querySelector('.text span').innerText.replace(' (изменено)', '');
        input.value = currentText;
        input.focus();
        isEditMode = true;
        editMessageId = messageId;
        button.innerText = 'Сохранить';
        button.style.background = '#007bff';
    };

    window.deleteMessage = (messageId) => {
        if (confirm('Удалить это сообщение?')) {
            socket.send(JSON.stringify({ action: 'delete_message', message_id: messageId, sender_id: currentUserId }));
        }
    };
</script>
</body>
</html>