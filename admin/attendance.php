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

    $conn->exec("
        CREATE TABLE IF NOT EXISTS `attendance` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `employee_id` INT NOT NULL,
            `attendance_date` DATE NOT NULL,
            `status` VARCHAR(30) NOT NULL DEFAULT 'Present',
            `check_in` TIME DEFAULT NULL,
            `check_out` TIME DEFAULT NULL,
            `notes` VARCHAR(255) DEFAULT '',
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY `uniq_emp_date` (`employee_id`, `attendance_date`)
        ) ENGINE=InnoDB
    ");
} catch (Exception $e) {
    $error_msg = "Database error: " . $e->getMessage();
}

$selectedDate = trim($_GET['date'] ?? ($_POST['attendance_date'] ?? date('Y-m-d')));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $selectedDate)) {
    $selectedDate = date('Y-m-d');
}

$allowedStatuses = ['Present', 'Absent', 'Late', 'Leave'];

// Save / Update attendance for selected date
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_attendance'])) {
    $postDate = trim($_POST['attendance_date'] ?? $selectedDate);
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $postDate)) {
        $selectedDate = $postDate;
    }

    $statuses = $_POST['status'] ?? [];
    $checkIns = $_POST['check_in'] ?? [];
    $checkOuts = $_POST['check_out'] ?? [];
    $notesArr = $_POST['notes'] ?? [];

    try {
        $stmt = $conn->prepare("
            INSERT INTO `attendance` (`employee_id`, `attendance_date`, `status`, `check_in`, `check_out`, `notes`)
            VALUES (?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
                `status` = VALUES(`status`),
                `check_in` = VALUES(`check_in`),
                `check_out` = VALUES(`check_out`),
                `notes` = VALUES(`notes`)
        ");

        foreach ($statuses as $empId => $stVal) {
            $eid = intval($empId);
            if ($eid <= 0) continue;

            $stClean = trim((string)$stVal);
            if (!in_array($stClean, $allowedStatuses, true)) {
                $stClean = 'Present';
            }

            $inVal  = trim((string)($checkIns[$eid] ?? ''));
            $outVal = trim((string)($checkOuts[$eid] ?? ''));
            $noteVal = trim((string)($notesArr[$eid] ?? ''));

            $stmt->execute([
                $eid,
                $selectedDate,
                $stClean,
                $inVal !== '' ? $inVal : null,
                $outVal !== '' ? $outVal : null,
                $noteVal
            ]);
        }

        $success_msg = "Attendance saved for " . htmlspecialchars($selectedDate) . ".";
    } catch (Exception $e) {
        $error_msg = "Failed to save attendance: " . $e->getMessage();
    }
}

$employees = [];
$todayRecords = [];
$summary = ['Present' => 0, 'Absent' => 0, 'Late' => 0, 'Leave' => 0];

try {
    $eStmt = $conn->query("SELECT * FROM `employees` WHERE `status` = 'Active' ORDER BY `full_name` ASC");
    $employees = $eStmt->fetchAll(PDO::FETCH_ASSOC);

    $aStmt = $conn->prepare("SELECT * FROM `attendance` WHERE `attendance_date` = ?");
    $aStmt->execute([$selectedDate]);
    foreach ($aStmt->fetchAll(PDO::FETCH_ASSOC) as $rec) {
        $eid = intval($rec['employee_id']);
        $todayRecords[$eid] = $rec;
        $st = $rec['status'] ?? 'Present';
        if (isset($summary[$st])) {
            $summary[$st]++;
        }
    }
} catch (Exception $e) {
    if ($error_msg === '') {
        $error_msg = "Error loading attendance: " . $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Attendance — Haqabtire</title>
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
                <li class="nav-item"><a class="nav-link" href="employees.php"><i class="fas fa-users me-2"></i>Employees</a></li>
                <li class="nav-item"><a class="nav-link active" href="attendance.php"><i class="fas fa-calendar-check me-2"></i>Attendance</a></li>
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
                <h3 class="fw-bold m-0"><i class="fas fa-calendar-check me-2" style="color: var(--gold-main);"></i>Attendance</h3>
                <div class="d-flex gap-2 flex-wrap">
                    <span class="badge bg-success px-3 py-2 rounded-pill">Present: <?= intval($summary['Present']) ?></span>
                    <span class="badge bg-danger px-3 py-2 rounded-pill">Absent: <?= intval($summary['Absent']) ?></span>
                    <span class="badge bg-warning text-dark px-3 py-2 rounded-pill">Late: <?= intval($summary['Late']) ?></span>
                    <span class="badge bg-info text-dark px-3 py-2 rounded-pill">Leave: <?= intval($summary['Leave']) ?></span>
                </div>
            </div>

            <?php if ($success_msg !== ''): ?>
                <div class="alert alert-success rounded-3"><?= htmlspecialchars($success_msg) ?></div>
            <?php endif; ?>
            <?php if ($error_msg !== ''): ?>
                <div class="alert alert-danger rounded-3"><?= htmlspecialchars($error_msg) ?></div>
            <?php endif; ?>

            <div class="card-navy-gold p-4">
                <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
                    <h5 class="fw-bold m-0">Daily Attendance — <?= htmlspecialchars($selectedDate) ?></h5>
                    <form method="GET" action="attendance.php" class="d-flex align-items-center gap-2">
                        <input type="date" name="date" class="form-control form-control-sm" value="<?= htmlspecialchars($selectedDate) ?>">
                        <button type="submit" class="btn btn-sm btn-gold rounded-pill px-3">Load Date</button>
                    </form>
                </div>

                <?php if (empty($employees)): ?>
                    <p class="text-muted small mb-0">No active employees found. Add employees first in <a href="employees.php">Employees</a>.</p>
                <?php else: ?>
                    <form method="POST" action="attendance.php?date=<?= urlencode($selectedDate) ?>">
                        <input type="hidden" name="attendance_date" value="<?= htmlspecialchars($selectedDate) ?>">
                        <div class="table-responsive">
                            <table class="table align-middle mb-3">
                                <thead class="table-light">
                                    <tr>
                                        <th>Employee</th>
                                        <th>Status</th>
                                        <th>Check In</th>
                                        <th>Check Out</th>
                                        <th>Notes</th>
                                    </tr>
                                </thead>
                                <tbody>
                                <?php foreach ($employees as $emp): ?>
                                    <?php
                                    $eid = intval($emp['id']);
                                    $rec = $todayRecords[$eid] ?? null;
                                    $curStatus = $rec['status'] ?? 'Present';
                                    $curIn     = $rec['check_in'] ?? '';
                                    $curOut    = $rec['check_out'] ?? '';
                                    $curNote   = $rec['notes'] ?? '';
                                    $empPosition = trim((string)($emp['position'] ?? '')) !== ''
                                        ? trim((string)$emp['position'])
                                        : 'Staff';
                                    ?>
                                    <tr>
                                        <td>
                                            <div class="fw-bold"><?= htmlspecialchars($emp['full_name'] ?? '') ?></div>
                                            <small class="text-muted"><?= htmlspecialchars($empPosition) ?></small>
                                        </td>
                                        <td>
                                            <select name="status[<?= $eid ?>]" class="form-select form-select-sm">
                                                <?php foreach ($allowedStatuses as $stOpt): ?>
                                                    <option value="<?= $stOpt ?>" <?= $curStatus === $stOpt ? 'selected' : '' ?>><?= $stOpt ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </td>
                                        <td>
                                            <input type="time" name="check_in[<?= $eid ?>]" class="form-control form-control-sm" value="<?= htmlspecialchars($curIn) ?>">
                                        </td>
                                        <td>
                                            <input type="time" name="check_out[<?= $eid ?>]" class="form-control form-control-sm" value="<?= htmlspecialchars($curOut) ?>">
                                        </td>
                                        <td>
                                            <input type="text" name="notes[<?= $eid ?>]" class="form-control form-control-sm" value="<?= htmlspecialchars($curNote) ?>" placeholder="Optional note">
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <button type="submit" name="save_attendance" class="btn btn-gold px-4 py-2 rounded-3">
                            <i class="fas fa-save me-1"></i>Save Attendance
                        </button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
