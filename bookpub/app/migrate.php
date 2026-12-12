<?php
/** Upgrades older installs in place, step by step. Safe to run repeatedly. */
const SCHEMA_VERSION = 8;   // bump when a new migration step is added; fresh installs and restored backups are stamped with it
function run_ddl(array $stmts): void { foreach ($stmts as $s) { try { q($s); } catch (Throwable $e) { /* already applied */ } } }

function ensure_schema(): void {
    $v = (int)setting('schema_v', '1');
    if ($v >= SCHEMA_VERSION) return;
    if ($v >= 6) { schema_heal(); set_setting('schema_v', (string)SCHEMA_VERSION); return; }   // 6 -> 7: only repair/verify the structure
    if ($v < 2) {
        run_ddl([
            "ALTER TABLE books MODIFY isbn VARCHAR(20) NULL",
            "ALTER TABLE books ADD preview_pdf_path VARCHAR(255) NULL, ADD doi_registered TINYINT(1) NOT NULL DEFAULT 0, ADD submission_source VARCHAR(20) NOT NULL DEFAULT 'admin', ADD author_notes TEXT NULL, ADD copyright_confirmed TINYINT(1) NOT NULL DEFAULT 0",
            "ALTER TABLE chapters ADD doi_registered TINYINT(1) NOT NULL DEFAULT 0",
            "ALTER TABLE review_notes ADD to_author TINYINT(1) NOT NULL DEFAULT 0",
            "CREATE TABLE IF NOT EXISTS password_resets (id INT AUTO_INCREMENT PRIMARY KEY, user_id INT NOT NULL, token_hash CHAR(64) NOT NULL, expires_at DATETIME NOT NULL, KEY (token_hash), FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
            "CREATE TABLE IF NOT EXISTS banners (id INT AUTO_INCREMENT PRIMARY KEY, title VARCHAR(190) NULL, image VARCHAR(255) NOT NULL, link_url VARCHAR(500) NULL, alt VARCHAR(255) NULL, sort_order INT NOT NULL DEFAULT 0, active TINYINT(1) NOT NULL DEFAULT 1) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        ]);
        set_setting('schema_v', '2');
    }
    if ($v < 3) { run_ddl([
        "ALTER TABLE books ADD entry_mode ENUM('complete','chapters') NOT NULL DEFAULT 'complete', ADD doi_resource_url VARCHAR(500) NULL, ADD doi_agency VARCHAR(40) NULL, ADD doi_registered_at DATE NULL, ADD doi_notes TEXT NULL",
        "ALTER TABLE chapters ADD subtitle VARCHAR(500) NULL, ADD language VARCHAR(60) NULL, ADD license VARCHAR(40) NULL, ADD publication_date DATE NULL, ADD references_text MEDIUMTEXT NULL, ADD doi_resource_url VARCHAR(500) NULL, ADD doi_agency VARCHAR(40) NULL, ADD doi_registered_at DATE NULL, ADD doi_notes TEXT NULL",
        "CREATE TABLE IF NOT EXISTS journals (id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(250) NOT NULL, abbreviation VARCHAR(40) NULL, url VARCHAR(500) NOT NULL, issn VARCHAR(20) NULL, description TEXT NULL, image VARCHAR(255) NULL, sort_order INT NOT NULL DEFAULT 0, active TINYINT(1) NOT NULL DEFAULT 1) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "UPDATE pages SET content = '' WHERE content = '<p>Edit this page from Admin → Pages.</p>'",
    ]); }
    if ($v < 3) {
    set_setting('schema_v', '3'); }
    run_ddl([
        "CREATE TABLE IF NOT EXISTS slug_counters (scope VARCHAR(80) PRIMARY KEY, last_value INT NOT NULL DEFAULT 0) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "ALTER TABLE journals ADD slug VARCHAR(40) NULL, ADD UNIQUE KEY uq_journals_slug (slug)",
        "ALTER TABLE banners ADD slug VARCHAR(40) NULL, ADD UNIQUE KEY uq_banners_slug (slug)",
    ]);
    try {
        foreach (['journals', 'banners'] as $t) foreach (all("SELECT id FROM $t WHERE slug IS NULL ORDER BY id") as $r) q("UPDATE $t SET slug = ? WHERE id = ?", [next_slug($t, $t), $r['id']]);
    } catch (Throwable $e) {}
    run_ddl(["ALTER TABLE payments ADD proof_path VARCHAR(255) NULL, ADD note VARCHAR(255) NULL"]);
    run_ddl(["CREATE TABLE IF NOT EXISTS slug_redirects (id INT AUTO_INCREMENT PRIMARY KEY, scope VARCHAR(20) NOT NULL, book_id INT NOT NULL DEFAULT 0, old_slug VARCHAR(220) NOT NULL, new_slug VARCHAR(40) NOT NULL, UNIQUE KEY uq_redirect (scope, book_id, old_slug)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"]);
    try { renumber_slugs(); } catch (Throwable $e) { /* can be re-run from Admin → SEO & Sitemap */ }
    schema_heal();
    set_setting('schema_v', (string)SCHEMA_VERSION);
}

/**
 * Compares the live database with schema.sql and adds whatever is missing (tables, columns, indexes).
 * Runs after every upgrade and from Admin → Site repair, so a half-applied upgrade or a database moved between hosts repairs itself.
 * @return string[] what was done
 */
function schema_heal(): array {
    $file = ROOT . '/schema.sql'; if (!is_file($file)) return []; $done = [];
    preg_match_all('~CREATE TABLE IF NOT EXISTS `(\w+)` \((.*?)\n\) ENGINE[^;]*;~s', (string)file_get_contents($file), $m, PREG_SET_ORDER);
    try { q('SET FOREIGN_KEY_CHECKS = 0'); } catch (Throwable $e) {}
    foreach ($m as [$whole, $table, $body]) {
        try {
            if (!one('SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?', [$table])) { q(rtrim($whole, ';')); $done[] = "created table $table"; continue; }
            $have = array_map('strtolower', array_column(all("SHOW COLUMNS FROM `$table`"), 'Field')); $idx = array_map('strtolower', array_column(all("SHOW INDEX FROM `$table`"), 'Key_name'));
            foreach (preg_split('~\n~', $body) as $line) {
                if (preg_match('~^\s+`(\w+)` (.+?),?\s*$~', $line, $c) && !in_array(strtolower($c[1]), $have, true)) {
                    try { q("ALTER TABLE `$table` ADD COLUMN `{$c[1]}` " . preg_replace('~ AUTO_INCREMENT~i', '', $c[2])); $done[] = "added column $table.{$c[1]}"; } catch (Throwable $e) { $done[] = "FAILED column $table.{$c[1]}: " . $e->getMessage(); }
                } elseif (preg_match('~^\s+(UNIQUE KEY|KEY) `(\w+)` (\([^)]*\))~', $line, $k) && !in_array(strtolower($k[2]), $idx, true)) {
                    try { q("ALTER TABLE `$table` ADD {$k[1]} `{$k[2]}` {$k[3]}"); $done[] = "added index $table.{$k[2]}"; } catch (Throwable $e) { /* duplicate data etc.: leave */ }
                }
            }
        } catch (Throwable $e) { $done[] = "FAILED table $table: " . $e->getMessage(); }
    }
    try { q('SET FOREIGN_KEY_CHECKS = 1'); } catch (Throwable $e) {}
    return $done;
}
