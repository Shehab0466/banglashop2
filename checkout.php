<?php
/** প্রিমিয়াম ইনস্ট্যান্ট চেকআউট পেজ — আইটেম এডিট, কুপন ও লাইভ হিসাব */
require __DIR__ . '/includes/init.php';

/* ব্লক করা ভিজিটর (ফ্রড) — অর্ডার করতে পারবে না */
$blocked = function_exists('visitor_blocked') ? visitor_blocked() : null;

/* ইনস্ট্যান্ট অর্ডার: প্রোডাক্ট কার্ডের "অর্ডার করুন" → checkout.php?buy=ID
   replace মোড, তাই রিফ্রেশ করলেও কোয়ান্টিটি বাড়বে না */
$buyId = (int)($_GET['buy'] ?? 0);
if ($buyId > 0) {
    $bp = one("SELECT id, stock FROM products WHERE id = ? AND status = 1", [$buyId]);
    if ($bp && !(setting('manage_stock', '1') === '1' && (int)$bp['stock'] <= 0)) {
        $bq = max(1, (int)($_GET['qty'] ?? 1));
        cart_add((int)$bp['id'], $bq, true);
    }
}

$t = cart_totals();
if (!$t['items'] && !$blocked) {
    flash(t('অর্ডার করার জন্য আগে কার্টে পণ্য যোগ করুন।'), 'info');
    redirect(base_url('cart.php'));
}

$errors = [];
$pref = $_SESSION['prefill'] ?? ['name' => '', 'phone' => '', 'address' => '', 'city' => ''];
require_once __DIR__ . '/includes/districts.php';   // init.php-তে আগেই লোড হয়
$in = [
    'name'    => trim((string)post('name', $pref['name'])),
    'phone'   => clean_phone((string)post('phone', $pref['phone'])),
    'address' => trim((string)post('address', $pref['address'])),
    'city'    => trim((string)post('city', $pref['city'])),
    'division' => trim((string)post('division', (string)($pref['division'] ?? ''))),
    'email'   => '',
    'note'    => trim((string)post('note')),
    'payment_method' => post('payment_method', 'cod'),
    'txn_id'  => trim((string)post('txn_id')),
    'landing_id' => (int)post('landing_id', 0),
];

/* জেলা দিলেই বিভাগ ও ডেলিভারি চার্জ অটোমেটিক ঠিক হয়ে যায় —
   কাস্টমারকে আর "ডেলিভারি এলাকা" হাতে বাছতে হয় না */
$dinfo = $in['city'] !== '' ? bd_district_info($in['city']) : null;
if ($dinfo) {
    if ($in['division'] === '' || !in_array($in['division'], bd_division_names(), true)) {
        $in['division'] = $dinfo['division'];
    }
    shipping_set_by_district($in['city']);
    $t = cart_totals();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$blocked) {
    csrf_guard();
    if (mb_strlen($in['name']) < 3)     { $errors['name'] = t('আপনার পুরো নাম লিখুন।'); }
    if (!valid_phone($in['phone']))     { $errors['phone'] = t('সঠিক মোবাইল নাম্বার দিন (যেমন: 01712345678)।'); }
    if ($in['division'] === '')         { $errors['division'] = t('বিভাগ নির্বাচন করুন।'); }
    if (!$dinfo)                        { $errors['city'] = t('তালিকা থেকে আপনার জেলা নির্বাচন করুন।'); }
    if (mb_strlen($in['address']) < 8)  { $errors['address'] = t('বিস্তারিত ঠিকানা লিখুন (গ্রাম/রোড, থানা)।'); }
    if (!$t['shipping_id'])             { $errors['shipping'] = t('ডেলিভারি চার্জ পাওয়া যায়নি — অ্যাডমিনকে জানান।'); }
    if ($in['payment_method'] === 'manual' && setting('manual_payment_require_txn', '1') === '1'
        && $in['txn_id'] === '')        { $errors['txn_id'] = t('পেমেন্টের ট্রানজেকশন আইডি লিখুন।'); }

    /* ফোন নাম্বার ব্লক লিস্টে আছে কি না */
    if (!isset($errors['phone']) && function_exists('block_check')) {
        if (block_check($in['phone'])) {
            $errors['phone'] = setting('fraud_block_msg', 'দুঃখিত, এই নাম্বার থেকে অর্ডার নেওয়া সম্ভব নয়। যোগাযোগ করুন।');
        }
    }

    // ভুল থাকলেও তথ্য হারাবে না — অসম্পূর্ণ অর্ডার হিসেবে সেভ
    save_incomplete($in);

    if (!$errors) {
        list($orderId, $result) = create_order($in);
        if ($orderId) {
            if (function_exists('fraud_after_order')) { fraud_after_order($orderId); }
            redirect(base_url('order-success.php?no=' . urlencode($result)));
        }
        $errors['general'] = $result;
    }
}

