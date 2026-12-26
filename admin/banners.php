<?php
session_start();
require_once __DIR__ . '/../config/db.php';

if (!isset($_SESSION['admin_id'])) {
    header("Location: login.php");
    exit();
}

$success_msg = "";
$error_msg   = "";

$banner_dir = __DIR__ . '/../config/uploads/banners/';
if (!is_dir($banner_dir)) {
    mkdir($banner_dir, 0777, true);
}

$bannerCols = [];
try {
    $cStmt = $conn->query("SHOW COLUMNS FROM `banners`");
    $bannerCols = $cStmt->fetchAll(PDO::FETCH_COLUMN);
} catch (Exception $e) {
    $error_msg = "Table read error: " . $e->getMessage();
}

$hasBCol = function(string $col) use ($bannerCols): bool {
    return in_array($col, $bannerCols, true);
};

// Delete banner
if (isset($_GET['delete'])) {
    $id = intval($_GET['delete']);
    if ($id > 0) {
        try {
            if ($hasBCol('image')) {
                $stmt = $conn->prepare("SELECT `image`" . ($hasBCol('gallery') ? ", `gallery`" : "") . " FROM `banners` WHERE `id` = ?");
                $stmt->execute([$id]);
                $row = $stmt->fetch();
                if ($row) {
                    $filesToRemove = [];
                    if (!empty($row['image'])) {
                        $filesToRemove[] = trim((string)$row['image']);
                    }
                    if (!empty($row['gallery'])) {
                        foreach (explode(',', (string)$row['gallery']) as $gF) {
                            $gF = trim($gF);
                            if ($gF !== '') {
                                $filesToRemove[] = $gF;
                            }
                        }
                    }
                    foreach (array_unique($filesToRemove) as $fName) {
                        if ($fName !== '' && file_exists($banner_dir . $fName)) {
                            @unlink($banner_dir . $fName);
                        }
                    }
                }
            }
            $conn->prepare("DELETE FROM `banners` WHERE `id` = ?")->execute([$id]);
            $success_msg = "Deleted successfully.";
        } catch (Exception $e) {
            $error_msg = "Error: " . $e->getMessage();
        }
    }
}

function uploadBannerMedia(array $fileInfo, string $banner_dir, array $allowed_media, string &$error_msg, string $label = ''): string {
    $err = $fileInfo['error'] ?? UPLOAD_ERR_NO_FILE;
    if ($err === UPLOAD_ERR_NO_FILE) {
        return '';
    }
    if ($err !== UPLOAD_ERR_OK) {
        $error_msg = "Upload error" . ($label !== '' ? " ($label)" : "") . ".";
        return '';
    }

    $origName = $fileInfo['name'] ?? '';
    $tmpName  = $fileInfo['tmp_name'] ?? '';
    $fSize    = intval($fileInfo['size'] ?? 0);
    $ext      = strtolower(pathinfo($origName, PATHINFO_EXTENSION));

    if (!in_array($ext, $allowed_media, true)) {
        $error_msg = "Unsupported file type: ." . htmlspecialchars($ext);
        return '';
    }
    if ($fSize > 25 * 1024 * 1024) {
        $error_msg = "File exceeds 25MB" . ($label !== '' ? " ($label)" : "") . ".";
        return '';
    }

    $newName = 'banner_' . uniqid() . '_' . time() . '.' . $ext;
    if (move_uploaded_file($tmpName, $banner_dir . $newName)) {
        return $newName;
    }

    $error_msg = "Failed to save file" . ($label !== '' ? " ($label)" : "") . ".";
    return '';
}

function computePricing(?float $oldP, ?float $newP, ?float $disc): array {
    if ($oldP !== null && $newP === null && $disc !== null && $disc > 0 && $disc < 100) {
        $newP = round($oldP - ($oldP * ($disc / 100)), 2);
    } elseif ($newP !== null && $oldP === null && $disc !== null && $disc > 0 && $disc < 100) {
        $oldP = round($newP / (1 - ($disc / 100)), 2);
    }

    if ($oldP !== null && $newP !== null && $oldP > 0 && $newP > 0 && $oldP > $newP && $disc === null) {
        $disc = round((($oldP - $newP) / $oldP) * 100, 1);
    }

    return [$oldP, $newP, $disc];
}

