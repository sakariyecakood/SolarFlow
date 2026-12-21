
    <?php

    require_once __DIR__ . "/common.php";

    $id = filter_input(INPUT_GET, "id", FILTER_VALIDATE_INT);

    if (!$id || $id < 1) {
    purchaseRedirect("index.php");
    }

    $stmt = $pdo->prepare("
    SELECT
    po.*,
    s.company_name,
    s.supplier_code,
    s.contact_person,
    s.phone,
    w.warehouse_name
    FROM purchase_orders po
    INNER JOIN suppliers s ON s.id = po.supplier_id
    INNER JOIN warehouses w ON w.id = po.warehouse_id
    WHERE po.id = ?
    ");

    $stmt->execute([$id]);
    $purchase = $stmt->fetch();

    if (!$purchase) {
    http_response_code(404);
    exit("Purchase record not found.");
    }

    $itemStmt = $pdo->prepare("
    SELECT
    pi.*,
    p.product_name,
    p.sku,
    p.unit
    FROM purchase_items pi
    INNER JOIN products p ON p.id = pi.product_id
    WHERE pi.purchase_id = ?
    ORDER BY pi.id ASC
    ");

    $itemStmt->execute([$id]);
    $items = $itemStmt->fetchAll();

    $successMessage = $_SESSION["purchase_success"] ?? "";
    $errorMessage = $_SESSION["purchase_error"] ?? "";

    unset($_SESSION["purchase_success"], $_SESSION["purchase_error"]);

    $canManagePurchases = sf_can($pdo, "purchases.manage");

    ?>

    <!DOCTYPE html>
    <html lang="en">
    <head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Purchase Details | SolarFlow</title>
    <style>
    *{box-sizing:border-box}
    body{margin:0;padding:30px 20px;background:#f4f7fb;color:#1e293b;font-family:Arial,sans-serif}
    .container{max-width:1100px;margin:auto}
    .back{display:inline-block;margin-bottom:20px;color:#2563eb;text-decoration:none;font-weight:600}
    .card{background:white;border:1px solid #e2e8f0;border-radius:10px;padding:23px;margin-bottom:20px}
    .header{display:flex;justify-content:space-between;gap:15px;align-items:flex-start}
    h1{margin:0 0 8px;font-size:26px}
    .muted{color:#64748b;font-size:14px}
    .status{display:inline-block;padding:6px 11px;border-radius:20px;font-size:12px;font-weight:700;text-transform:capitalize}
    .draft{background:#fef3c7;color:#92400e}
    .received{background:#dcfce7;color:#166534}
    .cancelled{background:#fee2e2;color:#991b1b}
    .grid{display:grid;grid-template-columns:repeat(2,1fr);gap:18px}
    .info label{display:block;color:#64748b;font-size:12px;margin-bottom:6px}
    .info strong{font-size:14px}
    table{width:100%;border-collapse:collapse;min-width:650px}
    th,td{padding:13px 10px;border-bottom:1px solid #e2e8f0;text-align:left;font-size:13px}
    th{background:#f8fafc;color:#475569}
    .table-wrap{overflow-x:auto}
    .total{margin-left:auto;max-width:320px;line-height:2;font-size:14px}
    .total strong{float:right}
    .actions{display:flex;gap:10px;flex-wrap:wrap;margin-top:20px}
    button,.btn{padding:12px 16px;border:0;border-radius:7px;font-size:13px;font-weight:600;cursor:pointer;text-decoration:none}
    .primary{background:#2563eb;color:white}
    .danger{background:#fee2e2;color:#991b1b}
    .notice{padding:13px 16px;border-radius:8px;margin-bottom:18px}
    .success{background:#f0fdf4;color:#166534}
    .error{background:#fef2f2;color:#991b1b}
    @media(max-width:650px){body{padding:20px 12px}.grid{grid-template-columns:1fr}.header{flex-direction:column}.card{padding:16px}}
    </style>
    </head>
    <body>
    <div class="container">

    <a class="back" href="index.php">&larr; Back to Purchases</a>

    <?php if ($successMessage): ?>
    <div class="notice success"><?= pe($successMessage) ?></div>
    <?php endif; ?>

    <?php if ($errorMessage): ?>
    <div class="notice error"><?= pe($errorMessage) ?></div>
    <?php endif; ?>

    <div class="card">
    <div class="header">
    <div>
    <h1><?= pe($purchase["purchase_number"]) ?></h1>
    <p class="muted">Purchase details and supplier invoice record.</p>
    </div>
    <span class="status <?= pe($purchase["purchase_status"]) ?>">
    <?= pe($purchase["purchase_status"]) ?>
    </span>
    </div>
    </div>

    <div class="card">
    <h3>Supplier and Purchase Information</h3>
    <div class="grid">
    <div class="info"><label>Supplier</label><strong><?= pe($purchase["company_name"]) ?></strong></div>
    <div class="info"><label>Supplier Code</label><strong><?= pe($purchase["supplier_code"]) ?></strong></div>
    <div class="info"><label>Contact Person</label><strong><?= pe($purchase["contact_person"] ?: "—") ?></strong></div>
    <div class="info"><label>Supplier Phone</label><strong><?= pe($purchase["phone"]) ?></strong></div>
    <div class="info"><label>Warehouse</label><strong><?= pe($purchase["warehouse_name"]) ?></strong></div>
    <div class="info"><label>Purchase Date</label><strong><?= pe($purchase["purchase_date"]) ?></strong></div>
    <div class="info"><label>Supplier Invoice</label><strong><?= pe($purchase["supplier_invoice"] ?: "—") ?></strong></div>
    <div class="info"><label>Payment Status</label><strong><?= pe(ucfirst($purchase["payment_status"])) ?></strong></div>
    </div>
    </div>

    <div class="card">
    <h3>Purchased Products</h3>
    <div class="table-wrap">
    <table>
    <thead>
    <tr>
    <th>Product</th>
    <th>SKU</th>
    <th>Quantity</th>
    <th>Unit Cost</th>
    <th>Line Total</th>
    </tr>
    </thead>
    <tbody>
    <?php foreach ($items as $item): ?>
    <tr>
    <td><strong><?= pe($item["product_name"]) ?></strong></td>
    <td><?= pe($item["sku"]) ?></td>
    <td><?= number_format((float)$item["quantity"], 2) ?> <?= pe($item["unit"]) ?></td>
    <td>$<?= number_format((float)$item["unit_cost"], 2) ?></td>
    <td>$<?= number_format((float)$item["line_total"], 2) ?></td>
    </tr>
    <?php endforeach; ?>
    </tbody>
    </table>
    </div>

    <div class="total">
    <div>Subtotal <strong>$<?= number_format((float)$purchase["subtotal"], 2) ?></strong></div>
    <div>Discount <strong>$<?= number_format((float)$purchase["discount"], 2) ?></strong></div>
    <div>Tax <strong>$<?= number_format((float)$purchase["tax_amount"], 2) ?></strong></div>
    <hr>
    <div><strong>Total: $<?= number_format((float)$purchase["total_amount"], 2) ?></strong></div>
    </div>
    </div>

    <div class="card">
    <h3>Notes</h3>
    <p class="muted"><?= nl2br(pe($purchase["notes"] ?: "No additional notes.")) ?></p>

    <?php if ($purchase["purchase_status"] === "draft" && $canManagePurchases): ?>
    <div class="actions">
    <form method="POST" action="receive.php" onsubmit="return confirm('Confirm that all items have physically arrived at the selected warehouse? Stock will be increased.');">
    <input type="hidden" name="csrf_token" value="<?= pe(purchaseCsrfToken()) ?>">
    <input type="hidden" name="id" value="<?= (int)$purchase["id"] ?>">
    <button class="primary" type="submit">Receive Purchase</button>
    </form>

    <form method="POST" action="cancel.php" onsubmit="return confirm('Cancel this draft purchase?');">
    <input type="hidden" name="csrf_token" value="<?= pe(purchaseCsrfToken()) ?>">
    <input type="hidden" name="id" value="<?= (int)$purchase["id"] ?>">
    <button class="danger" type="submit">Cancel Draft</button>
    </form>
    </div>
    <?php elseif ($purchase["purchase_status"] === "draft"): ?>
    <p class="muted">You can view this draft, but you do not have permission to receive or cancel it.</p>
    <?php elseif ($purchase["purchase_status"] === "received"): ?>
    <p class="muted">Received on: <?= pe($purchase["received_at"] ?: "Date not available") ?></p>
    <p class="muted">This purchase has already updated stock and cannot be received again.</p>
    <?php else: ?>
    <p class="muted">This purchase has been cancelled. It did not update stock.</p>
    <?php endif; ?>

    </div>
    </div>
    </body>
    </html>
