<?php
declare(strict_types=1);
header('Content-Type: text/html; charset=UTF-8');
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION['logout_csrf_token'])) {
    $_SESSION['logout_csrf_token'] = bin2hex(random_bytes(32));
}

/*
|--------------------------------------------------------------------------
| SOLARFLOW - MAIN DASHBOARD
|--------------------------------------------------------------------------
| File: index.php
| Inventory valuation:
| - Verified costs remain separate.
| - Estimated costs are never treated as verified.
| - Sales costing reads sales_item_cost_allocations.
|--------------------------------------------------------------------------
*/

if (empty($_SESSION['user_id'])) {
    header('Location: auth/login.php');
    exit;
}

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/permissions.php';

if (!isset($pdo) || !$pdo instanceof PDO) {
    exit('Database connection is not available.');
}

if (!function_exists('sf_can') || !function_exists('sf_current_user')) {
    exit('Permission system is not configured correctly.');
}

$currentUser = sf_current_user($pdo);

if (!$currentUser) {
    session_destroy();
    header('Location: auth/login.php');
    exit;
}

/* =========================================================
   USER
========================================================= */

$userId = (int) $_SESSION['user_id'];

$userStmt = $pdo->prepare("
    SELECT
        u.id,
        u.full_name,
        u.username,
        u.preferred_language,
        u.role_id,
        r.role_name
    FROM users u
    INNER JOIN roles r ON r.id = u.role_id
    WHERE u.id = ?
      AND u.account_status = 'active'
    LIMIT 1
");

$userStmt->execute([$userId]);
$user = $userStmt->fetch(PDO::FETCH_ASSOC);

if (!$user) {
    session_destroy();
    header('Location: auth/login.php');
    exit;
}

$userName = $user['full_name'];
$roleName = $user['role_name'];
$language = $user['preferred_language'] ?? 'en';
$isSomali = ($language === 'so');
$currentDate = date('d M Y');

/* =========================================================
   HELPERS
========================================================= */

function dashCan(PDO $pdo, array $permissions): bool
{
    foreach ($permissions as $permission) {
        if (sf_can($pdo, $permission)) {
            return true;
        }
    }

    return false;
}

function dashEscape($value): string
{
    return htmlspecialchars(
        (string) ($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

function dashMoney($amount): string
{
    return '$' . number_format((float) $amount, 2);
}

function dbValue(PDO $pdo, string $sql, array $params = []): float
{
    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        $value = $stmt->fetchColumn();

        return $value === false || $value === null
            ? 0.0
            : (float) $value;

    } catch (Throwable $e) {
        error_log('SolarFlow dashboard query error: ' . $e->getMessage());
        return 0.0;
    }
}

function dbRows(PDO $pdo, string $sql, array $params = []): array
{
    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);

    } catch (Throwable $e) {
        error_log('SolarFlow dashboard query error: ' . $e->getMessage());
        return [];
    }
}

/* =========================================================
   PERMISSIONS
========================================================= */

$can = [
    'dashboard' => dashCan($pdo, ['dashboard.view']),

    'customers' => dashCan($pdo, ['customers.view']),
    'projects' => dashCan($pdo, ['projects.view']),
    'products' => dashCan($pdo, ['inventory.view']),
    'warehouses' => dashCan($pdo, ['warehouses.view']),

    'stock' => dashCan($pdo, ['stock.view', 'stock.manage']),
    'stock_history' => dashCan($pdo, ['stock.view', 'stock.manage']),

    'suppliers' => dashCan($pdo, ['suppliers.view']),
    'supplier_balances' => dashCan($pdo, ['suppliers.view']),
    'purchases' => dashCan($pdo, ['purchases.view']),
    'sales' => dashCan($pdo, ['sales.view']),
    'sales_reports' => dashCan($pdo, ['reports.view']),

    'expenses' => dashCan($pdo, ['expenses.view']),
    'expense_categories' => dashCan($pdo, ['expenses.view', 'expenses.manage']),
    'expense_payments' => dashCan($pdo, ['expenses.view', 'expenses.manage']),

    'employees' => dashCan($pdo, ['employees.view', 'employees.manage']),
    'installations' => dashCan($pdo, ['installations.view']),
    'maintenance' => dashCan($pdo, ['maintenance.view']),

    'users' => dashCan($pdo, ['users.manage']),
    'roles' => dashCan($pdo, ['roles.manage']),
];

if (!$can['dashboard']) {
    http_response_code(403);
    exit('Access denied. Your account does not have dashboard permission.');
}

/* =========================================================
   FINANCIAL DEFAULTS
========================================================= */

$totalRevenue = 0;
$totalCollected = 0;
$totalOutstanding = 0;
$totalSales = 0;
$unpaidSales = 0;
$partialSales = 0;

$totalExpenses = 0;
$expensesPaid = 0;
$expensesOutstanding = 0;
$totalExpenseRecords = 0;

$supplierOutstanding = 0;

$knownCOGS = 0;
$knownGrossProfit = 0;
$unknownCostSalesUnits = 0;

$showFinance = (
    $can['sales'] ||
    $can['sales_reports'] ||
    $can['purchases'] ||
    $can['supplier_balances'] ||
    $can['expenses'] ||
    $can['expense_payments']
);

/* =========================================================
   SALES FINANCIAL DATA
========================================================= */

if ($can['sales'] || $can['sales_reports']) {

    // Net sales revenue excludes sales tax; collections come from payment records.
    $totalRevenue = dbValue(
        $pdo,
        "SELECT COALESCE(SUM(subtotal - discount), 0)
         FROM sales_orders
         WHERE sales_status = 'confirmed'"
    );

    $totalCollected = dbValue(
        $pdo,
        "SELECT COALESCE(SUM(sp.amount), 0)
         FROM sales_payments sp
         INNER JOIN sales_orders so ON so.id = sp.sales_id
         WHERE so.sales_status = 'confirmed'"
    );

    $totalSales = dbValue(
        $pdo,
        "SELECT COUNT(*)
         FROM sales_orders
         WHERE sales_status = 'confirmed'"
    );

    $paymentStatusJoin = "
        LEFT JOIN (
            SELECT sales_id, SUM(amount) AS paid
            FROM sales_payments
            GROUP BY sales_id
        ) paid_rows ON paid_rows.sales_id = so.id
    ";

    $unpaidSales = dbValue(
        $pdo,
        "SELECT COUNT(*)
         FROM sales_orders so
         $paymentStatusJoin
         WHERE so.sales_status = 'confirmed'
           AND COALESCE(paid_rows.paid, 0) <= 0"
    );

    $partialSales = dbValue(
        $pdo,
        "SELECT COUNT(*)
         FROM sales_orders so
         $paymentStatusJoin
         WHERE so.sales_status = 'confirmed'
           AND COALESCE(paid_rows.paid, 0) > 0
           AND COALESCE(paid_rows.paid, 0) < so.total_amount"
    );

    $totalOutstanding = dbValue(
        $pdo,
        "SELECT COALESCE(SUM(
            GREATEST(so.total_amount - COALESCE(paid_rows.paid, 0), 0)
         ), 0)
         FROM sales_orders so
         $paymentStatusJoin
         WHERE so.sales_status = 'confirmed'"
    );

    /*
     * COST COVERAGE
     *
     * Only fully verified sales lines contribute to known COGS and
     * known gross profit. Partial/unknown lines are not counted as profit.
     */

    $costCoverageFrom = "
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
    ";

    $isFullyCostedSql = "
        (
            (COALESCE(a.allocation_count, 0) = 0 AND si.unit_cost IS NOT NULL)
            OR
            (
                COALESCE(a.allocation_count, 0) > 0
                AND COALESCE(a.verified_quantity, 0) >= si.quantity
                AND COALESCE(a.unknown_quantity, 0) = 0
            )
        )
    ";

    $knownLineCostSql = "
        CASE
            WHEN COALESCE(a.allocation_count, 0) > 0
            THEN COALESCE(a.verified_cost, 0)
            ELSE COALESCE(si.quantity * si.unit_cost, 0)
        END
    ";

    $knownCOGS = dbValue(
        $pdo,
        "SELECT COALESCE(SUM(
            CASE WHEN $isFullyCostedSql
                 THEN $knownLineCostSql
                 ELSE 0
            END
        ), 0)
        $costCoverageFrom"
    );

    $knownGrossProfit = dbValue(
        $pdo,
        "SELECT COALESCE(SUM(
            CASE
                WHEN $isFullyCostedSql
                THEN (
                    si.line_total *
                    CASE
                        WHEN so.subtotal > 0
                        THEN GREATEST(0, (so.subtotal - so.discount) / so.subtotal)
                        ELSE 1
                    END
                    - ($knownLineCostSql)
                )
                ELSE 0
            END
        ), 0)
        $costCoverageFrom"
    );

    $unknownCostSalesUnits = dbValue(
        $pdo,
        "SELECT COALESCE(SUM(
            CASE
                WHEN COALESCE(a.allocation_count, 0) > 0
                THEN GREATEST(si.quantity - COALESCE(a.verified_quantity, 0), 0)
                WHEN si.unit_cost IS NULL
                THEN si.quantity
                ELSE 0
            END
        ), 0)
        $costCoverageFrom"
    );
}

