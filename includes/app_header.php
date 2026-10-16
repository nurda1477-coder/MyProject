<?php
$activePage = basename($_SERVER["PHP_SELF"]);
$displayName = $user["username"] ?? "Пользователь";
$initial = function_exists("mb_substr") ? mb_substr($displayName, 0, 1, "UTF-8") : substr($displayName, 0, 1);
$navigation = [
    ["dashboard.php", "◫", "Обзор"],
    ["groups.php", "◉", "Группы"],
    ["expenses.php", "↗", "Расходы"],
    ["payments.php", "⇄", "Платежи и история"],
];
?>
<body>
<div class="app-shell">
    <aside class="sidebar" id="app-sidebar" aria-label="Основная навигация">
        <a class="brand" href="dashboard.php">
            <span class="brand-mark" aria-hidden="true">S</span>
            <span>SplitBill</span>
        </a>
        <nav class="sidebar-nav">
            <?php foreach ($navigation as [$href, $icon, $label]): ?>
                <a class="nav-link" href="<?= e($href) ?>" <?= $activePage === $href ? 'aria-current="page"' : '' ?>>
                    <span class="nav-icon" aria-hidden="true"><?= e($icon) ?></span>
                    <span><?= e($label) ?></span>
                </a>
            <?php endforeach; ?>
        </nav>
        <div class="sidebar-bottom">
            <a class="nav-link" href="profile.php" <?= $activePage === "profile.php" ? 'aria-current="page"' : '' ?>>
                <span class="nav-icon" aria-hidden="true">⚙</span>
                <span>Профиль</span>
            </a>
            <form method="post" action="logout.php">
                <input type="hidden" name="logout_token" value="<?= e($_SESSION["logout_token"]) ?>">
                <button class="nav-link button-plain" type="submit">
                    <span class="nav-icon" aria-hidden="true">↪</span>
                    <span>Выйти</span>
                </button>
            </form>
        </div>
    </aside>
    <div class="app-main">
        <header class="topbar">
            <button class="mobile-menu-button" type="button" data-menu-toggle aria-controls="app-sidebar" aria-expanded="false">
                <span aria-hidden="true">☰</span> Меню
            </button>
            <a class="topbar-user" href="profile.php" aria-label="Профиль: <?= e($displayName) ?>">
                <span class="topbar-user-name"><?= e($displayName) ?></span>
                <span class="user-avatar" aria-hidden="true"><?= e($initial) ?></span>
            </a>
        </header>
        <main class="page-content">
