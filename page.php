<?php
/** কাস্টম পেজ (About, Policy ইত্যাদি) */
require __DIR__ . '/includes/init.php';

$slug = trim((string)($_GET['slug'] ?? ''), " \t/");

/* সুন্দর URL সত্যিই কাজ করছে কি না — অ্যাডমিন সেটিংস পেজ এটি দিয়ে পরীক্ষা করে */
if ($slug === '__bs_check__') {
    header('Content-Type: text/plain; charset=UTF-8');
    echo 'BS_REWRITE_OK';
    exit;
}

$pg = bs_page_find($slug, (int)($_GET['id'] ?? 0));
if (!$pg) {
    http_response_code(404);
    $meta_title = 'পেজ পাওয়া যায়নি';
    $others = all("SELECT title, slug FROM pages WHERE status = 1 ORDER BY id LIMIT 12");
    include __DIR__ . '/includes/header.php';
    echo '<div class="container"><div class="card empty-box"><div class="em">😕</div>'
       . '<h3>পেজটি পাওয়া যায়নি</h3>';
    if ($others) {
        echo '<p class="muted">নিচের পেজগুলো দেখতে পারেন —</p><p class="pg-links">';
        foreach ($others as $o) {
            echo '<a class="btn btn-light btn-sm" href="' . e(page_url($o['slug'])) . '">'
               . e($o['title']) . '</a> ';
        }
        echo '</p>';
    }
    echo '<a class="btn btn-primary" href="' . base_url() . '">হোমে ফিরুন</a></div></div>';
    include __DIR__ . '/includes/footer.php';
    exit;
}
$meta_title       = $pg['meta_title'] ?: $pg['title'];
$meta_description = $pg['meta_description'] ?: excerpt($pg['content'], 160);
include __DIR__ . '/includes/header.php';
?>
<div class="page-head">
  <div class="container">
    <nav class="breadcrumb"><a href="<?= base_url() ?>">হোম</a> / <span><?= e($pg['title']) ?></span></nav>
    <h1><?= e($pg['title']) ?></h1>
  </div>
</div>
<div class="container">
  <article class="card">
    <?php if (trim(strip_tags((string)$pg['content'])) !== '' || strpos((string)$pg['content'], '<img') !== false): ?>
      <?= $pg['content'] ?>
    <?php else: ?>
      <p class="muted">এই পেজের লেখা এখনো যোগ করা হয়নি। অ্যাডমিন প্যানেল → পেজ থেকে লেখা যোগ করুন।</p>
    <?php endif; ?>
  </article>
</div>
<?php include __DIR__ . '/includes/footer.php'; ?>
