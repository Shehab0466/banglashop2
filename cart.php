<?php
/** কার্ট পেজ */
require __DIR__ . '/includes/init.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_guard();
    $act = post('act');
    if ($act === 'update') {
        foreach ((array)post('qty', []) as $id => $qty) {
            $qty = (int)$qty;
            if ($qty <= 0) { cart_remove((int)$id); } else { cart_add((int)$id, $qty, true); }
        }
        flash(t('কার্ট আপডেট হয়েছে।'));
    } elseif ($act === 'remove') {
        cart_remove((int)post('id'));
        flash(t('পণ্যটি কার্ট থেকে বাদ দেওয়া হয়েছে।'));
    } elseif ($act === 'coupon') {
        list($ok, $msg) = coupon_apply((string)post('code'));
        flash(t($msg), $ok ? 'success' : 'error');
    } elseif ($act === 'coupon_remove') {
        coupon_clear();
        flash(t('কুপন সরানো হয়েছে।'), 'info');
    }
    redirect(base_url('cart.php'));
}

$t = cart_totals();
$meta_title = t('আপনার কার্ট');
$no_index = true;
include __DIR__ . '/includes/header.php';
?>
<div class="page-head">
  <div class="container">
    <nav class="breadcrumb"><a href="<?= base_url() ?>"><?= te('হোম') ?></a> / <span><?= te('কার্ট') ?></span></nav>
    <h1>🛒 <?= te('আপনার শপিং কার্ট') ?></h1>
  </div>
</div>

<div class="container">
<?php if (!$t['items']): ?>
  <div class="card empty-box">
    <div class="em">🛒</div>
    <h3><?= te('আপনার কার্ট এখন খালি') ?></h3>
    <p class="muted"><?= te('পছন্দের পণ্য কার্টে যোগ করে অর্ডার সম্পন্ন করুন।') ?></p>
    <a class="btn btn-primary btn-lg" href="<?= base_url('shop.php') ?>"><?= te('শপিং শুরু করুন') ?></a>
  </div>
<?php else: ?>
  <div class="cart-wrap">
    <div class="card">
      <h3><?= te('পণ্য তালিকা') ?> (<?= nums($t['count']) ?> <?= te('টি') ?>)</h3>
      <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="act" value="update">
        <?php foreach ($t['items'] as $it): $pr = $it['product']; ?>
          <div class="cart-item">
            <?php if ($pr['image']): ?>
              <img src="<?= e(upload_url($pr['image'])) ?>" alt="<?= e($pr['name']) ?>">
            <?php else: ?><div style="width:84px;height:84px;background:#f3f4f6;border-radius:8px"></div><?php endif; ?>
            <div>
              <a class="ci-name" href="<?= e(product_url($pr['slug'])) ?>"><?= e(tf($pr, 'name')) ?></a>
              <div class="ci-price"><?= money($it['price']) ?> × <?= nums($it['qty']) ?> =
                <b style="color:var(--secondary)"><?= money($it['line']) ?></b></div>
              <div class="qty-box" style="margin-top:8px">
                <button type="button" data-qty="down">−</button>
                <input type="number" name="qty[<?= (int)$pr['id'] ?>]" value="<?= (int)$it['qty'] ?>" min="0">
                <button type="button" data-qty="up">+</button>
              </div>
            </div>
            <div style="text-align:right">
              <button class="ci-remove" type="submit" name="act" value="remove"
                      onclick="this.form.elements.id.value=<?= (int)$pr['id'] ?>">✕ <?= te('বাদ দিন') ?></button>
            </div>
          </div>
        <?php endforeach; ?>
        <input type="hidden" name="id" value="">
        <div style="display:flex;gap:10px;margin-top:18px;flex-wrap:wrap">
          <button class="btn btn-light" type="submit">🔄 <?= te('কার্ট আপডেট') ?></button>
          <a class="btn btn-light" href="<?= base_url('shop.php') ?>">← <?= te('আরও কিনুন') ?></a>
        </div>
      </form>
    </div>

    <div class="card summary-sticky">
      <h3><?= te('টাকার হিসাব') ?></h3>
      <?php if (setting('coupon_enabled', '1') === '1'): ?>
        <form method="post" class="coupon-form">
          <?= csrf_field() ?>
          <input type="hidden" name="act" value="coupon">
          <input type="text" name="code" placeholder="<?= te('কুপন কোড থাকলে লিখুন') ?>"
                 value="<?= e($t['coupon_code']) ?>">
          <button class="btn btn-dark" type="submit"><?= te('প্রয়োগ') ?></button>
        </form>
        <?php if ($t['coupon_code']): ?>
          <form method="post" style="margin-bottom:10px">
            <?= csrf_field() ?><input type="hidden" name="act" value="coupon_remove">
            <button class="ci-remove" type="submit"><?= te('কুপন সরিয়ে ফেলুন') ?></button>
          </form>
        <?php endif; ?>
      <?php endif; ?>

      <div class="sum-row"><span><?= te('সাবটোটাল') ?></span><b><?= money($t['subtotal']) ?></b></div>
      <?php if ($t['discount'] > 0): ?>
        <div class="sum-row"><span><?= te('ডিসকাউন্ট') ?></span>
          <b style="color:#dc2626">− <?= money($t['discount']) ?></b></div>
      <?php endif; ?>
      <div class="sum-row"><span><?= te('ডেলিভারি চার্জ') ?></span>
        <b><?= $t['shipping'] > 0 ? money($t['shipping']) : '<span class="free">' . te('ফ্রি') . '</span>' ?></b></div>
      <div class="sum-row total"><span><?= te('সর্বমোট') ?></span><span><?= money($t['total']) ?></span></div>

      <a class="btn btn-primary btn-block btn-lg" style="margin-top:16px" href="<?= base_url('checkout.php') ?>">
        <?= te('অর্ডার কনফার্ম করতে যান') ?> →
      </a>
      <div class="co-secure">🔒 <?= te('আপনার তথ্য ১০০% সুরক্ষিত') ?></div>
    </div>
  </div>
<?php endif; ?>
</div>
<?php include __DIR__ . '/includes/footer.php'; ?>
