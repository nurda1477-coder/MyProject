<?php

require_once __DIR__ . "/auth.php";
$user = require_auth();

$errors = [];
$success = "";

$groupId = isset($_GET["group_id"]) ? (int) $_GET["group_id"] : 0;
if ($groupId > 0 && !get_group_membership($groupId, $user["id"])) {
    http_response_code(403);
    exit("У вас нет доступа к этой группе.");
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $action = $_POST["action"] ?? "create_group";

    if ($action === "create_group") {
        $name = trim((string) ($_POST["name"] ?? ""));
        $description = trim((string) ($_POST["description"] ?? ""));

        if ($name === "") {
            $errors[] = "Название группы обязательно.";
        } else {
            $conn->begin_transaction();
            try {
                $groupStmt = $conn->prepare("INSERT INTO bill_groups (name, description, created_by) VALUES (?, ?, ?)");
                $groupStmt->bind_param("ssi", $name, $description, $user["id"]);
                $groupStmt->execute();
                $groupId = (int) $conn->insert_id;
                $groupStmt->close();

                $memberStmt = $conn->prepare("INSERT INTO group_members (group_id, user_id, role) VALUES (?, ?, 'owner')");
                $memberStmt->bind_param("ii", $groupId, $user["id"]);
                $memberStmt->execute();
                $memberStmt->close();
                $conn->commit();
                $success = "Группа создана.";
            } catch (Throwable $e) {
                $conn->rollback();
                $errors[] = "Не удалось создать группу.";
            }
        }
    }

    if ($action === "add_member") {
        $targetGroupId = (int) ($_POST["group_id"] ?? 0);
        $identifier = trim((string) ($_POST["member"] ?? ""));

        if (!user_can_manage_group($targetGroupId, $user["id"])) {
            $errors[] = "Только владельцы или администраторы могут добавлять участников.";
        } elseif ($identifier === "") {
            $errors[] = "Введите имя пользователя или email.";
        } else {
            $targetUser = $conn->prepare("SELECT id, username FROM users WHERE username = ? OR email = ? LIMIT 1");
            $targetUser->bind_param("ss", $identifier, $identifier);
            $targetUser->execute();
            $memberData = $targetUser->get_result()->fetch_assoc();
            $targetUser->close();

            if ($memberData === null) {
                $errors[] = "Пользователь не найден.";
            } else {
                $existsStmt = $conn->prepare("SELECT 1 FROM group_members WHERE group_id = ? AND user_id = ? LIMIT 1");
                $existsStmt->bind_param("ii", $targetGroupId, $memberData["id"]);
                $existsStmt->execute();
                $exists = $existsStmt->get_result()->fetch_assoc();
                $existsStmt->close();

                if ($exists) {
                    $errors[] = "Этот пользователь уже состоит в группе.";
                } else {
                    $insertStmt = $conn->prepare("INSERT INTO group_members (group_id, user_id, role) VALUES (?, ?, 'member')");
                    $insertStmt->bind_param("ii", $targetGroupId, $memberData["id"]);
                    $insertStmt->execute();
                    $insertStmt->close();
                    $success = "Участник добавлен.";
                }
            }
        }
    }

    if ($action === "remove_member") {
        $targetGroupId = (int) ($_POST["group_id"] ?? 0);
        $memberId = (int) ($_POST["member_id"] ?? 0);

        if (!user_can_manage_group($targetGroupId, $user["id"])) {
            $errors[] = "У вас нет прав для удаления участников.";
        } elseif ($memberId === $user["id"]) {
            $errors[] = "Вы не можете удалить себя из группы.";
        } else {
            $deleteStmt = $conn->prepare("DELETE FROM group_members WHERE group_id = ? AND user_id = ? AND user_id != ? LIMIT 1");
            $deleteStmt->bind_param("iii", $targetGroupId, $memberId, $user["id"]);
            $deleteStmt->execute();
            $deleteStmt->close();
            $success = "Участник удалён.";
        }
    }
}

$groupsStmt = $conn->prepare("SELECT g.id, g.name, g.description, gm.role FROM bill_groups g JOIN group_members gm ON gm.group_id = g.id WHERE gm.user_id = ? ORDER BY g.created_at DESC");
$groupsStmt->bind_param("i", $user["id"]);
$groupsStmt->execute();
$groups = $groupsStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$groupsStmt->close();

