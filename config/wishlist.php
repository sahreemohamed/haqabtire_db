<?php
session_start();
require_once __DIR__ . '/db.php';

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
    header("Location: wishlist.php?logged_out=1");
    exit();
}

// Add product to wishlist
if (isset($_GET['add'])) {
    $product_id = intval($_GET['add']);
    if ($product_id > 0) {
        try {
            $stmt = $conn->prepare("INSERT IGNORE INTO wishlist (session_id, product_id) VALUES (?, ?)");
            $stmt->execute([$session_id, $product_id]);
        } catch (Exception $e) {}
    }
    header("Location: wishlist.php?saved=1");
    exit();
}

// Remove product from wishlist
if (isset($_GET['remove'])) {
    $product_id = intval($_GET['remove']);
    try {
        $stmt = $conn->prepare("DELETE FROM wishlist WHERE session_id = ? AND product_id = ?");
        $stmt->execute([$session_id, $product_id]);
    } catch (Exception $e) {}
    header("Location: wishlist.php?removed=1");
    exit();
}

// Move item from wishlist to session cart
if (isset($_GET['move_to_cart'])) {
    $product_id = intval($_GET['move_to_cart']);
    if ($product_id > 0) {
        if (!isset($_SESSION['cart']) || !is_array($_SESSION['cart'])) {
            $_SESSION['cart'] = [];
        }
        $key = 'product_' . $product_id . '_' . md5('');
        if (isset($_SESSION['cart'][$key])) {
            $_SESSION['cart'][$key]['qty'] += 1;
        } else {
            $_SESSION['cart'][$key] = [
                'id'    => $product_id,
                'qty'   => 1,
                'color' => '',
                'size'  => '',
                'type'  => 'product'
            ];
        }
        try {
            $stmt = $conn->prepare("DELETE FROM wishlist WHERE session_id = ? AND product_id = ?");
            $stmt->execute([$session_id, $product_id]);
        } catch (Exception $e) {}
    }
    header("Location: cart.php?updated=1");
    exit();
}

