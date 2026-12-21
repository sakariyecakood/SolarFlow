
<?php

require_once __DIR__ . "/common.php";

/*
|--------------------------------------------------------------------------
| Helpers
|--------------------------------------------------------------------------
*/

if (!function_exists("balanceEscape")) {
    function balanceEscape($value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, "UTF-8");
    }
}

/*
|--------------------------------------------------------------------------
| Search
|--------------------------------------------------------------------------
*/

$search = trim((string) ($_GET["search"] ?? ""));

$where = "";
$params = [];

if ($search !== "") {
    $where = "
        WHERE (
            s.company_name LIKE :search
            OR s.supplier_code LIKE :search
            OR s.contact_person LIKE :search
            OR s.phone LIKE :search
        )
    ";

    $params["search"] = "%" . $search . "%";
}

/*
|--------------------------------------------------------------------------
| Supplier Balance Summary
|--------------------------------------------------------------------------
| Draft and cancelled purchases are excluded.
| Only received purchases contribute to supplier balances.
*/

$summarySql = "
    SELECT
        s.id,
        s.supplier_code,
        s.company_name,
        s.contact_person,
        s.phone,
        s.supplier_status,

        COUNT(po.id) AS purchase_count,

        COALESCE(SUM(po.total_amount), 0) AS total_purchases,

        COALESCE(SUM(po.amount_paid), 0) AS total_paid,

        COALESCE(
            SUM(po.total_amount - po.amount_paid),
            0
        ) AS outstanding_balance

    FROM suppliers s

    LEFT JOIN purchase_orders po
        ON po.supplier_id = s.id
        AND po.purchase_status = 'received'

    $where

    GROUP BY
        s.id,
        s.supplier_code,
        s.company_name,
        s.contact_person,
        s.phone,
        s.supplier_status

    ORDER BY outstanding_balance DESC, s.company_name ASC
";

$summaryStmt = $pdo->prepare($summarySql);
$summaryStmt->execute($params);

