<?php
/** সার্চ পেজ — shop.php এ পাঠিয়ে দেয় */
require __DIR__ . '/includes/init.php';
$q = trim((string)($_GET['q'] ?? ''));
redirect(base_url('shop.php?q=' . urlencode($q)));