$items = [];
try {
    $stmt = $conn->prepare("
        SELECT w.*, p.name, p.price, p.image, p.category
        FROM wishlist w
        JOIN products p ON w.product_id = p.id
        WHERE w.session_id = ?
        ORDER BY w.id DESC
    ");
    $stmt->execute([$session_id]);
    $items = $stmt->fetchAll();
} catch (Exception $e) {}

$cart_count = 0;
if (isset($_SESSION['cart']) && is_array($_SESSION['cart'])) {
    foreach ($_SESSION['cart'] as $cItem) {
        $cart_count += intval($cItem['qty'] ?? 1);
    }
}
$wish_count = count($items);
$logged_in_customer = $_SESSION['customer_name'] ?? null;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Wishlist — Haqabtire Online Shop</title>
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
        .card-navy-gold { background: #FFFFFF; border: 1px solid #E2E8F0; border-radius: 16px; transition: transform 0.2s ease, border-color 0.2s ease; }
        .card-navy-gold:hover { transform: translateY(-3px); border-color: var(--gold-main); box-shadow: 0 10px 24px rgba(11, 19, 43, 0.08); }
        .btn-gold { background-color: var(--gold-main); color: var(--navy-dark); font-weight: 700; border: none; }
        .btn-gold:hover { background-color: var(--gold-hover); color: var(--navy-dark); }
        .btn-outline-gold { color: var(--gold-main); border: 1px solid var(--gold-main); font-weight: 600; background: transparent; }
        .btn-outline-gold:hover { background-color: var(--gold-main); color: var(--navy-dark); }
        .btn-navy { background-color: var(--navy-dark); color: #FFFFFF; font-weight: 600; border: 1px solid var(--gold-main); }
        .btn-navy:hover { background-color: var(--navy-mid); color: var(--gold-main); }
        .wish-img-box { height: 175px; background: #F8FAFC; border-radius: 12px; border: 1px solid #EEF2F6; display: flex; align-items: center; justify-content: center; overflow: hidden; }
        .wish-img-box img { max-height: 100%; max-width: 100%; object-fit: cover; }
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
                <li class="nav-item"><a class="nav-link active" href="wishlist.php">Wishlist <span class="badge rounded-pill badge-gold ms-1"><?= $wish_count ?></span></a></li>
                <li class="nav-item"><a class="nav-link" href="checkout.php">Checkout</a></li>
                <li class="nav-item"><a class="nav-link" href="contact.php">Contact</a></li>
            </ul>
            <div class="d-flex flex-wrap align-items-center gap-2 my-2 my-lg-0">
                <?php if ($logged_in_customer): ?>
                    <span class="text-light small me-1"><i class="fas fa-user-circle me-1 gold-accent-text"></i><?= htmlspecialchars($logged_in_customer) ?></span>
                    <a href="wishlist.php?customer_logout=1" class="btn btn-outline-gold btn-sm px-3 rounded-pill">Logout</a>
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
            <h2 class="fw-bold m-0"><i class="fas fa-heart me-2" style="color: var(--gold-main);"></i>My Wishlist</h2>
            <small class="text-muted">Saved items for future purchase or quick move to cart</small>
        </div>
        <div class="d-flex gap-2">
            <a href="index.php" class="btn btn-navy btn-sm rounded-pill px-3">Browse Products</a>
            <a href="cart.php" class="btn btn-gold btn-sm rounded-pill px-3">Go to Cart</a>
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

    <?php if (isset($_GET['saved'])): ?>
        <div class="alert alert-success alert-dismissible fade show rounded-3" role="alert">
            Item saved to your wishlist.
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <?php if (isset($_GET['removed'])): ?>
        <div class="alert alert-warning alert-dismissible fade show rounded-3" role="alert">
            Item removed from your wishlist.
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <?php if (empty($items)): ?>
        <div class="card-navy-gold p-5 text-center">
            <i class="far fa-heart fs-1 mb-3" style="color: var(--gold-main);"></i>
            <h4 class="fw-bold">Your wishlist is empty</h4>
            <p class="text-muted mb-4">Save products while browsing so you can easily find them later.</p>
            <a href="index.php" class="btn btn-gold rounded-pill px-4 py-2">Explore Collection</a>
        </div>
    <?php else: ?>
        <div class="row g-4">
            <?php foreach ($items as $item): ?>
                <?php
                    $imgSrc = '';
                    if (!empty($item['image'])) {
                        if (file_exists(__DIR__ . '/uploads/products/' . $item['image'])) {
                            $imgSrc = 'uploads/products/' . htmlspecialchars($item['image']);
                        } elseif (file_exists(__DIR__ . '/uploads/' . $item['image'])) {
                            $imgSrc = 'uploads/' . htmlspecialchars($item['image']);
                        }
                    }
                ?>
                <div class="col-sm-6 col-md-4 col-lg-3">
                    <div class="card-navy-gold p-3 h-100 d-flex flex-column">
                        <div class="wish-img-box mb-3">
                            <?php if ($imgSrc !== ''): ?>
                                <img src="<?= $imgSrc ?>" alt="<?= htmlspecialchars($item['name']) ?>">
                            <?php else: ?>
                                <i class="fas fa-gem fs-1" style="color: var(--gold-main);"></i>
                            <?php endif; ?>
                        </div>
                        <small class="text-muted text-uppercase fw-semibold"><?= htmlspecialchars($item['category'] ?? 'General') ?></small>
                        <h6 class="fw-bold mt-1 mb-2"><?= htmlspecialchars($item['name']) ?></h6>
                        <div class="fw-bold fs-5 mb-3">$<?= number_format(floatval($item['price']), 2) ?></div>

                        <div class="mt-auto d-flex gap-2">
                            <a href="wishlist.php?move_to_cart=<?= intval($item['product_id']) ?>" class="btn btn-gold btn-sm flex-fill rounded-3 py-2">
                                <i class="fas fa-cart-plus me-1"></i> Move to Cart
                            </a>
                            <a href="wishlist.php?remove=<?= intval($item['product_id']) ?>" class="btn btn-outline-danger btn-sm rounded-3 d-flex align-items-center px-3" title="Remove">
                                <i class="fas fa-trash"></i>
                            </a>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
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
            <form method="POST" action="wishlist.php">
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
            <form method="POST" action="wishlist.php">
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