/* =========================================================
   EXPENSES
========================================================= */

if ($can['expenses'] || $can['expense_payments']) {

    $totalExpenses = dbValue(
        $pdo,
        "SELECT COALESCE(SUM(amount), 0)
         FROM expenses"
    );

    $expensesPaid = dbValue(
        $pdo,
        "SELECT COALESCE(SUM(amount), 0)
         FROM expense_payments"
    );

    $expensesOutstanding = max(0, $totalExpenses - $expensesPaid);

    $totalExpenseRecords = dbValue(
        $pdo,
        "SELECT COUNT(*) FROM expenses"
    );
}

/* =========================================================
   SUPPLIER BALANCES
========================================================= */

if ($can['supplier_balances'] || $can['purchases']) {

    $supplierOutstanding = dbValue(
        $pdo,
        "SELECT COALESCE(
            SUM(GREATEST(total_amount - amount_paid, 0)),
            0
         )
         FROM purchase_orders
         WHERE purchase_status = 'received'"
    );
}

/* =========================================================
   BUSINESS COUNTS
========================================================= */

$totalCustomers = $can['customers']
    ? dbValue($pdo, "SELECT COUNT(*) FROM customers")
    : 0;

$totalProjects = $can['projects']
    ? dbValue($pdo, "SELECT COUNT(*) FROM projects")
    : 0;

$totalProducts = $can['products']
    ? dbValue($pdo, "SELECT COUNT(*) FROM products")
    : 0;

$totalSuppliers = $can['suppliers']
    ? dbValue($pdo, "SELECT COUNT(*) FROM suppliers")
    : 0;

$totalWarehouses = $can['warehouses']
    ? dbValue($pdo, "SELECT COUNT(*) FROM warehouses")
    : 0;

$totalPurchases = 0;
$purchaseValue = 0;

if ($can['purchases']) {

    $totalPurchases = dbValue(
        $pdo,
        "SELECT COUNT(*)
         FROM purchase_orders
         WHERE purchase_status = 'received'"
    );

    $purchaseValue = dbValue(
        $pdo,
        "SELECT COALESCE(SUM(total_amount), 0)
         FROM purchase_orders
         WHERE purchase_status = 'received'"
    );
}

/* =========================================================
   INVENTORY VALUATION
========================================================= */

$totalStockUnits = 0;
$stockValue = 0;

$valuedStockUnits = 0;
$unknownCostStockUnits = 0;

$estimatedStockUnits = 0;
$estimatedStockValue = 0;

$lowStockCount = 0;
$outOfStockCount = 0;
$lowStockProducts = [];

