<?php
session_start();
require_once __DIR__ . '/db.php';

if (!isset($_SESSION['cart']) || !is_array($_SESSION['cart'])) {
    $_SESSION['cart'] = [];
}

$session_id = session_id();
$auth_msg   = "";
$auth_error = "";

function isStoreVideoFile(string $filename): bool {
    $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
    return in_array($ext, ['mp4', 'webm', 'mov', 'ogg'], true);
}

/**
 * @param mixed $rawInput
 * @param array<int, string> $fallback
 * @return array<int, string>
 */
function parseVariantOptions($rawInput, array $fallback = []): array {
    if (is_array($rawInput)) {
        $parts = $rawInput;
    } else {
        $str = trim((string)$rawInput);
        if ($str === '') {
            return $fallback;
        }
        if (str_starts_with($str, '[') && str_ends_with($str, ']')) {
            $decoded = json_decode($str, true);
            if (is_array($decoded)) {
                $parts = $decoded;
            } else {
                $parts = preg_split('/[,;|\/\n\r]+/', trim($str, '[]')) ?: [];
            }
        } else {
            $parts = preg_split('/[,;|\/\n\r]+/', $str) ?: [];
        }
    }

    $cleanList = [];
    foreach ($parts as $item) {
        $val = trim((string)$item, " \t\n\r\0\x0B\"'");
        if ($val !== '' && !in_array($val, $cleanList, true)) {
            $cleanList[] = $val;
        }
    }

    return !empty($cleanList) ? $cleanList : $fallback;
}

function resolveStoreBannerUrl(array $row): string {
    $raw = trim((string)(
        $row['image']
        ?? $row['banner_image']
        ?? $row['file_name']
        ?? $row['photo']
        ?? ''
    ));

    if ($raw === '') {
        return '';
    }

    if (preg_match('#^(https?://|/)#i', $raw)) {
        return htmlspecialchars($raw);
    }

    $clean = preg_replace('#^(\./|\.\./|config/)+#', '', $raw);

    $candidates = [
        'uploads/banners/' . basename($clean),
        'uploads/' . basename($clean),
        $clean,
        'uploads/banners/' . $clean,
        'uploads/' . $clean,
        '../uploads/banners/' . basename($clean),
        '../uploads/' . $clean,
        '../' . $clean,
    ];

    foreach ($candidates as $rel) {
        $diskPath = __DIR__ . '/' . ltrim($rel, '/');
        if (file_exists($diskPath) && is_file($diskPath)) {
            return htmlspecialchars($rel);
        }
    }

    return htmlspecialchars('uploads/banners/' . basename($clean));
}

function detectBannerOccasion(array $row): array {
    $combined = strtolower(trim(
        ($row['title'] ?? '') . ' ' .
        ($row['name'] ?? '') . ' ' .
        ($row['heading'] ?? '') . ' ' .
        ($row['subtitle'] ?? '') . ' ' .
        ($row['description'] ?? '') . ' ' .
        ($row['sale_day'] ?? '') . ' ' .
        ($row['occasion'] ?? '')
    ));

    if (str_contains($combined, 'suuq') || str_contains($combined, 'ciid') || str_contains($combined, 'eid')) {
        return ['label' => 'SUUQA CIIDDA', 'icon' => 'fa-moon'];
    }
    if (str_contains($combined, 'sanad') || str_contains($combined, 'new year')) {
        return ['label' => 'SANADKA CUSUB', 'icon' => 'fa-calendar-star'];
    }
    if (str_contains($combined, 'jimc') || str_contains($combined, 'friday')) {
        return ['label' => 'JIMCAHA', 'icon' => 'fa-mosque'];
    }
    if (str_contains($combined, 'xorriy') || str_contains($combined, 'independence') || str_contains($combined, '26 june') || str_contains($combined, '1 july')) {
        return ['label' => 'MAALMAHA XORRIYADDA', 'icon' => 'fa-flag'];
    }
    if (str_contains($combined, 'soom') || str_contains($combined, 'ramadan') || str_contains($combined, 'ramadaan')) {
        return ['label' => 'SOOM', 'icon' => 'fa-star-and-crescent'];
    }

    $rawDay = trim((string)($row['sale_day'] ?? ''));
    if ($rawDay !== '' && strcasecmp($rawDay, 'All Days') !== 0) {
        return ['label' => strtoupper($rawDay), 'icon' => 'fa-tags'];
    }

    return ['label' => 'DALAB GAAR AH', 'icon' => 'fa-gem'];
}

/** @var PDO $conn */

// Handle Sign Up
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['customer_signup'])) {
    $full_name = trim($_POST['full_name'] ?? '');
    $email     = trim($_POST['email'] ?? '');
    $phone     = trim($_POST['phone'] ?? '');
    $password  = $_POST['password'] ?? '';

    if ($full_name === '' || $email === '' || $password === '') {
        $auth_error = "Please fill in all required Sign Up fields.";
    } else {
        try {
            $check = $conn->prepare("SELECT id FROM customers WHERE email = ?");
            $check->execute([$email]);
            if ($check->fetch()) {
                $auth_error = "An account with this email already exists.";
            } else {
                $hashed = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $conn->prepare("INSERT INTO customers (full_name, email, phone, password) VALUES (?, ?, ?, ?)");
                $stmt->execute([$full_name, $email, $phone, $hashed]);
                $_SESSION['customer_id']   = intval($conn->lastInsertId());
                $_SESSION['customer_name'] = $full_name;
                $auth_msg = "Account created successfully! Welcome, " . htmlspecialchars($full_name) . ".";
            }
        } catch (Exception $e) {
            $auth_error = "Sign Up failed. Please ensure the customers table exists in haqabtire_db.";
        }
    }
}

// Handle Sign In
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['customer_signin'])) {
    $email    = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($email === '' || $password === '') {
        $auth_error = "Please enter both email and password to Sign In.";
    } else {
        try {
            $stmt = $conn->prepare("SELECT * FROM customers WHERE email = ? LIMIT 1");
            $stmt->execute([$email]);
            $user = $stmt->fetch();

            if ($user && password_verify($password, $user['password'])) {
                $_SESSION['customer_id']   = intval($user['id']);
                $_SESSION['customer_name'] = $user['full_name'];
                $auth_msg = "Signed in successfully! Welcome back, " . htmlspecialchars($user['full_name']) . ".";
            } else {
                $auth_error = "Invalid email or password.";
            }
        } catch (Exception $e) {
            $auth_error = "Sign In failed. Please ensure the customers table exists in haqabtire_db.";
        }
    }
}

// Handle Customer Logout
if (isset($_GET['customer_logout'])) {
    unset($_SESSION['customer_id'], $_SESSION['customer_name']);
    header("Location: index.php?logged_out=1");
    exit();
}

// Unified Cart & Checkout Handler
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (
    isset($_POST['cart_and_checkout'])
    || isset($_POST['quick_add_cart'])
    || isset($_POST['order_now_checkout'])
)) {
    $product_id = intval($_POST['product_id'] ?? 0);
    $qty        = max(1, intval($_POST['qty'] ?? 1));
    $type       = trim($_POST['type'] ?? 'product');
    $color      = trim($_POST['color'] ?? '');
    $size       = trim($_POST['size'] ?? '');
    $b_title    = trim($_POST['banner_title'] ?? '');
    $b_price    = floatval($_POST['banner_price'] ?? 0);
    $b_image    = trim($_POST['banner_image'] ?? '');

    if ($type === 'banner' && $product_id > 0) {
        $variantHash = md5(strtolower($color) . '|' . strtolower($size));
        $key = 'banner_' . $product_id . '_' . $variantHash;
        if (isset($_SESSION['cart'][$key])) {
            $_SESSION['cart'][$key]['qty'] += $qty;
        } else {
            $_SESSION['cart'][$key] = [
                'id'    => $product_id,
                'qty'   => $qty,
                'color' => $color,
                'size'  => $size,
                'type'  => 'banner',
                'name'  => $b_title !== '' ? $b_title : ('Banner Offer #' . $product_id),
                'price' => $b_price,
                'image' => $b_image
            ];
        }
    } elseif ($product_id > 0) {
        $variantHash = md5(strtolower($color) . '|' . strtolower($size));
        $key = $type . '_' . $product_id . '_' . $variantHash;
        if (isset($_SESSION['cart'][$key])) {
            $_SESSION['cart'][$key]['qty'] += $qty;
        } else {
            $_SESSION['cart'][$key] = [
                'id'    => $product_id,
                'qty'   => $qty,
                'color' => $color,
                'size'  => $size,
                'type'  => $type
            ];
        }
    }

    if (isset($_POST['cart_and_checkout']) || isset($_POST['order_now_checkout'])) {
        header("Location: checkout.php");
        exit();
    }

    header("Location: index.php?added=1");
    exit();
}

// Add to Wishlist
if (isset($_GET['wish'])) {
    $product_id = intval($_GET['wish']);
    if ($product_id > 0) {
        try {
            $stmt = $conn->prepare("INSERT IGNORE INTO wishlist (session_id, product_id) VALUES (?, ?)");
            $stmt->execute([$session_id, $product_id]);
        } catch (Exception $e) {}
    }
    header("Location: index.php?wished=1");
    exit();
}

// Fetch Header / Site Settings (optional table if created from admin)
$heroSetting = [];
try {
    $hStmt = $conn->query("SELECT * FROM `site_settings` WHERE `id` = 1 LIMIT 1");
    $heroSetting = $hStmt->fetch(PDO::FETCH_ASSOC) ?: [];
} catch (Exception $e) {}

