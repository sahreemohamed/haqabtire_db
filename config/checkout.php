<?php
session_start();
require_once __DIR__ . '/db.php';

if (!isset($_SESSION['cart']) || !is_array($_SESSION['cart'])) {
    $_SESSION['cart'] = [];
}

$session_id    = session_id();
$auth_msg      = "";
$auth_error    = "";
$success_msg   = "";
$error_msg     = "";
$last_order_id = null;

// Handle Sign Up
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['customer_signup'])) {
    $full_name = trim($_POST['full_name'] ?? '');
    $email     = trim($_POST['email'] ?? '');
    $phone     = trim($_POST['phone'] ?? '');
    $password  = $_POST['password'] ?? '';

    if ($full_name === '' || $email === '' || $password === '') {
        $auth_error = "Please fill in all required Sign Up fields.";
    } else {
        try {
            $check = $conn->prepare("SELECT id FROM customers WHERE email = ?");
            $check->execute([$email]);
            if ($check->fetch()) {
                $auth_error = "An account with this email already exists.";
            } else {
                $hashed = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $conn->prepare("INSERT INTO customers (full_name, email, phone, password) VALUES (?, ?, ?, ?)");
                $stmt->execute([$full_name, $email, $phone, $hashed]);
                $_SESSION['customer_id']   = intval($conn->lastInsertId());
                $_SESSION['customer_name'] = $full_name;
                $auth_msg = "Account created successfully! Welcome, " . htmlspecialchars($full_name) . ".";
            }
        } catch (Exception $e) {
            $auth_error = "Sign Up failed. Please ensure the customers table exists in haqabtire_db.";
        }
    }
}

// Handle Sign In
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['customer_signin'])) {
    $email    = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($email === '' || $password === '') {
        $auth_error = "Please enter both email and password to Sign In.";
    } else {
        try {
            $stmt = $conn->prepare("SELECT * FROM customers WHERE email = ? LIMIT 1");
            $stmt->execute([$email]);
            $user = $stmt->fetch();

            if ($user && password_verify($password, $user['password'])) {
                $_SESSION['customer_id']   = intval($user['id']);
                $_SESSION['customer_name'] = $user['full_name'];
                $auth_msg = "Signed in successfully! Welcome back, " . htmlspecialchars($user['full_name']) . ".";
            } else {
                $auth_error = "Invalid email or password.";
            }
        } catch (Exception $e) {
            $auth_error = "Sign In failed. Please ensure the customers table exists in haqabtire_db.";
        }
    }
}

// Handle Customer Logout
if (isset($_GET['customer_logout'])) {
    unset($_SESSION['customer_id'], $_SESSION['customer_name']);
    header("Location: checkout.php?logged_out=1");
    exit();
}

$checkout_items = [];
$total_amount   = 0.00;
$cart_count     = 0;

