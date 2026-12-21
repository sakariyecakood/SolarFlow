
<?php

require_once __DIR__ . '/common.php';

sf_require_permission($pdo, 'sales.manage');

$errors = [];

$customers = $pdo->query("
    SELECT id, full_name, customer_code, phone
    FROM customers
    ORDER BY full_name ASC
")->fetchAll(PDO::FETCH_ASSOC);

$warehouses = $pdo->query("
    SELECT id, warehouse_name, location
    FROM warehouses
    ORDER BY warehouse_name ASC
")->fetchAll(PDO::FETCH_ASSOC);

$products = $pdo->query("
    SELECT id, product_name, sku, category, unit, selling_price
    FROM products
    WHERE product_status = 'active'
    ORDER BY product_name ASC
")->fetchAll(PDO::FETCH_ASSOC);

$form = [
    'customer_id' => '',
    'warehouse_id' => '',
    'sales_date' => date('Y-m-d'),
    'discount' => '0.00',
    'tax_amount' => '0.00',
    'notes' => ''
];

$items = [[
    'product_id' => '',
    'quantity' => '1.00',
    'unit_price' => ''
]];

/*
|--------------------------------------------------------------------------
| Validation Helpers
|--------------------------------------------------------------------------
*/

function saleCreateIsDecimal($value): bool
{
    return is_string($value)
        && preg_match('/^\d{1,9}(\.\d{1,2})?$/', $value) === 1;
}

function saleCreateMoneyCents(string $value): int
{
    return (int) round((float) $value * 100);
}

/*
|--------------------------------------------------------------------------
| Handle Form Submission
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    foreach (array_keys($form) as $key) {
        if (isset($_POST[$key]) && is_string($_POST[$key])) {
            $form[$key] = trim($_POST[$key]);
        }
    }

    /*
    |--------------------------------------------------------------------------
    | CSRF
    |--------------------------------------------------------------------------
    */

    if (!verifySalesCsrf($_POST['csrf_token'] ?? '')) {
        $errors[] = 'Your session has expired. Please refresh and try again.';
    }

    /*
    |--------------------------------------------------------------------------
    | Read Submitted Items
    |--------------------------------------------------------------------------
    */

    $postedItems = $_POST['items'] ?? [];
    $items = [];

    if (!is_array($postedItems)) {
        $errors[] = 'Invalid product information.';
    } else {

        if (count($postedItems) > 100) {
            $errors[] = 'A sales order cannot contain more than 100 product rows.';
        }

        foreach (array_slice($postedItems, 0, 100) as $item) {

            if (!is_array($item)) {
                $errors[] = 'Invalid product row.';
                continue;
            }

            $items[] = [
                'product_id' => is_string($item['product_id'] ?? null)
                    ? trim($item['product_id'])
                    : '',
                'quantity' => is_string($item['quantity'] ?? null)
                    ? trim($item['quantity'])
                    : '',
                'unit_price' => is_string($item['unit_price'] ?? null)
                    ? trim($item['unit_price'])
                    : ''
            ];
        }
    }

    if (!$items) {
        $items[] = [
            'product_id' => '',
            'quantity' => '1.00',
            'unit_price' => ''
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Validate Customer And Warehouse
    |--------------------------------------------------------------------------
    */

    $customerId = filter_var(
        $form['customer_id'],
        FILTER_VALIDATE_INT
    );

    $warehouseId = filter_var(
        $form['warehouse_id'],
        FILTER_VALIDATE_INT
    );

    if (!$customerId || $customerId < 1) {
        $errors[] = 'Please select a valid customer.';
    }

    if (!$warehouseId || $warehouseId < 1) {
        $errors[] = 'Please select a valid warehouse.';
    }

    /*
    |--------------------------------------------------------------------------
    | Validate Date
    |--------------------------------------------------------------------------
    */

    $dateObject = DateTime::createFromFormat(
        '!Y-m-d',
        $form['sales_date']
    );

    if (
        !$dateObject ||
        $dateObject->format('Y-m-d') !== $form['sales_date']
    ) {
        $errors[] = 'Please enter a valid sales date.';
    } elseif ($form['sales_date'] > date('Y-m-d')) {
        $errors[] = 'Sales date cannot be in the future.';
    }

    /*
    |--------------------------------------------------------------------------
    | Validate Discount And Tax
    |--------------------------------------------------------------------------
    */

    if (!saleCreateIsDecimal($form['discount'])) {
        $errors[] = 'Enter a valid discount amount.';
    }

    if (!saleCreateIsDecimal($form['tax_amount'])) {
        $errors[] = 'Enter a valid tax amount.';
    }

    if (strlen($form['notes']) > 5000) {
        $errors[] = 'Notes cannot exceed 5000 characters.';
    }

    /*
    |--------------------------------------------------------------------------
    | Validate Products And Calculate Subtotal
    |--------------------------------------------------------------------------
    */

    $validItems = [];
    $subtotalCents = 0;
    $maximumCents = 999999999999;

    foreach ($items as $index => $item) {

        $productId = filter_var(
            $item['product_id'],
            FILTER_VALIDATE_INT
        );

        $quantity = $item['quantity'];
        $unitPrice = $item['unit_price'];

        if (!$productId || $productId < 1) {
            $errors[] = 'Please select a product on row ' . ($index + 1) . '.';
            continue;
        }

        if (
            !saleCreateIsDecimal($quantity) ||
            (float) $quantity <= 0
        ) {
            $errors[] = 'Enter a valid quantity on row ' . ($index + 1) . '.';
            continue;
        }

        if (!saleCreateIsDecimal($unitPrice)) {
            $errors[] = 'Enter a valid unit price on row ' . ($index + 1) . '.';
            continue;
        }

        $quantityValue = round((float) $quantity, 2);
        $priceValue = round((float) $unitPrice, 2);

        $lineCents = (int) round(
            $quantityValue * $priceValue * 100
        );

        if ($lineCents < 0 || $lineCents > $maximumCents) {
            $errors[] = 'The line total is too large on row ' . ($index + 1) . '.';
            continue;
        }

        if ($subtotalCents > $maximumCents - $lineCents) {
            $errors[] = 'Sales subtotal is too large.';
            continue;
        }

        $subtotalCents += $lineCents;

        $validItems[] = [
            'product_id' => $productId,
            'quantity' => $quantityValue,
            'unit_price' => $priceValue,
            'line_total' => $lineCents / 100
        ];
    }

    if (!$validItems) {
        $errors[] = 'Add at least one valid product.';
    }

    /*
    |--------------------------------------------------------------------------
    | Calculate Order Total
    |--------------------------------------------------------------------------
    */

    $discountCents = saleCreateIsDecimal($form['discount'])
        ? saleCreateMoneyCents($form['discount'])
        : 0;

    $taxCents = saleCreateIsDecimal($form['tax_amount'])
        ? saleCreateMoneyCents($form['tax_amount'])
        : 0;

    if ($discountCents > $subtotalCents) {
        $errors[] = 'Discount cannot exceed the subtotal.';
    }

    $totalCents = max(
        0,
        $subtotalCents - min($discountCents, $subtotalCents) + $taxCents
    );

    if ($totalCents > $maximumCents) {
        $errors[] = 'Sales total is too large.';
    }

    /*
    |--------------------------------------------------------------------------
    | Save Draft Transaction
    |--------------------------------------------------------------------------
    */

    if (!$errors) {

        try {

            $pdo->beginTransaction();

            $customerStmt = $pdo->prepare("
                SELECT id
                FROM customers
                WHERE id = ?
                LIMIT 1
                FOR UPDATE
            ");

            $customerStmt->execute([$customerId]);

            if (!$customerStmt->fetchColumn()) {
                throw new RuntimeException('Selected customer was not found.');
            }

            $warehouseStmt = $pdo->prepare("
                SELECT id
                FROM warehouses
                WHERE id = ?
                LIMIT 1
                FOR UPDATE
            ");

            $warehouseStmt->execute([$warehouseId]);

            if (!$warehouseStmt->fetchColumn()) {
                throw new RuntimeException('Selected warehouse was not found.');
            }

            $productStmt = $pdo->prepare("
                SELECT id
                FROM products
                WHERE id = ?
                  AND product_status = 'active'
                LIMIT 1
                FOR UPDATE
            ");

            foreach ($validItems as $item) {

                $productStmt->execute([
                    $item['product_id']
                ]);

                if (!$productStmt->fetchColumn()) {
                    throw new RuntimeException(
                        'One of the selected products is unavailable.'
                    );
                }
            }

            $salesNumber = generateSalesNumber();

            $insertSale = $pdo->prepare("
                INSERT INTO sales_orders (
                    sales_number,
                    customer_id,
                    warehouse_id,
                    sales_date,
                    subtotal,
                    discount,
                    tax_amount,
                    total_amount,
                    amount_paid,
                    payment_status,
                    sales_status,
                    notes,
                    created_by
                ) VALUES (
                    ?, ?, ?, ?, ?, ?, ?, ?,
                    0, 'unpaid', 'draft', ?, ?
                )
            ");

            $insertSale->execute([
                $salesNumber,
                $customerId,
                $warehouseId,
                $form['sales_date'],
                $subtotalCents / 100,
                $discountCents / 100,
                $taxCents / 100,
                $totalCents / 100,
                $form['notes'] !== '' ? $form['notes'] : null,
                $_SESSION['user_id']
            ]);

            $salesId = (int) $pdo->lastInsertId();

            $insertItem = $pdo->prepare("
                INSERT INTO sales_items (
                    sales_id,
                    product_id,
                    quantity,
                    unit_price,
                    unit_cost,
                    line_total
                ) VALUES (?, ?, ?, ?, NULL, ?)
            ");

            foreach ($validItems as $item) {

                $insertItem->execute([
                    $salesId,
                    $item['product_id'],
                    $item['quantity'],
                    $item['unit_price'],
                    $item['line_total']
                ]);
            }

            $pdo->commit();

            salesFlash(
                'success',
                'Sales order created successfully as a draft.'
            );

            salesRedirect('view.php?id=' . $salesId);

        } catch (Throwable $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log(
                'SolarFlow Create Sale Error: ' . $e->getMessage()
            );

            $errors[] = $e instanceof RuntimeException
                ? $e->getMessage()
                : 'Unable to create the sales order. Please try again.';
        }
    }
}

?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Create Sale | SolarFlow</title>

<style>
* {
    box-sizing: border-box;
}

body {
    margin: 0;
    padding: 25px;
    background: #f4f6f9;
    color: #1f2937;
    font-family: Arial, sans-serif;
}

.container {
    max-width: 1100px;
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
    margin: 0;
    font-size: 25px;
}

.card {
    background: #fff;
    padding: 24px;
    border-radius: 10px;
    margin-bottom: 20px;
    box-shadow: 0 2px 10px rgba(0,0,0,.04);
}

.grid {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 18px;
}

label {
    display: block;
    font-weight: 600;
    margin-bottom: 7px;
}

input, select, textarea {
    width: 100%;
    padding: 11px;
    border: 1px solid #d1d5db;
    border-radius: 6px;
    font-size: 14px;
    background: #fff;
}

textarea {
    min-height: 90px;
    resize: vertical;
}

.table-wrap {
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
    min-width: 650px;
}

th, td {
    padding: 12px 8px;
    border-bottom: 1px solid #e5e7eb;
    text-align: left;
}

th {
    background: #f8fafc;
}

.totals {
    max-width: 400px;
    margin-left: auto;
    margin-top: 20px;
}

.total-row {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    padding: 9px 0;
}

.total-row input {
    max-width: 170px;
}

.grand-total {
    font-size: 20px;
    font-weight: bold;
    border-top: 2px solid #e5e7eb;
    margin-top: 8px;
    padding-top: 14px;
}

.btn {
    display: inline-block;
    border: 0;
    border-radius: 6px;
    padding: 11px 17px;
    cursor: pointer;
    text-decoration: none;
    font-size: 14px;
    font-weight: 600;
}

.btn-primary {
    background: #2563eb;
    color: white;
}

.btn-secondary {
    background: #e5e7eb;
    color: #1f2937;
}

.btn-danger {
    background: #fee2e2;
    color: #991b1b;
}

.btn:disabled {
    opacity: .5;
    cursor: not-allowed;
}

.actions {
    display: flex;
    justify-content: space-between;
    gap: 12px;
    flex-wrap: wrap;
}

.error-box {
    background: #fee2e2;
    color: #991b1b;
    border: 1px solid #fecaca;
    padding: 15px;
    border-radius: 7px;
    margin-bottom: 18px;
}

.error-box ul {
    margin-bottom: 0;
}

.muted {
    color: #6b7280;
    font-size: 13px;
}

@media (max-width: 650px) {
    body {
        padding: 12px;
    }

    .grid {
        grid-template-columns: 1fr;
    }

    .card {
        padding: 16px;
    }
}
</style>
</head>

<body>

<div class="container">

    <div class="header">
        <div>
            <h1>Create Sales Order</h1>
            <p class="muted">Create a new customer sales order.</p>
        </div>

        <a href="index.php" class="btn btn-secondary">
            Back to Sales
        </a>
    </div>

    <?php if ($errors): ?>
        <div class="error-box">
            <strong>Please correct the following:</strong>
            <ul>
                <?php foreach ($errors as $error): ?>
                    <li><?= se($error) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <?php if (!$customers || !$warehouses || !$products): ?>
        <div class="error-box">
            The form needs at least one customer, warehouse and active product.
            Please add the missing records before creating a sale.
        </div>
    <?php endif; ?>

    <form method="POST" id="salesForm">

        <input
            type="hidden"
            name="csrf_token"
            value="<?= se(salesCsrfToken()) ?>"
        >

        <div class="card">

            <h3>Sales Information</h3>

            <div class="grid">

                <div>
                    <label>Customer *</label>

                    <select name="customer_id" required>
                        <option value="">Select customer</option>

                        <?php foreach ($customers as $customer): ?>
                            <option
                                value="<?= (int) $customer['id'] ?>"
                                <?= (string) $form['customer_id'] === (string) $customer['id'] ? 'selected' : '' ?>
                            >
                                <?= se($customer['full_name']) ?>
                                (<?= se($customer['customer_code']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div>
                    <label>Warehouse *</label>

                    <select name="warehouse_id" required>
                        <option value="">Select warehouse</option>

                        <?php foreach ($warehouses as $warehouse): ?>
                            <option
                                value="<?= (int) $warehouse['id'] ?>"
                                <?= (string) $form['warehouse_id'] === (string) $warehouse['id'] ? 'selected' : '' ?>
                            >
                                <?= se($warehouse['warehouse_name']) ?>
                                <?= $warehouse['location'] ? ' - ' . se($warehouse['location']) : '' ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div>
                    <label>Sales Date *</label>

                    <input
                        type="date"
                        name="sales_date"
                        max="<?= date('Y-m-d') ?>"
                        value="<?= se($form['sales_date']) ?>"
                        required
                    >
                </div>

            </div>
        </div>

        <div class="card">

            <h3>Products</h3>

            <div class="table-wrap">

                <table>
                    <thead>
                        <tr>
                            <th style="width:42%">Product</th>
                            <th>Quantity</th>
                            <th>Unit Price ($)</th>
                            <th>Line Total ($)</th>
                            <th>Action</th>
                        </tr>
                    </thead>

                    <tbody id="itemsBody">

                    <?php foreach ($items as $index => $item): ?>

                        <tr class="item-row">

                            <td>
                                <select
                                    name="items[<?= (int) $index ?>][product_id]"
                                    class="product-select"
                                    required
                                >
                                    <option value="">Select product</option>

                                    <?php foreach ($products as $product): ?>
                                        <option
                                            value="<?= (int) $product['id'] ?>"
                                            data-price="<?= se($product['selling_price']) ?>"
                                            <?= (string) $item['product_id'] === (string) $product['id'] ? 'selected' : '' ?>
                                        >
                                            <?= se($product['product_name']) ?>
                                            (<?= se($product['sku']) ?>)
                                        </option>
                                    <?php endforeach; ?>

                                </select>
                            </td>

                            <td>
                                <input
                                    type="number"
                                    name="items[<?= (int) $index ?>][quantity]"
                                    class="quantity"
                                    min="0.01"
                                    max="999999999"
                                    step="0.01"
                                    value="<?= se($item['quantity']) ?>"
                                    required
                                >
                            </td>

                            <td>
                                <input
                                    type="number"
                                    name="items[<?= (int) $index ?>][unit_price]"
                                    class="unit-price"
                                    min="0"
                                    max="999999999"
                                    step="0.01"
                                    value="<?= se($item['unit_price']) ?>"
                                    required
                                >
                            </td>

                            <td>
                                <strong class="line-total">0.00</strong>
                            </td>

                            <td>
                                <button
                                    type="button"
                                    class="btn btn-danger remove-row"
                                >
                                    Remove
                                </button>
                            </td>

                        </tr>

                    <?php endforeach; ?>

                    </tbody>
                </table>

            </div>

            <br>

            <button
                type="button"
                class="btn btn-secondary"
                id="addItem"
            >
                + Add Product
            </button>

            <div class="totals">

                <div class="total-row">
                    <span>Subtotal</span>
                    <strong id="subtotalDisplay">$0.00</strong>
                </div>

                <div class="total-row">
                    <label for="discount">Discount ($)</label>
                    <input
                        type="number"
                        id="discount"
                        name="discount"
                        min="0"
                        step="0.01"
                        value="<?= se($form['discount']) ?>"
                    >
                </div>

                <div class="total-row">
                    <label for="tax_amount">Tax ($)</label>
                    <input
                        type="number"
                        id="tax_amount"
                        name="tax_amount"
                        min="0"
                        step="0.01"
                        value="<?= se($form['tax_amount']) ?>"
                    >
                </div>

                <div class="total-row grand-total">
                    <span>Total</span>
                    <strong id="grandTotal">$0.00</strong>
                </div>

            </div>
        </div>

        <div class="card">

            <h3>Additional Information</h3>

            <label>Notes</label>

            <textarea
                name="notes"
                maxlength="5000"
                placeholder="Add any notes about this sale..."
            ><?= se($form['notes']) ?></textarea>

            <p class="muted">
                This order will be saved as a draft. Stock will only be
                deducted when the order is confirmed.
            </p>

        </div>

        <div class="actions">

            <a href="index.php" class="btn btn-secondary">
                Cancel
            </a>

            <button
                type="submit"
                class="btn btn-primary"
                <?= (!$customers || !$warehouses || !$products) ? 'disabled' : '' ?>
            >
                Save Sales Draft
            </button>

        </div>

    </form>

</div>

<script>
(function () {

    const itemsBody = document.getElementById('itemsBody');
    const addItemButton = document.getElementById('addItem');

    let nextIndex = <?= count($items) ?>;

    const productOptions = <?= json_encode(
        array_map(function ($product) {
            return [
                'id' => (int) $product['id'],
                'name' => $product['product_name'],
                'sku' => $product['sku'],
                'price' => $product['selling_price']
            ];
        }, $products),
        JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP
    ) ?>;

    function money(value) {
        return '$' + Number(value || 0).toFixed(2);
    }

    function calculateTotals() {

        let subtotal = 0;

        document.querySelectorAll('.item-row').forEach(row => {

            const quantity = parseFloat(
                row.querySelector('.quantity').value
            ) || 0;

            const price = parseFloat(
                row.querySelector('.unit-price').value
            ) || 0;

            const lineTotal = quantity * price;

            row.querySelector('.line-total').textContent =
                lineTotal.toFixed(2);

            subtotal += lineTotal;
        });

        const discount = parseFloat(
            document.getElementById('discount').value
        ) || 0;

        const tax = parseFloat(
            document.getElementById('tax_amount').value
        ) || 0;

        const total = Math.max(0, subtotal - discount + tax);

        document.getElementById('subtotalDisplay').textContent =
            money(subtotal);

        document.getElementById('grandTotal').textContent =
            money(total);
    }

    function bindRow(row) {

        const productSelect = row.querySelector('.product-select');
        const quantityInput = row.querySelector('.quantity');
        const priceInput = row.querySelector('.unit-price');
        const removeButton = row.querySelector('.remove-row');

        productSelect.addEventListener('change', function () {

            const option = this.options[this.selectedIndex];

            if (option && option.dataset.price !== undefined) {
                priceInput.value = option.dataset.price;
            }

            calculateTotals();
        });

        quantityInput.addEventListener('input', calculateTotals);
        priceInput.addEventListener('input', calculateTotals);

        removeButton.addEventListener('click', function () {

            if (itemsBody.querySelectorAll('.item-row').length <= 1) {
                alert('At least one product row is required.');
                return;
            }

            row.remove();
            calculateTotals();
        });
    }

    function addRow() {

        if (itemsBody.querySelectorAll('.item-row').length >= 100) {
            alert('Maximum 100 product rows are allowed.');
            return;
        }

        const index = nextIndex++;

        const row = document.createElement('tr');
        row.className = 'item-row';

        const select = document.createElement('select');
        select.name = `items[${index}][product_id]`;
        select.className = 'product-select';
        select.required = true;

        const placeholder = document.createElement('option');
        placeholder.value = '';
        placeholder.textContent = 'Select product';
        select.appendChild(placeholder);

        productOptions.forEach(product => {

            const option = document.createElement('option');

            option.value = product.id;
            option.dataset.price = product.price;
            option.textContent = product.name + ' (' + product.sku + ')';

            select.appendChild(option);
        });

        const quantity = document.createElement('input');
        quantity.type = 'number';
        quantity.name = `items[${index}][quantity]`;
        quantity.className = 'quantity';
        quantity.min = '0.01';
        quantity.max = '999999999';
        quantity.step = '0.01';
        quantity.value = '1.00';
        quantity.required = true;

        const price = document.createElement('input');
        price.type = 'number';
        price.name = `items[${index}][unit_price]`;
        price.className = 'unit-price';
        price.min = '0';
        price.max = '999999999';
        price.step = '0.01';
        price.value = '';
        price.required = true;

        const total = document.createElement('strong');
        total.className = 'line-total';
        total.textContent = '0.00';

        const remove = document.createElement('button');
        remove.type = 'button';
        remove.className = 'btn btn-danger remove-row';
        remove.textContent = 'Remove';

        const cells = [
            document.createElement('td'),
            document.createElement('td'),
            document.createElement('td'),
            document.createElement('td'),
            document.createElement('td')
        ];

        cells[0].appendChild(select);
        cells[1].appendChild(quantity);
        cells[2].appendChild(price);
        cells[3].appendChild(total);
        cells[4].appendChild(remove);

        cells.forEach(cell => row.appendChild(cell));

        itemsBody.appendChild(row);

        bindRow(row);
        calculateTotals();
    }

    document.querySelectorAll('.item-row').forEach(bindRow);

    addItemButton.addEventListener('click', addRow);

    document.getElementById('discount')
        .addEventListener('input', calculateTotals);

    document.getElementById('tax_amount')
        .addEventListener('input', calculateTotals);

    calculateTotals();

})();
</script>

</body>
</html>
