
    <?php

    require_once __DIR__ . '/common.php';

    sf_require_permission($pdo, 'sales.view');

    $rawId = $_GET['id'] ?? null;
    $id = is_scalar($rawId)
    ? filter_var($rawId, FILTER_VALIDATE_INT)
    : false;

    if ($id === false || $id === null || $id < 1) {
    http_response_code(400);
    exit('Invalid sales order ID.');
    }

    $stmt = $pdo->prepare("
    SELECT
    so.*,
    c.customer_code,
    c.full_name AS customer_name,
    c.phone AS customer_phone,
    c.email AS customer_email,
    c.address AS customer_address,
    w.warehouse_name,
    w.location AS warehouse_location,
    u.full_name AS created_by_name
    FROM sales_orders so
    INNER JOIN customers c ON c.id = so.customer_id
    INNER JOIN warehouses w ON w.id = so.warehouse_id
    LEFT JOIN users u ON u.id = so.created_by
    WHERE so.id = ?
    LIMIT 1
    ");

    $stmt->execute([$id]);
    $sale = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$sale) {
    http_response_code(404);
    exit('Sales order not found.');
    }

    $itemStmt = $pdo->prepare("
    SELECT
    si.*,
    p.sku,
    p.product_name,
    p.unit
    FROM sales_items si
    INNER JOIN products p ON p.id = si.product_id
    WHERE si.sales_id = ?
    ORDER BY si.id ASC
    ");

    $itemStmt->execute([$id]);
    $items = $itemStmt->fetchAll(PDO::FETCH_ASSOC);

    $total = (float) $sale['total_amount'];
    $paid = (float) $sale['amount_paid'];
    $remaining = max(0, $total - $paid);

    $paymentStatus = ucfirst(
    str_replace('_', ' ', $sale['payment_status'])
    );

    $salesStatus = ucfirst(
    str_replace('_', ' ', $sale['sales_status'])
    );

    function salesPrintStatusClass(string $status): string
    {
    return match ($status) {
    'confirmed', 'paid' => 'success',
    'draft', 'partial' => 'warning',
    'cancelled', 'unpaid' => 'danger',
    default => 'neutral'
    };
    }

    function salesPrintMoney($amount): string
    {
    return '$' . number_format((float) $amount, 2);
    }

    ?>

    <!DOCTYPE html>
    <html lang="en">
    <head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>
    Invoice <?= se($sale['invoice_number'] ?: $sale['sales_number']) ?> | SolarFlow
    </title>

    <style>
    * {
    box-sizing: border-box;
    }

    body {
    margin: 0;
    padding: 25px;
    background: #eef2f7;
    color: #1e293b;
    font-family: Arial, Helvetica, sans-serif;
    font-size: 12px;
    }

    .toolbar {
    max-width: 850px;
    margin: 0 auto 15px;
    display: flex;
    justify-content: flex-end;
    gap: 10px;
    }

    .btn {
    border: 0;
    border-radius: 6px;
    padding: 10px 16px;
    cursor: pointer;
    font-size: 13px;
    font-weight: 600;
    text-decoration: none;
    }

    .btn-print {
    background: #2563eb;
    color: #fff;
    }

    .btn-back {
    background: #e2e8f0;
    color: #334155;
    }

    .invoice {
    max-width: 850px;
    margin: auto;
    padding: 30px;
    background: #fff;
    border: 1px solid #e2e8f0;
    box-shadow: 0 3px 15px rgba(15, 23, 42, .06);
    }

    .invoice-header {
    display: flex;
    justify-content: space-between;
    gap: 20px;
    padding-bottom: 18px;
    border-bottom: 2px solid #2563eb;
    }

    .brand h1 {
    margin: 0 0 5px;
    color: #1d4ed8;
    font-size: 25px;
    }

    .brand p {
    margin: 0;
    color: #64748b;
    font-size: 11px;
    }

    .invoice-heading {
    text-align: right;
    }

    .invoice-heading h2 {
    margin: 0 0 7px;
    font-size: 23px;
    letter-spacing: 1px;
    }

    .invoice-heading p {
    margin: 3px 0;
    color: #64748b;
    }

    .status {
    display: inline-block;
    margin-top: 7px;
    padding: 5px 10px;
    border-radius: 20px;
    font-weight: 700;
    font-size: 10px;
    }

    .success {
    color: #166534;
    background: #dcfce7;
    }

    .warning {
    color: #92400e;
    background: #fef3c7;
    }

    .danger {
    color: #991b1b;
    background: #fee2e2;
    }

    .neutral {
    color: #475569;
    background: #e2e8f0;
    }

    .section {
    margin-top: 20px;
    }

    .section-title {
    margin: 0 0 10px;
    padding-bottom: 7px;
    border-bottom: 1px solid #e2e8f0;
    font-size: 12px;
    text-transform: uppercase;
    letter-spacing: .5px;
    color: #334155;
    }

    .info-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 25px;
    }

    .info-row {
    display: flex;
    justify-content: space-between;
    gap: 12px;
    padding: 5px 0;
    border-bottom: 1px solid #f1f5f9;
    }

    .info-row span {
    color: #64748b;
    }

    .info-row strong {
    text-align: right;
    overflow-wrap: anywhere;
    }

    table {
    width: 100%;
    border-collapse: collapse;
    }

    th {
    padding: 9px 8px;
    background: #f1f5f9;
    color: #475569;
    text-align: left;
    font-size: 10px;
    text-transform: uppercase;
    }

    td {
    padding: 9px 8px;
    border-bottom: 1px solid #e2e8f0;
    vertical-align: top;
    }

    .text-right {
    text-align: right;
    }

    .totals {
    width: 290px;
    max-width: 100%;
    margin: 12px 0 0 auto;
    }

    .total-row {
    display: flex;
    justify-content: space-between;
    padding: 5px 0;
    }

    .grand-total {
    margin-top: 5px;
    padding-top: 9px;
    border-top: 2px solid #334155;
    font-size: 15px;
    font-weight: 700;
    }

    .payment-grid {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 10px;
    }

    .payment-box {
    padding: 10px;
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    border-radius: 5px;
    }

    .payment-box span {
    display: block;
    color: #64748b;
    margin-bottom: 5px;
    font-size: 10px;
    }

    .payment-box strong {
    font-size: 14px;
    }

    .notes {
    white-space: pre-wrap;
    line-height: 1.5;
    color: #475569;
    }

    .footer {
    margin-top: 25px;
    padding-top: 12px;
    border-top: 1px solid #e2e8f0;
    text-align: center;
    color: #64748b;
    font-size: 10px;
    }

    @page {
    size: A4;
    margin: 10mm;
    }

    @media print {
    html, body {
    width: 100%;
    margin: 0;
    padding: 0;
    background: #fff;
    font-size: 10px;
    }

    .toolbar {
    display: none !important;
    }

    .invoice {
    width: 100%;
    max-width: none;
    margin: 0;
    padding: 0;
    border: 0;
    box-shadow: none;
    }

    .section,
    .info-grid,
    table,
    .payment-grid,
    .totals {
    break-inside: avoid;
    }

    th {
    print-color-adjust: exact;
    -webkit-print-color-adjust: exact;
    }

    .status,
    .payment-box {
    print-color-adjust: exact;
    -webkit-print-color-adjust: exact;
    }
    }

    @media (max-width: 600px) {
    body {
    padding: 10px;
    }

    .invoice {
    padding: 16px;
    }

    .invoice-header {
    flex-direction: column;
    }

    .invoice-heading {
    text-align: left;
    }

    .info-grid {
    grid-template-columns: 1fr;
    gap: 12px;
    }

    .payment-grid {
    grid-template-columns: 1fr;
    }
    }
    </style>
    </head>

    <body>

    <div class="toolbar">
    <a class="btn btn-back" href="view.php?id=<?= (int) $sale['id'] ?>">
    Back to Sales Order
    </a>

    <button class="btn btn-print" type="button" onclick="window.print()">
    Print Invoice
    </button>
    </div>

    <main class="invoice">

    <header class="invoice-header">

    <div class="brand">
    <h1>SolarFlow</h1>
    <p>Solar & Energy Management System</p>
    <p>Sales Invoice</p>
    </div>

    <div class="invoice-heading">
    <h2>INVOICE</h2>

    <p>
    <strong>Invoice:</strong>
    <?= se($sale['invoice_number'] ?: 'Not assigned') ?>
    </p>

    <p>
    <strong>Order:</strong>
    <?= se($sale['sales_number']) ?>
    </p>

    <p>
    <strong>Date:</strong>
    <?= se($sale['sales_date']) ?>
    </p>

    <span class="status <?= salesPrintStatusClass($sale['sales_status']) ?>">
    <?= se($salesStatus) ?>
    </span>
    </div>

    </header>

    <section class="section">

    <div class="info-grid">

    <div>
    <h3 class="section-title">Bill To</h3>

    <div class="info-row">
    <span>Customer</span>
    <strong><?= se($sale['customer_name']) ?></strong>
    </div>

    <div class="info-row">
    <span>Customer Code</span>
    <strong><?= se($sale['customer_code']) ?></strong>
    </div>

    <div class="info-row">
    <span>Phone</span>
    <strong><?= se($sale['customer_phone'] ?: '—') ?></strong>
    </div>

    <div class="info-row">
    <span>Email</span>
    <strong><?= se($sale['customer_email'] ?: '—') ?></strong>
    </div>

    <div class="info-row">
    <span>Address</span>
    <strong><?= se($sale['customer_address'] ?: '—') ?></strong>
    </div>
    </div>

    <div>
    <h3 class="section-title">Order Information</h3>

    <div class="info-row">
    <span>Warehouse</span>
    <strong><?= se($sale['warehouse_name']) ?></strong>
    </div>

    <div class="info-row">
    <span>Location</span>
    <strong><?= se($sale['warehouse_location'] ?: '—') ?></strong>
    </div>

    <div class="info-row">
    <span>Created By</span>
    <strong><?= se($sale['created_by_name'] ?: 'System') ?></strong>
    </div>

    <div class="info-row">
    <span>Created At</span>
    <strong><?= se($sale['created_at']) ?></strong>
    </div>
    </div>

    </div>

    </section>

    <section class="section">

    <h3 class="section-title">Products & Services</h3>

    <table>
    <thead>
    <tr>
    <th style="width: 30px;">#</th>
    <th>Product</th>
    <th>SKU</th>
    <th class="text-right">Quantity</th>
    <th class="text-right">Unit Price</th>
    <th class="text-right">Total</th>
    </tr>
    </thead>

    <tbody>

    <?php if (!$items): ?>

    <tr>
    <td colspan="6">No products found.</td>
    </tr>

    <?php else: ?>

    <?php foreach ($items as $index => $item): ?>

    <tr>
    <td><?= $index + 1 ?></td>

    <td>
    <strong><?= se($item['product_name']) ?></strong>
    </td>

    <td><?= se($item['sku']) ?></td>

    <td class="text-right">
    <?= number_format((float) $item['quantity'], 2) ?>
    <?= se($item['unit']) ?>
    </td>

    <td class="text-right">
    <?= salesPrintMoney($item['unit_price']) ?>
    </td>

    <td class="text-right">
    <strong>
    <?= salesPrintMoney($item['line_total']) ?>
    </strong>
    </td>
    </tr>

    <?php endforeach; ?>

    <?php endif; ?>

    </tbody>
    </table>

    <div class="totals">

    <div class="total-row">
    <span>Subtotal</span>
    <strong><?= salesPrintMoney($sale['subtotal']) ?></strong>
    </div>

    <div class="total-row">
    <span>Discount</span>
    <strong><?= salesPrintMoney($sale['discount']) ?></strong>
    </div>

    <div class="total-row">
    <span>Tax</span>
    <strong><?= salesPrintMoney($sale['tax_amount']) ?></strong>
    </div>

    <div class="total-row grand-total">
    <span>Grand Total</span>
    <strong><?= salesPrintMoney($total) ?></strong>
    </div>

    </div>

    </section>

    <section class="section">

    <h3 class="section-title">Payment Summary</h3>

    <div class="payment-grid">

    <div class="payment-box">
    <span>Total Amount</span>
    <strong><?= salesPrintMoney($total) ?></strong>
    </div>

    <div class="payment-box">
    <span>Amount Paid</span>
    <strong><?= salesPrintMoney($paid) ?></strong>
    </div>

    <div class="payment-box">
    <span>Outstanding Balance</span>
    <strong><?= salesPrintMoney($remaining) ?></strong>
    </div>

    </div>

    <div class="info-row" style="margin-top: 10px;">
    <span>Payment Status</span>
    <strong>
    <span class="status <?= salesPrintStatusClass($sale['payment_status']) ?>">
    <?= se($paymentStatus) ?>
    </span>
    </strong>
    </div>

    </section>

    <?php if (!empty($sale['notes'])): ?>

    <section class="section">
    <h3 class="section-title">Additional Notes</h3>
    <div class="notes"><?= se($sale['notes']) ?></div>
    </section>

    <?php endif; ?>

    <footer class="footer">
    Thank you for your business.
    <br>
    Generated by SolarFlow
    </footer>

    </main>

    </body>
    </html>