function splitCleanVariantList(string $raw): array {
    $parts = preg_split('/[,;|\/\n\r]+/', $raw) ?: [];
    $out = [];
    foreach ($parts as $p) {
        $v = trim((string)$p, " \t\n\r\0\x0B\"'");
        if ($v !== '' && !in_array($v, $out, true)) {
            $out[] = $v;
        }
    }
    return $out;
}

function saveBannerRecord(PDO $conn, callable $hasBCol, array $data, ?int $editId = null): void {
    $map = [
        'badge'            => $data['badge'],
        'title'            => $data['title'],
        'subtitle'         => $data['subtitle'],
        'price'            => $data['price'],
        'sale_price'       => $data['sale_price'],
        'discount_percent' => $data['discount_percent'],
        'sale_day'         => $data['sale_day'],
        'brand'            => $data['brand'],
        'colors'           => $data['colors'],
        'sizes'            => $data['sizes'],
        'gallery'          => $data['gallery'],
        'image'            => $data['image'],
    ];

    $cols = [];
    $vals = [];
    foreach ($map as $col => $val) {
        if ($hasBCol($col)) {
            $cols[] = $col;
            $vals[] = $val;
        }
    }

    if (empty($cols)) {
        return;
    }

    if ($editId !== null && $editId > 0) {
        $setClause = implode(', ', array_map(fn($c) => "`$c` = ?", $cols));
        $vals[] = $editId;
        $conn->prepare("UPDATE `banners` SET $setClause WHERE `id` = ?")->execute($vals);
    } else {
        $colList = implode(', ', array_map(fn($c) => "`$c`", $cols));
        $ph      = implode(', ', array_fill(0, count($cols), '?'));
        $conn->prepare("INSERT INTO `banners` ($colList) VALUES ($ph)")->execute($vals);
    }
}

