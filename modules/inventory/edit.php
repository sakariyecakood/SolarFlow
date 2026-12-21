
<?php

session_start();

if (!isset($_SESSION["user_id"])) {
    header("Location: ../../auth/login.php");
    exit;
}

require_once __DIR__ . "/../../config/database.php";
require_once __DIR__ . "/../../config/permissions.php";
sf_require_permission($pdo, 'inventory.update');

/**
 * Escape output before displaying it in HTML.
 */
function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, "UTF-8");
}

/**
 * Keep form values safe and consistent.
 */
function old($key, $product, $default = ""): string
{
    return e($_POST[$key] ?? $product[$key] ?? $default);
}

$productId = filter_input(INPUT_GET, "id", FILTER_VALIDATE_INT);

if (!$productId || $productId < 1) {
    $_SESSION["inventory_error"] = "Invalid product ID.";
    header("Location: index.php");
    exit;
}

/*
|--------------------------------------------------------------------------
| Load product
|--------------------------------------------------------------------------
*/

try {
    $stmt = $pdo->prepare(
        "SELECT * FROM products WHERE id = :id LIMIT 1"
    );

    $stmt->execute([
        "id" => $productId
    ]);

    $product = $stmt->fetch();

    if (!$product) {
        $_SESSION["inventory_error"] = "Product was not found.";
        header("Location: index.php");
        exit;
    }
} catch (PDOException $e) {
    error_log($e->getMessage());
    exit("Unable to load product information.");
}

/*
|--------------------------------------------------------------------------
| Form options
|--------------------------------------------------------------------------
*/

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

$units = [
    "Piece",
    "Box",
    "Meter",
    "Roll",
    "Set",
    "Kilogram",
    "Liter"
];

$errors = [];

/*
|--------------------------------------------------------------------------
| Update product
|--------------------------------------------------------------------------
*/

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $csrfToken = $_POST["csrf_token"] ?? "";

    if (
        empty($_SESSION["csrf_token"]) ||
        !hash_equals($_SESSION["csrf_token"], $csrfToken)
    ) {
        $errors[] = "Your session expired. Please refresh and try again.";
    }

    $sku = trim($_POST["sku"] ?? "");
    $productName = trim($_POST["product_name"] ?? "");
    $category = trim($_POST["category"] ?? "");
    $brand = trim($_POST["brand"] ?? "");
    $unit = trim($_POST["unit"] ?? "");

    $purchasePrice = trim($_POST["purchase_price"] ?? "");
    $sellingPrice = trim($_POST["selling_price"] ?? "");
    $minimumStock = trim($_POST["minimum_stock"] ?? "");

    $productStatus = trim($_POST["product_status"] ?? "active");

    if ($sku === "") {
        $errors[] = "SKU is required.";
    }

    if ($productName === "") {
        $errors[] = "Product name is required.";
    }

    if ($purchasePrice !== "" && (
        !is_numeric($purchasePrice) || (float) $purchasePrice < 0
    )) {
        $errors[] = "Purchase price must be a valid non-negative number.";
    }

    if ($sellingPrice !== "" && (
        !is_numeric($sellingPrice) || (float) $sellingPrice < 0
    )) {
        $errors[] = "Selling price must be a valid non-negative number.";
    }

    if ($minimumStock !== "" && (
        !is_numeric($minimumStock) || (float) $minimumStock < 0
    )) {
        $errors[] = "Minimum stock must be a valid non-negative number.";
    }

    if (!in_array($productStatus, ["active", "inactive"], true)) {
        $errors[] = "Please select a valid product status.";
    }

    if (!$errors) {
        try {
            $stmt = $pdo->prepare(
                "UPDATE products SET
                    sku = :sku,
                    product_name = :product_name,
                    category = :category,
                    brand = :brand,
                    unit = :unit,
                    purchase_price = :purchase_price,
                    selling_price = :selling_price,
                    minimum_stock = :minimum_stock,
                    product_status = :product_status
                WHERE id = :id"
            );

            $stmt->execute([
                "sku" => $sku,
                "product_name" => $productName,
                "category" => $category !== "" ? $category : null,
                "brand" => $brand !== "" ? $brand : null,
                "unit" => $unit !== "" ? $unit : null,
                "purchase_price" => $purchasePrice !== "" ? $purchasePrice : null,
                "selling_price" => $sellingPrice !== "" ? $sellingPrice : null,
                "minimum_stock" => $minimumStock !== "" ? $minimumStock : null,
                "product_status" => $productStatus,
                "id" => $productId
            ]);

            $_SESSION["inventory_success"] = "Product updated successfully.";

            header("Location: index.php");
            exit;

        } catch (PDOException $e) {
            error_log($e->getMessage());

            if ($e->getCode() === "23000") {
                $errors[] = "This SKU already belongs to another product.";
            } else {
                $errors[] = "Unable to update the product. Please try again.";
            }
        }
    }
}

/*
|--------------------------------------------------------------------------
| CSRF token
|--------------------------------------------------------------------------
*/

