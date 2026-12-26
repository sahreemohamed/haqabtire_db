<?php
session_start();
require_once __DIR__ . '/../config/db.php';

if (!isset($_SESSION['admin_id'])) {
    header("Location: login.php");
    exit();
}

$success_msg = "";
$error_msg   = "";

$img_dir   = __DIR__ . '/../config/uploads/products/';
$media_dir = __DIR__ . '/../config/uploads/products/media/';

if (!is_dir($img_dir)) {
    mkdir($img_dir, 0777, true);
}
if (!is_dir($media_dir)) {
    mkdir($media_dir, 0777, true);
}

try {
    $conn->exec("
        CREATE TABLE IF NOT EXISTS `product_media` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `product_id` INT NOT NULL,
            `file_name` VARCHAR(255) NOT NULL,
            `media_type` VARCHAR(20) NOT NULL DEFAULT 'image',
            `brand` VARCHAR(120) DEFAULT NULL,
            `color` VARCHAR(100) DEFAULT NULL,
            `size` VARCHAR(100) DEFAULT NULL,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            CONSTRAINT `fk_media_product`
                FOREIGN KEY (`product_id`) REFERENCES `products`(`id`)
                ON DELETE CASCADE ON UPDATE CASCADE
        ) ENGINE=InnoDB
    ");
} catch (Exception $e) {}

function isVideoFile(string $filename): bool {
    $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
    return in_array($ext, ['mp4', 'webm', 'mov', 'ogg'], true);
}

// Fetch categories map
$categories_list = [];
$cat_name_to_id  = [];
$cat_id_to_name  = [];
try {
    $catStmt = $conn->query("SELECT * FROM `categories` ORDER BY `name` ASC");
    $categories_list = $catStmt->fetchAll();
    foreach ($categories_list as $cRow) {
        $cid = intval($cRow['id']);
        $cname = trim((string)($cRow['name'] ?? ''));
        if ($cid > 0 && $cname !== '') {
            $cat_name_to_id[$cname] = $cid;
            $cat_id_to_name[$cid]   = $cname;
        }
    }
} catch (Exception $e) {}

// Delete single saved media row
if (isset($_GET['del_media'])) {
    $mid = intval($_GET['del_media']);
    $pid = intval($_GET['pid'] ?? 0);
    if ($mid > 0) {
        try {
            $mStmt = $conn->prepare("SELECT * FROM `product_media` WHERE id = ?");
            $mStmt->execute([$mid]);
            $mRow = $mStmt->fetch();
            if ($mRow) {
                $path = $media_dir . $mRow['file_name'];
                if (!empty($mRow['file_name']) && file_exists($path)) {
                    @unlink($path);
                }
                $conn->prepare("DELETE FROM `product_media` WHERE id = ?")->execute([$mid]);
            }
        } catch (Exception $e) {}
    }
    if ($pid > 0) {
        header("Location: products.php?edit=" . $pid);
        exit();
    }
}

// Delete product
if (isset($_GET['delete'])) {
    $id = intval($_GET['delete']);
    if ($id > 0) {
        try {
            $stmt = $conn->prepare("SELECT `image`, `video_file` FROM `products` WHERE id = ?");
            $stmt->execute([$id]);
            $row = $stmt->fetch();
            if ($row) {
                if (!empty($row['image']) && file_exists($img_dir . $row['image'])) {
                    @unlink($img_dir . $row['image']);
                }
                if (!empty($row['video_file']) && file_exists($img_dir . $row['video_file'])) {
                    @unlink($img_dir . $row['video_file']);
                }
            }

            $mList = $conn->prepare("SELECT file_name FROM `product_media` WHERE product_id = ?");
            $mList->execute([$id]);
            foreach ($mList->fetchAll() as $mf) {
                if (!empty($mf['file_name']) && file_exists($media_dir . $mf['file_name'])) {
                    @unlink($media_dir . $mf['file_name']);
                }
            }

            $conn->prepare("DELETE FROM `product_media` WHERE product_id = ?")->execute([$id]);
            $conn->prepare("DELETE FROM `products` WHERE id = ?")->execute([$id]);
            $success_msg = "Removed";
        } catch (Exception $e) {
            $error_msg = "Error: " . $e->getMessage();
        }
    }
}

