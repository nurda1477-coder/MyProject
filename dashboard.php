<?php

require_once __DIR__ . "/auth.php";
$user = require_auth();


$createdCount = (int) $conn->query(
    "SELECT COUNT(*) AS total FROM expenses WHERE user_id = " . (int) $user["id"]
)->fetch_assoc()["total"];

$participatingCount = (int) $conn->query("SELECT COUNT(DISTINCT expense_id) AS total FROM expense_splits WHERE user_id = " . (int) $user["id"])->fetch_assoc()["total"];
$owedCents = (int) $conn->query("SELECT COALESCE(SUM(share_cents), 0) AS total FROM expense_splits es JOIN expenses e ON e.id = es.expense_id WHERE es.user_id = " . (int) $user["id"] . " AND e.paid_by_user_id != " . (int) $user["id"])->fetch_assoc()["total"];
$owedToMeCents = (int) $conn->query("SELECT COALESCE(SUM(es.share_cents), 0) AS total FROM expense_splits es JOIN expenses e ON e.id = es.expense_id WHERE e.paid_by_user_id = " . (int) $user["id"] . " AND es.user_id != " . (int) $user["id"])->fetch_assoc()["total"];

$groupStmt = $conn->prepare("SELECT g.id, g.name, g.description, gm.role FROM bill_groups g JOIN group_members gm ON gm.group_id = g.id WHERE gm.user_id = ? ORDER BY g.created_at DESC LIMIT 10");
$groupStmt->bind_param("i", $user["id"]);
$groupStmt->execute();
$groups = $groupStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$groupStmt->close();

$recentStmt = $conn->prepare("SELECT e.id, e.title, e.amount_cents, e.currency, e.paid_by_user_id, u.username AS payer_name, g.name AS group_name, e.created_at FROM expenses e JOIN bill_groups g ON g.id = e.group_id JOIN users u ON u.id = e.paid_by_user_id WHERE e.group_id IN (SELECT group_id FROM group_members WHERE user_id = ?) ORDER BY e.created_at DESC LIMIT 5");
$recentStmt->bind_param("i", $user["id"]);
$recentStmt->execute();
$recentExpenses = $recentStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$recentStmt->close();

$recentPaymentsStmt = $conn->prepare("SELECT p.amount_cents, p.note, p.created_at, payer.username AS payer_name, receiver.username AS receiver_name FROM payments p JOIN users payer ON payer.id = p.payer_id JOIN users receiver ON receiver.id = p.receiver_id WHERE p.payer_id = ? OR p.receiver_id = ? ORDER BY p.created_at DESC LIMIT 5");
$recentPaymentsStmt->bind_param("ii", $user["id"], $user["id"]);
$recentPaymentsStmt->execute();
$recentPayments = $recentPaymentsStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$recentPaymentsStmt->close();
$netCents = $owedToMeCents - $owedCents;
$pageTitle = "Обзор";
?>
<?php require __DIR__ . "/includes/app_head.php"; ?>
<?php require __DIR__ . "/includes/app_header.php"; ?>
<header class="page-heading">
    <div>
        <h1>Добро пожаловать, <?= e($user["username"]) ?></h1>
        <p class="muted">Ваша сводка расходов и балансов.</p>
    </div>
    <div class="quick-actions">
        <a class="button button-secondary" href="groups.php">Создать группу</a>
        <a class="button" href="expenses.php">Добавить расход</a>
    </div>
</header>

<section class="dashboard-stats" aria-label="Сводка">
    <article class="card stat-card">
        <span class="stat-label">Чистый баланс</span>
        <strong class="stat-value"><?= e(format_money($netCents, "RUB")) ?></strong>
        <span class="muted"><?= $netCents >= 0 ? "Вам должны больше, чем должны вы" : "Вы должны больше, чем вам должны" ?></span>
    </article>
    <article class="card stat-card">
        <span class="stat-label">Вам должны</span>
        <strong class="stat-value"><?= e(format_money($owedToMeCents, "RUB")) ?></strong>
    </article>
    <article class="card stat-card">
        <span class="stat-label">Вы должны</span>
        <strong class="stat-value"><?= e(format_money($owedCents, "RUB")) ?></strong>
    </article>
    <article class="card stat-card">
        <span class="stat-label">Активные группы</span>
        <strong class="stat-value"><?= count($groups) ?></strong>
    </article>
</section>

<section class="dashboard-columns">
    <article class="card">
        <div class="card-title-row">
            <h2>Ваши группы</h2>
            <a href="groups.php">Все группы</a>
        </div>
        <?php if ($groups === []): ?>
            <div class="empty-state">
                <strong>Начните с первой группы</strong>
                Создайте группу, чтобы делить расходы с друзьями или семьёй.
                <p><a class="button" href="groups.php">Создать группу</a></p>
            </div>
        <?php else: ?>
            <ul class="list-clean">
                <?php foreach ($groups as $group): ?>
                    <li class="list-row">
                        <div>
                            <a href="groups.php?group_id=<?= (int) $group["id"] ?>"><strong><?= e($group["name"]) ?></strong></a>
                            <?php if (!empty($group["description"])): ?>
                                <div class="group-description"><?= e($group["description"]) ?></div>
                            <?php endif; ?>
                        </div>
                        <span class="badge"><?= e($group["role"]) ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </article>

    <article class="card">
        <div class="card-title-row">
            <h2>Последние расходы</h2>
            <a href="expenses.php">История расходов</a>
        </div>
        <?php if ($recentExpenses === []): ?>
            <div class="empty-state">
                <strong>Пока нет расходов</strong>
                Добавьте первый общий расход в одной из ваших групп.
                <p><a class="button" href="expenses.php">Добавить расход</a></p>
            </div>
        <?php else: ?>
            <div class="table-wrap">
                <table>
                    <thead><tr><th>Расход</th><th>Группа</th><th>Сумма</th><th>Оплатил</th></tr></thead>
                    <tbody>
                        <?php foreach ($recentExpenses as $expense): ?>
                            <tr>
                                <td><a href="expense_detail.php?id=<?= (int) $expense["id"] ?>"><?= e($expense["title"]) ?></a></td>
                                <td><?= e($expense["group_name"]) ?></td>
                                <td class="expense-amount"><?= e(format_money((int) $expense["amount_cents"], (string) $expense["currency"])) ?></td>
                                <td><?= e($expense["payer_name"]) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </article>
</section>

<section class="card">
    <div class="card-title-row">
        <h2>Последние записанные платежи</h2>
        <a href="payments.php">Вся история платежей</a>
    </div>
    <?php if ($recentPayments === []): ?>
        <p class="empty-state">Платежей пока нет. Записанные вами платежи появятся здесь после добавления.</p>
    <?php else: ?>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Участники</th><th>Примечание</th><th>Сумма</th><th>Дата</th></tr></thead>
                <tbody>
                    <?php foreach ($recentPayments as $payment): ?>
                        <tr>
                            <td><?= e($payment["payer_name"]) ?> → <?= e($payment["receiver_name"]) ?></td>
                            <td><?= e($payment["note"] ?: "Записанный платеж") ?></td>
                            <td class="expense-amount"><?= e(format_money((int) $payment["amount_cents"], "RUB")) ?></td>
                            <td><?= e($payment["created_at"]) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
<?php require __DIR__ . "/includes/app_footer.php"; ?>
