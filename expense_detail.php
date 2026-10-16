<?php

require_once __DIR__ . "/auth.php";
$user = require_auth();

$expenseId = isset($_GET["id"]) ? (int) $_GET["id"] : 0;
if ($expenseId <= 0) {
    http_response_code(400);
    exit("Неверный идентификатор расхода.");
}

$expenseStmt = $conn->prepare("SELECT e.*, g.name AS group_name, u.username AS payer_name, creator.username AS creator_name FROM expenses e JOIN bill_groups g ON g.id = e.group_id JOIN users u ON u.id = e.paid_by_user_id JOIN users creator ON creator.id = e.created_by_user_id WHERE e.id = ? LIMIT 1");
$expenseStmt->bind_param("i", $expenseId);
$expenseStmt->execute();
$expense = $expenseStmt->get_result()->fetch_assoc();
$expenseStmt->close();

if ($expense === null || !get_group_membership((int) $expense["group_id"], $user["id"])) {
    http_response_code(403);
    exit("У вас нет доступа к этому расходу.");
}

if ($_SERVER["REQUEST_METHOD"] === "POST" && ($_POST["action"] ?? "") === "delete") {
    $canManage = user_can_manage_group((int) $expense["group_id"], $user["id"]) || (int) $expense["created_by_user_id"] === (int) $user["id"];
    if (!$canManage) {
        http_response_code(403);
        exit("У вас нет прав для удаления этого расхода.");
    }

    $conn->begin_transaction();
    try {
        $deleteSplits = $conn->prepare("DELETE FROM expense_splits WHERE expense_id = ?");
        $deleteSplits->bind_param("i", $expenseId);
        $deleteSplits->execute();
        $deleteSplits->close();

        $deleteExpense = $conn->prepare("DELETE FROM expenses WHERE id = ? AND group_id = ?");
        $deleteExpense->bind_param("ii", $expenseId, $expense["group_id"]);
        $deleteExpense->execute();
        $deleteExpense->close();
        $conn->commit();
        header("Location: expenses.php");
        exit;
    } catch (Throwable $e) {
        $conn->rollback();
        http_response_code(500);
        exit("Не удалось удалить расход.");
    }
}

$splitsStmt = $conn->prepare("SELECT es.user_id, u.username, es.share_cents, es.percent_value FROM expense_splits es JOIN users u ON u.id = es.user_id WHERE es.expense_id = ? ORDER BY u.username ASC");
$splitsStmt->bind_param("i", $expenseId);
$splitsStmt->execute();
$splits = $splitsStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$splitsStmt->close();
$pageTitle = "Детали расхода";
?>
<?php require __DIR__ . "/includes/app_head.php"; ?>
<?php require __DIR__ . "/includes/app_header.php"; ?>
<header class="page-heading">
    <div>
        <p class="muted"><a href="expenses.php">Расходы</a> / <?= e($expense["group_name"]) ?></p>
        <h1><?= e($expense["title"]) ?></h1>
    </div>
    <a class="button button-secondary" href="groups.php?group_id=<?= (int) $expense["group_id"] ?>">Перейти к группе</a>
</header>

<div class="content-grid">
    <section class="card">
        <h2>Сведения о расходе</h2>
        <p><strong>Описание:</strong> <?= e($expense["description"] ?: "—") ?></p>
        <p><strong>Сумма:</strong> <span class="expense-amount"><?= e(format_money((int) $expense["amount_cents"], (string) $expense["currency"])) ?></span></p>
        <p><strong>Способ разделения:</strong> <span class="badge"><?= e($expense["split_method"]) ?></span></p>
        <p><strong>Оплатил:</strong> <?= e($expense["payer_name"]) ?></p>
        <p><strong>Создал:</strong> <?= e($expense["creator_name"]) ?></p>
        <p><strong>Дата:</strong> <?= e($expense["spent_at"]) ?></p>
    </section>

    <section class="card">
        <h2>Участники и доли</h2>
        <?php if ($splits === []): ?>
            <div class="empty-state">Для этого расхода доли ещё не записаны.</div>
        <?php else: ?>
        <div class="table-wrap"><table>
            <thead>
                <tr>
                    <th>Участник</th>
                    <th>Сумма</th>
                    <th>Процент</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($splits as $split): ?>
                    <tr>
                        <td><?= e($split["username"]) ?></td>
                        <td><?= e(format_money((int) $split["share_cents"], (string) $expense["currency"])) ?></td>
                        <td><?= e($split["percent_value"] !== null ? $split["percent_value"] . '%' : '—') ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table></div>
        <?php endif; ?>
    </section>
</div>

    <?php if (user_can_manage_group((int) $expense["group_id"], $user["id"]) || (int) $expense["created_by_user_id"] === (int) $user["id"]): ?>
        <form method="post" action="expense_detail.php?id=<?= (int) $expenseId ?>" data-confirm="Удалить этот расход? Это действие нельзя отменить.">
            <input type="hidden" name="action" value="delete">
            <button class="button-danger" type="submit">Удалить расход</button>
        </form>
    <?php endif; ?>
<?php require __DIR__ . "/includes/app_footer.php"; ?>
