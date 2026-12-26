<?php
session_start();
require_once __DIR__ . '/db.php';

if (!isset($_SESSION['cart']) || !is_array($_SESSION['cart'])) {
    $_SESSION['cart'] = [];
}

$session_id = session_id();
$auth_msg   = "";
$auth_error = "";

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
    header("Location: cart.php?logged_out=1");
    exit();
}

// Add item to cart
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_to_cart'])) {
    $product_id = intval($_POST['product_id'] ?? 0);
    $qty        = max(1, intval($_POST['qty'] ?? 1));
    $color      = trim($_POST['color'] ?? '');
    $size       = trim($_POST['size'] ?? '');
    $type       = trim($_POST['type'] ?? 'product');

    $cart_key = $type . '_' . $product_id . '_' . md5($color . '|' . $size);

    if (isset($_SESSION['cart'][$cart_key])) {
        $_SESSION['cart'][$cart_key]['qty'] += $qty;
    } else {
        $_SESSION['cart'][$cart_key] = [
            'id'    => $product_id,
            'qty'   => $qty,
            'color' => $color,
            'size'  => $size,
            'type'  => $type
        ];
    }

    header("Location: cart.php?updated=1");
    exit();
}

// Update quantities
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_cart'])) {
    $quantities = $_POST['quantities'] ?? [];
    foreach ($quantities as $key => $qty) {
        $qty = intval($qty);
        if (isset($_SESSION['cart'][$key])) {
            if ($qty <= 0) {
                unset($_SESSION['cart'][$key]);
            } else {
                $_SESSION['cart'][$key]['qty'] = $qty;
            }
        }
    }
    header("Location: cart.php?updated=1");
    exit();
}

// Remove single item
if (isset($_GET['remove'])) {
    $key = $_GET['remove'];
    if (isset($_SESSION['cart'][$key])) {
        unset($_SESSION['cart'][$key]);
    }
    header("Location: cart.php?updated=1");
    exit();
}

// Clear entire cart
if (isset($_GET['clear'])) {
    $_SESSION['cart'] = [];
    header("Location: cart.php?updated=1");
    exit();
}

$cart_items   = [];
$total_amount = 0.00;
$cart_count   = 0;

