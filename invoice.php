<?php
/** কাস্টমারের ইনভয়েস — ডাউনলোড/প্রিন্ট করার জন্য */
require __DIR__ . '/includes/init.php';

$no    = trim((string)($_GET['no'] ?? ''));
$phone = clean_phone((string)($_GET['phone'] ?? ''));
$o     = $no !== '' ? one("SELECT * FROM orders WHERE order_no = ?", [$no]) : null;

// নিজের অর্ডার (সেশন) অথবা সঠিক মোবাইল নাম্বার দিলেই ইনভয়েস দেখা যাবে
$own = $o && (($_SESSION['last_order'] ?? '') === $o['order_no']
    || ($phone !== '' && clean_phone((string)$o['phone']) === $phone));

if (!$own) {
    flash('ইনভয়েস দেখতে অর্ডার নাম্বার ও মোবাইল নাম্বার দিয়ে ট্র্যাক করুন।', 'info');
    redirect(base_url('track-order.php' . ($no !== '' ? '?no=' . urlencode($no) : '')));
}

$items = all("SELECT * FROM order_items WHERE order_id = ? ORDER BY id", [(int)$o['id']]);

invoice_render($o, $items, [
    'admin'      => false,
    'back'       => base_url('track-order.php?no=' . urlencode((string)$o['order_no'])
                    . '&phone=' . urlencode((string)$o['phone'])),
    'back_text'  => '← অর্ডারে ফিরে যান',
    'auto_print' => (string)($_GET['print'] ?? '') === '1',
]);
