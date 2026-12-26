<?php
session_start();
require_once __DIR__ . '/../config/db.php';

if (!isset($_SESSION['admin_id'])) {
    header("Location: login.php");
    exit();
}

$success_msg = "";
$error_msg   = "";

// Ensure categories table exists and has department column
try {
    $conn->exec("
        CREATE TABLE IF NOT EXISTS `categories` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `name` VARCHAR(120) NOT NULL UNIQUE,
            `department` VARCHAR(100) DEFAULT 'Women',
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB
    ");

    $colsStmt = $conn->query("SHOW COLUMNS FROM `categories`");
    $existingCols = $colsStmt->fetchAll(PDO::FETCH_COLUMN);

    if (!in_array('department', $existingCols)) {
        $conn->exec("ALTER TABLE `categories` ADD COLUMN `department` VARCHAR(100) DEFAULT 'Women'");
    }
} catch (Exception $e) {
    $error_msg = "Table check: " . $e->getMessage();
}

// Delete category
if (isset($_GET['delete'])) {
    $id = intval($_GET['delete']);
    if ($id > 0) {
        try {
            $del = $conn->prepare("DELETE FROM categories WHERE id = ?");
            $del->execute([$id]);
            $success_msg = "Deleted";
        } catch (Exception $e) {
            $error_msg = "Delete failed: " . $e->getMessage();
        }
    }
}

// Add or Update category
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_category'])) {
    $edit_id    = intval($_POST['edit_id'] ?? 0);
    $name       = trim($_POST['name'] ?? '');
    $department = trim($_POST['department'] ?? 'Women');

    if ($name === '') {
        $error_msg = "Category name is required.";
    } else {
        try {
            if ($edit_id > 0) {
                $stmt = $conn->prepare("
                    UPDATE categories
                    SET name = ?, department = ?
                    WHERE id = ?
                ");
                $stmt->execute([$name, $department, $edit_id]);
                $success_msg = "Updated";
            } else {
                $stmt = $conn->prepare("
                    INSERT INTO categories (name, department)
                    VALUES (?, ?)
                ");
                $stmt->execute([$name, $department]);
                $success_msg = "Saved";
            }
        } catch (Exception $e) {
            $error_msg = "Error: " . $e->getMessage();
        }
    }
}

// Edit item
$edit_cat = null;
if (isset($_GET['edit'])) {
    $eid = intval($_GET['edit']);
    if ($eid > 0) {
        $stmt = $conn->prepare("SELECT * FROM categories WHERE id = ?");
        $stmt->execute([$eid]);
        $edit_cat = $stmt->fetch();
    }
}

// Fetch categories
$categories = [];
try {
    $stmt = $conn->query("SELECT * FROM categories ORDER BY id DESC");
    $categories = $stmt->fetchAll();
} catch (Exception $e) {}

$departments = ['Women', 'Men', 'Kids', 'Accessories', 'Home', 'Electronics'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Categories — Haqabtire</title>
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
        .card-navy-gold {
            background: #FFFFFF;
            border: 1px solid #E2E8F0;
            border-radius: 16px;
            border-top: 4px solid var(--gold-main);
            box-shadow: 0 8px 20px rgba(11, 19, 43, 0.04);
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
        .badge-gold {
            background-color: var(--gold-main);
            color: var(--navy-dark);
            font-weight: 700;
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
                <li class="nav-item"><a class="nav-link" href="dashboard.php"><i class="fas fa-chart-line me-2"></i>Dashboard</a></li>
                <li class="nav-item"><a class="nav-link active" href="categories.php"><i class="fas fa-tags me-2"></i>Categories</a></li>
                <li class="nav-item"><a class="nav-link" href="products.php"><i class="fas fa-box-open me-2"></i>Products</a></li>
                <li class="nav-item"><a class="nav-link" href="banners.php"><i class="fas fa-images me-2"></i>Banners</a></li>
                <li class="nav-item"><a class="nav-link" href="orders.php"><i class="fas fa-shopping-bag me-2"></i>Orders</a></li>
                <li class="nav-item"><a class="nav-link" href="debts.php"><i class="fas fa-file-invoice-dollar me-2"></i>Debts & Credit</a></li>
                <li class="nav-item"><a class="nav-link" href="expenses.php"><i class="fas fa-receipt me-2"></i>Expenses</a></li>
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
            <div class="d-flex justify-content-between align-items-center mb-4">
                <h3 class="fw-bold m-0">Categories</h3>
                <?php if ($edit_cat): ?>
                    <a href="categories.php" class="btn btn-sm btn-outline-secondary rounded-pill px-3">New</a>
                <?php endif; ?>
            </div>

            <?php if ($success_msg !== ''): ?>
                <div class="alert alert-success rounded-3"><?= htmlspecialchars($success_msg) ?></div>
            <?php endif; ?>
            <?php if ($error_msg !== ''): ?>
                <div class="alert alert-danger rounded-3"><?= htmlspecialchars($error_msg) ?></div>
            <?php endif; ?>

            <div class="row g-4">
                <div class="col-lg-4">
                    <div class="card-navy-gold p-4">
                        <h5 class="fw-bold mb-3"><?= $edit_cat ? 'Edit' : 'Add Category' ?></h5>
                        <form method="POST" action="categories.php">
                            <input type="hidden" name="edit_id" value="<?= intval($edit_cat['id'] ?? 0) ?>">

                            <div class="mb-3">
                                <label class="form-label fw-semibold">Category Name *</label>
                                <input type="text" name="name" class="form-control" value="<?= htmlspecialchars($edit_cat['name'] ?? '') ?>" required placeholder="e.g. Dirac, Abaya, Dresses">
                            </div>

                            <div class="mb-4">
                                <label class="form-label fw-semibold">Department</label>
                                <select name="department" class="form-select">
                                    <?php
                                        $curDept = $edit_cat['department'] ?? 'Women';
                                        foreach ($departments as $d):
                                    ?>
                                        <option value="<?= $d ?>" <?= ($curDept === $d) ? 'selected' : '' ?>><?= $d ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <button type="submit" name="save_category" class="btn btn-gold w-100 py-2 rounded-3">
                                <i class="fas fa-save me-1"></i><?= $edit_cat ? 'Update' : 'Save' ?>
                            </button>
                        </form>
                    </div>
                </div>

                <div class="col-lg-8">
                    <div class="card-navy-gold p-4">
                        <h5 class="fw-bold mb-3">List (<?= count($categories) ?>)</h5>
                        <?php if (empty($categories)): ?>
                            <p class="text-muted small mb-0">Empty</p>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table align-middle mb-0">
                                    <thead class="table-light">
                                        <tr>
                                            <th>Category</th>
                                            <th>Department</th>
                                            <th class="text-end">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                    <?php foreach ($categories as $c): ?>
                                        <tr>
                                            <td class="fw-bold"><?= htmlspecialchars($c['name']) ?></td>
                                            <td><span class="badge badge-gold rounded-pill"><?= htmlspecialchars($c['department'] ?? 'Women') ?></span></td>
                                            <td class="text-end">
                                                <a href="categories.php?edit=<?= intval($c['id']) ?>" class="btn btn-sm btn-outline-primary rounded-3"><i class="fas fa-edit"></i></a>
                                                <a href="categories.php?delete=<?= intval($c['id']) ?>" class="btn btn-sm btn-outline-danger rounded-3" onclick="return confirm('Delete?')"><i class="fas fa-trash"></i></a>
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

</body>
</html>