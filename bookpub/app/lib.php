<?php
// ---------- database ----------
function q(string $sql, array $p = []): PDOStatement { global $PDO; $s = $PDO->prepare($sql); $s->execute($p); return $s; }
function one(string $sql, array $p = []) { return q($sql, $p)->fetch() ?: null; }
function all(string $sql, array $p = []): array { return q($sql, $p)->fetchAll(); }
function last_id(): int { global $PDO; return (int)$PDO->lastInsertId(); }

// ---------- output / urls ----------
function e($v): string { return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function url(string $p = ''): string {
    // Images are always requested as index.php?media=… : a PHP address with no .jpg/.png ending, so hosting rules for
    // image files (hotlink protection, static-file servers, nginx caching rules) can never intercept or block them.
    if (strncmp($p, 'media/', 6) === 0) return BASE . '/index.php?media=' . rawurlencode(substr($p, 6));
    return BASE . '/' . ltrim($p, '/');
}
function site_host(): string {
    $h = (string)($_SERVER['HTTP_HOST'] ?? ''); if (!preg_match('~^[A-Za-z0-9.\-]+(:\d{1,5})?$|^\[[0-9a-f:]+\](:\d{1,5})?$~i', $h)) $h = (string)($_SERVER['SERVER_NAME'] ?? 'localhost');
    return $h;
}
/** Absolute URL built from the current request (no domain is stored). An optional "site_url" in app/config.php can force one canonical address. */
function site_url(string $p = ''): string {
    global $CFG; $fixed = trim((string)($CFG['site_url'] ?? ''));
    if ($fixed !== '' && preg_match('~^https?://[^\s]+$~i', $fixed)) { $pp = url($p); return rtrim($fixed, '/') . (BASE !== '' && str_starts_with($pp, BASE) ? substr($pp, strlen(BASE)) : $pp); }
    return (is_https() ? 'https' : 'http') . '://' . site_host() . url($p);
}
function redirect(string $p): never { header('Location: ' . (str_starts_with($p, 'http') ? $p : url($p))); exit; }
function flash(?string $msg = null, string $type = 'ok'): array {
    if ($msg !== null) { $_SESSION['flash'][] = [$type, $msg]; return []; }
    $f = $_SESSION['flash'] ?? []; unset($_SESSION['flash']); return $f;
}
function slugify(string $s): string {
    $t = @iconv('UTF-8', 'ASCII//TRANSLIT', $s); if ($t) $s = $t;
    $s = strtolower(trim(preg_replace('~[^A-Za-z0-9]+~', '-', $s), '-'));
    return $s !== '' ? substr($s, 0, 120) : 'item';
}
function unique_slug(string $table, string $base, int $ignoreId = 0): string {
    $slug = $base; $i = 2;
    while (one("SELECT id FROM $table WHERE slug = ? AND id <> ?", [$slug, $ignoreId])) $slug = $base . '-' . $i++;
    return $slug;
}

// ---------- sequential numeric slugs ----------
/**
 * Next dynamic slug for a module: 1, 2, 3 … (never zero-padded). The last number is stored in slug_counters,
 * so deleting records never causes a number to be reused and the sequence never resets.
 * $bookId scopes chapter numbering to a book. Predefined (fixed) slugs are never touched.
 */
function next_slug(string $scope, string $table, ?int $bookId = null): string {
    if (!preg_match('~^[a-z_]+$~', $table)) throw new InvalidArgumentException('bad table');
    $scope = $bookId !== null ? "$scope:$bookId" : $scope;
    for ($i = 0; $i < 5000; $i++) {
        $row = one('SELECT last_value FROM slug_counters WHERE scope = ?', [$scope]);
        $cur = $row ? (int)$row['last_value'] : 0; $next = $cur + 1;
        if ($row) $ok = q('UPDATE slug_counters SET last_value = ? WHERE scope = ? AND last_value = ?', [$next, $scope, $cur])->rowCount() === 1;
        else { try { q('INSERT INTO slug_counters (scope, last_value) VALUES (?, ?)', [$scope, $next]); $ok = true; } catch (PDOException $e) { $ok = false; } }
        if (!$ok) continue;
        $taken = $bookId !== null ? one("SELECT 1 FROM $table WHERE book_id = ? AND slug = ?", [$bookId, (string)$next]) : one("SELECT 1 FROM $table WHERE slug = ?", [(string)$next]);
        if (!$taken) return (string)$next;   // an existing fixed slug equal to this number is skipped, counter stays ahead
    }
    throw new RuntimeException('Could not allocate a slug');
}

// ---------- converting older title-based slugs to numbers ----------
const FIXED_SLUGS = [
    'categories' => ['science', 'arts-humanities', 'social-sciences'],
    'book_types' => ['graduate-level-books', 'postgraduate-level-books', 'undergraduate-textbooks', 'postgraduate-textbooks', 'reference-books', 'research-books', 'academic-books', 'professional-books', 'general-books', 'thesis-dissertation', 'edited-books', 'conference-proceedings', 'other'],
    'pages' => ['about', 'thesis-dissertation', 'edited-book', 'author-guidelines', 'publication-charges'],
];
function slug_is_number(?string $s): bool { return (bool)preg_match('~^[1-9][0-9]*$~', (string)$s); }
function slug_pending_rows(string $table): array {
    $fixed = FIXED_SLUGS[$table] ?? [];
    return array_values(array_filter(all("SELECT * FROM $table ORDER BY " . ($table === 'pages' ? 'slug' : ($table === 'chapters' ? 'book_id, sort_order, id' : 'id'))), fn($r) => !slug_is_number($r['slug']) && !in_array((string)$r['slug'], $fixed, true)));
}
function slug_pending_counts(): array {
    $o = []; foreach (['books', 'chapters', 'categories', 'subjects', 'book_types', 'pages', 'banners'] as $t) { $n = count(slug_pending_rows($t)); if ($n) $o[$t] = $n; } return $o;
}
/** Gives every dynamic record that still has a title-based slug the next number. Fixed (predefined) slugs stay. Old URLs keep working through 301 redirects. */
function renumber_slugs(): array {
    $done = []; $scope = ['books' => 'book', 'categories' => 'category', 'subjects' => 'subject', 'book_types' => 'type', 'pages' => 'page'];
    $redir = fn($sc, $bid, $old, $new) => q('INSERT INTO slug_redirects (scope, book_id, old_slug, new_slug) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE new_slug = VALUES(new_slug)', [$sc, $bid, $old, $new]);
    foreach (['categories', 'subjects', 'book_types', 'pages', 'books', 'banners'] as $t) {
        foreach (slug_pending_rows($t) as $r) {
            $old = (string)$r['slug']; $new = next_slug($t, $t);
            if ($t === 'pages') q('UPDATE pages SET slug = ? WHERE slug = ?', [$new, $old]); else q("UPDATE $t SET slug = ? WHERE id = ?", [$new, $r['id']]);
            if (isset($scope[$t]) && $old !== '') $redir($scope[$t], 0, $old, $new);
            $done[$t] = ($done[$t] ?? 0) + 1;
        }
    }
    foreach (slug_pending_rows('chapters') as $r) {
        $old = (string)$r['slug']; $new = next_slug('chapters', 'chapters', (int)$r['book_id']);
        q('UPDATE chapters SET slug = ? WHERE id = ?', [$new, $r['id']]); if ($old !== '') $redir('chapter', (int)$r['book_id'], $old, $new);
        $done['chapters'] = ($done['chapters'] ?? 0) + 1;
    }
    return $done;
}
function slug_alias(string $scope, string $slug, int $bookId = 0): ?string {
    if ($slug === '' || ctype_digit($slug)) return null;
    $r = one('SELECT new_slug FROM slug_redirects WHERE scope = ? AND book_id = ? AND old_slug = ?', [$scope, $bookId, $slug]);
    return $r ? $r['new_slug'] : null;
}

// ---------- settings ----------
function settings_all(): array {
    static $s = null;
    if ($s === null) { $s = []; foreach (all('SELECT k, v FROM settings') as $r) $s[$r['k']] = $r['v']; }
    return $s;
}
function setting(string $k, string $d = ''): string { $s = settings_all(); return ($s[$k] ?? '') !== '' ? $s[$k] : $d; }
function set_setting(string $k, string $v): void {
    q('INSERT INTO settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)', [$k, $v]);
}

// ---------- security ----------
function csrf_token(): string { return $_SESSION['csrf'] ??= bin2hex(random_bytes(32)); }
function csrf_field(): string { return '<input type="hidden" name="_csrf" value="' . csrf_token() . '">'; }
function csrf_check(): void {
    if (!hash_equals($_SESSION['csrf'] ?? '', (string)($_POST['_csrf'] ?? ''))) { http_response_code(419); exit('Session expired. Go back and try again.'); }
}
function current_user(): ?array {
    static $u = false;
    if ($u === false) $u = isset($_SESSION['uid']) ? one('SELECT id,name,email,role FROM users WHERE id = ?', [$_SESSION['uid']]) : null;
    return $u;
}
function require_admin(): array {
    $u = current_user();
    if (!$u || $u['role'] !== 'admin') redirect('admin/login');
    return $u;
}
function client_ip(): string { return substr($_SERVER['REMOTE_ADDR'] ?? '0', 0, 64); }

// ---------- validation ----------
function isbn_clean(string $s): string { return strtoupper(preg_replace('~[^0-9Xx]~', '', $s)); }
function isbn_valid(string $raw): bool {
    $s = isbn_clean($raw);
    if (strlen($s) === 13 && ctype_digit($s)) {
        $sum = 0; for ($i = 0; $i < 12; $i++) $sum += (int)$s[$i] * ($i % 2 ? 3 : 1);
        return ((10 - $sum % 10) % 10) === (int)$s[12];
    }
    if (strlen($s) === 10 && preg_match('~^\d{9}[\dX]$~', $s)) {
        $sum = 0; for ($i = 0; $i < 10; $i++) $sum += ($s[$i] === 'X' ? 10 : (int)$s[$i]) * (10 - $i);
        return $sum % 11 === 0;
    }
    return false;
}
function isbn_pretty(string $s): string {
    $s = isbn_clean($s);
    return strlen($s) === 13 ? substr($s, 0, 3) . '-' . substr($s, 3) : $s;
}
function doi_valid(string $d): bool { return (bool)preg_match('~^10\.\d{4,9}/\S+$~', $d); }

// ---------- uploads ----------
function save_upload(string $field, array $exts, string $dir, int $maxBytes, ?string &$err = null): ?string {
    if (empty($_FILES[$field]['name']) || $_FILES[$field]['error'] === UPLOAD_ERR_NO_FILE) return null;
    $f = $_FILES[$field];
    if ($f['error'] !== UPLOAD_ERR_OK) { $err = 'Upload failed (code ' . $f['error'] . ').'; return null; }
    if ($f['size'] > $maxBytes) { $err = 'File too large (max ' . round($maxBytes / 1048576) . ' MB).'; return null; }
    $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, $exts, true)) { $err = 'File type not allowed.'; return null; }
    if ($ext === 'pdf') {
        if (file_get_contents($f['tmp_name'], false, null, 0, 5) !== '%PDF-') { $err = 'Not a valid PDF.'; return null; }
    } elseif ($ext === 'ico') {
        if (file_get_contents($f['tmp_name'], false, null, 0, 4) !== "\0\0\1\0") { $err = 'Not a valid .ico file.'; return null; }
    } elseif ($ext !== 'svg' && !@getimagesize($f['tmp_name'])) { $err = 'Not a valid image.'; return null; }
    if (!is_dir($dir)) mkdir($dir, 0755, true);
    $name = bin2hex(random_bytes(10)) . '.' . $ext;
    if (!move_uploaded_file($f['tmp_name'], "$dir/$name")) { $err = 'Could not save file.'; return null; }
    @chmod("$dir/$name", 0644);   // web server must be able to read it (PHP temp files are created 0600)
    return $name;
}
/** Creates a 400x600 (2:3) JPEG thumbnail, cropping to cover. Original is never modified. */
function make_thumb(string $src, string $dest, int $w = 400, int $h = 600): bool {
    if (!function_exists('imagecreatetruecolor')) return false;
    $info = @getimagesize($src); if (!$info) return false;
    $lim = trim((string)ini_get('memory_limit')); $unit = strtolower(substr($lim, -1)); $bytes = (int)$lim * (['g' => 1073741824, 'm' => 1048576, 'k' => 1024][$unit] ?? 1);
    if ($bytes > 0 && $info[0] * $info[1] * 5 > $bytes * 0.8 - memory_get_usage()) { @ini_set('memory_limit', '512M'); $bytes = 536870912; if ($info[0] * $info[1] * 5 > $bytes * 0.8) return false; }   // too big to resize on this host: skip the thumbnail, the original still shows
    $img = match ($info[2]) { IMAGETYPE_JPEG => @imagecreatefromjpeg($src), IMAGETYPE_PNG => @imagecreatefrompng($src),
        IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($src) : false, default => false };
    if (!$img) return false;
    [$sw, $sh] = [imagesx($img), imagesy($img)];
    $scale = max($w / $sw, $h / $sh);
    $cw = (int)round($w / $scale); $ch = (int)round($h / $scale);
    $cx = (int)(($sw - $cw) / 2); $cy = (int)(($sh - $ch) / 2);
    $out = imagecreatetruecolor($w, $h);
    imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255));
    imagecopyresampled($out, $img, 0, 0, $cx, $cy, $w, $h, $cw, $ch);
    $ok = imagejpeg($out, $dest, 84); if ($ok) @chmod($dest, 0644); return $ok;
}
function pdf_page_count(string $path): ?int {
    $c = @file_get_contents($path); if ($c === false) return null;
    if (preg_match_all('~/Type\s*/Pages\b[^>]*?/Count\s+(\d+)~s', $c, $m) && $m[1]) return (int)max($m[1]);
    return null;
}

