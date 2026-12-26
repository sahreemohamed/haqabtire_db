<?php
session_start();
require_once __DIR__ . '/../config/db.php';

if (!isset($_SESSION['admin_id'])) {
    header("Location: login.php");
    exit();
}

$success_msg = "";
$error_msg   = "";

// Ensure table exists safely
try {
    $conn->exec("
        CREATE TABLE IF NOT EXISTS `mobile_money_sms` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `sender` VARCHAR(100) DEFAULT NULL,
            `message` TEXT NOT NULL,
            `received_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )
    ");
} catch (Exception $e) {
    $error_msg = "Table check error: " . $e->getMessage();
}

// Optional: Add test SMS manually (helpful for testing webhook/display)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_test_sms'])) {
    $sender  = trim($_POST['sender'] ?? 'Sahal');
    $message = trim($_POST['message'] ?? '');

    if ($message === '') {
        $error_msg = "Please enter the SMS message text.";
    } else {
        try {
            $stmt = $conn->prepare("INSERT INTO `mobile_money_sms` (`sender`, `message`) VALUES (?, ?)");
            $stmt->execute([$sender !== '' ? $sender : 'MobileMoney', $message]);
            $success_msg = "SMS message recorded successfully.";
        } catch (Exception $e) {
            $error_msg = "Failed to save SMS: " . $e->getMessage();
        }
    }
}

// Delete SMS record
if (isset($_GET['delete'])) {
    $delId = intval($_GET['delete']);
    if ($delId > 0) {
        try {
            $conn->prepare("DELETE FROM `mobile_money_sms` WHERE `id` = ?")->execute([$delId]);
            $success_msg = "SMS #" . $delId . " deleted.";
        } catch (Exception $e) {
            $error_msg = "Delete failed: " . $e->getMessage();
        }
    }
}

// Search filter
$searchQ = trim($_GET['q'] ?? '');
$smsList = [];
$totalSmsCount = 0;
$todaySmsCount = 0;

try {
    $allRows = $conn->query("SELECT * FROM `mobile_money_sms` ORDER BY `id` DESC")->fetchAll(PDO::FETCH_ASSOC);
    $totalSmsCount = count($allRows);
    $todayStr = date('Y-m-d');

    foreach ($allRows as $r) {
        $recAt = (string)($r['received_at'] ?? '');
        if (strpos($recAt, $todayStr) === 0) {
            $todaySmsCount++;
        }
    }

    if ($searchQ !== '') {
        $like = '%' . $searchQ . '%';
        $stmt = $conn->prepare("
            SELECT * FROM `mobile_money_sms`
            WHERE CAST(`id` AS CHAR) LIKE ?
               OR `sender` LIKE ?
               OR `message` LIKE ?
            ORDER BY `id` DESC
        ");
        $stmt->execute([$like, $like, $like]);
        $smsList = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } else {
        $smsList = $allRows;
    }
} catch (Exception $e) {
    if ($error_msg === '') {
        $error_msg = "Failed to load SMS messages: " . $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mobile Money SMS — Haqabtire</title>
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
        .stat-card { background: #FFFFFF; border: 1px solid #E2E8F0; border-radius: 14px; border-left: 4px solid var(--gold-main); padding: 16px; box-shadow: 0 6px 16px rgba(11, 19, 43, 0.04); }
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
                <li class="nav-item"><a class="nav-link" href="debts.php"><i class="fas fa-file-invoice-dollar me-2"></i>Debts & Credit</a></li>
                <li class="nav-item"><a class="nav-link active" href="mobile_sms.php"><i class="fas fa-comment-sms me-2"></i>Mobile SMS</a></li>
                <li class="nav-item"><a class="nav-link" href="expenses.php"><i class="fas fa-receipt me-2"></i>Expenses</a></li>
                <li class="nav-item"><a class="nav-link" href="employees.php"><i class="fas fa-users me-2"></i>Employees</a></li>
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
                <div>
                    <h3 class="fw-bold m-0">Mobile Money SMS Feed</h3>
                    <small class="text-muted">Incoming Sahal / ZAAD payment alerts forwarded to <code>api/receive_sms.php</code></small>
                </div>
                <div class="d-flex gap-2">
                    <a href="mobile_sms.php" class="btn btn-outline-secondary btn-sm rounded-pill px-3">
                        <i class="fas fa-rotate-right me-1"></i>Refresh
                    </a>
                    <button type="button" class="btn btn-gold btn-sm rounded-pill px-3" data-bs-toggle="modal" data-bs-target="#addSmsModal">
                        <i class="fas fa-plus me-1"></i>Log SMS
                    </button>
                </div>
            </div>

            <?php if ($success_msg !== ''): ?>
                <div class="alert alert-success rounded-3"><?= htmlspecialchars($success_msg) ?></div>
            <?php endif; ?>
            <?php if ($error_msg !== ''): ?>
                <div class="alert alert-danger rounded-3"><?= htmlspecialchars($error_msg) ?></div>
            <?php endif; ?>

            <!-- SUMMARY CARDS -->
            <div class="row g-3 mb-4">
                <div class="col-sm-6 col-xl-4">
                    <div class="stat-card">
                        <div class="text-muted small fw-semibold">Total SMS Received</div>
                        <div class="fs-3 fw-bold mt-1"><?= $totalSmsCount ?></div>
                    </div>
                </div>
                <div class="col-sm-6 col-xl-4">
                    <div class="stat-card">
                        <div class="text-muted small fw-semibold">Today's SMS</div>
                        <div class="fs-3 fw-bold mt-1 text-success"><?= $todaySmsCount ?></div>
                    </div>
                </div>
                <div class="col-sm-12 col-xl-4">
                    <div class="stat-card">
                        <div class="text-muted small fw-semibold">Webhook Endpoint</div>
                        <div class="small fw-bold mt-2 text-break"><code>/api/receive_sms.php</code></div>
                    </div>
                </div>
            </div>

            <!-- SEARCH CARD -->
            <div class="card-navy-gold p-3 p-md-4 mb-4">
                <form method="GET" action="mobile_sms.php" class="row g-2 align-items-center">
                    <div class="col-md-10">
                        <div class="input-group">
                            <span class="input-group-text bg-light"><i class="fas fa-search text-muted"></i></span>
                            <input type="text" name="q" class="form-control" placeholder="Search by sender (Sahal / ZAAD), amount, phone, or message text..." value="<?= htmlspecialchars($searchQ) ?>">
                        </div>
                    </div>
                    <div class="col-md-2 d-flex gap-2">
                        <button type="submit" class="btn btn-gold w-100 rounded-3">Search</button>
                        <?php if ($searchQ !== ''): ?>
                            <a href="mobile_sms.php" class="btn btn-outline-secondary rounded-3"><i class="fas fa-times"></i></a>
                        <?php endif; ?>
                    </div>
                </form>
            </div>

            <!-- SMS TABLE -->
            <div class="card-navy-gold p-3 p-md-4">
                <h5 class="fw-bold mb-3">Received Payment Messages (<?= count($smsList) ?>)</h5>

                <?php if (empty($smsList)): ?>
                    <div class="text-center py-5 text-muted">
                        <i class="fas fa-comment-slash fa-2x mb-2 opacity-50"></i>
                        <p class="mb-0">No mobile money SMS messages recorded yet.</p>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>#ID</th>
                                    <th>Sender</th>
                                    <th>Message</th>
                                    <th>Received At</th>
                                    <th class="text-end">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($smsList as $s): ?>
                                <?php
                                    $sid     = intval($s['id'] ?? 0);
                                    $sender  = trim((string)($s['sender'] ?? 'MobileMoney'));
                                    $msgText = trim((string)($s['message'] ?? ''));
                                    $recAt   = trim((string)($s['received_at'] ?? ''));
                                ?>
                                <tr>
                                    <td class="fw-bold">#<?= $sid ?></td>
                                    <td><span class="badge badge-gold"><?= htmlspecialchars($sender) ?></span></td>
                                    <td style="max-width:480px;white-space:pre-line;"><?= htmlspecialchars($msgText) ?></td>
                                    <td class="text-muted small"><?= htmlspecialchars($recAt) ?></td>
                                    <td class="text-end">
                                        <a href="mobile_sms.php?delete=<?= $sid ?>"
                                           class="btn btn-sm btn-outline-danger rounded-3"
                                           onclick="return confirm('Delete SMS #<?= $sid ?>?')"
                                           title="Delete">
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

<!-- ADD / TEST SMS MODAL -->
<div class="modal fade" id="addSmsModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 rounded-4 overflow-hidden shadow">
            <div class="modal-header text-white" style="background:var(--navy-dark);border-bottom:3px solid var(--gold-main);">
                <h5 class="modal-title fw-bold"><i class="fas fa-comment-sms me-2" style="color:var(--gold-main);"></i>Record Mobile Money SMS</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" action="mobile_sms.php">
                <div class="modal-body p-4">
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Sender / Provider</label>
                        <input type="text" name="sender" class="form-control" value="Sahal" placeholder="e.g. Sahal or ZAAD">
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">SMS Message Content *</label>
                        <textarea name="message" rows="3" class="form-control" required placeholder="Paste provider SMS alert here..."></textarea>
                    </div>
                    <button type="submit" name="add_test_sms" class="btn btn-gold w-100 py-2 rounded-3">Save SMS</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>