if ($can['stock'] || $can['products']) {

    $totalStockUnits = dbValue(
        $pdo,
        "SELECT COALESCE(SUM(quantity_on_hand), 0)
         FROM inventory_cost_balances"
    );

    // Verified inventory value only.
    $stockValue = dbValue(
        $pdo,
        "SELECT COALESCE(SUM(inventory_value), 0)
         FROM inventory_cost_balances"
    );

    $valuedStockUnits = dbValue(
        $pdo,
        "SELECT COALESCE(SUM(valued_quantity), 0)
         FROM inventory_cost_balances"
    );

    $unknownCostStockUnits = dbValue(
        $pdo,
        "SELECT COALESCE(SUM(unknown_quantity), 0)
         FROM inventory_cost_balances"
    );

    // Estimated stock remains separate from verified stock.
    $estimatedStockUnits = dbValue(
        $pdo,
        "SELECT COALESCE(SUM(estimated_quantity), 0)
         FROM inventory_cost_balances"
    );

    $estimatedStockValue = dbValue(
        $pdo,
        "SELECT COALESCE(SUM(estimated_inventory_value), 0)
         FROM inventory_cost_balances"
    );

    $stockSummary = dbRows(
        $pdo,
        "SELECT
            p.product_name,
            p.sku,
            p.minimum_stock,
            COALESCE(SUM(b.quantity_on_hand), 0) AS stock_quantity
         FROM products p
         LEFT JOIN inventory_cost_balances b
            ON b.product_id = p.id
         GROUP BY
            p.id,
            p.product_name,
            p.sku,
            p.minimum_stock"
    );

    foreach ($stockSummary as $item) {

        $quantity = (float) $item['stock_quantity'];
        $minimum = (float) $item['minimum_stock'];

        if ($quantity <= 0) {
            $outOfStockCount++;
        } elseif ($quantity <= $minimum) {
            $lowStockCount++;
            $lowStockProducts[] = $item;
        }
    }

    usort(
        $lowStockProducts,
        fn ($a, $b) =>
            (float) $a['stock_quantity']
            <=>
            (float) $b['stock_quantity']
    );

    $lowStockProducts = array_slice($lowStockProducts, 0, 5);
}

/* =========================================================
   MONTHLY SALES
========================================================= */

$monthlyRevenue = array_fill(1, 12, 0);

/*
 * Prefer the year containing the latest confirmed sale. This prevents an
 * empty chart when the database server clock and business data year differ.
 */
$chartYear = (int)date('Y');
$latestSalesYear = (int)dbValue(
    $pdo,
    "SELECT COALESCE(MAX(YEAR(sales_date)), 0)
     FROM sales_orders
     WHERE sales_status = 'confirmed'"
);

if ($latestSalesYear > 0) {
    $chartYear = $latestSalesYear;
}

$monthNames = [
    1 => 'Jan',
    2 => 'Feb',
    3 => 'Mar',
    4 => 'Apr',
    5 => 'May',
    6 => 'Jun',
    7 => 'Jul',
    8 => 'Aug',
    9 => 'Sep',
    10 => 'Oct',
    11 => 'Nov',
    12 => 'Dec'
];

if ($can['sales'] || $can['sales_reports']) {

    $monthlyRows = dbRows(
        $pdo,
        "SELECT
            MONTH(sales_date) AS month_number,
            SUM(subtotal - discount) AS revenue
         FROM sales_orders
         WHERE sales_status = 'confirmed'
           AND YEAR(sales_date) = ?
         GROUP BY MONTH(sales_date)",
        [$chartYear]
    );

    foreach ($monthlyRows as $row) {

        $month = (int) $row['month_number'];

        if ($month >= 1 && $month <= 12) {
            $monthlyRevenue[$month] = (float) $row['revenue'];
        }
    }
}

$maxMonthlyRevenue = max(1, max($monthlyRevenue));

/* =========================================================
   RECENT RECORDS
========================================================= */

$recentSales = [];
$recentPurchases = [];
$recentExpenses = [];

if ($can['sales']) {

    $recentSales = dbRows(
        $pdo,
        "SELECT
            so.id,
            so.sales_number,
            so.sales_date,
            so.total_amount,
            so.payment_status,
            c.full_name AS customer_name
         FROM sales_orders so
         INNER JOIN customers c
            ON c.id = so.customer_id
         WHERE so.sales_status = 'confirmed'
         ORDER BY so.id DESC
         LIMIT 5"
    );
}

if ($can['purchases']) {

    $recentPurchases = dbRows(
        $pdo,
        "SELECT
            po.id,
            po.purchase_number,
            po.purchase_date,
            po.total_amount,
            po.purchase_status,
            s.company_name
         FROM purchase_orders po
         INNER JOIN suppliers s
            ON s.id = po.supplier_id
         ORDER BY po.id DESC
         LIMIT 5"
    );
}

if ($can['expenses']) {

    $recentExpenses = dbRows(
        $pdo,
        "SELECT
            e.id,
            e.expense_number,
            e.expense_title,
            e.expense_date,
            e.amount,
            COALESCE(p.paid_amount, 0) AS paid_amount
         FROM expenses e
         LEFT JOIN (
             SELECT
                 expense_id,
                 SUM(amount) AS paid_amount
             FROM expense_payments
             GROUP BY expense_id
         ) p ON p.expense_id = e.id
         ORDER BY e.id DESC
         LIMIT 5"
    );
}

/* =========================================================
   NAVIGATION
========================================================= */

$menuGroups = [

    'Main Menu' => [
        ['Dashboard', 'index.php', '◆', true],
        ['Customers', 'modules/customers/index.php', '●', $can['customers']],
        ['Projects', 'modules/projects/index.php', '◈', $can['projects']],
    ],

    'Inventory' => [
        ['Products', 'modules/inventory/index.php', '▦', $can['products']],
        ['Warehouses', 'modules/inventory/warehouses/index.php', '▣', $can['warehouses']],
        ['Stock Management', 'modules/inventory/stock/index.php', '⇄', $can['stock']],
        ['Stock History', 'modules/inventory/stock/history.php', '◷', $can['stock_history']],
    ],

    'Business' => [
        ['Suppliers', 'modules/suppliers/index.php', '⇄', $can['suppliers']],
        ['Supplier Balances', 'modules/suppliers/balances.php', '$', $can['supplier_balances']],
        ['Purchases', 'modules/purchases/index.php', '◈', $can['purchases']],
        ['Sales', 'modules/sales/index.php', '▣', $can['sales']],
        ['Sales Reports', 'modules/reports/sales.php', '△', $can['sales_reports']],
    ],

    'Finance' => [
        ['Expenses', 'modules/expenses/index.php', '◇', $can['expenses']],
        ['Expense Categories', 'modules/expenses/categories.php', '▦', $can['expense_categories']],
        ['Expense Payments', 'modules/expenses/payments.php', '◷', $can['expense_payments']],
    ],

    'Operations' => [
        ['Employees', 'modules/employees/index.php', '●', $can['employees']],
        ['Installations', 'modules/installations/index.php', '☀', $can['installations']],
        ['Maintenance', 'modules/maintenance/index.php', '⚒', $can['maintenance']],
    ],

    'Administration' => [
        ['User Accounts', 'modules/users/index.php', '♙', $can['users']],
        ['Roles & Permissions', 'modules/roles/index.php', '⚙', $can['roles']],
    ],
];

