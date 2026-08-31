<?php
/** প্রোডাক্ট ডিটেইলস পেজ */
require __DIR__ . '/includes/init.php';

$slug = (string)($_GET['slug'] ?? '');
$p = one("SELECT p.*, c.name AS category_name, c.slug AS category_slug
          FROM products p LEFT JOIN categories c ON c.id = p.category_id
          WHERE p.slug = ? AND p.status = 1", [$slug]);

if (!$p) {
    http_response_code(404);
    $meta_title = t('প্রোডাক্ট পাওয়া যায়নি');
    include __DIR__ . '/includes/header.php';
    echo '<div class="container"><div class="card empty-box"><div class="em">😕</div>
          <h3>' . te('প্রোডাক্টটি পাওয়া যায়নি বা সরিয়ে ফেলা হয়েছে') . '</h3>
          <a class="btn btn-primary" href="' . base_url('shop.php') . '">' . te('সব প্রোডাক্ট দেখুন') . '</a></div></div>';
    include __DIR__ . '/includes/footer.php';
    exit;
}

q("UPDATE products SET views = views + 1 WHERE id = ?", [$p['id']]);

$price   = product_price($p);
$hasOff  = ((float)$p['price'] > $price);
$off     = $hasOff ? (int)round((1 - $price / (float)$p['price']) * 100) : 0;
$stock   = (setting('manage_stock', '1') === '1') ? (int)$p['stock'] : 99;
$gallery = $p['gallery'] ? array_filter(explode(',', $p['gallery'])) : [];

$meta_title       = $p['meta_title'] ?: $p['name'];
$meta_description = $p['meta_description'] ?: excerpt($p['short_description'] ?: $p['description'], 160);
$meta_image       = $p['image'] ? upload_url($p['image']) : '';

$related = all("SELECT p.*, c.name AS category_name FROM products p
                LEFT JOIN categories c ON c.id = p.category_id
                WHERE p.status = 1 AND p.category_id = ? AND p.id <> ?
                ORDER BY RAND() LIMIT 4", [$p['category_id'], $p['id']]);

include __DIR__ . '/includes/header.php';
?>
<div class="container">
  <nav class="breadcrumb">
    <a href="<?= base_url() ?>"><?= te('হোম') ?></a> /
    <?php if ($p['category_slug']): ?>
      <a href="<?= e(category_url($p['category_slug'])) ?>"><?= e($p['category_name']) ?></a> /
    <?php endif; ?>
    <span><?= e(tf($p, 'name')) ?></span>
  </nav>

  <div class="pd-wrap">
    <div>
      <div class="pd-main-img">
        <?php if ($p['image']): ?>
          <img id="pdMainImg" src="<?= e(upload_url($p['image'])) ?>" alt="<?= e($p['name']) ?>">
        <?php else: ?><div class="no-img" style="height:100%;display:grid;place-items:center;font-size:60px">🖼</div><?php endif; ?>
      </div>
      <?php if ($gallery): ?>
        <div class="pd-gallery">
          <img class="active" src="<?= e(upload_url($p['image'])) ?>" data-big="<?= e(upload_url($p['image'])) ?>" alt="">
          <?php foreach ($gallery as $g): ?>
            <img src="<?= e(upload_url(trim($g))) ?>" data-big="<?= e(upload_url(trim($g))) ?>" alt="">
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>

    <div class="pd-info">
      <h1><?= e(tf($p, 'name')) ?></h1>
      <div class="pd-meta">
        <?php if ($p['sku']): ?><span><?= te('কোড') ?>: <b><?= e($p['sku']) ?></b></span><?php endif; ?>
        <?php if ($p['category_name']): ?>
          <span><?= te('ক্যাটাগরি') ?>: <b><?= e($p['category_name']) ?></b></span><?php endif; ?>
        <span><?= te('স্টক') ?>:
          <b style="color:<?= $stock > 0 ? 'var(--primary)' : '#dc2626' ?>">
            <?= $stock > 0 ? te('আছে') . ' (' . nums($stock) . ')' : te('শেষ') ?>
          </b>
        </span>
      </div>

      <div class="pd-price">
        <span class="now"><?= money($price) ?></span>
        <?php if ($hasOff): ?>
          <span class="old"><?= money($p['price']) ?></span>
          <span class="save"><?= nums($off) ?>% <?= te('ছাড়') ?></span>
        <?php endif; ?>
      </div>

      <?php if ($p['short_description']): ?>
        <div class="pd-short"><?= nl2br(e(tf($p, 'short_description'))) ?></div>
      <?php endif; ?>

      <?php if ($stock > 0): ?>
        <div style="display:flex;align-items:center;gap:14px;flex-wrap:wrap">
          <div>
            <label><?= te('পরিমাণ') ?></label>
            <div class="qty-box">
              <button type="button" data-qty="down">−</button>
              <input type="number" id="pdQty" value="1" min="1" max="<?= $stock ?>">
              <button type="button" data-qty="up">+</button>
            </div>
          </div>
        </div>
        <div class="pd-buy">
          <button class="btn btn-primary btn-lg js-add-cart" data-id="<?= (int)$p['id'] ?>" data-go="1">
            🛒 <?= te('এখনই অর্ডার করুন') ?>
          </button>
          <button class="btn btn-light btn-lg js-add-cart" data-id="<?= (int)$p['id'] ?>">
            <?= te('কার্টে রাখুন') ?></button>
        </div>
      <?php else: ?>
        <div class="alert alert-warning"><?= te('পণ্যটি এখন স্টকে নেই। স্টকে আসলে জানতে কল করুন') ?>:
          <?= num(setting('site_phone')) ?></div>
      <?php endif; ?>

      <div class="pd-trust">
        <div>🚚 <span><?= e(setting('delivery_note', 'ঢাকার ভিতরে ২৪-৪৮ ঘণ্টা, ঢাকার বাইরে ২-৪ দিনে ডেলিভারি')) ?></span></div>
        <div>💵 <span><?= te('ক্যাশ অন ডেলিভারি — পণ্য হাতে পেয়ে টাকা পরিশোধ করুন') ?></span></div>
        <div>🔄 <span><?= e(setting('return_note', 'পণ্যে সমস্যা থাকলে ৭ দিনের মধ্যে রিটার্ন/রিপ্লেস')) ?></span></div>
        <div>☎ <span><?= te('অর্ডারে সমস্যা? কল করুন') ?> <b><?= num(setting('site_phone')) ?></b></span></div>
      </div>
    </div>
  </div>

  <?php if ($p['description']): ?>
    <div class="pd-desc">
      <h3><?= te('প্রোডাক্টের বিস্তারিত বিবরণ') ?></h3>
      <?= $p['description'] ?>
    </div>
  <?php endif; ?>

  <?php if ($related): ?>
    <section class="section" style="margin-top:34px">
      <div class="section-head"><h2><?= te('সম্পর্কিত প্রোডাক্ট') ?></h2></div>
      <div class="product-grid">
        <?php foreach ($related as $rp) { $p_backup = $p; $p = $rp;
              include __DIR__ . '/includes/product-card.php'; $p = $p_backup; } ?>
      </div>
    </section>
  <?php endif; ?>
</div>

<script type="application/ld+json">
<?= json_encode([
    '@context' => 'https://schema.org', '@type' => 'Product',
    'name' => $p['name'], 'image' => $meta_image ? [$meta_image] : [],
    'description' => $meta_description, 'sku' => $p['sku'],
    'offers' => [
        '@type' => 'Offer', 'url' => product_url($p['slug']),
        'priceCurrency' => 'BDT', 'price' => (string)$price,
        'availability' => $stock > 0 ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock',
    ],
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>
</script>
<?= track_event('ViewContent', ['content_ids' => [(string)$p['id']], 'content_name' => $p['name'],
      'value' => $price, 'currency' => 'BDT']) ?>
<?php include __DIR__ . '/includes/footer.php'; ?>