// ---------- books ----------
const LICENSES = ['All rights reserved', 'CC BY 4.0', 'CC BY-SA 4.0', 'CC BY-NC 4.0', 'CC BY-NC-SA 4.0', 'CC BY-ND 4.0', 'CC BY-NC-ND 4.0', 'CC0 1.0'];
const STATUSES = ['submitted' => 'Submitted', 'under_review' => 'Under review', 'revision' => 'Revision requested', 'approved' => 'Approved', 'published' => 'Published', 'rejected' => 'Rejected'];
const ACCESS = ['open' => 'Open Access', 'paid' => 'Paid Access', 'protected' => 'Protected Reading'];

function license_url(string $l): ?string {
    if ($l === 'CC0 1.0') return 'https://creativecommons.org/publicdomain/zero/1.0/';
    if (preg_match('~^CC ([A-Z-]+) (\d\.\d)$~', $l, $m)) return 'https://creativecommons.org/licenses/' . strtolower($m[1]) . '/' . $m[2] . '/';
    return null;
}
function copyright_line(array $b): string {
    $holder = trim((string)$b['copyright_holder']) ?: (trim((string)$b['publisher_name']) ?: setting('publisher_name', setting('site_name', 'Publisher')));
    $year = $b['publication_date'] ? substr($b['publication_date'], 0, 4) : date('Y');
    return "© $year $holder";
}
function contributors(int $bookId, ?string $role = null): array {
    return all('SELECT * FROM contributors WHERE book_id = ?' . ($role ? ' AND role = ?' : '') . ' ORDER BY sort_order, id', $role ? [$bookId, $role] : [$bookId]);
}
function book_is_edited(int $bookId): bool {
    static $c = [];
    if (!isset($c[$bookId])) { $r = one('SELECT t.is_edited FROM books b JOIN book_types t ON t.id = b.book_type_id WHERE b.id = ?', [$bookId]); $c[$bookId] = $r ? (bool)$r['is_edited'] : false; }
    return $c[$bookId];
}
/** Edited books list ONLY editors; other books list authors (editors only as a fallback when no author exists). */
function names_line(int $bookId): string {
    $eds = contributors($bookId, 'editor');
    $suffix = fn(array $l) => count($l) > 1 ? ' (Eds.)' : ' (Ed.)';
    if (book_is_edited($bookId)) return $eds ? implode(', ', array_column($eds, 'name')) . $suffix($eds) : '';
    $au = contributors($bookId, 'author');
    if ($au) return implode(', ', array_column($au, 'name'));
    return $eds ? implode(', ', array_column($eds, 'name')) . $suffix($eds) : '';
}
function cover_url(array $b, bool $thumb = true): string {
    $useThumb = $thumb && $b['thumb_path'];
    $p = $useThumb ? $b['thumb_path'] : $b['cover_path'];
    return $p ? url('media/' . ($useThumb ? 'thumbs' : 'covers') . '/' . $p) : url('assets/no-cover.svg');
}


