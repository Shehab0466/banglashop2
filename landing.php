<?php
/** ল্যান্ডিং পেজ — প্রিমিয়াম অ্যানিমেটেড ওয়ান-পেজ অফার + সরাসরি অর্ডার ফর্ম */
require __DIR__ . '/includes/init.php';

$slug = (string)get_('slug');
$l    = landing_get($slug);
if (!$l) {
    http_response_code(404);
    die('<div style="font-family:sans-serif;padding:60px;text-align:center;line-height:2">
        <h2>পেজটি খুঁজে পাওয়া যায়নি</h2>
        <p><a href="' . e(base_url()) . '" style="color:#0f9d58">🏠 হোম পেজে ফিরে যান</a></p></div>');
}

$lid   = (int)$l['id'];
$pid   = (int)$l['product_id'];
$prod  = $pid ? one("SELECT * FROM products WHERE id = ? AND status = 1", [$pid]) : null;
$price = landing_price($l);
$old   = (float)$l['old_price'];
$feat  = landing_arr($l['features']);
$faq   = landing_arr($l['faq']);
$rev   = landing_arr($l['reviews']);
$gal   = landing_arr($l['gallery']);
$ships = shipping_methods();
$blocked = function_exists('visitor_blocked') ? visitor_blocked() : null;
$err = '';
$leadDone = false;
$qtyIn = 1;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_guard();
    $in = [
        'name'    => trim((string)post('name')),
        'phone'   => clean_phone((string)post('phone')),
        'email'   => '',
        'address' => trim((string)post('address')),
        'city'    => trim((string)post('city')),
        'division' => trim((string)post('division')),
        'note'    => trim((string)post('note')),
        'payment_method' => 'cod',
        'txn_id'  => '',
        'landing_id' => $lid,
    ];
    $qtyIn = max(1, (int)post('qty', 1));
    // জেলা দিলেই ডেলিভারি চার্জ অটোমেটিক — হাতে এলাকা বাছার দরকার নেই
    $shipId = 0;
    $ldInfo = $in['city'] !== '' ? bd_district_info($in['city']) : null;
    if ($ldInfo) {
        if ($in['division'] === '') { $in['division'] = $ldInfo['division']; }
        $sm = shipping_for_district($in['city']);
        if ($sm) { $shipId = (int)$sm['id']; }
    }

    $bk = function_exists('block_check') ? block_check($in['phone']) : null;
    if ($blocked || $bk) {
        $err = setting('fraud_block_msg', 'দুঃখিত, এই নাম্বার থেকে অর্ডার নেওয়া সম্ভব নয়। যোগাযোগ করুন।');
    } elseif ($in['name'] === '' || !valid_phone($in['phone']) || $in['address'] === '') {
        $err = 'নাম, সঠিক মোবাইল নাম্বার ও ঠিকানা — তিনটিই দিতে হবে।';
    } elseif (!$ldInfo) {
        $err = 'তালিকা থেকে আপনার বিভাগ ও জেলা নির্বাচন করুন।';
    } elseif ($prod) {
        if (setting('manage_stock', '1') === '1' && (int)$prod['stock'] <= 0) {
            $err = 'দুঃখিত, পণ্যটি এই মুহূর্তে স্টকে নেই।';
        } else {
            cart_clear();
            coupon_clear();
            cart_add($pid, $qtyIn, true);
            // ল্যান্ডিং পেজের অফার দাম থাকলে সেই দামেই অর্ডার হবে
            if ($price > 0 && abs($price - product_price($prod)) > 0.001) {
                cart_price_override($pid, $price);
            }
            if ($shipId > 0) { shipping_set($shipId); }
            list($oid, $ono) = create_order($in);
            if ($oid > 0) {
                q("UPDATE landing_pages SET orders_count = orders_count + 1 WHERE id = ?", [$lid]);
                if (function_exists('fraud_after_order')) { fraud_after_order($oid); }
                redirect(base_url('order-success.php?no=' . urlencode($ono)));
            }
            $err = (string)$ono;
        }
    } else {
        // প্রোডাক্ট ছাড়া ল্যান্ডিং পেজ — শুধু লিড সেভ হবে (একই সেশনের আগের লিড আপডেট হবে)
        $cart = json_encode([['name' => $l['title'], 'qty' => $qtyIn, 'price' => $price]],
                            JSON_UNESCAPED_UNICODE);
        $ip   = function_exists('bs_ip') ? bs_ip() : (string)($_SERVER['REMOTE_ADDR'] ?? '');
        $dev  = function_exists('bs_device_id') ? bs_device_id() : '';
        $ex   = one("SELECT id FROM incomplete_orders WHERE session_id = ?", [session_id()]);
        if ($ex) {
            q("UPDATE incomplete_orders SET name=?, phone=?, address=?, city=?, cart_json=?,
                  items_count=?, cart_total=?, ip=?, device_id=?, status='new', updated_at=NOW()
               WHERE id=?",
              [$in['name'], $in['phone'], $in['address'], $in['city'], $cart, $qtyIn,
               $price * $qtyIn, $ip, $dev, (int)$ex['id']]);
        } else {
            q("INSERT INTO incomplete_orders (session_id, token, name, phone, address, city, cart_json,
                  items_count, cart_total, ip, device_id, status, created_at, updated_at)
               VALUES (?,?,?,?,?,?,?,?,?,?,?, 'new', NOW(), NOW())",
              [session_id(), bin2hex(random_bytes(10)), $in['name'], $in['phone'], $in['address'],
               $in['city'], $cart, $qtyIn, $price * $qtyIn, $ip, $dev]);
        }
        q("UPDATE landing_pages SET orders_count = orders_count + 1 WHERE id = ?", [$lid]);
        $leadDone = true;
    }
} else {
    q("UPDATE landing_pages SET views = views + 1 WHERE id = ?", [$lid]);
}