foreach ($_SESSION['cart'] as $key => $item) {
    $item_id = intval($item['id'] ?? $item['product_id'] ?? 0);
    $qty     = max(1, intval($item['qty'] ?? 1));
    $type    = $item['type'] ?? 'product';

    $name     = 'Item';
    $price    = 0.00;
    $imageSrc = '';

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
            $name  = $row['title'] ?? 'Banner Offer';
            $price = floatval($row['price'] ?? 0);
            if (!empty($row['image'])) {
                if (file_exists(__DIR__ . '/uploads/banners/' . $row['image'])) {
                    $imageSrc = 'uploads/banners/' . htmlspecialchars($row['image']);
                } elseif (file_exists(__DIR__ . '/uploads/' . $row['image'])) {
                    $imageSrc = 'uploads/' . htmlspecialchars($row['image']);
                }
            }
        }
    } else {
        $stmt = $conn->prepare("SELECT * FROM products WHERE id = ?");
        $stmt->execute([$item_id]);
        $row = $stmt->fetch();

        if ($row) {
            $name  = $row['name'] ?? 'Product';
            $price = floatval($row['price'] ?? 0);
            if (!empty($row['image'])) {
                if (file_exists(__DIR__ . '/uploads/products/' . $row['image'])) {
                    $imageSrc = 'uploads/products/' . htmlspecialchars($row['image']);
                } elseif (file_exists(__DIR__ . '/uploads/' . $row['image'])) {
                    $imageSrc = 'uploads/' . htmlspecialchars($row['image']);
                }
            }
        }
    }

    $subtotal      = $price * $qty;
    $total_amount += $subtotal;
    $cart_count   += $qty;

    $cart_items[$key] = [
        'key'      => $key,
        'id'       => $item_id,
        'name'     => $name,
        'price'    => $price,
        'qty'      => $qty,
        'color'    => $item['color'] ?? '',
        'size'     => $item['size'] ?? '',
        'imageSrc' => $imageSrc,
        'subtotal' => $subtotal
    ];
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
    <title>Shopping Cart — Haqabtire Online Shop</title>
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
        .btn-navy { background-color: var(--navy-dark); color: #FFFFFF; font-weight: 600; border: 1px solid var(--gold-main); }
        .btn-navy:hover { background-color: var(--navy-mid); color: var(--gold-main); }
        .thumb-box { width: 56px; height: 56px; border-radius: 10px; background: #F8FAFC; border: 1px solid #E2E8F0; display: flex; align-items: center; justify-content: center; overflow: hidden; flex-shrink: 0; }
        .thumb-box img { max-width: 100%; max-height: 100%; object-fit: cover; }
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
                <li class="nav-item"><a class="nav-link active" href="cart.php">Cart <span class="badge rounded-pill badge-gold ms-1"><?= $cart_count ?></span></a></li>
                <li class="nav-item"><a class="nav-link" href="wishlist.php">Wishlist <span class="badge rounded-pill badge-gold ms-1"><?= $wish_count ?></span></a></li>
                <li class="nav-item"><a class="nav-link" href="checkout.php">Checkout</a></li>
                <li class="nav-item"><a class="nav-link" href="contact.php">Contact</a></li>
            </ul>
            <div class="d-flex flex-wrap align-items-center gap-2 my-2 my-lg-0">
                <?php if ($logged_in_customer): ?>
                    <span class="text-light small me-1"><i class="fas fa-user-circle me-1 gold-accent-text"></i><?= htmlspecialchars($logged_in_customer) ?></span>
                    <a href="cart.php?customer_logout=1" class="btn btn-outline-gold btn-sm px-3 rounded-pill">Logout</a>
                <?php else: ?>
                    <button type="button" class="btn btn-outline-gold btn-sm px-3 rounded-pill" data-bs-toggle="modal" data-bs-target="#signInModal"><i class="fas fa-sign-in-alt me-1"></i>Sign In</button>
                    <button type="button" class="btn btn-gold btn-sm px-3 rounded-pill" data-bs-toggle="modal" data-bs-target="#signUpModal"><i class="fas fa-user-plus me-1"></i>Sign Up</button>
                <?php endif; ?>
            </div>
        </div>
    </div>
</nav>

<div class="container py-5">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
        <div>
            <h2 class="fw-bold m-0"><i class="fas fa-shopping-bag me-2" style="color: var(--gold-main);"></i>Shopping Cart</h2>
            <small class="text-muted">Review your selected items before checkout</small>
        </div>
        <div class="d-flex gap-2">
            <a href="index.php" class="btn btn-navy btn-sm rounded-pill px-3">Continue Shopping</a>
            <a href="wishlist.php" class="btn btn-outline-secondary btn-sm rounded-pill px-3">Wishlist</a>
        </div>
    </div>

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

    <?php if (isset($_GET['updated'])): ?>
        <div class="alert alert-success alert-dismissible fade show rounded-3" role="alert">
            Your shopping cart has been updated.
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <?php if (empty($cart_items)): ?>
        <div class="card-navy-gold p-5 text-center">
            <i class="fas fa-shopping-cart fs-1 mb-3" style="color: var(--gold-main);"></i>
            <h4 class="fw-bold">Your cart is empty</h4>
            <p class="text-muted mb-4">Explore our collection and add items to your cart to get started.</p>
            <a href="index.php" class="btn btn-gold rounded-pill px-4 py-2">Browse Products</a>
        </div>
    <?php else: ?>
        <form method="POST" action="cart.php">
            <div class="row g-4">
                <div class="col-lg-8">
                    <div class="card-navy-gold p-4">
                        <div class="table-responsive">
                            <table class="table align-middle mb-0">
                                <thead>
                                    <tr class="text-muted small text-uppercase">
                                        <th>Item</th>
                                        <th>Price</th>
                                        <th style="width: 115px;">Qty</th>
                                        <th>Subtotal</th>
                                        <th></th>
                                    </tr>
                                </thead>
                                <tbody>
                                <?php foreach ($cart_items as $ci): ?>
                                    <tr>
                                        <td>
                                            <div class="d-flex align-items-center gap-3">
                                                <div class="thumb-box">
                                                    <?php if ($ci['imageSrc'] !== ''): ?>
                                                        <img src="<?= $ci['imageSrc'] ?>" alt="<?= htmlspecialchars($ci['name']) ?>">
                                                    <?php else: ?>
                                                        <i class="fas fa-gem" style="color: var(--gold-main);"></i>
                                                    <?php endif; ?>
                                                </div>
                                                <div>
                                                    <div class="fw-bold"><?= htmlspecialchars($ci['name']) ?></div>
                                                    <?php if ($ci['color'] !== '' || $ci['size'] !== ''): ?>
                                                        <small class="text-muted">
                                                            <?= $ci['color'] !== '' ? 'Color: ' . htmlspecialchars($ci['color']) : '' ?>
                                                            <?= ($ci['color'] !== '' && $ci['size'] !== '') ? ' • ' : '' ?>
                                                            <?= $ci['size'] !== '' ? 'Size: ' . htmlspecialchars($ci['size']) : '' ?>
                                                        </small>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                        </td>
                                        <td class="fw-semibold">$<?= number_format($ci['price'], 2) ?></td>
                                        <td>
                                            <input type="number" name="quantities[<?= htmlspecialchars($ci['key']) ?>]" value="<?= intval($ci['qty']) ?>" min="0" class="form-control form-control-sm text-center">
                                        </td>
                                        <td class="fw-bold">$<?= number_format($ci['subtotal'], 2) ?></td>
                                        <td class="text-end">
                                            <a href="cart.php?remove=<?= urlencode($ci['key']) ?>" class="btn btn-sm btn-outline-danger rounded-3" title="Remove item">
                                                <i class="fas fa-trash-alt"></i>
                                            </a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>

                        <div class="d-flex flex-wrap justify-content-between align-items-center border-top pt-3 mt-4 gap-2">
                            <a href="cart.php?clear=1" class="btn btn-outline-secondary btn-sm rounded-pill px-3">Clear Cart</a>
                            <button type="submit" name="update_cart" class="btn btn-navy btn-sm rounded-pill px-4">Update Cart</button>
                        </div>
                    </div>
                </div>

                <div class="col-lg-4">
                    <div class="card-navy-gold p-4">
                        <h5 class="fw-bold mb-3 pb-2 border-bottom">Order Summary</h5>
                        <div class="d-flex justify-content-between mb-2">
                            <span class="text-muted">Total Quantity</span>
                            <span class="fw-bold"><?= $cart_count ?></span>
                        </div>
                        <div class="d-flex justify-content-between mb-3">
                            <span class="text-muted">Line Items</span>
                            <span class="fw-bold"><?= count($cart_items) ?></span>
                        </div>
                        <div class="d-flex justify-content-between align-items-center fs-5 fw-bold border-top pt-3 mb-4">
                            <span>Total</span>
                            <span style="background: rgba(212, 175, 55, 0.22); padding: 4px 10px; border-radius: 8px;">
                                $<?= number_format($total_amount, 2) ?>
                            </span>
                        </div>
                        <a href="checkout.php" class="btn btn-gold w-100 py-2 rounded-3">
                            Proceed to Checkout <i class="fas fa-arrow-right ms-1"></i>
                        </a>
                    </div>
                </div>
            </div>
        </form>
    <?php endif; ?>
</div>

<!-- SIGN IN MODAL -->
<div class="modal fade" id="signInModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 rounded-4 overflow-hidden shadow">
            <div class="modal-header modal-navy-header">
                <h5 class="modal-title fw-bold"><i class="fas fa-sign-in-alt me-2"></i>Sign In</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" action="cart.php">
                <div class="modal-body p-4">
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Email Address *</label>
                        <input type="email" name="email" class="form-control" required placeholder="name@example.com">
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Password *</label>
                        <input type="password" name="password" class="form-control" required placeholder="Enter password">
                    </div>
                    <button type="submit" name="customer_signin" class="btn btn-gold w-100 py-2 rounded-3">Sign In</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- SIGN UP MODAL -->
<div class="modal fade" id="signUpModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 rounded-4 overflow-hidden shadow">
            <div class="modal-header modal-navy-header">
                <h5 class="modal-title fw-bold"><i class="fas fa-user-plus me-2"></i>Sign Up</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" action="cart.php">
                <div class="modal-body p-4">
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Full Name *</label>
                        <input type="text" name="full_name" class="form-control" required placeholder="Your full name">
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Email Address *</label>
                        <input type="email" name="email" class="form-control" required placeholder="name@example.com">
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Phone Number</label>
                        <input type="text" name="phone" class="form-control" placeholder="e.g. +252 90 7XXXXXX">
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Password *</label>
                        <input type="password" name="password" class="form-control" required placeholder="Create a password">
                    </div>
                    <button type="submit" name="customer_signup" class="btn btn-gold w-100 py-2 rounded-3">Create Account</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>