// Save or Update banner
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_banner'])) {
    $edit_id = intval($_POST['edit_id'] ?? 0);
    $old_img = trim($_POST['old_image'] ?? '');
    $old_gal = trim($_POST['old_gallery'] ?? '');

    $badge    = trim($_POST['badge'] ?? 'Dalab Gaar Ah');
    $title    = trim($_POST['title'] ?? '');
    $subtitle = trim($_POST['subtitle'] ?? '');
    $sale_day = trim($_POST['sale_day'] ?? 'All Days');

    $oldPRaw  = trim($_POST['price'] ?? '');
    $salePRaw = trim($_POST['sale_price'] ?? '');
    $discRaw  = trim($_POST['discount_percent'] ?? '');

    $oldP = ($oldPRaw !== '' && floatval($oldPRaw) > 0) ? floatval($oldPRaw) : null;
    $newP = ($salePRaw !== '' && floatval($salePRaw) > 0) ? floatval($salePRaw) : null;
    $disc = ($discRaw !== '' && floatval($discRaw) > 0) ? floatval($discRaw) : null;

    [$oldP, $newP, $disc] = computePricing($oldP, $newP, $disc);

    $allowed_media = ['jpg', 'jpeg', 'png', 'webp', 'gif', 'mp4', 'webm', 'mov', 'ogg'];

    $rowBrands  = $_POST['media_brand'] ?? [];
    $rowColors  = $_POST['media_color'] ?? [];
    $rowSizes   = $_POST['media_size'] ?? [];
    $rowKeepImg = $_POST['existing_media_file'] ?? [];

    $savedFiles = [];
    $brandsArr  = [];
    $colorsArr  = [];
    $sizesArr   = [];

    $totalRows = max(count($rowBrands), count($rowColors), count($rowSizes), count($rowKeepImg));

    for ($i = 0; $i < $totalRows; $i++) {
        $bVal = trim((string)($rowBrands[$i] ?? ''));
        $cVal = trim((string)($rowColors[$i] ?? ''));
        $sVal = trim((string)($rowSizes[$i] ?? ''));
        $kVal = trim((string)($rowKeepImg[$i] ?? ''));

        $fInfo = [
            'name'     => $_FILES['media_file']['name'][$i] ?? '',
            'tmp_name' => $_FILES['media_file']['tmp_name'][$i] ?? '',
            'size'     => $_FILES['media_file']['size'][$i] ?? 0,
            'error'    => $_FILES['media_file']['error'][$i] ?? UPLOAD_ERR_NO_FILE,
        ];

        $uploadedName = uploadBannerMedia($fInfo, $banner_dir, $allowed_media, $error_msg, 'Item #' . ($i + 1));
        if ($error_msg !== '') {
            break;
        }

        $activeFile = $uploadedName !== '' ? $uploadedName : $kVal;
        if ($activeFile !== '') {
            if ($uploadedName !== '' && $kVal !== '' && $kVal !== $uploadedName && file_exists($banner_dir . $kVal)) {
                @unlink($banner_dir . $kVal);
            }
            $savedFiles[] = $activeFile;
        }

        foreach (splitCleanVariantList($bVal) as $bItem) {
            if (!in_array($bItem, $brandsArr, true)) {
                $brandsArr[] = $bItem;
            }
        }
        foreach (splitCleanVariantList($cVal) as $cItem) {
            if (!in_array($cItem, $colorsArr, true)) {
                $colorsArr[] = $cItem;
            }
        }
        foreach (splitCleanVariantList($sVal) as $sItem) {
            if (!in_array($sItem, $sizesArr, true)) {
                $sizesArr[] = $sItem;
            }
        }
    }

    if ($error_msg === '' && empty($savedFiles) && $edit_id > 0) {
        if ($old_img !== '') {
            $savedFiles[] = $old_img;
        }
        if ($old_gal !== '') {
            foreach (explode(',', $old_gal) as $gPart) {
                $gPart = trim($gPart);
                if ($gPart !== '' && !in_array($gPart, $savedFiles, true)) {
                    $savedFiles[] = $gPart;
                }
            }
        }
    }

    if ($title === '' && empty($savedFiles) && $error_msg === '') {
        $error_msg = "Fadlan geli ciwaanka banner-ka ama soo geli sawir/video.";
    }

    if ($error_msg === '') {
        if ($title === '') {
            $title = ($sale_day !== '' && $sale_day !== 'All Days') ? $sale_day : 'Banner Offer';
        }

        $mainImage = $savedFiles[0] ?? ($old_img !== '' ? $old_img : '');
        $galleryStr = implode(',', array_unique($savedFiles));

        $brandStr  = !empty($brandsArr) ? implode(', ', $brandsArr) : 'Haqabtire';
        $colorsStr = implode(', ', $colorsArr);
        $sizesStr  = implode(', ', $sizesArr);

        $record = [
            'badge'            => $badge !== '' ? $badge : 'Dalab Gaar Ah',
            'title'            => $title,
            'subtitle'         => $subtitle,
            'price'            => $oldP,
            'sale_price'       => $newP,
            'discount_percent' => $disc,
            'sale_day'         => $sale_day,
            'brand'            => $brandStr,
            'colors'           => $colorsStr,
            'sizes'            => $sizesStr,
            'gallery'          => $galleryStr,
            'image'            => $mainImage,
        ];

        try {
            saveBannerRecord($conn, $hasBCol, $record, $edit_id > 0 ? $edit_id : null);
            $success_msg = $edit_id > 0 ? "Banner updated successfully." : "Banner saved successfully.";
        } catch (Exception $e) {
            $error_msg = "Database error: " . $e->getMessage();
        }
    }
}

$edit_banner = null;
if (isset($_GET['edit'])) {
    $eid = intval($_GET['edit']);
    if ($eid > 0) {
        $stmt = $conn->prepare("SELECT * FROM `banners` WHERE `id` = ?");
        $stmt->execute([$eid]);
        $edit_banner = $stmt->fetch();
    }
}

$banners_list = [];
try {
    $stmt = $conn->query("SELECT * FROM `banners` ORDER BY `id` DESC");
    $banners_list = $stmt->fetchAll();
} catch (Exception $e) {}

$occasions = [
    'All Days',
    'Suuqa Ciidda',
    'Sanadka Cusub',
    'Jimcaha',
    'Maalmaha Xorriyadda',
    'Soom',
];

