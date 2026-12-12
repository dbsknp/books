<?php
/* Backup & restore: portable SQL dump (explicit IDs, quoted values) + uploaded files, packed in one ZIP. */
const BACKUP_FORMAT = 1;
const BACKUP_TABLES = ['users', 'settings', 'categories', 'subjects', 'book_types', 'books', 'contributors', 'chapters', 'chapter_contributors', 'payments', 'charge_payments', 'reading_progress', 'bookmarks', 'messages', 'pages', 'review_notes', 'email_log', 'banners', 'journals', 'slug_counters', 'slug_redirects'];
const BACKUP_FILE_DIRS = ['uploads' => ['jpg', 'jpeg', 'png', 'webp', 'gif', 'ico'], 'storage' => ['pdf', 'jpg', 'jpeg', 'png', 'webp']];

function bk_dir(): string { $d = ROOT . '/storage/backups'; if (!is_dir($d)) @mkdir($d, 0755, true); return $d; }
function bk_existing_tables(): array { $have = array_map(fn($r) => strtolower((string)current($r)), all('SHOW TABLES')); return array_values(array_filter(BACKUP_TABLES, fn($t) => in_array($t, $have, true))); }
function bk_columns(string $t): array { return array_column(all("SHOW COLUMNS FROM `$t`"), 'Field'); }
function bk_pk(string $t): array { return array_column(all("SHOW KEYS FROM `$t` WHERE Key_name = 'PRIMARY'"), 'Column_name'); }
function bk_q($v): string { global $PDO; return $v === null ? 'NULL' : $PDO->quote((string)$v); }

/** Writes the whole database as one-statement-per-line SQL. Returns row counts per table. */
function bk_write_sql($fh): array {
    $tables = bk_existing_tables(); $counts = []; $ai = [];
    foreach (all('SELECT TABLE_NAME t, AUTO_INCREMENT a FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()') as $r) if ($r['a'] !== null) $ai[strtolower($r['t'])] = (int)$r['a'];
    $total = 0; $body = '';
    fwrite($fh, "-- Bookpub backup\n-- format: " . BACKUP_FORMAT . "\n-- schema_v: " . SCHEMA_VERSION . "\n-- created: " . gmdate('c') . "\n-- tables: " . implode(',', $tables) . "\n-- auto_increment: " . json_encode(array_intersect_key($ai, array_flip($tables))) . "\n");
    foreach ($tables as $t) {
        $cols = bk_columns($t); $colSql = '`' . implode('`, `', $cols) . '`'; $pk = bk_pk($t); $order = $pk ? ' ORDER BY `' . implode('`, `', $pk) . '`' : '';
        $n = 0; $off = 0; fwrite($fh, "-- table: $t\n");
        do {
            $rows = all("SELECT * FROM `$t`$order LIMIT 400 OFFSET $off"); $off += 400; if (!$rows) break;
            $buf = []; $size = 0;
            foreach ($rows as $r) {
                $vals = []; foreach ($cols as $c) $vals[] = bk_q($r[$c]); $line = '(' . implode(', ', $vals) . ')'; $buf[] = $line; $size += strlen($line); $n++;
                if ($size > 400000) { fwrite($fh, "INSERT INTO `$t` ($colSql) VALUES " . implode(', ', $buf) . ";\n"); $buf = []; $size = 0; }
            }
            if ($buf) fwrite($fh, "INSERT INTO `$t` ($colSql) VALUES " . implode(', ', $buf) . ";\n");
        } while (count($rows) === 400);
        $counts[$t] = $n; $total += $n;
    }
    fwrite($fh, "-- END rows=$total\n");
    return $counts;
}
function bk_site_files(): array {
    $out = [];
    foreach (BACKUP_FILE_DIRS as $dir => $exts) {
        $base = ROOT . '/' . $dir; if (!is_dir($base)) continue;
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) {
            if (!$f->isFile()) continue; $rel = $dir . '/' . str_replace('\\', '/', substr($f->getPathname(), strlen($base) + 1));
            if (str_starts_with($rel, 'storage/backups/') || str_starts_with($rel, 'storage/tmp/')) continue;
            if (in_array(strtolower($f->getExtension()), $exts, true)) $out[$rel] = $f->getPathname();
        }
    }
    return $out;
}
/** Builds a backup on disk. $kind: sql | zip. Returns [path, downloadName] or throws. */
function bk_build(string $kind, ?string $dest = null): array {
    @set_time_limit(0); @ignore_user_abort(true);
    $tmpSql = tempnam(sys_get_temp_dir(), 'bpsql'); $fh = fopen($tmpSql, 'wb'); $counts = bk_write_sql($fh); fclose($fh);
    $stamp = gmdate('Ymd-His');
    if ($kind === 'sql') { $path = $dest ?: tempnam(sys_get_temp_dir(), 'bpbk'); copy($tmpSql, $path); @unlink($tmpSql); return [$path, "bookpub-database-$stamp.sql", $counts]; }
    if (!class_exists('ZipArchive')) { @unlink($tmpSql); throw new RuntimeException('The PHP ZipArchive extension is not available on this server. Use the database (.sql) backup instead.'); }
    $path = $dest ?: tempnam(sys_get_temp_dir(), 'bpbk'); $zip = new ZipArchive();
    if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) { @unlink($tmpSql); throw new RuntimeException('Could not create the ZIP file.'); }
    $files = bk_site_files();
    $zip->addFile($tmpSql, 'database.sql');
    $zip->addFromString('manifest.json', json_encode(['app' => 'bookpub', 'format' => BACKUP_FORMAT, 'schema_v' => SCHEMA_VERSION, 'created' => gmdate('c'), 'php' => PHP_VERSION, 'tables' => $counts, 'files' => count($files), 'note' => 'Contains no domain names or server paths; restore it on any Bookpub installation.'], JSON_PRETTY_PRINT));
    foreach ($files as $rel => $abs) { $zip->addFile($abs, $rel); if (preg_match('~\.(pdf|jpe?g|png|webp|gif)$~i', $rel)) $zip->setCompressionName($rel, ZipArchive::CM_STORE); }
    $zip->close(); @unlink($tmpSql);
    return [$path, "bookpub-full-backup-$stamp.zip", $counts];
}
function bk_stream(string $path, string $name): never {
    while (ob_get_level()) @ob_end_clean();
    header('Content-Type: ' . (str_ends_with($name, '.zip') ? 'application/zip' : 'application/sql')); header('Content-Length: ' . filesize($path));
    header('Content-Disposition: attachment; filename="' . $name . '"'); header('Cache-Control: no-store'); header('X-Content-Type-Options: nosniff');
    readfile($path); exit;
}