list($c1, $c2) = landing_colors($l);
$tplKey = (string)$l['template'];
$hero   = $l['hero_image'] ? upload_url($l['hero_image']) : ($prod && $prod['image'] ? upload_url($prod['image']) : '');
$stock  = $prod ? (int)$prod['stock'] : 0;
$title  = $l['meta_title'] ?: ($l['headline'] ?: $l['title']);
$cd     = !empty($l['countdown_at']) ? strtotime((string)$l['countdown_at']) : 0;
$off    = ($old > $price && $old > 0) ? (int)round(($old - $price) / $old * 100) : 0;
$vid    = '';
if (!empty($l['video_url']) &&
    preg_match('~(?:youtu\.be/|v=|embed/|shorts/)([A-Za-z0-9_-]{6,})~', (string)$l['video_url'], $m)) {
    $vid = $m[1];
}
$dark   = in_array($tplKey, ['dark', 'neon'], true);
$phoneNo = (string)setting('site_phone', '');
$waNo    = preg_replace('/\D+/', '', (string)setting('whatsapp', $phoneNo));
?>
<!DOCTYPE html>
<html lang="bn">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?></title>
<?php if ($l['meta_description']): ?>
  <meta name="description" content="<?= e($l['meta_description']) ?>">
<?php endif; ?>
<meta property="og:title" content="<?= e($title) ?>">
<meta property="og:description" content="<?= e($l['meta_description'] ?: $l['subheadline']) ?>">
<?php if ($hero): ?><meta property="og:image" content="<?= e($hero) ?>"><?php endif; ?>
<meta property="og:type" content="product">
<meta name="robots" content="index,follow">
<link rel="canonical" href="<?= e(landing_url($l['slug'])) ?>">
<?php if (setting('favicon')): ?>
  <link rel="icon" href="<?= e(upload_url(setting('favicon'))) ?>">
<?php endif; ?>
<link href="<?= e(theme_fonts_link()) ?>" rel="stylesheet">
<?= tracking_head() ?>
<?= (string)$l['pixel_extra'] ?>
<style>
:root{
  --c1:<?= e($c1) ?>;--c2:<?= e($c2) ?>;
  --ink:<?= $dark ? '#f8fafc' : '#0f172a' ?>;
  --mut:<?= $dark ? '#a3adc2' : '#64748b' ?>;
  --bg:<?= $dark ? '#080c18' : '#ffffff' ?>;
  --card:<?= $dark ? 'rgba(255,255,255,.05)' : '#ffffff' ?>;
  --line:<?= $dark ? 'rgba(255,255,255,.12)' : '#e8ecf3' ?>;
  --soft:<?= $dark ? 'rgba(255,255,255,.04)' : '#f7f9fc' ?>;
  --rad:18px;
}
*{box-sizing:border-box;margin:0;padding:0}
html{scroll-behavior:smooth}
body{font-family:'<?= e(setting('body_font', 'Hind Siliguri')) ?>','Noto Sans Bengali',system-ui,sans-serif;
  background:var(--bg);color:var(--ink);line-height:1.75;overflow-x:hidden;
  -webkit-tap-highlight-color:transparent}
img{max-width:100%;display:block}
a{color:inherit;text-decoration:none}
.wrap{max-width:1080px;margin:0 auto;padding:0 16px}
.sec{padding:54px 0;position:relative}
h1,h2,h3{line-height:1.35;font-weight:800}
.h-t{font-size:26px;text-align:center;margin-bottom:6px}
.h-s{text-align:center;color:var(--mut);margin-bottom:26px;font-size:15px}
.grad{background:linear-gradient(100deg,var(--c1),var(--c2));-webkit-background-clip:text;
  background-clip:text;color:transparent;-webkit-text-fill-color:transparent}
/* ===== টপ বার ===== */
.tbar{position:sticky;top:0;z-index:40;backdrop-filter:blur(14px);
  background:<?= $dark ? 'rgba(8,12,24,.82)' : 'rgba(255,255,255,.86)' ?>;
  border-bottom:1px solid var(--line)}
.tbar .in{max-width:1080px;margin:0 auto;padding:10px 16px;display:flex;align-items:center;gap:12px}
.tbar b{font-size:17px}
.tbar .sp{flex:1}
.tbar .cl{padding:8px 14px;border-radius:99px;font-weight:700;font-size:14px;color:#fff;
  background:linear-gradient(100deg,var(--c1),var(--c2));box-shadow:0 8px 20px <?= e(hex_alpha($c1, .35)) ?>}
/* ===== হিরো ===== */
.hero{position:relative;overflow:hidden;padding:46px 0 34px}
.hero:before,.hero:after{content:'';position:absolute;border-radius:50%;filter:blur(60px);
  opacity:<?= $dark ? '.5' : '.32' ?>;animation:flt 9s ease-in-out infinite;z-index:0}
.hero:before{width:420px;height:420px;background:var(--c1);top:-160px;left:-120px}
.hero:after{width:380px;height:380px;background:var(--c2);bottom:-170px;right:-110px;animation-delay:-4s}
.hero .wrap{position:relative;z-index:1}
.hg{display:grid;grid-template-columns:1.05fr .95fr;gap:34px;align-items:center}
.badge{display:inline-flex;align-items:center;gap:7px;padding:7px 15px;border-radius:99px;
  font-size:13px;font-weight:700;color:#fff;background:linear-gradient(100deg,var(--c1),var(--c2));
  box-shadow:0 10px 26px <?= e(hex_alpha($c1, .4)) ?>;animation:pls 2.2s ease-in-out infinite}
h1.hl{font-size:38px;margin:14px 0 12px;letter-spacing:-.5px}
.sub{color:var(--mut);font-size:17px;max-width:520px}
.prc{display:flex;align-items:flex-end;gap:12px;margin:20px 0 6px;flex-wrap:wrap}
.prc .now{font-size:36px;font-weight:900;background:linear-gradient(100deg,var(--c1),var(--c2));
  -webkit-background-clip:text;background-clip:text;-webkit-text-fill-color:transparent;color:transparent}
.prc .old{text-decoration:line-through;color:var(--mut);font-size:20px;font-weight:600}
.prc .off{background:#dc2626;color:#fff;font-size:13px;font-weight:800;padding:4px 11px;
  border-radius:99px;box-shadow:0 6px 16px rgba(220,38,38,.35)}
