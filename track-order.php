<?php
/** অর্ডার ট্র্যাকিং */
require __DIR__ . '/includes/init.php';

$no    = trim((string)($_GET['no'] ?? post('no')));
$phone = clean_phone((string)($_GET['phone'] ?? post('phone')));
$order = null; $items = []; $err = '';

if ($no !== '') {
    $sql = "SELECT * FROM orders WHERE order_no = ?";
    $arg = [$no];
    if ($phone !== '') { $sql .= " AND phone = ?"; $arg[] = $phone; }
    $order = one($sql, $arg);
    if ($order) {
        // নিজের অর্ডার না হলে ফোন নাম্বার যাচাই বাধ্যতামূলক
        if ($phone === '' && ($_SESSION['last_order'] ?? '') !== $order['order_no']) {
            $order = null;
            $err = t('নিরাপত্তার জন্য অর্ডার নাম্বারের সাথে মোবাইল নাম্বারটিও দিন।');
        } else {
            $items = all("SELECT * FROM order_items WHERE order_id = ?", [$order['id']]);
        }
    } else {
        $err = $err ?: t('এই তথ্যে কোনো অর্ডার পাওয়া যায়নি। অর্ডার নাম্বার ও মোবাইল নাম্বার মিলিয়ে দেখুন।');
    }
}

$flow = ['pending', 'confirmed', 'processing', 'shipped', 'delivered'];
$meta_title = t('অর্ডার ট্র্যাকিং');
include __DIR__ . '/includes/header.php';
?>
<div class="page-head">
  <div class="container">
    <nav class="breadcrumb"><a href="<?= base_url() ?>"><?= te('হোম') ?></a> /
      <span><?= te('অর্ডার ট্র্যাকিং') ?></span></nav>
    <h1>🔍 <?= te('অর্ডার ট্র্যাক করুন') ?></h1>
  </div>
</div>

<div class="container" style="max-width:820px">
  <div class="card">
    <h3><?= te('অর্ডারের তথ্য দিন') ?></h3>
    <form method="post" class="grid-2">
      <?= csrf_field() ?>
      <div class="form-row"><label><?= te('অর্ডার নাম্বার') ?></label>
        <input type="text" name="no" value="<?= e($no) ?>" placeholder="<?= te('যেমন') ?>: BD2506121234" required></div>
      <div class="form-row"><label><?= te('মোবাইল নাম্বার') ?></label>
        <input type="tel" name="phone" value="<?= e($phone) ?>" placeholder="01XXXXXXXXX"></div>
      <div class="form-row"><button class="btn btn-primary btn-block" type="submit"><?= te('অর্ডার দেখুন') ?></button></div>
    </form>
    <?php if ($err): ?><div class="alert alert-error" style="margin-bottom:0"><?= e($err) ?></div><?php endif; ?>
  </div>

  <?php if ($order): ?>
    <div class="card" style="margin-top:22px">
      <h3><?= te('অর্ডার') ?> #<?= e($order['order_no']) ?>
        <span class="status-chip st-<?= e($order['status']) ?>"><?= e(t(status_label($order['status']))) ?></span></h3>

      <?php if (!in_array($order['status'], ['cancelled', 'returned'], true)): ?>
        <div class="track-steps">
          <?php $cur = array_search($order['status'], $flow, true); $cur = $cur === false ? 0 : $cur; ?>
          <?php foreach ($flow as $i => $st): ?>
            <div class="track-step <?= $i <= $cur ? 'done' : '' ?>">
              <div class="dot"><?= $i <= $cur ? '✓' : nums($i + 1) ?></div>
              <?= e(t(status_label($st))) ?>
            </div>
          <?php endforeach; ?>
        </div>
      <?php else: ?>
        <div class="alert alert-warning"><?= te('অর্ডারটির অবস্থা') ?>:
          <b><?= e(t(status_label($order['status']))) ?></b>.
          <?= te('বিস্তারিত জানতে কল করুন') ?> <?= num(setting('site_phone')) ?></div>
      <?php endif; ?>

      <table class="info-table">
        <tr><th><?= te('অর্ডারের তারিখ') ?></th><td><?= bd_date($order['created_at']) ?></td></tr>
        <tr><th><?= te('নাম') ?></th><td><?= e($order['name']) ?></td></tr>
        <tr><th><?= te('মোবাইল') ?></th><td><?= num($order['phone']) ?></td></tr>
        <tr><th><?= te('ঠিকানা') ?></th><td><?= e($order['address']) ?></td></tr>
        <tr><th><?= te('ডেলিভারি') ?></th><td><?= e($order['shipping_name']) ?> (<?= money($order['shipping_cost']) ?>)</td></tr>
        <?php if ($order['courier_name'] || $order['tracking_code']): ?>
          <tr><th><?= te('কুরিয়ার') ?></th><td><?= e($order['courier_name']) ?>
            <?= $order['tracking_code'] ? ' — ' . te('ট্র্যাকিং') . ': <b>' . e($order['tracking_code']) . '</b>' : '' ?></td></tr>
        <?php endif; ?>
        <tr><th><?= te('মোট বিল') ?></th><td><b><?= money($order['total']) ?></b></td></tr>
      </table>

      <h3 style="margin-top:22px"><?= te('পণ্য তালিকা') ?></h3>
      <?php foreach ($items as $it): ?>
        <div class="sum-row"><span><?= e($it['name']) ?> × <?= nums($it['qty']) ?></span>
          <b><?= money($it['subtotal']) ?></b></div>
      <?php endforeach; ?>
      <div style="display:flex;gap:10px;flex-wrap:wrap;margin-top:18px">
        <a class="btn btn-primary" target="_blank"
           href="<?= base_url('invoice.php?no=' . urlencode($order['order_no'])
                 . '&phone=' . urlencode($order['phone'])) ?>">🧾 <?= te('ইনভয়েস দেখুন / প্রিন্ট') ?></a>
        <?php if (setting('site_phone')): ?>
          <a class="btn btn-light" href="tel:<?= e(setting('site_phone')) ?>">☎ <?= te('কল করুন') ?></a>
        <?php endif; ?>
      </div>
    </div>
  <?php endif; ?>
</div>
<?php include __DIR__ . '/includes/footer.php'; ?>
