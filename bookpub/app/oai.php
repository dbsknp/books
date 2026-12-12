<?php
/* Dublin Core metadata (shared by page <head> tags and OAI-PMH) + OAI-PMH 2.0 data provider at /oai.
   Records: every published book (oai:HOST:book/ID) and every chapter of a published book (oai:HOST:chapter/ID).
   Sets: categories (cat-ID) and book types (type-ID). Format: oai_dc. */

// ---------------- normalised metadata (single source for <meta> tags and OAI) ----------------
function meta_clean(string $s): string { return trim(preg_replace('~\s+~u', ' ', html_entity_decode(strip_tags($s), ENT_QUOTES, 'UTF-8'))); }
function keyword_list(?string $k): array { return array_values(array_filter(array_map('trim', explode(',', (string)$k)), fn($x) => $x !== '')); }
function meta_book(array $b): array {
    $edited = (bool)$b['is_edited']; $au = array_column(contributors((int)$b['id'], 'author'), 'name'); $ed = array_column(contributors((int)$b['id'], 'editor'), 'name');
    $creators = $edited ? $ed : ($au ?: $ed); $contrib = $edited ? [] : ($au ? $ed : []);
    $date = $b['publication_date'] ?: substr((string)$b['published_at'], 0, 10); $open = $b['access_mode'] === 'open' && $b['pdf_path'];
    $ids = [[site_url('book/' . $b['slug']), 'URI']]; if ($b['doi']) $ids[] = [doi_link($b['doi']), 'DOI']; if ($b['isbn']) $ids[] = ['urn:isbn:' . isbn_clean((string)$b['isbn']), 'ISBN'];
    return ['kind' => 'book', 'url' => $ids[0][0], 'title' => $b['title'] . ($b['subtitle'] ? ': ' . $b['subtitle'] : ''), 'creators' => $creators, 'creator_role' => $edited ? 'editor' : 'author', 'contributors' => $contrib,
        'subjects' => array_values(array_unique(array_merge(keyword_list($b['keywords']), [$b['subject_name'], $b['category_name']]))), 'description' => meta_clean((string)$b['abstract']),
        'publisher' => $b['publisher_name'] ?: setting('publisher_name'), 'date' => $date, 'types' => ['info:eu-repo/semantics/book', $b['type_name'] ?: 'Book'], 'format' => $open ? 'application/pdf' : '',
        'identifiers' => $ids, 'language' => lang_code($b['language']), 'rights' => license_url($b['license']) ?: ($b['license'] === 'All rights reserved' ? 'All rights reserved' : $b['license']),
        'source' => array_values(array_filter([$b['edition'] ? 'Edition ' . $b['edition'] : '', $b['publisher_place'] ?? ''])), 'relations' => $open ? [site_url('download/' . $b['slug'])] : [], 'isbn' => (string)$b['isbn'], 'doi' => (string)$b['doi'], 'pdf' => $open ? site_url('download/' . $b['slug']) : ''];
}
function meta_chapter(array $b, array $c): array {
    $url = chapter_url($b, $c); $open = $b['access_mode'] === 'open' && $c['pdf_path']; $date = $c['publication_date'] ?: ($b['publication_date'] ?: substr((string)$b['published_at'], 0, 10));
    $ids = [[$url, 'URI']]; if ($c['doi']) $ids[] = [doi_link($c['doi']), 'DOI']; $pages = $c['page_start'] ? 'pp. ' . $c['page_start'] . ($c['page_end'] ? '–' . $c['page_end'] : '') : '';
    $lic = $c['license'] ?: $b['license'];
    return ['kind' => 'chapter', 'url' => $url, 'title' => $c['title'] . ($c['subtitle'] ? ': ' . $c['subtitle'] : ''), 'creators' => array_column(chapter_authors((int)$c['id']), 'name'), 'creator_role' => 'author', 'contributors' => array_column(contributors((int)$b['id'], 'editor'), 'name'),
        'subjects' => keyword_list($c['keywords']), 'description' => meta_clean((string)$c['abstract']), 'publisher' => $b['publisher_name'] ?: setting('publisher_name'), 'date' => $date, 'types' => ['info:eu-repo/semantics/bookPart', 'Book chapter'],
        'format' => $open ? 'application/pdf' : '', 'identifiers' => $ids, 'language' => lang_code($c['language'] ?: $b['language']), 'rights' => license_url($lic) ?: $lic,
        'source' => array_values(array_filter([$b['title'], $b['isbn'] ? 'ISBN ' . isbn_pretty((string)$b['isbn']) : '', $pages])), 'relations' => array_values(array_filter([site_url('book/' . $b['slug']), $open ? site_url('download/' . $b['slug'] . '/chapter/' . $c['slug']) : ''])), 'isbn' => (string)$b['isbn'], 'doi' => (string)$c['doi'], 'pdf' => $open ? site_url('download/' . $b['slug'] . '/chapter/' . $c['slug']) : ''];
}
/** Dublin Core <meta> tags for a landing page (Google Scholar reads citation_* tags; many harvesters read DC.*). */
function dc_tags(array $m): string {
    $t = fn(string $n, ?string $v, string $extra = '') => ($v === null || $v === '') ? '' : '<meta name="' . $n . '"' . $extra . ' content="' . e($v) . '">';
    $o = '<link rel="schema.DC" href="http://purl.org/dc/elements/1.1/">' . $t('DC.Title', $m['title']);
    foreach ($m['creators'] as $c) $o .= $t('DC.Creator', $c);
    foreach ($m['contributors'] as $c) $o .= $t('DC.Contributor', $c);
    foreach ($m['subjects'] as $s) $o .= $t('DC.Subject', $s);
    $o .= $t('DC.Description', $m['description']) . $t('DC.Publisher', $m['publisher']) . $t('DC.Date', $m['date'], ' scheme="ISO8601"');
    foreach ($m['types'] as $x) $o .= $t('DC.Type', $x);
    $o .= $t('DC.Format', $m['format'], ' scheme="IMT"');
    foreach ($m['identifiers'] as [$v, $sc]) $o .= $t($sc === 'URI' ? 'DC.Identifier.URI' : 'DC.Identifier', $v, $sc === 'URI' ? '' : ' scheme="' . $sc . '"');
    foreach ($m['source'] as $x) $o .= $t('DC.Source', $x);
    $o .= $t('DC.Language', $m['language'], ' scheme="ISO639-1"');
    foreach ($m['relations'] as $i => $x) $o .= $t($m['kind'] === 'chapter' && $i === 0 ? 'DC.Relation.IsPartOf' : 'DC.Relation', $x);
    return $o . $t('DC.Rights', $m['rights']);
}

