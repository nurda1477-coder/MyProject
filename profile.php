<?php

require_once __DIR__ . "/auth.php";
$user = require_auth();

$profileError = "";
$passwordError = "";
$profileSuccess = "";
$passwordSuccess = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $action = $_POST["action"] ?? "profile";

    if ($action === "profile") {
        $username = trim((string) ($_POST["username"] ?? ""));
        $email = trim((string) ($_POST["email"] ?? ""));
        $fullName = trim((string) ($_POST["full_name"] ?? ""));

        if ($username === "" || strlen($username) > 50) {
            $profileError = "Имя пользователя должно содержать от 1 до 50 символов.";
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 100) {
            $profileError = "Введите корректный email.";
        } else {
            $checkStmt = $conn->prepare("SELECT id FROM users WHERE (username = ? OR email = ?) AND id != ? LIMIT 1");
            $checkStmt->bind_param("ssi", $username, $email, $user["id"]);
            $checkStmt->execute();
            $exists = $checkStmt->get_result()->fetch_assoc();
            $checkStmt->close();

            if ($exists) {
                $profileError = "Пользователь с таким именем или email уже существует.";
            } else {
                $updateStmt = $conn->prepare("UPDATE users SET username = ?, email = ?, full_name = ? WHERE id = ?");
                $updateStmt->bind_param("sssi", $username, $email, $fullName, $user["id"]);
                $updateStmt->execute();
                $updateStmt->close();

                $_SESSION["username"] = $username;
                $_SESSION["email"] = $email;
                $user["username"] = $username;
                $user["email"] = $email;
                $user["full_name"] = $fullName;
                $profileSuccess = "Данные профиля обновлены.";
            }
        }
    }

    if ($action === "password") {
        $currentPassword = (string) ($_POST["current_password"] ?? "");
        $newPassword = (string) ($_POST["new_password"] ?? "");
        $confirmPassword = (string) ($_POST["new_password_confirmation"] ?? "");

        if (!password_verify($currentPassword, $user["password"] ?? "")) {
            $passwordError = "Текущий пароль указан неверно.";
        } elseif (strlen($newPassword) < 8) {
            $passwordError = "Новый пароль должен содержать не менее 8 символов.";
        } elseif ($newPassword !== $confirmPassword) {
            $passwordError = "Новый пароль и подтверждение не совпадают.";
        } else {
            $newPasswordHash = password_hash($newPassword, PASSWORD_DEFAULT);
            $updatePassword = $conn->prepare("UPDATE users SET password = ? WHERE id = ?");
            $updatePassword->bind_param("si", $newPasswordHash, $user["id"]);
            $updatePassword->execute();
            $updatePassword->close();
            $passwordSuccess = "Пароль успешно изменён.";
        }
    }
}

$fullName = $user["full_name"] ?? "";
$pageTitle = "Профиль";
?>
<?php require __DIR__ . "/includes/app_head.php"; ?>
<?php require __DIR__ . "/includes/app_header.php"; ?>
<header class="page-heading">
    <div><h1>Настройки профиля</h1><p class="muted">Управляйте личными данными и безопасностью аккаунта.</p></div>
</header>

<div class="content-grid">
    <section class="card">
            <h2>Основная информация</h2>
            <?php if ($profileError !== ""): ?>
                <div class="alert" role="alert"><?= e($profileError) ?></div>
            <?php endif; ?>
            <?php if ($profileSuccess !== ""): ?>
                <div class="notice notice-success" role="status"><?= e($profileSuccess) ?></div>
            <?php endif; ?>

            <form method="post" action="profile.php">
                <input type="hidden" name="action" value="profile">
                <label for="username">Имя пользователя</label>
                <input type="text" id="username" name="username" maxlength="50" value="<?= e($user["username"]) ?>" required>

                <label for="email">Email</label>
                <input type="email" id="email" name="email" maxlength="100" value="<?= e($user["email"]) ?>" required>

                <label for="full_name">Полное имя</label>
                <input type="text" id="full_name" name="full_name" maxlength="100" value="<?= e($fullName) ?>">

                <button type="submit">Сохранить изменения</button>
            </form>
    </section>

    <section class="card">
            <h2>Смена пароля</h2>
            <?php if ($passwordError !== ""): ?>
                <div class="alert" role="alert"><?= e($passwordError) ?></div>
            <?php endif; ?>
            <?php if ($passwordSuccess !== ""): ?>
                <div class="notice notice-success" role="status"><?= e($passwordSuccess) ?></div>
            <?php endif; ?>

            <form method="post" action="profile.php">
                <input type="hidden" name="action" value="password">
                <label for="current_password">Текущий пароль</label>
                <div class="password-field"><input type="password" id="current_password" name="current_password" required><button class="password-toggle" type="button" data-password-toggle aria-controls="current_password" aria-pressed="false">Показать</button></div>

                <label for="new_password">Новый пароль</label>
                <div class="password-field"><input type="password" id="new_password" name="new_password" minlength="8" required><button class="password-toggle" type="button" data-password-toggle aria-controls="new_password" aria-pressed="false">Показать</button></div>

                <label for="new_password_confirmation">Подтвердите новый пароль</label>
                <div class="password-field"><input type="password" id="new_password_confirmation" name="new_password_confirmation" minlength="8" required><button class="password-toggle" type="button" data-password-toggle aria-controls="new_password_confirmation" aria-pressed="false">Показать</button></div>

                <button type="submit">Изменить пароль</button>
            </form>
    </section>
</div>

<?php require __DIR__ . "/includes/app_footer.php"; ?>
