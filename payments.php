<?php

require_once __DIR__ . "/auth.php";
$user = require_auth();

$errors = [];
$success = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $action = $_POST["action"] ?? "record_payment";
    if ($action === "record_payment") {
        $groupId = (int) ($_POST["group_id"] ?? 0);
        $receiverId = (int) ($_POST["receiver_id"] ?? 0);
        $amount = (float) ($_POST["amount"] ?? 0);
        $note = trim((string) ($_POST["note"] ?? ""));

        if ($groupId <= 0 || !get_group_membership($groupId, $user["id"])) {
            $errors[] = "Неверная группа.";
        } elseif ($receiverId <= 0 || !get_group_membership($groupId, $receiverId)) {
            $errors[] = "Получатель не найден в этой группе.";
        } elseif ($receiverId === $user["id"]) {
            $errors[] = "Платёж не может быть отправлен самому себе.";
        } else {
            $amountCents = (int) round($amount * 100);
            if ($amountCents <= 0) {
                $errors[] = "Сумма должна быть положительной.";
            } else {
                $stmt = $conn->prepare("INSERT INTO payments (group_id, payer_id, receiver_id, amount_cents, note) VALUES (?, ?, ?, ?, ?)");
                $stmt->bind_param("iiibs", $groupId, $user["id"], $receiverId, $amountCents, $note);
                $stmt->execute();
                $stmt->close();
                $success = "Платёж записан.";
            }
        }
    }
}

$groupsStmt = $conn->prepare("SELECT g.id, g.name FROM bill_groups g JOIN group_members gm ON gm.group_id = g.id WHERE gm.user_id = ? ORDER BY g.created_at DESC");
$groupsStmt->bind_param("i", $user["id"]);
$groupsStmt->execute();
$groups = $groupsStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$groupsStmt->close();

$historyStmt = $conn->prepare("SELECT p.id, p.group_id, g.name AS group_name, p.payer_id, payer.username AS payer_name, p.receiver_id, receiver.username AS receiver_name, p.amount_cents, p.note, p.created_at FROM payments p JOIN bill_groups g ON g.id = p.group_id JOIN users payer ON payer.id = p.payer_id JOIN users receiver ON receiver.id = p.receiver_id WHERE p.payer_id = ? OR p.receiver_id = ? ORDER BY p.created_at DESC LIMIT 20");
$historyStmt->bind_param("ii", $user["id"], $user["id"]);
$historyStmt->execute();
$payments = $historyStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$historyStmt->close();
$pageTitle = "Платежи и история";
?>
<?php require __DIR__ . "/includes/app_head.php"; ?>
<?php require __DIR__ . "/includes/app_header.php"; ?>
<header class="page-heading">
    <div><h1>Платежи и история</h1><p class="muted">Отмечайте платежи, которые уже состоялись. Запись в SplitBill не переводит деньги.</p></div>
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
        <section class="card">
            <h2>Записать платеж</h2>
            <?php if ($groups === []): ?>
                <p>Сначала создайте группу.</p>
            <?php else: ?>
                <form method="post" action="payments.php">
                    <input type="hidden" name="action" value="record_payment">

                    <label for="group_id">Группа</label>
                    <select id="group_id" name="group_id" data-payment-group>
                        <?php foreach ($groups as $group): ?>
                            <option value="<?= (int) $group["id"] ?>"><?= e($group["name"]) ?></option>
                        <?php endforeach; ?>
                    </select>

                    <label for="receiver_id">Кому платите</label>
                    <select id="receiver_id" name="receiver_id" data-payment-receiver>
                        <?php foreach ($groups as $group): ?>
                            <?php $members = $conn->query("SELECT user_id, username FROM group_members gm JOIN users u ON u.id = gm.user_id WHERE gm.group_id = " . (int) $group["id"] . " ORDER BY u.username"); ?>
                            <?php while ($member = $members->fetch_assoc()): ?>
                                <?php if ((int) $member["user_id"] !== (int) $user["id"]): ?>
                                    <option value="<?= (int) $member["user_id"] ?>" data-group-id="<?= (int) $group["id"] ?>"><?= e($member["username"]) ?></option>
                                <?php endif; ?>
                            <?php endwhile; ?>
                        <?php endforeach; ?>
                    </select>

                    <label for="amount">Сумма</label>
                    <input type="number" id="amount" name="amount" step="0.01" min="0.01" required>

                    <label for="note">Примечание</label>
                    <input type="text" id="note" name="note" maxlength="255">

                    <button type="submit">Записать платеж</button>
                </form>
            <?php endif; ?>
        </section>

        <section class="card">
            <h2>История платежей</h2>
            <?php if ($payments === []): ?>
                <p>Платежи отсутствуют.</p>
            <?php else: ?>
                <div class="table-wrap"><table>
                    <thead>
                        <tr>
                            <th>Группа</th>
                            <th>Направление</th>
                            <th>Сумма</th>
                            <th>Статус записи</th>
                            <th>Дата</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($payments as $row): ?>
                            <tr>
                                <td><?= e($row["group_name"]) ?></td>
                                <td>
                                    <?php if ((int) $row["payer_id"] === (int) $user["id"]): ?>
                                        <?= e($row["payer_name"]) ?> → <?= e($row["receiver_name"]) ?>
                                    <?php else: ?>
                                        <?= e($row["receiver_name"]) ?> ← <?= e($row["payer_name"]) ?>
                                    <?php endif; ?>
                                </td>
                                <td><?= e(format_money((int) $row["amount_cents"], "RUB")) ?></td>
                                <td><span class="badge">Записан пользователем</span></td>
                                <td><?= e($row["created_at"]) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table></div>
            <?php endif; ?>
        </section>
    </div>
<?php require __DIR__ . "/includes/app_footer.php"; ?>