$ships   = shipping_methods();
$curShip = $t['shipping_id'];
$editOk  = setting('checkout_edit_items', '1') === '1';
$sugOn   = setting('checkout_suggest', '1') === '1';
$freeAll = (float)setting('free_shipping_over', '0');
$meta_title = t('অর্ডার কনফার্ম করুন');
$no_index = true;
include __DIR__ . '/includes/header.php';
?>
<?php if ($blocked): ?>
<div class="container">
  <div class="co-blocked card">
    <div class="ico">🚫</div>
    <h1><?= te('অর্ডার করা সম্ভব হচ্ছে না') ?></h1>
    <p><?= e(setting('fraud_block_msg', 'দুঃখিত, এই নাম্বার থেকে অর্ডার নেওয়া সম্ভব নয়। যোগাযোগ করুন।')) ?></p>
    <?php if (setting('site_phone')): ?>
      <a class="btn btn-primary btn-lg" href="tel:<?= e(setting('site_phone')) ?>">
        ☎ <?= num(setting('site_phone')) ?></a>
    <?php endif; ?>
  </div>
</div>
<?php include __DIR__ . '/includes/footer.php'; return; ?>
<?php endif; ?>
<div class="checkout-head">
  <div class="container">
    <h1>🧾 <?= te('অর্ডার কনফার্ম করুন') ?></h1>
    <p><?= te('নিচের ফর্মটি পূরণ করে অর্ডার নিশ্চিত করুন — পণ্য হাতে পেয়ে টাকা পরিশোধ করবেন।') ?></p>
    <div class="steps"><span><?= te('কার্ট') ?></span>
      <span class="on"><?= te('তথ্য ও ডেলিভারি') ?></span>
      <span><?= te('অর্ডার সম্পন্ন') ?></span></div>
  </div>
</div>

