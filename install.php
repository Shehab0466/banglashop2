<?php
/**
 * ওয়েব ইনস্টলার — ডাটাবেজ তৈরি, অ্যাডমিন অ্যাকাউন্ট ও ডেমো ডাটা
 * ইনস্টল শেষ হলে এই ফাইলটি সার্ভার থেকে ডিলিট করে দিন।
 */
session_start();
error_reporting(E_ALL);
ini_set('display_errors', '1');
date_default_timezone_set('Asia/Dhaka');
define('BS_ROOT', __DIR__);

$lock = __DIR__ . '/config/installed.lock';
$cfg  = __DIR__ . '/config/config.php';
$done = is_file($lock) && is_file($cfg);
$err  = [];
$ok   = false;

if (!$done && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $host  = trim((string)($_POST['db_host'] ?? 'localhost'));
    $name  = trim((string)($_POST['db_name'] ?? ''));
    $user  = trim((string)($_POST['db_user'] ?? ''));
    $pass  = (string)($_POST['db_pass'] ?? '');
    $site  = trim((string)($_POST['site_name'] ?? '')) ?: 'বাংলা শপ';
    $phone = trim((string)($_POST['site_phone'] ?? ''));
    $aname = trim((string)($_POST['admin_name'] ?? '')) ?: 'অ্যাডমিন';
    $amail = trim((string)($_POST['admin_email'] ?? ''));
    $apass = (string)($_POST['admin_pass'] ?? '');

    if ($name === '' || $user === '')                            { $err[] = 'ডাটাবেজের নাম ও ইউজারনেম দিন।'; }
    if (!filter_var($amail, FILTER_VALIDATE_EMAIL))              { $err[] = 'অ্যাডমিনের সঠিক ইমেইল দিন।'; }
    if (strlen($apass) < 6)                                     { $err[] = 'অ্যাডমিন পাসওয়ার্ড অন্তত ৬ অক্ষরের দিন।'; }
    if (!is_dir(__DIR__ . '/config') && !@mkdir(__DIR__ . '/config', 0755, true)) {
        $err[] = 'config ফোল্ডার তৈরি করা যাচ্ছে না।';
    }

    $pdo = null;
    if (!$err) {
        try {
            $pdo = new PDO("mysql:host=$host;dbname=$name;charset=utf8mb4", $user, $pass, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]);
            $pdo->exec("SET NAMES utf8mb4");
        } catch (Throwable $ex) {
            $err[] = 'ডাটাবেজে সংযোগ হয়নি: ' . $ex->getMessage();
        }
    }

    if (!$err && $pdo) {
        try {
            require __DIR__ . '/includes/schema.php';
            bs_install_schema($pdo);
            bs_install_seed($pdo, $site, $phone);
            require __DIR__ . '/includes/migrate.php';
            bs_migrate($pdo);

            $pdo->prepare("DELETE FROM admins WHERE email = ?")->execute([$amail]);
            $pdo->prepare("INSERT INTO admins (name, email, password, role, status, created_at)
                           VALUES (?,?,?,'admin',1,NOW())")
                ->execute([$aname, $amail, password_hash($apass, PASSWORD_DEFAULT)]);

            $out = "<?php\n"
                 . "/** ডাটাবেজ কনফিগারেশন — install.php দিয়ে তৈরি হয়েছে " . date('d/m/Y H:i') . " */\n\n"
                 . "define('DB_HOST', " . var_export($host, true) . ");\n"
                 . "define('DB_NAME', " . var_export($name, true) . ");\n"
                 . "define('DB_USER', " . var_export($user, true) . ");\n"
                 . "define('DB_PASS', " . var_export($pass, true) . ");\n\n"
                 . "// সাইটের ঠিকানা। খালি রাখলে অটোমেটিক ডিটেক্ট হবে\n"
                 . "define('BASE_URL', '');\n\n"
                 . "// লাইভ সাইটে সবসময় false রাখুন\n"
                 . "define('SITE_DEBUG', false);\n";
            if (@file_put_contents($cfg, $out) === false) {
                throw new Exception('config/config.php ফাইল লেখা যাচ্ছে না। config ফোল্ডারের পারমিশন 755 করুন।');
            }
            @file_put_contents($lock, date('c'));
            if (!is_dir(__DIR__ . '/uploads')) { @mkdir(__DIR__ . '/uploads', 0755, true); }
            $ok = true;
        } catch (Throwable $ex) {
            $err[] = 'ইনস্টল করা যায়নি: ' . $ex->getMessage();
        }
    }
}
$base = rtrim(str_replace('/install.php', '', $_SERVER['SCRIPT_NAME'] ?? ''), '/');
function v(string $k, string $d = ''): string
{
    return htmlspecialchars((string)($_POST[$k] ?? $d), ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="bn">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title>ইনস্টলেশন | বাংলা ই-কমার্স</title>
<link href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@400;500;600;700&display=swap" rel="stylesheet">
<style>
*{margin:0;padding:0;box-sizing:border-box}
body{font-family:'Hind Siliguri',sans-serif;background:linear-gradient(135deg,#0f9d58,#12203c);
  min-height:100vh;padding:30px 14px;color:#1f2937}
.wrap{max-width:720px;margin:0 auto}
.card{background:#fff;border-radius:16px;padding:30px;box-shadow:0 20px 50px rgba(0,0,0,.25)}
h1{font-size:25px;margin-bottom:6px;color:#111827}
.sub{color:#6b7280;margin-bottom:22px;line-height:1.8}
h3{font-size:16px;margin:22px 0 12px;padding-bottom:8px;border-bottom:2px solid #f1f5f9;color:#0f9d58}
label{display:block;font-weight:600;font-size:14px;margin-bottom:5px}
input{width:100%;padding:11px 13px;border:1.6px solid #e2e8f0;border-radius:9px;
  font-family:inherit;font-size:15px;margin-bottom:13px}
input:focus{outline:0;border-color:#0f9d58}
small{display:block;color:#6b7280;font-size:12.5px;margin:-9px 0 13px}
.two{display:grid;grid-template-columns:1fr 1fr;gap:14px}
button{width:100%;padding:14px;border:0;border-radius:10px;background:#0f9d58;color:#fff;
  font-family:inherit;font-size:16.5px;font-weight:700;cursor:pointer;margin-top:10px}
button:hover{background:#0c7f47}
.msg{padding:13px 16px;border-radius:10px;margin-bottom:16px;font-weight:500;line-height:1.8}
.bad{background:#fdecea;color:#a01b1b;border-left:4px solid #dc2626}
.good{background:#e7f8ef;color:#106b3f;border-left:4px solid #0f9d58}
.info{background:#eff6ff;color:#1e40af;border-left:4px solid #2563eb;font-size:14px}
.btn-a{display:block;text-align:center;padding:13px;border-radius:10px;background:#12203c;color:#fff;
  text-decoration:none;font-weight:700;margin-top:10px}
ol{margin:10px 0 0 20px;line-height:2}
code{background:#f1f5f9;padding:2px 6px;border-radius:5px;font-size:13px}
@media(max-width:600px){.two{grid-template-columns:1fr}.card{padding:20px}}
</style>
</head>
<body>
<div class="wrap"><div class="card">
<?php if ($done): ?>
  <h1>✅ সাইট ইনস্টল করা হয়ে গেছে</h1>
  <p class="sub">আবার ইনস্টল করতে চাইলে সার্ভার থেকে <code>config/installed.lock</code> এবং
    <code>config/config.php</code> ফাইল দুটি ডিলিট করুন।</p>
  <div class="msg bad">🔒 নিরাপত্তার জন্য এখনই <code>install.php</code> ফাইলটি ডিলিট করে দিন।</div>
  <a class="btn-a" href="<?= $base ?>/admin/login.php">অ্যাডমিন প্যানেলে যান →</a>
  <a class="btn-a" style="background:#0f9d58" href="<?= $base ?>/">ওয়েবসাইট দেখুন →</a>

<?php elseif ($ok): ?>
  <h1>🎉 অভিনন্দন! ইনস্টলেশন সম্পন্ন</h1>
  <p class="sub">আপনার ই-কমার্স সাইট এখন প্রস্তুত। ডেমো ক্যাটাগরি, প্রোডাক্ট, ডেলিভারি চার্জ ও পেজ যোগ করা হয়েছে —
    অ্যাডমিন প্যানেল থেকে নিজের মতো বদলে নিন।</p>
  <div class="msg bad">🔒 <b>এখনই করুন:</b> সার্ভার থেকে <code>install.php</code> ফাইলটি ডিলিট করে দিন।</div>
  <div class="msg info"><b>পরের ধাপগুলো:</b>
    <ol>
      <li>সেটিংস → জেনারেল: দোকানের নাম, লোগো, মোবাইল নাম্বার দিন</li>
      <li>সেটিংস → ডিজাইন: কালার ও ফন্ট পছন্দমতো বদলান</li>
      <li>ডেলিভারি চার্জ ঠিক করুন (ঢাকার ভিতরে / বাইরে)</li>
      <li>ডেমো প্রোডাক্ট ডিলিট করে নিজের পণ্য যোগ করুন</li>
      <li>সেটিংস → ট্র্যাকিং: ফেসবুক পিক্সেল বসান</li>
    </ol>
  </div>
  <a class="btn-a" href="<?= $base ?>/admin/login.php">অ্যাডমিন প্যানেলে লগইন করুন →</a>

<?php else: ?>
  <h1>🛍 বাংলা ই-কমার্স ইনস্টলেশন</h1>
  <p class="sub">cPanel থেকে একটি MySQL ডাটাবেজ ও ইউজার তৈরি করে নিচের তথ্যগুলো দিন।
    সবকিছু অটোমেটিক সেট হয়ে যাবে — মাত্র একবারই করতে হবে।</p>
  <?php foreach ($err as $e): ?><div class="msg bad">⚠ <?= htmlspecialchars($e, ENT_QUOTES, 'UTF-8') ?></div><?php endforeach; ?>
  <div class="msg info">💡 cPanel → <b>MySQL Databases</b> থেকে ডাটাবেজ বানিয়ে ইউজারকে
    <b>ALL PRIVILEGES</b> দিয়ে যোগ করুন। নাম সাধারণত <code>cpaneluser_shop</code> এমন হয়।</div>

  <form method="post">
    <h3>১. ডাটাবেজের তথ্য</h3>
    <label>ডাটাবেজ হোস্ট</label>
    <input type="text" name="db_host" value="<?= v('db_host', 'localhost') ?>" required>
    <small>শেয়ার্ড হোস্টিংয়ে প্রায় সবসময় <b>localhost</b> হয়</small>
    <label>ডাটাবেজের নাম</label>
    <input type="text" name="db_name" value="<?= v('db_name') ?>" required placeholder="cpaneluser_shop">
    <div class="two">
      <div><label>ডাটাবেজ ইউজারনেম</label>
        <input type="text" name="db_user" value="<?= v('db_user') ?>" required></div>
      <div><label>ডাটাবেজ পাসওয়ার্ড</label>
        <input type="text" name="db_pass" value="<?= v('db_pass') ?>"></div>
    </div>

    <h3>২. দোকানের তথ্য</h3>
    <div class="two">
      <div><label>দোকানের নাম</label>
        <input type="text" name="site_name" value="<?= v('site_name', 'বাংলা শপ') ?>" required></div>
      <div><label>মোবাইল নাম্বার</label>
        <input type="text" name="site_phone" value="<?= v('site_phone') ?>" placeholder="01XXXXXXXXX"></div>
    </div>

    <h3>৩. অ্যাডমিন অ্যাকাউন্ট</h3>
    <label>আপনার নাম</label>
    <input type="text" name="admin_name" value="<?= v('admin_name') ?>" required>
    <label>ইমেইল (লগইনের জন্য)</label>
    <input type="email" name="admin_email" value="<?= v('admin_email') ?>" required>
    <label>পাসওয়ার্ড</label>
    <input type="text" name="admin_pass" value="<?= v('admin_pass') ?>" required minlength="6">
    <small>অন্তত ৬ অক্ষর — শক্তিশালী পাসওয়ার্ড দিন এবং মনে রাখুন</small>

    <button type="submit">🚀 ইনস্টল শুরু করুন</button>
  </form>
<?php endif; ?>
</div></div>
</body>
</html>
