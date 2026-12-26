<?php
session_start();
require_once __DIR__ . '/../config/db.php';

if (!isset($_SESSION['admin_id'])) {
    header("Location: login.php");
    exit();
}

$admin_name = $_SESSION['admin_name'] ?? $_SESSION['admin_user'] ?? 'Admin';

function safeCount(PDO $conn, string $sql, array $params = []): int {
    try {
        $stmt = $conn->prepare($sql);
        $stmt->execute($params);
        return intval($stmt->fetchColumn());
    } catch (Exception $e) {
        return 0;
    }
}

function safeSum(PDO $conn, string $sql, array $params = []): float {
    try {
        $stmt = $conn->prepare($sql);
        $stmt->execute($params);
        return floatval($stmt->fetchColumn());
    } catch (Exception $e) {
        return 0.00;
    }
}

$total_products  = safeCount($conn, "SELECT COUNT(*) FROM products");
$total_orders    = safeCount($conn, "SELECT COUNT(*) FROM orders");
$total_revenue   = safeSum($conn, "SELECT COALESCE(SUM(total_amount), 0) FROM orders WHERE status != 'Cancelled'");
$total_debt      = safeSum($conn, "SELECT COALESCE(SUM(amount_debt - paid_amount), 0) FROM customer_debts WHERE status != 'Paid'");
$pending_credits = safeCount($conn, "SELECT COUNT(*) FROM customer_debts WHERE approval_status = 'Pending'");
$total_expenses  = safeSum($conn, "SELECT COALESCE(SUM(amount), 0) FROM expenses");
$total_employees = safeCount($conn, "SELECT COUNT(*) FROM employees");
$unread_messages = safeCount($conn, "SELECT COUNT(*) FROM messages WHERE status = 'Unread'");

