
<?php
session_start();

if (!isset($_SESSION["user_id"])) {
    header("Location: ../../auth/login.php");
    exit;
}

require_once __DIR__ . "/../../config/database.php";
require_once __DIR__ . "/../../config/permissions.php";
sf_require_permission($pdo, 'inventory.create');

function e($value)
{
    return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8");
}

if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$errors = [];

$sku = "";
$product_name = "";
$category = "";
$brand = "";
$unit = "";
$purchase_price = "";
$selling_price = "";
$minimum_stock = "";
$product_status = "active";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (
        !isset($_POST["csrf_token"]) ||
        !hash_equals($_SESSION["csrf_token"], $_POST["csrf_token"])
    ) {
        $errors[] = "Security validation failed. Please refresh the page.";
    }

    $sku = trim($_POST["sku"] ?? "");
    $product_name = trim($_POST["product_name"] ?? "");
    $category = trim($_POST["category"] ?? "");
    $brand = trim($_POST["brand"] ?? "");
    $unit = trim($_POST["unit"] ?? "");
    $purchase_price = trim($_POST["purchase_price"] ?? "");
    $selling_price = trim($_POST["selling_price"] ?? "");
    $minimum_stock = trim($_POST["minimum_stock"] ?? "");
    $product_status = $_POST["product_status"] ?? "active";

    if ($sku === "") {
        $errors[] = "SKU is required.";
    }

    if ($product_name === "") {
        $errors[] = "Product name is required.";
    }

    if (strlen($product_name) > 150) {
        $errors[] = "Product name must not exceed 150 characters.";
    }

    if ($sku !== "" && strlen($sku) > 50) {
        $errors[] = "SKU must not exceed 50 characters.";
    }

    if ($category !== "" && strlen($category) > 100) {
        $errors[] = "Category must not exceed 100 characters.";
    }

    if ($brand !== "" && strlen($brand) > 100) {
        $errors[] = "Brand must not exceed 100 characters.";
    }

    if ($unit !== "" && strlen($unit) > 30) {
        $errors[] = "Unit must not exceed 30 characters.";
    }

    foreach ([
        "Purchase price" => $purchase_price,
        "Selling price" => $selling_price,
        "Minimum stock" => $minimum_stock
    ] as $label => $value) {

        if ($value !== "" && (!is_numeric($value) || (float)$value < 0)) {
            $errors[] = $label . " must be a valid non-negative number.";
        }
    }

    if (!in_array($product_status, ["active", "inactive"], true)) {
        $errors[] = "Invalid product status.";
    }

    if (empty($errors)) {
        try {
            $check = $pdo->prepare(
                "SELECT id FROM products WHERE sku = :sku LIMIT 1"
            );

            $check->execute(["sku" => $sku]);

            if ($check->fetch()) {
                $errors[] = "This SKU already exists. Please use another SKU.";
            } else {

                $sql = "INSERT INTO products (
                            sku,
                            product_name,
                            category,
                            brand,
                            unit,
                            purchase_price,
                            selling_price,
                            minimum_stock,
                            product_status
                        ) VALUES (
                            :sku,
                            :product_name,
                            :category,
                            :brand,
                            :unit,
                            :purchase_price,
                            :selling_price,
                            :minimum_stock,
                            :product_status
                        )";

                $stmt = $pdo->prepare($sql);

                $stmt->execute([
                    "sku" => $sku,
                    "product_name" => $product_name,
                    "category" => $category !== "" ? $category : null,
                    "brand" => $brand !== "" ? $brand : null,
                    "unit" => $unit !== "" ? $unit : null,
                    "purchase_price" => $purchase_price !== "" ? $purchase_price : null,
                    "selling_price" => $selling_price !== "" ? $selling_price : null,
                    "minimum_stock" => $minimum_stock !== "" ? $minimum_stock : null,
                    "product_status" => $product_status
                ]);

                $_SESSION["inventory_success"] = "Product added successfully.";

                header("Location: index.php");
                exit;
            }

        } catch (PDOException $e) {
            error_log($e->getMessage());
            $errors[] = "Unable to save product. Please check the information and try again.";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Add Product | SolarFlow</title>

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            padding: 25px;
            background: #f4f6f9;
            font-family: Arial, sans-serif;
            color: #253247;
        }

        .container {
            max-width: 850px;
            margin: auto;
        }

        .back {
            display: inline-block;
            margin-bottom: 20px;
            text-decoration: none;
            color: #52647a;
        }

        .panel {
            background: white;
            padding: 28px;
            border-radius: 10px;
            box-shadow: 0 2px 12px rgba(0,0,0,0.05);
        }

        h1 {
            margin-top: 0;
            margin-bottom: 8px;
        }

        .subtitle {
            color: #718096;
            margin-bottom: 25px;
        }

        .form-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
        }

        .form-group {
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        .full {
            grid-column: 1 / -1;
        }

        label {
            font-size: 14px;
            font-weight: bold;
        }

        input, select {
            width: 100%;
            padding: 12px;
            border: 1px solid #d9e0e8;
            border-radius: 7px;
            font-size: 14px;
            background: white;
        }

        input:focus, select:focus {
            outline: none;
            border-color: #16834a;
        }

        .hint {
            font-size: 12px;
            color: #718096;
        }

        .errors {
            padding: 15px 20px;
            margin-bottom: 20px;
            border-radius: 7px;
            background: #fee2e2;
            color: #991b1b;
        }

        .errors ul {
            margin-bottom: 0;
        }

        .actions {
            display: flex;
            justify-content: flex-end;
            gap: 10px;
            margin-top: 28px;
            flex-wrap: wrap;
        }

        .button {
            display: inline-block;
            padding: 12px 19px;
            border: none;
            border-radius: 7px;
            text-decoration: none;
            cursor: pointer;
            font-weight: bold;
            font-size: 14px;
        }

        .save {
            background: #16834a;
            color: white;
        }

        .cancel {
            background: #e8edf3;
            color: #253247;
        }

        @media (max-width: 600px) {
            body {
                padding: 14px;
            }

            .panel {
                padding: 18px;
            }

            .form-grid {
                grid-template-columns: 1fr;
            }

            .full {
                grid-column: auto;
            }
        }
    </style>
</head>

<body>

<div class="container">

    <a class="back" href="index.php">← Back to Inventory</a>

    <div class="panel">

        <h1>Add New Product</h1>
        <p class="subtitle">
            Register a solar product or equipment in your inventory.
        </p>

        <?php if (!empty($errors)): ?>
            <div class="errors">
                <strong>Please correct the following:</strong>
                <ul>
                    <?php foreach ($errors as $error): ?>
                        <li><?= e($error) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <form method="POST">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= e($_SESSION["csrf_token"]) ?>"
            >

            <div class="form-grid">

                <div class="form-group">
                    <label for="sku">SKU *</label>
                    <input
                        type="text"
                        id="sku"
                        name="sku"
                        maxlength="50"
                        value="<?= e($sku) ?>"
                        placeholder="e.g. SOL-PANEL-001"
                        required
                    >
                    <span class="hint">Unique product identification code.</span>
                </div>

                <div class="form-group">
                    <label for="product_name">Product Name *</label>
                    <input
                        type="text"
                        id="product_name"
                        name="product_name"
                        maxlength="150"
                        value="<?= e($product_name) ?>"
                        placeholder="e.g. 550W Solar Panel"
                        required
                    >
                </div>

                <div class="form-group">
                    <label for="category">Category</label>
                    <select id="category" name="category">
                        <option value="">Select category</option>
                        <?php
                        $categories = [
                            "Solar Panels",
                            "Batteries",
                            "Inverters",
                            "Charge Controllers",
                            "Cables",
                            "Mounting Equipment",
                            "Protection Equipment",
                            "Accessories",
                            "Other"
                        ];

foreach ($categories as $item):
    ?>
                            <option
                                value="<?= e($item) ?>"
                                <?= $category === $item ? "selected" : "" ?>
                            >
                                <?= e($item) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="brand">Brand</label>
                    <input
                        type="text"
                        id="brand"
                        name="brand"
                        maxlength="100"
                        value="<?= e($brand) ?>"
                        placeholder="e.g. Jinko, Growatt, Huawei"
                    >
                </div>

                <div class="form-group">
                    <label for="unit">Unit</label>
                    <select id="unit" name="unit">
                        <option value="">Select unit</option>
                        <?php
    $units = [
        "Piece",
        "Box",
        "Meter",
        "Roll",
        "Set",
        "Kilogram",
        "Liter"
    ];

foreach ($units as $item):
    ?>
                            <option
                                value="<?= e($item) ?>"
                                <?= $unit === $item ? "selected" : "" ?>
                            >
                                <?= e($item) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="purchase_price">Purchase Price (USD)</label>
                    <input
                        type="number"
                        id="purchase_price"
                        name="purchase_price"
                        min="0"
                        step="0.01"
                        value="<?= e($purchase_price) ?>"
                        placeholder="0.00"
                    >
                </div>

                <div class="form-group">
                    <label for="selling_price">Selling Price (USD)</label>
                    <input
                        type="number"
                        id="selling_price"
                        name="selling_price"
                        min="0"
                        step="0.01"
                        value="<?= e($selling_price) ?>"
                        placeholder="0.00"
                    >
                </div>

                <div class="form-group">
                    <label for="minimum_stock">Minimum Stock</label>
                    <input
                        type="number"
                        id="minimum_stock"
                        name="minimum_stock"
                        min="0"
                        step="0.01"
                        value="<?= e($minimum_stock) ?>"
                        placeholder="e.g. 5"
                    >
                    <span class="hint">Used later for low-stock alerts.</span>
                </div>

                <div class="form-group full">
                    <label for="product_status">Product Status</label>
                    <select id="product_status" name="product_status">
                        <option value="active" <?= $product_status === "active" ? "selected" : "" ?>>
                            Active
                        </option>
                        <option value="inactive" <?= $product_status === "inactive" ? "selected" : "" ?>>
                            Inactive
                        </option>
                    </select>
                </div>

            </div>

            <div class="actions">
                <a href="index.php" class="button cancel">Cancel</a>
                <button type="submit" class="button save">Save Product</button>
            </div>

        </form>

    </div>

</div>

zz</body>
</html>