// ---------------- restore ----------------
/** A generated backup statement is exactly one INSERT ending in ");" with no other ';' outside quoted text. */
function bk_statement_ok(string $line, array &$meta): bool {
    if (!preg_match('~^INSERT INTO `([a-z_]+)` \(((?:`[a-z_]+`(?:, )?)+)\) VALUES \(~', $line, $m)) return false;
    $stripped = preg_replace("~'(?:[^'\\\\]|\\\\.)*'~s", "''", $line);
    if (substr_count($stripped, ';') !== 1 || !str_ends_with(rtrim($line), ');')) return false;
    $meta = [$m[1], array_map(fn($c) => trim($c, '` '), explode(',', $m[2]))]; return true;
}
/** Dry-run: checks header, tables, columns and the end marker without touching the database. */
function bk_validate_sql(string $file): array {
    $fh = fopen($file, 'rb'); if (!$fh) throw new RuntimeException('Cannot read the backup file.');
    $first = trim((string)fgets($fh)); if ($first !== '-- Bookpub backup') { fclose($fh); throw new RuntimeException('This is not a Bookpub backup file.'); }
    $info = ['format' => 0, 'schema_v' => 0, 'rows' => 0, 'ai' => [], 'end' => false, 'tables' => []]; $colsOf = [];
    while (($line = fgets($fh)) !== false) {
        $line = rtrim($line, "\r\n"); if ($line === '') continue;
        if (str_starts_with($line, '--')) {
            if (preg_match('~^-- format: (\d+)~', $line, $m)) $info['format'] = (int)$m[1];
            if (preg_match('~^-- schema_v: (\d+)~', $line, $m)) $info['schema_v'] = (int)$m[1];
            if (preg_match('~^-- auto_increment: (.*)$~', $line, $m)) $info['ai'] = json_decode($m[1], true) ?: [];
            if (preg_match('~^-- END rows=(\d+)~', $line, $m)) { $info['end'] = true; $info['rows'] = (int)$m[1]; }
            continue;
        }
        $meta = [];
        if (!bk_statement_ok($line, $meta)) { fclose($fh); throw new RuntimeException('The backup contains an unexpected statement and was not restored.'); }
        [$t, $cols] = $meta; if (!in_array($t, BACKUP_TABLES, true)) { fclose($fh); throw new RuntimeException("Unknown table “$t” in backup."); }
        if (!isset($colsOf[$t])) { $have = bk_columns($t); $colsOf[$t] = $have; $bad = array_diff($cols, $have); if ($bad) { fclose($fh); throw new RuntimeException("The backup comes from a newer version (table $t has extra columns: " . implode(', ', $bad) . '). Update Bookpub first.'); } }
        $info['tables'][$t] = true;
    }
    fclose($fh);
    if ($info['format'] !== BACKUP_FORMAT) throw new RuntimeException('Unsupported backup format.');
    if (!$info['end']) throw new RuntimeException('The backup file is incomplete (end marker missing). It was probably cut off during download or upload.');
    return $info;
}
function bk_safe_rel(string $name): ?string {
    $n = str_replace('\\', '/', $name); if ($n === '' || str_contains($n, '..') || str_starts_with($n, '/') || preg_match('~^[A-Za-z]:~', $n) || str_contains($n, "\0")) return null;
    $parts = explode('/', $n); if (count($parts) < 2 || !isset(BACKUP_FILE_DIRS[$parts[0]])) return null;
    foreach ($parts as $p) if ($p === '' || $p[0] === '.') return null;
    $ext = strtolower(pathinfo($n, PATHINFO_EXTENSION)); return in_array($ext, BACKUP_FILE_DIRS[$parts[0]], true) ? $n : null;
}
/** Replaces ALL data with the SQL file's content inside one transaction. Throws (after rolling back) on any problem. */
function bk_restore_sql(string $file, array $info): array {
    global $PDO; @set_time_limit(0); @ignore_user_abort(true);
    $PDO->exec('SET FOREIGN_KEY_CHECKS = 0'); $PDO->beginTransaction(); $n = 0;
    try {
        foreach (array_reverse(bk_existing_tables()) as $t) $PDO->exec("DELETE FROM `$t`");
        $fh = fopen($file, 'rb'); fgets($fh);
        while (($line = fgets($fh)) !== false) { $line = rtrim($line, "\r\n"); if ($line === '' || str_starts_with($line, '--')) continue; $PDO->exec($line); $n++; }
        fclose($fh);
        if ((int)$PDO->query("SELECT COUNT(*) FROM users WHERE role = 'admin'")->fetchColumn() < 1) throw new RuntimeException('The backup contains no administrator account, so restoring it would lock you out. Nothing was changed.');
        $PDO->commit();
    } catch (Throwable $e) { if ($PDO->inTransaction()) $PDO->rollBack(); $PDO->exec('SET FOREIGN_KEY_CHECKS = 1'); throw $e instanceof RuntimeException ? $e : new RuntimeException('Restore failed and was rolled back: ' . $e->getMessage()); }
    $PDO->exec('SET FOREIGN_KEY_CHECKS = 1');
    foreach ($info['ai'] as $t => $next) if (in_array($t, BACKUP_TABLES, true) && (int)$next > 1) { try { $PDO->exec("ALTER TABLE `$t` AUTO_INCREMENT = " . (int)$next); } catch (Throwable $e) {} }   // keep the original ID sequence
    set_setting('schema_v', (string)SCHEMA_VERSION);
    return ['statements' => $n];
}
function bk_restore_files(ZipArchive $zip): array {
    $ok = 0; $skip = 0;
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $name = (string)$zip->getNameIndex($i); if (str_ends_with($name, '/')) continue; $rel = bk_safe_rel($name);
        if ($rel === null) { if ($name !== 'database.sql' && $name !== 'manifest.json') $skip++; continue; }
        $dest = ROOT . '/' . $rel; $dir = dirname($dest); if (!is_dir($dir)) @mkdir($dir, 0755, true);
        $in = $zip->getStream($name); if (!$in) { $skip++; continue; }
        $tmp = $dest . '.part'; $out = fopen($tmp, 'wb'); if (!$out) { fclose($in); $skip++; continue; }
        stream_copy_to_stream($in, $out); fclose($in); fclose($out);
        if (@rename($tmp, $dest)) { @chmod($dest, 0644); $ok++; } else { @unlink($tmp); $skip++; }
    }
    return ['files' => $ok, 'skipped' => $skip];
}
/** Restores an uploaded/server backup (.zip or .sql). Returns a human summary. */
function bk_restore_from(string $path, string $origName): string {
    $isZip = (bool)preg_match('~\.zip$~i', $origName) || file_get_contents($path, false, null, 0, 2) === 'PK'; $sql = $path; $zip = null; $tmpSql = null;
    if ($isZip) {
        if (!class_exists('ZipArchive')) throw new RuntimeException('The PHP ZipArchive extension is not available; upload the database (.sql) file instead.');
        $zip = new ZipArchive(); if ($zip->open($path) !== true) throw new RuntimeException('This ZIP file is damaged or not a backup.');
        $in = $zip->getStream('database.sql'); if (!$in) throw new RuntimeException('This ZIP does not contain database.sql — it is not a Bookpub backup.');
        $tmpSql = tempnam(sys_get_temp_dir(), 'bprs'); $out = fopen($tmpSql, 'wb'); stream_copy_to_stream($in, $out); fclose($in); fclose($out); $sql = $tmpSql;
    }
    try {
        $info = bk_validate_sql($sql);
        [$pre] = bk_build('sql', bk_dir() . '/pre-restore-' . gmdate('Ymd-His') . '.sql');   // safety copy of the current data
        $r = bk_restore_sql($sql, $info); $msg = 'Database restored (' . $r['statements'] . ' statements, ' . $info['rows'] . ' records).';
        if ($zip) { $f = bk_restore_files($zip); $msg .= ' ' . $f['files'] . ' files restored' . ($f['skipped'] ? ', ' . $f['skipped'] . ' skipped as unsafe/unsupported' : '') . '.'; }
        else $msg .= ' No files were included — copy the uploads and storage folders, or restore a full ZIP backup.';
        return $msg;
    } finally { if ($zip) $zip->close(); if ($tmpSql) @unlink($tmpSql); }
}