/* =========================================================
   QUICK ACTIONS
========================================================= */

$quickActions = [];

if ($can['sales'] && sf_can($pdo, 'sales.manage')) {
    $quickActions[] = ['+', 'New Sale', 'modules/sales/create.php'];
}

if ($can['purchases'] && sf_can($pdo, 'purchases.manage')) {
    $quickActions[] = ['◈', 'New Purchase', 'modules/purchases/create.php'];
}

if ($can['customers'] && sf_can($pdo, 'customers.create')) {
    $quickActions[] = ['●', 'Add Customer', 'modules/customers/create.php'];
}

if ($can['products'] && sf_can($pdo, 'inventory.create')) {
    $quickActions[] = ['▦', 'Add Product', 'modules/inventory/create.php'];
}

if ($can['expenses'] && sf_can($pdo, 'expenses.manage')) {
    $quickActions[] = ['◇', 'New Expense', 'modules/expenses/create.php'];
}

if ($can['expenses']) {
    $quickActions[] = ['[EXP]', 'Manage Expenses', 'modules/expenses/index.php'];
}

?>
<!DOCTYPE html>
<html lang="<?= $isSomali ? 'so' : 'en' ?>">

<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="theme-color" content="#159957">
<link rel="manifest" href="manifest.json">
<script src="assets/js/app.js" defer></script>

<title>Dashboard | SolarFlow</title>

<style>
:root {
    --primary: #1677d2;
    --sidebar: #142338;
    --background: #f4f7fb;
    --text: #1d2939;
    --muted: #7b8798;
    --border: #e8edf3;
    --success: #159b69;
    --warning: #d99119;
    --danger: #d94b4b;
}

* {
    box-sizing: border-box;
    margin: 0;
    padding: 0;
}

body {
    font-family: Arial, Helvetica, sans-serif;
    background: var(--background);
    color: var(--text);
}

a {
    color: inherit;
    text-decoration: none;
}

.layout {
    display: flex;
    min-height: 100vh;
}

.sidebar {
    width: 250px;
    background: var(--sidebar);
    color: white;
    padding: 25px 16px;
    flex-shrink: 0;
}

.brand {
    font-size: 23px;
    font-weight: 800;
    padding: 0 12px 25px;
}

.brand span {
    color: #46b5ff;
}

.menu-label {
    color: #8999ac;
    font-size: 11px;
    font-weight: bold;
    text-transform: uppercase;
    padding: 15px 12px 9px;
    letter-spacing: 1px;
}

.menu a {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 12px;
    margin-bottom: 5px;
    border-radius: 8px;
    color: #c6d1df;
    font-size: 14px;
}

.menu a:hover,
.menu a.active {
    background: #244365;
    color: white;
}

.menu a.active {
    border-left: 3px solid #43b4ff;
}

.main {
    flex: 1;
    min-width: 0;
}

.topbar {
    min-height: 76px;
    background: white;
    border-bottom: 1px solid var(--border);
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 15px 30px;
    gap: 15px;
}

.topbar h2 {
    font-size: 20px;
}

.user-info {
    text-align: right;
    font-size: 13px;
}

.user-info strong {
    display: block;
    margin-bottom: 4px;
}

.user-info span {
    color: var(--muted);
}

.content {
    padding: 30px;
    max-width: 1600px;
    margin: auto;
}

.welcome {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    margin-bottom: 25px;
}

.welcome h1 {
    font-size: 25px;
    margin-bottom: 7px;
}

.welcome p,
.stat-note {
    color: var(--muted);
    font-size: 13px;
}

.date-box {
    background: white;
    border: 1px solid var(--border);
    border-radius: 9px;
    padding: 12px 17px;
    font-size: 13px;
    color: var(--muted);
}

.section-title {
    font-size: 16px;
    font-weight: 700;
    margin: 28px 0 15px;
}

.stats-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 17px;
}

.stat-card,
.panel {
    background: white;
    border: 1px solid var(--border);
    border-radius: 12px;
    padding: 20px;
    min-width: 0;
}

.stat-top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    margin-bottom: 17px;
    gap: 8px;
}

.stat-label {
    color: var(--muted);
    font-size: 13px;
}

.stat-icon {
    width: 39px;
    height: 39px;
    border-radius: 10px;
    display: grid;
    place-items: center;
    font-size: 18px;
    background: #eaf3ff;
    flex-shrink: 0;
}

.stat-value {
    font-size: 25px;
    font-weight: 800;
    overflow-wrap: anywhere;
}

.stat-note {
    margin-top: 8px;
    line-height: 1.5;
}

.blue { color: var(--primary); }
.green { color: var(--success); }
.orange { color: var(--warning); }
.red { color: var(--danger); }

.overview-grid {
    display: grid;
    grid-template-columns: 1.6fr 1fr;
    gap: 18px;
    margin-top: 20px;
}

.panel-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 10px;
    margin-bottom: 20px;
}

.panel-heading h3 {
    font-size: 16px;
}

.panel-heading a {
    font-size: 12px;
    color: var(--primary);
    font-weight: bold;
}

.chart {
    display: flex;
    align-items: flex-end;
    justify-content: space-between;
    gap: 10px;
    height: 205px;
}

.chart-column {
    flex: 1;
    min-width: 0;
    height: 100%;
    display: flex;
    flex-direction: column;
    justify-content: flex-end;
    align-items: center;
    gap: 9px;
}

.bar-area {
    height: 165px;
    width: 100%;
    display: flex;
    align-items: flex-end;
    justify-content: center;
}