$recent_orders = [];
try {
    $stmt = $conn->query("SELECT * FROM orders ORDER BY id DESC LIMIT 6");
    $recent_orders = $stmt->fetchAll();
} catch (Exception $e) {}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard — Haqabtire Online Shop</title>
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
        body {
            background-color: var(--soft-bg);
            color: var(--navy-dark);
            font-family: 'Segoe UI', sans-serif;
        }
        .sidebar {
            background-color: var(--navy-dark);
            min-height: 100vh;
            border-right: 2px solid var(--gold-main);
        }
        .sidebar .brand-box {
            color: var(--gold-main);
            border-bottom: 1px solid rgba(212, 175, 55, 0.25);
        }
        .sidebar .nav-link {
            color: #CBD5E1;
            border-radius: 10px;
            padding: 10px 14px;
            margin-bottom: 4px;
            font-weight: 500;
        }
        .sidebar .nav-link:hover,
        .sidebar .nav-link.active {
            background-color: var(--navy-mid);
            color: var(--gold-main);
        }
        .topbar {
            background-color: #FFFFFF;
            border-bottom: 1px solid #E2E8F0;
        }
        .stat-card {
            background: #FFFFFF;
            border: 1px solid #E2E8F0;
            border-radius: 16px;
            border-top: 4px solid var(--gold-main);
            box-shadow: 0 6px 18px rgba(11, 19, 43, 0.04);
        }
        .badge-gold {
            background-color: var(--gold-main);
            color: var(--navy-dark);
            font-weight: 700;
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

<div class="container-fluid">
    <div class="row">
        <!-- SIDEBAR -->
        <div class="col-md-3 col-lg-2 sidebar p-3 d-flex flex-column">
            <div class="brand-box pb-3 mb-3">
                <div class="fw-bold fs-5"><i class="fas fa-gem me-2"></i>Haqabtire</div>
                <small class="text-light opacity-75">Online Shop Admin</small>
            </div>

            <ul class="nav flex-column mb-auto">
                <li class="nav-item"><a class="nav-link active" href="dashboard.php"><i class="fas fa-chart-line me-2"></i>Dashboard</a></li>
                <li class="nav-item"><a class="nav-link" href="products.php"><i class="fas fa-box-open me-2"></i>Products</a></li>
                <li class="nav-item"><a class="nav-link" href="banners.php"><i class="fas fa-images me-2"></i>Banners</a></li>
                <li class="nav-item"><a class="nav-link" href="orders.php"><i class="fas fa-shopping-bag me-2"></i>Orders</a></li>
                <li class="nav-item"><a class="nav-link" href="debts.php"><i class="fas fa-file-invoice-dollar me-2"></i>Debts & Credit</a></li>
                <li class="nav-item"><a class="nav-link" href="expenses.php"><i class="fas fa-receipt me-2"></i>Expenses</a></li>
                <li class="nav-item"><a class="nav-link" href="employees.php"><i class="fas fa-users me-2"></i>Employees</a></li>
                 <li class="nav-item"><a class="nav-link" href="admin_hero.php"><i class="fas fa-users me-2"></i>admin_hero</a></li>
                <li class="nav-item"><a class="nav-link" href="attendance.php"><i class="fas fa-calendar-check me-2"></i>Attendance</a></li>
                    <li class="nav-item"><a class="nav-link" href="mobile_sms.php"><i class="fas fa-mobile-alt me-2"></i>Mobile SMS</a></li>
                <li class="nav-item"><a class="nav-link" href="categories.php"><i class="fas fa-tags me-2"></i>Categories</a></li>
                <li class="nav-item"><a class="nav-link" href="Expanses.php"><i class="fas fa-tags me-2"></i>Expanses</a></li>
                <li class="nav-item"><a class="nav-link" href="messages.php"><i class="fas fa-envelope me-2"></i>Messages <span class="badge badge-gold ms-1"><?= $unread_messages ?></span></a></li>
            </ul>

            <div class="pt-3 border-top border-secondary">
                <a href="../config/index.php" target="_blank" class="btn btn-outline-light btn-sm w-100 mb-2">
                    <i class="fas fa-external-link-alt me-1"></i>View Store
                </a>
                <a href="logout.php" class="btn btn-gold btn-sm w-100">
                    <i class="fas fa-sign-out-alt me-1"></i>Logout
                </a>
            </div>
        </div>

        <!-- MAIN CONTENT -->
        <div class="col-md-9 col-lg-10 p-0">
            <div class="topbar px-4 py-3 d-flex justify-content-between align-items-center">
                <div>
                    <h4 class="fw-bold m-0">Dashboard Overview</h4>
                    <small class="text-muted">Welcome back, <?= htmlspecialchars($admin_name) ?></small>
                </div>
                <span class="badge badge-gold px-3 py-2 rounded-pill">
                    <i class="fas fa-shield-alt me-1"></i>Admin Active
                </span>
            </div>

            <div class="p-4">
                <!-- STAT CARDS -->
                <div class="row g-4 mb-4">
                    <div class="col-sm-6 col-xl-3">
                        <div class="stat-card p-3 h-100">
                            <small class="text-muted fw-semibold text-uppercase">Total Revenue</small>
                            <div class="fs-3 fw-bold mt-1">$<?= number_format($total_revenue, 2) ?></div>
                            <small class="text-muted"><?= $total_orders ?> total orders</small>
                        </div>
                    </div>

                    <div class="col-sm-6 col-xl-3">
                        <div class="stat-card p-3 h-100">
                            <small class="text-muted fw-semibold text-uppercase">Outstanding Debts</small>
                            <div class="fs-3 fw-bold mt-1">$<?= number_format($total_debt, 2) ?></div>
                            <small class="text-muted"><?= $pending_credits ?> pending credit requests</small>
                        </div>
                    </div>

                    <div class="col-sm-6 col-xl-3">
                        <div class="stat-card p-3 h-100">
                            <small class="text-muted fw-semibold text-uppercase">Total Expenses</small>
                            <div class="fs-3 fw-bold mt-1">$<?= number_format($total_expenses, 2) ?></div>
                            <small class="text-muted"><?= $total_employees ?> employees</small>
                        </div>
                    </div>

                    <div class="col-sm-6 col-xl-3">
                        <div class="stat-card p-3 h-100">
                            <small class="text-muted fw-semibold text-uppercase">Products Catalog</small>
                            <div class="fs-3 fw-bold mt-1"><?= $total_products ?></div>
                            <small class="text-muted"><a href="products.php" class="text-decoration-none fw-semibold" style="color: var(--navy-mid);">Manage products →</a></small>
                        </div>
                    </div>
                </div>

                <!-- RECENT ORDERS -->
                <div class="bg-white p-4 rounded-4 border shadow-sm">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <h5 class="fw-bold m-0">Recent Orders</h5>
                        <a href="orders.php" class="btn btn-sm btn-gold rounded-pill px-3">All Orders</a>
                    </div>

                    <?php if (empty($recent_orders)): ?>
                        <p class="text-muted small mb-0">No orders recorded yet.</p>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table align-middle mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th>Order #</th>
                                        <th>Customer</th>
                                        <th>Phone</th>
                                        <th>Payment</th>
                                        <th>Total</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                <?php foreach ($recent_orders as $ord): ?>
                                    <tr>
                                        <td class="fw-bold">#<?= intval($ord['id']) ?></td>
                                        <td><?= htmlspecialchars($ord['customer_name'] ?? '') ?></td>
                                        <td><?= htmlspecialchars($ord['customer_phone'] ?? '') ?></td>
                                        <td><?= htmlspecialchars($ord['payment_method'] ?? 'Cash') ?></td>
                                        <td class="fw-bold">$<?= number_format(floatval($ord['total_amount'] ?? 0), 2) ?></td>
                                        <td><span class="badge bg-dark"><?= htmlspecialchars($ord['status'] ?? 'Pending') ?></span></td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>