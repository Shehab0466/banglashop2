<?php
/** হোমপেজ */
require __DIR__ . '/includes/init.php';

$meta_title       = setting('home_meta_title', '');
$meta_description = setting('meta_description', setting('site_tagline', ''));

/* ---------------------------------------------------------------
   হোম সেকশন বিল্ডার — অ্যাডমিন প্যানেল → 🧩 হোম সেকশন থেকে চালু করলে
   হোমপেজের প্রতিটি সেকশন সেখান থেকেই এডিট / যোগ / মুছে ফেলা যায়।
   বন্ধ থাকলে নিচের পুরোনো (ডিফল্ট) লেআউটই দেখাবে।
---------------------------------------------------------------- */
$hsBuilt = (setting('home_builder', '0') === '1' && function_exists('hs_all')) ? hs_all(true) : [];

if (!$hsBuilt):

$topMode  = setting('home_top_mode', 'hero');           // hero | slider
$sliders  = [];
if ($topMode === 'slider') {
    $sliders = all("SELECT * FROM sliders WHERE status = 1 ORDER BY sort_order, id");
    if (!$sliders) { $topMode = 'hero'; }               // স্লাইড না থাকলে হিরো দেখাবে
}

$featured = all("SELECT p.*, c.name AS category_name FROM products p
                 LEFT JOIN categories c ON c.id = p.category_id
                 WHERE p.status = 1 AND p.is_featured = 1
                 ORDER BY p.id DESC LIMIT 10");
$latest   = all("SELECT p.*, c.name AS category_name FROM products p
                 LEFT JOIN categories c ON c.id = p.category_id
                 WHERE p.status = 1 ORDER BY p.id DESC LIMIT 12");
$cats     = all("SELECT c.*, (SELECT COUNT(*) FROM products p WHERE p.category_id = c.id AND p.status = 1) AS pcount
                 FROM categories c WHERE c.status = 1 ORDER BY c.sort_order, c.name LIMIT 16");
$popular  = all("SELECT p.*, c.name AS category_name FROM products p
                 LEFT JOIN categories c ON c.id = p.category_id
                 WHERE p.status = 1 ORDER BY p.views DESC, p.id DESC LIMIT 10");

/* দ্বিতীয় প্রোডাক্ট সেকশন (ক্যারোসেল) */
$sec2 = [];
if (setting('sec2_enabled', '1') === '1') {
    $lim = max(4, min(20, (int)setting('sec2_limit', '12')));
    $ord = "p.id DESC";
    $whr = "p.status = 1";
    switch (setting('sec2_type', 'discount')) {
        case 'discount': $whr .= " AND p.sale_price > 0 AND p.sale_price < p.price";
                         $ord  = "(p.price - p.sale_price) DESC"; break;
        case 'popular':  $ord  = "p.views DESC, p.id DESC"; break;
        case 'featured': $whr .= " AND p.is_featured = 1"; break;
    }
    $sec2 = all("SELECT p.*, c.name AS category_name FROM products p
                 LEFT JOIN categories c ON c.id = p.category_id
                 WHERE $whr ORDER BY $ord LIMIT " . $lim);
}

/* অফার সেকশনের কাউন্টডাউন টাইমার (অ্যাডমিন প্যানেল থেকে সেট করা যায়) */
$cdEnd = 0;
if ($sec2 && setting('sec2_countdown', '1') === '1') {
    if (setting('sec2_countdown_mode', 'date') === 'daily') {
        /* প্রতিদিন/প্রতি X ঘণ্টায় টাইমার নিজে থেকেই আবার শুরু হয় */
        $cyc   = max(1, min(720, (int)setting('sec2_countdown_hours', '24'))) * 3600;
        $cdEnd = time() + ($cyc - (time() % $cyc));
    } else {
        $cdEnd = (int)strtotime((string)setting('sec2_countdown_at', ''));
        if ($cdEnd < time() + 5) { $cdEnd = 0; }    // সময় শেষ → টাইমার দেখাবে না
    }
}

endif; // বিল্ডার বন্ধ থাকলে যেসব ডাটা লাগে

/* সাইট "জীবন্ত" দেখানোর জন্য সত্যিকারের সাম্প্রতিক অর্ডার */
$liveFeed = [];
if (setting('live_effects', '1') === '1') {
    foreach (all("SELECT o.city, o.created_at, (SELECT oi.name FROM order_items oi
                    WHERE oi.order_id = o.id ORDER BY oi.id LIMIT 1) AS pname
                  FROM orders o WHERE o.status NOT IN ('cancelled')
                  ORDER BY o.id DESC LIMIT 12") as $lo) {
        if (empty($lo['pname'])) { continue; }
        $liveFeed[] = ['city' => $lo['city'] !== '' ? $lo['city'] : 'বাংলাদেশ',
                       'name' => excerpt((string)$lo['pname'], 34)];
    }
}

include __DIR__ . '/includes/header.php';
?>
<?php if ($hsBuilt): /* ---------- অ্যাডমিন প্যানেল থেকে সাজানো সেকশনগুলো ---------- */ ?>
  <?php hs_render_all(); ?>
<?php else: ?>
<?php if ($topMode === 'slider'): ?>
<section class="hs" id="homeSlider" data-autoplay="<?= setting('slider_autoplay', '1') === '1' ? '1' : '0' ?>"
         data-speed="<?= (int)setting('slider_speed', '5000') ?>">
  <div class="hs-track">
    <?php foreach ($sliders as $i => $s): ?>
      <div class="hs-item<?= $i === 0 ? ' on' : '' ?>" data-i="<?= (int)$i ?>">
        <?php if ($s['image']): ?>
          <img class="hs-bg" src="<?= e(upload_url($s['image'])) ?>" alt="<?= e($s['title']) ?>"
               <?= $i === 0 ? '' : 'loading="lazy"' ?>>
        <?php endif; ?>
        <span class="hs-shade" style="opacity:<?= max(0, min(90, (int)$s['overlay'])) / 100 ?>"></span>
        <div class="container hs-in al-<?= e($s['text_align'] ?: 'left') ?>">
          <div class="hs-txt">
            <?php if ($s['badge']): ?><span class="hs-badge"><?= e($s['badge']) ?></span><?php endif; ?>
            <?php if ($s['title']): ?><h2><?= e($s['title']) ?></h2><?php endif; ?>
            <?php if ($s['subtitle']): ?><p><?= e($s['subtitle']) ?></p><?php endif; ?>
            <?php if ($s['btn_text']): ?>
              <a class="btn btn-secondary btn-lg pulse"
                 href="<?= e($s['btn_link'] ?: base_url('shop.php')) ?>"><?= e($s['btn_text']) ?></a>
            <?php endif; ?>
          </div>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
  <?php if (count($sliders) > 1): ?>
    <button class="hs-nav prev" type="button" aria-label="আগের">‹</button>
    <button class="hs-nav next" type="button" aria-label="পরের">›</button>
    <div class="hs-dots">
      <?php foreach ($sliders as $i => $s): ?>
        <button type="button" class="<?= $i === 0 ? 'on' : '' ?>" data-go="<?= (int)$i ?>"></button>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</section>
<?php else: ?>
<section class="hero">
  <span class="hero-blob b1"></span><span class="hero-blob b2"></span>
  <div class="container hero-in">
    <div class="hero-txt">
      <span class="hero-tag">✨ <?= e(setting('site_tagline', t('ক্যাশ অন ডেলিভারি'))) ?></span>
      <h1><?= e(setting('hero_title', 'সেরা পণ্য, সেরা দামে — সারা দেশে ডেলিভারি')) ?></h1>
      <p><?= e(setting('hero_subtitle', '১০০% অরিজিনাল প্রোডাক্ট। ক্যাশ অন ডেলিভারি সুবিধা। পণ্য হাতে পেয়ে টাকা দিন।')) ?></p>
      <div class="hero-btns">
        <a class="btn btn-secondary btn-lg pulse" href="<?= e(setting('hero_btn_link') ?: base_url('shop.php')) ?>">
          <?= e(setting('hero_btn_text', t('এখনই কিনুন'))) ?></a>
        <?php if (setting('site_phone')): ?>
          <a class="btn btn-ghost btn-lg" href="tel:<?= e(setting('site_phone')) ?>">
            ☎ <?= num(setting('site_phone')) ?></a>
        <?php endif; ?>
      </div>
      <div class="hero-badges">
        <div>🚚 <?= te('দ্রুত ডেলিভারি') ?></div>
        <div>💵 <?= te('ক্যাশ অন ডেলিভারি') ?></div>
        <div>🔄 <?= te('সহজ রিটার্ন') ?></div>
      </div>
    </div>
    <?php if (setting('hero_image')): ?>
      <div class="hero-img float-y">
        <img src="<?= e(upload_url(setting('hero_image'))) ?>" alt="<?= e(setting('site_name')) ?>">
      </div>
    <?php endif; ?>
  </div>
</section>
<?php endif; ?>
<?php if (setting('live_effects', '1') === '1'): ?>
<div class="ticker">
  <div class="tk-track">
    <?php for ($r = 0; $r < 2; $r++): ?>
      <span>🚚 <?= te('সারা দেশে ডেলিভারি') ?></span>
      <span>💵 <?= te('ক্যাশ অন ডেলিভারি') ?></span>
      <span>✅ <?= te('১০০% অরিজিনাল') ?></span>
      <span>🔄 <?= te('সহজ রিটার্ন') ?></span>
      <?php if (setting('promo_text')): ?><span>🎁 <?= e(setting('promo_text')) ?></span><?php endif; ?>
      <?php if (setting('site_phone')): ?>
        <span>☎ <?= te('কল করুন') ?>: <?= num(setting('site_phone')) ?></span>
      <?php endif; ?>
    <?php endfor; ?>
  </div>
</div>
<?php endif; ?>

<div class="container">
  <div class="features">
    <div class="feature reveal"><span class="fi">🚚</span><div><b><?= te('দ্রুত ডেলিভারি') ?></b>
      <span><?= te('২৪-৪৮ ঘন্টায় ঢাকায়') ?></span></div></div>
    <div class="feature reveal"><span class="fi">💵</span><div><b><?= te('ক্যাশ অন ডেলিভারি') ?></b>
      <span><?= te('পণ্য হাতে পেয়ে টাকা দিন') ?></span></div></div>
    <div class="feature reveal"><span class="fi">✅</span><div><b><?= te('১০০% অরিজিনাল') ?></b>
      <span><?= te('গ্যারান্টি সহ পণ্য') ?></span></div></div>
    <div class="feature reveal"><span class="fi">☎</span><div><b>২৪/৭ <?= te('যোগাযোগ') ?></b>
      <span><?= num(setting('site_phone', '')) ?></span></div></div>
  </div>

  <?php if ($cats): ?>
  <section class="section">
    <div class="section-head">
      <div><h2><?= te('ক্যাটাগরি অনুযায়ী কিনুন') ?></h2>
        <small><?= te('পছন্দের ক্যাটাগরি থেকে সরাসরি পণ্য দেখুন') ?></small></div>
      <a href="<?= base_url('shop.php') ?>"><?= te('সব দেখুন') ?> →</a>
    </div>
    <?php if (setting('cats_carousel', '1') === '1'): ?>
      <?php /* ক্যাটাগরি অটোমেটিক ডান → বাম স্লাইড করে (মাউস রাখলে থেমে যায়) */ ?>
      <div class="cat-marquee" data-marquee
           style="--cm-speed:<?= max(12, min(90, (int)setting('cats_speed', '28'))) ?>s">
        <div class="cm-fade l"></div>
        <div class="cm-track">
          <?php for ($rep = 0; $rep < 2; $rep++): ?>
            <?php foreach ($cats as $c): ?>
              <a class="cat-card prem" href="<?= e(category_url($c['slug'])) ?>"
                 <?= $rep ? 'aria-hidden="true" tabindex="-1"' : '' ?>>
                <span class="cc-shine"></span>
                <span class="cc-pic">
                  <?php if ($c['image']): ?>
                    <img src="<?= e(upload_url($c['image'])) ?>" alt="<?= e(tf($c, 'name')) ?>" loading="lazy">
                  <?php else: ?><i class="cc-ph">🏷</i><?php endif; ?>
                </span>
                <b><?= e(tf($c, 'name')) ?></b>
                <small><?= num($c['pcount']) ?> <?= te('টি পণ্য') ?></small>
                <span class="cc-go">→</span>
              </a>
            <?php endforeach; ?>
          <?php endfor; ?>
        </div>
        <div class="cm-fade r"></div>
      </div>
    <?php else: ?>
      <div class="cat-grid">
        <?php foreach ($cats as $c): ?>
          <a class="cat-card reveal" href="<?= e(category_url($c['slug'])) ?>">
            <?php if ($c['image']): ?>
              <img src="<?= e(upload_url($c['image'])) ?>" alt="<?= e(tf($c, 'name')) ?>" loading="lazy">
            <?php else: ?><div class="ph">🏷</div><?php endif; ?>
            <b><?= e(tf($c, 'name')) ?></b>
            <small><?= num($c['pcount']) ?> <?= te('টি পণ্য') ?></small>
          </a>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </section>
  <?php endif; ?>

  <?php if ($featured): ?>
  <section class="section">
    <div class="section-head">
      <div><h2><?= te('ফিচার্ড পণ্য') ?></h2><small><?= te('আমাদের বাছাই করা সেরা পণ্যগুলো') ?></small></div>
      <a href="<?= base_url('shop.php') ?>"><?= te('সব দেখুন') ?> →</a>
    </div>
    <div class="product-grid">
      <?php foreach ($featured as $p) { include __DIR__ . '/includes/product-card.php'; } ?>
    </div>
  </section>
  <?php endif; ?>

  <?php if ($sec2): ?>
  <section class="section sec-offer">
    <div class="section-head">
      <div><h2>🔥 <?= e(setting('sec2_title', t('এই সপ্তাহের সেরা অফার'))) ?></h2>
        <small><?= e(setting('sec2_subtitle', t('সীমিত সময়ের জন্য বিশেষ ছাড়ে পণ্যগুলো নিয়ে নিন'))) ?></small></div>
      <a href="<?= base_url('shop.php?sort=discount') ?>"><?= te('সব দেখুন') ?> →</a>
    </div>

    <?php if ($cdEnd > 0): ?>
      <?php $cdBn = (setting('bangla_digits', '1') === '1' && !is_en()) ? '1' : '0'; ?>
      <div class="cdown reveal" data-cdown data-end="<?= (int)$cdEnd ?>" data-bn="<?= $cdBn ?>">
        <span class="cd-ring"></span>
        <div class="cd-lead">
          <span class="cd-ic">⏳</span>
          <b><?= e(setting('sec2_countdown_title', t('অফার শেষ হতে বাকি'))) ?></b>
          <?php if (setting('sec2_countdown_note')): ?>
            <small><?= e(setting('sec2_countdown_note')) ?></small>
          <?php endif; ?>
        </div>
        <div class="cd-boxes">
          <div class="cd-b"><i data-cd="d">০০</i><span><?= te('দিন') ?></span></div>
          <em>:</em>
          <div class="cd-b"><i data-cd="h">০০</i><span><?= te('ঘণ্টা') ?></span></div>
          <em>:</em>
          <div class="cd-b"><i data-cd="m">০০</i><span><?= te('মিনিট') ?></span></div>
          <em>:</em>
          <div class="cd-b hot"><i data-cd="s">০০</i><span><?= te('সেকেন্ড') ?></span></div>
        </div>
        <div class="cd-done"><?= te('অফারের সময় শেষ হয়েছে') ?></div>
      </div>
    <?php endif; ?>

    <div class="bs-car" data-car
         <?= setting('sec2_autoslide', '1') === '1' ? 'data-auto="1"' : '' ?>
         data-auto-speed="<?= max(1200, min(15000, (int)setting('sec2_slide_speed', '3000'))) ?>">
      <button class="car-nav prev" type="button" aria-label="আগের">‹</button>
      <div class="car-track">
        <?php foreach ($sec2 as $p): ?>
          <div class="car-item"><?php include __DIR__ . '/includes/product-card.php'; ?></div>
        <?php endforeach; ?>
      </div>
      <button class="car-nav next" type="button" aria-label="পরের">›</button>
    </div>
  </section>
  <?php endif; ?>

  <?php if (setting('promo_text')): ?>
  <section class="section">
    <div class="promo-card reveal">
      <div>
        <h2><?= e(setting('promo_title', '🎉 বিশেষ অফার!')) ?></h2>
        <p><?= e(setting('promo_text')) ?></p>
      </div>
      <a class="btn btn-light btn-lg" href="<?= base_url('shop.php') ?>"><?= te('এখনই কিনুন') ?></a>
    </div>
  </section>
  <?php endif; ?>

  <section class="section">
    <div class="section-head">
      <div><h2><?= te('নতুন পণ্য') ?></h2><small><?= te('সদ্য যোগ হওয়া পণ্যগুলো দেখুন') ?></small></div>
      <a href="<?= base_url('shop.php') ?>"><?= te('সব দেখুন') ?> →</a>
    </div>
    <div class="product-grid">
      <?php foreach ($latest as $p) { include __DIR__ . '/includes/product-card.php'; } ?>
    </div>
  </section>

  <?php if ($popular): ?>
  <section class="section">
    <div class="section-head">
      <div><h2>⭐ <?= te('জনপ্রিয় পণ্য') ?></h2><small><?= te('সবচেয়ে বেশি দেখা হয়েছে যেসব পণ্য') ?></small></div>
    </div>
    <div class="bs-car" data-car>
      <button class="car-nav prev" type="button" aria-label="আগের">‹</button>
      <div class="car-track">
        <?php foreach ($popular as $p): ?>
          <div class="car-item"><?php include __DIR__ . '/includes/product-card.php'; ?></div>
        <?php endforeach; ?>
      </div>
      <button class="car-nav next" type="button" aria-label="পরের">›</button>
    </div>
  </section>
  <?php endif; ?>

  <?php if (setting('home_seo_text')): ?>
    <section class="card seo-box reveal"><?= setting('home_seo_text') ?></section>
  <?php endif; ?>
</div>
<?php endif; /* বিল্ডার বন্ধ থাকলে পুরোনো লেআউট */ ?>

<?php if ($liveFeed): ?>
<script>window.BS_LIVE = <?= json_encode($liveFeed, JSON_UNESCAPED_UNICODE) ?>;</script>
<?php endif; ?>
<?php include __DIR__ . '/includes/footer.php'; ?>

