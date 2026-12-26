<?php
session_start();
require_once __DIR__ . '/../config/db.php';


/** @var PDO $conn */

$page_msg   = '';
$page_error = '';

/**
 * Soo saar alaabta dalab kasta (order_items table ama fallback JSON/text)
 */
function getOrderItemsList(PDO $conn, array $orderRow): array {
    $orderId = intval($orderRow['id'] ?? 0);
    $items   = [];

    if ($orderId > 0) {
        try {
            $stmt = $conn->prepare("
                SELECT
                    oi.*,
                    p.name AS catalog_name,
                    p.price AS catalog_price
                FROM `order_items` oi
                LEFT JOIN `products` p ON oi.product_id = p.id
                WHERE oi.order_id = ?
                ORDER BY oi.id ASC
            ");
            $stmt->execute([$orderId]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

            foreach ($rows as $r) {
                $name  = trim((string)($r['product_name'] ?? $r['name'] ?? $r['catalog_name'] ?? 'Item'));
                $qty   = max(1, intval($r['qty'] ?? $r['quantity'] ?? 1));
                $price = floatval($r['price'] ?? $r['unit_price'] ?? $r['catalog_price'] ?? 0);
                $color = trim((string)($r['color'] ?? ''));
                $size  = trim((string)($r['size'] ?? ''));

                $items[] = [
                    'name'  => $name,
                    'qty'   => $qty,
                    'price' => $price,
                    'color' => $color,
                    'size'  => $size,
                ];
            }
        } catch (Exception $e) {
            // Haddii order_items uusan jirin, waxaa loo gudbayaa fallback-ga hoose
        }
    }

    if (empty($items)) {
        $rawItems = trim((string)($orderRow['items_json'] ?? $orderRow['items'] ?? $orderRow['order_items'] ?? ''));
        if ($rawItems !== '') {
            $decoded = json_decode($rawItems, true);
            if (is_array($decoded)) {
                foreach ($decoded as $d) {
                    if (is_array($d)) {
                        $items[] = [
                            'name'  => trim((string)($d['name'] ?? $d['product_name'] ?? 'Item')),
                            'qty'   => max(1, intval($d['qty'] ?? $d['quantity'] ?? 1)),
                            'price' => floatval($d['price'] ?? 0),
                            'color' => trim((string)($d['color'] ?? '')),
                            'size'  => trim((string)($d['size'] ?? '')),
                        ];
                    }
                }
            } else {
                $items[] = [
                    'name'  => $rawItems,
                    'qty'   => 1,
                    'price' => floatval($orderRow['total_amount'] ?? $orderRow['total'] ?? 0),
                    'color' => '',
                    'size'  => '',
                ];
            }
        }
    }

    return $items;
}

/**
 * Nadiifi lambarka taleefanka si uu ugu habboonaado wa.me
 */
function formatWhatsAppPhone(string $rawPhone): string {
    $digits = preg_replace('/\D+/', '', $rawPhone) ?? '';
    if ($digits === '') {
        return '';
    }
    if (str_starts_with($digits, '0')) {
        $digits = '252' . substr($digits, 1);
    } elseif (!str_starts_with($digits, '252') && strlen($digits) <= 9) {
        $digits = '252' . $digits;
    }
    return $digits;
}

/**
 * Dhis xiriirka WhatsApp-ka ee fariinta dalabka la helay & loo soo diray
 */
function buildOrderWhatsAppUrl(array $orderRow, array $items): string {
    $phone = formatWhatsAppPhone((string)($orderRow['phone'] ?? $orderRow['customer_phone'] ?? ''));
    if ($phone === '') {
        return '';
    }

    $orderId      = intval($orderRow['id'] ?? 0);
    $customerName = trim((string)($orderRow['customer_name'] ?? $orderRow['full_name'] ?? 'Macmiil'));
    $total        = floatval($orderRow['total_amount'] ?? $orderRow['total'] ?? 0);

    $lines = [];
    $lines[] = "Salaan {$customerName},";
    $lines[] = "Dalabkaaga (#{$orderId}) waa naga soo gaaray store-ka, waana loo soo diray si laguu gaarsiiyo.";

    if (!empty($items)) {
        $lines[] = "";
        $lines[] = "Alaabta la dalbaday:";
        foreach ($items as $it) {
            $variantParts = [];
            if ($it['color'] !== '') $variantParts[] = $it['color'];
            if ($it['size'] !== '')  $variantParts[] = $it['size'];
            $variantStr = !empty($variantParts) ? ' (' . implode(', ', $variantParts) . ')' : '';
            $lines[] = "• {$it['name']}{$variantStr} x{$it['qty']}";
        }
    }

    if ($total > 0) {
        $lines[] = "";
        $lines[] = "Wadarta guud: $" . number_format($total, 2);
    }

    $lines[] = "";
    $lines[] = "Mahadsanid — Haqabtire Online Shop.";

    return 'https://wa.me/' . $phone . '?text=' . rawurlencode(implode("\n", $lines));
}

// Cusboonaysii xaaladda dalabka haddii foomka la soo diro
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_order'])) {
    $orderId       = intval($_POST['order_id'] ?? 0);
    $status        = trim($_POST['status'] ?? 'Pending');
    $paymentStatus = trim($_POST['payment_status'] ?? 'Unpaid');

    if ($orderId > 0) {
        try {
            $stmt = $conn->prepare("UPDATE `orders` SET `status` = ?, `payment_status` = ? WHERE `id` = ?");
            $stmt->execute([$status, $paymentStatus, $orderId]);
            $page_msg = "Dalabka #{$orderId} waa la cusboonaysiiyay.";
        } catch (Exception $e) {
            try {
                $stmt = $conn->prepare("UPDATE `orders` SET `status` = ? WHERE `id` = ?");
                $stmt->execute([$status, $orderId]);
                $page_msg = "Xaaladda dalabka #{$orderId} waa la cusboonaysiiyay.";
            } catch (Exception $e2) {
                $page_error = "Waa la waayay in la cusboonaysiiyo dalabka: " . $e2->getMessage();
            }
        }
    }
}

// Soo aqri dalabaadka
$searchQ = trim($_GET['q'] ?? '');
$orders  = [];

try {
    if ($searchQ !== '') {
        $stmt = $conn->prepare("SELECT * FROM `orders` WHERE CAST(`id` AS CHAR) LIKE ? OR `customer_name` LIKE ? OR `phone` LIKE ? ORDER BY `id` DESC");
        $like = "%{$searchQ}%";
        $stmt->execute([$like, $like, $like]);
        $orders = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } else {
        $stmt = $conn->query("SELECT * FROM `orders` ORDER BY `id` DESC");
        $orders = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
} catch (Exception $e) {
    $page_error = "Cilad ayaa ka dhacday soo akhrinta dalabaadka: " . $e->getMessage();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Orders Management — Haqabtire</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root {
            --navy: #0B132B;
            --navy-soft: #1C2541;
            --gold: #D4AF37;
        }
        body {
            background-color: #F8FAFC;
            color: var(--navy);
            font-family: system-ui, -apple-system, sans-serif;
        }
        .topbar {
            background: linear-gradient(135deg, var(--navy) 0%, var(--navy-soft) 100%);
            color: #FFFFFF;
            padding: 16px 0;
            margin-bottom: 28px;
            border-bottom: 3px solid var(--gold);
        }
        .brand-title {
            color: var(--gold);
            font-weight: 700;
            letter-spacing: 0.06em;
            text-decoration: none;
            font-size: 1.35rem;
        }
        .card-shell {
            background: #FFFFFF;
            border-radius: 18px;
            box-shadow: 0 8px 24px rgba(11, 19, 43, 0.06);
            padding: 22px;
        }
        .btn-gold {
            background-color: var(--gold);
            color: var(--navy);
            font-weight: 700;
            border: none;
        }
        .btn-gold:hover {
            background-color: #B89325;
            color: var(--navy);
        }
        .items-link-btn {
            border: 1.5px solid var(--navy);
            color: var(--navy);
            background: #FFFFFF;
            font-weight: 600;
        }
        .items-link-btn:hover {
            background: var(--navy);
            color: var(--gold);
        }
    </style>
</head>
<body>

<header class="topbar">
    <div class="container d-flex flex-wrap justify-content-between align-items-center gap-3">
        <a href="index.php" class="brand-title"><i class="fas fa-gem me-2"></i>Haqabtire Orders</a>
        <div class="d-flex gap-2">
            <a href="index.php" class="btn btn-sm btn-outline-light rounded-pill px-3">Storefront</a>
            <a href="orders.php" class="btn btn-sm btn-gold rounded-pill px-3">Refresh Orders</a>
        </div>
    </div>
</header>

<div class="container pb-5">

    <?php if ($page_msg !== ''): ?>
        <div class="alert alert-success alert-dismissible fade show rounded-4" role="alert">
            <?= htmlspecialchars($page_msg) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <?php if ($page_error !== ''): ?>
        <div class="alert alert-danger alert-dismissible fade show rounded-4" role="alert">
            <?= htmlspecialchars($page_error) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <div class="card-shell mb-4">
        <form method="GET" action="orders.php" class="row g-2 align-items-center">
            <div class="col-md-9">
                <input type="text"
                       name="q"
                       value="<?= htmlspecialchars($searchQ) ?>"
                       class="form-control rounded-pill px-4"
                       placeholder="Raadi Order ID, magaca macmiilka, ama lambarka taleefanka...">
            </div>
            <div class="col-md-3 d-flex gap-2">
                <button type="submit" class="btn btn-gold rounded-pill flex-fill">
                    <i class="fas fa-search me-1"></i> Raadi
                </button>
                <?php if ($searchQ !== ''): ?>
                    <a href="orders.php" class="btn btn-outline-secondary rounded-pill px-3">Clear</a>
                <?php endif; ?>
            </div>
        </form>
    </div>

    <div class="card-shell">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h5 class="fw-bold mb-0">Dalabaadka Macmiisha (<?= count($orders) ?>)</h5>
        </div>

        <?php if (empty($orders)): ?>
            <div class="text-center py-5 text-muted">
                <i class="fas fa-box-open fs-2 mb-2 d-block"></i>
                Ma jiraan dalabaad la helay.
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>#ID</th>
                            <th>Macmiilka</th>
                            <th>Taleefanka</th>
                            <th>Wadarta</th>
                            <th>Alaabta</th>
                            <th>Xaaladda</th>
                            <th>WhatsApp</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($orders as $order): ?>
                            <?php
                                $oid          = intval($order['id'] ?? 0);
                                $custName     = trim((string)($order['customer_name'] ?? $order['full_name'] ?? 'Customer'));
                                $custPhone    = trim((string)($order['phone'] ?? $order['customer_phone'] ?? ''));
                                $custAddress  = trim((string)($order['address'] ?? $order['city'] ?? $order['location'] ?? ''));
                                $totalAmount  = floatval($order['total_amount'] ?? $order['total'] ?? 0);
                                $curStatus    = trim((string)($order['status'] ?? 'Pending'));
                                $curPayStatus = trim((string)($order['payment_status'] ?? 'Unpaid'));

                                $orderItems   = getOrderItemsList($conn, $order);
                                $waUrl        = buildOrderWhatsAppUrl($order, $orderItems);

                                $modalPayload = htmlspecialchars(json_encode([
                                    'order_id' => $oid,
                                    'customer' => $custName,
                                    'phone'    => $custPhone,
                                    'address'  => $custAddress,
                                    'total'    => number_format($totalAmount, 2),
                                    'items'    => $orderItems
                                ]), ENT_QUOTES, 'UTF-8');
                            ?>
                            <tr>
                                <td class="fw-bold">#<?= $oid ?></td>
                                <td>
                                    <div class="fw-bold"><?= htmlspecialchars($custName) ?></div>
                                    <?php if ($custAddress !== ''): ?>
                                        <small class="text-muted"><i class="fas fa-map-marker-alt me-1"></i><?= htmlspecialchars($custAddress) ?></small>
                                    <?php endif; ?>
                                </td>
                                <td><?= htmlspecialchars($custPhone !== '' ? $custPhone : '—') ?></td>
                                <td class="fw-bold">$<?= number_format($totalAmount, 2) ?></td>

                                <td>
                                    <button type="button"
                                            class="btn btn-sm items-link-btn rounded-pill px-3"
                                            onclick='openOrderItemsModal(<?= $modalPayload ?>)'>
                                        <i class="fas fa-list me-1"></i> Items (<?= count($orderItems) ?>)
                                    </button>
                                </td>

                                <td style="min-width: 225px;">
                                    <form method="POST" action="orders.php" class="d-flex gap-1 align-items-center">
                                        <input type="hidden" name="order_id" value="<?= $oid ?>">
                                        <select name="status" class="form-select form-select-sm">
                                            <?php foreach (['Pending', 'Confirmed', 'Shipped', 'Delivered', 'Cancelled'] as $st): ?>
                                                <option value="<?= $st ?>" <?= strcasecmp($curStatus, $st) === 0 ? 'selected' : '' ?>><?= $st ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                        <select name="payment_status" class="form-select form-select-sm">
                                            <?php foreach (['Unpaid', 'Paid'] as $ps): ?>
                                                <option value="<?= $ps ?>" <?= strcasecmp($curPayStatus, $ps) === 0 ? 'selected' : '' ?>><?= $ps ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                        <button type="submit" name="update_order" class="btn btn-sm btn-dark rounded-pill px-2" title="Save">
                                            <i class="fas fa-check"></i>
                                        </button>
                                    </form>
                                </td>

                                <td>
                                    <?php if ($waUrl !== ''): ?>
                                        <a href="<?= htmlspecialchars($waUrl) ?>"
                                           target="_blank"
                                           rel="noopener"
                                           class="btn btn-sm btn-success rounded-pill px-3">
                                            <i class="fab fa-whatsapp me-1"></i> WhatsApp
                                        </a>
                                    <?php else: ?>
                                        <span class="badge bg-secondary rounded-pill">No Phone</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- MODAL: ALAABTA UU MACMIILKU DALBADAY -->
<div class="modal fade" id="orderItemsModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-md modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow overflow-hidden">
            <div class="modal-header" style="background: var(--navy); color: #FFFFFF; border-bottom: 3px solid var(--gold);">
                <div>
                    <h5 class="modal-title fw-bold mb-0" id="orderItemsModalTitle">Order Items</h5>
                    <small class="text-light opacity-75" id="orderItemsCustomerMeta"></small>
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4" id="orderItemsModalBody"></div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
function escapeHtml(str) {
    return String(str ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');
}

function openOrderItemsModal(payload) {
    const data = payload || {};
    const orderId = data.order_id || '';
    const items = Array.isArray(data.items) ? data.items : [];

    document.getElementById('orderItemsModalTitle').textContent = 'Order #' + orderId + ' — Alaabta La Dalbaday';

    const metaParts = [];
    if (data.customer) metaParts.push(data.customer);
    if (data.phone)    metaParts.push(data.phone);
    if (data.address)  metaParts.push(data.address);
    document.getElementById('orderItemsCustomerMeta').textContent = metaParts.join(' • ');

    const body = document.getElementById('orderItemsModalBody');
    if (items.length === 0) {
        body.innerHTML = '<div class="text-center text-muted py-3">Alaab looma helin dalabkan.</div>';
    } else {
        let html = '<div class="list-group list-group-flush">';
        items.forEach(item => {
            const attrs = [];
            if (item.color) attrs.push('Color: ' + item.color);
            if (item.size)  attrs.push('Size: ' + item.size);
            const attrText = attrs.length ? attrs.join(' | ') : '';
            const priceText = Number(item.price) > 0 ? ' • $' + Number(item.price).toFixed(2) : '';

            html += `
                <div class="list-group-item d-flex justify-content-between align-items-center px-0 py-3">
                    <div>
                        <div class="fw-bold">${escapeHtml(item.name)}</div>
                        ${attrText ? `<small class="text-muted">${escapeHtml(attrText)}</small>` : ''}
                    </div>
                    <span class="badge rounded-pill px-3 py-2" style="background: var(--navy); color: var(--gold);">
                        Qty: ${Number(item.qty || 1)}${escapeHtml(priceText)}
                    </span>
                </div>
            `;
        });
        html += '</div>';

        if (Number(data.total) > 0) {
            html += `
                <div class="d-flex justify-content-between align-items-center pt-3 mt-2 border-top fw-bold fs-5">
                    <span>Wadarta Dalabka:</span>
                    <span>$${escapeHtml(data.total)}</span>
                </div>
            `;
        }

        body.innerHTML = html;
    }

    bootstrap.Modal.getOrCreateInstance(document.getElementById('orderItemsModal')).show();
}
</script>
</body>
</html>
