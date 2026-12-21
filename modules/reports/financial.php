
        <?php

        if (session_status() === PHP_SESSION_NONE) {
        session_start();
        }

        if (empty($_SESSION['user_id'])) {
        header('Location: ../../auth/login.php');
        exit;
        }

        require_once __DIR__ . '/../../config/database.php';

        if (!isset($pdo) || !($pdo instanceof PDO)) {
        http_response_code(500);
        exit('Database connection is not available.');
        }

        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        /*
        |--------------------------------------------------------------------------
        | Helpers
        |--------------------------------------------------------------------------
        */

        function frEscape($value): string
        {
        if (is_array($value) || is_object($value)) {
        $value = '';
        }

        return htmlspecialchars(
        (string)($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
        );
        }

        function frMoney($value): string
        {
        return '$' . number_format((float)$value, 2);
        }

        function frScalar(PDO $pdo, string $sql, array $params = []): float
        {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        $value = $stmt->fetchColumn();

        return $value === false || $value === null
        ? 0.0
        : (float)$value;
        }

        function frRows(PDO $pdo, string $sql, array $params = []): array
        {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
        }

        function frDate(string $date): bool
        {
        $d = DateTime::createFromFormat('!Y-m-d', $date);

        return $d && $d->format('Y-m-d') === $date;
        }

        function frUrl(
        string $section,
        string $period,
        string $from,
        string $to
        ): string {
        return 'financial.php?' . http_build_query([
        'section' => $section,
        'period' => $period,
        'from' => $from,
        'to' => $to
        ]);
        }

        /*
        |--------------------------------------------------------------------------
        | Date Filters
        |--------------------------------------------------------------------------
        */

        $today = date('Y-m-d');

        $period = $_GET['period'] ?? 'monthly';

        $allowedPeriods = [
        'daily',
        'monthly',
        'yearly',
        'custom'
        ];

        if (!in_array($period, $allowedPeriods, true)) {
        $period = 'monthly';
        }

        $from = $_GET['from'] ?? date('Y-m-01');
        $to = $_GET['to'] ?? $today;

        if ($period === 'daily') {
        $from = $today;
        $to = $today;
        } elseif ($period === 'monthly') {
        $from = date('Y-m-01');
        $to = $today;
        } elseif ($period === 'yearly') {
        $from = date('Y-01-01');
        $to = $today;
        }

        if (!frDate($from) || !frDate($to) || $from > $to) {
        $from = date('Y-m-01');
        $to = $today;
        $period = 'monthly';
        }

        $start = $from;
        $end = $to;

        $section = $_GET['section'] ?? 'overview';

        $allowedSections = [
        'overview',
        'profit',
        'income',
        'expenses',
        'cashflow',
        'customers',
        'suppliers'
        ];

        if (!in_array($section, $allowedSections, true)) {
        $section = 'overview';
        }

        $params = [
        ':start' => $start,
        ':end' => $end
        ];

        /*
        |--------------------------------------------------------------------------
        | Sales Revenue
        |--------------------------------------------------------------------------
        | Net revenue = subtotal - discount.
        | Sales tax is excluded from revenue.
        |--------------------------------------------------------------------------
        */

        $totalRevenue = frScalar(
        $pdo,
        "SELECT COALESCE(SUM(subtotal - discount), 0)
        FROM sales_orders
        WHERE sales_status = 'confirmed'
        AND sales_date BETWEEN :start AND :end",
        $params
        );

        $totalSalesTax = frScalar(
        $pdo,
        "SELECT COALESCE(SUM(tax_amount), 0)
        FROM sales_orders
        WHERE sales_status = 'confirmed'
        AND sales_date BETWEEN :start AND :end",
        $params
        );

        $totalOrders = (int)frScalar(
        $pdo,
        "SELECT COUNT(*)
        FROM sales_orders
        WHERE sales_status = 'confirmed'
        AND sales_date BETWEEN :start AND :end",
        $params
        );

        /*
        |--------------------------------------------------------------------------
        | Historical Cost of Goods Sold
        |--------------------------------------------------------------------------
        | Only saved historical unit costs are used.
        | Current product purchase prices are never used as historical costs.
        |--------------------------------------------------------------------------
        */

        /*
        |--------------------------------------------------------------------------
        | Verified Historical COGS and Cost Coverage
        |--------------------------------------------------------------------------
        | New sales use sales_item_cost_allocations.
        | Older sales may use sales_items.unit_cost only when no allocation
        | records exist. Unknown or partially costed lines are not presented
        | as known gross profit.
        |--------------------------------------------------------------------------
        */

        $costCoverageSql = "
            SELECT
                si.id,
                si.sales_id,
                si.quantity,
                si.line_total,
                si.unit_cost,
                so.subtotal,
                so.discount,
                COALESCE(a.allocation_count, 0) AS allocation_count,
                COALESCE(a.verified_quantity, 0) AS verified_quantity,
                COALESCE(a.unknown_quantity, 0) AS unknown_quantity,
                COALESCE(a.verified_cost, 0) AS verified_cost,
                CASE
                    WHEN COALESCE(a.allocation_count, 0) = 0
                         AND si.unit_cost IS NOT NULL
                    THEN 1
                    WHEN COALESCE(a.allocation_count, 0) > 0
                         AND COALESCE(a.verified_quantity, 0) >= si.quantity
                         AND COALESCE(a.unknown_quantity, 0) = 0
                    THEN 1
                    ELSE 0
                END AS is_fully_costed
            FROM sales_items si
            INNER JOIN sales_orders so ON so.id = si.sales_id
            LEFT JOIN (
                SELECT
                    sales_item_id,
                    COUNT(*) AS allocation_count,
                    SUM(CASE WHEN cost_status = 'verified' THEN quantity ELSE 0 END) AS verified_quantity,
                    SUM(CASE WHEN cost_status = 'unknown' THEN quantity ELSE 0 END) AS unknown_quantity,
                    SUM(
                        CASE
                            WHEN cost_status = 'verified'
                            THEN COALESCE(line_cost, quantity * unit_cost, 0)
                            ELSE 0
                        END
                    ) AS verified_cost
                FROM sales_item_cost_allocations
                GROUP BY sales_item_id
            ) a ON a.sales_item_id = si.id
            WHERE so.sales_status = 'confirmed'
              AND so.sales_date BETWEEN :start AND :end
        ";

        $costCoverageRows = frRows(
            $pdo,
            $costCoverageSql,
            $params
        );

        $totalCOGS = 0.0;
        $knownCostRevenue = 0.0;
        $missingCostItems = 0;
        $missingCostQuantity = 0.0;

        foreach ($costCoverageRows as $costRow) {
            $quantity = (float)$costRow['quantity'];
            $verifiedQuantity = (float)$costRow['verified_quantity'];
            $unknownQuantity = (float)$costRow['unknown_quantity'];
            $isFullyCosted = (int)$costRow['is_fully_costed'] === 1;

            if ($isFullyCosted) {
                if ((int)$costRow['allocation_count'] > 0) {
                    $totalCOGS += (float)$costRow['verified_cost'];
                } else {
                    $totalCOGS += $quantity * (float)$costRow['unit_cost'];
                }

                $subtotal = (float)$costRow['subtotal'];
                $discount = (float)$costRow['discount'];
                $discountFactor = $subtotal > 0
                    ? max(0, ($subtotal - $discount) / $subtotal)
                    : 1;

                $knownCostRevenue += (float)$costRow['line_total'] * $discountFactor;
            } else {
                $missingCostItems++;
                $uncoveredQuantity = max(
                    0,
                    $quantity - $verifiedQuantity
                );

                $missingCostQuantity += max(
                    $unknownQuantity,
                    $uncoveredQuantity
                );
            }
        }

        $hasMissingCosts = $missingCostItems > 0;

        $grossProfit = $knownCostRevenue - $totalCOGS;

        /*
        |--------------------------------------------------------------------------
        | Operating Expenses
        |--------------------------------------------------------------------------
        */

        $totalExpenses = frScalar(
        $pdo,
        "SELECT COALESCE(SUM(amount), 0)
        FROM expenses
        WHERE expense_date BETWEEN :start AND :end",
        $params
        );

        $netProfit = $grossProfit - $totalExpenses;

        /*
        |--------------------------------------------------------------------------
        | Sales Payments Collected During Period
        |--------------------------------------------------------------------------
        */

        $salesCollected = frScalar(
        $pdo,
        "SELECT COALESCE(SUM(sp.amount), 0)
        FROM sales_payments sp
        INNER JOIN sales_orders so ON so.id = sp.sales_id
        WHERE so.sales_status = 'confirmed'
        AND sp.payment_date BETWEEN :start AND :end",
        $params
        );

        /*
        |--------------------------------------------------------------------------
        | Expense Payments During Period
        |--------------------------------------------------------------------------
        */

        $expensesPaid = frScalar(
        $pdo,
        "SELECT COALESCE(SUM(ep.amount), 0)
        FROM expense_payments ep
        WHERE ep.payment_date BETWEEN :start AND :end",
        $params
        );

        /*
        |--------------------------------------------------------------------------
        | Supplier Payments During Period
        |--------------------------------------------------------------------------
        */

        $supplierPayments = frScalar(
        $pdo,
        "SELECT COALESCE(SUM(pp.amount), 0)
        FROM purchase_payments pp
        INNER JOIN purchase_orders po ON po.id = pp.purchase_id
        WHERE po.purchase_status = 'received'
        AND pp.payment_date BETWEEN :start AND :end",
        $params
        );

        /*
        |--------------------------------------------------------------------------
        | Net Cash Flow
        |--------------------------------------------------------------------------
        */

        $netCashFlow = $salesCollected - $expensesPaid - $supplierPayments;

        /*
        |--------------------------------------------------------------------------
        | Customer Outstanding As Of Report End Date
        |--------------------------------------------------------------------------
        | Each invoice is calculated separately.
        | Overpayments on one invoice cannot hide another invoice's debt.
        |--------------------------------------------------------------------------
        */

        $customerOutstanding = frScalar(
        $pdo,
        "SELECT COALESCE(SUM(
        GREATEST(
        so.total_amount - COALESCE(pay.paid, 0),
        0
        )
        ), 0)
        FROM sales_orders so
        LEFT JOIN (
        SELECT
        sales_id,
        SUM(amount) AS paid
        FROM sales_payments
        WHERE payment_date <= :end
        GROUP BY sales_id
        ) pay ON pay.sales_id = so.id
        WHERE so.sales_status = 'confirmed'
        AND so.sales_date <= :end",
        [':end' => $end]
        );

        /*
        |--------------------------------------------------------------------------
        | Supplier Outstanding As Of Report End Date
        |--------------------------------------------------------------------------
        */

        $supplierOutstanding = frScalar(
        $pdo,
        "SELECT COALESCE(SUM(
        GREATEST(
        po.total_amount - COALESCE(pay.paid, 0),
        0
        )
        ), 0)
        FROM purchase_orders po
        LEFT JOIN (
        SELECT
        purchase_id,
        SUM(amount) AS paid
        FROM purchase_payments
        WHERE payment_date <= :end
        GROUP BY purchase_id
        ) pay ON pay.purchase_id = po.id
        WHERE po.purchase_status = 'received'
        AND DATE(po.received_at) <= :end",
        [':end' => $end]
        );

        /*
        |--------------------------------------------------------------------------
        | Expense Outstanding As Of Report End Date
        |--------------------------------------------------------------------------
        */

        $expenseOutstanding = frScalar(
        $pdo,
        "SELECT COALESCE(SUM(
        GREATEST(
        e.amount - COALESCE(pay.paid, 0),
        0
        )
        ), 0)
        FROM expenses e
        LEFT JOIN (
        SELECT
        expense_id,
        SUM(amount) AS paid
        FROM expense_payments
        WHERE payment_date <= :end
        GROUP BY expense_id
        ) pay ON pay.expense_id = e.id
        WHERE e.expense_date <= :end",
        [':end' => $end]
        );

        /*
        |--------------------------------------------------------------------------
        | Income Records
        |--------------------------------------------------------------------------
        */

        $incomeRows = frRows(
        $pdo,
        "SELECT
        so.sales_number,
        so.invoice_number,
        so.sales_date,
        c.full_name AS customer_name,
        so.subtotal,
        so.discount,
        so.tax_amount,
        so.total_amount
        FROM sales_orders so
        LEFT JOIN customers c ON c.id = so.customer_id
        WHERE so.sales_status = 'confirmed'
        AND so.sales_date BETWEEN :start AND :end
        ORDER BY so.sales_date DESC, so.id DESC
        LIMIT 100",
        $params
        );

        /*
        |--------------------------------------------------------------------------
        | Expense Records
        |--------------------------------------------------------------------------
        | Paid column is cumulative up to the report end date.
        |--------------------------------------------------------------------------
        */

        $expenseRows = frRows(
        $pdo,
        "SELECT
        e.expense_number,
        e.expense_title,
        e.expense_date,
        e.vendor_name,
        ec.category_name,
        e.amount,
        COALESCE(pay.paid, 0) AS paid
        FROM expenses e
        LEFT JOIN expense_categories ec ON ec.id = e.category_id
        LEFT JOIN (
        SELECT
        expense_id,
        SUM(amount) AS paid
        FROM expense_payments
        WHERE payment_date <= :end
        GROUP BY expense_id
        ) pay ON pay.expense_id = e.id
        WHERE e.expense_date BETWEEN :start AND :end
        ORDER BY e.expense_date DESC, e.id DESC
        LIMIT 100",
        [':start' => $start, ':end' => $end]
        );

        /*
        |--------------------------------------------------------------------------
        | Expense Categories
        |--------------------------------------------------------------------------
        */

        $categoryRows = frRows(
        $pdo,
        "SELECT
        ec.category_name,
        COALESCE(SUM(e.amount), 0) AS total
        FROM expense_categories ec
        LEFT JOIN expenses e
        ON e.category_id = ec.id
        AND e.expense_date BETWEEN :start AND :end
        GROUP BY ec.id, ec.category_name
        ORDER BY total DESC",
        $params
        );

        /*
        |--------------------------------------------------------------------------
        | Customer Balances
        |--------------------------------------------------------------------------
        */

        $customerRows = frRows(
        $pdo,
        "SELECT
        c.full_name,
        c.phone,
        COALESCE(SUM(so.total_amount), 0) AS total_sales,
        COALESCE(SUM(
        LEAST(
        so.total_amount,
        COALESCE(pay.paid, 0)
        )
        ), 0) AS total_paid,
        COALESCE(SUM(
        GREATEST(
        so.total_amount - COALESCE(pay.paid, 0),
        0
        )
        ), 0) AS outstanding
        FROM customers c
        INNER JOIN sales_orders so
        ON so.customer_id = c.id
        AND so.sales_status = 'confirmed'
        AND so.sales_date <= :end
        LEFT JOIN (
        SELECT
        sales_id,
        SUM(amount) AS paid
        FROM sales_payments
        WHERE payment_date <= :end
        GROUP BY sales_id
        ) pay ON pay.sales_id = so.id
        GROUP BY c.id, c.full_name, c.phone
        HAVING outstanding > 0
        ORDER BY outstanding DESC",
        [':end' => $end]
        );

        /*
        |--------------------------------------------------------------------------
        | Supplier Balances
        |--------------------------------------------------------------------------
        */

        $supplierRows = frRows(
        $pdo,
        "SELECT
        s.company_name,
        s.contact_person,
        s.phone,
        COALESCE(SUM(po.total_amount), 0) AS total_purchases,
        COALESCE(SUM(
        LEAST(
        po.total_amount,
        COALESCE(pay.paid, 0)
        )
        ), 0) AS total_paid,
        COALESCE(SUM(
        GREATEST(
        po.total_amount - COALESCE(pay.paid, 0),
        0
        )
        ), 0) AS outstanding
        FROM suppliers s
        INNER JOIN purchase_orders po
        ON po.supplier_id = s.id
        AND po.purchase_status = 'received'
        AND DATE(po.received_at) <= :end
        LEFT JOIN (
        SELECT
        purchase_id,
        SUM(amount) AS paid
        FROM purchase_payments
        WHERE payment_date <= :end
        GROUP BY purchase_id
        ) pay ON pay.purchase_id = po.id
        GROUP BY
        s.id,
        s.company_name,
        s.contact_person,
        s.phone
        HAVING outstanding > 0
        ORDER BY outstanding DESC",
        [':end' => $end]
        );

        /*
        |--------------------------------------------------------------------------
        | Report Navigation
        |--------------------------------------------------------------------------
        */

        $tabs = [
        'overview' => 'Overview',
        'profit' => 'Profit & Loss',
        'income' => 'Income',
        'expenses' => 'Expenses',
        'cashflow' => 'Cash Flow',
        'customers' => 'Customers',
        'suppliers' => 'Suppliers'
        ];

        ?>
        <!DOCTYPE html>
        <html lang="en">

        <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">

        <title>Financial Reports | SolarFlow</title>

        <style>
        * {
        box-sizing: border-box;
        }

        body {
        margin: 0;
        padding: 25px;
        background: #f4f6fa;
        color: #1e293b;
        font-family: Arial, sans-serif;
        }

        .container {
        max-width: 1450px;
        margin: auto;
        }

        .header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 15px;
        margin-bottom: 25px;
        }

        .header h1 {
        margin: 0 0 7px;
        font-size: 27px;
        }

        .muted {
        color: #64748b;
        font-size: 13px;
        }

        .btn {
        display: inline-block;
        padding: 10px 15px;
        background: #2563eb;
        color: white;
        text-decoration: none;
        border: 0;
        border-radius: 7px;
        cursor: pointer;
        font-size: 13px;
        }

        .btn.secondary {
        background: #475569;
        }

        .filters {
        background: white;
        padding: 18px;
        border-radius: 12px;
        margin-bottom: 22px;
        display: flex;
        flex-wrap: wrap;
        align-items: end;
        gap: 13px;
        box-shadow: 0 2px 8px #00000008;
        }

        .filters label {
        display: block;
        font-size: 12px;
        color: #64748b;
        margin-bottom: 6px;
        }

        .filters input,
        .filters select {
        padding: 10px;
        border: 1px solid #dbe2ea;
        border-radius: 7px;
        }

        .cards {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(210px, 1fr));
        gap: 16px;
        margin-bottom: 22px;
        }

        .card {
        background: white;
        padding: 20px;
        border-radius: 12px;
        box-shadow: 0 2px 8px #00000008;
        }

        .card .label {
        color: #64748b;
        font-size: 13px;
        margin-bottom: 12px;
        }

        .card .value {
        font-size: 24px;
        font-weight: bold;
        overflow-wrap: anywhere;
        }

        .green { color: #15803d; }
        .red { color: #dc2626; }
        .blue { color: #2563eb; }
        .orange { color: #c2410c; }

        .tabs {
        display: flex;
        flex-wrap: wrap;
        gap: 8px;
        margin-bottom: 20px;
        }

        .tabs a {
        background: white;
        padding: 11px 15px;
        border-radius: 7px;
        text-decoration: none;
        color: #475569;
        font-size: 13px;
        border: 1px solid #e2e8f0;
        }

        .tabs a.active {
        background: #1d4ed8;
        color: white;
        border-color: #1d4ed8;
        }

        .panel {
        background: white;
        border-radius: 12px;
        padding: 20px;
        margin-bottom: 22px;
        box-shadow: 0 2px 8px #00000008;
        overflow-x: auto;
        }

        .panel h2 {
        margin-top: 0;
        font-size: 18px;
        }

        table {
        width: 100%;
        border-collapse: collapse;
        min-width: 650px;
        }

        th, td {
        text-align: left;
        padding: 13px 11px;
        border-bottom: 1px solid #edf0f4;
        font-size: 13px;
        }

        th {
        background: #f8fafc;
        color: #475569;
        }

        td {
        color: #334155;
        }

        .notice {
        padding: 14px;
        background: #fff7ed;
        color: #9a3412;
        border: 1px solid #fed7aa;
        border-radius: 8px;
        font-size: 13px;
        line-height: 1.6;
        margin-bottom: 20px;
        }

        .notice.success {
        background: #f0fdf4;
        color: #166534;
        border-color: #bbf7d0;
        }

        .empty {
        color: #64748b;
        text-align: center;
        padding: 25px;
        }

        .footer {
        margin-top: 25px;
        color: #64748b;
        font-size: 12px;
        text-align: center;
        }

        @media print {
        body {
        background: white;
        padding: 0;
        }

        .filters,
        .tabs,
        .no-print,
        .footer {
        display: none !important;
        }

        .card,
        .panel {
        box-shadow: none;
        border: 1px solid #ddd;
        }
        }

        @media(max-width:600px) {
        body {
        padding: 12px;
        }

        .header h1 {
        font-size: 23px;
        }

        .card .value {
        font-size: 21px;
        }
        }
        </style>

        </head>

        <body>

        <div class="container">

        <div class="header">

        <div>
        <h1>Financial Reports</h1>

        <div class="muted">
        SolarFlow Financial Management |
        <?= frEscape($start) ?> to <?= frEscape($end) ?>
        </div>
        </div>

        <div class="no-print">
        <a href="../../index.php" class="btn secondary">
        ← Dashboard
        </a>

        <button onclick="window.print()" class="btn">
        Print Report
        </button>
        </div>

        </div>

        <?php if ($hasMissingCosts): ?>

        <div class="notice">

        <strong>Historical Cost Warning:</strong>

        <?= number_format($missingCostItems) ?>
        confirmed sales item(s), representing
        <?= number_format($missingCostQuantity, 2) ?>
        product unit(s), do not have a saved historical unit cost.

        Sales lines without complete verified historical costs are
        excluded from Known-Cost Revenue and Known Gross Profit.

        The report does not treat revenue with missing costs as profit.
        Verify historical costs before relying on a complete profit figure.

        </div>

        <?php else: ?>

        <div class="notice success">

        <strong>Historical Costing:</strong>

        All confirmed sales items in this reporting period have
        complete verified historical costs.

        COGS uses saved allocation costs or legacy unit costs where available.

        </div>

        <?php endif; ?>

        <div class="notice">

        <strong>Accounting Note:</strong>

        COGS uses the historical cost saved at the time of sale.
        Sales tax is excluded from net sales revenue.

        Net profit is an operational estimate based on recorded
        sales costs and expenses. It is not an audited financial statement.

        Outstanding balances are calculated as of
        <?= frEscape($end) ?>.

        Cash flow includes recorded customer collections,
        expense payments and supplier payments during the selected period.

        </div>

        <form method="GET" class="filters no-print">

        <div>
        <label>Report Period</label>

        <select name="period" onchange="this.form.submit()">

        <option value="daily" <?= $period === 'daily' ? 'selected' : '' ?>>
        Today
        </option>

        <option value="monthly" <?= $period === 'monthly' ? 'selected' : '' ?>>
        This Month
        </option>

        <option value="yearly" <?= $period === 'yearly' ? 'selected' : '' ?>>
        This Year
        </option>

        <option value="custom" <?= $period === 'custom' ? 'selected' : '' ?>>
        Custom Range
        </option>

        </select>
        </div>

        <div>
        <label>From Date</label>
        <input
        type="date"
        name="from"
        value="<?= frEscape($start) ?>"
        >
        </div>

        <div>
        <label>To Date</label>
        <input
        type="date"
        name="to"
        value="<?= frEscape($end) ?>"
        >
        </div>

        <input
        type="hidden"
        name="section"
        value="<?= frEscape($section) ?>"
        >

        <button type="submit" class="btn">
        Apply Filter
        </button>

        </form>

        <div class="tabs no-print">

        <?php foreach ($tabs as $key => $label): ?>

        <a
        href="<?= frEscape(frUrl($key, $period, $start, $end)) ?>"
        class="<?= $section === $key ? 'active' : '' ?>"
        >
        <?= frEscape($label) ?>
        </a>

        <?php endforeach; ?>

        </div>

        <?php if ($section === 'overview'): ?>

        <div class="cards">

        <div class="card">
        <div class="label">Net Sales Revenue</div>
        <div class="value blue"><?= frMoney($totalRevenue) ?></div>
        </div>

        <div class="card">
        <div class="label">Sales Orders</div>
        <div class="value"><?= number_format($totalOrders) ?></div>
        </div>

        <div class="card">
        <div class="label">Recorded Historical COGS</div>
        <div class="value orange"><?= frMoney($totalCOGS) ?></div>
        </div>

        <div class="card">
        <div class="label">Gross Profit (Known Costs)</div>
        <div class="value <?= $grossProfit >= 0 ? 'green' : 'red' ?>">
        <?= frMoney($grossProfit) ?>
        </div>
        </div>

        <div class="card">
        <div class="label">Operating Expenses</div>
        <div class="value red"><?= frMoney($totalExpenses) ?></div>
        </div>

        <div class="card">
        <div class="label">Estimated Net Profit (Known Costs)</div>
        <div class="value <?= $netProfit >= 0 ? 'green' : 'red' ?>">
        <?= frMoney($netProfit) ?>
        </div>
        </div>

        <div class="card">
        <div class="label">Sales Payments Collected</div>
        <div class="value green"><?= frMoney($salesCollected) ?></div>
        </div>

        <div class="card">
        <div class="label">Net Cash Flow</div>
        <div class="value <?= $netCashFlow >= 0 ? 'green' : 'red' ?>">
        <?= frMoney($netCashFlow) ?>
        </div>
        </div>

        </div>

        <div class="cards">

        <div class="card">
        <div class="label">Customer Outstanding (As Of Report Date)</div>
        <div class="value orange"><?= frMoney($customerOutstanding) ?></div>
        </div>

        <div class="card">
        <div class="label">Supplier Outstanding (As Of Report Date)</div>
        <div class="value red"><?= frMoney($supplierOutstanding) ?></div>
        </div>

        <div class="card">
        <div class="label">Expense Outstanding (As Of Report Date)</div>
        <div class="value orange"><?= frMoney($expenseOutstanding) ?></div>
        </div>

        <div class="card">
        <div class="label">Sales Tax Recorded</div>
        <div class="value"><?= frMoney($totalSalesTax) ?></div>
        </div>

        </div>

        <div class="panel">

        <h2>Financial Summary</h2>

        <table>
        <tr>
        <th>Description</th>
        <th>Amount</th>
        </tr>

        <tr>
        <td>Net Sales Revenue</td>
        <td><?= frMoney($totalRevenue) ?></td>
        </tr>

        <tr>
        <td>Recorded Historical COGS</td>
        <td><?= frMoney($totalCOGS) ?></td>
        </tr>

        <tr>
        <td>Gross Profit (Known Costs)</td>
        <td><?= frMoney($grossProfit) ?></td>
        </tr>

        <tr>
        <td>Operating Expenses</td>
        <td><?= frMoney($totalExpenses) ?></td>
        </tr>

        <tr>
        <th>Estimated Net Profit (Known Costs)</th>
        <th><?= frMoney($netProfit) ?></th>
        </tr>
        </table>

        </div>

        <?php elseif ($section === 'profit'): ?>

        <div class="panel">

        <h2>Profit & Loss Statement</h2>

        <table>
        <tr>
        <th>Description</th>
        <th>Amount</th>
        </tr>

        <tr>
        <td>Net Sales Revenue (excluding sales tax)</td>
        <td><?= frMoney($totalRevenue) ?></td>
        </tr>

        <tr>
        <td>Recorded Historical COGS</td>
        <td><?= frMoney($totalCOGS) ?></td>
        </tr>

        <tr>
        <th>Gross Profit (Known Costs)</th>
        <th><?= frMoney($grossProfit) ?></th>
        </tr>

        <tr>
        <td>Operating Expenses</td>
        <td><?= frMoney($totalExpenses) ?></td>
        </tr>

        <tr>
        <th>Estimated Net Profit (Known Costs)</th>
        <th class="<?= $netProfit >= 0 ? 'green' : 'red' ?>">
        <?= frMoney($netProfit) ?>
        </th>
        </tr>
        </table>

        </div>

        <?php elseif ($section === 'income'): ?>

        <div class="panel">

        <h2>Sales Income Report</h2>

        <table>
        <tr>
        <th>Sales Number</th>
        <th>Invoice</th>
        <th>Customer</th>
        <th>Date</th>
        <th>Subtotal</th>
        <th>Discount</th>
        <th>Tax</th>
        <th>Total</th>
        </tr>

        <?php foreach ($incomeRows as $row): ?>

        <tr>
        <td><?= frEscape($row['sales_number']) ?></td>
        <td><?= frEscape($row['invoice_number']) ?></td>
        <td><?= frEscape($row['customer_name'] ?? 'N/A') ?></td>
        <td><?= frEscape($row['sales_date']) ?></td>
        <td><?= frMoney($row['subtotal']) ?></td>
        <td><?= frMoney($row['discount']) ?></td>
        <td><?= frMoney($row['tax_amount']) ?></td>
        <td><?= frMoney($row['total_amount']) ?></td>
        </tr>

        <?php endforeach; ?>

        <?php if (!$incomeRows): ?>
        <tr>
        <td colspan="8" class="empty">
        No sales records found.
        </td>
        </tr>
        <?php endif; ?>

        </table>

        </div>

        <?php elseif ($section === 'expenses'): ?>

        <div class="cards">

        <div class="card">
        <div class="label">Total Expenses During Period</div>
        <div class="value red"><?= frMoney($totalExpenses) ?></div>
        </div>

        <div class="card">
        <div class="label">Payments Made During Period</div>
        <div class="value green"><?= frMoney($expensesPaid) ?></div>
        </div>

        </div>

        <div class="panel">

        <h2>Expense Records</h2>

        <table>
        <tr>
        <th>Expense Number</th>
        <th>Title</th>
        <th>Category</th>
        <th>Vendor</th>
        <th>Date</th>
        <th>Total</th>
        <th>Paid As Of Report Date</th>
        <th>Due As Of Report Date</th>
        </tr>

        <?php foreach ($expenseRows as $row): ?>

        <?php
        $expenseDue = max(
        0,
        (float)$row['amount'] - (float)$row['paid']
        );
        ?>

        <tr>
        <td><?= frEscape($row['expense_number']) ?></td>
        <td><?= frEscape($row['expense_title']) ?></td>
        <td><?= frEscape($row['category_name'] ?? 'N/A') ?></td>
        <td><?= frEscape($row['vendor_name'] ?? 'N/A') ?></td>
        <td><?= frEscape($row['expense_date']) ?></td>
        <td><?= frMoney($row['amount']) ?></td>
        <td><?= frMoney($row['paid']) ?></td>
        <td><?= frMoney($expenseDue) ?></td>
        </tr>

        <?php endforeach; ?>

        <?php if (!$expenseRows): ?>
        <tr>
        <td colspan="8" class="empty">
        No expense records found.
        </td>
        </tr>
        <?php endif; ?>

        </table>

        </div>

        <div class="panel">

        <h2>Expenses by Category</h2>

        <table>
        <tr>
        <th>Category</th>
        <th>Total Expenses</th>
        </tr>

        <?php foreach ($categoryRows as $row): ?>

        <tr>
        <td><?= frEscape($row['category_name']) ?></td>
        <td><?= frMoney($row['total']) ?></td>
        </tr>

        <?php endforeach; ?>

        </table>

        </div>

        <?php elseif ($section === 'cashflow'): ?>

        <div class="cards">

        <div class="card">
        <div class="label">Customer Payments Received</div>
        <div class="value green"><?= frMoney($salesCollected) ?></div>
        </div>

        <div class="card">
        <div class="label">Expense Payments</div>
        <div class="value red"><?= frMoney($expensesPaid) ?></div>
        </div>

        <div class="card">
        <div class="label">Supplier Payments</div>
        <div class="value red"><?= frMoney($supplierPayments) ?></div>
        </div>

        <div class="card">
        <div class="label">Net Cash Flow</div>
        <div class="value <?= $netCashFlow >= 0 ? 'green' : 'red' ?>">
        <?= frMoney($netCashFlow) ?>
        </div>
        </div>

        </div>

        <div class="panel">

        <h2>Cash Flow Summary</h2>

        <table>
        <tr>
        <th>Transaction</th>
        <th>Amount</th>
        </tr>

        <tr>
        <td>Cash Received from Customers</td>
        <td class="green"><?= frMoney($salesCollected) ?></td>
        </tr>

        <tr>
        <td>Cash Paid for Expenses</td>
        <td class="red"><?= frMoney($expensesPaid) ?></td>
        </tr>

        <tr>
        <td>Cash Paid to Suppliers</td>
        <td class="red"><?= frMoney($supplierPayments) ?></td>
        </tr>

        <tr>
        <th>Net Cash Flow</th>
        <th><?= frMoney($netCashFlow) ?></th>
        </tr>
        </table>

        </div>

        <?php elseif ($section === 'customers'): ?>

        <div class="panel">

        <h2>Customer Outstanding Balances</h2>

        <table>
        <tr>
        <th>Customer</th>
        <th>Phone</th>
        <th>Total Sales</th>
        <th>Paid</th>
        <th>Outstanding</th>
        </tr>

        <?php foreach ($customerRows as $row): ?>

        <tr>
        <td><?= frEscape($row['full_name']) ?></td>
        <td><?= frEscape($row['phone']) ?></td>
        <td><?= frMoney($row['total_sales']) ?></td>
        <td><?= frMoney($row['total_paid']) ?></td>
        <td class="red"><?= frMoney($row['outstanding']) ?></td>
        </tr>

        <?php endforeach; ?>

        <?php if (!$customerRows): ?>
        <tr>
        <td colspan="5" class="empty">
        No outstanding customer balances.
        </td>
        </tr>
        <?php endif; ?>

        </table>

        </div>

        <?php elseif ($section === 'suppliers'): ?>

        <div class="panel">

        <h2>Supplier Outstanding Balances</h2>

        <table>
        <tr>
        <th>Supplier</th>
        <th>Contact Person</th>
        <th>Phone</th>
        <th>Total Purchases</th>
        <th>Paid</th>
        <th>Outstanding</th>
        </tr>

        <?php foreach ($supplierRows as $row): ?>

        <tr>
        <td><?= frEscape($row['company_name']) ?></td>
        <td><?= frEscape($row['contact_person'] ?? 'N/A') ?></td>
        <td><?= frEscape($row['phone']) ?></td>
        <td><?= frMoney($row['total_purchases']) ?></td>
        <td><?= frMoney($row['total_paid']) ?></td>
        <td class="red"><?= frMoney($row['outstanding']) ?></td>
        </tr>

        <?php endforeach; ?>

        <?php if (!$supplierRows): ?>
        <tr>
        <td colspan="6" class="empty">
        No outstanding supplier balances.
        </td>
        </tr>
        <?php endif; ?>

        </table>

        </div>

        <?php endif; ?>

        <div class="footer">

        SolarFlow Management System | Financial Reports

        <br>

        Generated on <?= frEscape(date('Y-m-d H:i:s')) ?>

        </div>

        </div>

        </body>
        </html>
