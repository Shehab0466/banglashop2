<?php
/** অর্ডার সফল হওয়ার পেজ (Thank You) */
require __DIR__ . '/includes/init.php';

$no = (string)($_GET['no'] ?? '');
$order = one("SELECT * FROM orders WHERE order_no = ?", [$no]);

// শুধু নিজের অর্ডারই দেখা যাবে
if (!$order || ($_SESSION['last_order'] ?? '') !== $order['order_no']) {
    flash(t('অর্ডারটি দেখতে অর্ডার নাম্বার ও মোবাইল নাম্বার দিয়ে ট্র্যাক করুন।'), 'info');
    redirect(base_url('track-order.php'));
}
$items = all("SELECT * FROM order_items WHERE order_id = ?", [$order['id']]);

$meta_title = t('অর্ডার সফল হয়েছে');
$no_index = true;
include __DIR__ . '/includes/header.php';
?>
<div class="container">
  <div class="success-box">
    <div class="tick">✓</div>
    <h1><?= te('ধন্যবাদ') ?>, <?= e($order['name']) ?>!</h1>
    <p style="font-size:18px"><?= te('আপনার অর্ডারটি আমরা পেয়েছি। কনফার্ম করার জন্য আমাদের প্রতিনিধি খুব শিগগিরই কল করবেন') ?>
      — <b><?= num($order['phone']) ?></b></p>
    <div class="order-no"><?= te('অর্ডার নাম্বার') ?>: <?= e($order['order_no']) ?></div>

    <table class="info-table">
      <tr><th><?= te('অর্ডারের তারিখ') ?></th><td><?= bd_date($order['created_at']) ?></td></tr>
      <tr><th><?= te('ডেলিভারি এলাকা') ?></th><td><?= e($order['shipping_name']) ?></td></tr>
      <tr><th><?= te('ঠিকানা') ?></th>
          <td><?= e($order['address']) ?><?= $order['city'] ? ', ' . e($order['city']) : '' ?></td></tr>
      <tr><th><?= te('পেমেন্ট মাধ্যম') ?></th>
          <td><?= $order['payment_method'] === 'cod' ? te('ক্যাশ অন ডেলিভারি') : e(setting('manual_payment_title', 'মোবাইল ব্যাংকিং')) ?></td></tr>
      <tr><th><?= te('মোট বিল') ?></th>
          <td><b style="color:var(--secondary);font-size:18px"><?= money($order['total']) ?></b></td></tr>
    </table>

    <h3 style="margin-top:26px"><?= te('অর্ডার করা পণ্য') ?></h3>
    <table class="info-table">
      <?php foreach ($items as $it): ?>
        <tr><th style="width:auto;background:#fff;font-weight:500"><?= e($it['name']) ?>
            <small class="muted">× <?= nums($it['qty']) ?></small></th>
          <td style="text-align:right"><?= money($it['subtotal']) ?></td></tr>
      <?php endforeach; ?>
      <tr><th style="background:#fff"><?= te('ডেলিভারি চার্জ') ?></th>
        <td style="text-align:right"><?= $order['shipping_cost'] > 0 ? money($order['shipping_cost']) : te('ফ্রি') ?></td></tr>
      <?php if ((float)$order['discount'] > 0): ?>
        <tr><th style="background:#fff"><?= te('ডিসকাউন্ট') ?></th>
          <td style="text-align:right;color:#dc2626">− <?= money($order['discount']) ?></td></tr>
      <?php endif; ?>
      <tr><th><?= te('সর্বমোট') ?></th><td style="text-align:right"><b><?= money($order['total']) ?></b></td></tr>
    </table>

    <div style="display:flex;gap:12px;justify-content:center;margin-top:26px;flex-wrap:wrap">
      <a class="btn btn-primary" target="_blank"
         href="<?= base_url('invoice.php?no=' . urlencode($order['order_no'])
               . '&phone=' . urlencode($order['phone']) . '&print=1') ?>">
        🧾 <?= te('ইনভয়েস ডাউনলোড / প্রিন্ট') ?>
      </a>
      <a class="btn btn-light" href="<?= base_url('track-order.php?no=' . urlencode($order['order_no'])) ?>">
        <?= te('অর্ডার ট্র্যাক করুন') ?>
      </a>
      <a class="btn btn-light" href="<?= base_url('shop.php') ?>"><?= te('আরও শপিং করুন') ?></a>
      <?php if (setting('site_phone')): ?>
        <a class="btn btn-dark" href="tel:<?= e(setting('site_phone')) ?>">☎ <?= te('কল করুন') ?></a>
      <?php endif; ?>
    </div>
    <p class="muted" style="margin-top:20px"><?= te('অর্ডার নাম্বারটি সংরক্ষণ করে রাখুন — যেকোনো প্রয়োজনে কাজে লাগবে।') ?></p>
  </div>
</div>
<?= track_event('Purchase', ['value' => (float)$order['total'], 'currency' => 'BDT',
      'transaction_id' => $order['order_no'], 'num_items' => count($items)]) ?>
<?php include __DIR__ . '/includes/footer.php'; ?>
