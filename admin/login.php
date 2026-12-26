<?php
session_start();
require_once __DIR__ . '/../config/db.php';

if (isset($_SESSION['admin_id'])) {
    header("Location: dashboard.php");
    exit();
}

$error_msg   = "";
$success_msg = "";

// Ensure admins table exists and create default admin if empty
try {
    $conn->exec("
        CREATE TABLE IF NOT EXISTS `admins` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `username` VARCHAR(100) NOT NULL UNIQUE,
            `password` VARCHAR(255) NOT NULL,
            `full_name` VARCHAR(150) DEFAULT 'Administrator',
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB
    ");

    $countStmt = $conn->query("SELECT COUNT(*) FROM admins");
    if (intval($countStmt->fetchColumn()) === 0) {
        $defaultPass = password_hash("admin123", PASSWORD_DEFAULT);
        $seed = $conn->prepare("INSERT INTO admins (username, password, full_name) VALUES (?, ?, ?)");
        $seed->execute(['admin', $defaultPass, 'System Admin']);
        $success_msg = "Default admin created: Username = <strong>admin</strong> | Password = <strong>admin123</strong>";
    }
} catch (Exception $e) {
    $error_msg = "Database setup warning: " . $e->getMessage();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['admin_login'])) {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($username === '' || $password === '') {
        $error_msg = "Please enter both username and password.";
    } else {
        try {
            $stmt = $conn->prepare("SELECT * FROM admins WHERE username = ? LIMIT 1");
            $stmt->execute([$username]);
            $admin = $stmt->fetch();

            $valid = false;
            if ($admin) {
                if (password_verify($password, $admin['password']) || hash_equals($admin['password'], $password)) {
                    $valid = true;
                }
            }

            if ($valid) {
                $_SESSION['admin_id']   = intval($admin['id']);
                $_SESSION['admin_user'] = $admin['username'];
                $_SESSION['admin_name'] = $admin['full_name'] ?? $admin['username'];
                header("Location: dashboard.php");
                exit();
            } else {
                $error_msg = "Invalid admin username or password.";
            }
        } catch (Exception $e) {
            $error_msg = "Login error: " . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Login — Haqabtire Online Shop</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root {
            --navy-dark: #0B132B;
            --navy-mid: #162447;
            --gold-main: #D4AF37;
            --gold-hover: #C29B22;
        }
        body {
            background: linear-gradient(135deg, var(--navy-dark) 0%, var(--navy-mid) 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            font-family: 'Segoe UI', sans-serif;
            padding: 20px;
        }
        .login-card {
            background: #FFFFFF;
            border-radius: 20px;
            border: 1px solid rgba(212, 175, 55, 0.45);
            box-shadow: 0 20px 45px rgba(0, 0, 0, 0.35);
            max-width: 430px;
            width: 100%;
            overflow: hidden;
        }
        .login-header {
            background-color: var(--navy-dark);
            color: var(--gold-main);
            padding: 28px 24px;
            text-align: center;
            border-bottom: 2px solid var(--gold-main);
        }
        .btn-gold {
            background-color: var(--gold-main);
            color: var(--navy-dark);
            font-weight: 700;
            border: none;
        }
        .btn-gold:hover {
            background-color: var(--gold-hover);
            color: var(--navy-dark);
        }
    </style>
</head>
<body>

<div class="login-card">
    <div class="login-header">
        <div class="fs-2 mb-1"><i class="fas fa-gem"></i></div>
        <h4 class="fw-bold mb-1">Haqabtire Online Shop</h4>
        <small class="text-light opacity-75">Admin Control Panel</small>
    </div>

    <div class="p-4 p-md-5">
        <?php if ($success_msg !== ''): ?>
            <div class="alert alert-info small rounded-3"><?= $success_msg ?></div>
        <?php endif; ?>

        <?php if ($error_msg !== ''): ?>
            <div class="alert alert-danger small rounded-3"><?= htmlspecialchars($error_msg) ?></div>
        <?php endif; ?>

        <form method="POST" action="login.php">
            <div class="mb-3">
                <label class="form-label fw-semibold">Username</label>
                <input type="text" name="username" class="form-control" required autofocus placeholder="Enter admin username">
            </div>
            <div class="mb-4">
                <label class="form-label fw-semibold">Password</label>
                <input type="password" name="password" class="form-control" required placeholder="Enter admin password">
            </div>
            <button type="submit" name="admin_login" class="btn btn-gold w-100 py-2 rounded-3 fs-6">
                <i class="fas fa-lock-open me-2"></i>Sign In to Admin
            </button>
        </form>

        <div class="text-center mt-4">
            <a href="../config/index.php" class="text-decoration-none small text-muted">
                <i class="fas fa-arrow-left me-1"></i>Back to Storefront
            </a>
        </div>
    </div>
</div>

</body>
</html>