// Fetch Banners
$activeBanners = [];
try {
    $stmt = $conn->query("SELECT * FROM banners ORDER BY id DESC ");
    $activeBanners = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {}

// Fetch Categories
$search   = trim($_GET['q'] ?? '');
$category = trim($_GET['category'] ?? '');

$categories = [];
try {
    $catStmt = $conn->query("SELECT `name` FROM `categories` ORDER BY `name` ASC");
    $categories = $catStmt->fetchAll(PDO::FETCH_COLUMN);
} catch (Exception $e) {}

// Fetch Products
$products = [];
try {
    $sql = "
        SELECT p.*, c.name AS category_name
        FROM `products` p
        LEFT JOIN `categories` c ON p.category_id = c.id
        WHERE 1=1
    ";
    $params = [];

    if ($category !== '' && $category !== 'All') {
        $sql .= " AND c.name = ?";
        $params[] = $category;
    }

    if ($search !== '') {
        $sql .= " AND (p.name LIKE ? OR p.description LIKE ? OR p.brand LIKE ? OR p.colors LIKE ? OR p.sizes LIKE ? OR c.name LIKE ?)";
        $params[] = "%$search%";
        $params[] = "%$search%";
        $params[] = "%$search%";
        $params[] = "%$search%";
        $params[] = "%$search%";
        $params[] = "%$search%";
    }

    $sql .= " ORDER BY p.id DESC";
    $stmt = $conn->prepare($sql);
    $stmt->execute($params);
    $products = $stmt->fetchAll();
} catch (Exception $e) {}

// Fetch product_media
$media_by_product = [];
try {
    $mStmt = $conn->query("SELECT * FROM `product_media` ORDER BY `id` ASC");
    foreach ($mStmt->fetchAll() as $mRow) {
        $media_by_product[intval($mRow['product_id'])][] = $mRow;
    }
} catch (Exception $e) {}

$cart_count = 0;
foreach ($_SESSION['cart'] as $cItem) {
    $cart_count += intval($cItem['qty'] ?? 1);
}

$wish_count = 0;
try {
    $wStmt = $conn->prepare("SELECT COUNT(*) FROM wishlist WHERE session_id = ?");
    $wStmt->execute([$session_id]);
    $wish_count = intval($wStmt->fetchColumn());
} catch (Exception $e) {}

$logged_in_customer = $_SESSION['customer_name'] ?? null;

$heroTitle = trim((string)($heroSetting['hero_title'] ?? ''));
if ($heroTitle === '') {
    $heroTitle = "Elevate your style,\nembrace elegance.";
}

$heroDesc = trim((string)($heroSetting['hero_desc'] ?? ''));
if ($heroDesc === '') {
    $heroDesc = "Discover timeless quality and everyday essentials in every piece, tailored for modern style and comfort.";
}

$featured_hero_img = '';
$adminHeroFile = trim((string)($heroSetting['hero_image'] ?? ''));
if ($adminHeroFile !== '' && file_exists(__DIR__ . '/uploads/hero/' . basename($adminHeroFile)) && !isStoreVideoFile($adminHeroFile)) {
    $featured_hero_img = htmlspecialchars('uploads/hero/' . basename($adminHeroFile));
}
if ($featured_hero_img === '' && !empty($activeBanners)) {
    $featured_hero_img = resolveStoreBannerUrl($activeBanners[0]);
}
if ($featured_hero_img === '' && !empty($products)) {
    $firstP = $products[0];
    $cImg = trim((string)($firstP['image'] ?? ''));
    if ($cImg !== '' && file_exists(__DIR__ . '/uploads/products/' . $cImg) && !isStoreVideoFile($cImg)) {
        $featured_hero_img = htmlspecialchars('uploads/products/' . $cImg);
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Haqabtire Online Shop</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,500;0,600;0,700;1,400&family=DM+Sans:wght@400;500;700&family=Fraunces:opsz,wght@9..144,500;9..144,700&display=swap" rel="stylesheet">

    <style>
        :root {
            --navy: #0B132B;
            --navy-soft: #1C2541;
            --gold: #D4AF37;
            --gold-hover: #B89325;
            --white: #FFFFFF;
            --soft-bg: #F8FAFC;
            --border-soft: #E2E8F0;
            --muted: #64748B;
            --luxe-bg: #0B132B;
            --luxe-surface: #1C2541;
            --luxe-gold: #D4AF37;
            --luxe-gold-soft: #E5C158;
            --luxe-text: #F8FAFC;
            --luxe-muted: #CBD5E1;
        }
        body {
            background-color: var(--white);
            color: var(--navy);
            font-family: 'DM Sans', system-ui, sans-serif;
            overflow-x: hidden;
        }
        .serif {
            font-family: 'Fraunces', Georgia, serif;
            font-weight: 700;
            letter-spacing: -0.03em;
        }

        /* LUXE TOP HEADER & HERO - BLUE NAVY */
        .luxe-top-band {
            background: radial-gradient(circle at 78% 35%, rgba(212, 175, 55, 0.16), transparent 55%),
                        linear-gradient(135deg, #0B132B 0%, #152246 58%, #0B132B 100%);
            color: var(--luxe-text);
            margin-bottom: 32px;
        }
        .luxe-nav {
            max-width: 1320px;
            margin: 0 auto;
            padding: 18px 24px;
            display: grid;
            grid-template-columns: 1fr auto 1fr;
            align-items: center;
            gap: 16px;
        }
        .luxe-nav-group {
            display: flex;
            align-items: center;
            gap: 20px;
            flex-wrap: wrap;
        }
        .luxe-nav-right {
            justify-content: flex-end;
        }
        .luxe-nav a,
        .luxe-nav button.luxe-link-btn {
            color: var(--luxe-text);
            text-decoration: none;
            font-size: 0.9rem;
            font-weight: 500;
            background: transparent;
            border: 0;
            padding: 0;
            cursor: pointer;
            transition: color 0.2s ease;
        }
        .luxe-nav a:hover,
        .luxe-nav a.active,
        .luxe-nav button.luxe-link-btn:hover {
            color: var(--luxe-gold);
        }
        .luxe-brand {
            font-family: 'Cormorant Garamond', serif;
            font-size: 1.75rem;
            font-weight: 600;
            letter-spacing: 0.14em;
            color: var(--luxe-gold) !important;
            text-transform: uppercase;
            text-align: center;
            white-space: nowrap;
        }
        .luxe-count {
            background: var(--luxe-gold);
            color: var(--navy);
            font-size: 0.72rem;
            font-weight: 700;
            padding: 1px 7px;
            border-radius: 999px;
            margin-left: 4px;
        }
        .luxe-pill-btn {
            border: 1px solid rgba(212, 175, 55, 0.45);
            color: var(--luxe-text) !important;
            padding: 6px 14px !important;
            border-radius: 999px;
            font-size: 0.84rem !important;
            background: transparent;
            cursor: pointer;
            transition: all 0.2s ease;
        }
        .luxe-pill-btn:hover {
            background: var(--luxe-gold);
            color: var(--navy) !important;
        }
        .luxe-pill-gold {
            background: var(--luxe-gold) !important;
            color: var(--navy) !important;
            border: 1px solid var(--luxe-gold) !important;
            font-weight: 700 !important;
        }
        .luxe-drawer-btn {
            background: transparent;
            border: 0;
            color: var(--luxe-gold);
            font-size: 1.15rem;
            padding: 4px 8px;
            cursor: pointer;
            transition: transform 0.2s ease, color 0.2s ease;
        }
        .luxe-drawer-btn:hover {
            color: var(--luxe-gold-soft);
            transform: scale(1.05);
        }

        /* SEARCH ICON BAR DIRECTLY BELOW NAV */
        .luxe-subnav-search {
            max-width: 1320px;
            margin: 0 auto;
            padding: 0 24px 12px;
            display: flex;
            justify-content: flex-end;
            align-items: center;
        }
        .luxe-search-icon-btn {
            width: 38px;
            height: 38px;
            border-radius: 999px;
            border: 1px solid rgba(212, 175, 55, 0.35);
            background: rgba(255, 255, 255, 0.05);
            color: var(--luxe-gold);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            transition: all 0.2s ease;
        }
        .luxe-search-icon-btn:hover {
            background: var(--luxe-gold);
            color: var(--navy);
        }
        .luxe-search-popover {
            display: none;
            max-width: 560px;
            margin: 0 24px 14px auto;
            background: var(--navy-soft);
            border-radius: 999px;
            padding: 5px 6px 5px 18px;
            align-items: center;
            gap: 8px;
        }
        .luxe-search-popover.open {
            display: flex;
        }
        .luxe-search-popover input {
            flex: 1;
            border: 0;
            outline: 0;
            background: transparent;
            color: var(--luxe-text);
            font-size: 0.92rem;
            min-width: 0;
        }
        .luxe-search-popover input::placeholder {
            color: var(--luxe-muted);
        }
        .luxe-search-popover button[type="submit"] {
            border: 0;
            background: var(--luxe-gold);
            color: var(--navy);
            font-weight: 700;
            font-size: 0.84rem;
            padding: 7px 16px;
            border-radius: 999px;
            cursor: pointer;
        }

        .luxe-hero {
            max-width: 1320px;
            margin: 0 auto;
            padding: 18px 24px 48px;
            display: grid;
            grid-template-columns: 1.05fr 0.95fr;
            align-items: center;
            gap: 40px;
        }
        .luxe-hero-title {
            font-family: 'Cormorant Garamond', serif;
            font-size: clamp(2.6rem, 4.8vw, 4.2rem);
            line-height: 1.06;
            font-weight: 500;
            color: var(--luxe-gold-soft);
            margin-bottom: 16px;
        }
        .luxe-hero-desc {
            color: var(--luxe-muted);
            font-size: 0.98rem;
            line-height: 1.65;
            max-width: 470px;
            margin-bottom: 24px;
        }
        .luxe-cta-btn {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            padding: 12px 24px;
            border: 1px solid rgba(212, 175, 55, 0.35);
            background: rgba(255, 255, 255, 0.04);
            color: var(--luxe-text);
            text-decoration: none;
            font-size: 0.9rem;
            font-weight: 500;
            border-radius: 6px;
            transition: all 0.25s ease;
        }
        .luxe-cta-btn:hover {
            background: var(--luxe-gold);
            border-color: var(--luxe-gold);
            color: var(--navy);
        }
        .luxe-hero-visual {
            position: relative;
            border-radius: 16px;
            overflow: hidden;
            max-height: 440px;
            background: transparent;
        }
        .luxe-hero-visual::after {
            content: "";
            position: absolute;
            inset: 0;
            background: linear-gradient(90deg, rgba(11, 19, 43, 0.35) 0%, transparent 35%, rgba(11, 19, 43, 0.18) 100%);
            pointer-events: none;
        }
        .luxe-hero-visual img {
            width: 100%;
            height: 440px;
            object-fit: cover;
            display: block;
            border: 0;
        }

        /* SIDE DRAWER STYLING */
        .luxe-offcanvas {
            background: var(--navy);
            color: var(--luxe-text);
            max-width: 320px;
        }
        .luxe-offcanvas .offcanvas-title {
            font-family: 'Cormorant Garamond', serif;
            color: var(--luxe-gold);
            letter-spacing: 0.1em;
            font-size: 1.5rem;
        }
        .luxe-drawer-link {
            display: flex;
            align-items: center;
            justify-content: space-between;
            color: var(--luxe-text);
            text-decoration: none;
            padding: 10px 12px;
            border-radius: 10px;
            font-size: 0.92rem;
            transition: all 0.2s ease;
        }
        .luxe-drawer-link:hover {
            background: rgba(212, 175, 55, 0.12);
            color: var(--luxe-gold);
        }

        @media (max-width: 991px) {
            .luxe-nav {
                grid-template-columns: auto 1fr auto;
            }
            .luxe-nav-group {
                display: none;
            }
            .luxe-hero {
                grid-template-columns: 1fr;
                padding: 16px 18px 40px;
                gap: 24px;
            }
            .luxe-hero-visual,
            .luxe-hero-visual img {
                height: 300px;
            }
        }

        .gold-accent-text {
            color: var(--gold);
        }
        .badge-gold {
            background-color: var(--gold);
            color: var(--navy);
            font-weight: 700;
        }
        .btn-gold {
            background-color: var(--gold);
            color: var(--navy);
            font-weight: 700;
            border: none;
        }
        .btn-gold:hover {
            background-color: var(--gold-hover);
            color: var(--navy);
        }
        .btn-outline-gold {
            color: var(--gold);
            border: 1.5px solid var(--gold);
            font-weight: 600;
            background: transparent;
        }
        .btn-outline-gold:hover {
            background-color: var(--gold);
            color: var(--navy);
        }
        .btn-navy {
            background-color: var(--navy);
            color: var(--white);
            font-weight: 600;
            border: none;
        }
        .btn-navy:hover {
            background-color: var(--navy-soft);
            color: var(--gold);
        }
        .btn-wish {
            background: var(--white);
            border: 1.5px solid var(--border-soft);
            color: var(--navy);
        }
        .btn-wish:hover {
            background: var(--gold);
            border-color: var(--gold);
            color: var(--navy);
        }
        .category-pill-active {
            background-color: var(--navy);
            color: var(--gold);
            border: 1.5px solid var(--navy);
            font-weight: 700;
        }
        .btn-outline-secondary {
            border: 1.5px solid var(--navy);
            color: var(--navy);
            font-weight: 500;
        }
        .btn-outline-secondary:hover {
            background: var(--gold);
            border-color: var(--gold);
            color: var(--navy);
        }
        /* COMPACT BANNERS WITHOUT IMAGE BORDERS */
        .store-banner {
            position: relative;
            max-width: 1040px;
            margin: 0 auto 36px;
        }

        .banner-slide,
        .banner-slide.alt-gold {
            display: grid;
            grid-template-columns: 1.1fr 0.9fr;
            min-height: 250px;
            max-height: 290px;
            border-radius: 22px;
            overflow: hidden;
            background: var(--navy);
            color: var(--white);
            border: 0;
        }

        .banner-slide .banner-tag,
        .banner-slide.alt-gold .banner-tag {
            background: var(--gold);
            color: var(--navy);
            font-size: 0.7rem;
            font-weight: 700;
            letter-spacing: 1.2px;
            text-transform: uppercase;
            padding: 4px 12px;
            border-radius: 999px;
        }

        .banner-slide .banner-title,
        .banner-slide.alt-gold .banner-title {
            font-family: 'Fraunces', Georgia, serif;
            font-weight: 700;
            letter-spacing: -0.02em;
            font-size: clamp(20px, 2.5vw, 30px);
            line-height: 1.1;
            margin: 0;
            color: var(--white);
        }

        .banner-slide .banner-desc,
        .banner-slide.alt-gold .banner-desc {
            margin: 0;
            max-width: 400px;
            font-size: 0.86rem;
            line-height: 1.38;
            color: #CBD5E1;
            display: -webkit-box;
            -webkit-box-orient: vertical;
            overflow: hidden;
        }

        .banner-slide .banner-price,
        .banner-slide.alt-gold .banner-price {
            font-family: 'Fraunces', Georgia, serif;
            font-weight: 700;
            font-size: 1.4rem;
            color: var(--gold);
        }

        .banner-slide .old-price-strike,
        .banner-slide.alt-gold .old-price-strike {
            font-size: 0.95rem;
            font-weight: 700;
            color: #F87171;
            text-decoration: line-through;
            text-decoration-thickness: 2px;
        }

        .banner-text {
            padding: 22px 28px 46px;
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: flex-start;
            gap: 8px;
        }

        .banner-media {
            background: var(--navy-soft);
            position: relative;
            min-height: 230px;
            max-height: 290px;
            display: flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
            padding: 0;
            border: 0;
        }

        .banner-media img,
        .banner-media video {
            width: 100%;
            height: 260px;
            object-fit: contain;
            background: var(--navy-soft);
            border: 0;
            border-radius: 0;
            transition: transform 0.25s ease;
            transform-origin: center center;
        }

        .banner-zoom-controls {
            position: absolute;
            top: 10px;
            right: 10px;
            z-index: 6;
            display: flex;
            gap: 5px;
        }

        .banner-zoom-btn {
            width: 30px;
            height: 30px;
            border-radius: 50%;
            border: 0;
            background: rgba(11, 19, 43, 0.85);
            color: var(--gold);
            font-weight: 700;
            font-size: 0.8rem;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
        }

        .banner-zoom-btn:hover {
            background: var(--gold);
            color: var(--navy);
        }

        .banner-thumbs-bar {
            position: absolute;
            left: 10px;
            bottom: 10px;
            z-index: 6;
            display: flex;
            gap: 6px;
            flex-wrap: wrap;
        }

        .banner-thumb-mini {
            width: 38px;
            height: 38px;
            border-radius: 8px;
            overflow: hidden;
            border: 0;
            padding: 0;
            background: var(--navy);
            cursor: pointer;
            opacity: 0.75;
        }

        .banner-thumb-mini.active {
            opacity: 1;
            box-shadow: 0 0 0 2px var(--gold);
        }

        .banner-thumb-mini img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            border: 0;
        }

        .banner-dots {
            position: absolute;
            left: 28px;
            bottom: 14px;
            display: flex;
            gap: 6px;
            z-index: 5;
        }

        .banner-dot-btn {
            width: 8px;
            height: 8px;
            border-radius: 999px;
            border: 0;
            padding: 0;
            background: rgba(212, 175, 55, 0.45);
            transition: width 0.2s ease, background 0.2s ease;
        }

        .banner-dot-btn.active {
            width: 24px;
            background: var(--gold);
        }

        .store-banner .banner-arrow {
            position: absolute;
            top: 50%;
            transform: translateY(-50%);
            z-index: 5;
            width: 36px;
            height: 36px;
            border-radius: 50%;
            border: 0;
            background: rgba(11, 19, 43, 0.88);
            color: var(--gold);
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.2);
        }

        .store-banner .banner-arrow:hover {
            background: var(--gold);
            color: var(--navy);
        }

        .banner-arrow.prev { left: 10px; }
        .banner-arrow.next { right: 10px; }

        @media (max-width: 767px) {
            .banner-slide,
            .banner-slide.alt-gold {
                grid-template-columns: 1fr;
                max-height: none;
                border-radius: 18px;
            }
            .banner-media { order: -1; min-height: 190px; }
            .banner-media img, .banner-media video { height: 190px; }
            .banner-text { padding: 18px 18px 42px; }
            .banner-dots { left: 18px; }
        }

        /* PRODUCT CARDS WITHOUT IMAGE BORDERS */
        .product-card {
            background: var(--white);
            border: 0;
            border-radius: 22px;
            transition: transform 0.2s ease, box-shadow 0.2s ease;
        }
        .product-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 14px 30px rgba(11, 19, 43, 0.10);
        }
        .product-card h6 {
            font-size: 1rem;
            color: var(--navy);
        }
        .product-img-box {
            height: 235px;
            background: var(--soft-bg);
            border-radius: 18px;
            display: flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
            cursor: pointer;
            position: relative;
            border: 0;
        }
        .product-img-box img,
        .product-img-box video {
            width: 100%;
            height: 100%;
            object-fit: cover;
            border: 0;
        }
        .media-count-pill {
            position: absolute;
            top: 10px;
            right: 10px;
            background: rgba(11, 19, 43, 0.88);
            color: var(--gold);
            font-size: 0.72rem;
            font-weight: 700;
            padding: 4px 10px;
            border-radius: 999px;
        }
        .price-gold {
            color: var(--navy);
            font-family: 'Fraunces', Georgia, serif;
        }
        .modal-navy-header {
            background-color: var(--navy);
            color: var(--white);
            border-bottom: 3px solid var(--gold);
        }
        .modal-content {
            background: var(--white);
        }
        .modal-stage-compact {
            height: 260px;
            background: var(--soft-bg);
            border-radius: 16px;
            display: flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
            padding: 0;
            position: relative;
            border: 0;
        }
        .modal-stage-compact img {
            width: 100%;
            height: 100%;
            object-fit: contain;
            background: var(--soft-bg);
            border: 0;
            transition: transform 0.2s ease;
            transform-origin: center center;
        }
        .modal-stage-compact video {
            width: 100%;
            height: 100%;
            object-fit: contain;
            background: var(--soft-bg);
            border: 0;
        }
        .zoom-toolbar {
            position: absolute;
            bottom: 10px;
            right: 10px;
            z-index: 4;
            display: flex;
            align-items: center;
            gap: 5px;
            background: rgba(11, 19, 43, 0.90);
            padding: 4px 8px;
            border-radius: 999px;
        }
        .zoom-ctrl-btn {
            width: 26px;
            height: 26px;
            border-radius: 50%;
            border: 0;
            background: var(--gold);
            color: var(--navy);
            font-weight: 800;
            font-size: 0.85rem;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
        }
        .zoom-level-label {
            color: var(--white);
            font-size: 0.72rem;
            font-weight: 700;
            min-width: 38px;
            text-align: center;
        }
        .variant-chip {
            border: 1.5px solid var(--navy);
            background: var(--white);
            color: var(--navy);
            font-size: 0.8rem;
            padding: 4px 14px;
            border-radius: 999px;
            cursor: pointer;
            font-weight: 600;
            transition: all 0.15s ease;
        }
        .variant-chip:hover {
            background: var(--gold);
        }
        .variant-chip.active {
            background-color: var(--navy);
            color: var(--gold);
            border-color: var(--navy);
        }
        .gallery-thumb-btn {
            width: 68px;
            height: 54px;
            border-radius: 12px;
            overflow: hidden;
            border: 0;
            padding: 0;
            background: var(--navy);
            color: var(--gold);
            cursor: pointer;
            transition: all 0.15s ease;
            opacity: 0.75;
        }
        .gallery-thumb-btn.active,
        .gallery-thumb-btn:hover {
            opacity: 1;
            box-shadow: 0 0 0 2px var(--gold);
            transform: translateY(-2px);
        }
        .gallery-thumb-btn img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            border: 0;
        }


        /* FOOTER - BLUE NAVY */
        .store-footer {
            background: linear-gradient(135deg, #0B132B 0%, #152246 60%, #0B132B 100%);
            color: var(--luxe-text);
            margin-top: 64px;
            padding: 44px 0 32px;
            font-size: 14px;
        }
        .store-footer-brand {
            font-family: 'Cormorant Garamond', serif;
            color: var(--gold) !important;
            font-size: 1.65rem;
            font-weight: 600;
            letter-spacing: 0.12em;
            text-transform: uppercase;
            text-decoration: none;
        }
        .store-footer a {
            color: var(--luxe-muted);
            text-decoration: none;
            font-weight: 500;
            transition: color 0.2s ease;
        }
        .store-footer a:hover {
            color: var(--gold);
        }
        .store-footer-bottom {
            margin-top: 28px;
            padding-top: 18px;
            border-top: 1px solid rgba(255, 255, 255, 0.12);
            color: rgba(203, 213, 225, 0.8);
            font-size: 0.82rem;
        }
    </style>
</head>
<body>

<!-- SIDE DRAWER -->
<div class="offcanvas offcanvas-start luxe-offcanvas" tabindex="-1" id="luxeDrawer" aria-labelledby="luxeDrawerLabel">
    <div class="offcanvas-header">
        <h5 class="offcanvas-title" id="luxeDrawerLabel"><i class="fas fa-gem me-2"></i>Haqabtire</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="offcanvas" aria-label="Close"></button>
    </div>
    <div class="offcanvas-body d-flex flex-column justify-content-between">
        <div>
            <div class="text-uppercase small fw-bold mb-2" style="color: var(--gold); letter-spacing: 1px;">Navigation</div>
            <div class="d-flex flex-column gap-1 mb-4">
                <a href="index.php" class="luxe-drawer-link"><span><i class="fas fa-home me-2"></i>Home</span></a>
                <a href="#products-section" class="luxe-drawer-link"><span><i class="fas fa-th-large me-2"></i>Collections</span></a>
                <a href="cart.php" class="luxe-drawer-link"><span><i class="fas fa-shopping-bag me-2"></i>Cart</span><span class="badge rounded-pill badge-gold"><?= $cart_count ?></span></a>
                <a href="wishlist.php" class="luxe-drawer-link"><span><i class="far fa-heart me-2"></i>Wishlist</span><span class="badge rounded-pill badge-gold"><?= $wish_count ?></span></a>
                <a href="checkout.php" class="luxe-drawer-link"><span><i class="fas fa-credit-card me-2"></i>Checkout</span></a>
                <a href="contact.php" class="luxe-drawer-link"><span><i class="fas fa-envelope me-2"></i>Contact</span></a>
            </div>

            <?php if (!empty($categories)): ?>
                <div class="text-uppercase small fw-bold mb-2" style="color: var(--gold); letter-spacing: 1px;">Categories</div>
                <div class="d-flex flex-wrap gap-2 mb-4">
                    <a href="index.php" class="btn btn-sm btn-outline-gold rounded-pill px-3">All</a>
                    <?php foreach ($categories as $cat): ?>
                        <a href="index.php?category=<?= urlencode($cat) ?>" class="btn btn-sm btn-outline-gold rounded-pill px-3">
                            <?= htmlspecialchars($cat) ?>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <div class="pt-2">
            <?php if ($logged_in_customer): ?>
                <div class="small mb-2" style="color: var(--luxe-text);">
                    <i class="fas fa-user-circle me-1 gold-accent-text"></i><?= htmlspecialchars($logged_in_customer) ?>
                </div>
                <a href="index.php?customer_logout=1" class="btn btn-outline-gold btn-sm w-100 rounded-pill">Logout</a>
            <?php else: ?>
                <div class="d-flex gap-2">
                    <button type="button" class="btn btn-outline-gold btn-sm flex-fill rounded-pill" data-bs-toggle="modal" data-bs-target="#signInModal">Sign In</button>
                    <button type="button" class="btn btn-gold btn-sm flex-fill rounded-pill" data-bs-toggle="modal" data-bs-target="#signUpModal">Sign Up</button>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<header class="luxe-top-band">
    <nav class="luxe-nav">
        <div class="d-flex align-items-center gap-2">
            <button type="button" class="luxe-drawer-btn" data-bs-toggle="offcanvas" data-bs-target="#luxeDrawer" aria-label="Open Drawer">
                <i class="fas fa-bars"></i>
            </button>
            <div class="luxe-nav-group">
                <a href="index.php" class="active">Home</a>
                <a href="#products-section">Collections</a>
                <a href="checkout.php">Checkout</a>
                <a href="contact.php">Contact</a>
            </div>
        </div>

        <a href="index.php" class="luxe-brand">Haqabtire</a>

        <div class="luxe-nav-group luxe-nav-right">
            <a href="wishlist.php"><i class="far fa-heart me-1"></i>Wishlist<span class="luxe-count"><?= $wish_count ?></span></a>
            <a href="cart.php"><i class="fas fa-shopping-bag me-1"></i>Cart<span class="luxe-count"><?= $cart_count ?></span></a>
            <?php if ($logged_in_customer): ?>
                <span class="small text-white"><i class="fas fa-user-circle me-1 gold-accent-text"></i><?= htmlspecialchars($logged_in_customer) ?></span>
                <a href="index.php?customer_logout=1" class="luxe-pill-btn">Logout</a>
            <?php else: ?>
                <button type="button" class="luxe-pill-btn" data-bs-toggle="modal" data-bs-target="#signInModal">Sign In</button>
                <button type="button" class="luxe-pill-btn luxe-pill-gold" data-bs-toggle="modal" data-bs-target="#signUpModal">Sign Up</button>
            <?php endif; ?>
        </div>
    </nav>

    <!-- SEARCH ICON RIGHT BELOW NAV -->
    <div class="luxe-subnav-search">
        <button type="button" class="luxe-search-icon-btn" onclick="toggleTopSearch()" aria-label="Search Products" title="Search Products">
            <i class="fas fa-search"></i>
        </button>
    </div>

    <form class="luxe-search-popover <?= ($search !== '') ? 'open' : '' ?>" id="luxeSearchPopover" method="GET" action="index.php">
        <?php if ($category !== ''): ?>
            <input type="hidden" name="category" value="<?= htmlspecialchars($category) ?>">
        <?php endif; ?>
        <input type="search" id="luxeSearchInput" name="q" value="<?= htmlspecialchars($search) ?>" placeholder="Search products...">
        <button type="submit">Search</button>
    </form>

    <section class="luxe-hero">
        <div>
            <h1 class="luxe-hero-title"><?= nl2br(htmlspecialchars($heroTitle)) ?></h1>
            <p class="luxe-hero-desc"><?= htmlspecialchars($heroDesc) ?></p>
            <a href="#products-section" class="luxe-cta-btn">
                Shop now <i class="fas fa-arrow-right"></i>
            </a>
        </div>

        <?php if ($featured_hero_img !== ''): ?>
            <div class="luxe-hero-visual">
                <img src="<?= $featured_hero_img ?>" alt="Haqabtire Featured Style">
            </div>
        <?php endif; ?>
    </section>
</header>

<div class="container">

    <!-- COMPACT BANNERS -->
    <?php if (!empty($activeBanners)): ?>
        <?php $bannerTotal = count($activeBanners); ?>
        <section class="store-banner">
            <div id="storeBannerCarousel" class="carousel slide" data-bs-ride="carousel" data-bs-interval="4000" data-bs-pause="false">
                <div class="carousel-inner">
                    <?php foreach ($activeBanners as $bIdx => $bRow): ?>
                        <?php
                            $bId       = intval($bRow['id'] ?? 0);
                            $occasion  = detectBannerOccasion($bRow);
                            $bTitle    = trim((string)($bRow['title'] ?? $bRow['name'] ?? $bRow['heading'] ?? ''));
                            if ($bTitle === '') {
                                $bTitle = $occasion['label'];
                            }
                            $bDesc     = trim((string)($bRow['subtitle'] ?? $bRow['description'] ?? $bRow['text'] ?? $bRow['details'] ?? ''));

                            $oldPrice  = floatval($bRow['price'] ?? $bRow['old_price'] ?? $bRow['original_price'] ?? 0);
                            $newPrice  = floatval($bRow['sale_price'] ?? $bRow['new_price'] ?? $bRow['offer_price'] ?? 0);
                            $savedDisc = floatval($bRow['discount_percent'] ?? 0);

                            if ($newPrice <= 0 && $oldPrice > 0) {
                                $newPrice = ($savedDisc > 0 && $savedDisc < 100)
                                    ? round($oldPrice - ($oldPrice * ($savedDisc / 100)), 2)
                                    : $oldPrice;
                            }

                            $discountPct = 0;
                            if ($oldPrice > 0 && $newPrice > 0 && $oldPrice > $newPrice) {
                                $discountPct = (int)round((($oldPrice - $newPrice) / $oldPrice) * 100);
                            } elseif ($savedDisc > 0) {
                                $discountPct = (int)round($savedDisc);
                            }

                            $bUrl   = resolveStoreBannerUrl($bRow);
                            $bIsVid = ($bUrl !== '' && isStoreVideoFile($bUrl));

                            $bannerGallery = [];
                            $seenUrls = [];
                            if ($bUrl !== '') {
                                $bannerGallery[] = ['url' => $bUrl, 'type' => $bIsVid ? 'video' : 'image'];
                                $seenUrls[] = $bUrl;
                            }

                            $extraGalleryRaw = trim((string)($bRow['gallery'] ?? $bRow['extra_images'] ?? ''));
                            if ($extraGalleryRaw !== '') {
                                foreach (explode(',', $extraGalleryRaw) as $exImg) {
                                    $exImg = trim($exImg);
                                    if ($exImg !== '') {
                                        $resolvedEx = resolveStoreBannerUrl(['image' => $exImg]);
                                        if ($resolvedEx !== '' && !in_array($resolvedEx, $seenUrls, true)) {
                                            $bannerGallery[] = [
                                                'url'  => $resolvedEx,
                                                'type' => isStoreVideoFile($resolvedEx) ? 'video' : 'image'
                                            ];
                                            $seenUrls[] = $resolvedEx;
                                        }
                                    }
                                }
                            }

                            if ($bUrl === '' && !empty($bannerGallery)) {
                                $bUrl = $bannerGallery[0]['url'];
                                $bIsVid = ($bannerGallery[0]['type'] === 'video');
                            }

                            $bBrand = trim((string)($bRow['brand'] ?? 'Haqabtire'));
                            if ($bBrand === '') {
                                $bBrand = 'Haqabtire';
                            }

                            $rawColors = $bRow['colors']
                                ?? $bRow['color']
                                ?? $bRow['available_colors']
                                ?? $bRow['variant_colors']
                                ?? $bRow['banner_colors']
                                ?? '';

                            $rawSizes = $bRow['sizes']
                                ?? $bRow['size']
                                ?? $bRow['available_sizes']
                                ?? $bRow['variant_sizes']
                                ?? $bRow['banner_sizes']
                                ?? '';

                            $bColors = parseVariantOptions($rawColors, []);
                            $bSizes  = parseVariantOptions($rawSizes,  []);

                            $colorCount = count($bColors);
                            $sizeCount  = count($bSizes);

                            $bannerMediaForModal = [];
                            foreach ($bannerGallery as $gIdx => $gItem) {
                                $bannerMediaForModal[] = [
                                    'url'   => $gItem['url'],
                                    'type'  => $gItem['type'],
                                    'brand' => $bBrand,
                                    'color' => $colorCount > 0 ? $bColors[$gIdx % $colorCount] : '',
                                    'size'  => $sizeCount > 0  ? $bSizes[$gIdx % $sizeCount]   : ''
                                ];
                            }

                            $bannerViewPayload = htmlspecialchars(json_encode([
                                'id'       => $bId,
                                'name'     => $bTitle,
                                'category' => $occasion['label'],
                                'price'    => number_format($newPrice, 2),
                                'brand'    => $bBrand,
                                'colors'   => $bColors,
                                'sizes'    => $bSizes,
                                'type'     => 'banner',
                                'image'    => $bUrl,
                                'media'    => $bannerMediaForModal
                            ]), ENT_QUOTES, 'UTF-8');
                        ?>
                        <div class="carousel-item <?= $bIdx === 0 ? 'active' : '' ?>">
                            <div class="banner-slide">
                                <div class="banner-text">
                                    <div class="d-flex flex-wrap align-items-center gap-2">
                                        <span class="banner-tag">
                                            <i class="fas <?= htmlspecialchars($occasion['icon']) ?> me-1"></i>
                                            <?= htmlspecialchars($occasion['label']) ?>
                                        </span>
                                        <?php if ($discountPct > 0): ?>
                                            <span class="badge rounded-pill px-2 py-1" style="background:#DC2626;color:#FFFFFF;font-weight:700;font-size:0.72rem;">
                                                -<?= $discountPct ?>% DISCOUNT
                                            </span>
                                        <?php endif; ?>
                                    </div>

                                    <h2 class="banner-title"><?= htmlspecialchars($bTitle) ?></h2>

                                    <?php if ($bDesc !== ''): ?>
                                        <p class="banner-desc"><?= htmlspecialchars($bDesc) ?></p>
                                    <?php endif; ?>

                                    <div class="d-flex align-items-baseline gap-2 flex-wrap">
                                        <?php if ($oldPrice > 0 && $oldPrice > $newPrice): ?>
                                            <span class="old-price-strike">$<?= number_format($oldPrice, 2) ?></span>
                                        <?php endif; ?>
                                        <?php if ($newPrice > 0): ?>
                                            <div class="banner-price">$<?= number_format($newPrice, 2) ?></div>
                                        <?php endif; ?>
                                    </div>

                                    <?php if ($bId > 0 && $newPrice > 0): ?>
                                        <form method="POST" action="index.php" class="d-flex gap-2 mt-1 flex-wrap">
                                            <input type="hidden" name="product_id" value="<?= $bId ?>">
                                            <input type="hidden" name="qty" value="1">
                                            <input type="hidden" name="type" value="banner">
                                            <input type="hidden" name="banner_title" value="<?= htmlspecialchars($bTitle) ?>">
                                            <input type="hidden" name="banner_price" value="<?= htmlspecialchars((string)$newPrice) ?>">
                                            <input type="hidden" name="banner_image" value="<?= $bUrl ?>">
                                            <button type="submit" name="cart_and_checkout" class="btn btn-gold btn-sm px-3 py-1 rounded-pill">
                                                <i class="fas fa-shopping-bag me-1"></i> Cart &amp; Checkout
                                            </button>
                                            <button type="button" class="btn btn-sm btn-outline-gold px-3 py-1 rounded-pill" onclick='openProductShowcase(<?= $bannerViewPayload ?>)'>
                                                <i class="fas fa-eye me-1"></i> View
                                            </button>
                                        </form>
                                    <?php else: ?>
                                        <div class="d-flex gap-2 mt-1 flex-wrap">
                                            <a href="#products-section" class="btn btn-gold btn-sm px-3 py-1 rounded-pill">Shop now</a>
                                            <button type="button" class="btn btn-sm btn-outline-gold px-3 py-1 rounded-pill" onclick='openProductShowcase(<?= $bannerViewPayload ?>)'>
                                                <i class="fas fa-eye me-1"></i> View
                                            </button>
                                        </div>
                                    <?php endif; ?>
                                </div>

                                <div class="banner-media" id="bannerMediaBox_<?= $bIdx ?>">
                                    <?php if ($bUrl !== ''): ?>
                                        <?php if ($bIsVid): ?>
                                            <video id="bannerMediaEl_<?= $bIdx ?>" src="<?= $bUrl ?>" autoplay muted loop playsinline></video>
                                        <?php else: ?>
                                            <img id="bannerMediaEl_<?= $bIdx ?>" src="<?= $bUrl ?>" alt="<?= htmlspecialchars($bTitle) ?>" data-zoom="1" onclick="cycleBannerZoom(<?= $bIdx ?>)">
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <div class="banner-media-empty"><i class="fas fa-gem"></i></div>
                                    <?php endif; ?>

                                    <?php if (!$bIsVid && $bUrl !== ''): ?>
                                        <div class="banner-zoom-controls">
                                            <button type="button" class="banner-zoom-btn" onclick="adjustBannerZoom(<?= $bIdx ?>, 0.25)" title="Zoom In">+</button>
                                            <button type="button" class="banner-zoom-btn" onclick="adjustBannerZoom(<?= $bIdx ?>, -0.25)" title="Zoom Out">-</button>
                                        </div>
                                    <?php endif; ?>

                                    <?php if (count($bannerGallery) > 1): ?>
                                        <div class="banner-thumbs-bar">
                                            <?php foreach ($bannerGallery as $gIdx => $gItem): ?>
                                                <button type="button" class="banner-thumb-mini <?= $gIdx === 0 ? 'active' : '' ?>" onclick="switchBannerMedia(<?= $bIdx ?>, '<?= htmlspecialchars($gItem['url'], ENT_QUOTES) ?>', this)">
                                                    <img src="<?= htmlspecialchars($gItem['url']) ?>" alt="">
                                                </button>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <?php if ($bannerTotal > 1): ?>
                    <div class="banner-dots">
                        <?php for ($d = 0; $d < $bannerTotal; $d++): ?>
                            <button type="button" class="banner-dot-btn <?= $d === 0 ? 'active' : '' ?>" data-bs-target="#storeBannerCarousel" data-bs-slide-to="<?= $d ?>" aria-label="Slide <?= $d + 1 ?>"></button>
                        <?php endfor; ?>
                    </div>
                    <button class="banner-arrow prev" type="button" data-bs-target="#storeBannerCarousel" data-bs-slide="prev" aria-label="Previous">
                        <i class="fas fa-chevron-left"></i>
                    </button>
                    <button class="banner-arrow next" type="button" data-bs-target="#storeBannerCarousel" data-bs-slide="next" aria-label="Next">
                        <i class="fas fa-chevron-right"></i>
                    </button>
                <?php endif; ?>
            </div>
        </section>
    <?php endif; ?>

    <?php if ($auth_msg !== ''): ?>
        <div class="alert alert-success alert-dismissible fade show rounded-4" role="alert">
            <?= $auth_msg ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <?php if ($auth_error !== ''): ?>
        <div class="alert alert-danger alert-dismissible fade show rounded-4" role="alert">
            <?= htmlspecialchars($auth_error) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <?php if (isset($_GET['logged_out'])): ?>
        <div class="alert alert-secondary alert-dismissible fade show rounded-4" role="alert">
            You have been signed out.
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <?php if (isset($_GET['added'])): ?>
        <div class="alert alert-success alert-dismissible fade show rounded-4" role="alert">
            Item added to your cart! <a href="cart.php" class="alert-link">View Cart</a> or <a href="checkout.php" class="alert-link">Checkout</a>.
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <?php if (isset($_GET['wished'])): ?>
        <div class="alert alert-warning alert-dismissible fade show rounded-4" role="alert">
            Item saved to your wishlist! <a href="wishlist.php" class="alert-link">View Wishlist</a>.
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- CATEGORY FILTER -->
    <div class="d-flex flex-wrap gap-2 mb-4 mt-2" id="products-section">
        <a href="index.php" class="btn btn-sm rounded-pill px-3 py-2 <?= ($category === '' || $category === 'All') ? 'category-pill-active' : 'btn-outline-secondary' ?>">All</a>
        <?php foreach ($categories as $cat): ?>
            <a href="index.php?category=<?= urlencode($cat) ?>" class="btn btn-sm rounded-pill px-3 py-2 <?= ($category === $cat) ? 'category-pill-active' : 'btn-outline-secondary' ?>">
                <?= htmlspecialchars($cat) ?>
            </a>
        <?php endforeach; ?>
    </div>

    <!-- PRODUCTS GRID -->
    <?php if (empty($products)): ?>
        <div class="bg-white p-5 rounded-4 text-center">
            <h5 class="fw-bold text-muted">No products found</h5>
            <p class="text-muted small mb-0">Add products from the admin panel or adjust your search filter.</p>
        </div>
    <?php else: ?>
        <div class="row g-4">
            <?php foreach ($products as $prod): ?>
                <?php
                    $pid = intval($prod['id']);
                    $mediaEntries = [];

                    $extraRows = $media_by_product[$pid] ?? [];
                    foreach ($extraRows as $er) {
                        $fName = trim((string)($er['file_name'] ?? ''));
                        $mUrl  = ($fName !== '' && file_exists(__DIR__ . '/uploads/products/media/' . $fName))
                            ? 'uploads/products/media/' . $fName
                            : '';
                        $mType = (($er['media_type'] ?? '') === 'video' || ($fName !== '' && isStoreVideoFile($fName))) ? 'video' : 'image';
                        $mediaEntries[] = [
                            'url'   => $mUrl,
                            'type'  => $mType,
                            'brand' => trim((string)($er['brand'] ?? '')),
                            'color' => trim((string)($er['color'] ?? '')),
                            'size'  => trim((string)($er['size'] ?? ''))
                        ];
                    }

                    if (empty($mediaEntries)) {
                        $covVid = trim((string)($prod['video_file'] ?? ''));
                        $covImg = trim((string)($prod['image'] ?? ''));
                        if ($covVid !== '' && file_exists(__DIR__ . '/uploads/products/' . $covVid)) {
                            $mediaEntries[] = [
                                'url'   => 'uploads/products/' . $covVid,
                                'type'  => 'video',
                                'brand' => trim((string)($prod['brand'] ?? '')),
                                'color' => '',
                                'size'  => ''
                            ];
                        } elseif ($covImg !== '' && file_exists(__DIR__ . '/uploads/products/' . $covImg)) {
                            $isVid = isStoreVideoFile($covImg);
                            $mediaEntries[] = [
                                'url'   => 'uploads/products/' . $covImg,
                                'type'  => $isVid ? 'video' : 'image',
                                'brand' => trim((string)($prod['brand'] ?? '')),
                                'color' => '',
                                'size'  => ''
                            ];
                        }
                    }

                    $rawProdColors = $prod['colors'] ?? $prod['color'] ?? $prod['available_colors'] ?? '';
                    $rawProdSizes  = $prod['sizes']  ?? $prod['size']  ?? $prod['available_sizes']  ?? '';

                    $colorList = parseVariantOptions($rawProdColors, []);
                    $sizeList  = parseVariantOptions($rawProdSizes,  []);

                    foreach ($extraRows as $er) {
                        $ec = trim((string)($er['color'] ?? ''));
                        $es = trim((string)($er['size'] ?? ''));
                        if ($ec !== '' && !in_array($ec, $colorList, true)) $colorList[] = $ec;
                        if ($es !== '' && !in_array($es, $sizeList, true)) $sizeList[] = $es;
                    }

                    $catDisplay = trim((string)($prod['category_name'] ?? ''));
                    if ($catDisplay === '') {
                        $catDisplay = 'General';
                    }

                    $firstMedia = $mediaEntries[0] ?? ['url' => '', 'type' => 'image', 'brand' => trim((string)($prod['brand'] ?? ''))];
                    $payload = htmlspecialchars(json_encode([
                        'id'       => $pid,
                        'name'     => (string)$prod['name'],
                        'category' => $catDisplay,
                        'price'    => number_format(floatval($prod['price']), 2),
                        'brand'    => (string)($prod['brand'] ?? ''),
                        'colors'   => $colorList,
                        'sizes'    => $sizeList,
                        'type'     => 'product',
                        'media'    => $mediaEntries
                    ]), ENT_QUOTES, 'UTF-8');
                ?>
                <div class="col-sm-6 col-md-4 col-lg-3">
                    <div class="product-card p-3 h-100 d-flex flex-column">
                        <div class="product-img-box mb-3" onclick='openProductShowcase(<?= $payload ?>)' title="Tap to view photos & video">
                            <?php if ($firstMedia['url'] !== ''): ?>
                                <?php if ($firstMedia['type'] === 'video'): ?>
                                    <video src="<?= htmlspecialchars($firstMedia['url']) ?>" muted playsinline></video>
                                <?php else: ?>
                                    <img src="<?= htmlspecialchars($firstMedia['url']) ?>" alt="<?= htmlspecialchars($prod['name']) ?>">
                                <?php endif; ?>
                            <?php else: ?>
                                <i class="fas fa-gem fs-1" style="color: var(--gold);"></i>
                            <?php endif; ?>

                            <?php if (count($mediaEntries) > 1): ?>
                                <span class="media-count-pill">
                                    <i class="fas fa-images me-1"></i><?= count($mediaEntries) ?>
                                </span>
                            <?php endif; ?>
                        </div>

                        <small class="text-uppercase fw-semibold" style="color: var(--muted); letter-spacing: 1px;"><?= htmlspecialchars($catDisplay) ?></small>
                        <h6 class="fw-bold mt-1 mb-2"><?= htmlspecialchars($prod['name']) ?></h6>
                        <div class="fw-bold fs-4 mb-3 price-gold">$<?= number_format(floatval($prod['price']), 2) ?></div>

                        <div class="mt-auto d-flex gap-2">
                            <button type="button" class="btn btn-navy btn-sm flex-fill rounded-pill py-2" onclick='openProductShowcase(<?= $payload ?>)'>
                                <i class="fas fa-eye me-1"></i> View
                            </button>
                            <a href="index.php?wish=<?= $pid ?>" class="btn btn-wish btn-sm rounded-circle d-flex align-items-center justify-content-center" style="width:44px;height:44px;" title="Add to Wishlist" aria-label="Add to Wishlist">
                                <i class="far fa-heart"></i>
                            </a>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<footer class="store-footer">
    <div class="container">
        <div class="row g-4 justify-content-between">
            <div class="col-md-4">
                <a href="index.php" class="store-footer-brand d-inline-block mb-2">Haqabtire</a>
                <p class="mb-3" style="color: var(--luxe-muted); max-width: 340px;">
                    Timeless style, everyday quality, and effortless shopping tailored for modern taste.
                </p>
                <div class="d-flex gap-3">
                    <a href="#" aria-label="Facebook"><i class="fab fa-facebook-f"></i></a>
                    <a href="#" aria-label="Instagram"><i class="fab fa-instagram"></i></a>
                    <a href="#" aria-label="WhatsApp"><i class="fab fa-whatsapp"></i></a>
                    <a href="#" aria-label="TikTok"><i class="fab fa-tiktok"></i></a>
                </div>
            </div>

            <div class="col-6 col-md-2">
                <div class="text-uppercase small fw-bold mb-2" style="color: var(--gold); letter-spacing: 1px;">Quick Links</div>
                <div class="d-flex flex-column gap-2">
                    <a href="index.php">Home</a>
                    <a href="#products-section">Collections</a>
                    <a href="cart.php">Cart</a>
                    <a href="wishlist.php">Wishlist</a>
                    <a href="checkout.php">Checkout</a>
                    <a href="contact.php">Contact</a>
                </div>
            </div>

            <div class="col-6 col-md-3">
                <div class="text-uppercase small fw-bold mb-2" style="color: var(--gold); letter-spacing: 1px;">Contact Info</div>
                <div class="d-flex flex-column gap-2" style="color: var(--luxe-muted);">
                    <span><i class="fas fa-map-marker-alt me-2" style="color: var(--gold);"></i>Bosaso, Puntland, Somalia</span>
                    <span><i class="fas fa-phone me-2" style="color: var(--gold);"></i>+252 90 7XXXXXX</span>
                    <span><i class="fas fa-envelope me-2" style="color: var(--gold);"></i>info@haqabtire.com</span>
                </div>
            </div>

            <div class="col-md-3">
                <div class="text-uppercase small fw-bold mb-2" style="color: var(--gold); letter-spacing: 1px;">Working Hours</div>
                <div class="d-flex flex-column gap-1" style="color: var(--luxe-muted);">
                    <span>Sat – Thu: 8:00 AM – 9:00 PM</span>
                    <span>Friday: 2:00 PM – 9:00 PM</span>
                    <span class="mt-2 small" style="color: var(--gold);">Fast Local Delivery Available</span>
                </div>
            </div>
        </div>

        <div class="store-footer-bottom d-flex flex-wrap justify-content-between gap-2">
            <span>&copy; <?= date('Y') ?> Haqabtire Online Shop. All rights reserved.</span>
            <span>Elegant Shopping Experience</span>
        </div>
    </div>
</footer>

<!-- VIEW MODAL (-, +, ZOOM, COLOR, SIZE, BRAND, CART & CHECKOUT) -->
<div class="modal fade" id="productShowcaseModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-md modal-dialog-centered">
        <div class="modal-content border-0 rounded-4 overflow-hidden shadow">
            <div class="modal-header modal-navy-header py-3">
                <div>
                    <small class="d-block text-uppercase opacity-75" id="scCategory">Category</small>
                    <h5 class="modal-title fw-bold mb-0" id="scTitle">Product</h5>
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" action="index.php" id="scCartForm">
                <div class="modal-body p-3 p-md-4">
                    <div id="scMainStage" class="modal-stage-compact mb-3"></div>
                    <div id="scThumbsRow" class="d-flex flex-wrap gap-2 mb-2 justify-content-center"></div>

                    <div class="small fw-bold text-center mb-1" style="color: var(--navy);" id="scBrandText"></div>
                    <div class="small text-center mb-3" style="color: var(--gold-hover); font-weight: 700;" id="scSelectedSummary"></div>

                    <div class="mb-3" id="scColorBlock" style="display:none;">
                        <div class="small fw-bold mb-1">Color:</div>
                        <div class="d-flex flex-wrap gap-1" id="scColorChips"></div>
                    </div>

                    <div class="mb-3" id="scSizeBlock" style="display:none;">
                        <div class="small fw-bold mb-1">Size:</div>
                        <div class="d-flex flex-wrap gap-1" id="scSizeChips"></div>
                    </div>

                    <input type="hidden" name="product_id" id="scProductId" value="0">
                    <input type="hidden" name="qty" value="1">
                    <input type="hidden" name="type" id="scType" value="product">
                    <input type="hidden" name="banner_title" id="scBannerTitle" value="">
                    <input type="hidden" name="banner_price" id="scBannerPrice" value="0">
                    <input type="hidden" name="banner_image" id="scBannerImage" value="">
                    <input type="hidden" name="color" id="scSelectedColor" value="">
                    <input type="hidden" name="size" id="scSelectedSize" value="">

                    <div class="d-flex justify-content-between align-items-center gap-2 pt-3" style="border-top:1.5px solid var(--border-soft);">
                        <div class="fw-bold fs-4 price-gold" id="scPrice">$0.00</div>
                        <button type="submit" name="cart_and_checkout" class="btn btn-gold px-4 py-2 rounded-pill">
                            <i class="fas fa-shopping-bag me-1"></i> Cart &amp; Checkout
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- SIGN IN MODAL -->
<div class="modal fade" id="signInModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 rounded-4 overflow-hidden shadow">
            <div class="modal-header modal-navy-header">
                <h5 class="modal-title fw-bold"><i class="fas fa-sign-in-alt me-2 text-warning"></i>Sign In</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" action="index.php">
                <div class="modal-body p-4">
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Email Address *</label>
                        <input type="email" name="email" class="form-control rounded-pill px-3" required placeholder="name@example.com">
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Password *</label>
                        <input type="password" name="password" class="form-control rounded-pill px-3" required placeholder="Enter password">
                    </div>
                    <button type="submit" name="customer_signin" class="btn btn-gold w-100 py-2 rounded-pill">Sign In</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- SIGN UP MODAL -->
<div class="modal fade" id="signUpModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 rounded-4 overflow-hidden shadow">
            <div class="modal-header modal-navy-header">
                <h5 class="modal-title fw-bold"><i class="fas fa-user-plus me-2 text-warning"></i>Sign Up</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" action="index.php">
                <div class="modal-body p-4">
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Full Name *</label>
                        <input type="text" name="full_name" class="form-control rounded-pill px-3" required placeholder="Your full name">
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Email Address *</label>
                        <input type="email" name="email" class="form-control rounded-pill px-3" required placeholder="name@example.com">
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Phone Number</label>
                        <input type="text" name="phone" class="form-control rounded-pill px-3" placeholder="e.g. +252 90 7XXXXXX">
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Password *</label>
                        <input type="password" name="password" class="form-control rounded-pill px-3" required placeholder="Create a password">
                    </div>
                    <button type="submit" name="customer_signup" class="btn btn-gold w-100 py-2 rounded-pill">Create Account</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
let scData = null;
let scZoomLevel = 1;

function toggleTopSearch() {
    const pop = document.getElementById('luxeSearchPopover');
    if (!pop) return;
    pop.classList.toggle('open');
    if (pop.classList.contains('open')) {
        setTimeout(() => document.getElementById('luxeSearchInput')?.focus(), 50);
    }
}

function setBannerZoomLevel(idx, nextZoom) {
    const el = document.getElementById('bannerMediaEl_' + idx);
    if (!el || el.tagName !== 'IMG') return;

    const clamped = Math.min(2.5, Math.max(0.85, +nextZoom.toFixed(2)));
    el.setAttribute('data-zoom', clamped);
    el.style.transform = `scale(${clamped})`;
}

function adjustBannerZoom(idx, delta) {
    const el = document.getElementById('bannerMediaEl_' + idx);
    if (!el || el.tagName !== 'IMG') return;
    const cur = parseFloat(el.getAttribute('data-zoom') || '1');
    setBannerZoomLevel(idx, cur + delta);
}

function cycleBannerZoom(idx) {
    const el = document.getElementById('bannerMediaEl_' + idx);
    if (!el || el.tagName !== 'IMG') return;
    const cur = parseFloat(el.getAttribute('data-zoom') || '1');
    const next = cur >= 1.75 ? 1 : cur + 0.35;
    setBannerZoomLevel(idx, next);
}

function switchBannerMedia(idx, url, btnEl) {
    const el = document.getElementById('bannerMediaEl_' + idx);
    if (el && el.tagName === 'IMG') {
        el.src = url;
        el.setAttribute('data-zoom', '1');
        el.style.transform = 'scale(1)';
    }
    const bar = btnEl ? btnEl.parentElement : null;
    if (bar) {
        bar.querySelectorAll('.banner-thumb-mini').forEach(b => b.classList.remove('active'));
        if (btnEl) btnEl.classList.add('active');
    }
}

function updateScBrandAndSelection(extraBrand = '') {
    const cVal = (document.getElementById('scSelectedColor')?.value || '').trim();
    const sVal = (document.getElementById('scSelectedSize')?.value || '').trim();
    const bVal = (extraBrand || scData?.brand || 'Haqabtire').trim();

    const brandEl = document.getElementById('scBrandText');
    if (brandEl) {
        brandEl.textContent = 'Brand: ' + bVal;
    }

    const summaryEl = document.getElementById('scSelectedSummary');
    if (summaryEl) {
        const selParts = [];
        if (cVal) selParts.push('Color: ' + cVal);
        if (sVal) selParts.push('Size: ' + sVal);
        summaryEl.textContent = selParts.length ? ('Selected → ' + selParts.join(' | ')) : '';
    }
}

function selectVariantChip(kind, val, clickedBtn) {
    const cleanVal = String(val ?? '').trim();
    const chipsBox = (kind === 'color')
        ? document.getElementById('scColorChips')
        : document.getElementById('scSizeChips');

    if (chipsBox) {
        chipsBox.querySelectorAll('.variant-chip').forEach(btn => {
            btn.classList.remove('active');
            btn.style.backgroundColor = '#FFFFFF';
            btn.style.color = '#0B132B';
            btn.style.borderColor = '#0B132B';
        });
    }

    if (clickedBtn) {
        clickedBtn.classList.add('active');
        clickedBtn.style.backgroundColor = '#0B132B';
        clickedBtn.style.color = '#D4AF37';
        clickedBtn.style.borderColor = '#0B132B';
    }

    if (kind === 'color') {
        const inputEl = document.getElementById('scSelectedColor');
        if (inputEl) inputEl.value = cleanVal;
    } else if (kind === 'size') {
        const inputEl = document.getElementById('scSelectedSize');
        if (inputEl) inputEl.value = cleanVal;
    }

    updateScBrandAndSelection();

    const activeColor = (document.getElementById('scSelectedColor')?.value || '').trim().toLowerCase();
    const activeSize  = (document.getElementById('scSelectedSize')?.value || '').trim().toLowerCase();

    if (scData && scData.type !== 'banner' && Array.isArray(scData.media) && scData.media.length > 0) {
        let matchIdx = scData.media.findIndex(m => {
            if (!m || !m.url) return false;
            const mCol = String(m.color || '').trim().toLowerCase();
            const mSiz = String(m.size || '').trim().toLowerCase();
            return (activeColor && mCol === activeColor) && (activeSize && mSiz === activeSize);
        });

        if (matchIdx === -1) {
            const target = cleanVal.toLowerCase();
            matchIdx = scData.media.findIndex(m => {
                if (!m || !m.url) return false;
                if (kind === 'color') return String(m.color || '').trim().toLowerCase() === target;
                if (kind === 'size')  return String(m.size || '').trim().toLowerCase() === target;
                return false;
            });
        }

        if (matchIdx !== -1) {
            const thumbBtns = document.querySelectorAll('#scThumbsRow .gallery-thumb-btn');
            showScMedia(matchIdx, thumbBtns[matchIdx] || null);
            updateScBrandAndSelection();
            return;
        }
    }

    const stageImg = document.querySelector('#scMainStage img');
    if (stageImg) {
        stageImg.style.transform = 'scale(1.03)';
        setTimeout(() => {
            stageImg.style.transform = `scale(${scZoomLevel || 1})`;
        }, 140);
    }
}

function openProductShowcase(data) {
    scData = data || {};
    scZoomLevel = 1;

    document.getElementById('scProductId').value = scData.id || 0;
    document.getElementById('scCategory').textContent = scData.category || 'General';
    document.getElementById('scTitle').textContent = scData.name || '';
    document.getElementById('scPrice').textContent = '$' + (scData.price || '0.00');

    const isBanner = (scData.type === 'banner');
    document.getElementById('scType').value = isBanner ? 'banner' : 'product';
    document.getElementById('scBannerTitle').value = isBanner ? (scData.name || '') : '';
    document.getElementById('scBannerPrice').value = isBanner ? (scData.price || '0') : '0';
    document.getElementById('scBannerImage').value = isBanner ? (scData.image || '') : '';

    const colors = Array.isArray(scData.colors) ? scData.colors.map(x => String(x || '').trim()).filter(Boolean) : [];
    const sizes  = Array.isArray(scData.sizes)  ? scData.sizes.map(x => String(x || '').trim()).filter(Boolean)  : [];
    const media  = Array.isArray(scData.media)  ? scData.media.filter(m => m && m.url) : [];

    const colorBlock = document.getElementById('scColorBlock');
    const colorChips = document.getElementById('scColorChips');
    colorChips.innerHTML = '';

    if (colors.length > 0) {
        colorBlock.style.display = 'block';
        document.getElementById('scSelectedColor').value = colors[0];
        colors.forEach((c, idx) => {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'variant-chip' + (idx === 0 ? ' active' : '');
            btn.textContent = c;
            if (idx === 0) {
                btn.style.backgroundColor = '#0B132B';
                btn.style.color = '#D4AF37';
                btn.style.borderColor = '#0B132B';
            }
            btn.onclick = function () {
                selectVariantChip('color', c, this);
            };
            colorChips.appendChild(btn);
        });
    } else {
        colorBlock.style.display = 'none';
        document.getElementById('scSelectedColor').value = '';
    }

    const sizeBlock = document.getElementById('scSizeBlock');
    const sizeChips = document.getElementById('scSizeChips');
    sizeChips.innerHTML = '';

    if (sizes.length > 0) {
        sizeBlock.style.display = 'block';
        document.getElementById('scSelectedSize').value = sizes[0];
        sizes.forEach((s, idx) => {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'variant-chip' + (idx === 0 ? ' active' : '');
            btn.textContent = s;
            if (idx === 0) {
                btn.style.backgroundColor = '#0B132B';
                btn.style.color = '#D4AF37';
                btn.style.borderColor = '#0B132B';
            }
            btn.onclick = function () {
                selectVariantChip('size', s, this);
            };
            sizeChips.appendChild(btn);
        });
    } else {
        sizeBlock.style.display = 'none';
        document.getElementById('scSelectedSize').value = '';
    }

    const thumbsRow = document.getElementById('scThumbsRow');
    thumbsRow.innerHTML = '';
    if (media.length > 1) {
        media.forEach((m, idx) => {
            const tBtn = document.createElement('button');
            tBtn.type = 'button';
            tBtn.className = 'gallery-thumb-btn' + (idx === 0 ? ' active' : '');
            if (m.type === 'video') {
                tBtn.innerHTML = '<div class="w-100 h-100 d-flex align-items-center justify-content-center small"><i class="fas fa-play me-1"></i>Vid</div>';
            } else {
                tBtn.innerHTML = `<img src="${m.url}" alt="">`;
            }
            tBtn.onclick = function () {
                showScMedia(idx, this);
            };
            thumbsRow.appendChild(tBtn);
        });
    }

    if (media.length > 0) {
        showScMedia(0, thumbsRow.querySelector('.gallery-thumb-btn') || null);
    } else {
        document.getElementById('scMainStage').innerHTML = '<i class="fas fa-gem fs-1" style="color: var(--gold);"></i>';
        updateScBrandAndSelection(scData.brand || 'Haqabtire');
    }

    const modalEl = document.getElementById('productShowcaseModal');
    bootstrap.Modal.getOrCreateInstance(modalEl).show();
}
function applyModalZoom(delta) {
    const img = document.querySelector('#scMainStage img');
    const lbl = document.getElementById('scZoomPct');
    if (!img) return;
    scZoomLevel = Math.min(2.5, Math.max(0.45, +(scZoomLevel + delta).toFixed(2)));
    img.style.transform = `scale(${scZoomLevel})`;
    if (lbl) lbl.textContent = Math.round(scZoomLevel * 100) + '%';
}


function resetModalZoom() {
    scZoomLevel = 1;
    const img = document.querySelector('#scMainStage img');
    const lbl = document.getElementById('scZoomPct');
    if (img) img.style.transform = 'scale(1)';
    if (lbl) lbl.textContent = '100%';
}

function showScMedia(index, activeBtn) {
    if (!scData || !Array.isArray(scData.media) || !scData.media[index]) return;
    const item = scData.media[index];
    const stage = document.getElementById('scMainStage');
    scZoomLevel = 1;

    if (item.type === 'video') {
        stage.innerHTML = `<video src="${item.url}" controls autoplay playsinline></video>`;
    } else {
        stage.innerHTML = `
            <img src="${item.url}" alt="" style="transform:scale(1); transition: transform 0.2s ease;">
            <div class="zoom-toolbar">
                <button type="button" class="zoom-ctrl-btn" onclick="applyModalZoom(-0.25)" title="Zoom Out">-</button>
                <span class="zoom-level-label" id="scZoomPct">100%</span>
                <button type="button" class="zoom-ctrl-btn" onclick="applyModalZoom(0.25)" title="Zoom In">+</button>
                <button type="button" class="zoom-ctrl-btn" onclick="resetModalZoom()" title="Reset Zoom"><i class="fas fa-undo" style="font-size:0.7rem;"></i></button>
            </div>
        `;
    }

    updateScBrandAndSelection(item.brand || scData.brand || 'Haqabtire');

    document.querySelectorAll('#scThumbsRow .gallery-thumb-btn').forEach(b => b.classList.remove('active'));
    if (activeBtn) activeBtn.classList.add('active');
}

document.addEventListener('DOMContentLoaded', function () {
    const carouselEl = document.getElementById('storeBannerCarousel');
    if (!carouselEl) return;

    const carousel = bootstrap.Carousel.getOrCreateInstance(carouselEl, {
        interval: 4000,
        ride: 'carousel',
        pause: false
    });
    carousel.cycle();

    carouselEl.addEventListener('slide.bs.carousel', function (e) {
        const dots = carouselEl.querySelectorAll('.banner-dot-btn');
        dots.forEach((dot, idx) => {
            dot.classList.toggle('active', idx === e.to);
        });
    });
});
</script>
</body>
</html>
