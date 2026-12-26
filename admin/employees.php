<?php
session_start();
require_once __DIR__ . '/../config/db.php';

if (!isset($_SESSION['admin_id'])) {
    header("Location: login.php");
    exit();
}

$success_msg = "";
$error_msg   = "";

try {
    $conn->exec("
        CREATE TABLE IF NOT EXISTS `employees` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `full_name` VARCHAR(160) NOT NULL,
            `phone` VARCHAR(60) DEFAULT '',
            `email` VARCHAR(160) DEFAULT '',
            `position` VARCHAR(100) DEFAULT 'Staff',
            `salary` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            `hire_date` DATE DEFAULT NULL,
            `status` VARCHAR(30) NOT NULL DEFAULT 'Active',
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB
    ");
} catch (Exception $e) {$error_msg = "Database error: " . $e->getMessage();
}

// Delete employee
if (isset($_GET['delete'])) {
    $del_id = intval($_GET['delete']);
    if ($del_id > 0) {
        try {
            $stmt =$conn->prepare("DELETE FROM `employees` WHERE `id` = ?");
            $stmt->execute([$del_id]);$success_msg = "Employee removed.";
        } catch (Exception $e) {$error_msg = "Failed to delete employee: " . $e->getMessage();
        }
    }
}

// Toggle Active / Inactive status
if (isset($_GET['toggle_status'])) {
    $emp_id = intval($_GET['toggle_status']);
    if ($emp_id > 0) {
        try {
            $stmt =$conn->prepare("SELECT `status` FROM `employees` WHERE `id` = ? LIMIT 1");
            $stmt->execute([$emp_id]);
            $cur =$stmt->fetchColumn();
            if ($cur !== false) {
                $nextStatus = ($cur === 'Active') ? 'Inactive' : 'Active';
                $upd =$conn->prepare("UPDATE `employees` SET `status` = ? WHERE `id` = ?");
                $upd->execute([$nextStatus, $emp_id]);$success_msg = "Employee status updated to " . $nextStatus . ".";
            }
        } catch (Exception $e) {$error_msg = "Failed to update status: " . $e->getMessage();
        }
    }
}

// Add employee
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_employee'])) {
    $full_name = trim($_POST['full_name'] ?? '');
    $phone     = trim($_POST['phone'] ?? '');
    $email     = trim($_POST['email'] ?? '');
    $position  = trim($_POST['position'] ?? 'Staff');
    $salary    = floatval($_POST['salary'] ?? 0);
    $hire_date = trim($_POST['hire_date'] ?? date('Y-m-d'));
    $status    = trim($_POST['status'] ?? 'Active');

    if (!in_array($status, ['Active', 'Inactive'], true)) {$status = 'Active';
    }

    if ($full_name === '') {$error_msg = "Please enter the employee's full name.";
    } else {
        if ($position === '')$position = 'Staff';
        if ($hire_date === '')$hire_date = null;
        if ($salary < 0)$salary = 0;

        try {
            $stmt =$conn->prepare("
                INSERT INTO `employees` (`full_name`, `phone`, `email`, `position`, `salary`, `hire_date`, `status`)
                VALUES (?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([$full_name,$phone, $email,$position, $salary,$hire_date, $status]);$success_msg = "Employee added successfully.";
        } catch (Exception $e) {$error_msg = "Failed to save employee: " . $e->getMessage();
        }
    }
}

$employees      = [];$total_payroll  = 0.00;
$active_count   = 0;

try {
    $stmt =$conn->query("SELECT * FROM `employees` ORDER BY `id` DESC");
    $employees =$stmt->fetchAll(PDO::FETCH_ASSOC);
    foreach ($employees as$emp) {
        if (($emp['status'] ?? 'Active') === 'Active') {
            $active_count++;$total_payroll += floatval($emp['salary'] ?? 0);
        }
    }
} catch (Exception$e) {
    if ($error_msg === '') {$error_msg = "Error loading employees: " . $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Employees — Haqabtire</title>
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
        .sidebar { background-color: var(--navy-dark); min-height: 100vh; border-right: 2px solid var(--gold-main); }
        .sidebar .brand-box { color: var(--gold-main); border-bottom: 1px solid rgba(212, 175, 55, 0.25); }
        .sidebar .nav-link { color: #CBD5E1; border-radius: 10px; padding: 10px 14px; margin-bottom: 4px; font-weight: 500; }
        .sidebar .nav-link:hover, .sidebar .nav-link.active { background-color: var(--navy-mid); color: var(--gold-main); }
        .card-navy-gold { background: #FFFFFF; border: 1px solid #E2E8F0; border-radius: 16px; border-top: 4px solid var(--gold-main); box-shadow: 0 8px 20px rgba(11, 19, 43, 0.04); }
        .btn-gold { background-color: var(--gold-main); color: var(--navy-dark); font-weight: 700; border: none; }
        .btn-gold:hover { background-color: var(--gold-hover); color: var(--navy-dark); }
        .badge-gold { background-color: var(--gold-main); color: var(--navy-dark); font-weight: 700; }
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
                <li class="nav-item"><a class="nav-link" href="dashboard.php"><i class="fas fa-chart-line me-2"></i>Dashboard</a></li>
                <li class="nav-item"><a class="nav-link" href="products.php"><i class="fas fa-box-open me-2"></i>Products</a></li>
                <li class="nav-item"><a class="nav-link" href="banners.php"><i class="fas fa-images me-2"></i>Banners</a></li>
                <li class="nav-item"><a class="nav-link" href="orders.php"><i class="fas fa-shopping-bag me-2"></i>Orders</a></li>
                <li class="nav-item"><a class="nav-link" href="debts.php"><i class="fas fa-file-invoice-dollar me-2"></i>Debts &amp; Credit</a></li>
                <li class="nav-item"><a class="nav-link" href="expenses.php"><i class="fas fa-receipt me-2"></i>Expenses</a></li>
                <li class="nav-item"><a class="nav-link active" href="employees.php"><i class="fas fa-users me-2"></i>Employees</a></li>
                <li class="nav-item"><a class="nav-link" href="attendance.php"><i class="fas fa-calendar-check me-2"></i>Attendance</a></li>
                <li class="nav-item"><a class="nav-link" href="messages.php"><i class="fas fa-envelope me-2"></i>Messages</a></li>
            </ul>
            <div class="pt-3 border-top border-secondary">
                <a href="../index.php" target="_blank" class="btn btn-outline-light btn-sm w-100 mb-2"><i class="fas fa-external-link-alt me-1"></i>Store</a>
                <a href="logout.php" class="btn btn-gold btn-sm w-100"><i class="fas fa-sign-out-alt me-1"></i>Logout</a>
            </div>
        </div>

        <!-- MAIN CONTENT -->
        <div class="col-md-9 col-lg-10 p-4">
            <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
                <h3 class="fw-bold m-0"><i class="fas fa-users me-2" style="color: var(--gold-main);"></i>Employees</h3>
                <div class="d-flex gap-2 flex-wrap">
                    <span class="badge bg-dark text-warning px-3 py-2 rounded-pill fs-6">
                        Active Staff: <?= intval($active_count) ?>
                    </span>
                    <span class="badge badge-gold px-3 py-2 rounded-pill fs-6">
                        Monthly Salary Total: $<?= number_format($total_payroll, 2) ?>
                    </span>
                </div>
            </div>

            <?php if ($success_msg !== ''): ?>
                <div class="alert alert-success rounded-3"><?= htmlspecialchars($success_msg) ?></div>
            <?php endif; ?>
            <?php if ($error_msg !== ''): ?>
                <div class="alert alert-danger rounded-3"><?= htmlspecialchars($error_msg) ?></div>
            <?php endif; ?>

            <div class="row g-4">
                <!-- ADD EMPLOYEE FORM -->
                <div class="col-lg-5">
                    <div class="card-navy-gold p-4">
                        <h5 class="fw-bold mb-3">Add Employee</h5>
                        <form method="POST" action="employees.php">
                            <div class="mb-3">
                                <label class="form-label fw-semibold">Full Name *</label>
                                <input type="text" name="full_name" class="form-control" required placeholder="e.g. Amina Hassan">
                            </div>

                            <div class="row g-2 mb-3">
                                <div class="col-6">
                                    <label class="form-label fw-semibold">Phone</label>
                                    <input type="text" name="phone" class="form-control" placeholder="e.g. +252 90 7XXXXXX">
                                </div>
                                <div class="col-6">
                                    <label class="form-label fw-semibold">Position</label>
                                    <select name="position" class="form-select">
                                        <option value="Sales / Cashier">Sales / Cashier</option>
                                        <option value="Delivery Rider">Delivery Rider</option>
                                        <option value="Stock / Inventory">Stock / Inventory</option>
                                        <option value="Social Media / Marketing">Social Media / Marketing</option>
                                        <option value="Manager">Manager</option>
                                        <option value="Staff">Staff</option>
                                    </select>
                                </div>
                            </div>

                            <div class="row g-2 mb-3">
                                <div class="col-6">
                                    <label class="form-label fw-semibold">Monthly Salary ($)</label>
                                    <input type="number" step="0.01" min="0" name="salary" class="form-control" value="0.00">
                                </div>
                                <div class="col-6">
                                    <label class="form-label fw-semibold">Hire Date</label>
                                    <input type="date" name="hire_date" class="form-control" value="<?= date('Y-m-d') ?>">
                                </div>
                            </div>

                            <div class="row g-2 mb-3">
                                <div class="col-7">
                                    <label class="form-label fw-semibold">Email (Optional)</label>
                                    <input type="email" name="email" class="form-control" placeholder="name@example.com">
                                </div>
                                <div class="col-5">
                                    <label class="form-label fw-semibold">Status</label>
                                    <select name="status" class="form-select">
                                        <option value="Active">Active</option>
                                        <option value="Inactive">Inactive</option>
                                    </select>
                                </div>
                            </div>

                            <button type="submit" name="add_employee" class="btn btn-gold w-100 py-2 rounded-3">
                                <i class="fas fa-user-plus me-1"></i>Save Employee
                            </button>
                        </form>
                    </div>
                </div>

                <!-- EMPLOYEES LIST -->
                <div class="col-lg-7">
                    <div class="card-navy-gold p-4">
                        <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
                            <h5 class="fw-bold m-0">Employees List (<?= count($employees) ?>)</h5>
                            <a href="attendance.php" class="btn btn-sm btn-dark rounded-pill px-3">
                                <i class="fas fa-calendar-check me-1 text-warning"></i>Mark Attendance
                            </a>
                        </div>

                        <?php if (empty($employees)): ?>
                            <p class="text-muted small mb-0">No employees added yet.</p>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table align-middle mb-0">
                                    <thead class="table-light">
                                        <tr>
                                            <th>Employee</th>
                                            <th>Position</th>
                                            <th>Salary</th>
                                            <th>Status</th>
                                            <th class="text-end">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                    <?php foreach ($employees as$emp): ?>
                                        <?php
                                        $st =$emp['status'] ?? 'Active';
                                        $empPosition = trim((string)($emp['position'] ?? '')) !== ''
                                            ? trim((string)$emp['position'])
                                            : 'Staff';
                                        ?>
                                        <tr>
                                            <td>
                                                <div class="fw-bold"><?= htmlspecialchars($emp['full_name'] ?? '') ?></div>
                                                <small class="text-muted"><?= htmlspecialchars($emp['phone'] ?? '') ?></small>
                                            </td>
                                            <td class="small"><?= htmlspecialchars($empPosition) ?></td>
                                            <td class="fw-semibold">$<?= number_format(floatval($emp['salary'] ?? 0), 2) ?></td>
                                            <td>
                                                <a href="employees.php?toggle_status=<?= intval($emp['id']) ?>" class="badge text-decoration-none <?= $st === 'Active' ? 'bg-success' : 'bg-secondary' ?>">
                                                    <?= htmlspecialchars($st) ?>
                                                </a>
                                            </td>
                                            <td class="text-end">
                                                <a href="employees.php?delete=<?= intval($emp['id']) ?>" class="btn btn-sm btn-outline-danger rounded-3" onclick="return confirm('Delete this employee?')">
                                                    <i class="fas fa-trash"></i>
                                                </a>
                                            </td>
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
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
