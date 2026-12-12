<?php
declare(strict_types=1);
/* Bookpub installer — runs once. Everything is relative to this folder, so it works in any directory or hosting account. */
$root = dirname(__DIR__);
$self = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/install/index.php')), '/');   // e.g. /install or /books/install
$base = rtrim(dirname($self), '/');                                                                   // e.g. '' or /books
$h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
$locked = is_file("$root/app/installed.lock") || is_file("$root/app/config.php");

// ---- requirements ----
$checks = [
    ['PHP 8.1 or newer', version_compare(PHP_VERSION, '8.1.0', '>='), true, 'Found ' . PHP_VERSION],
    ['PDO MySQL extension', extension_loaded('pdo_mysql'), true, ''],
    ['mbstring extension', extension_loaded('mbstring'), true, ''],
    ['GD (cover thumbnails)', extension_loaded('gd'), false, 'Covers still work without it, thumbnails will not be generated.'],
    ['ZipArchive (full backups)', class_exists('ZipArchive'), false, 'Without it only database (.sql) backups are possible.'],
    ['DOM (HTML cleaning)', class_exists('DOMDocument'), false, ''],
    ['cURL (online payments)', function_exists('curl_init'), false, 'Needed for Stripe, Razorpay and PayPal.'],
];
foreach (['app', 'uploads', 'storage'] as $d) {
    if (!is_dir("$root/$d")) @mkdir("$root/$d", 0755, true);
    $checks[] = ["Folder “{$d}” is writable", is_dir("$root/$d") && is_writable("$root/$d"), true, ''];
}
$blocking = array_filter($checks, fn($c) => $c[2] && !$c[1]);