$selectedGroupMembers = [];
if ($groupId > 0) {
    $membersStmt = $conn->prepare("SELECT u.id, u.username, u.email, gm.role FROM group_members gm JOIN users u ON u.id = gm.user_id WHERE gm.group_id = ? ORDER BY gm.role DESC, u.username ASC");
    $membersStmt->bind_param("i", $groupId);
    $membersStmt->execute();
    $selectedGroupMembers = $membersStmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $membersStmt->close();
}
$pageTitle = "Группы";
?>
<?php require __DIR__ . "/includes/app_head.php"; ?>
<?php require __DIR__ . "/includes/app_header.php"; ?>
<header class="page-heading">
    <div><h1>Группы</h1><p class="muted">Соберите людей, с которыми делите общие расходы.</p></div>
    <a class="button" href="#create-group">Создать группу</a>
</header>

    <?php if ($errors !== []): ?>
        <div class="alert">
            <ul>
                <?php foreach ($errors as $error): ?>
                    <li><?= e($error) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <?php if ($success !== ""): ?>
        <div class="notice notice-success" role="status"><?= e($success) ?></div>
    <?php endif; ?>

    <div class="content-grid">
        <section class="card" id="create-group">
            <h2>Создать группу</h2>
            <form method="post" action="groups.php">
                <input type="hidden" name="action" value="create_group">
                <label for="name">Название группы</label>
                <input type="text" id="name" name="name" maxlength="100" required>

                <label for="description">Описание</label>
                <textarea id="description" name="description"></textarea>

                <button type="submit">Создать группу</button>
            </form>
        </section>

        <section class="card">
            <h2>Мои группы</h2>
            <?php if ($groups === []): ?>
                <p>У вас пока нет групп.</p>
            <?php else: ?>
                <ul class="list-clean">
                    <?php foreach ($groups as $group): ?>
                        <li class="list-row">
                            <a href="groups.php?group_id=<?= (int) $group["id"] ?>"><strong><?= e($group["name"]) ?></strong></a>
                            <span class="badge"><?= e($group["role"]) ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>
    </div>

    <?php if ($groupId > 0): ?>
        <section class="card" style="margin-top: 24px;">
            <div class="card-title-row">
                <div><h2>Участники группы</h2><p class="muted">Просмотр состава и управление доступом.</p></div>
                <a href="expenses.php?group_id=<?= (int) $groupId ?>">Расходы группы</a>
            </div>
            <?php if ($selectedGroupMembers === []): ?>
                <div class="empty-state">В группе пока нет участников.</div>
            <?php else: ?>
                <div class="table-wrap"><table>
                    <thead>
                        <tr>
                            <th>Пользователь</th>
                            <th>Email</th>
                            <th>Роль</th>
                            <th>Действие</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($selectedGroupMembers as $member): ?>
                            <tr>
                                <td><?= e($member["username"]) ?></td>
                                <td><?= e($member["email"]) ?></td>
                                <td><?= e($member["role"]) ?></td>
                                <td>
                                    <?php if (user_can_manage_group($groupId, $user["id"]) && (int) $member["id"] !== (int) $user["id"]): ?>
                                        <form method="post" action="groups.php" style="margin: 0;">
                                            <input type="hidden" name="action" value="remove_member">
                                            <input type="hidden" name="group_id" value="<?= (int) $groupId ?>">
                                            <input type="hidden" name="member_id" value="<?= (int) $member["id"] ?>">
                                            <button class="button-danger" type="submit">Удалить</button>
                                        </form>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table></div>
            <?php endif; ?>

            <?php if (user_can_manage_group($groupId, $user["id"])): ?>
                <form method="post" action="groups.php" class="card" style="margin-top: 18px; box-shadow: none;">
                    <input type="hidden" name="action" value="add_member">
                    <input type="hidden" name="group_id" value="<?= (int) $groupId ?>">
                    <label for="member">Добавить участника по имени или email</label>
                    <input type="text" id="member" name="member" placeholder="username@example.com" required>
                    <button type="submit">Добавить участника</button>
                </form>
            <?php endif; ?>
        </section>
    <?php endif; ?>
<?php require __DIR__ . "/includes/app_footer.php"; ?>