// Save product + dynamic media items (no cover field)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_product'])) {
    $edit_id     = intval($_POST['edit_id'] ?? 0);
    $name        = trim($_POST['name'] ?? '');
    $cat_name    = trim($_POST['category'] ?? '');
    $price       = floatval($_POST['price'] ?? 0);
    $description = trim($_POST['description'] ?? '');
    $image_name  = trim($_POST['old_image'] ?? '');
    $video_name  = trim($_POST['old_video'] ?? '');

    $category_id = ($cat_name !== '' && isset($cat_name_to_id[$cat_name])) ? $cat_name_to_id[$cat_name] : null;

    $item_brands = $_POST['item_brand'] ?? [];
    $item_colors = $_POST['item_color'] ?? [];
    $item_sizes  = $_POST['item_size'] ?? [];

    $all_brands_arr = array_values(array_unique(array_filter(array_map('trim', $item_brands))));
    $all_colors_arr = array_values(array_unique(array_filter(array_map('trim', $item_colors))));
    $all_sizes_arr  = array_values(array_unique(array_filter(array_map('trim', $item_sizes))));

    $brand_summary  = implode(', ', $all_brands_arr);
    $colors_summary = implode(', ', $all_colors_arr);
    $sizes_summary  = implode(', ', $all_sizes_arr);

    $allowed_all_img = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
    $allowed_all_vid = ['mp4', 'webm', 'mov', 'ogg'];

    if ($name === '' || $price <= 0) {
        $error_msg = "Name and price are required.";
    } else {
        $prepared_rows = [];
        if (isset($_FILES['item_media']) && is_array($_FILES['item_media']['name'])) {
            $row_count = count($_FILES['item_media']['name']);

            for ($i = 0; $i < $row_count; $i++) {
                $r_brand = trim($item_brands[$i] ?? '');
                $r_color = trim($item_colors[$i] ?? '');
                $r_size  = trim($item_sizes[$i] ?? '');
                $f_err   = $_FILES['item_media']['error'][$i] ?? UPLOAD_ERR_NO_FILE;

                $has_file = ($f_err !== UPLOAD_ERR_NO_FILE);
                $has_meta = ($r_brand !== '' || $r_color !== '' || $r_size !== '');

                if (!$has_file && !$has_meta) {
                    continue;
                }

                $saved_file = '';
                $m_type     = 'image';

                if ($has_file) {
                    if ($f_err !== UPLOAD_ERR_OK) {
                        $error_msg = "File error on item #" . ($i + 1) . ".";
                        break;
                    }
                    $orig_name = $_FILES['item_media']['name'][$i];
                    $tmp_name  = $_FILES['item_media']['tmp_name'][$i];
                    $f_size    = $_FILES['item_media']['size'][$i];
                    $ext       = strtolower(pathinfo($orig_name, PATHINFO_EXTENSION));

                    if (in_array($ext, $allowed_all_img)) {
                        if ($f_size > 8 * 1024 * 1024) {
                            $error_msg = "Image exceeds 8MB.";
                            break;
                        }
                        $m_type = 'image';
                    } elseif (in_array($ext, $allowed_all_vid)) {
                        if ($f_size > 50 * 1024 * 1024) {
                            $error_msg = "Video exceeds 50MB.";
                            break;
                        }
                        $m_type = 'video';
                    } else {
                        $error_msg = "Unsupported file type: ." . htmlspecialchars($ext);
                        break;
                    }

                    $safe_name = 'media_' . $m_type . '_' . uniqid() . '_' . time() . '.' . $ext;
                    if (move_uploaded_file($tmp_name, $media_dir . $safe_name)) {
                        $saved_file = $safe_name;
                    } else {
                        $error_msg = "Failed to save media file.";
                        break;
                    }
                }

                $prepared_rows[] = [
                    'file_name'  => $saved_file,
                    'media_type' => $m_type,
                    'brand'      => $r_brand,
                    'color'      => $r_color,
                    'size'       => $r_size
                ];
            }
        }

        if ($error_msg === '') {
            try {
                $conn->beginTransaction();

                if ($edit_id > 0) {
                    $stmt = $conn->prepare("
                        UPDATE `products`
                        SET `name` = ?, `category_id` = ?, `price` = ?, `image` = ?, `video_file` = ?,
                            `description` = ?, `brand` = ?, `colors` = ?, `sizes` = ?
                        WHERE `id` = ?
                    ");
                    $stmt->execute([
                        $name, $category_id, $price, $image_name, $video_name,
                        $description, $brand_summary, $colors_summary, $sizes_summary, $edit_id
                    ]);
                    $product_id = $edit_id;
                    $success_msg = "Updated";
                } else {
                    $stmt = $conn->prepare("
                        INSERT INTO `products` (
                            `name`, `category_id`, `price`, `image`, `video_file`,
                            `description`, `brand`, `colors`, `sizes`
                        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
                    ");
                    $stmt->execute([
                        $name, $category_id, $price, $image_name, $video_name,
                        $description, $brand_summary, $colors_summary, $sizes_summary
                    ]);
                    $product_id = intval($conn->lastInsertId());
                    $success_msg = "Saved";
                }

                if (!empty($prepared_rows)) {
                    $insM = $conn->prepare("
                        INSERT INTO `product_media` (`product_id`, `file_name`, `media_type`, `brand`, `color`, `size`)
                        VALUES (?, ?, ?, ?, ?, ?)
                    ");
                    foreach ($prepared_rows as $pr) {
                        $insM->execute([
                            $product_id,
                            $pr['file_name'],
                            $pr['media_type'],
                            $pr['brand'],
                            $pr['color'],
                            $pr['size']
                        ]);
                    }
                }

                $allM = $conn->prepare("SELECT `file_name`, `media_type`, `brand`, `color`, `size` FROM `product_media` WHERE `product_id` = ? ORDER BY `id` ASC");
                $allM->execute([$product_id]);
                $jsonData = json_encode($allM->fetchAll());
                $conn->prepare("UPDATE `products` SET `media_json` = ? WHERE `id` = ?")->execute([$jsonData, $product_id]);

                $conn->commit();
            } catch (Exception $e) {
                if ($conn->inTransaction()) {
                    $conn->rollBack();
                }
                $error_msg = "Database error: " . $e->getMessage();
            }
        }
    }
}

// Product to edit
$edit_product = null;
$edit_media   = [];
if (isset($_GET['edit'])) {
    $eid = intval($_GET['edit']);
    if ($eid > 0) {
        $stmt = $conn->prepare("SELECT * FROM `products` WHERE `id` = ?");
        $stmt->execute([$eid]);
        $edit_product = $stmt->fetch();

        if ($edit_product) {
            $mStmt = $conn->prepare("SELECT * FROM `product_media` WHERE `product_id` = ? ORDER BY `id` ASC");
            $mStmt->execute([$eid]);
            $edit_media = $mStmt->fetchAll();
        }
    }
}

// Products & media rows
$products = [];
$media_by_product = [];
try {
    $stmt = $conn->query("SELECT * FROM `products` ORDER BY `id` DESC");
    $products = $stmt->fetchAll();

    $mAll = $conn->query("SELECT * FROM `product_media` ORDER BY `id` ASC");
    foreach ($mAll->fetchAll() as $mRow) {
        $media_by_product[intval($mRow['product_id'])][] = $mRow;
    }
} catch (Exception $e) {}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Products — Haqabtire</title>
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
        .prod-thumb { width: 58px; height: 58px; object-fit: cover; border-radius: 8px; border: 1px solid #E2E8F0; }
        .dynamic-item-box {
            background: #F8FAFC;
            border: 1px solid #DCE3EE;
            border-left: 4px solid var(--gold-main);
            border-radius: 12px;
            padding: 12px;
            margin-bottom: 10px;
        }
        .saved-media-card {
            border: 1px solid #E2E8F0;
            border-radius: 10px;
            padding: 8px;
            background: #F8FAFC;
        }
        .saved-media-card img, .saved-media-card video {
            width: 100%;
            height: 75px;
            object-fit: cover;
            border-radius: 6px;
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
                <li class="nav-item"><a class="nav-link active" href="products.php"><i class="fas fa-box-open me-2"></i>Products</a></li>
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
                <h3 class="fw-bold m-0">Products</h3>
                <?php if ($edit_product): ?>
                    <a href="products.php" class="btn btn-sm btn-outline-secondary rounded-pill px-3">New</a>
                <?php endif; ?>
            </div>

            <?php if ($success_msg !== ''): ?>
                <div class="alert alert-success rounded-3"><?= htmlspecialchars($success_msg) ?></div>
            <?php endif; ?>
            <?php if ($error_msg !== ''): ?>
                <div class="alert alert-danger rounded-3"><?= htmlspecialchars($error_msg) ?></div>
            <?php endif; ?>

            <div class="row g-4">
                <div class="col-lg-6">
                    <div class="card-navy-gold p-4">
                        <h5 class="fw-bold mb-3"><?= $edit_product ? 'Edit #' . intval($edit_product['id']) : 'Add Product' ?></h5>

                        <form method="POST" action="products.php" enctype="multipart/form-data">
                            <input type="hidden" name="edit_id" value="<?= intval($edit_product['id'] ?? 0) ?>">
                            <input type="hidden" name="old_image" value="<?= htmlspecialchars($edit_product['image'] ?? '') ?>">
                            <input type="hidden" name="old_video" value="<?= htmlspecialchars($edit_product['video_file'] ?? '') ?>">

                            <div class="row g-2 mb-3">
                                <div class="col-6">
                                    <label class="form-label fw-semibold">Name *</label>
                                    <input type="text" name="name" class="form-control" value="<?= htmlspecialchars($edit_product['name'] ?? '') ?>" required>
                                </div>
                                <div class="col-6">
                                    <label class="form-label fw-semibold">Category</label>
                                    <select name="category" class="form-select">
                                        <option value="">-- Select --</option>
                                        <?php
                                            $curCatId = intval($edit_product['category_id'] ?? 0);
                                            $curCatName = $cat_id_to_name[$curCatId] ?? '';
                                            foreach ($categories_list as $catRow):
                                                $cName = $catRow['name'];
                                        ?>
                                            <option value="<?= htmlspecialchars($cName) ?>" <?= ($curCatName === $cName) ? 'selected' : '' ?>>
                                                <?= htmlspecialchars($cName) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>

                            <div class="mb-3">
                                <label class="form-label fw-semibold">Price ($) *</label>
                                <input type="number" step="0.01" name="price" class="form-control" value="<?= htmlspecialchars($edit_product['price'] ?? '') ?>" required>
                            </div>

                            <!-- DYNAMIC MEDIA + BRAND + COLOR + SIZE ROWS WITH "+" -->
                            <div class="mb-3">
                                <div class="d-flex justify-content-between align-items-center mb-2">
                                    <label class="form-label fw-semibold m-0">Photo / Video + Brand, Color, Size</label>
                                    <button type="button" class="btn btn-gold btn-sm rounded-pill px-3" onclick="addMediaRow()" title="Add another item">
                                        <i class="fas fa-plus"></i>
                                    </button>
                                </div>

                                <div id="dynamicMediaContainer">
                                    <div class="dynamic-item-box">
                                        <div class="row g-2 align-items-center">
                                            <div class="col-12">
                                                <input type="file" name="item_media[]" class="form-control form-control-sm" accept=".jpg,.jpeg,.png,.webp,.gif,.mp4,.webm,.mov,.ogg">
                                            </div>
                                            <div class="col-4">
                                                <input type="text" name="item_brand[]" class="form-control form-control-sm" placeholder="Brand">
                                            </div>
                                            <div class="col-4">
                                                <input type="text" name="item_color[]" class="form-control form-control-sm" placeholder="Color">
                                            </div>
                                            <div class="col-3">
                                                <input type="text" name="item_size[]" class="form-control form-control-sm" placeholder="Size">
                                            </div>
                                            <div class="col-1 text-end">
                                                <button type="button" class="btn btn-sm btn-outline-danger py-0 px-2" onclick="removeMediaRow(this)" title="Remove row">
                                                    <i class="fas fa-times"></i>
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <?php if (!empty($edit_media)): ?>
                                <div class="mb-3">
                                    <label class="form-label fw-semibold small">Saved Items</label>
                                    <div class="row g-2">
                                        <?php foreach ($edit_media as $em): ?>
                                            <div class="col-6">
                                                <div class="saved-media-card">
                                                    <?php if (!empty($em['file_name'])): ?>
                                                        <?php if ($em['media_type'] === 'video' || isVideoFile($em['file_name'])): ?>
                                                            <video src="../config/uploads/products/media/<?= htmlspecialchars($em['file_name']) ?>" controls muted></video>
                                                        <?php else: ?>
                                                            <img src="../config/uploads/products/media/<?= htmlspecialchars($em['file_name']) ?>" alt="">
                                                        <?php endif; ?>
                                                    <?php endif; ?>
                                                    <div class="small mt-1">
                                                        <strong><?= htmlspecialchars($em['brand'] ?: '-') ?></strong> •
                                                        <?= htmlspecialchars($em['color'] ?: '-') ?> •
                                                        <?= htmlspecialchars($em['size'] ?: '-') ?>
                                                    </div>
                                                    <a href="products.php?del_media=<?= intval($em['id']) ?>&pid=<?= intval($edit_product['id']) ?>" class="btn btn-sm btn-outline-danger w-100 mt-1 py-0" onclick="return confirm('Remove?')">
                                                        <i class="fas fa-trash"></i>
                                                    </a>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            <?php endif; ?>

                            <div class="mb-3">
                                <label class="form-label fw-semibold">Notes</label>
                                <textarea name="description" rows="2" class="form-control"><?= htmlspecialchars($edit_product['description'] ?? '') ?></textarea>
                            </div>

                            <button type="submit" name="save_product" class="btn btn-gold w-100 py-2 rounded-3">
                                <i class="fas fa-save me-1"></i><?= $edit_product ? 'Update' : 'Save' ?>
                            </button>
                        </form>
                    </div>
                </div>

                <div class="col-lg-6">
                    <div class="card-navy-gold p-4">
                        <h5 class="fw-bold mb-3">List (<?= count($products) ?>)</h5>
                        <?php if (empty($products)): ?>
                            <p class="text-muted small mb-0">Empty</p>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table align-middle mb-0">
                                    <thead class="table-light">
                                        <tr>
                                            <th>Preview</th>
                                            <th>Item</th>
                                            <th>Price</th>
                                            <th>Media & Specs</th>
                                            <th class="text-end">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                    <?php foreach ($products as $p): ?>
                                        <?php
                                            $pid   = intval($p['id']);
                                            $mRows = $media_by_product[$pid] ?? [];
                                            $pPath = '';
                                            $isVid = false;

                                            if (!empty($mRows) && !empty($mRows[0]['file_name']) && file_exists($media_dir . $mRows[0]['file_name'])) {
                                                $pPath = '../config/uploads/products/media/' . htmlspecialchars($mRows[0]['file_name']);
                                                $isVid = (($mRows[0]['media_type'] ?? '') === 'video') || isVideoFile($mRows[0]['file_name']);
                                            } elseif (!empty($p['video_file']) && file_exists($img_dir . $p['video_file'])) {
                                                $pPath = '../config/uploads/products/' . htmlspecialchars($p['video_file']);
                                                $isVid = true;
                                            } elseif (!empty($p['image']) && file_exists($img_dir . $p['image'])) {
                                                $pPath = '../config/uploads/products/' . htmlspecialchars($p['image']);
                                                $isVid = isVideoFile($p['image']);
                                            }

                                            $cLabel = $cat_id_to_name[intval($p['category_id'] ?? 0)] ?? '-';
                                        ?>
                                        <tr>
                                            <td>
                                                <?php if ($pPath !== ''): ?>
                                                    <?php if ($isVid): ?>
                                                        <video src="<?= $pPath ?>" class="prod-thumb" muted playsinline></video>
                                                    <?php else: ?>
                                                        <img src="<?= $pPath ?>" alt="" class="prod-thumb">
                                                    <?php endif; ?>
                                                <?php else: ?>
                                                    <div class="prod-thumb d-flex align-items-center justify-content-center bg-light">
                                                        <i class="fas fa-gem text-muted"></i>
                                                    </div>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <div class="fw-bold"><?= htmlspecialchars($p['name']) ?></div>
                                                <small class="text-muted"><?= htmlspecialchars($cLabel) ?></small>
                                            </td>
                                            <td class="fw-bold">$<?= number_format(floatval($p['price'] ?? 0), 2) ?></td>
                                            <td>
                                                <span class="badge badge-gold"><?= count($mRows) ?> items</span>
                                                <?php if (!empty($p['colors'])): ?>
                                                    <div class="small text-muted"><?= htmlspecialchars($p['colors']) ?></div>
                                                <?php endif; ?>
                                                <?php if (!empty($p['sizes'])): ?>
                                                    <div class="small text-muted"><?= htmlspecialchars($p['sizes']) ?></div>
                                                <?php endif; ?>
                                            </td>
                                            <td class="text-end">
                                                <a href="products.php?edit=<?= $pid ?>" class="btn btn-sm btn-outline-primary rounded-3"><i class="fas fa-edit"></i></a>
                                                <a href="products.php?delete=<?= $pid ?>" class="btn btn-sm btn-outline-danger rounded-3" onclick="return confirm('Delete?')"><i class="fas fa-trash"></i></a>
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

<script>
function addMediaRow() {
    const container = document.getElementById('dynamicMediaContainer');
    const div = document.createElement('div');
    div.className = 'dynamic-item-box';
    div.innerHTML = `
        <div class="row g-2 align-items-center">
            <div class="col-12">
                <input type="file" name="item_media[]" class="form-control form-control-sm" accept=".jpg,.jpeg,.png,.webp,.gif,.mp4,.webm,.mov,.ogg">
            </div>
            <div class="col-4">
                <input type="text" name="item_brand[]" class="form-control form-control-sm" placeholder="Brand">
            </div>
            <div class="col-4">
                <input type="text" name="item_color[]" class="form-control form-control-sm" placeholder="Color">
            </div>
            <div class="col-3">
                <input type="text" name="item_size[]" class="form-control form-control-sm" placeholder="Size">
            </div>
            <div class="col-1 text-end">
                <button type="button" class="btn btn-sm btn-outline-danger py-0 px-2" onclick="removeMediaRow(this)" title="Remove row">
                    <i class="fas fa-times"></i>
                </button>
            </div>
        </div>
    `;
    container.appendChild(div);
}

function removeMediaRow(btn) {
    const container = document.getElementById('dynamicMediaContainer');
    const boxes = container.querySelectorAll('.dynamic-item-box');
    if (boxes.length > 1) {
        btn.closest('.dynamic-item-box').remove();
    } else {
        const box = boxes[0];
        box.querySelectorAll('input').forEach(inp => inp.value = '');
    }
}
</script>

</body>
</html>