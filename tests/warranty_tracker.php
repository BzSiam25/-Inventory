<?php
if (PHP_SAPI !== 'cli') {
    exit;
}

require_once __DIR__ . '/../warranty_helper.php';

function wt_check(bool $ok, string $msg): void
{
    if (!$ok) {
        throw new RuntimeException($msg);
    }
}

$today = new DateTimeImmutable('2026-12-23', new DateTimeZone('Asia/Dhaka'));

// 1. Active multi-year warranty from purchase_date
$a = warranty_compute_status('2025-01-10', '3 Years', $today);
wt_check($a['expiry_date'] === '2028-01-10', '3 Years expiry mismatch: ' . $a['expiry_date']);
wt_check($a['status'] === 'active' && $a['days_remaining'] > 30, 'Expected active status.');

// 2. Expiring soon within 30 days
$b = warranty_compute_status('2026-01-05', '1 Year', $today);
wt_check($b['expiry_date'] === '2027-01-05', '1 Year expiry mismatch.');
wt_check($b['status'] === 'expiring_soon' && $b['days_remaining'] === 13, 'Expected 13 days left.');

// 3. Combined years + months
$c = warranty_compute_status('2024-06-01', '1 Year 6 Months', $today);
wt_check($c['expiry_date'] === '2025-12-01', '1 Year 6 Months expiry mismatch.');
wt_check($c['status'] === 'expired' && $c['days_remaining'] < 0, 'Expected expired status.');

// 4. Days unit
$d = warranty_compute_status('2026-12-01', '90 Days', $today);
wt_check($d['expiry_date'] === '2027-03-01', '90 Days expiry mismatch.');
wt_check($d['status'] === 'active', 'Expected active status for 90 Days.');

// 5. No-space service warranty format (e.g. "5Years Service Warrenty")
$g = warranty_compute_status('2026-07-23', '5Years Service Warrenty', $today);
wt_check($g['expiry_date'] === '2031-07-23' && $g['status'] === 'active', '5Years Service Warrenty mismatch.');

// 6. Missing purchase_date or warranty_period
$e = warranty_compute_status('', '2 Years', $today);
wt_check($e['status'] === 'not_recorded', 'Missing purchase date should be not_recorded.');
$f = warranty_compute_status('2025-01-10', 'N/A', $today);
wt_check($f['status'] === 'not_recorded', 'N/A warranty should be not_recorded.');

echo "PASS: warranty duration parsing and remaining-days calculation verified.\n";
