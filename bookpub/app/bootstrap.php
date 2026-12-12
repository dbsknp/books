<?php
declare(strict_types=1);
define('ROOT', dirname(__DIR__));

/** True when the visitor reached the site over HTTPS (also behind proxies / CDNs). */
function is_https(): bool {
    $s = $_SERVER;
    return (!empty($s['HTTPS']) && strtolower((string)$s['HTTPS']) !== 'off') || (int)($s['SERVER_PORT'] ?? 0) === 443
        || strtolower((string)($s['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https' || strtolower((string)($s['HTTP_X_FORWARDED_SSL'] ?? '')) === 'on'
        || str_contains((string)($s['HTTP_CF_VISITOR'] ?? ''), 'https') || strtolower((string)($s['REQUEST_SCHEME'] ?? '')) === 'https';
}
/** Web path of the folder Bookpub lives in ('' at the domain root, '/books' in a sub-folder). Never stored anywhere. */
function detect_base(): string {
    $base = rtrim(str_replace('\\', '/', dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/index.php'))), '/');
    $uri = (string)(parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/');
    if ($base !== '' && stripos($uri, $base . '/') !== 0 && strcasecmp($uri, $base) !== 0) {   // some hosts report a script path that is not in the visited URL
        $dr = realpath((string)($_SERVER['DOCUMENT_ROOT'] ?? '')); $rt = realpath(ROOT);
        $base = ($dr && $rt && str_starts_with($rt, $dr)) ? rtrim(str_replace('\\', '/', substr($rt, strlen($dr))), '/') : $base;
    }
    return $base;
}
define('BASE', detect_base());

if (!is_file(ROOT . '/app/config.php')) { header('Location: ' . BASE . '/install/'); exit; }
$CFG = require ROOT . '/app/config.php';

ini_set('session.use_strict_mode', '1');
session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'secure' => is_https(), 'path' => BASE === '' ? '/' : BASE . '/']);
session_name('bookpub_sid');
session_start();

try {
    $PDO = new PDO("mysql:host={$CFG['db_host']};dbname={$CFG['db_name']};charset=utf8mb4", $CFG['db_user'], $CFG['db_pass'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
} catch (PDOException $e) { http_response_code(500); exit('Database connection failed. Check app/config.php.'); }

require ROOT . '/app/lib.php';
require ROOT . '/app/migrate.php';
require ROOT . '/app/mail.php';
require ROOT . '/app/paginate.php';
ensure_schema();