$err = ''; $done = false;
$v = ['db_host' => 'localhost', 'db_name' => '', 'db_user' => '', 'site_name' => '', 'admin_name' => '', 'admin_email' => ''];
if (!$locked && $_SERVER['REQUEST_METHOD'] === 'POST' && !$blocking) {
    $v = array_merge($v, array_intersect_key($_POST, $v));
    try {
        $pass = (string)($_POST['admin_pass'] ?? '');
        if (trim($v['site_name']) === '') throw new Exception('Enter the publisher / site name.');
        if (strlen($pass) < 10) throw new Exception('Admin password must be at least 10 characters.');
        if ($pass !== (string)($_POST['admin_pass2'] ?? '')) throw new Exception('The two passwords do not match.');
        if (!filter_var($v['admin_email'], FILTER_VALIDATE_EMAIL)) throw new Exception('Enter a valid admin email.');
        try {
            $pdo = new PDO("mysql:host={$v['db_host']};dbname={$v['db_name']};charset=utf8mb4", $v['db_user'], (string)($_POST['db_pass'] ?? ''), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        } catch (PDOException $e) { throw new Exception('Cannot connect to the database: ' . $e->getMessage()); }
        if ($pdo->query("SHOW TABLES LIKE 'books'")->fetch()) throw new Exception('This database already contains Bookpub tables. Use an empty database (or restore a backup after installing).');
        require "$root/app/migrate.php";   // only for SCHEMA_VERSION (needs no database connection to load)
        foreach (array_filter(array_map('trim', explode(";\n", (string)file_get_contents("$root/schema.sql")))) as $sql) { if (!str_starts_with($sql, '--') || strpos($sql, 'CREATE') !== false) $pdo->exec(preg_replace('~^--[^\n]*\n~', '', $sql)); }
        $slug = fn($s) => trim(preg_replace('~[^a-z0-9]+~', '-', strtolower($s)), '-');
        $ins = $pdo->prepare('INSERT INTO book_types (name, slug, sort_order, is_edited) VALUES (?,?,?,?)');
        foreach (['Graduate-Level Books', 'Postgraduate-Level Books', 'Undergraduate Textbooks', 'Postgraduate Textbooks', 'Reference Books', 'Research Books', 'Academic Books', 'Professional Books', 'General Books', 'Thesis/Dissertation', 'Edited Books', 'Conference Proceedings', 'Other'] as $i => $n)
            $ins->execute([$n, $slug($n), $i, in_array($n, ['Edited Books', 'Conference Proceedings'], true) ? 1 : 0]);
        $ins = $pdo->prepare('INSERT INTO categories (name, slug, sort_order) VALUES (?,?,?)');
        foreach (['Science', 'Arts & Humanities', 'Social Sciences'] as $i => $n) $ins->execute([$n, $slug($n), $i]);
        $set = $pdo->prepare('INSERT INTO settings (k, v) VALUES (?, ?)');
        foreach (['site_name' => trim($v['site_name']), 'publisher_name' => trim($v['site_name']), 'tagline' => 'Scholarly books, theses and edited volumes', 'color_primary' => '#14365d', 'color_secondary' => '#b8862b',
            'heading_font' => 'Playfair Display', 'body_font' => 'Source Sans 3', 'footer_about' => 'We publish rigorous scholarship across the sciences, humanities and social sciences.', 'contact_email' => $v['admin_email'],
            'home_hero_title' => 'Publish and discover scholarly books', 'home_hero_text' => 'Peer-reviewed monographs, textbooks, theses and edited volumes.', 'per_page_public' => '12', 'per_page_admin' => '20',
            'oai_enabled' => '1', 'schema_v' => (string)SCHEMA_VERSION] as $k => $val) $set->execute([$k, $val]);
        $pg = $pdo->prepare('INSERT INTO pages (slug, title, content) VALUES (?,?,?)');
        foreach ([['about', 'About the Publisher'], ['thesis-dissertation', 'Thesis / Dissertation Publication'], ['edited-book', 'Edited Book Publication'], ['author-guidelines', 'Author Guidelines'], ['publication-charges', 'Publication Charges']] as [$s, $t]) $pg->execute([$s, $t, '']);
        $pdo->prepare('INSERT INTO users (name, email, password_hash, role) VALUES (?,?,?,?)')->execute([trim($v['admin_name']) ?: 'Administrator', $v['admin_email'], password_hash($pass, PASSWORD_DEFAULT), 'admin']);
        foreach (['uploads/covers', 'uploads/thumbs', 'uploads/site', 'storage/pdfs', 'storage/previews', 'storage/proofs'] as $d) if (!is_dir("$root/$d")) @mkdir("$root/$d", 0755, true);
        $cfg = "<?php\n// Generated by the installer. Only the database login lives here: no domain names or server paths.\nreturn " . var_export(['db_host' => $v['db_host'], 'db_name' => $v['db_name'], 'db_user' => $v['db_user'], 'db_pass' => (string)($_POST['db_pass'] ?? ''), 'site_url' => ''], true) . ";\n";
        if (file_put_contents("$root/app/config.php", $cfg) === false) throw new Exception('Could not write app/config.php (check folder permissions).');
        @chmod("$root/app/config.php", 0640); file_put_contents("$root/app/installed.lock", gmdate('c') . "\n");
        $done = true;
    } catch (Throwable $ex) { $err = $ex->getMessage(); }
}
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Install Bookpub</title><meta name="robots" content="noindex,nofollow">
<style>
*{box-sizing:border-box}body{margin:0;font:16px/1.55 system-ui,Segoe UI,Arial,sans-serif;background:#eef1f6;color:#1d2430}
.top{background:#14365d;color:#fff;padding:18px 20px;border-bottom:4px solid #d9b44a}.top h1{margin:0;font:700 1.45rem Georgia,serif}.top p{margin:2px 0 0;opacity:.85;font-size:.92rem}
.wrap{max-width:760px;margin:22px auto;padding:0 14px}.card{background:#fff;border:1px solid #dde3ec;border-radius:12px;padding:20px;margin-bottom:16px;box-shadow:0 2px 8px #14365d12}
h2{margin:0 0 12px;font:700 1.15rem Georgia,serif;color:#14365d}label{display:block;font-weight:600;font-size:.88rem;margin:12px 0 4px}
input{width:100%;padding:10px 12px;border:1px solid #c5cedb;border-radius:8px;font:inherit}input:focus{outline:2px solid #b8862b;border-color:#b8862b}
.row{display:grid;grid-template-columns:1fr 1fr;gap:12px}@media(max-width:560px){.row{grid-template-columns:1fr}}
.btn{display:inline-block;margin-top:16px;padding:11px 22px;background:#14365d;color:#fff;border:0;border-radius:8px;font:700 1rem inherit;cursor:pointer;text-decoration:none}.btn:hover{background:#0d2340}
.err{background:#fde8e8;color:#8a1c1c;padding:11px 14px;border-radius:8px;margin-bottom:14px}.ok{color:#146c2e;font-weight:700}.bad{color:#b42318;font-weight:700}.warn{color:#9a6a00;font-weight:700}
table{width:100%;border-collapse:collapse}td{padding:7px 4px;border-bottom:1px solid #edf0f5;font-size:.93rem}td:last-child{text-align:right;white-space:nowrap}small{color:#6b7787}
</style></head><body><div class="top"><h1>Bookpub installation</h1><p>Book publication management system</p></div><div class="wrap">
<?php if ($locked && !$done): ?>
<div class="card"><h2>Already installed</h2><p>Bookpub is installed on this server. To reinstall, delete <code>app/config.php</code> and <code>app/installed.lock</code> and use an empty database. Otherwise delete this <code>install</code> folder.</p><a class="btn" href="<?= $h($base) ?>/admin/login">Admin login</a></div>
<?php elseif ($done): ?>
<div class="card"><h2>Installation complete ✓</h2><p>Your site is ready and your administrator account was created.</p><ol><li><b>Delete the <code>install</code> folder</b> from the server.</li><li>Log in to the admin panel and finish the setup (logo, colours, contact details, payment and email settings).</li></ol>
<a class="btn" href="<?= $h($base) ?>/admin/login">Go to admin login →</a> <a class="btn" style="background:#6b7787" href="<?= $h($base) ?>/">View website</a></div>
<?php else: ?>
<div class="card"><h2>1. Server requirements</h2><table><?php foreach ($checks as [$n, $ok, $req, $note]): ?><tr><td><?= $h($n) ?><?php if ($note): ?><br><small><?= $h($note) ?></small><?php endif ?></td><td class="<?= $ok ? 'ok' : ($req ? 'bad' : 'warn') ?>"><?= $ok ? '✓ OK' : ($req ? '✗ Required' : '! Optional') ?></td></tr><?php endforeach ?></table>
<p><small>URL rewriting (mod_rewrite / .htaccess) should be enabled; the site detects its own web address automatically, so it can be moved to any folder or domain later.</small></p></div>
<?php if ($blocking): ?><div class="err">Fix the required items above, then reload this page.</div><?php else: ?>
<form method="post" autocomplete="off"><?php if ($err): ?><div class="err"><?= $h($err) ?></div><?php endif ?>
<div class="card"><h2>2. Database (MySQL / MariaDB, empty)</h2><div class="row"><div><label>Host</label><input name="db_host" value="<?= $h($v['db_host']) ?>" required></div><div><label>Database name</label><input name="db_name" value="<?= $h($v['db_name']) ?>" required></div>
<div><label>Username</label><input name="db_user" value="<?= $h($v['db_user']) ?>" required></div><div><label>Password</label><input name="db_pass" type="password"></div></div></div>
<div class="card"><h2>3. Publisher &amp; administrator</h2><label>Publisher / site name</label><input name="site_name" value="<?= $h($v['site_name']) ?>" required placeholder="e.g. Academic Press">
<div class="row"><div><label>Admin name</label><input name="admin_name" value="<?= $h($v['admin_name']) ?>"></div><div><label>Admin email</label><input name="admin_email" type="email" value="<?= $h($v['admin_email']) ?>" required></div>
<div><label>Password (10+ characters)</label><input name="admin_pass" type="password" required></div><div><label>Repeat password</label><input name="admin_pass2" type="password" required></div></div>
<button class="btn">Install Bookpub</button></div></form>
<?php endif; endif ?></div></body></html>
