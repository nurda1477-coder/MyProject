<?php

require_once __DIR__ . "/auth.php";
redirect_authenticated_user();

$login = "";
$error = "";

if (!isset($_SESSION["login_token"])) {
    $_SESSION["login_token"] = bin2hex(random_bytes(32));
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $login = isset($_POST["login"]) ? trim((string) $_POST["login"]) : "";
    $password = (string) ($_POST["password"] ?? "");
    $token = (string) ($_POST["login_token"] ?? "");

    if ($login === "" || strlen($login) > 100) {
        $error = "Введите имя пользователя или email.";
    } elseif ($password === "") {
        $error = "Введите пароль.";
    } elseif (!hash_equals($_SESSION["login_token"], $token)) {
        $error = "Форма устарела. Обновите страницу и попробуйте снова.";
    } else {
        $statement = $conn->prepare("SELECT id, username, email, password FROM users WHERE username = ? OR email = ? LIMIT 1");
        $statement->bind_param("ss", $login, $login);
        $statement->execute();
        $user = $statement->get_result()->fetch_assoc();
        $statement->close();

        if ($user && password_verify($password, $user["password"])) {
            session_regenerate_id(true);
            $_SESSION["user_id"] = (int) $user["id"];
            $_SESSION["username"] = $user["username"];
            $_SESSION["email"] = $user["email"];
            $_SESSION["login_token"] = bin2hex(random_bytes(32));
            $_SESSION["logout_token"] = bin2hex(random_bytes(32));
            header("Location: dashboard.php");
            exit;
        }

        $error = "Неверное имя пользователя/email или пароль.";
    }
}
$pageTitle = "Вход";
?>

<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?> — SplitBill</title>
    <link rel="stylesheet" href="assets/css/variables.css">
    <link rel="stylesheet" href="assets/css/base.css">
    <link rel="stylesheet" href="assets/css/layout.css">
    <link rel="stylesheet" href="assets/css/components.css">
    <link rel="stylesheet" href="assets/css/pages.css">
    <link rel="stylesheet" href="assets/css/responsive.css">
</head>
<body>
<main class="auth-layout">
    <section class="auth-card">
        <a class="brand auth-brand" href="index.php"><span class="brand-mark" aria-hidden="true">S</span><span>SplitBill</span></a>
        <h1>С возвращением</h1>
        <p class="auth-subtitle">Войдите, чтобы управлять общими расходами.</p>

    <?php if ($error !== ""): ?>
        <div class="alert" role="alert"><?= e($error) ?></div>
    <?php endif; ?>

    <form method="post" action="login.php" novalidate>
        <input type="hidden" name="login_token" value="<?= e($_SESSION["login_token"]) ?>">

        <label for="login">Имя пользователя или email</label>
        <input type="text" id="login" name="login" maxlength="100" value="<?= e($login) ?>" required>

        <label for="password">Пароль</label>
        <div class="password-field"><input type="password" id="password" name="password" autocomplete="current-password" required><button class="password-toggle" type="button" data-password-toggle aria-controls="password" aria-pressed="false">Показать</button></div>

        <button type="submit">Войти</button>
    </form>

    <p class="auth-footer">Нет аккаунта? <a href="register.php">Создать аккаунт</a></p>
    <p class="auth-footer"><a href="index.php">На главную</a></p>
    </section>
</main>
<script src="assets/js/app.js" defer></script>
</body>
</html>