<div class="container">
  <?php if (!empty($errors)): ?>
    <div class="alert alert-error">
      <b><?= te('অর্ডারটি সম্পন্ন হয়নি') ?>:</b>
      <?php foreach ($errors as $er): ?><div>• <?= e($er) ?></div><?php endforeach; ?>
    </div>
  <?php endif; ?>
  <?php if (setting('checkout_notice')): ?>
    <div class="co-notice">📢 <?= e(setting('checkout_notice')) ?></div>
  <?php endif; ?>

  <form method="post" id="checkoutForm" class="checkout-wrap"
        data-free-all="<?= $freeAll ?>" data-api="<?= e(base_url('api/cart.php')) ?>">
    <?= csrf_field() ?>
    <input type="hidden" name="landing_id" value="<?= (int)$in['landing_id'] ?>">
    <div>
      <!-- ধাপ ১: গ্রাহকের তথ্য -->
      <div class="co-card" style="margin-bottom:20px">
        <div class="co-head"><span class="n">১</span><h3><?= te('আপনার তথ্য দিন') ?></h3></div>
        <div class="co-body">
          <div class="form-row">
            <label><?= te('আপনার নাম') ?> <span class="req">*</span></label>
            <input type="text" name="name" value="<?= e($in['name']) ?>" placeholder="<?= te('যেমন: মোঃ রফিকুল ইসলাম') ?>"
                   class="<?= isset($errors['name']) ? 'field-error' : '' ?>" required>
          </div>
          <div class="grid-2">
            <div class="form-row">
              <label><?= te('মোবাইল নাম্বার') ?> <span class="req">*</span></label>
              <input type="tel" name="phone" id="coPhone" value="<?= e($in['phone']) ?>" placeholder="01XXXXXXXXX"
                     inputmode="numeric" class="<?= isset($errors['phone']) ? 'field-error' : '' ?>" required>
              <small class="muted"><?= te('অর্ডার কনফার্মেশনের জন্য এই নাম্বারে কল করা হবে') ?></small>
            </div>
            <div class="form-row">
              <label><?= te('বিভাগ') ?> <span class="req">*</span></label>
              <select name="division" id="coDivision" required
                      class="<?= isset($errors['division']) ? 'field-error' : '' ?>">
                <option value=""><?= te('বিভাগ বাছুন') ?></option>
                <?php foreach (bd_divisions() as $dvName => $dv): ?>
                  <option value="<?= e($dvName) ?>" <?= $in['division'] === $dvName ? 'selected' : '' ?>>
                    <?= e(is_en() ? $dv['en'] : $dvName) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
          </div>
          <div class="form-row">
            <label><?= te('জেলা') ?> <span class="req">*</span></label>
            <select name="city" id="coDistrict" required
                    class="<?= isset($errors['city']) ? 'field-error' : '' ?>">
              <option value=""><?= te('আগে বিভাগ বাছুন') ?></option>
              <?php if ($in['division'] !== ''):
                  $dl = bd_divisions()[$in['division']]['districts'] ?? [];
                  foreach ($dl as $dName => $dInf): ?>
                  <option value="<?= e($dName) ?>" <?= $in['city'] === $dName ? 'selected' : '' ?>>
                    <?= e(is_en() ? $dInf['en'] : $dName) ?></option>
              <?php endforeach; endif; ?>
            </select>
            <small class="muted">🚚 <?= te('জেলা বাছলেই ডেলিভারি চার্জ অটোমেটিক হিসাব হয়ে যাবে') ?></small>
          </div>
          <div class="form-row">
            <label><?= te('সম্পূর্ণ ঠিকানা') ?> <span class="req">*</span></label>
            <textarea name="address" placeholder="<?= te('বাসা/রোড নাম্বার, গ্রাম, ডাকঘর, থানা') ?>"
                      class="<?= isset($errors['address']) ? 'field-error' : '' ?>" required><?= e($in['address']) ?></textarea>
          </div>
          <div class="form-row">
            <label><?= te('অর্ডার সম্পর্কে কিছু বলার থাকলে') ?></label>
            <input type="text" name="note" value="<?= e($in['note']) ?>" placeholder="<?= te('যেমন: কালার/সাইজ পছন্দ') ?>">
          </div>
        </div>
      </div>
      <!-- ধাপ ২: ডেলিভারি চার্জ (অটোমেটিক) -->
      <div class="co-card" style="margin-bottom:20px">
        <div class="co-head"><span class="n">২</span><h3><?= te('ডেলিভারি চার্জ') ?></h3></div>
        <div class="co-body">
          <?php if (!$ships): ?>
            <div class="alert alert-warning"><?= te('কোনো ডেলিভারি মেথড যোগ করা হয়নি। অ্যাডমিন প্যানেল থেকে যোগ করুন।') ?></div>
          <?php endif; ?>
          <div class="ship-auto<?= $dinfo ? ' ok' : '' ?>" id="shipAuto"
               data-url="<?= e(base_url('api/cart.php')) ?>">
            <div class="sa-ico">🚚</div>
            <div class="sa-txt">
              <?php if ($dinfo): ?>
                <b id="saName"><?= e($t['shipping_name'] ?: bd_zone_label($dinfo['zone'])) ?></b>
                <small id="saZone"><?= e($dinfo['name']) ?> — <?= e(bd_zone_label($dinfo['zone'])) ?></small>
              <?php else: ?>
                <b id="saName"><?= te('জেলা বাছলেই চার্জ দেখা যাবে') ?></b>
                <small id="saZone"><?= te('আপনার এলাকা অনুযায়ী চার্জ অটোমেটিক বসবে') ?></small>
              <?php endif; ?>
            </div>
            <div class="sa-cost" id="saCost">
              <?= $dinfo ? ($t['shipping'] > 0 ? money($t['shipping']) : te('ফ্রি')) : '—' ?>
            </div>
          </div>
          <input type="hidden" name="shipping_id" id="coShipId" value="<?= (int)$curShip ?>">
        </div>
      </div>

      <!-- ধাপ ৩: পেমেন্ট -->
      <div class="co-card">
        <div class="co-head"><span class="n">৩</span><h3><?= te('পেমেন্ট মাধ্যম') ?></h3></div>
        <div class="co-body">
          <?php if (setting('cod_enabled', '1') === '1'): ?>
            <label class="pay-opt <?= $in['payment_method'] === 'cod' ? 'sel' : '' ?>">
              <input type="radio" name="payment_method" value="cod" <?= $in['payment_method'] === 'cod' ? 'checked' : '' ?>>
              <span class="opt-txt">
                <b>💵 <?= te('ক্যাশ অন ডেলিভারি') ?></b>
                <small><?= e(setting('cod_note', 'পণ্য হাতে পেয়ে ডেলিভারি ম্যানকে টাকা পরিশোধ করবেন।')) ?></small>
              </span>
              <span class="opt-cost" id="codAmount"><?= money($t['total']) ?></span>
            </label>
          <?php endif; ?>

          <?php if (setting('manual_payment_enabled', '0') === '1'): ?>
            <label class="pay-opt <?= $in['payment_method'] === 'manual' ? 'sel' : '' ?>">
              <input type="radio" name="payment_method" value="manual" <?= $in['payment_method'] === 'manual' ? 'checked' : '' ?>>
              <span class="opt-txt">
                <b>📱 <?= e(setting('manual_payment_title', 'বিকাশ / নগদ / রকেট')) ?></b>
                <small><?= te('সেন্ড মানি করে ট্রানজেকশন আইডি দিন') ?></small>
              </span>
            </label>
            <div id="manualPayBox" class="<?= $in['payment_method'] === 'manual' ? '' : 'hide' ?>">
              <div class="co-notice alt">
                <?= nl2br(e(setting('manual_payment_instruction', 'বিকাশ/নগদ পার্সোনাল নাম্বারে সেন্ড মানি করুন।'))) ?>
              </div>
              <div class="form-row">
                <label><?= te('ট্রানজেকশন আইডি (TrxID)') ?></label>
                <input type="text" name="txn_id" value="<?= e($in['txn_id']) ?>" placeholder="8N7A2B4C9D"
                       class="<?= isset($errors['txn_id']) ? 'field-error' : '' ?>">
              </div>
            </div>
          <?php endif; ?>
        </div>
      </div>
    </div>
    <!-- অর্ডার সামারি (এডিটযোগ্য) -->
    <aside>
      <div class="co-card summary-sticky">
        <div class="co-head"><span class="n">🧾</span><h3><?= te('আপনার অর্ডার') ?></h3>
          <span class="co-count" id="coCount"><?= nums($t['count']) ?> <?= te('টি পণ্য') ?></span></div>
        <div class="co-body">
          <div id="coItems" class="co-items<?= $editOk ? ' editable' : '' ?>">
            <?php foreach ($t['items'] as $it): $pr = $it['product']; ?>
              <div class="sum-item" data-id="<?= (int)$pr['id'] ?>">
                <?php if ($pr['image']): ?>
                  <img src="<?= e(upload_url($pr['image'])) ?>" alt="">
                <?php else: ?><span class="si-ph">🖼</span><?php endif; ?>
                <span class="si-n"><?= e(tf($pr, 'name')) ?>
                  <span class="si-q"><?= money($it['price']) ?> × <?= nums($it['qty']) ?></span></span>
                <?php if ($editOk): ?>
                  <span class="si-qty">
                    <button type="button" data-step="-1" aria-label="কমান">−</button>
                    <i><?= nums($it['qty']) ?></i>
                    <button type="button" data-step="1" aria-label="বাড়ান">+</button>
                  </span>
                <?php endif; ?>
                <b class="si-line"><?= money($it['line']) ?></b>
                <?php if ($editOk): ?>
                  <button type="button" class="si-del" data-del="1" aria-label="সরান">✕</button>
                <?php endif; ?>
              </div>
            <?php endforeach; ?>
          </div>

          <?php if ($editOk && $sugOn): ?>
            <?php
            $sugIds = array_map('intval', array_keys(cart()));
            $sugNot = $sugIds ? (' AND p.id NOT IN (' . implode(',', $sugIds) . ')') : '';
            $sug = all("SELECT p.id, p.name, p.name_en, p.price, p.sale_price, p.image
                        FROM products p WHERE p.status = 1 $sugNot
                        ORDER BY p.is_featured DESC, p.views DESC, p.id DESC LIMIT 6");
            ?>
            <details class="co-more">
              <summary>➕ <?= te('আরও পণ্য যোগ করুন') ?></summary>
              <div class="co-more-in">
                <input type="text" id="coSearch" placeholder="<?= te('পণ্যের নাম লিখে খুঁজুন') ?>" autocomplete="off">
                <div id="coSugList" class="sug-list">
                  <?php foreach ($sug as $sp): $spr = product_price($sp); ?>
                    <div class="sug">
                      <?php if ($sp['image']): ?><img src="<?= e(upload_url($sp['image'])) ?>" alt=""><?php endif; ?>
                      <span><?= e(tf($sp, 'name')) ?><small><?= money($spr) ?></small></span>
                      <button type="button" class="btn btn-light js-co-add" data-id="<?= (int)$sp['id'] ?>">
                        <?= te('যোগ করুন') ?></button>
                    </div>
                  <?php endforeach; ?>
                </div>
              </div>
            </details>
          <?php endif; ?>
          <?php if (setting('coupon_enabled', '1') === '1'): ?>
            <div class="co-coupon" id="coCoupon">
              <?php if ($t['coupon_code']): ?>
                <div class="cp-on">🎁 <b><?= e($t['coupon_code']) ?></b>
                  <span><?= te('ডিসকাউন্ট') ?> − <?= money($t['discount']) ?></span>
                  <button type="button" id="cpRemove"><?= te('সরান') ?></button></div>
              <?php else: ?>
                <div class="cp-in">
                  <input type="text" id="cpCode" placeholder="<?= te('কুপন কোড') ?>" autocomplete="off">
                  <button type="button" id="cpApply"><?= te('প্রয়োগ') ?></button>
                </div>
              <?php endif; ?>
              <div class="cp-msg" id="cpMsg"></div>
            </div>
          <?php endif; ?>

          <?php if ($freeAll > 0): ?>
            <div class="free-bar" id="freeBar" data-goal="<?= $freeAll ?>">
              <i style="width:<?= max(2, min(100, (int)round($t['subtotal'] / $freeAll * 100))) ?>%"></i>
              <small><?php if ($t['subtotal'] >= $freeAll): ?>🎉 <?= te('আপনি ফ্রি ডেলিভারি পেয়েছেন!') ?>
                <?php else: ?><?= te('আরও') ?> <b><?= money($freeAll - $t['subtotal']) ?></b>
                  <?= te('কিনলে ডেলিভারি ফ্রি') ?><?php endif; ?></small>
            </div>
          <?php endif; ?>

          <div class="co-tot">
            <div class="sum-row"><span><?= te('সাবটোটাল') ?></span>
              <b id="sumSubtotal"><?= money($t['subtotal']) ?></b></div>
            <div class="sum-row<?= $t['discount'] > 0 ? '' : ' hide' ?>" id="rowDiscount">
              <span><?= te('ডিসকাউন্ট') ?></span>
              <b class="minus" id="sumDiscount">− <?= money($t['discount']) ?></b></div>
            <div class="sum-row"><span><?= te('ডেলিভারি চার্জ') ?></span>
              <b id="sumShipping"><?= $t['shipping'] > 0 ? money($t['shipping'])
                    : '<span class="free">' . te('ফ্রি ডেলিভারি') . '</span>' ?></b></div>
            <div class="sum-row total"><span><?= te('সর্বমোট') ?></span>
              <span id="sumTotal"><?= money($t['total']) ?></span></div>
          </div>

          <div class="place-order">
            <button class="btn btn-primary btn-block btn-glow" type="submit" id="placeBtn">
              ✅ <?= te('অর্ডার কনফার্ম করুন') ?>
              <small><?= te('ক্যাশ অন ডেলিভারি — এখন টাকা লাগবে না') ?></small>
            </button>
          </div>
          <div class="co-secure">🔒 <?= te('আপনার তথ্য সম্পূর্ণ গোপন থাকবে — কোনো অগ্রিম টাকা লাগবে না') ?></div>
          <div class="trust-row">
            <div>🚚 <?= te('দ্রুত ডেলিভারি') ?></div>
            <div>💵 <?= te('ক্যাশ অন ডেলিভারি') ?></div>
            <div>🔄 <?= te('সহজ রিটার্ন') ?></div>
          </div>
          <div class="co-back">
            <a href="<?= base_url('shop.php') ?>">← <?= te('আরও পণ্য দেখুন') ?></a>
          </div>
        </div>
      </div>
    </aside>
  </form>
</div>
<script>
<?php
$coJs = [];
foreach ($t['items'] as $it) {
    $pr = $it['product'];
    $coJs[] = [
        'id'    => (int)$pr['id'],
        'name'  => tf($pr, 'name'),
        'img'   => $pr['image'] ? upload_url($pr['image']) : '',
        'qty'   => (int)$it['qty'],
        'price' => (float)$it['price'],
        'stock' => (setting('manage_stock', '1') === '1') ? (int)$pr['stock'] : 999,
    ];
}
/* বিভাগ → জেলা তালিকা ও জোন → ডেলিভারি চার্জ — ক্লায়েন্টেই হিসাব হয় বলে ক্লিকের সাথে সাথে দেখা যায় */
$coDivs = [];
foreach (bd_divisions() as $dvName => $dv) {
    foreach ($dv['districts'] as $dName => $dInf) {
        $coDivs[$dvName][] = ['n' => $dName, 'en' => $dInf['en'], 'z' => $dInf['zone']];
    }
}
$coZones = [];
foreach (['inside', 'sub', 'outside'] as $z) {
    $m = shipping_for_zone($z);
    $coZones[$z] = $m ? ['id' => (int)$m['id'], 'name' => $m['name'],
                         'cost' => (float)$m['cost'], 'free' => (float)$m['free_over'],
                         'eta' => (string)($m['delivery_time'] ?? '')] : null;
}
$coZoneNames = ['inside' => bd_zone_label('inside'), 'sub' => bd_zone_label('sub'),
                'outside' => bd_zone_label('outside')];
?>
window.BS_CO = {
  api: <?= json_encode(base_url('api/cart.php')) ?>,
  edit: <?= $editOk ? 'true' : 'false' ?>,
  sym: <?= json_encode(setting('currency_symbol', '৳')) ?>,
  bn: <?= (setting('bangla_digits', '1') === '1' && !is_en()) ? 'true' : 'false' ?>,
  freeAll: <?= (float)$freeAll ?>,
  discount: <?= (float)$t['discount'] ?>,
  coupon: <?= json_encode($t['coupon_code']) ?>,
  items: <?= json_encode($coJs, JSON_UNESCAPED_UNICODE) ?>,
  en: <?= is_en() ? 'true' : 'false' ?>,
  divs: <?= json_encode($coDivs, JSON_UNESCAPED_UNICODE) ?>,
  zones: <?= json_encode($coZones, JSON_UNESCAPED_UNICODE) ?>,
  zoneNames: <?= json_encode($coZoneNames, JSON_UNESCAPED_UNICODE) ?>,
  zone: <?= json_encode($dinfo ? $dinfo['zone'] : '') ?>,
  districtLabel: <?= json_encode($dinfo ? (is_en() ? $dinfo['en'] : $dinfo['name']) : '') ?>,
  zoneLabel: <?= json_encode($dinfo ? bd_zone_label($dinfo['zone']) : '') ?>,
  txt: {
    free: <?= json_encode(t('ফ্রি ডেলিভারি')) ?>,
    pickDivision: <?= json_encode(t('আগে বিভাগ বাছুন')) ?>,
    pickDistrict: <?= json_encode(t('জেলা বাছুন')) ?>,
    items: <?= json_encode(t('টি পণ্য')) ?>,
    add: <?= json_encode(t('যোগ করুন')) ?>,
    got: <?= json_encode('🎉 ' . t('আপনি ফ্রি ডেলিভারি পেয়েছেন!')) ?>,
    more: <?= json_encode(t('আরও')) ?>,
    thenFree: <?= json_encode(t('কিনলে ডেলিভারি ফ্রি')) ?>,
    empty: <?= json_encode(t('আপনার কার্ট খালি।')) ?>
  }
};
</script>
<?= track_event('InitiateCheckout', ['value' => $t['total'], 'currency' => 'BDT',
      'num_items' => $t['count']]) ?>
<?php include __DIR__ . '/includes/footer.php'; ?>
