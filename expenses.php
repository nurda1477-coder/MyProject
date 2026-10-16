<?php

require_once __DIR__ . "/auth.php";
$user = require_auth();

$errors = [];
$success = "";

$groupStmt = $conn->prepare("SELECT g.id, g.name FROM bill_groups g JOIN group_members gm ON gm.group_id = g.id WHERE gm.user_id = ? ORDER BY g.created_at DESC");
$groupStmt->bind_param("i", $user["id"]);
$groupStmt->execute();
$groups = $groupStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$groupStmt->close();

$selectedGroupId = isset($_GET["group_id"]) ? (int) $_GET["group_id"] : 0;

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $action = $_POST["action"] ?? "create_expense";

    if ($action === "create_expense") {
        $groupId = (int) ($_POST["group_id"] ?? 0);
        $title = trim((string) ($_POST["title"] ?? ""));
        $description = trim((string) ($_POST["description"] ?? ""));
        $currency = strtoupper(trim((string) ($_POST["currency"] ?? "RUB")));
        $splitMethod = $_POST["split_method"] ?? "equal";
        $amountInput = (string) ($_POST["amount"] ?? "0");
        $payerId = (int) ($_POST["payer_id"] ?? $user["id"]);

        if ($groupId <= 0 || !get_group_membership($groupId, $user["id"])) {
            $errors[] = "Некорректная группа.";
        } elseif ($title === "") {
            $errors[] = "Название расхода обязательно.";
        } elseif (!in_array($splitMethod, ["equal", "exact", "percent"], true)) {
            $errors[] = "Неизвестный способ деления.";
        } else {
            $amount = (float) $amountInput;
            $amountCents = (int) round($amount * 100);
            if ($amountCents <= 0) {
                $errors[] = "Сумма должна быть положительной.";
            } else {
                $membersStmt = $conn->prepare("SELECT user_id FROM group_members WHERE group_id = ? ORDER BY user_id ASC");
                $membersStmt->bind_param("i", $groupId);
                $membersStmt->execute();
                $members = $membersStmt->get_result()->fetch_all(MYSQLI_ASSOC);
                $membersStmt->close();

                $selectedParticipants = [];
                if (isset($_POST["participants"]) && is_array($_POST["participants"])) {
                    foreach ($_POST["participants"] as $memberId) {
                        $selectedParticipants[] = (int) $memberId;
                    }
                }

                $safeguardedParticipants = [];
                foreach ($members as $member) {
                    $userId = (int) $member["user_id"];
                    if ($userId === $payerId || in_array($userId, $selectedParticipants, true)) {
                        $safeguardedParticipants[] = $userId;
                    }
                }

                if ($payerId <= 0 || !in_array($payerId, array_column($members, 'user_id'), true)) {
                    $errors[] = "Плательщик должен быть участником группы.";
                } elseif ($safeguardedParticipants === []) {
                    $errors[] = "Нужно выбрать хотя бы одного участника.";
                } else {
                    $uniqueParticipants = array_values(array_unique($safeguardedParticipants));
                    $splitAssignments = [];

                    if ($splitMethod === "equal") {
                        $count = count($uniqueParticipants);
                        $base = intdiv($amountCents, $count);
                        $remainder = $amountCents % $count;
                        foreach ($uniqueParticipants as $index => $participantId) {
                            $share = $base + (($index < $remainder) ? 1 : 0);
                            $splitAssignments[$participantId] = $share;
                        }
                    }

                    if ($splitMethod === "exact") {
                        $exactValues = $_POST["exact_amounts"] ?? [];
                        if (!is_array($exactValues) || count($exactValues) !== count($uniqueParticipants)) {
                            $errors[] = "Некорректные точные суммы.";
                        } else {
                            $sum = 0;
                            foreach ($uniqueParticipants as $index => $participantId) {
                                $value = (float) ($exactValues[$index] ?? 0);
                                $splitAssignments[$participantId] = (int) round($value * 100);
                                $sum += $splitAssignments[$participantId];
                            }
                            if ($sum !== $amountCents) {
                                $errors[] = "Сумма точных долей должна равняться общей сумме расхода.";
                            }
                        }
                    }

                    if ($splitMethod === "percent") {
                        $percentValues = $_POST["percent_values"] ?? [];
                        if (!is_array($percentValues) || count($percentValues) !== count($uniqueParticipants)) {
                            $errors[] = "Некорректные проценты.";
                        } else {
                            $totalPercent = 0;
                            foreach ($percentValues as $value) {
                                $totalPercent += (float) $value;
                            }
                            if (abs($totalPercent - 100.0) > 0.0001) {
                                $errors[] = "Сумма процентов должна быть равна 100%.";
                            } else {
                                $remainder = $amountCents;
                                foreach ($uniqueParticipants as $index => $participantId) {
                                    $percent = (float) ($percentValues[$index] ?? 0);
                                    $share = (int) floor(($amountCents * $percent) / 100);
                                    $splitAssignments[$participantId] = $share;
                                    $remainder -= $share;
                                }
                                $remainingParticipants = array_keys($splitAssignments);
                                foreach ($remainingParticipants as $i => $participantId) {
                                    if ($remainder > 0) {
                                        $splitAssignments[$participantId] += 1;
                                        $remainder -= 1;
                                    }
                                }
                            }
                        }
                    }

                    if ($errors === []) {
                        $conn->begin_transaction();
                        try {
                            $insertExpense = $conn->prepare("INSERT INTO expenses (group_id, title, description, paid_by_user_id, created_by_user_id, amount_cents, currency, split_method, spent_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())");
                            $insertExpense->bind_param("issiiiss", $groupId, $title, $description, $payerId, $user["id"], $amountCents, $currency, $splitMethod);
                            $insertExpense->execute();
                            $expenseId = (int) $conn->insert_id;
                            $insertExpense->close();

                            foreach ($uniqueParticipants as $participantId) {
                                $share = (int) $splitAssignments[$participantId];
                                $insertSplit = $conn->prepare("INSERT INTO expense_splits (expense_id, group_id, user_id, share_cents) VALUES (?, ?, ?, ?)");
                                $insertSplit->bind_param("iiii", $expenseId, $groupId, $participantId, $share);
                                $insertSplit->execute();
                                $insertSplit->close();
                            }

                            $conn->commit();
                            $success = "Расход добавлен.";
                        } catch (Throwable $e) {
                            $conn->rollback();
                            $errors[] = "Не удалось добавить расход.";
                        }
                    }
                }
            }
        }
    }
}