.cta{display:inline-flex;align-items:center;justify-content:center;gap:9px;margin-top:16px;
  padding:16px 34px;border:0;border-radius:99px;font-size:18px;font-weight:800;color:#fff;cursor:pointer;
  font-family:inherit;background:linear-gradient(100deg,var(--c1),var(--c2));
  box-shadow:0 14px 34px <?= e(hex_alpha($c1, .45)) ?>;animation:bob 2.4s ease-in-out infinite;
  transition:transform .18s ease,box-shadow .18s ease}
.cta:hover{transform:translateY(-3px) scale(1.02);box-shadow:0 20px 44px <?= e(hex_alpha($c1, .55)) ?>}
.cta.wide{width:100%;animation:none}
.hpic{position:relative}
.hpic img{border-radius:26px;box-shadow:0 30px 70px <?= $dark ? 'rgba(0,0,0,.6)' : 'rgba(15,23,42,.18)' ?>;
  animation:flt 6s ease-in-out infinite}
.hpic .rib{position:absolute;top:14px;left:14px;background:#fff;color:#0f172a;font-weight:800;
  font-size:13px;padding:6px 13px;border-radius:99px;box-shadow:0 8px 20px rgba(0,0,0,.18)}
.trust{display:flex;gap:10px;flex-wrap:wrap;margin-top:20px}
.trust span{display:inline-flex;align-items:center;gap:6px;font-size:13px;font-weight:600;
  padding:7px 13px;border-radius:99px;background:var(--soft);border:1px solid var(--line)}
