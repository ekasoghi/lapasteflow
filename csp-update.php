<?php
/**
 * La Paste Bazzar Management – perbaikan CSP untuk Google Tag (GA4)
 * Dijalankan sekali dari browser: /_wa-update/csp-update.php?k=KODE
 * Menambahkan domain yang dipakai Google tag (gtag.js / GA4 / Google Signals) ke Content-Security-Policy di .htaccess,
 * tanpa menghapus sumber yang sudah ada. Cadangan di data/backup-csp/; &undo=1 mengembalikan cadangan terakhir.
 */
declare(strict_types=1);
header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');

const KEY_SHA256 = 'fd48ad2e28764f327f56dd85c2a156e158ea55e07ab39725a4d4b013aaef7456';
if (!hash_equals(KEY_SHA256, hash('sha256', (string)($_GET['k'] ?? '')))) { http_response_code(404); exit("Not found\n"); }

$root = dirname(__DIR__);
$f = "$root/.htaccess";
$bak = "$root/data/backup-csp";
function done(int $code, string $msg): never { echo $msg, "\n"; exit($code ? 1 : 0); }
if (!is_file($f) || !is_dir("$root/data")) done(1, 'GAGAL: .htaccess atau folder data tidak ditemukan.');

if (!empty($_GET['undo'])) {
    $list = glob("$bak/htaccess-*.bak") ?: []; rsort($list);
    if (!$list) done(1, 'Tidak ada cadangan.');
    copy($list[0], $f); done(0, 'Dikembalikan: .htaccess dari ' . basename($list[0]));
}

/* Domain Google tag. Domain google per negara dipakai Google Signals / audiens; daftar ini mencakup pasar utama pengunjung Bali/Indonesia. */
$tlds = ['google.co.id', 'google.com.au', 'google.com.sg', 'google.com.my', 'google.co.uk', 'google.nl', 'google.de', 'google.fr', 'google.co.jp', 'google.co.kr', 'google.co.in', 'google.co.nz', 'google.ca', 'google.com.hk', 'google.com.tw', 'google.co.th', 'google.com.ph', 'google.ru', 'google.it', 'google.es', 'google.ch', 'google.be', 'google.at', 'google.se', 'google.dk', 'google.no', 'google.pl', 'google.ie'];
$gtld = array_map(fn($d) => "https://www.$d", $tlds);
$add = [
    'script-src' => ['https://*.googletagmanager.com', 'https://*.google-analytics.com', 'https://*.analytics.google.com'],
    'img-src' => array_merge(['https://*.googletagmanager.com', 'https://*.google-analytics.com', 'https://*.analytics.google.com', 'https://*.g.doubleclick.net', 'https://*.google.com'], $gtld),
    'connect-src' => array_merge(['https://*.googletagmanager.com', 'https://*.google-analytics.com', 'https://*.analytics.google.com', 'https://*.g.doubleclick.net', 'https://*.google.com'], $gtld),
    'frame-src' => ['https://*.googletagmanager.com'],
];

$ht = (string)file_get_contents($f);
if (!preg_match('/^(\s*Header\s+always\s+set\s+Content-Security-Policy\s+")([^"]*)(")/mi', $ht, $m, PREG_OFFSET_CAPTURE)) done(1, 'GAGAL: baris Content-Security-Policy tidak ditemukan di .htaccess. Tidak ada yang diubah.');
$old = $m[2][0];
$dirs = []; $order = [];
foreach (array_filter(array_map('trim', explode(';', $old))) as $d) { $p = preg_split('/\s+/', $d); $k = strtolower(array_shift($p)); $dirs[$k] = $p; $order[] = $k; }
$changed = [];
foreach ($add as $k => $srcs) {
    if (!isset($dirs[$k])) { $dirs[$k] = $k === 'frame-src' ? [] : ($dirs['default-src'] ?? ["'self'"]); $order[] = $k; }
    foreach ($srcs as $s) if (!in_array($s, $dirs[$k], true)) { $dirs[$k][] = $s; $changed[$k] = ($changed[$k] ?? 0) + 1; }
}
if (!$changed) done(0, 'CSP sudah memuat semua domain Google tag. Tidak ada yang diubah.');
$new = implode('; ', array_map(fn($k) => trim($k . ' ' . implode(' ', $dirs[$k])), array_values(array_unique($order))));
if (str_contains($new, '"')) done(1, 'GAGAL: CSP tidak valid.');
$ht2 = substr_replace($ht, $new, $m[2][1], strlen($old));

if (!is_dir($bak) && !mkdir($bak, 0750, true)) done(1, 'GAGAL: tidak bisa membuat folder cadangan.');
$b = "$bak/htaccess-" . date('Ymd-His') . '.bak';
if (!copy($f, $b)) done(1, 'GAGAL mencadangkan .htaccess. Tidak ada yang diubah.');
$tmp = "$root/.htaccess.tmp-" . bin2hex(random_bytes(4));
if (file_put_contents($tmp, $ht2, LOCK_EX) !== strlen($ht2) || !rename($tmp, $f)) { @unlink($tmp); done(1, 'GAGAL menulis .htaccess. Jalankan &undo=1.'); }
foreach ($changed as $k => $n) echo "Ditambahkan ke $k: $n domain\n";
echo 'Cadangan: data/backup-csp/' . basename($b) . "\n\nBERHASIL. Muat ulang situs (Ctrl+Shift+R), lalu jalankan ulang pemeriksaan di Google Tag.\n";