$search = trim((string) ($_GET["q"] ?? ""));
$selectedFilterGroup = isset($_GET["group_id"]) ? (int) $_GET["group_id"] : 0;
$sort = $_GET["sort"] ?? "created_at";
$sortDirection = (isset($_GET["direction"]) && $_GET["direction"] === "asc") ? "ASC" : "DESC";

$where = " WHERE e.group_id IN (SELECT group_id FROM group_members WHERE user_id = ?)";
$params = [$user["id"]];
$types = "i";

if ($search !== "") {
    $where .= " AND (e.title LIKE ? OR e.description LIKE ?)";
    $like = "%" . $search . "%";
    $params[] = $like;
    $params[] = $like;
    $types .= "ss";
}
if ($selectedFilterGroup > 0) {
    $where .= " AND e.group_id = ?";
    $params[] = $selectedFilterGroup;
    $types .= "i";
}

$allowedSort = ["created_at" => "e.created_at", "amount_cents" => "e.amount_cents", "title" => "e.title"];
$orderBy = $allowedSort[$sort] ?? "e.created_at";

$expensesQuery = "SELECT e.id, e.title, e.amount_cents, e.currency, e.split_method, u.username AS payer_name, g.name AS group_name, e.created_at FROM expenses e JOIN users u ON u.id = e.paid_by_user_id JOIN bill_groups g ON g.id = e.group_id " . $where . " ORDER BY " . $orderBy . " " . $sortDirection . " LIMIT 20";
$expensesStmt = $conn->prepare($expensesQuery);
$expensesStmt->bind_param($types, ...$params);
$expensesStmt->execute();
$expenses = $expensesStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$expensesStmt->close();
$pageTitle = "Расходы";
?>
<?php require __DIR__ . "/includes/app_head.php"; ?>
<?php require __DIR__ . "/includes/app_header.php"; ?>
<header class="page-heading">
    <div><h1>Расходы</h1><p class="muted">Все расходы ваших групп, с фильтрацией и поиском.</p></div>
    <a class="button" href="#new-expense">Добавить расход</a>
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
        <section class="card" id="new-expense">
            <h2>Новый расход</h2>
            <?php if ($groups === []): ?>
                <p>Сначала создайте группу или вступите в неё.</p>
            <?php else: ?>
                <form method="post" action="expenses.php">
                    <input type="hidden" name="action" value="create_expense">

                    <label for="group_id">Группа</label>
                    <select id="group_id" name="group_id" data-expense-group required>
                        <?php foreach ($groups as $group): ?>
                            <option value="<?= (int) $group["id"] ?>" <?= $selectedGroupId === (int) $group["id"] ? "selected" : "" ?>><?= e($group["name"]) ?></option>
                        <?php endforeach; ?>
                    </select>

                    <label for="title">Название</label>
                    <input type="text" id="title" name="title" maxlength="100" required>

                    <label for="description">Описание</label>
                    <textarea id="description" name="description"></textarea>

                    <label for="amount">Сумма</label>
                    <input type="number" id="amount" name="amount" step="0.01" min="0.01" required>

                    <label for="currency">Валюта</label>
                    <input type="text" id="currency" name="currency" value="RUB" maxlength="3" pattern="[A-Za-z]{3}" required>

                    <label for="payer_id">Кто оплатил</label>
                    <select id="payer_id" name="payer_id" data-expense-payer>
                        <?php foreach ($groups as $group): ?>
                            <?php $members = $conn->query("SELECT user_id, username FROM group_members gm JOIN users u ON u.id = gm.user_id WHERE gm.group_id = " . (int) $group["id"] . " ORDER BY gm.user_id"); ?>
                            <?php while ($member = $members->fetch_assoc()): ?>
                                <option value="<?= (int) $member["user_id"] ?>" data-group-id="<?= (int) $group["id"] ?>" <?= (int) $member["user_id"] === (int) $user["id"] && $selectedGroupId === (int) $group["id"] ? "selected" : "" ?>><?= e($member["username"]) ?></option>
                            <?php endwhile; ?>
                        <?php endforeach; ?>
                    </select>

                    <label for="split_method">Способ деления</label>
                    <select id="split_method" name="split_method">
                        <option value="equal">Равно</option>
                        <option value="exact">Точные суммы</option>
                        <option value="percent">Проценты</option>
                    </select>

                    <fieldset class="checkbox-list" id="participants_section">
                        <legend class="form-hint">Кто участвует в расходе</legend>
                        <?php foreach ($groups as $group): ?>
                            <?php $members = $conn->query("SELECT user_id, username FROM group_members gm JOIN users u ON u.id = gm.user_id WHERE gm.group_id = " . (int) $group["id"] . " ORDER BY gm.user_id"); ?>
                            <?php while ($member = $members->fetch_assoc()): ?>
                                <div class="participant-row" data-participant-group="<?= (int) $group["id"] ?>" data-user-id="<?= (int) $member["user_id"] ?>">
                                    <label class="checkbox-row">
                                    <input type="checkbox" name="participants[]" value="<?= (int) $member["user_id"] ?>" data-expense-participant checked>
                                    <?= e($member["username"]) ?>
                                    </label>
                                    <div class="share-fields" data-share-fields>
                                        <span class="share-field">
                                            <label for="exact-<?= (int) $group["id"] ?>-<?= (int) $member["user_id"] ?>">Точная сумма</label>
                                            <input type="number" id="exact-<?= (int) $group["id"] ?>-<?= (int) $member["user_id"] ?>" data-exact-share min="0" step="0.01" inputmode="decimal">
                                        </span>
                                        <span class="share-field">
                                            <label for="percent-<?= (int) $group["id"] ?>-<?= (int) $member["user_id"] ?>">Процент</label>
                                            <input type="number" id="percent-<?= (int) $group["id"] ?>-<?= (int) $member["user_id"] ?>" data-percent-share min="0" max="100" step="0.01" inputmode="decimal">
                                        </span>
                                    </div>
                                </div>
                            <?php endwhile; ?>
                        <?php endforeach; ?>
                    </fieldset>

                    <p class="form-hint" data-split-preview aria-live="polite">Равные доли будут рассчитаны при сохранении.</p>
                    <button type="submit">Добавить расход</button>
                </form>
            <?php endif; ?>
        </section>

        <section class="card">
            <h2>История расходов</h2>
            <form method="get" action="expenses.php" class="form-grid">
                <label for="q">Поиск</label>
                <input type="text" id="q" name="q" value="<?= e($search) ?>" placeholder="Название или описание">

                <label for="group_filter">Группа</label>
                <select id="group_filter" name="group_id">
                    <option value="0">Все</option>
                    <?php foreach ($groups as $group): ?>
                        <option value="<?= (int) $group["id"] ?>" <?= ($selectedFilterGroup === (int) $group["id"]) ? "selected" : "" ?>><?= e($group["name"]) ?></option>
                    <?php endforeach; ?>
                </select>

                <label for="sort">Сортировка</label>
                <select id="sort" name="sort">
                    <option value="created_at" <?= ($sort === "created_at") ? "selected" : "" ?>>Дата</option>
                    <option value="amount_cents" <?= ($sort === "amount_cents") ? "selected" : "" ?>>Сумма</option>
                    <option value="title" <?= ($sort === "title") ? "selected" : "" ?>>Название</option>
                </select>

                <button type="submit">Фильтровать</button>
            </form>

            <?php if ($expenses === []): ?>
                <p>Нет расходов по выбранным критериям.</p>
            <?php else: ?>
                <div class="table-wrap"><table>
                    <thead>
                        <tr>
                            <th>Название</th>
                            <th>Группа</th>
                            <th>Сумма</th>
                            <th>Плательщик</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($expenses as $expense): ?>
                            <tr>
                                <td><a href="expense_detail.php?id=<?= (int) $expense["id"] ?>"><?= e($expense["title"]) ?></a></td>
                                <td><?= e($expense["group_name"]) ?></td>
                                <td><?= e(format_money((int) $expense["amount_cents"], (string) $expense["currency"])) ?></td>
                                <td><?= e($expense["payer_name"]) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table></div>
            <?php endif; ?>
        </section>
    </div>
<?php require __DIR__ . "/includes/app_footer.php"; ?>
