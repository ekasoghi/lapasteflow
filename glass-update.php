<?php
/**
 * La Paste Bazzar Management – gaya kaca (Liquid Glass) untuk lapisan kendali
 * Dijalankan sekali dari browser: /_wa-update/glass-update.php?k=KODE
 * - Menyalin assets/glass.css dan menambahkan <link> sebelum </head> di app.html dan platform.html
 * - Cadangan di data/backup-glass/; &undo=1 mengembalikan cadangan terakhir (tampilan lama)
 */
declare(strict_types=1);
header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');

const KEY_SHA256 = 'c2b0fff2f3b724db23e9c3291ee9943a750ed1a7dec8feb1677d8ac812a8be49';
if (!hash_equals(KEY_SHA256, hash('sha256', (string)($_GET['k'] ?? '')))) { http_response_code(404); exit("Not found\n"); }

$root = dirname(__DIR__);
$src = __DIR__ . '/files/assets/glass.css';
$bak = $root . '/data/backup-glass';
$pages = ['app.html', 'platform.html'];
function say(string $s): void { echo $s, "\n"; @flush(); }
function done(int $code, string $msg): never { say($msg); exit($code ? 1 : 0); }
function put(string $path, string $data): bool { $tmp = dirname($path) . '/.' . basename($path) . '.tmp-' . bin2hex(random_bytes(4)); if (file_put_contents($tmp, $data, LOCK_EX) !== strlen($data)) { @unlink($tmp); return false; } return rename($tmp, $path); }

foreach ($pages as $f) if (!is_file("$root/$f")) done(1, "GAGAL: $f tidak ditemukan.");
if (!is_file($src) || !is_dir("$root/data") || !is_dir("$root/assets")) done(1, 'GAGAL: berkas pembaruan atau folder data/assets tidak ada.');

if (!empty($_GET['undo'])) {
    $dirs = glob("$bak/*", GLOB_ONLYDIR) ?: []; rsort($dirs);
    if (!$dirs) done(1, 'Tidak ada cadangan.');
    foreach ($pages as $f) { $b = "{$dirs[0]}/" . str_replace('.', '_', $f) . '.bak'; if (is_file($b)) { copy($b, "$root/$f"); say("Dikembalikan: $f"); } }
    done(0, 'Selesai. Tampilan lama aktif kembali (assets/glass.css dibiarkan, tidak dipakai).');
}

$css = (string)file_get_contents($src);
$v = substr(md5($css), 0, 8);
$tag = "<link rel=\"stylesheet\" href=\"assets/glass.css?v=$v\">";
$out = []; $errors = []; $same = 0;
foreach ($pages as $f) {
    $s = (string)file_get_contents("$root/$f");
    $n = 0;
    $s2 = preg_replace('~<link rel="stylesheet" href="assets/glass\.css\?v=[0-9a-f]{8}">~', $tag, $s, -1, $n);
    if ($n > 1) { $errors[] = "$f: tautan glass.css ditemukan $n kali"; continue; }
    if ($n === 0) {
        $p = strpos($s, '</head>'); $b = stripos($s, '<body');
        if ($p === false || ($b !== false && $b < $p)) { $errors[] = "$f: penanda </head> tidak ditemukan di bagian kepala"; continue; }
        $s2 = substr($s, 0, $p) . $tag . "\n" . substr($s, $p);
    }
    if ($s2 === $s) $same++;
    $out[$f] = $s2;
}
if ($errors) { say('GAGAL – tidak ada berkas yang diubah:'); foreach ($errors as $e) say('  - ' . $e); exit(1); }
$cssNow = is_file("$root/assets/glass.css") ? (string)file_get_contents("$root/assets/glass.css") : '';
if ($same === count($pages) && $cssNow === $css) done(0, 'Gaya kaca versi ini sudah terpasang. Tidak ada yang diubah.');

$dir = $bak . '/' . date('Ymd-His');
if (!is_dir($dir) && !mkdir($dir, 0750, true)) done(1, 'GAGAL: tidak bisa membuat folder cadangan.');
foreach ($pages as $f) if (!copy("$root/$f", "$dir/" . str_replace('.', '_', $f) . '.bak')) done(1, "GAGAL mencadangkan $f. Tidak ada yang diubah.");
if (!put("$root/assets/glass.css", $css)) done(1, 'GAGAL menyalin assets/glass.css. Tidak ada halaman yang diubah.');
say('Ditambahkan: assets/glass.css');
foreach ($out as $f => $data) { if (!put("$root/$f", $data)) done(1, "GAGAL menulis $f. Jalankan &undo=1."); say("Diperbarui: $f"); }
say('Cadangan: data/backup-glass/' . basename($dir));
say('');
say('BERHASIL. Gaya kaca aktif di aplikasi bazzar dan Konsol Platform. Muat ulang halaman (Ctrl+Shift+R).');
say('Untuk kembali ke tampilan lama: tambahkan &undo=1 pada tautan ini.');
