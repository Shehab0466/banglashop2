<?php
/**
 * অসম্পূর্ণ অর্ডার রিকভারি লিংক
 * অ্যাডমিন প্যানেল থেকে কাস্টমারকে এই লিংক পাঠালে তার কার্ট ও তথ্য
 * আবার ফিরে আসবে — শুধু "অর্ডার কনফার্ম" চাপলেই হবে।
 */
require __DIR__ . '/includes/init.php';

$token = (string)($_GET['t'] ?? '');
$row = $token ? one("SELECT * FROM incomplete_orders WHERE token = ?", [$token]) : null;

if (!$row) {
    flash('রিকভারি লিংকটি সঠিক নয় বা মেয়াদ শেষ হয়ে গেছে।', 'error');
    redirect(base_url('shop.php'));
}

$items = json_decode((string)$row['cart_json'], true) ?: [];
cart_clear();
foreach ($items as $it) {
    $p = one("SELECT id FROM products WHERE id = ? AND status = 1", [(int)($it['id'] ?? 0)]);
    if ($p) {
        cart_add((int)$p['id'], max(1, (int)($it['qty'] ?? 1)), true);
    }
}

$_SESSION['prefill'] = [
    'name'    => (string)$row['name'],
    'phone'   => (string)$row['phone'],
    'address' => (string)$row['address'],
    'city'    => (string)$row['city'],
];

if (!cart_count()) {
    flash('আগের পণ্যগুলো এখন আর নেই। অনুগ্রহ করে নতুন করে পছন্দ করুন।', 'info');
    redirect(base_url('shop.php'));
}

flash('স্বাগতম! আপনার পণ্য ও তথ্য ফিরিয়ে আনা হয়েছে — এখন শুধু অর্ডার কনফার্ম করুন।');
redirect(base_url('checkout.php'));