// ---------- DOI links ----------
function doi_resolver(): string { $r = rtrim(trim(setting('doi_resolver', 'https://doi.org')), '/'); return preg_match('~^https?://[^\s]+$~', $r) ? $r : 'https://doi.org'; }
function doi_link(string $doi): string { return doi_resolver() . '/' . implode('/', array_map('rawurlencode', explode('/', trim($doi)))); }
function doi_html(?string $doi): string { return $doi ? '<a href="' . e(doi_link($doi)) . '" rel="noopener">' . e(doi_link($doi)) . '</a>' : ''; }

// ---------- rich text (sanitised HTML) ----------
const RICH_TAGS = ['p', 'br', 'b', 'strong', 'i', 'em', 'u', 'sub', 'sup', 'ul', 'ol', 'li', 'h3', 'h4', 'h5', 'blockquote', 'a', 'table', 'thead', 'tbody', 'tr', 'th', 'td', 'div'];
function clean_html(string $h): string {
    $h = trim($h); if ($h === '') return '';
    if (!class_exists('DOMDocument')) {
        $x = strip_tags($h, '<' . implode('><', array_diff(RICH_TAGS, ['a'])) . '>'); return trim(preg_replace('~<(\w+)\s[^>]*>~', '<$1>', $x));
    }
    libxml_use_internal_errors(true);
    $d = new DOMDocument('1.0', 'UTF-8');
    $d->loadHTML('<?xml encoding="utf-8"?><div id="rr">' . $h . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
    $root = $d->getElementById('rr'); if (!$root) return e(strip_tags($h));
    $walk = function (DOMNode $n) use (&$walk, $d) {
        foreach (iterator_to_array($n->childNodes) as $c) {
            if ($c->nodeType === XML_COMMENT_NODE) { $n->removeChild($c); continue; }
            if ($c->nodeType !== XML_ELEMENT_NODE) continue;
            $tag = strtolower($c->nodeName);
            if (in_array($tag, ['script', 'style', 'iframe', 'object', 'embed', 'form', 'input', 'button', 'textarea', 'select', 'svg', 'math', 'link', 'meta'], true)) { $n->removeChild($c); continue; }
            $walk($c);
            if (!in_array($tag, RICH_TAGS, true)) { while ($c->firstChild) $n->insertBefore($c->firstChild, $c); $n->removeChild($c); continue; }
            $href = $tag === 'a' ? trim($c->getAttribute('href')) : '';
            foreach (iterator_to_array($c->attributes) as $at) $c->removeAttribute($at->nodeName);
            if ($tag === 'a') {
                if (preg_match('~^(https?://|mailto:|/)~i', $href)) { $c->setAttribute('href', $href); $c->setAttribute('rel', 'nofollow noopener'); }
                else { while ($c->firstChild) $n->insertBefore($c->firstChild, $c); $n->removeChild($c); }
            }
        }
    };
    $walk($root); $out = '';
    foreach ($root->childNodes as $c) $out .= $d->saveHTML($c);
    return trim($out);
}
/** Renders stored text: HTML (already sanitised) or legacy plain text. */
function rich(?string $v): string {
    $v = trim((string)$v); if ($v === '') return '';
    return preg_match('~<[a-z][^>]*>~i', $v) ? clean_html($v) : nl2br(e($v));
}
function rich_text(?string $v): string { return trim(html_entity_decode(strip_tags(str_replace(['</p>', '<br>', '<br/>', '</li>'], ' ', (string)$v)), ENT_QUOTES, 'UTF-8')); }
function has_text(?string $v): bool { return rich_text($v) !== ''; }

// ---------- visibility helpers (public side hides anything empty) ----------
function pages_with_content(): array {
    static $p = null;
    if ($p === null) { $p = []; foreach (all('SELECT slug, content FROM pages') as $r) if (has_text($r['content']) || stripos((string)$r['content'], '<img') !== false) $p[$r['slug']] = true; }
    return $p;
}
function nonempty_categories(int $limit = 0): array {
    return all("SELECT * FROM (SELECT c.*, (SELECT COUNT(*) FROM books b WHERE b.category_id = c.id AND b.status = 'published') AS n FROM categories c) x WHERE x.n > 0 ORDER BY x.sort_order, x.name" . ($limit ? " LIMIT $limit" : ''));
}
/** Categories shown on the public site: only those with published books, unless the admin chose to show empty ones too. */
function visible_categories(int $limit = 0): array {
    if (setting('show_empty_categories') !== '1') return nonempty_categories($limit);
    return all("SELECT c.*, (SELECT COUNT(*) FROM books b WHERE b.category_id = c.id AND b.status = 'published') AS n FROM categories c ORDER BY c.sort_order, c.name" . ($limit ? " LIMIT $limit" : ''));
}
function visible_types(): array {
    if (setting('show_empty_types') !== '1') return nonempty_types();
    return all("SELECT t.*, (SELECT COUNT(*) FROM books b WHERE b.book_type_id = t.id AND b.status = 'published') AS n FROM book_types t ORDER BY t.sort_order, t.name");
}
function visible_subjects(): array {
    $w = setting('show_empty_subjects') === '1' ? '' : " WHERE EXISTS (SELECT 1 FROM books b WHERE b.subject_id = s.id AND b.status = 'published')";
    return all("SELECT s.*, c.name cname FROM subjects s JOIN categories c ON c.id = s.category_id$w ORDER BY c.sort_order, c.name, s.name");
}
function nonempty_types(): array {
    return all("SELECT * FROM (SELECT t.*, (SELECT COUNT(*) FROM books b WHERE b.book_type_id = t.id AND b.status = 'published') AS n FROM book_types t) x WHERE x.n > 0 ORDER BY x.sort_order, x.name");
}
function active_journals(): array { return all("SELECT * FROM journals WHERE active = 1 AND url <> '' ORDER BY sort_order, id"); }


// ---------- media (images served through PHP when direct file access fails) ----------
function pub_media(string $dir, string $file): void {
    session_write_close(); @ini_set('display_errors', '0'); while (ob_get_level()) @ob_end_clean();
    $types = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'ico' => 'image/x-icon', 'gif' => 'image/gif'];
    $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
    if (!in_array($dir, ['covers', 'thumbs', 'site'], true) || !preg_match('~^[A-Za-z0-9._-]+$~', $file) || !isset($types[$ext])) { http_response_code(404); exit; }
    $path = ROOT . '/uploads/' . $dir . '/' . $file;
    if (!is_file($path)) {   // transferred from Windows/FTP: names may differ in case, or be stored as "uploads\\covers\\name" in the site root
        foreach (@scandir(ROOT . '/uploads/' . $dir) ?: [] as $n) if (strcasecmp($n, $file) === 0) { $path = ROOT . '/uploads/' . $dir . '/' . $n; break; }
        if (!is_file($path) && is_file(ROOT . '/uploads\\' . $dir . '\\' . $file)) $path = ROOT . '/uploads\\' . $dir . '\\' . $file;
    }
    if (!is_file($path) && $dir === 'thumbs') {   // thumbnail missing after a transfer: use the original cover instead
        foreach (glob(ROOT . '/uploads/covers/' . pathinfo($file, PATHINFO_FILENAME) . '.*') ?: [] as $g) { if (isset($types[strtolower(pathinfo($g, PATHINFO_EXTENSION))])) { $path = $g; $ext = strtolower(pathinfo($g, PATHINFO_EXTENSION)); break; } }
    }
    if (!is_file($path) || !is_readable($path)) {
        if ($dir === 'site') { http_response_code(404); exit; }
        header('Content-Type: image/svg+xml'); header('Cache-Control: no-cache'); readfile(ROOT . '/assets/no-cover.svg'); exit;   // never a broken-image icon for covers
    }
    $mt = filemtime($path); $etag = '"' . md5($file . $mt . filesize($path)) . '"';
    header('ETag: ' . $etag); header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $mt) . ' GMT'); header('Cache-Control: public, max-age=2592000'); header('X-Content-Type-Options: nosniff');
    if (($_SERVER['HTTP_IF_NONE_MATCH'] ?? '') === $etag) { http_response_code(304); exit; }
    header('Content-Type: ' . $types[$ext]); header('Content-Length: ' . filesize($path)); readfile($path); exit;
}
