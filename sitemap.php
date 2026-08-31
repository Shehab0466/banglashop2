<?php
/** XML সাইটম্যাপ (গুগল সার্চ কনসোলে দিন: yourdomain.com/sitemap.php) */
require __DIR__ . '/includes/init.php';
header('Content-Type: application/xml; charset=utf-8');
echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
?>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
  <url><loc><?= e(base_url()) ?></loc><priority>1.0</priority><changefreq>daily</changefreq></url>
  <url><loc><?= e(base_url('shop.php')) ?></loc><priority>0.9</priority><changefreq>daily</changefreq></url>
<?php foreach (all("SELECT slug FROM categories WHERE status = 1") as $c): ?>
  <url><loc><?= e(category_url($c['slug'])) ?></loc><priority>0.8</priority><changefreq>weekly</changefreq></url>
<?php endforeach; ?>
<?php foreach (all("SELECT slug, updated_at, created_at FROM products WHERE status = 1") as $p): ?>
  <url>
    <loc><?= e(product_url($p['slug'])) ?></loc>
    <lastmod><?= date('Y-m-d', strtotime($p['updated_at'] ?: $p['created_at'])) ?></lastmod>
    <priority>0.7</priority><changefreq>weekly</changefreq>
  </url>
<?php endforeach; ?>
<?php foreach (all("SELECT slug FROM pages WHERE status = 1") as $pg): ?>
  <url><loc><?= e(page_url($pg['slug'])) ?></loc><priority>0.5</priority><changefreq>monthly</changefreq></url>
<?php endforeach; ?>
</urlset>
