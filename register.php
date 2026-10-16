<?php

require_once __DIR__ . "/auth.php";
redirect_authenticated_user();

$username = "";
$email = "";
$errors = [];
$success = false;

$token = csrf_token("registration_token");

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $username = isset($_POST["username"]) ? trim((string) $_POST["username"]) : "";
    $email = isset($_POST["email"]) ? trim((string) $_POST["email"]) : "";
    $password = (string) ($_POST["password"] ?? "");
    $passwordConfirmation = (string) ($_POST["password_confirmation"] ?? "");
    $tokenInput = (string) ($_POST["registration_token"] ?? "");

    if ($username === "" || preg_match('/\A.{1,50}\z/u', $username) !== 1) {
        $errors[] = "Имя пользователя должно содержать от 1 до 50 символов.";
    }

    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 100) {
        $errors[] = "Введите корректный email длиной не более 100 символов.";
    }

    if (strlen($password) < 8) {
        $errors[] = "Пароль должен содержать не менее 8 символов.";
    }

    if ($password !== $passwordConfirmation) {
        $errors[] = "Пароли не совпадают.";
    }

    if (!hash_equals($_SESSION["registration_token"], $tokenInput)) {
        $errors[] = "Форма устарела. Обновите страницу и попробуйте снова.";
    }

    if ($errors === []) {
        $passwordHash = password_hash($password, PASSWORD_DEFAULT);
        $statement = $conn->prepare("INSERT INTO users (username, email, password) VALUES (?, ?, ?)");
        $statement->bind_param("sss", $username, $email, $passwordHash);

        try {
            $statement->execute();
            $success = true;
            $username = "";
            $email = "";
            $_SESSION["registration_token"] = bin2hex(random_bytes(32));
        } catch (mysqli_sql_exception $exception) {
            if ($exception->getCode() === 1062) {
                $errors[] = "Пользователь с таким именем или email уже зарегистрирован.";
            } else {
                throw $exception;
            }
        } finally {
            $statement->close();
        }
    }
}

if (!isset($_SESSION["registration_token"])) {
    $_SESSION["registration_token"] = bin2hex(random_bytes(32));
}
?>

<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Регистрация — SplitBill</title>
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
        <h1>Создайте аккаунт</h1>
        <p class="auth-subtitle">Начните делить расходы прозрачно и удобно.</p>

    <?php if ($success): ?>
        <div class="notice notice-success" role="status">Регистрация прошла успешно. Теперь войдите в аккаунт.</div>
        <p><a href="login.php">Войти</a></p>
    <?php else: ?>
        <?php if ($errors !== []): ?>
            <div class="alert" role="alert">
                <ul>
                    <?php foreach ($errors as $error): ?>
                        <li><?= e($error) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <form method="post" action="register.php" novalidate>
            <input type="hidden" name="registration_token" value="<?= e($_SESSION["registration_token"]) ?>">

            <label for="username">Имя пользователя</label>
            <input type="text" id="username" name="username" maxlength="50" required value="<?= e($username) ?>">

            <label for="email">Email</label>
            <input type="email" id="email" name="email" maxlength="100" required value="<?= e($email) ?>">

            <label for="password">Пароль</label>
            <div class="password-field"><input type="password" id="password" name="password" minlength="8" autocomplete="new-password" required><button class="password-toggle" type="button" data-password-toggle aria-controls="password" aria-pressed="false">Показать</button></div>

            <label for="password_confirmation">Повторите пароль</label>
            <div class="password-field"><input type="password" id="password_confirmation" name="password_confirmation" minlength="8" autocomplete="new-password" required><button class="password-toggle" type="button" data-password-toggle aria-controls="password_confirmation" aria-pressed="false">Показать</button></div>

            <button type="submit">Зарегистрироваться</button>
        </form>
    <?php endif; ?>

    <p class="auth-footer">Уже зарегистрированы? <a href="login.php">Войти</a></p>
    <p class="auth-footer"><a href="index.php">На главную</a></p>
    </section>
</main>
<script src="assets/js/app.js" defer></script>
</body>
</html>
