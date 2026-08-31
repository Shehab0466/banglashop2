<?php
/** ক্যাটাগরি পেজ */
require __DIR__ . '/includes/init.php';

$slug = (string)($_GET['slug'] ?? '');
$cat  = one("SELECT * FROM categories WHERE slug = ? AND status = 1", [$slug]);
if (!$cat) {
    http_response_code(404);
    $meta_title = t('ক্যাটাগরি পাওয়া যায়নি');
    include __DIR__ . '/includes/header.php';
    echo '<div class="container"><div class="card empty-box"><div class="em">😕</div>
          <h3>' . te('ক্যাটাগরিটি পাওয়া যায়নি') . '</h3>
          <a class="btn btn-primary" href="' . base_url('shop.php') . '">' . te('সব প্রোডাক্ট দেখুন') . '</a></div></div>';
    include __DIR__ . '/includes/footer.php';
    exit;
}

$per  = max(4, (int)setting('products_per_page', '12'));
$page = max(1, (int)($_GET['page'] ?? 1));
$sort = (string)($_GET['sort'] ?? 'new');
$orderMap = [
    'low'     => "(CASE WHEN sale_price > 0 THEN sale_price ELSE price END) ASC",
    'high'    => "(CASE WHEN sale_price > 0 THEN sale_price ELSE price END) DESC",
    'popular' => "views DESC",
];
$order = isset($orderMap[$sort]) ? $orderMap[$sort] : "id DESC";

$total = (int)col("SELECT COUNT(*) FROM products WHERE status = 1 AND category_id = ?", [$cat['id']]);
$rows  = all("SELECT * FROM products WHERE status = 1 AND category_id = ?
              ORDER BY $order LIMIT $per OFFSET " . (($page - 1) * $per), [$cat['id']]);

$meta_title       = $cat['meta_title'] ?: tf($cat, 'name');
$meta_description = $cat['meta_description'] ?: excerpt($cat['description'], 160);
$meta_image       = $cat['image'] ? upload_url($cat['image']) : '';

include __DIR__ . '/includes/header.php';
$urlPattern = category_url($cat['slug']) . (pretty() ? '?' : '&') . 'sort=' . rawurlencode($sort) . '&page={p}';
?>
<div class="page-head">
  <div class="container">
    <nav class="breadcrumb">
      <a href="<?= base_url() ?>"><?= te('হোম') ?></a> /
      <a href="<?= base_url('shop.php') ?>"><?= te('শপ') ?></a> / <span><?= e(tf($cat, 'name')) ?></span>
    </nav>
    <h1><?= e(tf($cat, 'name')) ?>
      <small class="muted" style="font-size:16px">(<?= nums($total) ?> <?= te('টি পণ্য') ?>)</small></h1>
  </div>
</div>

<div class="container">
  <?php if ($cat['description']): ?>
    <div class="card" style="margin-bottom:20px"><?= nl2br(e(tf($cat, 'description'))) ?></div>
  <?php endif; ?>

  <form method="get" style="display:flex;gap:10px;justify-content:flex-end;margin-bottom:18px;align-items:center">
    <?php if (!pretty()): ?><input type="hidden" name="slug" value="<?= e($cat['slug']) ?>"><?php endif; ?>
    <label style="margin:0"><?= te('সাজান') ?>:</label>
    <select name="sort" onchange="this.form.submit()" style="max-width:220px">
      <option value="new" <?= $sort === 'new' ? 'selected' : '' ?>><?= te('নতুন আগে') ?></option>
      <option value="low" <?= $sort === 'low' ? 'selected' : '' ?>><?= te('দাম: কম থেকে বেশি') ?></option>
      <option value="high" <?= $sort === 'high' ? 'selected' : '' ?>><?= te('দাম: বেশি থেকে কম') ?></option>
      <option value="popular" <?= $sort === 'popular' ? 'selected' : '' ?>><?= te('জনপ্রিয়') ?></option>
    </select>
  </form>

  <?php if ($rows): ?>
    <div class="product-grid">
      <?php foreach ($rows as $p) {
          $p['category_name'] = tf($cat, 'name');
          include __DIR__ . '/includes/product-card.php';
      } ?>
    </div>
    <?= pagination($total, $per, $page, $urlPattern) ?>
  <?php else: ?>
    <div class="card empty-box"><div class="em">📦</div>
      <h3><?= te('এই ক্যাটাগরিতে এখনো কোনো পণ্য যোগ করা হয়নি') ?></h3>
      <a class="btn btn-primary" href="<?= base_url('shop.php') ?>"><?= te('অন্য পণ্য দেখুন') ?></a></div>
  <?php endif; ?>
</div>
<?php include __DIR__ . '/includes/footer.php'; ?>
