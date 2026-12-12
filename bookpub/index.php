<?php
// Last-resort error handling: log every uncaught error, show a friendly page, and repair missing database structure automatically.
set_exception_handler(function (Throwable $e): void {
    $line = get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine();
    $dir = __DIR__ . '/storage/logs'; if (!is_dir($dir)) @mkdir($dir, 0755, true);
    @file_put_contents($dir . '/error.log', gmdate('c') . ' ' . ($_SERVER['REQUEST_METHOD'] ?? '') . ' ' . ($_SERVER['REQUEST_URI'] ?? '') . ' ' . $line . "\n", FILE_APPEND | LOCK_EX);
    $healed = []; $admin = false;
    try { if (function_exists('schema_heal') && preg_match('~Unknown column|doesn.t exist|Base table or view not found|Column count~i', $e->getMessage())) $healed = schema_heal(); } catch (Throwable $x) {}
    try { $u = function_exists('current_user') ? current_user() : null; $admin = $u && $u['role'] === 'admin'; } catch (Throwable $x) {}
    if (!headers_sent()) { http_response_code(500); header('Content-Type: text/html; charset=utf-8'); }
    echo '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Error</title><body style="font:16px system-ui;max-width:640px;margin:12vh auto;padding:0 16px"><h1>Something went wrong</h1><p>The request could not be completed.</p>';
    if ($healed) echo '<p><b>The database structure was incomplete and has been repaired automatically. Please repeat what you were doing.</b></p>';
    if ($admin) echo '<pre style="white-space:pre-wrap;background:#f4f4f4;padding:10px;border-radius:6px">' . htmlspecialchars($line . ($healed ? "\n\nRepaired:\n- " . implode("\n- ", $healed) : '')) . '</pre><p>This is also saved in storage/logs/error.log (Admin → Site repair).</p>';
    echo '<p><a href="javascript:history.back()">Go back</a></p>';
});
register_shutdown_function(function (): void {
    $e = error_get_last(); if ($e && in_array($e['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) { $dir = __DIR__ . '/storage/logs'; if (!is_dir($dir)) @mkdir($dir, 0755, true); @file_put_contents($dir . '/error.log', gmdate('c') . ' FATAL ' . $e['message'] . ' @ ' . basename($e['file']) . ':' . $e['line'] . "\n", FILE_APPEND | LOCK_EX); }
});
require __DIR__ . '/app/bootstrap.php';
require ROOT . '/app/layout.php';
require ROOT . '/app/public.php';
require ROOT . '/app/reader.php';
require ROOT . '/app/pay.php';
require ROOT . '/app/chapters.php';
require ROOT . '/app/admin.php';
require ROOT . '/app/admin2.php';
require ROOT . '/app/account.php';
require ROOT . '/app/backup.php';
require ROOT . '/app/charge.php';
require ROOT . '/app/oai.php';

if (isset($_GET['media'])) { $mm = explode('/', (string)$_GET['media'], 2); if (count($mm) === 2) pub_media($mm[0], $mm[1]); http_response_code(404); exit; }

$path = trim(substr((string)parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), strlen(BASE)), '/');
$seg = $path === '' ? [] : explode('/', $path);

if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($seg[1]) && in_array($seg[0], ['book', 'read', 'download', 'pdf', 'page'], true)) {
    $new = $seg;
    if ($seg[0] === 'page') { if ($a = slug_alias('page', $seg[1])) $new[1] = $a; }
    else {
        if ($a = slug_alias('book', $seg[1])) $new[1] = $a;
        if (isset($seg[3]) && $seg[2] === 'chapter') { $bid = (int)(one('SELECT id FROM books WHERE slug = ?', [$new[1]])['id'] ?? 0); if ($c = slug_alias('chapter', $seg[3], $bid)) $new[3] = $c; }
    }
    if ($new !== $seg) { header('Location: ' . url(implode('/', $new)) . (($_SERVER['QUERY_STRING'] ?? '') !== '' ? '?' . $_SERVER['QUERY_STRING'] : ''), true, 301); exit; }
}
switch ($seg[0] ?? '') {
    case '': pub_home(); break;
    case 'admin': admin_route(array_slice($seg, 1)); break;
    case 'catalogue': pub_catalogue(); break;
    case 'book':
        if (isset($seg[3]) && $seg[2] === 'chapter') pub_chapter($seg[1], $seg[3]);
        elseif (isset($seg[1])) pub_book($seg[1]); else pub_404();
        break;
    case 'page': isset($seg[1]) ? pub_page($seg[1]) : pub_404(); break;
    case 'contact': pub_contact(); break;
    case 'read': isset($seg[1]) ? pub_read($seg[1]) : pub_404(); break;
    case 'pdf': isset($seg[1]) ? pub_pdf($seg[1]) : pub_404(); break;
    case 'api': api_route($seg[1] ?? ''); break;
    case 'pay': pay_route(array_slice($seg, 1)); break;
    case 'download':
        if (isset($seg[3]) && $seg[2] === 'chapter') pub_chapter_download($seg[1], $seg[3]);
        elseif (isset($seg[1])) pub_download($seg[1]); else pub_404();
        break;
    case 'login': case 'register': case 'forgot': case 'reset': case 'logout': case 'account':
        account_route($seg[0] === 'account' ? array_slice($seg, 1) : $seg); break;
    case 'media': isset($seg[2]) ? pub_media($seg[1], $seg[2]) : pub_404(); break;
    case 'oai': route_oai(); break;
    case 'pay-online': route_charge(array_slice($seg, 1)); break;
    case 'sitemap.xml': pub_sitemap(); break;
    case 'robots.txt': header('Content-Type: text/plain'); echo "User-agent: *\nDisallow: /admin/\nDisallow: /read/\nDisallow: /pdf/\nDisallow: /account/\nSitemap: " . site_url('sitemap.xml') . "\n"; break;
    default: pub_404();
}