// ---------------- OAI-PMH ----------------
function oai_x($s): string { return htmlspecialchars(preg_replace('~[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]~u', '', (string)$s) ?? '', ENT_XML1 | ENT_QUOTES, 'UTF-8'); }
function oai_ts(int $t): string { return gmdate('Y-m-d\TH:i:s\Z', $t); }
function oai_host(): string { return preg_replace('~:\d+$~', '', site_host()); }
function oai_id(string $kind, int $id): string { return 'oai:' . oai_host() . ':' . $kind . '/' . $id; }
function oai_base(): string { return site_url('oai'); }
function oai_send(array $reqAttrs, string $body, bool $plain = false): never {
    while (ob_get_level()) @ob_end_clean(); header('Content-Type: text/xml; charset=UTF-8'); $attrs = '';
    if (!$plain) foreach ($reqAttrs as $k => $v) $attrs .= ' ' . preg_replace('~[^A-Za-z]~', '', (string)$k) . '="' . oai_x($v) . '"';
    echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<OAI-PMH xmlns="http://www.openarchives.org/OAI/2.0/" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance" xsi:schemaLocation="http://www.openarchives.org/OAI/2.0/ http://www.openarchives.org/OAI/2.0/OAI-PMH.xsd">' . "\n";
    echo '<responseDate>' . oai_ts(time()) . '</responseDate>' . "\n" . '<request' . $attrs . '>' . oai_x(oai_base()) . '</request>' . "\n" . $body . "\n</OAI-PMH>\n"; exit;
}
function oai_error(string $code, string $msg, array $req = [], bool $plain = false): never { oai_send($req, '<error code="' . $code . '">' . oai_x($msg) . '</error>', $plain); }
function oai_parse_date(string $d, bool $end): ?int {
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) { $t = strtotime($d . ($end ? ' 23:59:59' : ' 00:00:00') . ' UTC'); return $t === false ? null : $t; }
    if (preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/', $d)) { $t = strtotime($d); return $t === false ? null : $t; }
    return null;
}
function oai_token(array $t): string { return rtrim(strtr(base64_encode(json_encode($t)), '+/', '-_'), '='); }
function oai_untoken(string $s): ?array { $j = json_decode((string)base64_decode(strtr($s, '-_', '+/')), true); return (is_array($j) && isset($j['v'], $j['m'], $j['o'])) ? $j : null; }
function oai_header(string $kind, array $r): string {
    $h = '<header><identifier>' . oai_x(oai_id($kind, (int)$r['id'])) . '</identifier><datestamp>' . oai_ts(strtotime((string)$r['ts'] . ' UTC') ?: time()) . '</datestamp>';
    $h .= '<setSpec>cat-' . (int)$r['category_id'] . '</setSpec><setSpec>type-' . (int)$r['book_type_id'] . '</setSpec>'; return $h . '</header>';
}
function oai_dc_xml(array $m): string {
    $x = '<metadata><oai_dc:dc xmlns:oai_dc="http://www.openarchives.org/OAI/2.0/oai_dc/" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance" xsi:schemaLocation="http://www.openarchives.org/OAI/2.0/oai_dc/ http://www.openarchives.org/OAI/2.0/oai_dc.xsd">';
    $e1 = fn(string $tag, $v) => ($v === null || $v === '') ? '' : "<dc:$tag>" . oai_x($v) . "</dc:$tag>";
    $x .= $e1('title', $m['title']); foreach ($m['creators'] as $c) $x .= $e1('creator', $c); foreach ($m['subjects'] as $s) $x .= $e1('subject', $s);
    $x .= $e1('description', $m['description']) . $e1('publisher', $m['publisher']); foreach ($m['contributors'] as $c) $x .= $e1('contributor', $c);
    $x .= $e1('date', $m['date']); foreach ($m['types'] as $t) $x .= $e1('type', $t); $x .= $e1('format', $m['format']);
    foreach ($m['identifiers'] as [$v]) $x .= $e1('identifier', $v); foreach ($m['source'] as $s) $x .= $e1('source', $s);
    $x .= $e1('language', $m['language']); foreach ($m['relations'] as $r) $x .= $e1('relation', $r); $x .= $e1('rights', $m['rights']);
    return $x . '</oai_dc:dc></metadata>';
}
/** The record list as one query: books first, then chapters (stable order for resumption tokens). */
function oai_union(string $where, array $p): array {
    $bw = "b.status = 'published'"; $cond = [];
    return ["SELECT * FROM (SELECT 0 AS ord, 'book' AS kind, b.id, b.updated_at AS ts, b.category_id, b.book_type_id FROM books b WHERE $bw UNION ALL SELECT 1, 'chapter', c.id, b.updated_at, b.category_id, b.book_type_id FROM chapters c JOIN books b ON b.id = c.book_id WHERE $bw) r" . ($where ? " WHERE $where" : ''), $p];
}
function oai_record(string $kind, int $id): ?array {
    if ($kind === 'book') { $b = one(BOOK_SELECT . " WHERE b.id = ? AND b.status = 'published'", [$id]); return $b ? ['hdr' => ['id' => $b['id'], 'ts' => $b['updated_at'], 'category_id' => $b['category_id'], 'book_type_id' => $b['book_type_id']], 'meta' => meta_book($b)] : null; }
    $c = one('SELECT * FROM chapters WHERE id = ?', [$id]); if (!$c) return null;
    $b = one(BOOK_SELECT . " WHERE b.id = ? AND b.status = 'published'", [$c['book_id']]); if (!$b) return null;
    return ['hdr' => ['id' => $c['id'], 'ts' => $b['updated_at'], 'category_id' => $b['category_id'], 'book_type_id' => $b['book_type_id']], 'meta' => meta_chapter($b, $c)];
}
function oai_find(string $identifier): ?array {
    if (!preg_match('~^oai:' . preg_quote(oai_host(), '~') . ':(book|chapter)/(\d+)$~', $identifier, $m)) return null;
    $r = oai_record($m[1], (int)$m[2]); return $r ? $r + ['kind' => $m[1]] : null;
}
function route_oai(): void {
    if (setting('oai_enabled', '1') === '0') { pub_404(); return; }
    $args = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' ? $_POST : $_GET; unset($args['r']);
    foreach ($args as $v) if (!is_string($v)) oai_error('badArgument', 'Arguments must be single values.', [], true);
    $verb = $args['verb'] ?? ''; $req = ['verb' => $verb] + array_diff_key($args, ['verb' => 1]);
    $valid = ['Identify' => [[], []], 'ListMetadataFormats' => [[], ['identifier']], 'ListSets' => [[], ['resumptionToken']], 'GetRecord' => [['identifier', 'metadataPrefix'], []],
        'ListIdentifiers' => [['metadataPrefix'], ['from', 'until', 'set', 'resumptionToken']], 'ListRecords' => [['metadataPrefix'], ['from', 'until', 'set', 'resumptionToken']]];
    if (!isset($valid[$verb])) oai_error('badVerb', 'The verb argument is missing or not a legal OAI-PMH verb.', [], true);
    $given = array_keys(array_diff_key($args, ['verb' => 1])); [$required, $optional] = $valid[$verb]; $hasToken = isset($args['resumptionToken']);
    if ($hasToken) { if (count($given) > 1) oai_error('badArgument', 'resumptionToken is an exclusive argument.', [], true); }
    else foreach ($required as $r) if (!isset($args[$r])) oai_error('badArgument', 'Missing required argument: ' . $r, [], true);
    foreach ($given as $g) if (!in_array($g, array_merge($required, $optional), true)) oai_error('badArgument', 'Illegal argument: ' . $g, [], true);
    $fmt = '<metadataFormat><metadataPrefix>oai_dc</metadataPrefix><schema>http://www.openarchives.org/OAI/2.0/oai_dc.xsd</schema><metadataNamespace>http://www.openarchives.org/OAI/2.0/oai_dc/</metadataNamespace></metadataFormat>';

    if ($verb === 'Identify') {
        [$sql, $pp] = oai_union('', []); $first = (int)strtotime((string)(one("SELECT MIN(ts) m FROM ($sql) z", $pp)['m'] ?? '') . ' UTC') ?: time(); $mail = setting('oai_admin_email') ?: setting('contact_email');
        oai_send($req, '<Identify><repositoryName>' . oai_x(setting('site_name')) . '</repositoryName><baseURL>' . oai_x(oai_base()) . '</baseURL><protocolVersion>2.0</protocolVersion><adminEmail>' . oai_x($mail ?: 'admin@' . oai_host()) . '</adminEmail><earliestDatestamp>' . oai_ts($first) . '</earliestDatestamp><deletedRecord>no</deletedRecord><granularity>YYYY-MM-DDThh:mm:ssZ</granularity>'
            . '<description><oai-identifier xmlns="http://www.openarchives.org/OAI/2.0/oai-identifier" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance" xsi:schemaLocation="http://www.openarchives.org/OAI/2.0/oai-identifier http://www.openarchives.org/OAI/2.0/oai-identifier.xsd"><scheme>oai</scheme><repositoryIdentifier>' . oai_x(oai_host()) . '</repositoryIdentifier><delimiter>:</delimiter><sampleIdentifier>' . oai_x(oai_id('book', 1)) . '</sampleIdentifier></oai-identifier></description></Identify>');
    }
    if ($verb === 'ListMetadataFormats') { if (isset($args['identifier']) && !oai_find($args['identifier'])) oai_error('idDoesNotExist', 'No such record.', $req); oai_send($req, '<ListMetadataFormats>' . $fmt . '</ListMetadataFormats>'); }
    if ($verb === 'ListSets') {
        if ($hasToken) oai_error('badResumptionToken', 'Invalid resumption token.', $req);
        $cats = nonempty_categories(); $types = nonempty_types(); if (!$cats && !$types) oai_error('noSetHierarchy', 'This repository has no sets.', $req);
        $b = '<ListSets>'; foreach ($cats as $c) $b .= '<set><setSpec>cat-' . (int)$c['id'] . '</setSpec><setName>' . oai_x('Category: ' . $c['name']) . '</setName></set>'; foreach ($types as $t) $b .= '<set><setSpec>type-' . (int)$t['id'] . '</setSpec><setName>' . oai_x('Book type: ' . $t['name']) . '</setName></set>';
        oai_send($req, $b . '</ListSets>');
    }
    if ($verb === 'GetRecord') {
        if ($args['metadataPrefix'] !== 'oai_dc') oai_error('cannotDisseminateFormat', 'Only oai_dc is supported.', $req);
        $r = oai_find($args['identifier']); if (!$r) oai_error('idDoesNotExist', 'No such record.', $req);
        oai_send($req, '<GetRecord><record>' . oai_header($r['kind'], $r['hdr']) . oai_dc_xml($r['meta']) . '</record></GetRecord>');
    }
    $per = 100; $off = 0;
    if ($hasToken) { $t = oai_untoken($args['resumptionToken']); if (!$t || $t['v'] !== $verb) oai_error('badResumptionToken', 'Invalid or expired resumption token.', $req); $prefix = $t['m']; $from = $t['f'] ?? ''; $until = $t['u'] ?? ''; $set = $t['s'] ?? ''; $off = max(0, (int)$t['o']); }
    else { $prefix = $args['metadataPrefix']; $from = $args['from'] ?? ''; $until = $args['until'] ?? ''; $set = $args['set'] ?? ''; }
    if ($prefix !== 'oai_dc') oai_error('cannotDisseminateFormat', 'Only oai_dc is supported.', $req);
    $ft = $from !== '' ? oai_parse_date($from, false) : null; $ut = $until !== '' ? oai_parse_date($until, true) : null;
    if (($from !== '' && $ft === null) || ($until !== '' && $ut === null)) oai_error('badArgument', 'Dates must be YYYY-MM-DD or YYYY-MM-DDThh:mm:ssZ.', $req);
    if ($from !== '' && $until !== '' && strlen($from) !== strlen($until)) oai_error('badArgument', 'from and until must use the same granularity.', $req);
    if ($ft !== null && $ut !== null && $ft > $ut) oai_error('badArgument', 'from is later than until.', $req);
    $w = []; $p = [];
    if ($ft !== null) { $w[] = 'ts >= ?'; $p[] = gmdate('Y-m-d H:i:s', $ft); } if ($ut !== null) { $w[] = 'ts <= ?'; $p[] = gmdate('Y-m-d H:i:s', $ut); }
    if ($set !== '') { if (!preg_match('/^(cat|type)-(\d+)$/', $set, $sm)) oai_error('noRecordsMatch', 'No records match.', $req); $w[] = ($sm[1] === 'cat' ? 'category_id' : 'book_type_id') . ' = ?'; $p[] = (int)$sm[2]; }
    [$sql, $pp] = oai_union(implode(' AND ', $w), $p); $total = (int)one("SELECT COUNT(*) n FROM ($sql) z", $pp)['n'];
    if ($total === 0 || $off >= $total) oai_error('noRecordsMatch', 'No records match the request.', $req);
    $out = '<' . $verb . '>';
    foreach (all($sql . " ORDER BY ord, id LIMIT $per OFFSET " . (int)$off, $pp) as $r) {
        if ($verb === 'ListIdentifiers') { $out .= oai_header($r['kind'], $r); continue; }
        $rec = oai_record($r['kind'], (int)$r['id']); if ($rec) $out .= '<record>' . oai_header($r['kind'], $r) . oai_dc_xml($rec['meta']) . '</record>';
    }
    $next = $off + $per;
    if ($next < $total) $out .= '<resumptionToken completeListSize="' . $total . '" cursor="' . $off . '">' . oai_token(['v' => $verb, 'm' => $prefix, 'f' => $from, 'u' => $until, 's' => $set, 'o' => $next]) . '</resumptionToken>';
    elseif ($hasToken) $out .= '<resumptionToken completeListSize="' . $total . '" cursor="' . $off . '"/>';
    oai_send($req, $out . '</' . $verb . '>');
}
