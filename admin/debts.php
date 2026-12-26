<?php
session_start();
require_once __DIR__ . '/../config/db.php';

if (!isset($_SESSION['admin_id'])) {
    header("Location: login.php");
    exit();
}

$success_msg = "";
$error_msg   = "";
$wa_link     = "";
$todayStr    = date('Y-m-d');

try {
    $conn->exec("
        CREATE TABLE IF NOT EXISTS `debt_installments` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `debt_id` INT NOT NULL,
            `installment_no` INT NOT NULL,
            `taken_date` DATE NOT NULL,
            `due_date` DATE NOT NULL,
            `base_amount` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            `penalty_rate` DECIMAL(5,2) NOT NULL DEFAULT 2.00,
            `penalty_amount` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            `penalty_applied` TINYINT(1) NOT NULL DEFAULT 0,
            `total_due` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            `paid_amount` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            `status` VARCHAR(30) NOT NULL DEFAULT 'Pending',
            `paid_at` DATETIME NULL,
            `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX (`debt_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
} catch (Exception $e) {}

$debtCols = [];
try {
    $debtCols = $conn->query("SHOW COLUMNS FROM `customer_debts`")->fetchAll(PDO::FETCH_COLUMN);
} catch (Exception $e) {
    $error_msg = "Table read error: " . $e->getMessage();
}

$hasDCol = function(string $col) use ($debtCols): bool {
    return in_array($col, $debtCols, true);
};

$orderCols = [];
try {
    $orderCols = $conn->query("SHOW COLUMNS FROM `orders`")->fetchAll(PDO::FETCH_COLUMN);
} catch (Exception $e) {}

$hasOCol = function(string $col) use ($orderCols): bool {
    return in_array($col, $orderCols, true);
};

$orderItemCols = [];
try {
    $orderItemCols = $conn->query("SHOW COLUMNS FROM `order_items`")->fetchAll(PDO::FETCH_COLUMN);
} catch (Exception $e) {}

$hasOICol = function(string $col) use ($orderItemCols): bool {
    return in_array($col, $orderItemCols, true);
};

function computeDebtStatus(float $debt, float $paid): string {
    if ($debt <= 0) return 'Paid';
    if ($paid >= $debt - 0.001) return 'Paid';
    if ($paid > 0.001) return 'Partial';
    return 'Unpaid';
}

function buildWhatsAppUrl(string $rawPhone, string $message): string {
    $digits = preg_replace('/\D+/', '', $rawPhone);
    if ($digits === '') {
        return '';
    }
    if (strlen($digits) === 10 && str_starts_with($digits, '0')) {
        $digits = '252' . substr($digits, 1);
    } elseif (strlen($digits) === 9 && !str_starts_with($digits, '252')) {
        $digits = '252' . $digits;
    }
    return 'https://wa.me/' . $digits . '?text=' . rawurlencode($message);
}

function buildPaidInFullWhatsAppMessage(string $cname, int $debtId, float $totalDebt, float $totalPaid, string $itemLabel = ''): string {
    return "Hello {$cname} (Haqabtire),\n"
         . "Congratulations! Your debt (#{$debtId}) has been PAID IN FULL.\n"
         . ($itemLabel !== '' && $itemLabel !== '—' ? "• Item: {$itemLabel}\n" : "")
         . "• Total Debt: $" . number_format($totalDebt, 2) . "\n"
         . "• Total Paid: $" . number_format($totalPaid, 2) . "\n"
         . "• Remaining Balance: $0.00\n"
         . "Thank you for completing your payment!";
}

function resolveDebtsIdImageUrl(?string $rawFile): string {
    $rawFile = trim((string)$rawFile);
    if ($rawFile === '') {
        return '';
    }
    if (preg_match('#^https?://#i', $rawFile)) {
        return htmlspecialchars($rawFile, ENT_QUOTES, 'UTF-8');
    }
    $clean = ltrim(str_replace('\\', '/', $rawFile), '/');
    if (strpos($clean, 'uploads/ids/') === 0) {
        $clean = substr($clean, strlen('uploads/ids/'));
    } elseif (strpos($clean, 'config/uploads/ids/') === 0) {
        $clean = substr($clean, strlen('config/uploads/ids/'));
    }
    $clean = basename($clean);
    if ($clean === '') {
        return '';
    }
    if (file_exists(__DIR__ . '/../uploads/ids/' . $clean)) {
        return '../uploads/ids/' . rawurlencode($clean);
    }
    if (file_exists(__DIR__ . '/../config/uploads/ids/' . $clean)) {
        return '../config/uploads/ids/' . rawurlencode($clean);
    }
    return '../uploads/ids/' . rawurlencode($clean);
}

function extractSizeColorBrand(string $sourceText, array $fallback = []): array {
    $size  = trim((string)($fallback['size'] ?? ''));
    $color = trim((string)($fallback['color'] ?? ''));
    $brand = trim((string)($fallback['brand'] ?? ''));

    if ($size === '' && preg_match('/\bsize\s*[:=-]\s*([^|,\n;]+)/i', $sourceText, $m)) {
        $size = trim($m[1]);
    }
    if ($color === '' && preg_match('/\bcolou?r\s*[:=-]\s*([^|,\n;]+)/i', $sourceText, $m)) {
        $color = trim($m[1]);
    }
    if ($brand === '' && preg_match('/\bbrand\s*[:=-]\s*([^|,\n;]+)/i', $sourceText, $m)) {
        $brand = trim($m[1]);
    }

    return [
        'size'  => $size !== '' ? $size : '—',
        'color' => $color !== '' ? $color : '—',
        'brand' => $brand !== '' ? $brand : '—',
    ];
}

function computeNthFifthOfMonth(string $takenDate, int $installmentIndex): string {
    $ts    = strtotime($takenDate ?: date('Y-m-d'));
    $year  = (int) date('Y', $ts);
    $month = (int) date('n', $ts);
    $day   = (int) date('j', $ts);

    $monthOffset = ($day >= 5) ? $installmentIndex : ($installmentIndex - 1);
    $targetTs    = mktime(0, 0, 0, $month + $monthOffset, 5, $year);
    return date('Y-m-d', $targetTs);
}

function daysUntilDate(string $targetDate, string $todayDate): ?int {
    if ($targetDate === '' || !strtotime($targetDate)) {
        return null;
    }
    $t1 = strtotime($todayDate . ' 00:00:00');
    $t2 = strtotime($targetDate . ' 00:00:00');
    return (int) floor(($t2 - $t1) / 86400);
}

function generateInstallmentsForDebt(PDO $conn, int $debtId, float $totalDebt, string $takenDate, int $parts = 4, float $penaltyRate = 2.00): void {
    $parts = max(1, $parts);
    $basePerPart = round($totalDebt / $parts, 2);
    $accumulated = 0.0;

    $ins = $conn->prepare("
        INSERT INTO `debt_installments`
            (`debt_id`, `installment_no`, `taken_date`, `due_date`, `base_amount`, `penalty_rate`, `penalty_amount`, `penalty_applied`, `total_due`, `paid_amount`, `status`)
        VALUES (?, ?, ?, ?, ?, ?, 0.00, 0, ?, 0.00, 'Pending')
    ");

    for ($i = 1; $i <= $parts; $i++) {
        $amt = ($i === $parts) ? round($totalDebt - $accumulated, 2) : $basePerPart;
        $accumulated += $amt;
        $dueDate = computeNthFifthOfMonth($takenDate, $i);
        $ins->execute([$debtId, $i, $takenDate, $dueDate, $amt, $penaltyRate, $amt]);
    }
}

try {
    $overdueRows = $conn->prepare("
        SELECT * FROM `debt_installments`
        WHERE `due_date` < ?
          AND `penalty_applied` = 0
          AND (`total_due` - `paid_amount`) > 0.001
    ");
    $overdueRows->execute([$todayStr]);
    $toPenalize = $overdueRows->fetchAll(PDO::FETCH_ASSOC);

    foreach ($toPenalize as $inst) {
        $instId    = (int) $inst['id'];
        $debtId    = (int) $inst['debt_id'];
        $baseAmt   = (float) $inst['base_amount'];
        $rate      = (float) $inst['penalty_rate'];
        $penAmt    = round($baseAmt * ($rate / 100), 2);
        $newTotDue = round($baseAmt + $penAmt, 2);

        $conn->prepare("
            UPDATE `debt_installments`
            SET `penalty_amount` = ?,
                `penalty_applied` = 1,
                `total_due` = ?,
                `status` = 'Overdue +2%'
            WHERE `id` = ?
        ")->execute([$penAmt, $newTotDue, $instId]);

        if ($hasDCol('amount_debt')) {
            $conn->prepare("UPDATE `customer_debts` SET `amount_debt` = `amount_debt` + ? WHERE `id` = ?")
                 ->execute([$penAmt, $debtId]);
        }
    }
} catch (Exception $e) {}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_debt'])) {
    $custName   = trim($_POST['customer_name'] ?? '');
    $phone      = trim($_POST['phone'] ?? '');
    $country    = trim($_POST['country'] ?? 'Somalia');
    $city       = trim($_POST['city'] ?? '');
    $address    = trim($_POST['address'] ?? '');
    $nationalId = trim($_POST['national_id'] ?? '');
    $itemName   = trim($_POST['borrowed_item'] ?? '');
    $itemSize   = trim($_POST['item_size'] ?? '');
    $itemColor  = trim($_POST['item_color'] ?? '');
    $itemBrand  = trim($_POST['item_brand'] ?? '');
    $amountDebt = floatval($_POST['amount_debt'] ?? 0);
    $partsCount = max(1, intval($_POST['installment_parts'] ?? 4));
    $debtDate   = trim($_POST['debt_date'] ?? date('Y-m-d'));
    $appStatus  = trim($_POST['approval_status'] ?? 'Approved');
    $notes      = trim($_POST['notes'] ?? '');

    $metaParts = [];
    if ($itemName !== '')  $metaParts[] = "Item: " . $itemName;
    if ($itemSize !== '')  $metaParts[] = "Size: " . $itemSize;
    if ($itemColor !== '') $metaParts[] = "Color: " . $itemColor;
    if ($itemBrand !== '') $metaParts[] = "Brand: " . $itemBrand;
    if ($notes !== '')     $metaParts[] = $notes;
    $combinedNotes = implode(" | ", $metaParts);

    if ($custName === '' || $amountDebt <= 0) {
        $error_msg = "Please enter customer name and a valid debt amount.";
    } else {
        try {
            $cols = [];
            $vals = [];
            if ($hasDCol('customer_name'))   { $cols[] = '`customer_name`';   $vals[] = $custName; }
            if ($hasDCol('phone'))           { $cols[] = '`phone`';           $vals[] = $phone !== '' ? $phone : null; }
            if ($hasDCol('country'))         { $cols[] = '`country`';         $vals[] = $country !== '' ? $country : 'Somalia'; }
            if ($hasDCol('city'))            { $cols[] = '`city`';            $vals[] = $city !== '' ? $city : null; }
            if ($hasDCol('address'))         { $cols[] = '`address`';         $vals[] = $address !== '' ? $address : null; }
            if ($hasDCol('national_id'))     { $cols[] = '`national_id`';     $vals[] = $nationalId !== '' ? $nationalId : null; }
            if ($hasDCol('amount_debt'))     { $cols[] = '`amount_debt`';     $vals[] = $amountDebt; }
            if ($hasDCol('paid_amount'))     { $cols[] = '`paid_amount`';     $vals[] = 0.00; }
            if ($hasDCol('status'))          { $cols[] = '`status`';          $vals[] = 'Unpaid'; }
            if ($hasDCol('approval_status')) { $cols[] = '`approval_status`'; $vals[] = in_array($appStatus, ['Pending', 'Approved', 'Rejected'], true) ? $appStatus : 'Approved'; }
            if ($hasDCol('debt_date'))       { $cols[] = '`debt_date`';       $vals[] = $debtDate; }
            if ($hasDCol('due_date'))        { $cols[] = '`due_date`';        $vals[] = computeNthFifthOfMonth($debtDate, $partsCount); }
            if ($hasDCol('notes'))           { $cols[] = '`notes`';           $vals[] = $combinedNotes !== '' ? $combinedNotes : null; }

            $ph = implode(', ', array_fill(0, count($cols), '?'));
            $stmt = $conn->prepare("INSERT INTO `customer_debts` (" . implode(', ', $cols) . ") VALUES ($ph)");
            $stmt->execute($vals);
            $newDebtId = (int) $conn->lastInsertId();

            generateInstallmentsForDebt($conn, $newDebtId, $amountDebt, $debtDate, $partsCount, 2.00);

            $firstDue = computeNthFifthOfMonth($debtDate, 1);
            $perPart  = round($amountDebt / $partsCount, 2);
            $waMsg = "Hello {$custName} (Haqabtire),\n"
                   . "Your credit/debt (#{$newDebtId}) has been recorded:\n"
                   . ($itemName !== '' ? "• Item: {$itemName}\n" : "")
                   . "• Total Debt: $" . number_format($amountDebt, 2) . "\n"
                   . "• Installments: {$partsCount} parts (due on the 5th of each month)\n"
                   . "• Amount per part: $" . number_format($perPart, 2) . "\n"
                   . "• First due date: {$firstDue}\n"
                   . "• Note: A 2% penalty applies if unpaid past the 5th.";
            $wa_link = buildWhatsAppUrl($phone, $waMsg);

            $success_msg = "Debt #{$newDebtId} saved with {$partsCount} installments (5th of each month).";
        } catch (Exception $e) {
            $error_msg = "Error: " . $e->getMessage();
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_approval'])) {
    $debtId     = intval($_POST['debt_id'] ?? 0);
    $appStatus  = trim($_POST['approval_status'] ?? 'Pending');
    $allowedApp = ['Pending', 'Approved', 'Rejected'];

    if ($debtId > 0 && in_array($appStatus, $allowedApp, true)) {
        try {
            $sel = $conn->prepare("SELECT * FROM `customer_debts` WHERE `id` = ? LIMIT 1");
            $sel->execute([$debtId]);
            $row = $sel->fetch(PDO::FETCH_ASSOC);

            if ($row) {
                if ($hasDCol('approval_status')) {
                    $conn->prepare("UPDATE `customer_debts` SET `approval_status` = ? WHERE `id` = ?")
                         ->execute([$appStatus, $debtId]);
                }

                $linkedOrderId = intval($row['order_id'] ?? 0);
                if ($linkedOrderId > 0 && $hasOCol('status')) {
                    $newOrderStatus = ($appStatus === 'Approved') ? 'Confirmed' : (($appStatus === 'Rejected') ? 'Cancelled' : null);
                    if ($newOrderStatus !== null) {
                        $conn->prepare("UPDATE `orders` SET `status` = ? WHERE `id` = ?")
                             ->execute([$newOrderStatus, $linkedOrderId]);
                    }
                }

                $success_msg = "Debt #{$debtId} approval updated to {$appStatus}.";
            }
        } catch (Exception $e) {
            $error_msg = "Approval update failed: " . $e->getMessage();
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['record_debt_payment'])) {
    $debtId = intval($_POST['debt_id'] ?? 0);
    $payAmt = floatval($_POST['payment_amount'] ?? 0);

    if ($debtId > 0 && $payAmt > 0) {
        try {
            $sel = $conn->prepare("SELECT * FROM `customer_debts` WHERE `id` = ? LIMIT 1");
            $sel->execute([$debtId]);
            $row = $sel->fetch(PDO::FETCH_ASSOC);

            if ($row) {
                $totalDebt = floatval($row['amount_debt'] ?? 0);
                $curPaid   = floatval($row['paid_amount'] ?? 0);
                $remBefore = max(0.0, round($totalDebt - $curPaid, 2));
                $actualPay = min($payAmt, $remBefore);

                if ($actualPay <= 0) {
                    $error_msg = "No remaining balance on this debt.";
                } else {
                    $newDebtPaid = round($curPaid + $actualPay, 2);
                    $newDebtBal  = max(0.0, round($totalDebt - $newDebtPaid, 2));
                    $newStatus   = computeDebtStatus($totalDebt, $newDebtPaid);

                    $sets = ["`paid_amount` = ?", "`status` = ?"];
                    $vals = [$newDebtPaid, $newStatus];
                    if ($hasDCol('last_payment_at')) {
                        $sets[] = "`last_payment_at` = NOW()";
                    }
                    $vals[] = $debtId;
                    $conn->prepare("UPDATE `customer_debts` SET " . implode(", ", $sets) . " WHERE `id` = ?")->execute($vals);

                    $instStmt = $conn->prepare("
                        SELECT * FROM `debt_installments`
                        WHERE `debt_id` = ? AND (`total_due` - `paid_amount`) > 0.001
                        ORDER BY `installment_no` ASC
                    ");
                    $instStmt->execute([$debtId]);
                    $openInsts = $instStmt->fetchAll(PDO::FETCH_ASSOC);

                    $leftToAllocate = $actualPay;
                    foreach ($openInsts as $oi) {
                        if ($leftToAllocate <= 0.001) break;
                        $oiNeed = round((float)$oi['total_due'] - (float)$oi['paid_amount'], 2);
                        $take   = min($leftToAllocate, $oiNeed);
                        $oiPaid = round((float)$oi['paid_amount'] + $take, 2);
                        $oiRem  = max(0.0, round((float)$oi['total_due'] - $oiPaid, 2));
                        $oiSt   = ($oiRem <= 0.001) ? 'Paid' : (((int)$oi['penalty_applied'] === 1) ? 'Overdue +2%' : 'Partial');

                        $conn->prepare("UPDATE `debt_installments` SET `paid_amount` = ?, `status` = ?, `paid_at` = NOW() WHERE `id` = ?")
                             ->execute([$oiPaid, $oiSt, (int)$oi['id']]);
                        $leftToAllocate = round($leftToAllocate - $take, 2);
                    }

                    $cname  = trim((string)($row['customer_name'] ?? 'Customer'));
                    $cphone = trim((string)($row['phone'] ?? ''));

                    if ($newDebtBal <= 0.001) {
                        $waMsg = buildPaidInFullWhatsAppMessage($cname, $debtId, $totalDebt, $newDebtPaid);
                        $wa_link = buildWhatsAppUrl($cphone, $waMsg);
                        $success_msg = "Debt #{$debtId} is now PAID IN FULL ($0.00 remaining). Ready to send WhatsApp confirmation.";
                    } else {
                        $waMsg = "Hello {$cname} (Haqabtire),\n"
                               . "Payment receipt for Debt (#{$debtId}):\n"
                               . "• Paid Today: $" . number_format($actualPay, 2) . "\n"
                               . "• Total Debt: $" . number_format($totalDebt, 2) . "\n"
                               . "• Total Paid: $" . number_format($newDebtPaid, 2) . "\n"
                               . "• Remaining Balance: $" . number_format($newDebtBal, 2) . "\n"
                               . "Thank you.";
                        $wa_link = buildWhatsAppUrl($cphone, $waMsg);
                        $success_msg = "Paid $" . number_format($actualPay, 2)
                                     . " | Total Paid: $" . number_format($newDebtPaid, 2)
                                     . " | Remaining: $" . number_format($newDebtBal, 2) . ".";
                    }
                }
            }
        } catch (Exception $e) {
            $error_msg = "Payment failed: " . $e->getMessage();
        }
    }
}

$debtsList = [];
try {
    $debtsList = $conn->query("SELECT * FROM `customer_debts` ORDER BY `id` DESC")->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {}

$orderSummaryById = [];
$orderItemsById   = [];
$orderSpecById    = [];
try {
    if ($hasOCol('items_summary')) {
        foreach ($conn->query("SELECT `id`, `items_summary` FROM `orders`")->fetchAll(PDO::FETCH_ASSOC) as $oRow) {
            $orderSummaryById[(int)$oRow['id']] = trim((string)($oRow['items_summary'] ?? ''));
        }
    }
} catch (Exception $e) {}

try {
    $oiSelect = ['`order_id`', '`item_name`', '`quantity`'];
    if ($hasOICol('size'))  $oiSelect[] = '`size`';
    if ($hasOICol('color')) $oiSelect[] = '`color`';
    if ($hasOICol('brand')) $oiSelect[] = '`brand`';

    foreach ($conn->query("SELECT " . implode(', ', $oiSelect) . " FROM `order_items`")->fetchAll(PDO::FETCH_ASSOC) as $oiRow) {
        $oid = (int)($oiRow['order_id'] ?? 0);
        $label = trim((string)($oiRow['item_name'] ?? 'Item')) . ' (x' . (int)($oiRow['quantity'] ?? 1) . ')';
        $orderItemsById[$oid][] = $label;
        if (!isset($orderSpecById[$oid])) {
            $orderSpecById[$oid] = [
                'size'  => trim((string)($oiRow['size'] ?? '')),
                'color' => trim((string)($oiRow['color'] ?? '')),
                'brand' => trim((string)($oiRow['brand'] ?? '')),
            ];
        }
    }
} catch (Exception $e) {}

$instByDebt = [];
try {
    $allInsts = $conn->query("SELECT * FROM `debt_installments` ORDER BY `debt_id` ASC, `installment_no` ASC")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($allInsts as $ins) {
        $instByDebt[(int)$ins['debt_id']][] = $ins;
    }
} catch (Exception $e) {}

$dueWarnings = [];
$calendarEvents = [];
$preparedRows = [];

foreach ($debtsList as $d) {
    $did        = (int) $d['id'];
    $ordId      = (int) ($d['order_id'] ?? 0);
    $cname      = trim((string)($d['customer_name'] ?? 'Customer'));
    $cphone     = trim((string)($d['phone'] ?? ''));
    $addrStr    = implode(', ', array_filter([
        trim((string)($d['address'] ?? '')),
        trim((string)($d['city'] ?? '')),
        trim((string)($d['country'] ?? ''))
    ]));
    $natId      = trim((string)($d['national_id'] ?? ''));
    $idImgUrl   = resolveDebtsIdImageUrl($d['id_image'] ?? '');
    $takenDt    = trim((string)($d['debt_date'] ?? date('Y-m-d')));
    $amtDebt    = (float) ($d['amount_debt'] ?? 0);
    $paidAmt    = (float) ($d['paid_amount'] ?? 0);
    $balance    = max(0.0, round($amtDebt - $paidAmt, 2));
    $payStatus  = trim((string)($d['status'] ?? computeDebtStatus($amtDebt, $paidAmt)));
    $appStatus  = trim((string)($d['approval_status'] ?? 'Pending'));
    $notesTxt   = trim((string)($d['notes'] ?? ''));

    $borrowedItem = '';
    if ($ordId > 0 && !empty($orderItemsById[$ordId])) {
        $borrowedItem = implode(', ', $orderItemsById[$ordId]);
    } elseif ($ordId > 0 && !empty($orderSummaryById[$ordId])) {
        $borrowedItem = $orderSummaryById[$ordId];
    } elseif ($notesTxt !== '') {
        if (preg_match('/Item:\s*([^|]+)/i', $notesTxt, $mItem)) {
            $borrowedItem = trim($mItem[1]);
        } else {
            $borrowedItem = $notesTxt;
        }
    }
    if ($borrowedItem === '') {
        $borrowedItem = $ordId > 0 ? ('Order #' . $ordId) : '—';
    }

    $specSource = $notesTxt . ' | ' . ($orderSummaryById[$ordId] ?? '') . ' | ' . $borrowedItem;
    $specData   = extractSizeColorBrand($specSource, $orderSpecById[$ordId] ?? []);

    $dInsts = $instByDebt[$did] ?? [];
    if (empty($dInsts) && $amtDebt > 0) {
        $basePart = round($amtDebt / 4, 2);
        for ($i = 1; $i <= 4; $i++) {
            $dDue = computeNthFifthOfMonth($takenDt, $i);
            $dInsts[] = [
                'installment_no' => $i,
                'taken_date'     => $takenDt,
                'due_date'       => $dDue,
                'base_amount'    => $basePart,
                'penalty_amount' => 0.00,
                'total_due'      => $basePart,
                'paid_amount'    => 0.00,
                'status'         => 'Pending'
            ];
        }
    }

    $nextDueAmt    = $balance;
    $nextDueDate   = trim((string)($d['due_date'] ?? ''));
    $nextPartLabel = 'Next Installment';
    $totalPenalty  = 0.0;
    $hasExpired    = false;

    foreach ($dInsts as $oi) {
        $totalPenalty += (float)($oi['penalty_amount'] ?? 0);
        $oiRem = max(0.0, round((float)$oi['total_due'] - (float)$oi['paid_amount'], 2));
        if ($oiRem > 0.001 && !empty($oi['due_date'])) {
            $evOverdue = ($oi['due_date'] < $todayStr);
            $calendarEvents[] = [
                'title' => '#' . $did . ' ' . $cname . ' ($' . number_format($oiRem, 2) . ')',
                'start' => $oi['due_date'],
                'color' => $evOverdue ? '#DC3545' : '#0B132B',
                'extendedProps' => [
                    'debt_id' => $did,
                    'customer_name' => $cname,
                    'due_date' => $oi['due_date'],
                    'amount' => number_format($oiRem, 2),
                    'is_overdue' => $evOverdue
                ]
            ];
        }
    }

    foreach ($dInsts as $oi) {
        $oiRem = max(0.0, round((float)$oi['total_due'] - (float)$oi['paid_amount'], 2));
        if ($oiRem > 0.001) {
            $nextDueAmt    = $oiRem;
            $nextDueDate   = (string)$oi['due_date'];
            $nextPartLabel = 'Part #' . (int)$oi['installment_no'];
            if ($nextDueDate !== '' && $nextDueDate < $todayStr) {
                $hasExpired = true;
            }
            break;
        }
    }

    $daysLeft = ($balance > 0.001 && $nextDueDate !== '') ? daysUntilDate($nextDueDate, $todayStr) : null;
    $warningMsg = '';
    $warningType = 'warning';
    if ($daysLeft !== null) {
        if ($daysLeft < 0) {
            $warningMsg = "Debt #{$did} ({$cname}) due on {$nextDueDate} is OVERDUE by " . abs($daysLeft) . " day(s) (+2% penalty). Amount due: $" . number_format($nextDueAmt, 2) . ".";
            $warningType = 'danger';
        } elseif ($daysLeft === 0) {
            $warningMsg = "Debt #{$did} ({$cname}) is DUE TODAY ({$nextDueDate})! Amount due: $" . number_format($nextDueAmt, 2) . ".";
            $warningType = 'danger';
        } elseif ($daysLeft <= 5) {
            $warningMsg = "Debt #{$did} ({$cname}) due date ({$nextDueDate}) is approaching in {$daysLeft} day(s)! Amount due: $" . number_format($nextDueAmt, 2) . ".";
            $warningType = 'warning';
        }
    }

    if ($balance <= 0.001) {
        $waText = buildPaidInFullWhatsAppMessage($cname, $did, $amtDebt, $paidAmt, $borrowedItem);
    } else {
        $waText = "Hello {$cname} (Haqabtire),\n"
                . "Debt Summary (#{$did}):\n"
                . ($borrowedItem !== '—' ? "• Item: {$borrowedItem}\n" : "")
                . "• Total Debt: $" . number_format($amtDebt, 2) . "\n"
                . "• Total Paid: $" . number_format($paidAmt, 2) . "\n"
                . "• Remaining Balance: $" . number_format($balance, 2)
                . ($nextDueDate !== '' ? "\n• Next Due ({$nextPartLabel}): $" . number_format($nextDueAmt, 2) . " on {$nextDueDate}" : "")
                . ($totalPenalty > 0 ? "\n• 2% Late Penalty: +$" . number_format($totalPenalty, 2) : "");
    }
    $waUrl = buildWhatsAppUrl($cphone, $waText);

    $specPayload = json_encode([
        'size'  => $specData['size'],
        'color' => $specData['color'],
        'brand' => $specData['brand']
    ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);

    $payload = json_encode([
        'id'              => $did,
        'customer_name'   => $cname,
        'phone'           => $cphone !== '' ? $cphone : '—',
        'address'         => $addrStr !== '' ? $addrStr : '—',
        'national_id'     => $natId !== '' ? $natId : '—',
        'id_image_url'    => $idImgUrl,
        'borrowed_item'   => $borrowedItem,
        'size'            => $specData['size'],
        'color'           => $specData['color'],
        'brand'           => $specData['brand'],
        'taken_date'      => $takenDt,
        'next_due_date'   => $nextDueDate !== '' ? $nextDueDate : '—',
        'next_part_label' => $nextPartLabel,
        'next_due_amount' => number_format($nextDueAmt, 2, '.', ''),
        'amount_debt'     => number_format($amtDebt, 2),
        'paid_amount'     => number_format($paidAmt, 2),
        'balance'         => number_format($balance, 2),
        'balance_raw'     => number_format($balance, 2, '.', ''),
        'penalty_total'   => number_format($totalPenalty, 2),
        'status'          => $payStatus,
        'approval_status' => $appStatus,
        'is_expired'      => $hasExpired,
        'days_left'       => $daysLeft,
        'wa_url'          => $waUrl,
        'notes'           => $notesTxt !== '' ? $notesTxt : '—',
        'installments'    => $dInsts
    ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);

    if ($warningMsg !== '') {
        $dueWarnings[] = [
            'type' => $warningType,
            'text' => $warningMsg,
            'payload' => $payload
        ];
    }

    $preparedRows[] = [
        'did' => $did,
        'cname' => $cname,
        'cphone' => $cphone,
        'borrowedItem' => $borrowedItem,
        'addrStr' => $addrStr,
        'takenDt' => $takenDt,
        'nextDueDate' => $nextDueDate,
        'daysLeft' => $daysLeft,
        'hasExpired' => $hasExpired,
        'amtDebt' => $amtDebt,
        'paidAmt' => $paidAmt,
        'balance' => $balance,
        'appStatus' => $appStatus,
        'payStatus' => $payStatus,
        'specPayload' => $specPayload,
        'payload' => $payload
    ];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Debts & Online Credit — Haqabtire</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://cdn.jsdelivr.net/npm/fullcalendar@6.1.15/index.global.min.css" rel="stylesheet">
    <style>
        :root {
            --navy-dark: #0B132B;
            --navy-mid: #162447;
            --gold-main: #D4AF37;
            --gold-hover: #C29B22;
            --soft-bg: #F4F6FA;
        }
        body { background-color: var(--soft-bg); color: var(--navy-dark); font-family: 'Segoe UI', sans-serif; }
        .card-navy-gold { background: #FFFFFF; border: 1px solid #E2E8F0; border-radius: 16px; border-top: 4px solid var(--gold-main); box-shadow: 0 8px 20px rgba(11, 19, 43, 0.04); }
        .btn-gold { background-color: var(--gold-main); color: var(--navy-dark); font-weight: 700; border: none; }
        .btn-gold:hover { background-color: var(--gold-hover); color: var(--navy-dark); }
        .debt-row { cursor: pointer; transition: background-color 0.15s ease; }
        .debt-row:hover { background-color: #FFFDF5 !important; }
        .spec-trigger { cursor: pointer; text-decoration: underline; text-underline-offset: 2px; }
        #debtCalendar { min-height: 430px; }
    </style>
</head>
<body class="p-4">

<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <div>
            <h3 class="fw-bold m-0">Debts & Online Credit</h3>
            <small class="text-muted">Click the calendar icon for due dates & warnings, or click any borrower row</small>
        </div>
        <div class="d-flex align-items-center gap-2">
            <button type="button" class="btn btn-outline-dark rounded-pill px-3 position-relative" data-bs-toggle="modal" data-bs-target="#calendarModal" title="Open Due Dates Calendar">
                <i class="fas fa-calendar-alt me-1"></i>Calendar
                <?php if (!empty($dueWarnings)): ?>
                    <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger">
                        <?= count($dueWarnings) ?>
                    </span>
                <?php endif; ?>
            </button>
            <button type="button" class="btn btn-gold rounded-pill px-4" data-bs-toggle="modal" data-bs-target="#addDebtModal">
                <i class="fas fa-plus me-1"></i>Add Debt
            </button>
        </div>
    </div>

    <?php if ($success_msg !== ''): ?>
        <div class="alert alert-success rounded-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
            <span><?= htmlspecialchars($success_msg) ?></span>
            <?php if ($wa_link !== ''): ?>
                <a href="<?= htmlspecialchars($wa_link) ?>" target="_blank" class="btn btn-sm btn-success fw-bold">
                    <i class="fab fa-whatsapp me-1"></i>Send WhatsApp
                </a>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <?php if ($error_msg !== ''): ?>
        <div class="alert alert-danger rounded-3"><?= htmlspecialchars($error_msg) ?></div>
    <?php endif; ?>

    <div class="card-navy-gold p-4">
        <h5 class="fw-bold mb-3">Debtors List (<?= count($preparedRows) ?>)</h5>
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>#ID</th>
                        <th>Borrower</th>
                        <th>Borrowed Item</th>
                        <th>Taken / 5th Due / Warning</th>
                        <th>Debt / Paid / Balance</th>
                        <th>Approval</th>
                        <th>Payment</th>
                        <th class="text-end">Details</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($preparedRows as $r): ?>
                    <?php
                        $appBadge = ($r['appStatus'] === 'Approved') ? 'bg-success' : (($r['appStatus'] === 'Rejected') ? 'bg-danger' : 'bg-warning text-dark');
                        $payBadge = ($r['payStatus'] === 'Paid') ? 'bg-success' : (($r['payStatus'] === 'Partial') ? 'bg-info text-dark' : 'bg-danger');
                    ?>
                    <tr class="debt-row <?= $r['hasExpired'] ? 'table-danger' : '' ?>" onclick='openDebtDetailModal(<?= $r['payload'] ?>)'>
                        <td class="fw-bold">#<?= $r['did'] ?></td>
                        <td>
                            <div class="fw-bold"><?= htmlspecialchars($r['cname']) ?></div>
                            <small class="text-muted"><?= htmlspecialchars($r['cphone'] !== '' ? $r['cphone'] : '—') ?></small>
                        </td>
                        <td class="small">
                            <div class="fw-semibold"><?= htmlspecialchars($r['borrowedItem']) ?></div>
                            <span class="badge bg-light text-dark border spec-trigger mt-1" onclick='event.stopPropagation(); openSpecOnlyModal(<?= $r['specPayload'] ?>)'>
                                Size, Color & Brand
                            </span>
                        </td>
                        <td class="small">
                            <div>Taken: <strong><?= htmlspecialchars($r['takenDt']) ?></strong></div>
                            <div>Due (5th): <strong><?= htmlspecialchars($r['nextDueDate'] !== '' ? $r['nextDueDate'] : '—') ?></strong></div>
                            <?php if ($r['daysLeft'] !== null && $r['balance'] > 0.001): ?>
                                <?php if ($r['daysLeft'] < 0): ?>
                                    <span class="badge bg-danger">Overdue <?= abs($r['daysLeft']) ?>d (+2%)</span>
                                <?php elseif ($r['daysLeft'] === 0): ?>
                                    <span class="badge bg-danger">Due Today!</span>
                                <?php elseif ($r['daysLeft'] <= 5): ?>
                                    <span class="badge bg-warning text-dark">Warning: <?= $r['daysLeft'] ?>d left</span>
                                <?php endif; ?>
                            <?php endif; ?>
                        </td>
                        <td class="small">
                            <div>Total: <strong>$<?= number_format($r['amtDebt'], 2) ?></strong></div>
                            <div class="text-success">Paid: $<?= number_format($r['paidAmt'], 2) ?></div>
                            <div class="text-danger fw-bold">Bal: $<?= number_format($r['balance'], 2) ?></div>
                        </td>
                        <td><span class="badge <?= $appBadge ?>"><?= htmlspecialchars($r['appStatus']) ?></span></td>
                        <td><span class="badge <?= $payBadge ?>"><?= htmlspecialchars($r['payStatus']) ?></span></td>
                        <td class="text-end">
                            <button type="button" class="btn btn-sm btn-gold" onclick='event.stopPropagation(); openDebtDetailModal(<?= $r['payload'] ?>)'>
                                <i class="fas fa-wallet me-1"></i>Payment & Info
                            </button>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- MODAL: CALENDAR & DUE WARNINGS -->
<div class="modal fade" id="calendarModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered">
        <div class="modal-content border-0 rounded-4 overflow-hidden shadow">
            <div class="modal-header text-white" style="background:var(--navy-dark);border-bottom:3px solid var(--gold-main);">
                <h5 class="modal-title fw-bold"><i class="fas fa-calendar-alt me-2"></i>Due Dates Calendar & Warnings</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <?php if (!empty($dueWarnings)): ?>
                    <div class="mb-3">
                        <?php foreach ($dueWarnings as $w): ?>
                            <div class="alert alert-<?= $w['type'] ?> rounded-3 d-flex justify-content-between align-items-center flex-wrap gap-2 py-2 px-3 mb-2">
                                <div class="small fw-semibold">
                                    <i class="fas fa-bell me-1"></i><?= htmlspecialchars($w['text']) ?>
                                </div>
                                <button type="button" class="btn btn-sm btn-dark" data-bs-dismiss="modal" onclick='openDebtDetailModal(<?= $w['payload'] ?>)'>
                                    Open
                                </button>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
                <div id="debtCalendar"></div>
            </div>
        </div>
    </div>
</div>

<!-- MODAL: SIZE, COLOR & BRAND ONLY -->
<div class="modal fade" id="specOnlyModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-sm modal-dialog-centered">
        <div class="modal-content border-0 rounded-4 overflow-hidden shadow">
            <div class="modal-header text-white" style="background:var(--navy-dark);border-bottom:3px solid var(--gold-main);">
                <h6 class="modal-title fw-bold mb-0">Size, Color & Brand</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <div class="mb-2"><strong>Size:</strong> <span id="specSizeVal">—</span></div>
                <div class="mb-2"><strong>Color:</strong> <span id="specColorVal">—</span></div>
                <div><strong>Brand:</strong> <span id="specBrandVal">—</span></div>
            </div>
        </div>
    </div>
</div>

<!-- MODAL: BORROWER INFO + BORROWED ITEM + APPROVE/REJECT + PAYMENT + INSTALLMENTS -->
<div class="modal fade" id="debtDetailModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content border-0 rounded-4 overflow-hidden shadow">
            <div class="modal-header text-white" style="background:var(--navy-dark);border-bottom:3px solid var(--gold-main);">
                <h5 class="modal-title fw-bold">Debt #<span id="mDid"></span> — <span id="mName"></span></h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <div id="mWarningBox" class="alert alert-warning py-2 px-3 small mb-3 d-none"></div>

                <div class="p-3 rounded-3 bg-light mb-3">
                    <div class="fw-bold mb-2">1. Borrower & Borrowed Item Details</div>
                    <div class="row g-2 small">
                        <div class="col-md-4"><strong>Full Name:</strong> <span id="mCustName"></span></div>
                        <div class="col-md-4"><strong>Phone:</strong> <span id="mPhone"></span></div>
                        <div class="col-md-4"><strong>National ID / Passport:</strong> <span id="mNatId"></span></div>
                        <div class="col-md-6"><strong>Address:</strong> <span id="mAddress"></span></div>
                        <div class="col-md-6">
                            <strong>Borrowed Item:</strong> <span id="mBorrowedItem" class="fw-bold text-primary"></span>
                            <button type="button" id="mOpenSpecBtn" class="btn btn-sm btn-outline-dark py-0 px-2 ms-1">Size, Color & Brand</button>
                        </div>
                        <div class="col-md-4"><strong>Taken Date:</strong> <span id="mTakenDate"></span></div>
                        <div class="col-md-4"><strong>5th Due Date:</strong> <span id="mNextDueDate"></span></div>
                        <div class="col-md-4"><strong>2% Penalty Total:</strong> <span id="mPenalty" class="text-danger fw-bold"></span></div>
                        <div class="col-md-4"><strong>Total Debt:</strong> $<span id="mTotalDebt"></span></div>
                        <div class="col-md-4"><strong>Total Paid:</strong> $<span id="mPaidAmt" class="text-success"></span></div>
                        <div class="col-md-4"><strong>Remaining Balance:</strong> $<span id="mBalance" class="text-danger fw-bold"></span></div>
                        <div class="col-12"><strong>Notes:</strong> <span id="mNotes"></span></div>
                    </div>
                    <div id="mIdImgWrap" class="mt-3 d-none">
                        <div class="small fw-semibold mb-1">ID / Passport Image:</div>
                        <img id="mIdImg" src="" alt="ID Document" class="img-fluid rounded-3 border" style="max-height:220px;">
                    </div>
                </div>

                <form method="POST" class="d-flex align-items-center justify-content-between flex-wrap gap-2 p-3 rounded-3 border mb-3">
                    <div>
                        <span class="small fw-bold me-2">2. Credit Approval:</span>
                        <span id="mAppBadge" class="badge bg-warning text-dark"></span>
                    </div>
                    <div class="d-flex gap-2">
                        <input type="hidden" name="debt_id" id="mAppDebtId">
                        <button type="submit" name="update_approval" value="1" onclick="document.getElementById('mAppStatusVal').value='Approved'" class="btn btn-sm btn-success">
                            <i class="fas fa-check me-1"></i>Approve
                        </button>
                        <button type="submit" name="update_approval" value="1" onclick="document.getElementById('mAppStatusVal').value='Rejected'" class="btn btn-sm btn-danger">
                            <i class="fas fa-times me-1"></i>Reject
                        </button>
                        <input type="hidden" name="approval_status" id="mAppStatusVal" value="Approved">
                    </div>
                </form>

                <div class="p-3 rounded-3 border" style="background:#FFFDF5;">
                    <div class="fw-bold mb-2">3. Payment (<span id="mNextPartLabel"></span>)</div>
                    <div class="small mb-2">
                        Amount Due Now: <strong class="text-danger fs-6">$<span id="mSuggestedAmt">0.00</span></strong>
                    </div>

                    <form method="POST" id="payFormBox" class="row g-2 align-items-end mb-3">
                        <input type="hidden" name="debt_id" id="mPayDebtId">
                        <div class="col-sm-7">
                            <label class="form-label small fw-semibold mb-1">Payment Amount ($)</label>
                            <input type="number" step="0.01" min="0.01" name="payment_amount" id="mPayInput" class="form-control" required>
                        </div>
                        <div class="col-sm-5">
                            <button type="submit" name="record_debt_payment" class="btn btn-gold w-100">
                                <i class="fas fa-dollar-sign me-1"></i>Record Payment
                            </button>
                        </div>
                    </form>

                    <div class="table-responsive">
                        <table class="table table-sm table-bordered mb-0 small bg-white">
                            <thead class="table-light">
                                <tr>
                                    <th>Part</th>
                                    <th>5th Due Date</th>
                                    <th>Base</th>
                                    <th>+2%</th>
                                    <th>Remaining</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody id="mInstTbody"></tbody>
                        </table>
                    </div>
                </div>
            </div>
            <div class="modal-footer bg-light justify-content-between">
                <a id="mWaLink" href="#" target="_blank" class="btn btn-success">
                    <i class="fab fa-whatsapp me-1"></i><span id="mWaLabel">WhatsApp</span>
                </a>
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<!-- MODAL: ADD DEBT -->
<div class="modal fade" id="addDebtModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content border-0 rounded-4 overflow-hidden">
            <div class="modal-header text-white" style="background:var(--navy-dark);border-bottom:3px solid var(--gold-main);">
                <h5 class="modal-title fw-bold">Add Debt & Installments</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <div class="modal-body p-4">
                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Full Name *</label>
                            <input type="text" name="customer_name" class="form-control" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Phone (WhatsApp) *</label>
                            <input type="text" name="phone" class="form-control" placeholder="0907XXXXXX" required>
                        </div>
                    </div>
                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Borrowed Item / Product *</label>
                            <input type="text" name="borrowed_item" class="form-control" placeholder="e.g. Laptop HP, Phone, Tires...">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">National ID / Passport</label>
                            <input type="text" name="national_id" class="form-control">
                        </div>
                    </div>
                    <div class="row g-3 mb-3">
                        <div class="col-md-4">
                            <label class="form-label fw-semibold">Size</label>
                            <input type="text" name="item_size" class="form-control" placeholder="e.g. XL, 42, 15 inch">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold">Color</label>
                            <input type="text" name="item_color" class="form-control" placeholder="e.g. Black, Dark Green">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold">Brand</label>
                            <input type="text" name="item_brand" class="form-control" placeholder="e.g. HP, Samsung, Nike">
                        </div>
                    </div>
                    <div class="row g-3 mb-3">
                        <div class="col-md-4">
                            <label class="form-label fw-semibold">Country</label>
                            <input type="text" name="country" class="form-control" value="Somalia">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold">City</label>
                            <input type="text" name="city" class="form-control" value="Bosaso">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold">Address</label>
                            <input type="text" name="address" class="form-control">
                        </div>
                    </div>
                    <div class="row g-3 mb-3">
                        <div class="col-md-4">
                            <label class="form-label fw-semibold">Total Debt ($) *</label>
                            <input type="number" step="0.01" min="0.01" name="amount_debt" class="form-control" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold">Installment Parts</label>
                            <select name="installment_parts" class="form-select">
                                <option value="4" selected>4 Parts (1/4 each)</option>
                                <option value="3">3 Parts</option>
                                <option value="2">2 Parts</option>
                                <option value="1">1 Part</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold">Taken Date</label>
                            <input type="date" name="debt_date" class="form-control" value="<?= date('Y-m-d') ?>">
                        </div>
                    </div>
                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Approval Status</label>
                            <select name="approval_status" class="form-select">
                                <option value="Approved" selected>Approved</option>
                                <option value="Pending">Pending</option>
                                <option value="Rejected">Rejected</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Notes</label>
                            <input type="text" name="notes" class="form-control">
                        </div>
                    </div>
                </div>
                <div class="modal-footer bg-light">
                    <button type="submit" name="add_debt" class="btn btn-gold w-100">Save Debt</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/fullcalendar@6.1.15/index.global.min.js"></script>
<script>
const debtPayloadsById = {};
<?php foreach ($preparedRows as $r): ?>
debtPayloadsById[<?= (int)$r['did'] ?>] = <?= $r['payload'] ?>;
<?php endforeach; ?>

document.addEventListener('DOMContentLoaded', function() {
    const calModalEl = document.getElementById('calendarModal');
    const calEl = document.getElementById('debtCalendar');
    let calendar = null;

    if (calModalEl && calEl && window.FullCalendar) {
        calModalEl.addEventListener('shown.bs.modal', function() {
            if (!calendar) {
                calendar = new FullCalendar.Calendar(calEl, {
                    initialView: 'dayGridMonth',
                    height: 'auto',
                    headerToolbar: {
                        left: 'prev,next today',
                        center: 'title',
                        right: 'dayGridMonth,listWeek'
                    },
                    events: <?= json_encode($calendarEvents, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>,
                    eventClick: function(info) {
                        const did = info.event.extendedProps && info.event.extendedProps.debt_id;
                        if (did && debtPayloadsById[did]) {
                            bootstrap.Modal.getInstance(calModalEl)?.hide();
                            openDebtDetailModal(debtPayloadsById[did]);
                        }
                    }
                });
                calendar.render();
            } else {
                calendar.updateSize();
            }
        });
    }
});

function openSpecOnlyModal(spec) {
    document.getElementById('specSizeVal').textContent = spec.size || '—';
    document.getElementById('specColorVal').textContent = spec.color || '—';
    document.getElementById('specBrandVal').textContent = spec.brand || '—';
    new bootstrap.Modal(document.getElementById('specOnlyModal')).show();
}

function openDebtDetailModal(d) {
    document.getElementById('mDid').textContent = d.id;
    document.getElementById('mName').textContent = d.customer_name;
    document.getElementById('mCustName').textContent = d.customer_name;
    document.getElementById('mPhone').textContent = d.phone;
    document.getElementById('mNatId').textContent = d.national_id;
    document.getElementById('mAddress').textContent = d.address;
    document.getElementById('mBorrowedItem').textContent = d.borrowed_item || '—';
    document.getElementById('mTakenDate').textContent = d.taken_date;
    document.getElementById('mNextDueDate').textContent = d.next_due_date;
    document.getElementById('mPenalty').textContent = '+$' + d.penalty_total;
    document.getElementById('mTotalDebt').textContent = d.amount_debt;
    document.getElementById('mPaidAmt').textContent = d.paid_amount;
    document.getElementById('mBalance').textContent = d.balance;
    document.getElementById('mNotes').textContent = d.notes;

    const warnBox = document.getElementById('mWarningBox');
    const balNum = parseFloat(d.balance_raw || 0);
    if (balNum > 0 && d.days_left !== null && d.days_left !== undefined) {
        if (d.days_left < 0) {
            warnBox.className = 'alert alert-danger py-2 px-3 small mb-3';
            warnBox.textContent = 'Warning: Due date (' + d.next_due_date + ') passed ' + Math.abs(d.days_left) + ' day(s) ago (+2% penalty applied).';
            warnBox.classList.remove('d-none');
        } else if (d.days_left === 0) {
            warnBox.className = 'alert alert-danger py-2 px-3 small mb-3';
            warnBox.textContent = 'Warning: Debt is due TODAY (' + d.next_due_date + ')!';
            warnBox.classList.remove('d-none');
        } else if (d.days_left <= 5) {
            warnBox.className = 'alert alert-warning py-2 px-3 small mb-3';
            warnBox.textContent = 'Warning: Due date (' + d.next_due_date + ') is in ' + d.days_left + ' day(s).';
            warnBox.classList.remove('d-none');
        } else {
            warnBox.classList.add('d-none');
        }
    } else {
        warnBox.classList.add('d-none');
    }

    document.getElementById('mOpenSpecBtn').onclick = function() {
        openSpecOnlyModal({ size: d.size, color: d.color, brand: d.brand });
    };

    const imgWrap = document.getElementById('mIdImgWrap');
    const imgEl = document.getElementById('mIdImg');
    if (d.id_image_url) {
        imgEl.src = d.id_image_url;
        imgWrap.classList.remove('d-none');
    } else {
        imgEl.src = '';
        imgWrap.classList.add('d-none');
    }

    document.getElementById('mAppDebtId').value = d.id;
    const appBadge = document.getElementById('mAppBadge');
    appBadge.textContent = d.approval_status;
    appBadge.className = 'badge ' + (d.approval_status === 'Approved' ? 'bg-success' : (d.approval_status === 'Rejected' ? 'bg-danger' : 'bg-warning text-dark'));

    document.getElementById('mNextPartLabel').textContent = d.next_part_label;
    document.getElementById('mSuggestedAmt').textContent = parseFloat(d.next_due_amount || 0).toFixed(2);
    document.getElementById('mPayDebtId').value = d.id;

    const payForm = document.getElementById('payFormBox');
    const payInp = document.getElementById('mPayInput');
    const sugNum = parseFloat(d.next_due_amount || 0);

    if (balNum > 0) {
        payForm.style.display = 'flex';
        payInp.max = balNum.toFixed(2);
        payInp.value = (sugNum > 0 ? sugNum : balNum).toFixed(2);
    } else {
        payForm.style.display = 'none';
    }

    const tbody = document.getElementById('mInstTbody');
    tbody.innerHTML = '';
    (d.installments || []).forEach(function(ins) {
        const rem = Math.max(0, parseFloat(ins.total_due || 0) - parseFloat(ins.paid_amount || 0));
        const tr = document.createElement('tr');
        tr.innerHTML =
            '<td>Part #' + ins.installment_no + '</td>' +
            '<td>' + ins.due_date + '</td>' +
            '<td>$' + parseFloat(ins.base_amount || 0).toFixed(2) + '</td>' +
            '<td class="text-danger">+$' + parseFloat(ins.penalty_amount || 0).toFixed(2) + '</td>' +
            '<td class="fw-bold">$' + rem.toFixed(2) + '</td>' +
            '<td>' + (rem <= 0.001 ? '<span class="badge bg-success">Paid</span>' : '<span class="badge bg-warning text-dark">' + (ins.status || 'Pending') + '</span>') + '</td>';
        tbody.appendChild(tr);
    });

    const waBtn = document.getElementById('mWaLink');
    const waLbl = document.getElementById('mWaLabel');
    if (d.wa_url) {
        waBtn.href = d.wa_url;
        waBtn.classList.remove('disabled');
        waLbl.textContent = balNum <= 0.001 ? 'WhatsApp (Paid in Full)' : 'WhatsApp';
    } else {
        waBtn.href = '#';
        waBtn.classList.add('disabled');
        waLbl.textContent = 'WhatsApp';
    }

    new bootstrap.Modal(document.getElementById('debtDetailModal')).show();
}
</script>
</body>
</html>