if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Edit Product | SolarFlow</title>

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            padding: 30px 16px;
            background: #f4f7fb;
            color: #1e293b;
            font-family: Arial, sans-serif;
        }

        .container {
            width: 100%;
            max-width: 900px;
            margin: 0 auto;
        }

        .top-bar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            margin-bottom: 24px;
        }

        .top-bar h1 {
            margin: 0;
            font-size: 26px;
        }

        .back-link {
            color: #2563eb;
            text-decoration: none;
            font-weight: 600;
        }

        .form-card {
            padding: 28px;
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            box-shadow: 0 4px 15px rgba(15, 23, 42, 0.04);
        }

        .form-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 20px;
        }

        .form-group {
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        .form-group.full-width {
            grid-column: 1 / -1;
        }

        label {
            font-size: 14px;
            font-weight: 600;
        }

        input,
        select {
            width: 100%;
            padding: 12px 13px;
            border: 1px solid #cbd5e1;
            border-radius: 7px;
            background: #ffffff;
            font-size: 14px;
        }

        input:focus,
        select:focus {
            outline: none;
            border-color: #2563eb;
            box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.10);
        }

        .error-box {
            margin-bottom: 20px;
            padding: 14px 18px;
            border: 1px solid #fecaca;
            border-radius: 8px;
            background: #fef2f2;
            color: #b91c1c;
        }

        .error-box ul {
            margin: 8px 0 0;
            padding-left: 20px;
        }

        .form-actions {
            display: flex;
            justify-content: flex-end;
            gap: 12px;
            margin-top: 28px;
        }

        .btn {
            display: inline-block;
            padding: 12px 20px;
            border: none;
            border-radius: 7px;
            font-size: 14px;
            font-weight: 600;
            text-decoration: none;
            cursor: pointer;
        }

        .btn-primary {
            background: #2563eb;
            color: #ffffff;
        }

        .btn-primary:hover {
            background: #1d4ed8;
        }

        .btn-secondary {
            background: #e2e8f0;
            color: #334155;
        }

        @media (max-width: 600px) {
            .form-grid {
                grid-template-columns: 1fr;
            }

            .form-group.full-width {
                grid-column: auto;
            }

            .top-bar {
                align-items: flex-start;
                flex-direction: column;
            }

            .form-card {
                padding: 20px;
            }
        }
    </style>
</head>

<body>

<div class="container">

    <div class="top-bar">
        <h1>Edit Product</h1>

        <a href="index.php" class="back-link">
            &larr; Back to Inventory
        </a>
    </div>

    <div class="form-card">

        <?php if ($errors): ?>
            <div class="error-box">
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
                        value="<?= old("sku", $product) ?>"
                        maxlength="50"
                        required
                    >
                </div>

                <div class="form-group">
                    <label for="product_name">Product Name *</label>

                    <input
                        type="text"
                        id="product_name"
                        name="product_name"
                        value="<?= old("product_name", $product) ?>"
                        maxlength="150"
                        required
                    >
                </div>

                <div class="form-group">
                    <label for="category">Category</label>

                    <select id="category" name="category">
                        <option value="">Select category</option>

                        <?php foreach ($categories as $categoryOption): ?>
                            <option
                                value="<?= e($categoryOption) ?>"
                                <?= old("category", $product) === $categoryOption ? "selected" : "" ?>
                            >
                                <?= e($categoryOption) ?>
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
                        value="<?= old("brand", $product) ?>"
                        maxlength="100"
                    >
                </div>

                <div class="form-group">
                    <label for="unit">Unit</label>

                    <select id="unit" name="unit">
                        <option value="">Select unit</option>

                        <?php foreach ($units as $unitOption): ?>
                            <option
                                value="<?= e($unitOption) ?>"
                                <?= old("unit", $product) === $unitOption ? "selected" : "" ?>
                            >
                                <?= e($unitOption) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="purchase_price">Purchase Price ($)</label>

                    <input
                        type="number"
                        id="purchase_price"
                        name="purchase_price"
                        value="<?= old("purchase_price", $product) ?>"
                        min="0"
                        step="0.01"
                    >
                </div>

                <div class="form-group">
                    <label for="selling_price">Selling Price ($)</label>

                    <input
                        type="number"
                        id="selling_price"
                        name="selling_price"
                        value="<?= old("selling_price", $product) ?>"
                        min="0"
                        step="0.01"
                    >
                </div>

                <div class="form-group">
                    <label for="minimum_stock">Minimum Stock</label>

                    <input
                        type="number"
                        id="minimum_stock"
                        name="minimum_stock"
                        value="<?= old("minimum_stock", $product) ?>"
                        min="0"
                        step="0.01"
                    >
                </div>

                <div class="form-group full-width">
                    <label for="product_status">Product Status</label>

                    <select id="product_status" name="product_status">
                        <option
                            value="active"
                            <?= old("product_status", $product) === "active" ? "selected" : "" ?>
                        >
                            Active
                        </option>

                        <option
                            value="inactive"
                            <?= old("product_status", $product) === "inactive" ? "selected" : "" ?>
                        >
                            Inactive
                        </option>
                    </select>
                </div>

            </div>

            <div class="form-actions">

                <a href="index.php" class="btn btn-secondary">
                    Cancel
                </a>

                <button type="submit" class="btn btn-primary">
                    Update Product
                </button>

            </div>

        </form>

    </div>

</div>

</body>
</html>
