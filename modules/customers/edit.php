
<?php
require_once __DIR__ . "/common.php";
sf_require_permission($pdo, "customers.update");

function e($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

$errors = [];

$id = filter_input(INPUT_GET, "id", FILTER_VALIDATE_INT);

if (!$id || $id < 1) {
    header("Location: index.php");
    exit;
}

// Get existing customer
$stmt = $pdo->prepare("SELECT * FROM customers WHERE id = :id");
$stmt->execute([":id" => $id]);
$customer = $stmt->fetch();

if (!$customer) {
    header("Location: index.php");
    exit;
}

// Initial values
$fullName = $customer["full_name"];
$phone = $customer["phone"];
$email = $customer["email"] ?? "";
$address = $customer["address"] ?? "";
$customerType = $customer["customer_type"];
$notes = $customer["notes"] ?? "";

// CSRF token
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $fullName = trim($_POST["full_name"] ?? "");
    $phone = trim($_POST["phone"] ?? "");
    $email = trim($_POST["email"] ?? "");
    $address = trim($_POST["address"] ?? "");
    $customerType = $_POST["customer_type"] ?? "";
    $notes = trim($_POST["notes"] ?? "");
    $token = $_POST["csrf_token"] ?? "";

    if (!hash_equals($_SESSION["csrf_token"], $token)) {
        $errors[] = "Invalid form submission. Please refresh and try again.";
    }

    if ($fullName === "") {
        $errors[] = "Customer name is required.";
    }

    if ($phone === "") {
        $errors[] = "Phone number is required.";
    }

    if ($email !== "" && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = "Please enter a valid email address.";
    }

    if (!in_array($customerType, ["individual", "business"], true)) {
        $errors[] = "Please select a valid customer type.";
    }

    if (empty($errors)) {
        try {
            $sql = "UPDATE customers SET
                    full_name = :full_name,
                    phone = :phone,
                    email = :email,
                    address = :address,
                    customer_type = :customer_type,
                    notes = :notes
                    WHERE id = :id";

            $update = $pdo->prepare($sql);

            $update->execute([
                ":full_name" => $fullName,
                ":phone" => $phone,
                ":email" => $email !== "" ? $email : null,
                ":address" => $address !== "" ? $address : null,
                ":customer_type" => $customerType,
                ":notes" => $notes !== "" ? $notes : null,
                ":id" => $id
            ]);

            $_SESSION["customer_success"] = "Customer updated successfully.";
            $_SESSION["csrf_token"] = bin2hex(random_bytes(32));

            header("Location: index.php");
            exit;

        } catch (PDOException $e) {
            error_log($e->getMessage());
            $errors[] = "Unable to update customer. Please try again.";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Customer | SolarFlow</title>
    <link rel="stylesheet" href="../../assets/css/style.css">

    <style>
        .customer-form-page {
            padding: 30px;
            color: #243047;
        }

        .form-heading {
            margin-bottom: 25px;
        }

        .form-heading h1 {
            margin-bottom: 7px;
        }

        .form-heading p {
            color: #718096;
        }

        .customer-form-card {
            background: white;
            padding: 28px;
            border-radius: 12px;
            max-width: 850px;
            box-shadow: 0 2px 12px rgba(0,0,0,.05);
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

        .form-group label {
            font-weight: 600;
            font-size: 14px;
        }

        .form-group input,
        .form-group select,
        .form-group textarea {
            padding: 12px;
            border: 1px solid #dce2e9;
            border-radius: 7px;
            font: inherit;
            width: 100%;
            box-sizing: border-box;
        }

        .form-group textarea {
            min-height: 90px;
            resize: vertical;
        }

        .form-actions {
            display: flex;
            gap: 12px;
            margin-top: 25px;
        }

        .save-button {
            background: #16865b;
            color: white;
            border: none;
            padding: 12px 22px;
            border-radius: 7px;
            cursor: pointer;
            font-weight: 600;
        }

        .cancel-button {
            background: #edf0f4;
            color: #243047;
            padding: 12px 22px;
            border-radius: 7px;
            text-decoration: none;
        }

        .error-list {
            background: #fff0f0;
            color: #a12626;
            padding: 14px 25px;
            border-radius: 8px;
            margin-bottom: 20px;
        }

        .customer-code {
            display: inline-block;
            background: #edf5f1;
            color: #16865b;
            padding: 7px 12px;
            border-radius: 6px;
            margin-top: 5px;
        }

        @media (max-width: 650px) {
            .form-grid {
                grid-template-columns: 1fr;
            }

            .customer-form-page {
                padding: 16px;
            }
        }
    </style>
</head>

<body>

<div class="customer-form-page">

    <div class="form-heading">
        <h1>Edit Customer</h1>
        <p>Update customer information in SolarFlow.</p>
        <span class="customer-code">
            Customer ID: <?php echo e($customer["customer_code"]); ?>
        </span>
    </div>

    <?php if (!empty($errors)): ?>
        <div class="error-list">
            <strong>Please correct the following:</strong>
            <ul>
                <?php foreach ($errors as $error): ?>
                    <li><?php echo e($error); ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <div class="customer-form-card">

        <form method="POST" action="">

            <input
                type="hidden"
                name="csrf_token"
                value="<?php echo e($_SESSION["csrf_token"]); ?>"
            >

            <div class="form-grid">

                <div class="form-group">
                    <label for="full_name">Customer Name *</label>
                    <input
                        type="text"
                        id="full_name"
                        name="full_name"
                        value="<?php echo e($fullName); ?>"
                        maxlength="150"
                        required
                    >
                </div>

                <div class="form-group">
                    <label for="customer_type">Customer Type *</label>
                    <select id="customer_type" name="customer_type" required>
                        <option value="individual" <?php echo $customerType === "individual" ? "selected" : ""; ?>>
                            Individual
                        </option>
                        <option value="business" <?php echo $customerType === "business" ? "selected" : ""; ?>>
                            Business
                        </option>
                    </select>
                </div>

                <div class="form-group">
                    <label for="phone">Phone Number *</label>
                    <input
                        type="tel"
                        id="phone"
                        name="phone"
                        value="<?php echo e($phone); ?>"
                        maxlength="30"
                        required
                    >
                </div>

                <div class="form-group">
                    <label for="email">Email Address</label>
                    <input
                        type="email"
                        id="email"
                        name="email"
                        value="<?php echo e($email); ?>"
                        maxlength="150"
                    >
                </div>

                <div class="form-group full-width">
                    <label for="address">Address</label>
                    <textarea id="address" name="address"><?php echo e($address); ?></textarea>
                </div>

                <div class="form-group full-width">
                    <label for="notes">Additional Notes</label>
                    <textarea id="notes" name="notes"><?php echo e($notes); ?></textarea>
                </div>

            </div>

            <div class="form-actions">
                <button type="submit" class="save-button">
                    Update Customer
                </button>

                <a href="index.php" class="cancel-button">
                    Cancel
                </a>
            </div>

        </form>

    </div>

</div>

</body>
</html>
