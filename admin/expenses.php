<?php
session_start();
require_once __DIR__ . '/../config/db.php';

if (!isset($_SESSION['admin_id'])) {
    header("Location: login.php");
    exit();
}

$success_msg = "";
$error_msg   = "";

// Ensure expenses table exists
try {
    $conn->exec("
        CREATE TABLE IF NOT EXISTS `expenses` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `title` VARCHAR(180) NOT NULL,
            `category` VARCHAR(100) DEFAULT 'General',
            `amount` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            `expense_date` DATE NOT NULL,
            `payment_method` VARCHAR(80) DEFAULT 'Cash',
            `notes` TEXT DEFAULT NULL,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB
    ");
} catch (Exception $e) {
    $error_msg = "Database table error: " . $e->getMessage();
}

// Complete Online Store Expense Categories
$expense_categories = [
    'Inventory & Stock'          => 'Inventory & Stock (Soo iibinta alaabta)',
    'Shipping & Delivery'        => 'Shipping & Delivery (Gaadiidka & dirista)',
    'Packaging & Bags'           => 'Packaging & Bags (Baakado, kartoonno, bacaha)',
    'Marketing & Ads'            => 'Marketing & Ads (Xayeysiiska TikTok, FB, IG)',
    'Influencers & Creators'     => 'Influencers & Creators (Lacagta dadka wax xayeysiisa)',
    'Website & Hosting'          => 'Website & Hosting (Domain, Server, SSL)',
    'Software & Apps'            => 'Software & Apps (Tools, subscriptions)',
    'Payment Fees'               => 'Payment Fees (Khidmadaha Sahal, ZAAD, Bank)',
    'Salaries & Wages'           => 'Salaries & Wages (Mushaarka shaqaalaha)',
    'Rent & Storage'             => 'Rent & Storage (Kirada dukaanka / bakhaarka)',
    'Utilities & Internet'       => 'Utilities & Internet (Koronto, Biyo, WiFi)',
    'Returns & Refunds'          => 'Returns & Refunds (Alaabta la soo celiyo)',
    'Photography & Media'        => 'Photography & Media (Sawir-qaadista & muuqaallada)',
    'Office & Equipment'         => 'Office & Equipment (Kombuyuutar, printer, qalab)',
    'Taxes & Licenses'           => 'Taxes & Licenses (Canshuuraha & shatiyada)',
    'Repairs & Maintenance'      => 'Repairs & Maintenance (Dayactirka)',
    'Other / Miscellaneous'      => 'Other / Miscellaneous (Kharashyo kale)'
];

// Delete expense
if (isset($_GET['delete'])) {
    $del_id = intval($_GET['delete']);
    if ($del_id > 0) {
        try {
            $stmt = $conn->prepare("DELETE FROM `expenses` WHERE `id` = ?");
            $stmt->execute([$del_id]);
            $success_msg = "Expense removed.";
        } catch (Exception $e) {
            $error_msg = "Failed to delete expense: " . $e->getMessage();
        }
    }
}

// Add expense
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_expense'])) {
    $title          = trim($_POST['title'] ?? '');
    $category       = trim($_POST['category'] ?? 'Other / Miscellaneous');
    $stock_qty      = intval($_POST['stock_qty'] ?? 0);
    $stock_unit     = floatval($_POST['stock_unit_cost'] ?? 0);
    $amount         = floatval($_POST['amount'] ?? 0);
    $expense_date   = trim($_POST['expense_date'] ?? date('Y-m-d'));
    $payment_method = trim($_POST['payment_method'] ?? 'Cash');
    $notes          = trim($_POST['notes'] ?? '');

    if ($stock_qty > 0 && $stock_unit > 0 && $amount <= 0) {
        $amount = round($stock_qty * $stock_unit, 2);
    }

    if ($stock_qty > 0 && $stock_unit > 0) {
        $stockNote = "Qty: " . $stock_qty . " x $" . number_format($stock_unit, 2) . " = $" . number_format($stock_qty * $stock_unit, 2);
        $notes = ($notes !== '') ? ($stockNote . " | " . $notes) : $stockNote;
    }

    if ($title === '' || $amount <= 0) {
        $error_msg = "Please enter a valid expense title and amount greater than 0.";
    } else {
        if ($category === '') {
            $category = 'Other / Miscellaneous';
        }
        if ($expense_date === '') {
            $expense_date = date('Y-m-d');
        }

        try {
            $stmt = $conn->prepare("
                INSERT INTO `expenses` (`title`, `category`, `amount`, `expense_date`, `payment_method`, `notes`)
                VALUES (?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([$title, $category, $amount, $expense_date, $payment_method, $notes]);
            $success_msg = "Expense saved.";
        } catch (Exception $e) {
            $error_msg = "Failed to save expense: " . $e->getMessage();
        }
    }
}

// Monthly Filter
$selectedMonth = trim($_GET['month'] ?? date('Y-m'));
if (!preg_match('/^\d{4}-\d{2}$/', $selectedMonth)) {
    $selectedMonth = date('Y-m');
}

$expenses         = [];
$total_amount     = 0.00;
$month_amount     = 0.00;
$available_months = [];

try {
    $mStmt = $conn->query("
        SELECT DISTINCT DATE_FORMAT(`expense_date`, '%Y-%m') AS ym
        FROM `expenses`
        WHERE `expense_date` IS NOT NULL
        ORDER BY ym DESC
    ");
    $available_months = $mStmt->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array($selectedMonth, $available_months, true)) {
        array_unshift($available_months, $selectedMonth);
    }

    $allStmt = $conn->query("SELECT `amount`, `expense_date` FROM `expenses`");
    foreach ($allStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $amt = floatval($row['amount'] ?? 0);
        $total_amount += $amt;
        if (str_starts_with((string)($row['expense_date'] ?? ''), $selectedMonth)) {
            $month_amount += $amt;
        }
    }

    $stmt = $conn->prepare("
        SELECT * FROM `expenses`
        WHERE DATE_FORMAT(`expense_date`, '%Y-%m') = ?
        ORDER BY `expense_date` DESC, `id` DESC
    ");
    $stmt->execute([$selectedMonth]);
    $expenses = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    if ($error_msg === '') {
        $error_msg = "Error loading expenses: " . $e->getMessage();
    }
}

$selectedMonthLabel = date('F Y', strtotime($selectedMonth . '-01'));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Expenses — Haqabtire</title>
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
                <li class="nav-item"><a class="nav-link active" href="expenses.php"><i class="fas fa-receipt me-2"></i>Expenses</a></li>
                <li class="nav-item"><a class="nav-link" href="employees.php"><i class="fas fa-users me-2"></i>Employees</a></li>
                <li class="nav-item"><a class="nav-link" href="attendance.php"><i class="fas fa-calendar-check me-2"></i>Attendance</a></li>
                <li class="nav-item"><a class="nav-link" href="messages.php"><i class="fas fa-envelope me-2"></i>Messages</a></li>
            </ul>
            <div class="pt-3 border-top border-secondary">
                <a href="../config/index.php" target="_blank" class="btn btn-outline-light btn-sm w-100 mb-2"><i class="fas fa-external-link-alt me-1"></i>Store</a>
                <a href="logout.php" class="btn btn-gold btn-sm w-100"><i class="fas fa-sign-out-alt me-1"></i>Logout</a>
            </div>
        </div>

        <!-- MAIN CONTENT -->
        <div class="col-md-9 col-lg-10 p-4">
            <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
                <h3 class="fw-bold m-0"><i class="fas fa-receipt me-2" style="color: var(--gold-main);"></i>Expenses</h3>
                <div class="d-flex gap-2 flex-wrap">
                    <span class="badge bg-dark text-warning px-3 py-2 rounded-pill fs-6">
                        <?= htmlspecialchars($selectedMonthLabel) ?>: $<?= number_format($month_amount, 2) ?>
                    </span>
                    <span class="badge badge-gold px-3 py-2 rounded-pill fs-6">
                        Total All Time: $<?= number_format($total_amount, 2) ?>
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
                <!-- ADD EXPENSE FORM -->
                <div class="col-lg-5">
                    <div class="card-navy-gold p-4">
                        <h5 class="fw-bold mb-3">Add Expense</h5>
                        <form method="POST" action="expenses.php?month=<?= urlencode($selectedMonth) ?>">
                            <div class="mb-3">
                                <label class="form-label fw-semibold">Expense / Item Title *</label>
                                <input type="text" name="title" class="form-control" required placeholder="e.g. Abaya Batch, Shop Rent, TikTok Ads">
                            </div>

                            <div class="mb-3">
                                <label class="form-label fw-semibold">Category</label>
                                <select name="category" id="expenseCategory" class="form-select">
                                    <?php foreach ($expense_categories as $val => $label): ?>
                                        <option value="<?= htmlspecialchars($val) ?>"><?= htmlspecialchars($label) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div id="stockCalcBox" class="p-3 mb-3 rounded-3 bg-light border">
                                <div class="small fw-bold mb-2">Qty &amp; Unit Cost Calculator</div>
                                <div class="row g-2">
                                    <div class="col-6">
                                        <label class="form-label small mb-1">Qty (Tirada)</label>
                                        <input type="number" min="1" name="stock_qty" id="stockQty" class="form-control form-control-sm" placeholder="e.g. 10" oninput="calcStockTotal()">
                                    </div>
                                    <div class="col-6">
                                        <label class="form-label small mb-1">Unit Cost ($)</label>
                                        <input type="number" step="0.01" min="0" name="stock_unit_cost" id="stockUnitCost" class="form-control form-control-sm" placeholder="0.00" oninput="calcStockTotal()">
                                    </div>
                                </div>
                            </div>

                            <div class="row g-2 mb-3">
                                <div class="col-6">
                                    <label class="form-label fw-semibold">Amount ($) *</label>
                                    <input type="number" step="0.01" min="0.01" name="amount" id="expenseAmount" class="form-control" required placeholder="0.00">
                                </div>
                                <div class="col-6">
                                    <label class="form-label fw-semibold">Date</label>
                                    <input type="date" name="expense_date" class="form-control" value="<?= date('Y-m-d') ?>">
                                </div>
                            </div>

                            <div class="mb-3">
                                <label class="form-label fw-semibold">Payment Method</label>
                                <select name="payment_method" class="form-select">
                                    <option value="Cash">Cash</option>
                                    <option value="Mobile Money (Sahal)">Mobile Money (Sahal)</option>
                                    <option value="Mobile Money (ZAAD)">Mobile Money (ZAAD)</option>
                                    <option value="Bank Transfer">Bank Transfer</option>
                                </select>
                            </div>

                            <div class="mb-3">
                                <label class="form-label fw-semibold">Notes (Optional)</label>
                                <textarea name="notes" rows="2" class="form-control" placeholder="Details about this expense or stock..."></textarea>
                            </div>

                            <button type="submit" name="add_expense" class="btn btn-gold w-100 py-2 rounded-3">
                                <i class="fas fa-plus-circle me-1"></i>Save Expense
                            </button>
                        </form>
                    </div>
                </div>

                <!-- EXPENSES LIST WITH MONTHLY FILTER -->
                <div class="col-lg-7">
                    <div class="card-navy-gold p-4">
                        <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
                            <h5 class="fw-bold m-0">Expenses — <?= htmlspecialchars($selectedMonthLabel) ?> (<?= count($expenses) ?>)</h5>
                            <form method="GET" action="expenses.php" class="d-flex align-items-center gap-2">
                                <input type="month" name="month" class="form-control form-control-sm" value="<?= htmlspecialchars($selectedMonth) ?>">
                                <button type="submit" class="btn btn-sm btn-gold rounded-pill px-3">Filter</button>
                            </form>
                        </div>

                        <?php if (empty($expenses)): ?>
                            <p class="text-muted small mb-0">No expenses recorded for <?= htmlspecialchars($selectedMonthLabel) ?>.</p>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table align-middle mb-0">
                                    <thead class="table-light">
                                        <tr>
                                            <th>Date</th>
                                            <th>Expense</th>
                                            <th>Method</th>
                                            <th>Amount</th>
                                            <th class="text-end">Action</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                    <?php foreach ($expenses as $exp): ?>
                                        <tr>
                                            <td class="small text-muted"><?= htmlspecialchars($exp['expense_date'] ?? '') ?></td>
                                            <td>
                                                <div class="fw-bold"><?= htmlspecialchars($exp['title'] ?? '') ?></div>
                                                <small class="text-muted"><?= htmlspecialchars($exp['category'] ?? 'General') ?></small>
                                                <?php if (!empty($exp['notes'])): ?>
                                                    <div class="small text-secondary"><?= htmlspecialchars($exp['notes']) ?></div>
                                                <?php endif; ?>
                                            </td>
                                            <td class="small"><?= htmlspecialchars($exp['payment_method'] ?? 'Cash') ?></td>
                                            <td class="fw-bold text-danger">$<?= number_format(floatval($exp['amount'] ?? 0), 2) ?></td>
                                            <td class="text-end">
                                                <a href="expenses.php?delete=<?= intval($exp['id']) ?>&month=<?= urlencode($selectedMonth) ?>" class="btn btn-sm btn-outline-danger rounded-3" onclick="return confirm('Delete this expense?')">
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
<script>
function calcStockTotal() {
    const qty = parseFloat(document.getElementById('stockQty')?.value || 0);
    const unit = parseFloat(document.getElementById('stockUnitCost')?.value || 0);
    const amtInput = document.getElementById('expenseAmount');
    if (qty > 0 && unit > 0 && amtInput) {
        amtInput.value = (qty * unit).toFixed(2);
    }
}
</script>
</body>
</html>