$editMediaRows = [];
if ($edit_banner) {
    $allEditFiles = [];
    if (!empty($edit_banner['image'])) {
        $allEditFiles[] = trim((string)$edit_banner['image']);
    }
    if (!empty($edit_banner['gallery'])) {
        foreach (explode(',', (string)$edit_banner['gallery']) as $gf) {
            $gf = trim($gf);
            if ($gf !== '' && !in_array($gf, $allEditFiles, true)) {
                $allEditFiles[] = $gf;
            }
        }
    }
    $eBrands = splitCleanVariantList((string)($edit_banner['brand'] ?? ''));
    $eColors = splitCleanVariantList((string)($edit_banner['colors'] ?? ''));
    $eSizes  = splitCleanVariantList((string)($edit_banner['sizes'] ?? ''));

    if (!empty($allEditFiles)) {
        foreach ($allEditFiles as $idx => $fName) {
            $editMediaRows[] = [
                'file'  => $fName,
                'brand' => $eBrands[$idx] ?? ($eBrands[0] ?? 'Haqabtire'),
                'color' => $eColors[$idx] ?? '',
                'size'  => $eSizes[$idx] ?? '',
            ];
        }
    }
}
if (empty($editMediaRows)) {
    $editMediaRows = [
        ['file' => '', 'brand' => '', 'color' => '', 'size' => ''],
        ['file' => '', 'brand' => '', 'color' => '', 'size' => ''],
    ];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Banners Admin — Haqabtire</title>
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
        .banner-thumb { width: 88px; height: 56px; object-fit: cover; border-radius: 8px; border: 1px solid #E2E8F0; }

        .media-plus-btn {
            width: 34px;
            height: 34px;
            border-radius: 999px;
            background-color: var(--gold-main);
            color: var(--navy-dark);
            border: none;
            font-weight: 800;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
        }
        .media-plus-btn:hover {
            background-color: var(--gold-hover);
        }
        .media-variant-card {
            background: #FFFFFF;
            border: 1px solid #E2E8F0;
            border-left: 3px solid var(--gold-main);
            border-radius: 12px;
            padding: 12px;
            margin-bottom: 10px;
        }
        .btn-remove-variant {
            width: 32px;
            height: 32px;
            border-radius: 8px;
            border: 1.5px solid #EF4444;
            background: #FFFFFF;
            color: #EF4444;
            font-weight: 700;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            flex-shrink: 0;
        }
        .btn-remove-variant:hover {
            background: #EF4444;
            color: #FFFFFF;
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
                <li class="nav-item"><a class="nav-link" href="products.php"><i class="fas fa-box-open me-2"></i>Products</a></li>
                <li class="nav-item"><a class="nav-link active" href="banners.php"><i class="fas fa-images me-2"></i>Banners</a></li>
                <li class="nav-item"><a class="nav-link" href="orders.php"><i class="fas fa-shopping-bag me-2"></i>Orders</a></li>
                <li class="nav-item"><a class="nav-link" href="debts.php"><i class="fas fa-file-invoice-dollar me-2"></i>Debts & Credit</a></li>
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
            <div class="d-flex justify-content-between align-items-center mb-4">
                <h3 class="fw-bold m-0">Banners</h3>
                <?php if ($edit_banner): ?>
                    <a href="banners.php" class="btn btn-sm btn-outline-secondary rounded-pill px-3">New Banner</a>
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
                        <h5 class="fw-bold mb-3"><?= $edit_banner ? 'Edit Banner #' . intval($edit_banner['id']) : 'Add Banner' ?></h5>

                        <form method="POST" action="banners.php" enctype="multipart/form-data">
                            <input type="hidden" name="edit_id" value="<?= intval($edit_banner['id'] ?? 0) ?>">
                            <input type="hidden" name="old_image" value="<?= htmlspecialchars($edit_banner['image'] ?? '') ?>">
                            <input type="hidden" name="old_gallery" value="<?= htmlspecialchars($edit_banner['gallery'] ?? '') ?>">

                            <div class="row g-2 mb-3">
                                <div class="col-md-6">
                                    <label class="form-label small fw-bold">Munaasabadda (Occasion)</label>
                                    <select name="sale_day" class="form-select form-select-sm">
                                        <?php $selOcc = $edit_banner['sale_day'] ?? 'All Days'; ?>
                                        <?php foreach ($occasions as $occ): ?>
                                            <option value="<?= htmlspecialchars($occ) ?>" <?= ($selOcc === $occ) ? 'selected' : '' ?>>
                                                <?= htmlspecialchars($occ) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label small fw-bold">Badge</label>
                                    <input type="text" name="badge" class="form-control form-control-sm" placeholder="Badge" value="<?= htmlspecialchars($edit_banner['badge'] ?? 'Dalab Gaar Ah') ?>">
                                </div>
                            </div>

                            <div class="mb-3">
                                <label class="form-label small fw-bold">Title *</label>
                                <input type="text" name="title" class="form-control form-control-sm" placeholder="Banner title..." value="<?= htmlspecialchars($edit_banner['title'] ?? '') ?>">
                            </div>

                            <div class="row g-2 mb-3">
                                <div class="col-4">
                                    <label class="form-label small fw-bold">Old Price ($)</label>
                                    <input type="number" step="0.01" name="price" id="inpOldPrice" class="form-control form-control-sm" placeholder="0.00" value="<?= htmlspecialchars($edit_banner['price'] ?? '') ?>" oninput="autoCalcDiscount()">
                                </div>
                                <div class="col-4">
                                    <label class="form-label small fw-bold">New Price ($)</label>
                                    <input type="number" step="0.01" name="sale_price" id="inpNewPrice" class="form-control form-control-sm" placeholder="0.00" value="<?= htmlspecialchars($edit_banner['sale_price'] ?? '') ?>" oninput="autoCalcDiscount()">
                                </div>
                                <div class="col-4">
                                    <label class="form-label small fw-bold">Discount (%)</label>
                                    <input type="number" step="0.01" name="discount_percent" id="inpDiscount" class="form-control form-control-sm" placeholder="%" value="<?= htmlspecialchars($edit_banner['discount_percent'] ?? '') ?>">
                                </div>
                            </div>

                            <!-- PHOTO / VIDEO + BRAND, COLOR, SIZE WITH + BUTTON -->
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <label class="form-label fw-bold m-0">Photo / Video + Brand, Color, Size</label>
                                <button type="button" class="media-plus-btn" onclick="addMediaVariantRow()" title="Add Photo / Video row">
                                    <i class="fas fa-plus"></i>
                                </button>
                            </div>

                            <div id="mediaVariantList">
                                <?php foreach ($editMediaRows as $mRow): ?>
                                    <div class="media-variant-card">
                                        <input type="hidden" name="existing_media_file[]" value="<?= htmlspecialchars($mRow['file']) ?>">
                                        <input type="file" name="media_file[]" class="form-control form-control-sm mb-2" accept=".jpg,.jpeg,.png,.webp,.gif,.mp4,.webm,.mov,.ogg">
                                        <?php if ($mRow['file'] !== ''): ?>
                                            <div class="small text-muted mb-2">
                                                <i class="fas fa-paperclip me-1"></i><?= htmlspecialchars($mRow['file']) ?>
                                            </div>
                                        <?php endif; ?>
                                        <div class="d-flex align-items-center gap-2">
                                            <input type="text" name="media_brand[]" class="form-control form-control-sm" placeholder="Brand" value="<?= htmlspecialchars($mRow['brand']) ?>">
                                            <input type="text" name="media_color[]" class="form-control form-control-sm" placeholder="Color" value="<?= htmlspecialchars($mRow['color']) ?>">
                                            <input type="text" name="media_size[]" class="form-control form-control-sm" placeholder="Size" value="<?= htmlspecialchars($mRow['size']) ?>">
                                            <button type="button" class="btn-remove-variant" onclick="removeMediaVariantRow(this)" title="Remove">&times;</button>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>

                            <div class="mb-3 mt-3">
                                <label class="form-label fw-bold small">Notes</label>
                                <textarea name="subtitle" rows="3" class="form-control form-control-sm" placeholder="Notes..."><?= htmlspecialchars($edit_banner['subtitle'] ?? '') ?></textarea>
                            </div>

                            <button type="submit" name="save_banner" class="btn btn-gold w-100 py-2 rounded-3">
                                <i class="fas fa-save me-1"></i>Save
                            </button>
                        </form>
                    </div>
                </div>

                <div class="col-lg-6">
                    <div class="card-navy-gold p-4">
                        <h5 class="fw-bold mb-3">Saved Banners (<?= count($banners_list) ?>)</h5>
                        <?php if (empty($banners_list)): ?>
                            <p class="text-muted small mb-0">No banners yet.</p>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table align-middle mb-0">
                                    <thead class="table-light">
                                        <tr>
                                            <th>Media</th>
                                            <th>Details</th>
                                            <th class="text-end">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                    <?php foreach ($banners_list as $b): ?>
                                        <?php
                                            $bid   = intval($b['id']);
                                            $bImg  = trim((string)($b['image'] ?? ''));
                                            $bUrl  = ($bImg !== '' && file_exists($banner_dir . $bImg))
                                                ? '../config/uploads/banners/' . htmlspecialchars($bImg)
                                                : '';
                                            $oldP  = floatval($b['price'] ?? 0);
                                            $saleP = floatval($b['sale_price'] ?? 0);
                                            $discP = floatval($b['discount_percent'] ?? 0);
                                            $sOcc  = trim((string)($b['sale_day'] ?? 'All Days'));
                                            $gCnt  = !empty($b['gallery']) ? count(array_filter(explode(',', (string)$b['gallery']))) : 0;
                                        ?>
                                        <tr>
                                            <td>
                                                <?php if ($bUrl !== ''): ?>
                                                    <img src="<?= $bUrl ?>" alt="" class="banner-thumb">
                                                <?php else: ?>
                                                    <div class="banner-thumb d-flex align-items-center justify-content-center bg-light">
                                                        <i class="fas fa-image text-muted"></i>
                                                    </div>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <span class="badge badge-gold mb-1"><?= htmlspecialchars($sOcc) ?></span>
                                                <?php if ($discP > 0): ?>
                                                    <span class="badge bg-danger mb-1">-<?= rtrim(rtrim(number_format($discP, 1), '0'), '.') ?>%</span>
                                                <?php endif; ?>
                                                <?php if ($gCnt > 0): ?>
                                                    <span class="badge bg-dark mb-1"><?= $gCnt ?> items</span>
                                                <?php endif; ?>
                                                <div class="fw-bold"><?= htmlspecialchars($b['title'] ?? '') ?></div>
                                                <?php if (!empty($b['colors']) || !empty($b['sizes'])): ?>
                                                    <div class="small text-muted">
                                                        <?= htmlspecialchars($b['colors'] ?? '') ?>
                                                        <?= (!empty($b['colors']) && !empty($b['sizes'])) ? ' • ' : '' ?>
                                                        <?= htmlspecialchars($b['sizes'] ?? '') ?>
                                                    </div>
                                                <?php endif; ?>
                                                <?php if ($saleP > 0 || $oldP > 0): ?>
                                                    <div class="small">
                                                        <?php if ($saleP > 0): ?>
                                                            <strong class="text-success">$<?= number_format($saleP, 2) ?></strong>
                                                        <?php endif; ?>
                                                        <?php if ($oldP > 0): ?>
                                                            <span class="text-muted text-decoration-line-through ms-1">$<?= number_format($oldP, 2) ?></span>
                                                        <?php endif; ?>
                                                    </div>
                                                <?php endif; ?>
                                            </td>
                                            <td class="text-end">
                                                <a href="banners.php?edit=<?= $bid ?>" class="btn btn-sm btn-outline-primary rounded-3"><i class="fas fa-edit"></i></a>
                                                <a href="banners.php?delete=<?= $bid ?>" class="btn btn-sm btn-outline-danger rounded-3" onclick="return confirm('Delete?')"><i class="fas fa-trash"></i></a>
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
function autoCalcDiscount() {
    const oldVal  = parseFloat(document.getElementById('inpOldPrice').value);
    const newVal  = parseFloat(document.getElementById('inpNewPrice').value);
    const discInp = document.getElementById('inpDiscount');
    if (oldVal > 0 && newVal > 0 && oldVal > newVal) {
        const pct = Math.round(((oldVal - newVal) / oldVal) * 100);
        discInp.value = pct;
    }
}

function addMediaVariantRow() {
    const list = document.getElementById('mediaVariantList');
    const card = document.createElement('div');
    card.className = 'media-variant-card';
    card.innerHTML = `
        <input type="hidden" name="existing_media_file[]" value="">
        <input type="file" name="media_file[]" class="form-control form-control-sm mb-2" accept=".jpg,.jpeg,.png,.webp,.gif,.mp4,.webm,.mov,.ogg">
        <div class="d-flex align-items-center gap-2">
            <input type="text" name="media_brand[]" class="form-control form-control-sm" placeholder="Brand">
            <input type="text" name="media_color[]" class="form-control form-control-sm" placeholder="Color">
            <input type="text" name="media_size[]" class="form-control form-control-sm" placeholder="Size">
            <button type="button" class="btn-remove-variant" onclick="removeMediaVariantRow(this)" title="Remove">&times;</button>
        </div>
    `;
    list.appendChild(card);
}

function removeMediaVariantRow(btn) {
    const list = document.getElementById('mediaVariantList');
    const card = btn.closest('.media-variant-card');
    if (!list || !card) return;
    if (list.querySelectorAll('.media-variant-card').length > 1) {
        card.remove();
    } else {
        card.querySelectorAll('input').forEach(inp => {
            inp.value = '';
        });
    }
}
</script>

</body>
</html>
