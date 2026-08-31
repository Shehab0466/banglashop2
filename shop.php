<?php
/** সব প্রোডাক্ট + ফিল্টার */
require __DIR__ . '/includes/init.php';

$per   = max(4, (int)setting('products_per_page', '12'));
$page  = max(1, (int)($_GET['page'] ?? 1));
$q     = trim((string)($_GET['q'] ?? ''));
$catId = (int)($_GET['cat'] ?? 0);
$sort  = (string)($_GET['sort'] ?? 'new');
$min   = (float)($_GET['min'] ?? 0);
$max   = (float)($_GET['max'] ?? 0);

$where = "p.status = 1";
$args  = [];
if ($q !== '') {
    $where .= " AND (p.name LIKE ? OR p.short_description LIKE ? OR p.sku LIKE ?)";
    $args[] = "%$q%"; $args[] = "%$q%"; $args[] = "%$q%";
}
if ($catId) { $where .= " AND p.category_id = ?"; $args[] = $catId; }
if ($min > 0) { $where .= " AND (CASE WHEN p.sale_price > 0 THEN p.sale_price ELSE p.price END) >= ?"; $args[] = $min; }
if ($max > 0) { $where .= " AND (CASE WHEN p.sale_price > 0 THEN p.sale_price ELSE p.price END) <= ?"; $args[] = $max; }

$orderMap = [
    'low'     => "(CASE WHEN p.sale_price > 0 THEN p.sale_price ELSE p.price END) ASC",
    'high'    => "(CASE WHEN p.sale_price > 0 THEN p.sale_price ELSE p.price END) DESC",
    'name'    => "p.name ASC",
    'popular' => "p.views DESC",
];
$order = isset($orderMap[$sort]) ? $orderMap[$sort] : "p.id DESC";

$total = (int)col("SELECT COUNT(*) FROM products p WHERE $where", $args);
$rows  = all("SELECT p.*, c.name AS category_name FROM products p
              LEFT JOIN categories c ON c.id = p.category_id
              WHERE $where ORDER BY $order LIMIT $per OFFSET " . (($page - 1) * $per), $args);

$meta_title = $q !== '' ? t('সার্চ') . ": $q" : t('সব প্রোডাক্ট');
$cats = all("SELECT c.*, (SELECT COUNT(*) FROM products p WHERE p.category_id=c.id AND p.status=1) pc
             FROM categories c WHERE c.status = 1 ORDER BY c.sort_order, c.name");

include __DIR__ . '/includes/header.php';
$qs = $_GET; unset($qs['page']);
$urlPattern = base_url('shop.php?' . http_build_query($qs + ['page' => '{p}']));
?>
<div class="page-head">
  <div class="container">
    <nav class="breadcrumb"><a href="<?= base_url() ?>"><?= te('হোম') ?></a> / <span><?= e($meta_title) ?></span></nav>
    <h1><?= e($meta_title) ?> <small class="muted" style="font-size:16px">(<?= nums($total) ?> <?= te('টি পণ্য') ?>)</small></h1>
  </div>
</div>

<div class="container">
  <form class="card" method="get" action="<?= base_url('shop.php') ?>"
        style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:12px;align-items:end;margin-bottom:22px">
    <div><label><?= te('খুঁজুন') ?></label><input type="text" name="q" value="<?= e($q) ?>"
      placeholder="<?= te('পণ্যের নাম') ?>"></div>
    <div><label><?= te('ক্যাটাগরি') ?></label>
      <select name="cat">
        <option value=""><?= te('সব ক্যাটাগরি') ?></option>
        <?php foreach ($cats as $c): ?>
          <option value="<?= (int)$c['id'] ?>" <?= $catId === (int)$c['id'] ? 'selected' : '' ?>>
            <?= e(tf($c, 'name')) ?> (<?= nums($c['pc']) ?>)
          </option>
        <?php endforeach; ?>
      </select>
    </div>
    <div><label><?= te('সর্বনিম্ন দাম') ?></label><input type="number" name="min" value="<?= $min ?: '' ?>" min="0"></div>
    <div><label><?= te('সর্বোচ্চ দাম') ?></label><input type="number" name="max" value="<?= $max ?: '' ?>" min="0"></div>
    <div><label><?= te('সাজান') ?></label>
      <select name="sort">
        <option value="new" <?= $sort === 'new' ? 'selected' : '' ?>><?= te('নতুন আগে') ?></option>
        <option value="low" <?= $sort === 'low' ? 'selected' : '' ?>><?= te('দাম: কম থেকে বেশি') ?></option>
        <option value="high" <?= $sort === 'high' ? 'selected' : '' ?>><?= te('দাম: বেশি থেকে কম') ?></option>
        <option value="popular" <?= $sort === 'popular' ? 'selected' : '' ?>><?= te('জনপ্রিয়') ?></option>
        <option value="name" <?= $sort === 'name' ? 'selected' : '' ?>><?= te('নাম অনুযায়ী') ?></option>
      </select>
    </div>
    <div><button class="btn btn-primary btn-block" type="submit"><?= te('ফিল্টার করুন') ?></button></div>
  </form>

  <?php if ($rows): ?>
    <div class="product-grid">
      <?php foreach ($rows as $p) { include __DIR__ . '/includes/product-card.php'; } ?>
    </div>
    <?= pagination($total, $per, $page, $urlPattern) ?>
  <?php else: ?>
    <div class="card empty-box">
      <div class="em">🔍</div>
      <h3><?= te('কোনো প্রোডাক্ট পাওয়া যায়নি') ?></h3>
      <p class="muted"><?= te('অন্য কিছু লিখে খুঁজে দেখুন অথবা সব প্রোডাক্ট দেখুন।') ?></p>
      <a class="btn btn-primary" href="<?= base_url('shop.php') ?>"><?= te('সব প্রোডাক্ট') ?></a>
    </div>
  <?php endif; ?>
</div>
<?php include __DIR__ . '/includes/footer.php'; ?>