.bar {
    width: min(28px, 75%);
    min-height: 3px;
    border-radius: 5px 5px 0 0;
    background: linear-gradient(180deg, #45b1ff, #1677d2);
}

.month {
    color: var(--muted);
    font-size: 11px;
}

.mini-stats {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 12px;
}

.mini-stat {
    background: #f7f9fc;
    border-radius: 9px;
    padding: 16px;
}

.mini-stat span {
    color: var(--muted);
    font-size: 12px;
}

.mini-stat strong {
    display: block;
    font-size: 21px;
    margin-top: 8px;
}

.valuation-warning {
    margin-top: 15px;
    padding: 13px;
    background: #fff7e8;
    border: 1px solid #f5dfb5;
    border-radius: 8px;
    color: #94620d;
    font-size: 12px;
    line-height: 1.6;
}

.alert-item {
    display: flex;
    justify-content: space-between;
    gap: 10px;
    padding: 12px 0;
    border-bottom: 1px solid var(--border);
    font-size: 13px;
}

.alert-item small {
    display: block;
    color: var(--muted);
    margin-top: 5px;
}

.alert-qty {
    color: var(--danger);
    font-weight: bold;
}

.quick-actions {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 13px;
}

.quick-action {
    background: white;
    border: 1px solid var(--border);
    padding: 18px;
    border-radius: 10px;
    text-align: center;
    font-size: 13px;
    font-weight: bold;
}

.quick-action:hover {
    border-color: var(--primary);
}

.quick-action span {
    display: block;
    font-size: 22px;
    margin-bottom: 10px;
}

.table-wrap {
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
    white-space: nowrap;
}

th {
    text-align: left;
    padding: 12px 10px;
    color: var(--muted);
    font-size: 11px;
    text-transform: uppercase;
    border-bottom: 1px solid var(--border);
}

td {
    padding: 14px 10px;
    font-size: 13px;
    border-bottom: 1px solid var(--border);
}

.status {
    display: inline-block;
    padding: 5px 9px;
    border-radius: 20px;
    font-size: 11px;
    font-weight: bold;
    text-transform: capitalize;
}

.status-paid,
.status-received {
    background: #e4f7ef;
    color: #13845b;
}

.status-partial {
    background: #fff4df;
    color: #a96b0c;
}

.status-unpaid,
.status-draft {
    background: #fff0ef;
    color: #c74747;
}

.empty {
    color: var(--muted);
    text-align: center;
    padding: 25px;
    font-size: 13px;
}

.footer {
    text-align: center;
    padding: 25px;
    color: var(--muted);
    font-size: 12px;
}

@media (max-width: 1100px) {
    .stats-grid {
        grid-template-columns: repeat(2, 1fr);
    }

    .overview-grid {
        grid-template-columns: 1fr;
    }
}

@media (max-width: 700px) {
    .sidebar {
        width: 285px;
        padding: 20px 16px;
    }

    .brand {
        font-size: 22px;
        padding: 5px 10px 25px;
    }

    .brand span {
        font-size: 20px;
    }

    .menu-label,
    .menu-text {
        display: none;
    }

    .menu a {
        justify-content: center;
        padding: 13px 5px;
        font-size: 18px;
    }

    .topbar {
        padding: 14px;
    }

    .content {
        padding: 18px 12px;
    }

    .welcome {
        align-items: flex-start;
        flex-direction: column;
    }

    .welcome h1 {
        font-size: 21px;
    }

    .stats-grid {
        grid-template-columns: 1fr 1fr;
        gap: 10px;
    }

    .stat-card {
        padding: 14px;
    }

    .stat-value {
        font-size: 19px;
    }

    .quick-actions {
        grid-template-columns: 1fr 1fr;
    }

    .panel {
        padding: 15px;
    }
}

/* SolarFlow mobile navigation */
.mobile-menu-button {
    display: none;
    border: 0;
    background: #142338;
    color: white;
    border-radius: 8px;
    padding: 9px 13px;
    font-size: 22px;
    cursor: pointer;
}

.sidebar-overlay {
    display: none;
}

@media (max-width: 700px) {
    .mobile-menu-button {
        display: inline-flex;
        align-items: center;
        justify-content: center;
    }

    .layout {
        overflow-x: hidden;
    }

    .sidebar {
        position: fixed;
        z-index: 1001;
        top: 0;
        left: 0;
        bottom: 0;
        width: min(285px, 85vw);
        padding: 20px 16px;
        overflow-y: auto;
        transform: translateX(-105%);
        transition: transform .25s ease;
    }

    .sidebar.mobile-open {
        transform: translateX(0);
    }

    .brand {
        font-size: 22px;
        padding: 5px 10px 25px;
    }

    .menu-label,
    .menu-text {
        display: inline;
    }

    .menu a,
    .logout-button {
        justify-content: flex-start;
        padding: 13px 12px;
    }

    .sidebar-overlay.active {
        display: block;
        position: fixed;
        inset: 0;
        z-index: 1000;
        background: rgba(0,0,0,.5);
    }

    .topbar {
        display: flex;
        align-items: center;
        gap: 12px;
    }

    .topbar h2 {
        font-size: 17px;
    }

    body.mobile-menu-active {
        overflow: hidden;
    }
}
</style>
</head>

<body>
<div class="sidebar-overlay" id="sidebarOverlay"></div>

<div class="layout">

<!-- SIDEBAR -->

<aside class="sidebar">

    <div class="brand">Solar<span>Flow</span></div>

    <nav class="menu">

        <?php foreach ($menuGroups as $group => $items): ?>

            <?php
            $visibleItems = array_filter(
                $items,
                fn ($item) => $item[3]
            );

            if (!$visibleItems) {
                continue;
            }
            ?>

            <div class="menu-label">
                <?= dashEscape($group) ?>
            </div>

            <?php foreach ($visibleItems as $item): ?>

                <a
                    href="<?= dashEscape($item[1]) ?>"
                    class="<?= $item[0] === 'Dashboard' ? 'active' : '' ?>"
                >
                    <span><?= dashEscape($item[2]) ?></span>
                    <span class="menu-text">
                        <?= dashEscape($item[0]) ?>
                    </span>
                </a>

            <?php endforeach; ?>

        <?php endforeach; ?>

        <div class="menu-label">Account</div>

        <form method="POST" action="auth/logout.php" class="logout-form">
            <input
                type="hidden"
                name="csrf_token"
                value="<?= dashEscape($_SESSION['logout_csrf_token']) ?>"
            >
            <button type="submit" class="logout-button">
                <span>⇥</span>
                <span class="menu-text">Logout</span>
            </button>
        </form>

    </nav>

</aside>

<!-- MAIN -->

<main class="main">

<header class="topbar">

    <button type="button" class="mobile-menu-button" id="menuToggle" aria-label="Open menu">☰</button><h2>Business Dashboard</h2>

    <div class="user-info">
        <strong><?= dashEscape($userName) ?></strong>
        <span>
            <?= dashEscape($roleName) ?> |
            <?= dashEscape($currentDate) ?>
        </span>
    </div>

</header>

<div class="content">

<!-- WELCOME -->

<section class="welcome">

    <div>
        <h1>
            <?= $isSomali ? 'Ku soo dhowow' : 'Welcome back' ?>,
            <?= dashEscape($userName) ?>!
        </h1>

        <p>
            <?= $isSomali
                ? 'Halkan waxaad ka arki kartaa xogta aad fasaxa u leedahay.'
                : 'Here is the business information available to your account.' ?>
        </p>
    </div>

    <div class="date-box">
        Today: <?= dashEscape($currentDate) ?>
    </div>

</section>

<!-- FINANCIAL OVERVIEW -->

<?php if ($showFinance): ?>

<h3 class="section-title">Financial Overview</h3>

<section class="stats-grid">

    <?php if ($can['sales'] || $can['sales_reports']): ?>

        <div class="stat-card">
            <div class="stat-top">
                <span class="stat-label">Total Sales Revenue</span>
                <span class="stat-icon">$</span>
            </div>
            <div class="stat-value blue"><?= dashMoney($totalRevenue) ?></div>
            <div class="stat-note">
                <?= number_format($totalSales) ?> confirmed orders
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-top">
                <span class="stat-label">Payments Collected</span>
                <span class="stat-icon">OK</span>
            </div>
            <div class="stat-value green"><?= dashMoney($totalCollected) ?></div>
            <div class="stat-note">
                Money received from confirmed sales
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-top">
                <span class="stat-label">Customer Outstanding</span>
                <span class="stat-icon">◷</span>
            </div>
            <div class="stat-value orange"><?= dashMoney($totalOutstanding) ?></div>
            <div class="stat-note">
                <?= number_format($unpaidSales + $partialSales) ?>
                orders with balances
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-top">
                <span class="stat-label">Known Cost of Goods Sold</span>
                <span class="stat-icon">[BOX]</span>
            </div>
            <div class="stat-value blue"><?= dashMoney($knownCOGS) ?></div>
            <div class="stat-note">
                Verified costs from confirmed sales allocations and legacy records.
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-top">
                <span class="stat-label">Known Gross Profit</span>
                <span class="stat-icon">[CHART]</span>
            </div>
            <div class="stat-value <?= $knownGrossProfit >= 0 ? 'green' : 'red' ?>">
                <?= dashMoney($knownGrossProfit) ?>
            </div>
            <div class="stat-note">
                Fully costed sales lines only.
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-top">
                <span class="stat-label">Sales With Unknown Cost</span>
                <span class="stat-icon">!</span>
            </div>
            <div class="stat-value orange">
                <?= number_format($unknownCostSalesUnits, 2) ?>
            </div>
            <div class="stat-note">
                Units sold without verified historical cost.
            </div>
        </div>

    <?php endif; ?>

    <?php if ($can['supplier_balances'] || $can['purchases']): ?>

        <div class="stat-card">
            <div class="stat-top">
                <span class="stat-label">Supplier Outstanding</span>
                <span class="stat-icon">⇄</span>
            </div>
            <div class="stat-value red"><?= dashMoney($supplierOutstanding) ?></div>
            <div class="stat-note">Outstanding on received purchases</div>
        </div>

    <?php endif; ?>

    <?php if ($can['expenses'] || $can['expense_payments']): ?>

        <div class="stat-card">
            <div class="stat-top">
                <span class="stat-label">Total Expenses</span>
                <span class="stat-icon">◇</span>
            </div>
            <div class="stat-value red"><?= dashMoney($totalExpenses) ?></div>
            <div class="stat-note">
                <?= number_format($totalExpenseRecords) ?> expense records
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-top">
                <span class="stat-label">Expenses Paid</span>
                <span class="stat-icon">OK</span>
            </div>
            <div class="stat-value green"><?= dashMoney($expensesPaid) ?></div>
            <div class="stat-note">Payments recorded in expense history</div>
        </div>

        <div class="stat-card">
            <div class="stat-top">
                <span class="stat-label">Expenses Outstanding</span>
                <span class="stat-icon">◷</span>
            </div>
            <div class="stat-value orange"><?= dashMoney($expensesOutstanding) ?></div>
            <div class="stat-note">Unpaid expense balance</div>
        </div>

    <?php endif; ?>

</section>

<?php endif; ?>

<!-- BUSINESS OVERVIEW -->

<h3 class="section-title">Business Overview</h3>

<section class="stats-grid">

    <?php if ($can['customers']): ?>
        <div class="stat-card">
            <div class="stat-top">
                <span class="stat-label">Customers</span>
                <span class="stat-icon">●</span>
            </div>
            <div class="stat-value"><?= number_format($totalCustomers) ?></div>
            <div class="stat-note">Registered customers</div>
        </div>
    <?php endif; ?>

    <?php if ($can['suppliers']): ?>
        <div class="stat-card">
            <div class="stat-top">
                <span class="stat-label">Suppliers</span>
                <span class="stat-icon">⇄</span>
            </div>
            <div class="stat-value"><?= number_format($totalSuppliers) ?></div>
            <div class="stat-note">Registered suppliers</div>
        </div>
    <?php endif; ?>

    <?php if ($can['projects']): ?>
        <div class="stat-card">
            <div class="stat-top">
                <span class="stat-label">Projects</span>
                <span class="stat-icon">◈</span>
            </div>
            <div class="stat-value"><?= number_format($totalProjects) ?></div>
            <div class="stat-note">Total registered projects</div>
        </div>
    <?php endif; ?>

    <?php if ($can['products']): ?>
        <div class="stat-card">
            <div class="stat-top">
                <span class="stat-label">Products</span>
                <span class="stat-icon">▦</span>
            </div>
            <div class="stat-value"><?= number_format($totalProducts) ?></div>
            <div class="stat-note">Registered inventory products</div>
        </div>
    <?php endif; ?>

</section>

<!-- INVENTORY & PURCHASES -->

<?php if ($can['stock'] || $can['products'] || $can['purchases']): ?>

<h3 class="section-title">Inventory & Purchases</h3>

<section class="stats-grid">

    <?php if ($can['stock'] || $can['products']): ?>

        <div class="stat-card">
            <div class="stat-top">
                <span class="stat-label">Stock Quantity</span>
                <span class="stat-icon">▣</span>
            </div>
            <div class="stat-value blue">
                <?= number_format($totalStockUnits, 2) ?>
            </div>
            <div class="stat-note">Total units across warehouses</div>
        </div>

        <div class="stat-card">
            <div class="stat-top">
                <span class="stat-label">Valued Stock</span>
                <span class="stat-icon">OK</span>
            </div>
            <div class="stat-value green">
                <?= number_format($valuedStockUnits, 2) ?>
            </div>
            <div class="stat-note">Units with verified inventory costs</div>
        </div>

        <div class="stat-card">
            <div class="stat-top">
                <span class="stat-label">Unknown-Cost Stock</span>
                <span class="stat-icon">!</span>
            </div>
            <div class="stat-value orange">
                <?= number_format($unknownCostStockUnits, 2) ?>
            </div>
            <div class="stat-note">Units awaiting verified historical costs</div>
        </div>

        <div class="stat-card">
            <div class="stat-top">
                <span class="stat-label">Verified Inventory Value</span>
                <span class="stat-icon">[$]</span>
            </div>
            <div class="stat-value green"><?= dashMoney($stockValue) ?></div>
            <div class="stat-note">Recorded inventory costs only</div>
        </div>

        <div class="stat-card">
            <div class="stat-top">
                <span class="stat-label">Estimated Inventory Value</span>
                <span class="stat-icon">[STOCK]</span>
            </div>
            <div class="stat-value orange">
                <?= dashMoney($estimatedStockValue) ?>
            </div>
            <div class="stat-note">
                Estimated value for
                <?= number_format($estimatedStockUnits, 2) ?>
                units. Not verified.
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-top">
                <span class="stat-label">Low Stock Products</span>
                <span class="stat-icon">!</span>
            </div>
            <div class="stat-value orange"><?= number_format($lowStockCount) ?></div>
            <div class="stat-note">Products at or below minimum stock</div>
        </div>

        <div class="stat-card">
            <div class="stat-top">
                <span class="stat-label">Out of Stock</span>
                <span class="stat-icon">!</span>
            </div>
            <div class="stat-value red"><?= number_format($outOfStockCount) ?></div>
            <div class="stat-note">Products with zero or negative stock</div>
        </div>

    <?php endif; ?>

    <?php if ($can['purchases']): ?>

        <div class="stat-card">
            <div class="stat-top">
                <span class="stat-label">Received Purchases</span>
                <span class="stat-icon">⇨</span>
            </div>
            <div class="stat-value green"><?= number_format($totalPurchases) ?></div>
            <div class="stat-note">
                Total value: <?= dashMoney($purchaseValue) ?>
            </div>
        </div>

    <?php endif; ?>

</section>

<?php endif; ?>

<!-- SALES CHART AND INVENTORY ALERTS -->

<?php if ($can['sales'] || $can['sales_reports']): ?>

<section class="overview-grid">

    <div class="panel">

        <div class="panel-heading">
            <h3>Monthly Sales Revenue (<?= (int)$chartYear ?>)</h3>
            <span style="font-size:12px;color:#7b8798">
                <?= date('Y') ?>
            </span>
        </div>

        <div class="chart">

            <?php foreach ($monthNames as $number => $month): ?>

                <?php
                $revenue = $monthlyRevenue[$number];

                $height = $revenue > 0
                    ? max(5, ($revenue / $maxMonthlyRevenue) * 100)
                    : 2;
                ?>

                <div class="chart-column">

                    <div class="bar-area">
                        <div
                            class="bar"
                            style="height:<?= $height ?>%"
                            title="<?= dashEscape(dashMoney($revenue)) ?>"
                        ></div>
                    </div>

                    <span class="month"><?= dashEscape($month) ?></span>

                </div>

            <?php endforeach; ?>

        </div>

        <p class="stat-note">
            Revenue is based on confirmed sales orders.
        </p>

    </div>

    <?php if ($can['stock'] || $can['products']): ?>

        <div class="panel">

            <div class="panel-heading">
                <h3>Inventory Alerts</h3>
                <a href="modules/inventory/stock/index.php">View Stock</a>
            </div>

            <div class="mini-stats">

                <div class="mini-stat">
                    <span>Low Stock</span>
                    <strong class="orange"><?= number_format($lowStockCount) ?></strong>
                </div>

                <div class="mini-stat">
                    <span>Out of Stock</span>
                    <strong class="red"><?= number_format($outOfStockCount) ?></strong>
                </div>

                <?php if ($can['warehouses']): ?>
                    <div class="mini-stat">
                        <span>Warehouses</span>
                        <strong><?= number_format($totalWarehouses) ?></strong>
                    </div>
                <?php endif; ?>

                <div class="mini-stat">
                    <span>Verified Stock Value</span>
                    <strong class="green" style="font-size:17px">
                        <?= dashMoney($stockValue) ?>
                    </strong>
                </div>

            </div>

            <?php if ($unknownCostStockUnits > 0): ?>

                <div class="valuation-warning">

                    <strong>Inventory valuation is incomplete.</strong>

                    <br><br>

                    <?= number_format($unknownCostStockUnits, 2) ?>
                    units do not have verified costs.

                    <br><br>

                    Estimated inventory value:
                    <strong><?= dashMoney($estimatedStockValue) ?></strong>
                    for
                    <?= number_format($estimatedStockUnits, 2) ?>
                    units.

                    <br><br>

                    This estimate is not verified inventory value
                    and must not be treated as an official accounting figure.

                    <br><br>

                    Verified inventory value remains:
                    <strong><?= dashMoney($stockValue) ?></strong>.

                    <br><br>

                    Gross profit includes only fully costed sales lines.
                    Unknown-cost sales are excluded from the known gross profit figure.

                </div>

            <?php endif; ?>

            <?php if (!$lowStockProducts): ?>

                <div class="empty">No low-stock products detected.</div>

            <?php else: ?>

                <?php foreach ($lowStockProducts as $item): ?>

                    <div class="alert-item">

                        <div>
                            <strong><?= dashEscape($item['product_name']) ?></strong>
                            <small><?= dashEscape($item['sku']) ?></small>
                        </div>

                        <span class="alert-qty">
                            <?= number_format((float) $item['stock_quantity'], 2) ?>
                        </span>

                    </div>

                <?php endforeach; ?>

            <?php endif; ?>

        </div>

    <?php endif; ?>

</section>

<?php endif; ?>

<!-- QUICK ACTIONS -->

<?php if ($quickActions): ?>

<h3 class="section-title">Quick Actions</h3>

<section class="quick-actions">

    <?php foreach ($quickActions as $action): ?>

        <a class="quick-action" href="<?= dashEscape($action[2]) ?>">
            <span><?= dashEscape($action[0]) ?></span>
            <?= dashEscape($action[1]) ?>
        </a>

    <?php endforeach; ?>

</section>

<?php endif; ?>

<!-- RECENT EXPENSES -->

<?php if ($can['expenses']): ?>

<h3 class="section-title">Recent Expenses</h3>

<section class="panel">

    <div class="panel-heading">
        <h3>Latest Expense Records</h3>
        <a href="modules/expenses/index.php">View All Expenses -></a>
    </div>

    <div class="table-wrap">

        <table>

            <thead>
                <tr>
                    <th>Expense Number</th>
                    <th>Expense</th>
                    <th>Date</th>
                    <th>Amount</th>
                    <th>Paid</th>
                    <th>Outstanding</th>
                    <th>Action</th>
                </tr>
            </thead>

            <tbody>

                <?php if (!$recentExpenses): ?>

                    <tr>
                        <td colspan="7" class="empty">No expenses found.</td>
                    </tr>

                <?php else: ?>

                    <?php foreach ($recentExpenses as $expense): ?>

                        <?php
                        $due = max(
                            0,
                            (float) $expense['amount']
                            - (float) $expense['paid_amount']
                        );
                        ?>

                        <tr>
                            <td>
                                <strong><?= dashEscape($expense['expense_number']) ?></strong>
                            </td>

                            <td><?= dashEscape($expense['expense_title']) ?></td>
                            <td><?= dashEscape($expense['expense_date']) ?></td>

                            <td><strong><?= dashMoney($expense['amount']) ?></strong></td>

                            <td class="green">
                                <?= dashMoney($expense['paid_amount']) ?>
                            </td>

                            <td class="red"><?= dashMoney($due) ?></td>

                            <td>
                                <a
                                    href="modules/expenses/view.php?id=<?= (int) $expense['id'] ?>"
                                    style="color:#1677d2;font-weight:bold"
                                >
                                    View
                                </a>
                            </td>
                        </tr>

                    <?php endforeach; ?>

                <?php endif; ?>

            </tbody>

        </table>

    </div>

</section>

<?php endif; ?>

<!-- RECENT SALES -->

<?php if ($can['sales']): ?>

<h3 class="section-title">Recent Sales</h3>

<section class="panel">

    <div class="panel-heading">
        <h3>Latest Sales Orders</h3>
        <a href="modules/sales/index.php">View All Sales -></a>
    </div>

    <div class="table-wrap">

        <table>

            <thead>
                <tr>
                    <th>Sales Number</th>
                    <th>Customer</th>
                    <th>Date</th>
                    <th>Amount</th>
                    <th>Payment Status</th>
                    <th>Action</th>
                </tr>
            </thead>

            <tbody>

                <?php if (!$recentSales): ?>

                    <tr>
                        <td colspan="6" class="empty">No sales orders found.</td>
                    </tr>

                <?php else: ?>

                    <?php foreach ($recentSales as $sale): ?>

                        <tr>
                            <td>
                                <strong><?= dashEscape($sale['sales_number']) ?></strong>
                            </td>

                            <td><?= dashEscape($sale['customer_name']) ?></td>
                            <td><?= dashEscape($sale['sales_date']) ?></td>

                            <td><strong><?= dashMoney($sale['total_amount']) ?></strong></td>

                            <td>
                                <span class="status status-<?= dashEscape($sale['payment_status']) ?>">
                                    <?= dashEscape($sale['payment_status']) ?>
                                </span>
                            </td>

                            <td>
                                <a
                                    href="modules/sales/view.php?id=<?= (int) $sale['id'] ?>"
                                    style="color:#1677d2;font-weight:bold"
                                >
                                    View
                                </a>
                            </td>
                        </tr>

                    <?php endforeach; ?>

                <?php endif; ?>

            </tbody>

        </table>

    </div>

</section>

<?php endif; ?>

<!-- RECENT PURCHASES -->

<?php if ($can['purchases']): ?>

<h3 class="section-title">Recent Purchases</h3>

<section class="panel">

    <div class="panel-heading">
        <h3>Latest Purchase Orders</h3>
        <a href="modules/purchases/index.php">View All Purchases -></a>
    </div>

    <div class="table-wrap">

        <table>

            <thead>
                <tr>
                    <th>Purchase Number</th>
                    <th>Supplier</th>
                    <th>Date</th>
                    <th>Amount</th>
                    <th>Status</th>
                </tr>
            </thead>

            <tbody>

                <?php if (!$recentPurchases): ?>

                    <tr>
                        <td colspan="5" class="empty">No purchase orders found.</td>
                    </tr>

                <?php else: ?>

                    <?php foreach ($recentPurchases as $purchase): ?>

                        <tr>
                            <td>
                                <strong><?= dashEscape($purchase['purchase_number']) ?></strong>
                            </td>

                            <td><?= dashEscape($purchase['company_name']) ?></td>
                            <td><?= dashEscape($purchase['purchase_date']) ?></td>

                            <td><strong><?= dashMoney($purchase['total_amount']) ?></strong></td>

                            <td>
                                <span class="status status-<?= dashEscape($purchase['purchase_status']) ?>">
                                    <?= dashEscape($purchase['purchase_status']) ?>
                                </span>
                            </td>
                        </tr>

                    <?php endforeach; ?>

                <?php endif; ?>

            </tbody>

        </table>

    </div>

</section>

<?php endif; ?>

<!-- FOOTER -->

<footer class="footer">
    SolarFlow | Solar & Energy Management System
    <br>
    (C) <?= date('Y') ?> All Rights Reserved.
</footer>

</div>
</main>
</div>

<script>
(function () {
    const sidebar = document.querySelector(".sidebar");
    const toggle = document.getElementById("menuToggle");
    const overlay = document.getElementById("sidebarOverlay");

    if (!sidebar || !toggle || !overlay) return;

    function closeMenu() {
        sidebar.classList.remove("mobile-open");
        overlay.classList.remove("active");
        document.body.classList.remove("mobile-menu-active");
    }

    toggle.addEventListener("click", function () {
        sidebar.classList.toggle("mobile-open");
        overlay.classList.toggle("active");
        document.body.classList.toggle("mobile-menu-active");
    });

    overlay.addEventListener("click", closeMenu);

    sidebar.querySelectorAll("a").forEach(function (link) {
        link.addEventListener("click", closeMenu);
    });

    document.addEventListener("keydown", function (event) {
        if (event.key === "Escape") closeMenu();
    });

    window.addEventListener("resize", function () {
        if (window.innerWidth > 700) closeMenu();
    });
})();
</script>
</body>
</html>

