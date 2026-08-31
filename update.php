<?php
/**
 * সাইট আপডেটার — নতুন ফাইল আপলোড করার পর একবার চালালেই
 * ডাটাবেজে নতুন টেবিল/কলাম যোগ হয়ে যায়।
 * (সাইট এমনিতেও অটোমেটিক আপডেট হয়, এটি শুধু নিশ্চিত করার জন্য।)
 */
require __DIR__ . '/admin/inc/auth.php';
require_admin();

$log = [];
$done = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_guard();
    $log  = bs_migrate(db());
    settings_all(true);
    $done = true;
}
$cur = setting('db_version', '0');
?>
<!DOCTYPE html>
<html lang="bn">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title>সাইট আপডেট</title>
<link href="<?= e(theme_fonts_link()) ?>" rel="stylesheet">
<style>
body{font-family:'Hind Siliguri',sans-serif;background:#0f172a;color:#e2e8f0;margin:0;padding:40px 16px;line-height:1.9}
.card{max-width:680px;margin:0 auto;background:#152238;border:1px solid #22314d;border-radius:18px;padding:28px 30px}
h1{margin:0 0 6px;font-size:23px;color:#fff}
.mut{color:#94a3b8;font-size:15px}
.v{display:inline-block;background:#1e3a5f;color:#7dd3fc;padding:3px 12px;border-radius:20px;font-size:14px}
.btn{display:inline-block;margin-top:18px;background:linear-gradient(135deg,#0f9d58,#0b7a44);color:#fff;
border:0;padding:14px 30px;border-radius:12px;font:inherit;font-size:17px;cursor:pointer;text-decoration:none}
.btn.alt{background:#22314d}
ul{padding-left:20px}li{margin:6px 0;font-size:15px}
.ok{background:#064e3b;border:1px solid #0f9d58;padding:14px 18px;border-radius:12px;margin:16px 0}
.err{color:#fca5a5}
</style>
</head>
<body>
<div class="card">
  <h1>🚀 সাইট আপডেট</h1>
  <p class="mut">বর্তমান ডাটাবেজ ভার্সন: <span class="v"><?= e($cur) ?></span> &nbsp;
     নতুন ভার্সন: <span class="v"><?= e(BS_DB_VERSION) ?></span></p>

  <?php if ($done): ?>
    <div class="ok">✅ আপডেট সম্পন্ন হয়েছে।</div>
    <ul>
      <?php foreach ($log as $l): ?>
        <li class="<?= strpos($l, 'ERROR') === 0 ? 'err' : '' ?>"><?= e($l) ?></li>
      <?php endforeach; ?>
    </ul>
    <a class="btn" href="<?= admin_url('index.php') ?>">অ্যাডমিন প্যানেলে যান</a>
    <a class="btn alt" href="<?= base_url() ?>">সাইট দেখুন</a>
  <?php else: ?>
    <p>নিচের বাটনে ক্লিক করলে নতুন ফিচারের টেবিল (স্লাইডার, ল্যান্ডিং পেজ, কুরিয়ার, ব্লক লিস্ট) ও
       নতুন কলামগুলো ডাটাবেজে যোগ হবে। পুরোনো কোনো ডাটা মুছে যাবে না।</p>
    <form method="post">
      <?= csrf_field() ?>
      <button class="btn" type="submit">আপডেট চালু করুন</button>
    </form>
  <?php endif; ?>
</div>
</body>
</html>