$suppliers = $summaryStmt->fetchAll(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| Overall Financial Summary
|--------------------------------------------------------------------------
*/

$overallStmt = $pdo->query("
    SELECT
        COUNT(*) AS purchase_count,

        COALESCE(SUM(total_amount), 0) AS total_purchases,

        COALESCE(SUM(amount_paid), 0) AS total_paid,

        COALESCE(
            SUM(total_amount - amount_paid),
            0
        ) AS outstanding_balance

    FROM purchase_orders

    WHERE purchase_status = 'received'
");

$overall = $overallStmt->fetch(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| Outstanding Purchase Details
|--------------------------------------------------------------------------
*/

$detailSql = "
    SELECT
        po.id,
        po.purchase_number,
        po.purchase_date,
        po.total_amount,
        po.amount_paid,
        po.payment_status,
        s.company_name

    FROM purchase_orders po

    INNER JOIN suppliers s
        ON s.id = po.supplier_id

    WHERE po.purchase_status = 'received'
    AND po.total_amount > po.amount_paid
";

$detailParams = [];

if ($search !== "") {
    $detailSql .= "
        AND (
            s.company_name LIKE :search
            OR s.supplier_code LIKE :search
            OR po.purchase_number LIKE :search
        )
    ";

    $detailParams["search"] = "%" . $search . "%";
}

$detailSql .= "
    ORDER BY po.purchase_date DESC, po.id DESC
";

$detailStmt = $pdo->prepare($detailSql);
$detailStmt->execute($detailParams);

$outstandingPurchases = $detailStmt->fetchAll(PDO::FETCH_ASSOC);

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Supplier Balances | SolarFlow</title>

<style>
* {
    box-sizing: border-box;
}

body {
    margin: 0;
    padding: 25px;
    background: #f4f6f9;
    color: #243044;
    font-family: Arial, sans-serif;
}

.container {
    max-width: 1250px;
    margin: auto;
}

.header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    flex-wrap: wrap;
    margin-bottom: 22px;
}

h1 {
    margin: 0 0 7px;
    font-size: 27px;
}

h2 {
    margin: 0;
    font-size: 19px;
}

.subtitle {
    margin: 0;
    color: #718096;
}

.button {
    display: inline-block;
    padding: 11px 16px;
    background: #176b45;
    color: white;
    border-radius: 7px;
    text-decoration: none;
    font-weight: bold;
    border: none;
    cursor: pointer;
}

.button.secondary {
    background: #526174;
}

.summary {
    display: grid;
    grid-template-columns: repeat(
        auto-fit,
        minmax(210px, 1fr)
    );
    gap: 16px;
    margin-bottom: 24px;
}

.card {
    background: white;
    padding: 20px;
    border-radius: 10px;
    box-shadow: 0 2px 8px rgba(0,0,0,.04);
}

.card-label {
    color: #718096;
    font-size: 14px;
    margin-bottom: 10px;
}

.card-value {
    font-size: 25px;
    font-weight: bold;
}

.green {
    color: #176b45;
}

.orange {
    color: #c17b19;
}

.section {
    margin-top: 25px;
}

.section-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 14px;
    gap: 12px;
    flex-wrap: wrap;
}

.filters {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
    background: white;
    padding: 16px;
    border-radius: 9px;
    margin-bottom: 18px;
}

input {
    min-width: 230px;
    padding: 11px;
    border: 1px solid #d8dee8;
    border-radius: 6px;
}

.table-wrap {
    overflow-x: auto;
    background: white;
    border-radius: 9px;
}

table {
    width: 100%;
    border-collapse: collapse;
    min-width: 850px;
}

th,
td {
    padding: 14px;
    text-align: left;
    border-bottom: 1px solid #edf0f4;
    font-size: 14px;
}

th {
    background: #f8fafc;
    color: #596579;
    white-space: nowrap;
}

.amount {
    font-weight: bold;
    white-space: nowrap;
}

.status {
    display: inline-block;
    padding: 5px 9px;
    border-radius: 20px;
    font-size: 12px;
    text-transform: capitalize;
}

.status.partial {
    background: #fff2d9;
    color: #946000;
}

.status.unpaid {
    background: #fdeaea;
    color: #a12626;
}

.status.paid {
    background: #e5f6ec;
    color: #176b45;
}

.empty {
    padding: 28px;
    text-align: center;
    color: #718096;
}

.supplier-name {
    font-weight: bold;
    color: #243044;
}

.small-text {
    display: block;
    color: #718096;
    font-size: 12px;
    margin-top: 5px;
}

@media (max-width: 600px) {
    body {
        padding: 14px;
    }

    h1 {
        font-size: 22px;
    }

    input {
        width: 100%;
        min-width: 0;
    }
}

@media print {
    body {
        padding: 0;
        background: white;
    }

    .filters,
    .header .button {
        display: none;
    }

    .card,
    .table-wrap {
        box-shadow: none;
        border: 1px solid #ddd;
    }
}
</style>

</head>

<body>

<div class="container">

<div class="header">

    <div>
        <h1>Supplier Balances</h1>

        <p class="subtitle">
            Monitor supplier purchases, payments and outstanding balances.
        </p>
    </div>

    <div>

        <button
            type="button"
            class="button"
            onclick="window.print()"
        >
            Print Report
        </button>

        <a
            href="../purchases/payments/index.php"
            class="button secondary"
        >
            Payments
        </a>

    </div>

</div>

<div class="summary">

    <div class="card">

        <div class="card-label">
            Received Purchases
        </div>

        <div class="card-value">
            <?= number_format((int) $overall["purchase_count"]) ?>
        </div>

    </div>

    <div class="card">

        <div class="card-label">
            Total Purchases
        </div>

        <div class="card-value">
            $<?= number_format((float) $overall["total_purchases"], 2) ?>
        </div>

    </div>

    <div class="card">

        <div class="card-label">
            Total Paid
        </div>

        <div class="card-value green">
            $<?= number_format((float) $overall["total_paid"], 2) ?>
        </div>

    </div>

    <div class="card">

        <div class="card-label">
            Outstanding Balance
        </div>

        <div class="card-value orange">
            $<?= number_format((float) $overall["outstanding_balance"], 2) ?>
        </div>

    </div>

</div>

<form method="GET" class="filters">

    <input
        type="text"
        name="search"
        placeholder="Search supplier or supplier code..."
        value="<?= balanceEscape($search) ?>"
    >

    <button type="submit" class="button">
        Search
    </button>

    <a href="balances.php" class="button secondary">
        Reset
    </a>

</form>

<div class="section">

    <div class="section-header">
        <h2>Supplier Account Summary</h2>
    </div>

    <div class="table-wrap">

        <table>

            <thead>
                <tr>
                    <th>Supplier</th>
                    <th>Contact</th>
                    <th>Purchases</th>
                    <th>Total Purchased</th>
                    <th>Total Paid</th>
                    <th>Outstanding</th>
                </tr>
            </thead>

            <tbody>

            <?php if (!$suppliers): ?>

                <tr>
                    <td colspan="6" class="empty">
                        No suppliers found.
                    </td>
                </tr>

            <?php else: ?>

                <?php foreach ($suppliers as $supplier): ?>

                    <tr>

                        <td>
                            <span class="supplier-name">
                                <?= balanceEscape($supplier["company_name"]) ?>
                            </span>

                            <span class="small-text">
                                <?= balanceEscape($supplier["supplier_code"]) ?>
                            </span>
                        </td>

                        <td>
                            <?= balanceEscape(
                                $supplier["contact_person"] ?: "-"
                            ) ?>

                            <span class="small-text">
                                <?= balanceEscape($supplier["phone"]) ?>
                            </span>
                        </td>

                        <td>
                            <?= number_format(
                                (int) $supplier["purchase_count"]
                            ) ?>
                        </td>

                        <td class="amount">
                            $<?= number_format(
                                (float) $supplier["total_purchases"],
                                2
                            ) ?>
                        </td>

                        <td class="amount green">
                            $<?= number_format(
                                (float) $supplier["total_paid"],
                                2
                            ) ?>
                        </td>

                        <td class="amount orange">
                            $<?= number_format(
                                (float) $supplier["outstanding_balance"],
                                2
                            ) ?>
                        </td>

                    </tr>

                <?php endforeach; ?>

            <?php endif; ?>

            </tbody>

        </table>

    </div>

</div>

<div class="section">

    <div class="section-header">
        <h2>Outstanding Purchase Details</h2>
    </div>

    <div class="table-wrap">

        <table>

            <thead>
                <tr>
                    <th>Purchase Number</th>
                    <th>Supplier</th>
                    <th>Purchase Date</th>
                    <th>Purchase Total</th>
                    <th>Amount Paid</th>
                    <th>Balance Due</th>
                    <th>Status</th>
                </tr>
            </thead>

            <tbody>

            <?php if (!$outstandingPurchases): ?>

                <tr>
                    <td colspan="7" class="empty">
                        No outstanding purchase balances found.
                    </td>
                </tr>

            <?php else: ?>

                <?php foreach ($outstandingPurchases as $purchase): ?>

                    <?php
                    $balance = max(
                        0,
                        (float) $purchase["total_amount"] -
                        (float) $purchase["amount_paid"]
                    );
                    ?>

                    <tr>

                        <td>
                            <strong>
                                <?= balanceEscape($purchase["purchase_number"]) ?>
                            </strong>
                        </td>

                        <td>
                            <?= balanceEscape($purchase["company_name"]) ?>
                        </td>

                        <td>
                            <?= balanceEscape($purchase["purchase_date"]) ?>
                        </td>

                        <td class="amount">
                            $<?= number_format(
                                (float) $purchase["total_amount"],
                                2
                            ) ?>
                        </td>

                        <td class="amount green">
                            $<?= number_format(
                                (float) $purchase["amount_paid"],
                                2
                            ) ?>
                        </td>

                        <td class="amount orange">
                            $<?= number_format($balance, 2) ?>
                        </td>

                        <td>
                            <span class="status <?= balanceEscape($purchase["payment_status"]) ?>">
                                <?= balanceEscape($purchase["payment_status"]) ?>
                            </span>
                        </td>

                    </tr>

                <?php endforeach; ?>

            <?php endif; ?>

            </tbody>

        </table>

    </div>

</div>

</div>

</body>
</html>
