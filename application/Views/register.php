<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>Регистрация</title>
    <link rel="stylesheet" href="/css/style.css">
</head>
<body>

<div class="form-container">
    <h2>Регистрация нового аккаунта</h2>

    <?php if (!empty($error)): ?>
        <div class="error"><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></div>
    <?php endif; ?>

    <form action="/index.php?url=auth/register" method="POST">
        <!-- Поля формы -->
        <input type="email" name="email" placeholder="Email (обязательно)" required>
        <input type="text" name="login" placeholder="Никнейм (необязательно)">
        <input type="password" name="password" placeholder="Пароль (обязательно)" required>
        
        <button type="submit">Зарегистрироваться</button>
    </form>
    
    <p style="margin-top: 15px; font-size: 14px;">
        Уже есть аккаунт? <a href="/index.php?url=auth/login">Войти</a>
    </p>
</div>

</body>
</html>