/* ===== কাউন্টডাউন ===== */
.cdn{background:linear-gradient(100deg,var(--c1),var(--c2));color:#fff;text-align:center;padding:18px 16px}
.cdn .lb{font-size:14px;font-weight:700;opacity:.95;margin-bottom:9px}
.cdd{display:flex;justify-content:center;gap:10px}
.cdd div{min-width:66px;background:rgba(255,255,255,.18);border:1px solid rgba(255,255,255,.28);
  border-radius:14px;padding:8px 6px;backdrop-filter:blur(6px)}
.cdd b{display:block;font-size:24px;font-weight:900;line-height:1.2}
.cdd small{font-size:11px;opacity:.9}
/* ===== ফিচার ===== */
.fgrid{display:grid;grid-template-columns:repeat(3,1fr);gap:14px}
.fi{display:flex;gap:12px;align-items:flex-start;padding:16px;border-radius:var(--rad);
  background:var(--card);border:1px solid var(--line);transition:transform .2s ease,box-shadow .2s ease}
.fi:hover{transform:translateY(-4px);box-shadow:0 16px 34px <?= e(hex_alpha($c1, .16)) ?>}
.fi i{flex:0 0 34px;height:34px;border-radius:11px;display:grid;place-items:center;font-style:normal;
  font-size:16px;color:#fff;background:linear-gradient(135deg,var(--c1),var(--c2))}
.fi span{font-weight:600;font-size:15px}
/* ===== গ্যালারি ও ভিডিও ===== */
.ggrid{display:grid;grid-template-columns:repeat(4,1fr);gap:12px}
.ggrid img{border-radius:14px;aspect-ratio:1/1;object-fit:cover;cursor:zoom-in;
  border:1px solid var(--line);transition:transform .2s ease}
.ggrid img:hover{transform:scale(1.04)}
.vid{position:relative;padding-top:56.25%;border-radius:var(--rad);overflow:hidden;
  box-shadow:0 20px 50px <?= $dark ? 'rgba(0,0,0,.55)' : 'rgba(15,23,42,.16)' ?>}
.vid iframe{position:absolute;inset:0;width:100%;height:100%;border:0}
/* ===== বর্ণনা ===== */
.body-html{background:var(--card);border:1px solid var(--line);border-radius:var(--rad);padding:22px;
  font-size:16px}
.body-html img{border-radius:12px;margin:10px 0}
.body-html h2,.body-html h3{margin:14px 0 8px}
.body-html ul,.body-html ol{padding-left:22px}
.body-html li{margin:4px 0}
/* ===== রিভিউ ===== */
.rgrid{display:grid;grid-template-columns:repeat(3,1fr);gap:14px}
.rv{padding:18px;border-radius:var(--rad);background:var(--card);border:1px solid var(--line);
  position:relative;overflow:hidden}
.rv:before{content:'”';position:absolute;top:-18px;right:10px;font-size:80px;font-weight:900;
  color:<?= e(hex_alpha($c1, .14)) ?>}
.rv .hd{display:flex;align-items:center;gap:10px;margin-bottom:8px}
.rv .av{width:38px;height:38px;border-radius:50%;display:grid;place-items:center;color:#fff;
  font-weight:800;background:linear-gradient(135deg,var(--c1),var(--c2))}
.rv b{font-size:15px}
.rv .st{color:#f59e0b;font-size:13px;letter-spacing:1px}
.rv p{font-size:14.5px;color:var(--mut)}
/* ===== FAQ ===== */
.faq{max-width:760px;margin:0 auto}
.faq details{background:var(--card);border:1px solid var(--line);border-radius:14px;padding:14px 16px;
  margin-bottom:10px;transition:box-shadow .2s ease}
.faq details[open]{box-shadow:0 12px 28px <?= e(hex_alpha($c1, .14)) ?>}
.faq summary{cursor:pointer;font-weight:700;font-size:15.5px;list-style:none;display:flex;gap:10px;
  align-items:center}
.faq summary::-webkit-details-marker{display:none}
.faq summary:before{content:'?';flex:0 0 24px;height:24px;border-radius:8px;display:grid;
  place-items:center;font-size:13px;color:#fff;background:linear-gradient(135deg,var(--c1),var(--c2))}
.faq p{margin-top:9px;color:var(--mut);font-size:14.5px;padding-left:34px}
/* ===== অর্ডার ফর্ম ===== */
.ord{background:linear-gradient(160deg,<?= e(hex_alpha($c1, $dark ? .18 : .08)) ?>,
  <?= e(hex_alpha($c2, $dark ? .16 : .07)) ?>);border-radius:26px;padding:26px;
  border:1px solid var(--line);max-width:720px;margin:0 auto;box-shadow:0 24px 60px
  <?= $dark ? 'rgba(0,0,0,.5)' : 'rgba(15,23,42,.1)' ?>}
.fld{margin-bottom:13px}
.fld label{display:block;font-weight:700;font-size:14px;margin-bottom:5px}
.fld input,.fld textarea,.fld select{width:100%;padding:13px 14px;border-radius:12px;font-size:15px;
  font-family:inherit;color:var(--ink);background:var(--bg);border:1.6px solid var(--line);outline:0;
  transition:border-color .15s ease,box-shadow .15s ease}
.fld input:focus,.fld textarea:focus,.fld select:focus{border-color:var(--c1);
  box-shadow:0 0 0 4px <?= e(hex_alpha($c1, .16)) ?>}
.r2{display:grid;grid-template-columns:1fr 1fr;gap:13px}
.qty{display:inline-flex;align-items:center;gap:0;border:1.6px solid var(--line);border-radius:12px;
  overflow:hidden;background:var(--bg)}
.qty button{width:44px;height:46px;border:0;background:var(--soft);color:var(--ink);font-size:20px;
  font-weight:800;cursor:pointer;font-family:inherit}
.qty input{width:60px;height:46px;border:0;text-align:center;font-weight:800;font-size:16px;
  background:transparent;color:var(--ink);outline:0}
.ship-list{display:grid;gap:9px}
.ship-list label{display:flex;align-items:center;gap:10px;padding:11px 13px;border-radius:12px;
  border:1.6px solid var(--line);background:var(--bg);cursor:pointer;font-size:14.5px;font-weight:600}
.ship-list label.on{border-color:var(--c1);background:<?= e(hex_alpha($c1, .08)) ?>}
.ship-list .cost{margin-left:auto;font-weight:800}
.sum{background:var(--bg);border:1px solid var(--line);border-radius:14px;padding:14px;margin:14px 0}
.sum div{display:flex;justify-content:space-between;font-size:14.5px;padding:3px 0;color:var(--mut)}
.sum div.tot{border-top:1px dashed var(--line);margin-top:7px;padding-top:9px;font-size:19px;
  font-weight:900;color:var(--ink)}
.al{padding:13px 16px;border-radius:13px;font-weight:700;font-size:14.5px;margin-bottom:14px}
.al-e{background:#fef2f2;color:#b91c1c;border:1px solid #fecaca}
.al-s{background:#ecfdf5;color:#065f46;border:1px solid #a7f3d0}
.safe{text-align:center;font-size:13px;color:var(--mut);margin-top:12px}
/* ===== ফিক্সড মোবাইল বার ও ফুটার ===== */
.sticky{position:fixed;left:0;right:0;bottom:0;z-index:45;display:none;gap:10px;padding:10px 14px;
  background:<?= $dark ? 'rgba(8,12,24,.94)' : 'rgba(255,255,255,.96)' ?>;
  border-top:1px solid var(--line);backdrop-filter:blur(12px)}
.sticky .p{font-weight:900;font-size:19px;white-space:nowrap;align-self:center}
.sticky .cta{margin:0;flex:1;padding:14px 10px;font-size:16px}
.wa{position:fixed;right:16px;bottom:76px;z-index:44;width:54px;height:54px;border-radius:50%;
  background:#25d366;display:grid;place-items:center;font-size:27px;color:#fff;
  box-shadow:0 12px 30px rgba(37,211,102,.45);animation:bob 2.6s ease-in-out infinite}
.lfoot{padding:26px 16px 96px;text-align:center;color:var(--mut);font-size:13.5px;
  border-top:1px solid var(--line);background:var(--soft)}
.lfoot a{font-weight:700;color:var(--c1)}
.pop{position:fixed;left:16px;bottom:78px;z-index:43;max-width:270px;padding:11px 14px;border-radius:14px;
  background:var(--card);border:1px solid var(--line);box-shadow:0 16px 40px rgba(15,23,42,.2);
  font-size:13px;opacity:0;transform:translateY(14px);transition:.4s ease;pointer-events:none}
.pop.on{opacity:1;transform:translateY(0)}
.pop b{color:var(--c1)}
/* ===== অ্যানিমেশন ===== */
@keyframes flt{0%,100%{transform:translateY(0)}50%{transform:translateY(-14px)}}
@keyframes pls{0%,100%{transform:scale(1);box-shadow:0 10px 26px <?= e(hex_alpha($c1, .4)) ?>}
  50%{transform:scale(1.05);box-shadow:0 14px 34px <?= e(hex_alpha($c2, .55)) ?>}}
@keyframes bob{0%,100%{transform:translateY(0)}50%{transform:translateY(-5px)}}
@keyframes shine{to{background-position:200% center}}
.rv,.fi,.sec .ggrid img,.body-html{opacity:0;transform:translateY(22px)}
.up{animation:up .6s cubic-bezier(.2,.7,.3,1) forwards}
@keyframes up{to{opacity:1;transform:none}}
/* ===== টেমপ্লেট ভ্যারিয়েন্ট ===== */
<?php if ($tplKey === 'neon'): ?>
body{background:radial-gradient(1200px 600px at 15% -10%,<?= e(hex_alpha($c1, .35)) ?>,transparent),
  radial-gradient(900px 500px at 90% 10%,<?= e(hex_alpha($c2, .3)) ?>,transparent),#080c18}
.fi,.rv,.faq details,.ord,.body-html{box-shadow:0 0 0 1px <?= e(hex_alpha($c1, .25)) ?>,
  0 18px 40px rgba(0,0,0,.5)}
h1.hl{text-shadow:0 0 30px <?= e(hex_alpha($c1, .6)) ?>}
<?php elseif ($tplKey === 'festive'): ?>
body{background:linear-gradient(180deg,<?= e(hex_alpha($c1, .07)) ?>,transparent 420px),var(--bg)}
.sec:nth-child(odd){background:<?= e(hex_alpha($c2, .04)) ?>}
<?php elseif ($tplKey === 'minimal'): ?>
.hero:before,.hero:after{display:none}
.hero{border-bottom:1px solid var(--line)}
.badge{background:var(--soft);color:var(--c1);box-shadow:none;animation:none;
  border:1px solid <?= e(hex_alpha($c1, .3)) ?>}
.cta{animation:none;border-radius:14px}
.fi:hover{transform:none;box-shadow:none;border-color:var(--c1)}
<?php elseif ($tplKey === 'gradient'): ?>
h1.hl{background:linear-gradient(100deg,var(--c1),var(--c2),var(--c1));background-size:200% auto;
  -webkit-background-clip:text;background-clip:text;-webkit-text-fill-color:transparent;color:transparent;
  animation:shine 5s linear infinite}
<?php endif; ?>
/* ===== রেসপনসিভ ===== */
@media (max-width:900px){
  .hg{grid-template-columns:1fr;gap:22px}
  .fgrid,.rgrid{grid-template-columns:1fr 1fr}
  .ggrid{grid-template-columns:repeat(3,1fr)}
  h1.hl{font-size:30px}
}
@media (max-width:600px){
  .sec{padding:38px 0}
  h1.hl{font-size:25px}
  .sub{font-size:15.5px}
  .prc .now{font-size:29px}
  .fgrid,.rgrid,.ggrid{grid-template-columns:1fr 1fr}
  .r2{grid-template-columns:1fr}
  .ord{padding:18px;border-radius:20px}
  .sticky{display:flex}
  .cdd div{min-width:58px}
  .cdd b{font-size:20px}
  .tbar .cl{padding:7px 12px;font-size:13px}
}
</style>
</head>
<body class="tpl-<?= e($tplKey) ?>">
<?= tracking_body() ?>
<?= track_event('ViewContent', ['content_name' => $l['title'], 'value' => $price, 'currency' => 'BDT']) ?>

<div class="tbar">
  <div class="in">
    <?php if (setting('logo')): ?>
      <img src="<?= e(upload_url(setting('logo'))) ?>" alt="" style="height:34px;width:auto">
    <?php else: ?>
      <b><?= e(setting('site_name', 'আমাদের শপ')) ?></b>
    <?php endif; ?>
    <span class="sp"></span>
    <?php if ($phoneNo): ?>
      <a class="cl" href="tel:<?= e($phoneNo) ?>">📞 <?= e($phoneNo) ?></a>
    <?php endif; ?>
  </div>
</div>

<section class="hero">
  <div class="wrap">
    <div class="hg">
      <div>
        <?php if ($l['badge']): ?><span class="badge"><?= e($l['badge']) ?></span><?php endif; ?>
        <h1 class="hl"><?= e($l['headline'] ?: $l['title']) ?></h1>
        <?php if ($l['subheadline']): ?>
          <p class="sub"><?= nl2br(e($l['subheadline'])) ?></p>
        <?php endif; ?>
        <?php if ($price > 0): ?>
          <div class="prc">
            <span class="now"><?= money($price) ?></span>
            <?php if ($old > $price): ?><span class="old"><?= money($old) ?></span><?php endif; ?>
            <?php if ($off > 0): ?><span class="off"><?= num($off) ?>% ছাড়</span><?php endif; ?>
          </div>
          <?php if ($old > $price): ?>
            <p class="muted" style="color:var(--mut);font-size:14px">
              🎉 সেভ করছেন <b><?= money($old - $price) ?></b></p>
          <?php endif; ?>
        <?php endif; ?>
        <a class="cta" href="#order"><?= e($l['cta_text'] ?: 'অর্ডার করতে চাই') ?> →</a>
        <div class="trust">
          <span>🚚 ক্যাশ অন ডেলিভারি</span>
          <span>✅ ১০০% অরিজিনাল</span>
          <span>🔄 সহজ রিটার্ন</span>
          <?php if ($prod && setting('manage_stock', '1') === '1' && $stock > 0 && $stock <= 20): ?>
            <span style="color:#dc2626">⚡ মাত্র <?= num($stock) ?> পিস বাকি</span>
          <?php endif; ?>
        </div>
      </div>
      <?php if ($hero): ?>
        <div class="hpic">
          <img src="<?= e($hero) ?>" alt="<?= e($l['headline'] ?: $l['title']) ?>">
          <?php if ($off > 0): ?><span class="rib">🔥 <?= num($off) ?>% OFF</span><?php endif; ?>
        </div>
      <?php endif; ?>
    </div>
  </div>
</section>

<?php if ($cd > time()): ?>
  <div class="cdn">
    <div class="lb">⏳ অফার শেষ হতে বাকি</div>
    <div class="cdd" id="cdd" data-end="<?= (int)$cd ?>">
      <div><b id="cd-d">০</b><small>দিন</small></div>
      <div><b id="cd-h">০</b><small>ঘণ্টা</small></div>
      <div><b id="cd-m">০</b><small>মিনিট</small></div>
      <div><b id="cd-s">০</b><small>সেকেন্ড</small></div>
    </div>
  </div>
<?php endif; ?>

<?php if ($feat): ?>
  <section class="sec">
    <div class="wrap">
      <h2 class="h-t">কেন <span class="grad">এই পণ্যটি</span> নেবেন?</h2>
      <p class="h-s">যে সুবিধাগুলো আপনি পাচ্ছেন</p>
      <div class="fgrid">
        <?php foreach ($feat as $f): ?>
          <div class="fi"><i>✓</i><span><?= e((string)$f) ?></span></div>
        <?php endforeach; ?>
      </div>
    </div>
  </section>
<?php endif; ?>

<?php if ($gal): ?>
  <section class="sec">
    <div class="wrap">
      <h2 class="h-t">📸 পণ্যের <span class="grad">ছবি</span></h2>
      <p class="h-s">ছবিতে ক্লিক করে বড় করে দেখুন</p>
      <div class="ggrid">
        <?php foreach ($gal as $g): ?>
          <img src="<?= e(upload_url($g)) ?>" alt="" loading="lazy" data-big="<?= e(upload_url($g)) ?>">
        <?php endforeach; ?>
      </div>
    </div>
  </section>
<?php endif; ?>

<?php if ($vid): ?>
  <section class="sec">
    <div class="wrap">
      <h2 class="h-t">🎬 <span class="grad">ভিডিও</span> দেখে নিন</h2>
      <p class="h-s">পণ্যটি সম্পর্কে বিস্তারিত</p>
      <div class="vid">
        <iframe src="https://www.youtube.com/embed/<?= e($vid) ?>" title="video" loading="lazy"
          allow="accelerometer;autoplay;clipboard-write;encrypted-media;gyroscope;picture-in-picture"
          allowfullscreen></iframe>
      </div>
    </div>
  </section>
<?php elseif (!empty($l['video_url'])): ?>
  <section class="sec"><div class="wrap" style="text-align:center">
    <a class="cta" target="_blank" rel="noopener" href="<?= e($l['video_url']) ?>">🎬 ভিডিওটি দেখুন</a>
  </div></section>
<?php endif; ?>

<?php if (trim((string)$l['body']) !== ''): ?>
  <section class="sec">
    <div class="wrap">
      <h2 class="h-t">📝 <span class="grad">বিস্তারিত</span> বর্ণনা</h2>
      <p class="h-s">পণ্যটি সম্পর্কে সবকিছু</p>
      <div class="body-html"><?= $l['body'] ?></div>
    </div>
  </section>
<?php endif; ?>

<?php if ($rev): ?>
  <section class="sec">
    <div class="wrap">
      <h2 class="h-t">💬 কাস্টমার <span class="grad">রিভিউ</span></h2>
      <p class="h-s">যারা ব্যবহার করেছেন তারা কী বলছেন</p>
      <div class="rgrid">
        <?php foreach ($rev as $r): $rt = max(1, min(5, (int)($r['rate'] ?? 5)));
          $rn = trim((string)($r['name'] ?? '')); ?>
          <div class="rv">
            <div class="hd">
              <span class="av"><?= e(mb_substr($rn !== '' ? $rn : '★', 0, 1)) ?></span>
              <span><b><?= e($rn) ?></b>
                <span class="st"><?= str_repeat('★', $rt) . str_repeat('☆', 5 - $rt) ?></span></span>
            </div>
            <p><?= nl2br(e((string)($r['text'] ?? ''))) ?></p>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  </section>
<?php endif; ?>

<?php if ($faq): ?>
  <section class="sec">
    <div class="wrap">
      <h2 class="h-t">❓ সাধারণ <span class="grad">প্রশ্ন</span></h2>
      <p class="h-s">আপনার প্রশ্নের উত্তর এখানেই</p>
      <div class="faq">
        <?php foreach ($faq as $i => $fq): ?>
          <details <?= $i === 0 ? 'open' : '' ?>>
            <summary><?= e((string)($fq['q'] ?? '')) ?></summary>
            <p><?= nl2br(e((string)($fq['a'] ?? ''))) ?></p>
          </details>
        <?php endforeach; ?>
      </div>
    </div>
  </section>
<?php endif; ?>

<?php
$freeAll = (float)setting('free_shipping_over', '0');
$curShip = (int)($_SESSION['shipping_id'] ?? 0);
if ($curShip <= 0 && $ships) { $curShip = (int)$ships[0]['id']; }
require_once __DIR__ . '/includes/districts.php';
?>
<?php if ((int)$l['show_form'] === 1): ?>
<section class="sec" id="order">
  <div class="wrap">
    <h2 class="h-t">🛒 <span class="grad">অর্ডার</span> করুন</h2>
    <p class="h-s">নিচের ফর্মটি পূরণ করুন — পণ্য হাতে পেয়ে টাকা দিবেন</p>
    <div class="ord">
      <?php if ($err !== ''): ?>
        <div class="al al-e">⚠ <?= e($err) ?></div>
      <?php endif; ?>
      <?php if ($leadDone): ?>
        <div class="al al-s">✅ ধন্যবাদ! আপনার তথ্য পেয়েছি — আমরা খুব শিগগিরই কল করব।</div>
      <?php endif; ?>
      <form method="post" id="ordF">
        <?= csrf_field() ?>
        <div class="r2">
          <div class="fld"><label>আপনার নাম *</label>
            <input type="text" name="name" required value="<?= e((string)post('name')) ?>"
                   placeholder="যেমন: রফিকুল ইসলাম"></div>
          <div class="fld"><label>মোবাইল নাম্বার *</label>
            <input type="tel" name="phone" required inputmode="numeric" value="<?= e((string)post('phone')) ?>"
                   placeholder="01XXXXXXXXX"></div>
        </div>
        <div class="fld"><label>সম্পূর্ণ ঠিকানা *</label>
          <textarea name="address" rows="2" required
            placeholder="বাসা/রোড, এলাকা, থানা, জেলা"><?= e((string)post('address')) ?></textarea></div>
        <div class="r2">
          <div class="fld"><label>বিভাগ *</label>
            <select name="division" id="lDiv" required>
              <option value="">বিভাগ বাছুন</option>
              <?php foreach (bd_divisions() as $dvName => $dv): ?>
                <option value="<?= e($dvName) ?>"
                  <?= (string)post('division') === $dvName ? 'selected' : '' ?>><?= e($dvName) ?></option>
              <?php endforeach; ?>
            </select></div>
          <div class="fld"><label>জেলা *</label>
            <select name="city" id="lDist" required>
              <option value="">আগে বিভাগ বাছুন</option>
              <?php $pDiv = (string)post('division');
              if ($pDiv !== '' && isset(bd_divisions()[$pDiv])):
                  foreach (bd_divisions()[$pDiv]['districts'] as $dName => $dInf): ?>
                  <option value="<?= e($dName) ?>"
                    <?= (string)post('city') === $dName ? 'selected' : '' ?>><?= e($dName) ?></option>
              <?php endforeach; endif; ?>
            </select></div>
        </div>
        <div class="r2">
          <div class="fld"><label>পরিমাণ</label>
            <div class="qty">
              <button type="button" data-q="-1">−</button>
              <input type="number" name="qty" id="qty" value="<?= (int)$qtyIn ?>" min="1" max="99">
              <button type="button" data-q="1">+</button>
            </div></div>
          <div class="fld"><label>ডেলিভারি চার্জ</label>
            <div class="ship-auto ok" id="lShip">
              <div class="sa-ico">🚚</div>
              <div class="sa-txt"><b id="lShipName">জেলা বাছলেই দেখা যাবে</b>
                <small id="lShipZone">আপনার এলাকা অনুযায়ী অটোমেটিক</small></div>
              <div class="sa-cost" id="lShipCost">—</div>
            </div></div>
        </div>
        <div class="fld"><label>বিশেষ কিছু বলার থাকলে (ইচ্ছা হলে)</label>
          <textarea name="note" rows="2" placeholder="যেমন: রঙ / সাইজ পছন্দ"><?= e((string)post('note')) ?></textarea></div>
        <?php if ($price > 0): ?>
          <div class="sum" data-price="<?= (float)$price ?>" data-freeall="<?= (float)$freeAll ?>">
            <div><span>পণ্যের দাম (<span id="sQ"><?= num($qtyIn) ?></span> পিস)</span>
              <b id="sSub"><?= money($price * $qtyIn) ?></b></div>
            <div><span>ডেলিভারি চার্জ</span><b id="sShip">—</b></div>
            <div class="tot"><span>সর্বমোট</span><span id="sTot"><?= money($price * $qtyIn) ?></span></div>
          </div>
        <?php endif; ?>
        <button class="cta wide" type="submit">
          ✅ <?= e($l['cta_text'] ?: 'অর্ডার কনফার্ম করুন') ?></button>
        <p class="safe">🔒 আপনার তথ্য সম্পূর্ণ নিরাপদ · 💵 ক্যাশ অন ডেলিভারি · 📞 কনফার্ম করতে কল করা হবে</p>
      </form>
    </div>
  </div>
</section>
<?php else: ?>
  <section class="sec"><div class="wrap" style="text-align:center">
    <?php if ($prod): ?>
      <a class="cta" href="<?= e(product_url($prod['slug'])) ?>">🛒 <?= e($l['cta_text'] ?: 'অর্ডার করতে চাই') ?></a>
    <?php elseif ($phoneNo): ?>
      <a class="cta" href="tel:<?= e($phoneNo) ?>">📞 অর্ডার করতে কল করুন</a>
    <?php endif; ?>
  </div></section>
<?php endif; ?>

<div class="pop" id="pop"></div>
<?php if ($waNo): ?>
  <a class="wa" target="_blank" rel="noopener" title="হোয়াটসঅ্যাপে মেসেজ দিন"
     href="https://wa.me/<?= e($waNo) ?>?text=<?= rawurlencode('আসসালামু আলাইকুম, আমি "' . $l['title'] . '" অর্ডার করতে চাই।') ?>">💬</a>
<?php endif; ?>
<div class="sticky">
  <?php if ($price > 0): ?><span class="p"><?= money($price) ?></span><?php endif; ?>
  <a class="cta" href="#order"><?= e($l['cta_text'] ?: 'অর্ডার করুন') ?></a>
</div>

<footer class="lfoot">
  <p><b><?= e(setting('site_name', 'আমাদের শপ')) ?></b>
    <?php if ($phoneNo): ?> · 📞 <?= num($phoneNo) ?><?php endif; ?></p>
  <p style="margin-top:6px">
    <a href="<?= e(base_url()) ?>">হোম</a> ·
    <a href="<?= e(base_url('track-order.php')) ?>">অর্ডার ট্র্যাক</a>
    <?php if (setting('site_address')): ?> · <?= e(setting('site_address')) ?><?php endif; ?></p>
  <p style="margin-top:6px;opacity:.75">© <?= num(date('Y')) ?>
    <?= e(setting('site_name', 'আমাদের শপ')) ?> — সর্বস্বত্ব সংরক্ষিত</p>
</footer>

<script>
<?php
$ldDivs = [];
foreach (bd_divisions() as $dvName => $dv) {
    foreach ($dv['districts'] as $dName => $dInf) {
        $ldDivs[$dvName][] = ['n' => $dName, 'z' => $dInf['zone']];
    }
}
$ldZones = [];
foreach (['inside', 'sub', 'outside'] as $z) {
    $m = shipping_for_zone($z);
    $ldZones[$z] = $m ? ['id' => (int)$m['id'], 'name' => $m['name'],
                         'cost' => (float)$m['cost'], 'free' => (float)$m['free_over']] : null;
}
?>
window.BS_LD = {
  divs: <?= json_encode($ldDivs, JSON_UNESCAPED_UNICODE) ?>,
  zones: <?= json_encode($ldZones, JSON_UNESCAPED_UNICODE) ?>,
  znames: <?= json_encode(['inside' => bd_zone_label('inside'), 'sub' => bd_zone_label('sub'),
                           'outside' => bd_zone_label('outside')], JSON_UNESCAPED_UNICODE) ?>
};
(function () {
  /* স্ক্রলে ফেড-ইন */
  var io = 'IntersectionObserver' in window ? new IntersectionObserver(function (es) {
    es.forEach(function (en) {
      if (en.isIntersecting) { en.target.classList.add('up'); io.unobserve(en.target); }
    });
  }, { threshold: .12 }) : null;
  document.querySelectorAll('.fi,.rv,.ggrid img,.body-html').forEach(function (el, i) {
    el.style.animationDelay = (i % 6) * 70 + 'ms';
    if (io) { io.observe(el); } else { el.classList.add('up'); }
  });

  var BN = <?= setting('bangla_digits', '1') === '1' ? 'true' : 'false' ?>;
  var SYM = <?= json_encode(setting('currency_symbol', '৳')) ?>;
  var RIGHT = <?= in_array(setting('currency_position', 'left'), ['right', 'after'], true) ? 'true' : 'false' ?>;
  var DEC = <?= setting('price_decimals', '0') === '2' ? 2 : 0 ?>;
  function bn(s) {
    s = String(s);
    return BN ? s.replace(/[0-9]/g, function (d) { return '০১২৩৪৫৬৭৮৯'[+d]; }) : s;
  }
  function tk(v) {
    var n = bn((+v).toFixed(DEC).replace(/\B(?=(\d{3})+(?!\d))/g, ','));
    return RIGHT ? n + ' ' + SYM : SYM + n;
  }

  /* কাউন্টডাউন */
  var cdd = document.getElementById('cdd');
  if (cdd) {
    var end = +cdd.dataset.end * 1000;
    var tick = function () {
      var d = end - Date.now();
      if (d < 0) { d = 0; }
      var s = Math.floor(d / 1000);
      var set = function (id, v) {
        var el = document.getElementById(id); if (el) { el.textContent = bn(v); }
      };
      set('cd-d', Math.floor(s / 86400));
      set('cd-h', Math.floor(s % 86400 / 3600));
      set('cd-m', Math.floor(s % 3600 / 60));
      set('cd-s', s % 60);
      if (d <= 0) { clearInterval(iv); }
    };
    tick(); var iv = setInterval(tick, 1000);
  }

  /* বিভাগ → জেলা → ডেলিভারি চার্জ (অটোমেটিক) */
  var LD = window.BS_LD || { divs: {}, zones: {}, znames: {} };
  var lDiv = document.getElementById('lDiv'), lDist = document.getElementById('lDist');
  var lZone = '';
  function lFill(keep) {
    if (!lDist) { return; }
    var list = (lDiv && LD.divs[lDiv.value]) ? LD.divs[lDiv.value] : [];
    var h = '<option value="">' + (list.length ? 'জেলা বাছুন' : 'আগে বিভাগ বাছুন') + '</option>';
    list.forEach(function (d) {
      h += '<option value="' + d.n + '"' + (keep === d.n ? ' selected' : '') + '>' + d.n + '</option>';
    });
    lDist.innerHTML = h;
  }
  function lZoneOf() {
    var list = (lDiv && LD.divs[lDiv.value]) ? LD.divs[lDiv.value] : [];
    lZone = '';
    for (var i = 0; i < list.length; i++) {
      if (lDist && list[i].n === lDist.value) { lZone = list[i].z; break; }
    }
  }
  if (lDiv) { lDiv.addEventListener('change', function () { lFill(''); lZoneOf(); calc(); }); }
  if (lDist) { lDist.addEventListener('change', function () { lZoneOf(); calc(); }); }
  lZoneOf();

  /* পরিমাণ ও লাইভ টোটাল */
  var sum = document.querySelector('.sum'), qty = document.getElementById('qty');
  function calc() {
    if (!qty) { return; }
    var n = Math.max(1, Math.min(99, parseInt(qty.value, 10) || 1));
    if (String(n) !== qty.value) { qty.value = n; }
    var price = sum ? +sum.dataset.price : 0;
    var freeAll = sum ? +sum.dataset.freeall : 0;
    var sub = price * n, ship = 0, sm = lZone ? LD.zones[lZone] : null;
    if (sm) {
      ship = +sm.cost;
      if ((+sm.free > 0 && sub >= +sm.free) || (freeAll > 0 && sub >= freeAll)) { ship = 0; }
    }
    var el;
    if ((el = document.getElementById('lShipName'))) {
      el.textContent = sm ? sm.name : 'জেলা বাছলেই দেখা যাবে';
    }
    if ((el = document.getElementById('lShipZone'))) {
      el.textContent = lZone ? (LD.znames[lZone] || '') : 'আপনার এলাকা অনুযায়ী অটোমেটিক';
    }
    if ((el = document.getElementById('lShipCost'))) {
      el.textContent = sm ? (ship > 0 ? tk(ship) : 'ফ্রি 🎉') : '—';
    }
    if (!sum) { return; }
    document.getElementById('sQ').textContent = bn(n);
    document.getElementById('sSub').textContent = tk(sub);
    document.getElementById('sShip').textContent = sm ? (ship > 0 ? tk(ship) : 'ফ্রি 🎉') : '—';
    document.getElementById('sTot').textContent = tk(sub + ship);
  }
  document.querySelectorAll('[data-q]').forEach(function (b) {
    b.addEventListener('click', function () {
      if (!qty) { return; }
      qty.value = Math.max(1, (parseInt(qty.value, 10) || 1) + (+b.dataset.q));
      calc();
    });
  });
  if (qty) { qty.addEventListener('input', calc); }
  calc();

  /* গ্যালারি লাইটবক্স */
  document.querySelectorAll('img[data-big]').forEach(function (im) {
    im.addEventListener('click', function () {
      var ov = document.createElement('div');
      ov.style.cssText = 'position:fixed;inset:0;background:rgba(8,12,24,.92);z-index:99;display:grid;' +
        'place-items:center;padding:20px;cursor:zoom-out';
      ov.innerHTML = '<img src="' + im.dataset.big + '" style="max-width:100%;max-height:100%;' +
        'border-radius:14px;box-shadow:0 24px 70px rgba(0,0,0,.6)">';
      ov.addEventListener('click', function () { ov.remove(); });
      document.body.appendChild(ov);
    });
  });

  /* সোশ্যাল প্রুফ পপ-আপ */
  var pop = document.getElementById('pop');
  var names = ['রফিক (ঢাকা)', 'সুমাইয়া (চট্টগ্রাম)', 'জাহিদ (সিলেট)', 'নাসরিন (খুলনা)',
               'আরিফ (রাজশাহী)', 'তানিয়া (বরিশাল)', 'মিনহাজ (রংপুর)'];
  var pi = 0;
  function showPop() {
    if (!pop) { return; }
    pop.innerHTML = '🎉 <b>' + names[pi % names.length] + '</b> মাত্রই অর্ডার করেছেন';
    pop.classList.add('on');
    pi++;
    setTimeout(function () { pop.classList.remove('on'); }, 4200);
  }
  setTimeout(function () { showPop(); setInterval(showPop, 16000); }, 6000);

  /* ফর্ম সাবমিট — ডাবল ক্লিক বন্ধ */
  var f = document.getElementById('ordF');
  if (f) {
    f.addEventListener('submit', function () {
      if (window.fbq) { fbq('track', 'InitiateCheckout'); }
      if (window.gtag) { gtag('event', 'begin_checkout'); }
      var b = f.querySelector('button[type=submit]');
      if (b) { b.disabled = true; b.innerHTML = '⏳ অপেক্ষা করুন...'; }
      setTimeout(function () { if (b) { b.disabled = false; } }, 8000);
    });
  }
})();
</script>
</body>
</html>
