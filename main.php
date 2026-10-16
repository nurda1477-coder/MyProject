<?php

require_once __DIR__ . "/auth.php";

if (current_user() !== null) {
    header("Location: dashboard.php");
    exit;
}
?>

<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Общие расходы без путаницы</title>
    <link rel="stylesheet" href="assets/css/variables.css">
    <link rel="stylesheet" href="assets/css/base.css">
    <link rel="stylesheet" href="assets/css/layout.css">
    <link rel="stylesheet" href="assets/css/components.css">
    <link rel="stylesheet" href="assets/css/pages.css">
    <link rel="stylesheet" href="assets/css/responsive.css">
</head>
<body>
    <div class="landing-wrap">
        <header class="landing-header">
            <a class="brand" href="index.php"><span class="brand-mark" aria-hidden="true">S</span><span>SplitBill</span></a>
            <nav aria-label="Аккаунт">
                <a class="button button-secondary" href="login.php">Войти</a>
                <a class="button" href="register.php">Создать аккаунт</a>
            </nav>
        </header>
        <main class="landing-hero">
            <span class="badge">Общие финансы — понятнее</span>
            <h1>Делите расходы. Сохраняйте хорошие отношения.</h1>
            <p>Создавайте группы, фиксируйте общие траты и смотрите, кто и сколько уже записал к оплате.</p>
            <a class="button" href="register.php">Начать бесплатно</a>
        </main>
    </div>
</body>
</html>