foreach ($_SESSION['cart'] as $key => $item) {
    $item_id = intval($item['id'] ?? $item['product_id'] ?? 0);
    $qty     = max(1, intval($item['qty'] ?? 1));
    $type    = $item['type'] ?? 'product';

    $name  = 'Item';
    $price = 0.00;

    if ($type === 'banner' || $type === 'banner_item') {
        $stmt = $conn->prepare("SELECT * FROM banner_items WHERE id = ?");
        $stmt->execute([$item_id]);
        $row = $stmt->fetch();

        if (!$row) {
            $stmt = $conn->prepare("SELECT * FROM banners WHERE id = ?");
            $stmt->execute([$item_id]);
            $row = $stmt->fetch();
        }

        if ($row) {
            $name  = $row['title'] ?? ($item['name'] ?? 'Banner Offer');
            $price = isset($row['sale_price']) && floatval($row['sale_price']) > 0
                ? floatval($row['sale_price'])
                : floatval($row['price'] ?? ($item['price'] ?? 0));
        } else {
            $name  = $item['name'] ?? 'Banner Offer';
            $price = floatval($item['price'] ?? 0);
        }
    } else {
        $stmt = $conn->prepare("SELECT * FROM products WHERE id = ?");
        $stmt->execute([$item_id]);
        $row = $stmt->fetch();

        if ($row) {
            $name  = $row['name'] ?? ($item['name'] ?? 'Product');
            $price = floatval($row['price'] ?? ($item['price'] ?? 0));
        } else {
            $name  = $item['name'] ?? 'Product';
            $price = floatval($item['price'] ?? 0);
        }
    }

    $subtotal      = $price * $qty;
    $total_amount += $subtotal;
    $cart_count   += $qty;

    $checkout_items[] = [
        'product_id' => ($type === 'product' && $item_id > 0) ? $item_id : null,
        'item_name'  => $name,
        'quantity'   => $qty,
        'price'      => $price,
        'color'      => $item['color'] ?? '',
        'size'       => $item['size'] ?? '',
        'subtotal'   => $subtotal
    ];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['place_order'])) {
    if (empty($checkout_items)) {
        $error_msg = "Your cart is empty. Add items before checking out.";
    } else {
        $customer_name  = trim($_POST['customer_name'] ?? '');
        $customer_phone = trim($_POST['customer_phone'] ?? '');
        $country        = trim($_POST['country'] ?? 'Somalia');
        $city           = trim($_POST['city'] ?? '');
        $address        = trim($_POST['address'] ?? '');
        $payment_method = trim($_POST['payment_method'] ?? 'Cash');
        $mobile_ref     = trim($_POST['mobile_ref'] ?? '');
        $national_id    = trim($_POST['national_id'] ?? '');
        $due_date       = trim($_POST['due_date'] ?? '');
        $notes          = trim($_POST['notes'] ?? '');

        $allowedPaymentMethods = [
            'Cash',
            'Mobile Money (Sahal)',
            'Mobile Money (ZAAD)',
            'Online Credit'
        ];
        if (!in_array($payment_method, $allowedPaymentMethods, true)) {
            $payment_method = 'Cash';
        }

        $uploaded_id_filename = null;

        if ($customer_name === '' || $customer_phone === '') {
            $error_msg = "Please provide your full name and phone number.";
        } elseif ($payment_method === 'Online Credit' && $national_id === '') {
            $error_msg = "National ID / Passport number is required for Online Credit.";
        } elseif ($payment_method === 'Online Credit' && $due_date === '') {
            $error_msg = "Fadlan dooro wakhtiga/taariikhda aad bixinayso deynta (Due Date).";
        } else {
            if ($payment_method === 'Online Credit' && isset($_FILES['id_image']) && $_FILES['id_image']['error'] !== UPLOAD_ERR_NO_FILE) {
                if ($_FILES['id_image']['error'] !== UPLOAD_ERR_OK) {
                    $error_msg = "Error uploading ID/Passport image (Code: " . intval($_FILES['id_image']['error']) . ").";
                } else {
                    $allowed_ext = ['jpg', 'jpeg', 'png', 'webp'];
                    $ext = strtolower(pathinfo($_FILES['id_image']['name'], PATHINFO_EXTENSION));
                    if (!in_array($ext, $allowed_ext)) {
                        $error_msg = "Only JPG, JPEG, PNG, and WEBP files are allowed for ID/Passport.";
                    } elseif ($_FILES['id_image']['size'] > 5 * 1024 * 1024) {
                        $error_msg = "ID/Passport image size must not exceed 5MB.";
                    } else {
                        $upload_dir = __DIR__ . '/uploads/ids/';
                        if (!is_dir($upload_dir)) {
                            mkdir($upload_dir, 0777, true);
                        }
                        $new_filename = 'id_' . uniqid() . '_' . time() . '.' . $ext;
                        $target_path  = $upload_dir . $new_filename;

                        if (move_uploaded_file($_FILES['id_image']['tmp_name'], $target_path)) {
                            $uploaded_id_filename = $new_filename;
                        } else {
                            $error_msg = "Failed to move uploaded ID/Passport file to uploads/ids/.";
                        }
                    }
                }
            } elseif ($payment_method === 'Online Credit' && (!isset($_FILES['id_image']) || $_FILES['id_image']['error'] === UPLOAD_ERR_NO_FILE)) {
                $error_msg = "Please attach a clear image of your National ID or Passport for Online Credit.";
            }

            if ($error_msg === '') {
                try {
                    $order_status = ($payment_method === 'Online Credit') ? 'Pending Credit Approval' : 'Pending';

                    $combinedNotes = $notes;
                    if (in_array($payment_method, ['Mobile Money (Sahal)', 'Mobile Money (ZAAD)'], true) && $mobile_ref !== '') {
                        $refLine = $payment_method . " Sender/Ref: " . $mobile_ref;
                        $combinedNotes = ($combinedNotes !== '') ? ($refLine . " | " . $combinedNotes) : $refLine;
                    }
                    if ($payment_method === 'Online Credit' && $due_date !== '') {
                        $dueLine = "Due Date: " . $due_date;
                        $combinedNotes = ($combinedNotes !== '') ? ($dueLine . " | " . $combinedNotes) : $dueLine;
                    }

                    $summaryParts = [];
                    foreach ($checkout_items as $ci) {
                        $part = $ci['item_name'] . ' (x' . intval($ci['quantity']) . ')';
                        $extras = [];
                        if ($ci['color'] !== '') $extras[] = 'Color: ' . $ci['color'];
                        if ($ci['size']  !== '') $extras[] = 'Size: '  . $ci['size'];
                        if (!empty($extras)) $part .= ' [' . implode(', ', $extras) . ']';
                        $summaryParts[] = $part;
                    }
                    $itemsSummaryText = implode(', ', $summaryParts);
                    $fullAddressText  = trim(implode(', ', array_filter([$address, $city, $country])));

                    // 1. Ensure `orders` table columns BEFORE starting transaction
                    $orderCols = $conn->query("SHOW COLUMNS FROM `orders`")->fetchAll(PDO::FETCH_COLUMN);
                    $hasOrderCol = function(string $col) use ($orderCols): bool {
                        return in_array($col, $orderCols, true);
                    };

                    $neededOrderCols = [
                        'customer_name'    => "VARCHAR(150) NOT NULL DEFAULT 'Customer'",
                        'customer_phone'   => "VARCHAR(60) DEFAULT NULL",
                        'country'          => "VARCHAR(100) DEFAULT 'Somalia'",
                        'city'             => "VARCHAR(100) DEFAULT NULL",
                        'address'          => "VARCHAR(255) DEFAULT NULL",
                        'shipping_address' => "TEXT DEFAULT NULL",
                        'payment_method'   => "VARCHAR(80) DEFAULT 'Cash'",
                        'total_amount'     => "DECIMAL(10,2) NOT NULL DEFAULT 0.00",
                        'status'           => "VARCHAR(50) NOT NULL DEFAULT 'Pending'",
                        'items_summary'    => "TEXT DEFAULT NULL",
                        'notes'            => "TEXT DEFAULT NULL"
                    ];

                    foreach ($neededOrderCols as $colName => $colDef) {
                        if (!$hasOrderCol($colName)) {
                            try {
                                $conn->exec("ALTER TABLE `orders` ADD COLUMN `$colName` $colDef");
                                $orderCols[] = $colName;
                            } catch (Exception $altErr) {
                                // Fallback mapping still handles existing alternative names
                            }
                        }
                    }

                    // 2. If Online Credit, ensure `customer_debts` columns BEFORE starting transaction
                    $debtCols = [];
                    $hasDebtCol = function(string $col) use (&$debtCols): bool {
                        return in_array($col, $debtCols, true);
                    };

                    if ($payment_method === 'Online Credit') {
                        $debtCols = $conn->query("SHOW COLUMNS FROM `customer_debts`")->fetchAll(PDO::FETCH_COLUMN);

                        $neededDebtCols = [
                            'order_id'        => "INT DEFAULT NULL",
                            'customer_name'   => "VARCHAR(150) NOT NULL DEFAULT 'Customer'",
                            'phone'           => "VARCHAR(60) DEFAULT NULL",
                            'country'         => "VARCHAR(100) DEFAULT 'Somalia'",
                            'city'            => "VARCHAR(100) DEFAULT NULL",
                            'address'         => "VARCHAR(255) DEFAULT NULL",
                            'national_id'     => "VARCHAR(100) DEFAULT NULL",
                            'id_image'        => "VARCHAR(255) DEFAULT NULL",
                            'amount_debt'     => "DECIMAL(10,2) NOT NULL DEFAULT 0.00",
                            'paid_amount'     => "DECIMAL(10,2) NOT NULL DEFAULT 0.00",
                            'status'          => "VARCHAR(40) NOT NULL DEFAULT 'Unpaid'",
                            'approval_status' => "VARCHAR(40) NOT NULL DEFAULT 'Pending'",
                            'debt_date'       => "DATE DEFAULT NULL",
                            'due_date'        => "DATE DEFAULT NULL",
                            'notes'           => "TEXT DEFAULT NULL"
                        ];

                        foreach ($neededDebtCols as $dColName => $dColDef) {
                            if (!$hasDebtCol($dColName)) {
                                try {
                                    $conn->exec("ALTER TABLE `customer_debts` ADD COLUMN `$dColName` $dColDef");
                                    $debtCols[] = $dColName;
                                } catch (Exception $dAltErr) {
                                    // Ignore if already exists or restricted
                                }
                            }
                        }
                    }

                    // 3. Start clean transaction for inserts only
                    $conn->beginTransaction();

                    $oCols = [];
                    $oVals = [];

                    if ($hasOrderCol('customer_name'))      { $oCols[] = '`customer_name`';      $oVals[] = $customer_name; }
                    elseif ($hasOrderCol('full_name'))      { $oCols[] = '`full_name`';          $oVals[] = $customer_name; }
                    elseif ($hasOrderCol('name'))           { $oCols[] = '`name`';               $oVals[] = $customer_name; }

                    if ($hasOrderCol('customer_phone'))     { $oCols[] = '`customer_phone`';     $oVals[] = $customer_phone; }
                    elseif ($hasOrderCol('phone'))          { $oCols[] = '`phone`';              $oVals[] = $customer_phone; }

                    if ($hasOrderCol('country'))            { $oCols[] = '`country`';            $oVals[] = $country; }
                    if ($hasOrderCol('city'))               { $oCols[] = '`city`';               $oVals[] = $city; }

                    if ($hasOrderCol('address'))            { $oCols[] = '`address`';            $oVals[] = $address; }
                    if ($hasOrderCol('shipping_address'))   { $oCols[] = '`shipping_address`';   $oVals[] = $fullAddressText !== '' ? $fullAddressText : null; }

                    if ($hasOrderCol('payment_method'))     { $oCols[] = '`payment_method`';     $oVals[] = $payment_method; }

                    if ($hasOrderCol('total_amount'))       { $oCols[] = '`total_amount`';       $oVals[] = $total_amount; }
                    elseif ($hasOrderCol('total'))          { $oCols[] = '`total`';              $oVals[] = $total_amount; }
                    elseif ($hasOrderCol('amount'))         { $oCols[] = '`amount`';             $oVals[] = $total_amount; }

                    if ($hasOrderCol('status'))             { $oCols[] = '`status`';             $oVals[] = $order_status; }
                    if ($hasOrderCol('items_summary'))      { $oCols[] = '`items_summary`';      $oVals[] = $itemsSummaryText; }
                    if ($hasOrderCol('notes'))              { $oCols[] = '`notes`';              $oVals[] = $combinedNotes !== '' ? $combinedNotes : null; }

                    if (empty($oCols)) {
                        throw new Exception("No writable columns found in `orders` table.");
                    }

                    $placeholders = implode(', ', array_fill(0, count($oCols), '?'));
                    $stmtOrder = $conn->prepare("INSERT INTO `orders` (" . implode(', ', $oCols) . ") VALUES ($placeholders)");
                    $stmtOrder->execute($oVals);

                    $order_id = intval($conn->lastInsertId());

                    try {
                        $stmtItem = $conn->prepare("
                            INSERT INTO order_items (
                                order_id, product_id, item_name, quantity, price, color, size
                            ) VALUES (?, ?, ?, ?, ?, ?, ?)
                        ");

                        foreach ($checkout_items as $ci) {
                            $stmtItem->execute([
                                $order_id,
                                $ci['product_id'],
                                $ci['item_name'],
                                $ci['quantity'],
                                $ci['price'],
                                $ci['color'],
                                $ci['size']
                            ]);
                        }
                    } catch (Exception $itemEx) {
                        // Optional order_items table fallback
                    }

                    if ($payment_method === 'Online Credit' && !empty($debtCols)) {
                        $dCols = [];
                        $dVals = [];

                        if ($hasDebtCol('order_id'))        { $dCols[] = '`order_id`';        $dVals[] = $order_id; }
                        if ($hasDebtCol('customer_name'))   { $dCols[] = '`customer_name`';   $dVals[] = $customer_name; }
                        if ($hasDebtCol('phone'))           { $dCols[] = '`phone`';           $dVals[] = $customer_phone; }
                        if ($hasDebtCol('customer_phone'))  { $dCols[] = '`customer_phone`';  $dVals[] = $customer_phone; }
                        if ($hasDebtCol('country'))         { $dCols[] = '`country`';         $dVals[] = $country; }
                        if ($hasDebtCol('city'))            { $dCols[] = '`city`';            $dVals[] = $city; }
                        if ($hasDebtCol('address'))         { $dCols[] = '`address`';         $dVals[] = $address; }
                        if ($hasDebtCol('national_id'))     { $dCols[] = '`national_id`';     $dVals[] = $national_id; }
                        if ($hasDebtCol('id_image'))        { $dCols[] = '`id_image`';        $dVals[] = $uploaded_id_filename; }
                        if ($hasDebtCol('amount_debt'))     { $dCols[] = '`amount_debt`';     $dVals[] = $total_amount; }
                        if ($hasDebtCol('total_amount'))    { $dCols[] = '`total_amount`';    $dVals[] = $total_amount; }
                        if ($hasDebtCol('paid_amount'))     { $dCols[] = '`paid_amount`';     $dVals[] = 0.00; }
                        if ($hasDebtCol('status'))          { $dCols[] = '`status`';          $dVals[] = 'Unpaid'; }
                        if ($hasDebtCol('approval_status')) { $dCols[] = '`approval_status`'; $dVals[] = 'Pending'; }
                        if ($hasDebtCol('debt_date'))       { $dCols[] = '`debt_date`';       $dVals[] = date('Y-m-d'); }
                        if ($hasDebtCol('due_date'))        { $dCols[] = '`due_date`';        $dVals[] = $due_date !== '' ? $due_date : null; }
                        if ($hasDebtCol('notes'))           { $dCols[] = '`notes`';           $dVals[] = $combinedNotes !== '' ? $combinedNotes : ('Order #' . $order_id . ' via Online Credit'); }

                        if (!empty($dCols)) {
                            $dPlaceholders = implode(', ', array_fill(0, count($dCols), '?'));
                            $stmtDebt = $conn->prepare("INSERT INTO `customer_debts` (" . implode(', ', $dCols) . ") VALUES ($dPlaceholders)");
                            $stmtDebt->execute($dVals);
                        }
                    }

                    if ($conn->inTransaction()) {
                        $conn->commit();
                    }

                    $_SESSION['cart'] = [];
                    $checkout_items = [];
                    $total_amount   = 0.00;
                    $cart_count     = 0;
                    $last_order_id  = $order_id;
                    $success_msg    = "Order #" . $order_id . " has been placed successfully!";
                } catch (Exception $e) {
                    if ($conn->inTransaction()) {
                        $conn->rollBack();
                    }
                    $error_msg = "Checkout failed: " . $e->getMessage();
                }
            }
        }
    }
}

$wish_count = 0;
try {
    $wStmt = $conn->prepare("SELECT COUNT(*) FROM wishlist WHERE session_id = ?");
    $wStmt->execute([$session_id]);
    $wish_count = intval($wStmt->fetchColumn());
} catch (Exception $e) {}

$logged_in_customer = $_SESSION['customer_name'] ?? null;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Checkout — Haqabtire Online Shop</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root {
            --navy-dark: #0B132B;
            --navy-mid: #162447;
            --gold-main: #D4AF37;
            --gold-hover: #C29B22;
            --soft-bg: #F4F6FA;
        }
        body { background-color: var(--soft-bg); color: var(--navy-dark); font-family: 'Segoe UI', sans-serif; }
        .navbar-navy { background-color: var(--navy-dark); border-bottom: 2px solid var(--gold-main); }
        .navbar-navy .navbar-brand { color: var(--gold-main) !important; }
        .navbar-navy .nav-link { color: #E2E8F0 !important; font-weight: 500; }
        .navbar-navy .nav-link:hover, .navbar-navy .nav-link.active { color: var(--gold-main) !important; }
        .badge-gold { background-color: var(--gold-main); color: var(--navy-dark); font-weight: 700; }
        .gold-accent-text { color: var(--gold-main); }
        .card-navy-gold { background: #FFFFFF; border: 1px solid #E2E8F0; border-radius: 16px; box-shadow: 0 8px 22px rgba(11, 19, 43, 0.05); }
        .btn-gold { background-color: var(--gold-main); color: var(--navy-dark); font-weight: 700; border: none; }
        .btn-gold:hover { background-color: var(--gold-hover); color: var(--navy-dark); }
        .btn-outline-gold { color: var(--gold-main); border: 1px solid var(--gold-main); font-weight: 600; background: transparent; }
        .btn-outline-gold:hover { background-color: var(--gold-main); color: var(--navy-dark); }
        .mobile-box { background: #F8FAFC; border: 1px solid #CBD5E1; border-left: 4px solid var(--navy-mid); border-radius: 12px; }
        .credit-box { background: #FFFDF5; border: 1px dashed var(--gold-main); border-radius: 12px; }
        .modal-navy-header { background-color: var(--navy-dark); color: var(--gold-main); border-bottom: 1px solid rgba(212, 175, 55, 0.35); }
    </style>
</head>
<body>

<nav class="navbar navbar-expand-lg navbar-dark navbar-navy py-3 shadow-sm">
    <div class="container">
        <a class="navbar-brand fw-bold fs-4" href="index.php"><i class="fas fa-gem me-2"></i>Haqabtire Online Shop</a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#mainNav">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="mainNav">
            <ul class="navbar-nav me-auto mb-2 mb-lg-0 gap-lg-2">
                <li class="nav-item"><a class="nav-link" href="index.php">Home</a></li>
                <li class="nav-item"><a class="nav-link" href="cart.php">Cart <span class="badge rounded-pill badge-gold ms-1"><?= $cart_count ?></span></a></li>
                <li class="nav-item"><a class="nav-link" href="wishlist.php">Wishlist <span class="badge rounded-pill badge-gold ms-1"><?= $wish_count ?></span></a></li>
                <li class="nav-item"><a class="nav-link active" href="checkout.php">Checkout</a></li>
                <li class="nav-item"><a class="nav-link" href="contact.php">Contact</a></li>
            </ul>
            <div class="d-flex flex-wrap align-items-center gap-2 my-2 my-lg-0">
                <?php if ($logged_in_customer): ?>
                    <span class="text-light small me-1"><i class="fas fa-user-circle me-1 gold-accent-text"></i><?= htmlspecialchars($logged_in_customer) ?></span>
                    <a href="checkout.php?customer_logout=1" class="btn btn-outline-gold btn-sm px-3 rounded-pill">Logout</a>
                <?php else: ?>
                    <button type="button" class="btn btn-outline-gold btn-sm px-3 rounded-pill" data-bs-toggle="modal" data-bs-target="#signInModal"><i class="fas fa-sign-in-alt me-1"></i>Sign In</button>
                    <button type="button" class="btn btn-gold btn-sm px-3 rounded-pill" data-bs-toggle="modal" data-bs-target="#signUpModal"><i class="fas fa-user-plus me-1"></i>Sign Up</button>
                <?php endif; ?>
            </div>
        </div>
    </div>
</nav>

<div class="container py-5">
    <h2 class="fw-bold mb-4"><i class="fas fa-credit-card me-2" style="color: var(--gold-main);"></i>Checkout</h2>

    <?php if ($auth_msg !== ''): ?>
        <div class="alert alert-success alert-dismissible fade show rounded-3" role="alert">
            <?= $auth_msg ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <?php if ($auth_error !== ''): ?>
        <div class="alert alert-danger alert-dismissible fade show rounded-3" role="alert">
            <?= htmlspecialchars($auth_error) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <?php if (isset($_GET['logged_out'])): ?>
        <div class="alert alert-secondary alert-dismissible fade show rounded-3" role="alert">
            You have been signed out.
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <?php if ($success_msg !== ''): ?>
        <div class="alert alert-success rounded-3 p-4 shadow-sm">
            <h5 class="fw-bold mb-1"><?= htmlspecialchars($success_msg) ?></h5>
            <p class="mb-2">Your order reference number is <strong>#<?= intval($last_order_id) ?></strong>.</p>
            <a href="index.php" class="btn btn-sm btn-dark rounded-pill px-3">Back to Store</a>
        </div>
    <?php endif; ?>

    <?php if ($error_msg !== ''): ?>
        <div class="alert alert-danger rounded-3"><?= htmlspecialchars($error_msg) ?></div>
    <?php endif; ?>

    <?php if (empty($checkout_items) && $success_msg === ''): ?>
        <div class="card-navy-gold p-5 text-center">
            <h5 class="fw-bold">No items ready for checkout</h5>
            <p class="text-muted">Add items to your cart first.</p>
            <a href="index.php" class="btn btn-gold rounded-pill px-4">Go to Store</a>
        </div>
    <?php elseif (!empty($checkout_items)): ?>
        <form method="POST" action="checkout.php" enctype="multipart/form-data">
            <div class="row g-4">
                <div class="col-lg-7">
                    <div class="card-navy-gold p-4">
                        <h5 class="fw-bold mb-3 pb-2 border-bottom">Customer & Delivery Information</h5>

                        <div class="row g-3 mb-3">
                            <div class="col-md-6">
                                <label class="form-label fw-semibold">Full Name *</label>
                                <input type="text" name="customer_name" class="form-control" value="<?= htmlspecialchars($logged_in_customer ?? '') ?>" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-semibold">Phone Number *</label>
                                <input type="text" name="customer_phone" class="form-control" required placeholder="e.g. +252 90 7XXXXXX">
                            </div>
                        </div>

                        <div class="row g-3 mb-3">
                            <div class="col-md-4">
                                <label class="form-label fw-semibold">Country</label>
                                <input type="text" name="country" class="form-control" value="Somalia">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label fw-semibold">City</label>
                                <input type="text" name="city" class="form-control" value="Bosaso">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label fw-semibold">Address</label>
                                <input type="text" name="address" class="form-control" placeholder="Street / District">
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-semibold">Payment Method *</label>
                            <select name="payment_method" id="paymentMethod" class="form-select" onchange="togglePaymentFields()">
                                <option value="Cash">Cash (Pay on Delivery / Direct)</option>
                                <option value="Mobile Money (Sahal)">Mobile Money — Sahal</option>
                                <option value="Mobile Money (ZAAD)">Mobile Money — ZAAD</option>
                                <option value="Online Credit">Online Credit (Debt Account)</option>
                            </select>
                            <small class="text-muted">Cash, Sahal, and ZAAD are direct payments (non-credit). Online Credit creates a credit/debt account.</small>
                        </div>

                        <!-- MOBILE MONEY (SAHAL / ZAAD) INFO BOX -->
                        <div id="mobileMoneyFields" class="mobile-box p-3 mb-3" style="display: none;">
                            <h6 class="fw-bold mb-1" id="mobileProviderTitle"><i class="fas fa-mobile-alt me-1"></i>Mobile Money Payment</h6>
                            <div class="mb-2">
                                <span class="small fw-semibold">Send payment to number:</span>
                                <span class="badge bg-dark text-warning fs-6 ms-1" id="receivingNumberBadge">—</span>
                            </div>
                            <p class="small text-muted mb-2" id="mobileProviderHint">Send the total amount to the number above and enter your sending number or transaction reference.</p>
                            <div>
                                <label class="form-label fw-semibold small">Your Sending Number / Transaction Ref (Optional)</label>
                                <input type="text" name="mobile_ref" id="mobileRefInput" class="form-control form-control-sm" placeholder="e.g. 0907XXXXXX or Txn ID">
                            </div>
                        </div>

                        <!-- ONLINE CREDIT (DEBT) FIELDS -->
                        <div id="creditFields" class="credit-box p-3 mb-3" style="display: none;">
                            <h6 class="fw-bold mb-2"><i class="fas fa-id-card me-1" style="color: var(--gold-main);"></i>Online Credit Verification (Debt Account)</h6>
                            <div class="mb-3">
                                <label class="form-label fw-semibold">National ID / Passport Number *</label>
                                <input type="text" name="national_id" id="nationalIdInput" class="form-control" placeholder="Enter ID or Passport number">
                            </div>
                            <div class="mb-3">
                                <label class="form-label fw-semibold">Wakhtiga / Taariikhda Aad Bixinayso Deynta (Due Date) *</label>
                                <input type="date" name="due_date" id="dueDateInput" class="form-control" min="<?= date('Y-m-d') ?>" value="<?= date('Y-m-d', strtotime('+7 days')) ?>">
                                <small class="text-muted">Dooro taariikhda uu dhacayo wakhtiga deynta lagu bixinayo.</small>
                            </div>
                            <div>
                                <label class="form-label fw-semibold">National ID / Passport Photo *</label>
                                <input type="file" name="id_image" id="idImageInput" class="form-control" accept=".jpg,.jpeg,.png,.webp">
                                <small class="text-muted">Allowed formats: JPG, JPEG, PNG, WEBP (Max 5MB).</small>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-semibold">Order Notes (Optional)</label>
                            <textarea name="notes" rows="2" class="form-control" placeholder="Delivery instructions or notes..."></textarea>
                        </div>
                    </div>
                </div>

                <div class="col-lg-5">
                    <div class="card-navy-gold p-4">
                        <h5 class="fw-bold mb-3 pb-2 border-bottom">Order Summary</h5>
                        <?php foreach ($checkout_items as $ci): ?>
                            <div class="d-flex justify-content-between align-items-start mb-2 pb-2 border-bottom small">
                                <div>
                                    <div class="fw-semibold"><?= htmlspecialchars($ci['item_name']) ?></div>
                                    <div class="text-muted">Qty: <?= intval($ci['quantity']) ?> &times; $<?= number_format($ci['price'], 2) ?></div>
                                </div>
                                <div class="fw-bold">$<?= number_format($ci['subtotal'], 2) ?></div>
                            </div>
                        <?php endforeach; ?>
                        <div class="d-flex justify-content-between align-items-center fs-5 fw-bold my-3">
                            <span>Total</span>
                            <span>$<?= number_format($total_amount, 2) ?></span>
                        </div>
                        <button type="submit" name="place_order" class="btn btn-gold w-100 py-2 rounded-3">
                            <i class="fas fa-check-circle me-1"></i>Place Order
                        </button>
                    </div>
                </div>
            </div>
        </form>
    <?php endif; ?>
</div>

<!-- SIGN IN MODAL -->
<div class="modal fade" id="signInModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 rounded-4 overflow-hidden">
            <div class="modal-header modal-navy-header">
                <h5 class="modal-title fw-bold">Sign In</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" action="checkout.php">
                <div class="modal-body p-4">
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Email</label>
                        <input type="email" name="email" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Password</label>
                        <input type="password" name="password" class="form-control" required>
                    </div>
                </div>
                <div class="modal-footer bg-light">
                    <button type="submit" name="customer_signin" class="btn btn-gold w-100 rounded-3">Sign In</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- SIGN UP MODAL -->
<div class="modal fade" id="signUpModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 rounded-4 overflow-hidden">
            <div class="modal-header modal-navy-header">
                <h5 class="modal-title fw-bold">Create Account</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" action="checkout.php">
                <div class="modal-body p-4">
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Full Name</label>
                        <input type="text" name="full_name" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Email</label>
                        <input type="email" name="email" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Phone</label>
                        <input type="text" name="phone" class="form-control">
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Password</label>
                        <input type="password" name="password" class="form-control" required>
                    </div>
                </div>
                <div class="modal-footer bg-light">
                    <button type="submit" name="customer_signup" class="btn btn-gold w-100 rounded-3">Sign Up</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
function togglePaymentFields() {
    const method = document.getElementById('paymentMethod').value;
    const mobileBox = document.getElementById('mobileMoneyFields');
    const creditBox = document.getElementById('creditFields');
    const titleEl = document.getElementById('mobileProviderTitle');
    const badgeEl = document.getElementById('receivingNumberBadge');

    mobileBox.style.display = 'none';
    creditBox.style.display = 'none';

    if (method === 'Mobile Money (Sahal)') {
        mobileBox.style.display = 'block';
        titleEl.innerHTML = '<i class="fas fa-mobile-alt me-1"></i>Sahal Payment';
        badgeEl.textContent = '0907376825';
    } else if (method === 'Mobile Money (ZAAD)') {
        mobileBox.style.display = 'block';
        titleEl.innerHTML = '<i class="fas fa-mobile-alt me-1"></i>ZAAD Payment';
        badgeEl.textContent = '063XXXXXXX';
    } else if (method === 'Online Credit') {
        creditBox.style.display = 'block';
    }
}
togglePaymentFields();
</script>
</body>
</html>