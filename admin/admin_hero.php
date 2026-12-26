<?php
$dbPathCandidates = [
    __DIR__ . '/../config/db.php',
    __DIR__ . '/../../config/db.php',
    __DIR__ . '/config/db.php',
    __DIR__ . '/../db.php',
    __DIR__ . '/db.php',
];

$dbLoaded = false;
foreach ($dbPathCandidates as $candidate) {
    if (file_exists($candidate)) {
        require_once $candidate;
        $dbLoaded = true;
        break;
    }
}

if (!$dbLoaded || !isset($conn)) {
    die("Khalad: db.php lama helin. Fadlan hubi jidka config/db.php.");
}

$projectRoot   = is_dir(__DIR__ . '/uploads') ? __DIR__ : dirname(__DIR__);
$heroUploadDir = $projectRoot . '/uploads/hero/';

$msg   = '';
$error = '';

try {
    $conn->exec("
        CREATE TABLE IF NOT EXISTS `site_settings` (
            `id` INT PRIMARY KEY DEFAULT 1,
            `hero_title` VARCHAR(255) DEFAULT '',
            `hero_desc` TEXT,
            `hero_image` VARCHAR(255) DEFAULT ''
        )
    ");
    $conn->exec("INSERT IGNORE INTO `site_settings` (`id`, `hero_title`, `hero_desc`, `hero_image`) VALUES (1, '', '', '')");
} catch (Exception $e) {
    $error = "Database table error: " . $e->getMessage();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_hero'])) {
    $hero_title = trim($_POST['hero_title'] ?? '');
    $hero_desc  = trim($_POST['hero_desc'] ?? '');

    $currentRow     = $conn->query("SELECT `hero_image` FROM `site_settings` WHERE `id` = 1")->fetch(PDO::FETCH_ASSOC);
    $finalImageName = trim((string)($currentRow['hero_image'] ?? ''));

    if (!empty($_FILES['hero_image']['name'])) {
        if ($_FILES['hero_image']['error'] !== UPLOAD_ERR_OK) {
            $error = "Sawirka lama soo rari karin (Upload error code: " . intval($_FILES['hero_image']['error']) . ").";
        } else {
            if (!is_dir($heroUploadDir) && !mkdir($heroUploadDir, 0777, true)) {
                $error = "Ma suurtagalin in la sameeyo folder-ka: " . $heroUploadDir;
            } else {
                $ext     = strtolower(pathinfo($_FILES['hero_image']['name'], PATHINFO_EXTENSION));
                $allowed = ['jpg', 'jpeg', 'png', 'webp'];

                if (!in_array($ext, $allowed, true)) {
                    $error = "Nooca sawirka lama oggola. Isticmaal JPG, JPEG, PNG, ama WEBP.";
                } else {
                    $newName = 'hero_' . time() . '_' . random_int(1000, 9999) . '.' . $ext;
                    if (move_uploaded_file($_FILES['hero_image']['tmp_name'], $heroUploadDir . $newName)) {
                        $finalImageName = $newName;
                    } else {
                        $error = "Khalad ayaa dhacay marka sawirka la rarayay. Hubi permission-ka folder-ka uploads/hero.";
                    }
                }
            }
        }
    }

    if ($error === '') {
        try {
            $stmt = $conn->prepare("
                INSERT INTO `site_settings` (`id`, `hero_title`, `hero_desc`, `hero_image`)
                VALUES (1, ?, ?, ?)
                ON DUPLICATE KEY UPDATE
                    `hero_title` = VALUES(`hero_title`),
                    `hero_desc`  = VALUES(`hero_desc`),
                    `hero_image` = VALUES(`hero_image`)
            ");
            $stmt->execute([$hero_title, $hero_desc, $finalImageName]);
            $msg = "Xogta iyo sawirka Header-ka si guul leh ayaa loo keydiyay!";
        } catch (Exception $e) {
            $error = "Keydinta xogta way fashilantay: " . $e->getMessage();
        }
    }
}

$hero = [];
try {
    $hero = $conn->query("SELECT * FROM `site_settings` WHERE `id` = 1 LIMIT 1")->fetch(PDO::FETCH_ASSOC) ?: [];
} catch (Exception $e) {
    $error = "Akhrista xogta way fashilantay: " . $e->getMessage();
}

$currentHeroImg = trim((string)($hero['hero_image'] ?? ''));
$previewSrc     = '';
if ($currentHeroImg !== '' && file_exists($heroUploadDir . basename($currentHeroImg))) {
    $relPrefix  = (realpath(__DIR__) === realpath($projectRoot)) ? '' : '../';
    $previewSrc = $relPrefix . 'uploads/hero/' . basename($currentHeroImg) . '?v=' . time();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Header Settings - Haqabtire Admin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light py-4">
<div class="container" style="max-width: 720px;">
    <?php if ($msg !== ''): ?>
        <div class="alert alert-success rounded-3"><?= htmlspecialchars($msg) ?></div>
    <?php endif; ?>

    <?php if ($error !== ''): ?>
        <div class="alert alert-danger rounded-3"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <form method="POST" enctype="multipart/form-data" class="p-4 border rounded-4 bg-white shadow-sm">
        <h4 class="fw-bold mb-3">Header / Hero Settings</h4>

        <div class="mb-3">
            <label class="form-label fw-bold">Hero Title</label>
            <input type="text" name="hero_title" class="form-control" value="<?= htmlspecialchars($hero['hero_title'] ?? '') ?>">
        </div>

        <div class="mb-3">
            <label class="form-label fw-bold">Hero Description</label>
            <textarea name="hero_desc" class="form-control" rows="3"><?= htmlspecialchars($hero['hero_desc'] ?? '') ?></textarea>
        </div>

        <div class="mb-3">
            <label class="form-label fw-bold">Sawirka Header-ka</label>
            <input type="file" name="hero_image" class="form-control" accept=".jpg,.jpeg,.png,.webp">
            <?php if ($previewSrc !== ''): ?>
                <div class="mt-2">
                    <small class="text-muted d-block mb-1">Sawirka hadda ku jira:</small>
                    <img src="<?= htmlspecialchars($previewSrc) ?>" alt="Current Hero" style="max-height: 130px; border-radius: 10px; object-fit: cover;">
                </div>
            <?php endif; ?>
        </div>

        <button type="submit" name="save_hero" class="btn btn-dark px-4 rounded-pill">Save Header</button>
    </form>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
