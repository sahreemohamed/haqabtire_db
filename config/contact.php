<?php
session_start();
require_once __DIR__ . '/db.php';

$session_id = session_id();
$auth_msg   = "";
$auth_error = "";
$success_msg = "";
$error_msg   = "";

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
    header("Location: contact.php?logged_out=1");
    exit();
}

// Handle Contact Message
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['send_message'])) {
    $sender_name  = trim($_POST['sender_name'] ?? '');
    $sender_phone = trim($_POST['sender_phone'] ?? '');
    $sender_email = trim($_POST['sender_email'] ?? '');
    $subject      = trim($_POST['subject'] ?? 'General Inquiry');
    $message      = trim($_POST['message'] ?? '');

    if ($sender_name === '' || $message === '') {
        $error_msg = "Please enter your full name and message.";
    } else {
        try {
            $stmt = $conn->prepare("
                INSERT INTO messages (sender_name, sender_phone, sender_email, subject, message, status)
                VALUES (?, ?, ?, ?, ?, 'Unread')
            ");
            $stmt->execute([$sender_name, $sender_phone, $sender_email, $subject, $message]);
            $success_msg = "Thank you! Your message has been received and our team will get back to you shortly.";
        } catch (Exception $e) {
            $error_msg = "Failed to send message: " . $e->getMessage();
        }
    }
}

$cart_count = 0;
if (isset($_SESSION['cart']) && is_array($_SESSION['cart'])) {
    foreach ($_SESSION['cart'] as $cItem) {
        $cart_count += intval($cItem['qty'] ?? 1);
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
    <title>Contact Us — Haqabtire Online Shop</title>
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
        .card-navy-gold { background: #FFFFFF; border: 1px solid #E2E8F0; border-radius: 18px; box-shadow: 0 10px 24px rgba(11, 19, 43, 0.06); }
        .header-banner { background: linear-gradient(135deg, var(--navy-dark), var(--navy-mid)); color: #FFFFFF; border-radius: 14px; border-left: 5px solid var(--gold-main); }
        .btn-gold { background-color: var(--gold-main); color: var(--navy-dark); font-weight: 700; border: none; }
        .btn-gold:hover { background-color: var(--gold-hover); color: var(--navy-dark); }
        .btn-outline-gold { color: var(--gold-main); border: 1px solid var(--gold-main); font-weight: 600; background: transparent; }
        .btn-outline-gold:hover { background-color: var(--gold-main); color: var(--navy-dark); }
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
                <li class="nav-item"><a class="nav-link" href="checkout.php">Checkout</a></li>
                <li class="nav-item"><a class="nav-link active" href="contact.php">Contact</a></li>
            </ul>
            <div class="d-flex flex-wrap align-items-center gap-2 my-2 my-lg-0">
                <?php if ($logged_in_customer): ?>
                    <span class="text-light small me-1"><i class="fas fa-user-circle me-1 gold-accent-text"></i><?= htmlspecialchars($logged_in_customer) ?></span>
                    <a href="contact.php?customer_logout=1" class="btn btn-outline-gold btn-sm px-3 rounded-pill">Logout</a>
                <?php else: ?>
                    <button type="button" class="btn btn-outline-gold btn-sm px-3 rounded-pill" data-bs-toggle="modal" data-bs-target="#signInModal"><i class="fas fa-sign-in-alt me-1"></i>Sign In</button>
                    <button type="button" class="btn btn-gold btn-sm px-3 rounded-pill" data-bs-toggle="modal" data-bs-target="#signUpModal"><i class="fas fa-user-plus me-1"></i>Sign Up</button>
                <?php endif; ?>
            </div>
        </div>
    </div>
</nav>

<div class="container py-5" style="max-width: 780px;">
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

    <div class="card-navy-gold p-4 p-md-5">
        <div class="header-banner p-4 mb-4">
            <h3 class="fw-bold mb-1"><i class="fas fa-envelope-open-text me-2" style="color: var(--gold-main);"></i>Contact Us</h3>
            <p class="mb-0 text-light opacity-75 small">Have a question about an order, product, or Online Credit? Send us a message.</p>
        </div>

        <?php if ($success_msg !== ''): ?>
            <div class="alert alert-success rounded-3"><?= htmlspecialchars($success_msg) ?></div>
        <?php endif; ?>

        <?php if ($error_msg !== ''): ?>
            <div class="alert alert-danger rounded-3"><?= htmlspecialchars($error_msg) ?></div>
        <?php endif; ?>

        <form method="POST" action="contact.php">
            <div class="row g-3 mb-3">
                <div class="col-md-6">
                    <label class="form-label fw-semibold">Full Name *</label>
                    <input type="text" name="sender_name" class="form-control" required placeholder="Your full name">
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-semibold">Phone Number</label>
                    <input type="text" name="sender_phone" class="form-control" placeholder="e.g. +252 90 7XXXXXX">
                </div>
            </div>

            <div class="row g-3 mb-3">
                <div class="col-md-6">
                    <label class="form-label fw-semibold">Email Address</label>
                    <input type="email" name="sender_email" class="form-control" placeholder="name@example.com">
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-semibold">Subject</label>
                    <input type="text" name="subject" class="form-control" placeholder="Order inquiry, credit support, etc.">
                </div>
            </div>

            <div class="mb-4">
                <label class="form-label fw-semibold">Message *</label>
                <textarea name="message" rows="4" class="form-control" required placeholder="Write your message here..."></textarea>
            </div>

            <button type="submit" name="send_message" class="btn btn-gold w-100 py-2 rounded-3 fs-6">
                <i class="fas fa-paper-plane me-2"></i>Send Message
            </button>
        </form>
    </div>
</div>

<!-- SIGN IN MODAL -->
<div class="modal fade" id="signInModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 rounded-4 overflow-hidden shadow">
            <div class="modal-header modal-navy-header">
                <h5 class="modal-title fw-bold"><i class="fas fa-sign-in-alt me-2"></i>Sign In</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" action="contact.php">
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
            <form method="POST" action="contact.php">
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