// ---------------- admin page ----------------
function adm_backup(): void {
    $op = $_POST['op'] ?? ''; $hasZip = class_exists('ZipArchive');
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        try {
            if ($op === 'download') { $kind = ($_POST['kind'] ?? '') === 'sql' ? 'sql' : 'zip'; [$p, $n] = bk_build($kind); register_shutdown_function(fn() => @unlink($p)); bk_stream($p, $n); }
            elseif ($op === 'save') { [$p, $n] = bk_build(($_POST['kind'] ?? '') === 'sql' ? 'sql' : 'zip', bk_dir() . '/' . (($_POST['kind'] ?? '') === 'sql' ? 'database-' : 'full-') . gmdate('Ymd-His') . (($_POST['kind'] ?? '') === 'sql' ? '.sql' : '.zip')); flash('Backup saved on the server: ' . basename($p) . '.'); }
            elseif ($op === 'delete' || $op === 'dl' || $op === 'restore_saved') {
                $f = basename((string)($_POST['file'] ?? '')); $p = bk_dir() . '/' . $f; if (!preg_match('~^[A-Za-z0-9._-]+\.(zip|sql)$~', $f) || !is_file($p)) throw new RuntimeException('File not found.');
                if ($op === 'delete') { unlink($p); flash('Deleted.'); }
                elseif ($op === 'dl') bk_stream($p, $f);
                else { if (empty($_POST['confirm'])) throw new RuntimeException('Tick the confirmation box first.'); $msg = bk_restore_from($p, $f); session_destroy(); session_start(); flash($msg . ' Please log in again.'); redirect('admin/login'); }
            }
            elseif ($op === 'restore') {
                if (empty($_POST['confirm'])) throw new RuntimeException('Tick the confirmation box to confirm that all current data will be replaced.');
                $u = $_FILES['backup'] ?? null; if (!$u || $u['error'] !== UPLOAD_ERR_OK) throw new RuntimeException('Choose a backup file (upload failed or file too large — check upload_max_filesize/post_max_size: ' . ini_get('upload_max_filesize') . ' / ' . ini_get('post_max_size') . ').');
                if (!preg_match('~\.(zip|sql)$~i', $u['name'])) throw new RuntimeException('Only .zip or .sql backups can be restored.');
                $msg = bk_restore_from($u['tmp_name'], $u['name']); session_destroy(); session_start(); flash($msg . ' Please log in again.'); redirect('admin/login');
            }
        } catch (Throwable $e) { flash($e->getMessage(), 'err'); }
        redirect('admin/backup');
    }
    $files = []; foreach (glob(bk_dir() . '/*.{zip,sql}', GLOB_BRACE) ?: [] as $f) $files[] = ['name' => basename($f), 'size' => filesize($f), 'time' => filemtime($f)]; usort($files, fn($a, $b) => $b['time'] <=> $a['time']);
    $pg = paginate(count($files), per_page(true)); $files = array_slice($files, $pg['offset'], $pg['per']);
    $nf = count(bk_site_files()); $nb = (int)one('SELECT COUNT(*) n FROM books')['n'];
    admin_start('Backup & restore', 'backup'); echo '<h1>Backup &amp; restore</h1>';
    echo '<div class="stats"><div class="stat"><b>' . $nb . '</b>books</div><div class="stat"><b>' . (int)one('SELECT COUNT(*) n FROM chapters')['n'] . '</b>chapters</div><div class="stat"><b>' . (int)one('SELECT COUNT(*) n FROM users')['n'] . '</b>user accounts</div><div class="stat"><b>' . $nf . '</b>uploaded files</div></div>';
    echo '<div class="panel"><h3>1. Create a backup</h3><p>A <b>full backup</b> (.zip) holds the whole database with its IDs and relationships, all settings, and every uploaded file (covers, logos, PDFs). It contains no domain names or server paths, so it restores on any hosting account or folder.</p><form method="post" style="display:flex;gap:8px;flex-wrap:wrap">' . csrf_field() . '<input type="hidden" name="op" value="download">';
    echo '<button class="btn" name="kind" value="zip"' . ($hasZip ? '' : ' disabled title="ZipArchive not available"') . '>⬇ Download full backup (.zip)</button><button class="btn alt" name="kind" value="sql">⬇ Download database only (.sql)</button></form>';
    echo '<form method="post" style="margin-top:10px;display:flex;gap:8px;flex-wrap:wrap">' . csrf_field() . '<input type="hidden" name="op" value="save"><button class="btn ghost" name="kind" value="zip"' . ($hasZip ? '' : ' disabled') . '>Save a full copy on the server</button><button class="btn ghost" name="kind" value="sql">Save a database copy on the server</button></form>';
    echo '<p class="hint">Backups contain user accounts, password hashes and payment/email settings — store them safely.</p></div>';
    echo '<div class="panel"><h3>2. Restore from a backup</h3><div class="flash warn"><b>This replaces all current books, chapters, users, settings and files</b> with the backup’s content. A safety copy of the current data is saved first (see list below). You will be logged out and must sign in with an account from the backup.</div>';
    echo '<form method="post" enctype="multipart/form-data">' . csrf_field() . '<input type="hidden" name="op" value="restore"><div class="fld"><label>Backup file (.zip full backup or .sql)</label><input type="file" name="backup" accept=".zip,.sql" required><span class="hint">Server upload limit: ' . e(ini_get('upload_max_filesize')) . ' (post limit ' . e(ini_get('post_max_size')) . '). For a bigger backup, upload it to storage/backups by FTP and restore it from the list below.</span></div>';
    echo '<label><input type="checkbox" name="confirm" value="1" required style="width:auto"> I understand that all current data will be replaced.</label><p><button class="btn red">Restore backup</button></p></form></div>';
    echo '<div class="panel"><h3>3. Backups stored on the server</h3>';
    if (!$files) echo '<p>None yet.</p>'; else {
        echo '<table class="t"><tr><th>File</th><th>Size</th><th>Created</th><th></th></tr>';
        foreach ($files as $f) echo '<tr><td><code>' . e($f['name']) . '</code></td><td>' . round($f['size'] / 1048576, 2) . ' MB</td><td>' . e(gmdate('Y-m-d H:i', $f['time'])) . ' UTC</td><td style="white-space:nowrap"><form method="post" style="display:flex;gap:4px;flex-wrap:wrap">' . csrf_field() . '<input type="hidden" name="file" value="' . e($f['name']) . '"><button class="btn sm ghost" name="op" value="dl">Download</button><label style="font-size:.78rem"><input type="checkbox" name="confirm" value="1" style="width:auto"> confirm</label><button class="btn sm alt" name="op" value="restore_saved">Restore</button><button class="btn sm red" name="op" value="delete" onclick="return confirm(\'Delete this backup file?\')">Delete</button></form></td></tr>';
        echo '</table>' . pager_html($pg, true);
    }
    echo '</div>'; admin_end();
}
