<?php

require_once __DIR__ . "/config/db.php";

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

function e(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8");
}

function csrf_token(string $name): string
{
    if (!isset($_SESSION[$name])) {
        $_SESSION[$name] = bin2hex(random_bytes(32));
    }

    return (string) $_SESSION[$name];
}

function current_user(): ?array
{
    global $conn;

    if (!isset($_SESSION["user_id"]) || !is_numeric($_SESSION["user_id"])) {
        return null;
    }

    $userId = (int) $_SESSION["user_id"];
    if ($userId < 1) {
        return null;
    }

    $statement = $conn->prepare("SELECT id, username, email FROM users WHERE id = ? LIMIT 1");
    $statement->bind_param("i", $userId);
    $statement->execute();
    $user = $statement->get_result()->fetch_assoc();
    $statement->close();

    if ($user === null) {
        unset($_SESSION["user_id"], $_SESSION["username"], $_SESSION["email"], $_SESSION["logout_token"]);
        return null;
    }

    $_SESSION["username"] = $user["username"];
    $_SESSION["email"] = $user["email"];

    if (!isset($_SESSION["logout_token"])) {
        $_SESSION["logout_token"] = bin2hex(random_bytes(32));
    }

    return $user;
}

function require_auth(): array
{
    $user = current_user();
    if ($user === null) {
        header("Location: login.php");
        exit;
    }

    return $user;
}

function redirect_authenticated_user(): void
{
    if (current_user() !== null) {
        header("Location: dashboard.php");
        exit;
    }
}

function format_money(int $cents, string $currency = "RUB"): string
{
    $value = $cents / 100;
    $formatted = number_format($value, 2, ",", " ");
    return $currency . " " . $formatted;
}

function get_group_membership(int $groupId, int $userId): ?array
{
    global $conn;

    $statement = $conn->prepare("SELECT role FROM group_members WHERE group_id = ? AND user_id = ? LIMIT 1");
    $statement->bind_param("ii", $groupId, $userId);
    $statement->execute();
    $row = $statement->get_result()->fetch_assoc();
    $statement->close();

    return $row;
}

function ensure_group_access(int $groupId, int $userId): void
{
    $membership = get_group_membership($groupId, $userId);
    if ($membership === null) {
        http_response_code(403);
        exit("У вас нет доступа к этой группе.");
    }
}

function user_can_manage_group(int $groupId, int $userId): bool
{
    $membership = get_group_membership($groupId, $userId);

    if ($membership === null) {
        return false;
    }

    return in_array($membership["role"], ["owner", "admin"], true);
}
