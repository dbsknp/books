<?php
function chapter_authors(int $cid): array { return all('SELECT * FROM chapter_contributors WHERE chapter_id = ? ORDER BY sort_order, id', [$cid]); }
function chapter_url(array $b, array $c): string { return site_url('book/' . $b['slug'] . '/chapter/' . $c['slug']); }

function people_to_string(array $rows): string {
    return implode('; ', array_map(fn($p) => trim($p['name'] . (($p['email'] ?? '') !== '' ? ' <' . $p['email'] . '>' : '') . (($p['affiliation'] ?? '') !== '' ? ' (' . $p['affiliation'] . ')' : '')), $rows));
}
function parse_people(string $str): array {
    $out = [];
    foreach (explode(';', $str) as $seg) {
        $seg = trim($seg); if ($seg === '') continue;
        if (!preg_match('~^([^<(]*?)\s*(?:<([^>]*)>)?\s*(?:\((.*)\))?\s*$~u', $seg, $m)) $m = [$seg, $seg];
        $name = trim($m[1] ?? ''); if ($name === '') continue;
        $out[] = ['name' => mb_substr($name, 0, 190), 'email' => trim($m[2] ?? ''), 'aff' => trim($m[3] ?? ''), 'bio' => ''];
    }
    return $out;
}
function chapter_slug(int $bookId): string { return next_slug('chapters', 'chapters', $bookId); }
function chapter_doi_ok(string $doi, int $id, ?string &$err): bool {
    if ($doi === '') return true;
    if (!doi_valid($doi)) { $err = 'DOI must look like 10.xxxx/suffix.'; return false; }
    if (one('SELECT id FROM chapters WHERE doi = ? AND id <> ?', [$doi, $id]) || one('SELECT id FROM books WHERE doi = ?', [$doi])) { $err = 'DOI ' . $doi . ' is already used.'; return false; }
    return true;
}

/** Chapter manager shared by admin ($admin=true) and the author portal. $base = URL prefix e.g. admin/books/chapters */
function chapter_manage(int $bookId, string $base, bool $admin, array $user): void {
    $b = one(BOOK_SELECT . ' WHERE b.id = ?', [$bookId]);
    if (!$b || (!$admin && ((int)$b['submitted_by'] !== (int)$user['id'] || !in_array($b['status'], ['submitted', 'revision'], true)))) { pub_404(); return; }
    $cid = $_GET['c'] ?? null; $errs = []; $warns = [];
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check(); $op = $_POST['op'] ?? 'save'; $id = (int)($_POST['id'] ?? 0);
        $old = $id ? one('SELECT * FROM chapters WHERE id = ? AND book_id = ?', [$id, $bookId]) : null;
        if ($op === 'delete') {
            if ($old) { if ($old['pdf_path']) @unlink(ROOT . '/storage/pdfs/' . basename($old['pdf_path'])); q('DELETE FROM chapters WHERE id = ?', [$id]); flash('Chapter deleted.'); }
            redirect($base . '/' . $bookId);
        }
        if ($op === 'bulk') {
            $done = 0; $bad = [];
            foreach (($_POST['b_title'] ?? []) as $i => $title) {
                $title = trim($title); $rid = (int)($_POST['b_id'][$i] ?? 0); $authStr = trim($_POST['b_authors'][$i] ?? ''); $orig = (string)($_POST['b_orig'][$i] ?? '');
                $kw = trim($_POST['b_kw'][$i] ?? ''); $abs = clean_html((string)($_POST['b_abs'][$i] ?? '')); $ps = (int)($_POST['b_ps'][$i] ?? 0) ?: null; $pe = (int)($_POST['b_pe'][$i] ?? 0) ?: null; $doi = $admin ? trim($_POST['b_doi'][$i] ?? '') : null;
                if ($title === '' && $authStr === '' && $kw === '' && $abs === '' && !$rid) continue;
                $row = $rid ? one('SELECT * FROM chapters WHERE id = ? AND book_id = ?', [$rid, $bookId]) : null;
                if ($title === '') { $bad[] = 'Row ' . ($i + 1) . ': title is required.'; continue; }
                if ($ps && $pe && $ps > $pe) { $bad[] = 'Row ' . ($i + 1) . ': start page is after end page.'; continue; }
                $people = parse_people($authStr); if (!$row && !$people) { $bad[] = 'Row ' . ($i + 1) . ': at least one author is required.'; continue; }
                $ee = null; if ($doi !== null && !chapter_doi_ok($doi, $rid, $ee)) { $bad[] = 'Row ' . ($i + 1) . ': ' . $ee; continue; }
                $badMail = false; foreach ($people as $pp) if ($pp['email'] !== '' && !filter_var($pp['email'], FILTER_VALIDATE_EMAIL)) $badMail = true;
                if ($badMail) { $bad[] = 'Row ' . ($i + 1) . ': invalid author email.'; continue; }
                if ($row) {
                    q('UPDATE chapters SET title=?, keywords=?, abstract=?, page_start=?, page_end=?' . ($doi !== null ? ', doi=?' : '') . ' WHERE id=?', array_merge([$title, $kw ?: null, $abs ?: null, $ps, $pe], $doi !== null ? [$doi ?: null] : [], [$rid]));
                    if ($authStr !== $orig && $people) { q('DELETE FROM chapter_contributors WHERE chapter_id = ?', [$rid]); foreach ($people as $k => $pp) q('INSERT INTO chapter_contributors (chapter_id,name,email,affiliation,sort_order) VALUES (?,?,?,?,?)', [$rid, $pp['name'], $pp['email'] ?: null, $pp['aff'] ?: null, $k]); }
                } else {
                    $n = (int)one('SELECT COALESCE(MAX(sort_order),0) m FROM chapters WHERE book_id = ?', [$bookId])['m'] + 1;
                    q('INSERT INTO chapters (book_id,slug,title,keywords,abstract,page_start,page_end,sort_order,doi) VALUES (?,?,?,?,?,?,?,?,?)', [$bookId, chapter_slug($bookId), $title, $kw ?: null, $abs ?: null, $ps, $pe, $n, ($doi ?: null)]); $nid = last_id();
                    foreach ($people as $k => $pp) q('INSERT INTO chapter_contributors (chapter_id,name,email,affiliation,sort_order) VALUES (?,?,?,?,?)', [$nid, $pp['name'], $pp['email'] ?: null, $pp['aff'] ?: null, $k]);
                }
                $done++;
            }
            if ($done) flash("$done chapter row(s) saved. Open a chapter to add its PDF, biographies and other metadata.");
            foreach ($bad as $x) flash($x, 'err');
            redirect($base . '/' . $bookId);
        }
        $d = ['title' => trim($_POST['title'] ?? ''), 'subtitle' => trim($_POST['subtitle'] ?? ''), 'language' => trim($_POST['language'] ?? ''), 'publication_date' => trim($_POST['publication_date'] ?? ''), 'license' => trim($_POST['license'] ?? ''),
            'abstract' => clean_html((string)($_POST['abstract'] ?? '')), 'references_text' => clean_html((string)($_POST['references_text'] ?? '')), 'keywords' => trim($_POST['keywords'] ?? ''),
            'page_start' => (int)($_POST['page_start'] ?? 0) ?: null, 'page_end' => (int)($_POST['page_end'] ?? 0) ?: null, 'sort_order' => (int)($_POST['sort_order'] ?? 0), 'doi' => $admin ? trim($_POST['doi'] ?? '') : ($old['doi'] ?? '')];
        $people = [];
        foreach (($_POST['c_name'] ?? []) as $i => $nm) if (trim($nm) !== '') $people[] = ['name' => trim($nm), 'email' => trim($_POST['c_email'][$i] ?? ''), 'aff' => trim($_POST['c_aff'][$i] ?? ''), 'bio' => trim($_POST['c_bio'][$i] ?? '')];
        if ($d['title'] === '') $errs[] = 'Chapter title is required.';
        if ($d['page_start'] && $d['page_end'] && $d['page_start'] > $d['page_end']) $errs[] = 'Start page cannot be after end page.';
        if (!$people) $errs[] = 'Add at least one chapter author.';
        foreach ($people as $p) if ($p['email'] !== '' && !filter_var($p['email'], FILTER_VALIDATE_EMAIL)) $errs[] = 'Invalid email for ' . $p['name'] . '.';
        if ($d['publication_date'] !== '' && !preg_match('~^\d{4}-\d{2}-\d{2}$~', $d['publication_date'])) $errs[] = 'Publication date must be a valid date.';
        if ($d['license'] !== '' && !in_array($d['license'], LICENSES, true)) $errs[] = 'Invalid licence.';
        $de = null; if (!chapter_doi_ok($d['doi'], $id, $de)) $errs[] = $de;
        $pe = null; $pdf = save_upload('pdf', ['pdf'], ROOT . '/storage/pdfs', 100 * 1048576, $pe); if ($pe) $errs[] = 'PDF: ' . $pe;
        if ($errs) { if ($pdf) @unlink(ROOT . '/storage/pdfs/' . $pdf); $cid = $id ?: 'new'; }
        else {
            global $PDO; $PDO->beginTransaction();
            $vals = [$d['title'], $d['subtitle'] ?: null, $d['language'] ?: null, $d['publication_date'] ?: null, $d['license'] ?: null, $d['abstract'] ?: null, $d['references_text'] ?: null, $d['keywords'] ?: null, $d['page_start'], $d['page_end'], $d['sort_order'], $d['doi'] ?: null];
            if ($old) q('UPDATE chapters SET title=?,subtitle=?,language=?,publication_date=?,license=?,abstract=?,references_text=?,keywords=?,page_start=?,page_end=?,sort_order=?,doi=? WHERE id=?', [...$vals, $id]);
            else { q('INSERT INTO chapters (title,subtitle,language,publication_date,license,abstract,references_text,keywords,page_start,page_end,sort_order,doi,book_id,slug) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)', [...$vals, $bookId, chapter_slug($bookId)]); $id = last_id(); }
            if ($pdf) { q('UPDATE chapters SET pdf_path = ? WHERE id = ?', [$pdf, $id]); if ($old && $old['pdf_path']) @unlink(ROOT . '/storage/pdfs/' . basename($old['pdf_path'])); }
            q('DELETE FROM chapter_contributors WHERE chapter_id = ?', [$id]);
            foreach ($people as $i => $p) q('INSERT INTO chapter_contributors (chapter_id,name,email,affiliation,bio,sort_order) VALUES (?,?,?,?,?,?)', [$id, $p['name'], $p['email'] ?: null, $p['aff'] ?: null, $p['bio'] ?: null, $i]);
            $PDO->commit();
            if ($admin && $d['doi'] && !($old['doi'] ?? '')) { $c = one('SELECT * FROM chapters WHERE id = ?', [$id]); notify_doi($b, $d['doi'], $c['title'], chapter_url($b, $c)); }
            flash('Chapter saved.'); redirect($base . '/' . $bookId . (!empty($_POST['add_another']) ? '?c=new' : ''));
        }
    }
    $pgc = paginate((int)one('SELECT COUNT(*) n FROM chapters WHERE book_id = ?', [$bookId])['n'], per_page($admin));
    $rows = all("SELECT * FROM chapters WHERE book_id = ? ORDER BY sort_order, id LIMIT {$pgc['per']} OFFSET {$pgc['offset']}", [$bookId]);
    $edit = ($cid && $cid !== 'new') ? one('SELECT * FROM chapters WHERE id = ? AND book_id = ?', [(int)$cid, $bookId]) : null;
    $form = ($cid === 'new' || $edit);
    if ($admin) admin_start('Chapters', 'books'); else acct_start('Chapters');
    echo '<h1>Chapters — ' . e($b['title']) . '</h1><p><a href="' . url($admin ? 'admin/books/edit/' . $bookId : 'account') . '">← Back to book</a> ' . ($form ? '' : '<a class="btn sm" href="' . url($base . '/' . $bookId . '?c=new') . '">+ Add chapter (full form)</a>') . '</p>';
    if (!$form && $b['entry_mode'] === 'chapters' && !$rows) echo '<div class="flash ok">This edited book is entered chapter by chapter. Add each chapter with its own form, or use the table box below to add several at once.</div>';
    foreach ($errs as $x) echo '<div class="flash err">' . e($x) . '</div>';
    if ($form) {
        $c = $edit ?: ['id' => 0, 'title' => $_POST['title'] ?? '', 'subtitle' => $_POST['subtitle'] ?? '', 'language' => $_POST['language'] ?? $b['language'], 'publication_date' => $_POST['publication_date'] ?? '', 'license' => $_POST['license'] ?? '', 'abstract' => $_POST['abstract'] ?? '', 'references_text' => $_POST['references_text'] ?? '', 'keywords' => $_POST['keywords'] ?? '', 'page_start' => $_POST['page_start'] ?? '', 'page_end' => $_POST['page_end'] ?? '', 'doi' => $_POST['doi'] ?? '', 'sort_order' => $pgc['total'] + 1, 'pdf_path' => ''];
        $ppl = $edit ? chapter_authors((int)$edit['id']) : [];
        if (!$ppl) $ppl = [['name' => '', 'email' => '', 'affiliation' => '', 'bio' => '']];
        echo '<h2>' . ($edit ? 'Edit chapter' : 'New chapter') . '</h2><form class="panel" id="chform" method="post" enctype="multipart/form-data">' . csrf_field() . '<input type="hidden" name="id" value="' . (int)$c['id'] . '"><div class="row2"><div class="fld"><label>Chapter title *</label><input name="title" required value="' . e($c['title']) . '"></div><div class="fld"><label>Subtitle</label><input name="subtitle" value="' . e($c['subtitle']) . '"></div></div>';
        echo '<div class="row3"><div class="fld"><label>Start page</label><input type="number" min="1" name="page_start" value="' . e($c['page_start']) . '"></div><div class="fld"><label>End page</label><input type="number" min="1" name="page_end" value="' . e($c['page_end']) . '"></div><div class="fld"><label>Order in book</label><input type="number" name="sort_order" value="' . (int)$c['sort_order'] . '"></div></div>';
        echo '<div class="row3"><div class="fld"><label>Language</label><input name="language" value="' . e($c['language']) . '"></div><div class="fld"><label>Publication date</label><input type="date" name="publication_date" value="' . e($c['publication_date']) . '"></div><div class="fld"><label>Licence (blank = same as book)</label><select name="license"><option value="">Same as book</option>';
        foreach (LICENSES as $l) echo '<option' . ($c['license'] === $l ? ' selected' : '') . '>' . e($l) . '</option>'; echo '</select></div></div>';
        echo rte_field('abstract', 'Abstract', $c['abstract']) . '<div class="fld"><label>Keywords (comma separated)</label><input name="keywords" value="' . e($c['keywords']) . '"></div>';
        if ($admin) echo '<div class="fld"><label>Chapter DOI</label><input name="doi" value="' . e($c['doi']) . '" placeholder="10.xxxx/xxxxx"><span class="hint">Resource URL and registration metadata are managed under DOI &amp; Crossref.</span></div>';
        echo '<div class="fld"><label>Chapter PDF (optional)</label><input type="file" name="pdf" accept="application/pdf">' . ($edit && $edit['pdf_path'] ? '<span class="hint">PDF uploaded; choose a file to replace.</span>' : '') . '</div>';
        echo rte_field('references_text', 'References (optional)', $c['references_text'], ['rows' => 6]);
        echo '<h3>Chapter authors</h3><div id="crows">';
        foreach ($ppl as $p) echo chapter_person_html($p);
        echo '</div><button type="button" class="btn sm ghost" onclick="addRow()">+ Add author</button>';
        echo '<p><button class="btn">Save chapter</button> <button class="btn alt" name="add_another" value="1">Save &amp; add another</button> <a class="btn ghost" href="' . url($base . '/' . $bookId) . '">Cancel</a></p></form>';
        echo code_panel('chform') . '<template id="tpl">' . chapter_person_html(['name' => '', 'email' => '', 'affiliation' => '', 'bio' => '']) . '</template><script>function addRow(){document.getElementById("crows").appendChild(document.getElementById("tpl").content.cloneNode(true));}document.addEventListener("click",function(e){if(e.target.matches(".rm"))e.target.closest(".crow").remove();});</script>';
    }
    echo '<div class="panel"><h3>Chapters in this book</h3><table class="t"><tr><th>#</th><th>Title</th><th>Authors</th><th>Pages</th><th>DOI</th><th></th></tr>';
    foreach ($rows as $r) {
        echo '<tr><td>' . (int)$r['sort_order'] . '</td><td>' . e($r['title']) . '<br><small>chapter slug <b>' . e($r['slug']) . '</b></small></td><td>' . e(implode(', ', array_column(chapter_authors((int)$r['id']), 'name'))) . '</td><td>' . e(trim(($r['page_start'] ?? '') . '–' . ($r['page_end'] ?? ''), '–')) . '</td><td>' . e($r['doi']) . '</td><td style="white-space:nowrap">';
        if ($b['status'] === 'published') echo '<a class="btn sm ghost" target="_blank" href="' . e(url('book/' . $b['slug'] . '/chapter/' . $r['slug'])) . '">View</a> ';
        echo '<a class="btn sm alt" href="' . url($base . '/' . $bookId . '?c=' . $r['id']) . '">Edit</a> <form method="post" style="display:inline" onsubmit="return confirm(\'Delete chapter?\')">' . csrf_field() . '<input type="hidden" name="id" value="' . $r['id'] . '"><button class="btn sm red" name="op" value="delete">Delete</button></form></td></tr>';
    }
    if (!$rows) echo '<tr><td colspan="6">No chapters yet.</td></tr>';
    echo '</table>' . pager_html($pgc, $admin) . '</div>';
    // ---- table box (bulk editor) ----
    echo '<details class="codebox"' . ($form ? '' : ' open') . '><summary>Table box — add or edit many chapters at once</summary><form method="post" id="bulkform">' . csrf_field() . '<input type="hidden" name="op" value="bulk">';
    echo '<p class="hint">Authors format: <code>Name &lt;email&gt; (Affiliation); Next Author &lt;email&gt; (Affiliation)</code>. Paste rows copied from Excel/Sheets (tab-separated, columns in the order shown) into the paste box. Existing rows keep biographies and PDFs.</p>';
    echo '<div class="grid-wrap"><table class="grid-table" id="gt"><thead><tr><th>Title *</th><th>Authors *</th><th>Start</th><th>End</th><th>Keywords</th><th>Abstract</th>' . ($admin ? '<th>DOI</th>' : '') . '<th></th></tr></thead><tbody id="gtb">';
    $gridRow = function (?array $r) use ($admin) {
        $as = $r ? people_to_string(chapter_authors((int)$r['id'])) : '';
        return '<tr><td><input type="hidden" name="b_id[]" value="' . (int)($r['id'] ?? 0) . '"><input type="hidden" name="b_orig[]" value="' . e($as) . '"><input name="b_title[]" value="' . e($r['title'] ?? '') . '"></td><td><input name="b_authors[]" value="' . e($as) . '" style="min-width:260px"></td><td><input name="b_ps[]" type="number" min="1" value="' . e($r['page_start'] ?? '') . '" style="min-width:70px"></td><td><input name="b_pe[]" type="number" min="1" value="' . e($r['page_end'] ?? '') . '" style="min-width:70px"></td><td><input name="b_kw[]" value="' . e($r['keywords'] ?? '') . '"></td><td><input name="b_abs[]" value="' . e($r ? rich_text($r['abstract']) : '') . '" style="min-width:220px"></td>' . ($admin ? '<td><input name="b_doi[]" value="' . e($r['doi'] ?? '') . '"></td>' : '') . '<td><button type="button" class="btn sm red" onclick="this.closest(\'tr\').remove()">✕</button></td></tr>';
    };
    foreach ($rows as $r) echo $gridRow($r);
    for ($i = 0; $i < 3; $i++) echo $gridRow(null);
    echo '</tbody></table></div><template id="grt">' . $gridRow(null) . '</template>';
    echo '<p style="margin-top:10px"><button type="button" class="btn sm ghost" id="gadd">+ Add row</button></p><div class="fld"><label>Paste from spreadsheet (tab-separated)</label><textarea id="gpaste" rows="3" placeholder="Title⇥Authors⇥Start⇥End⇥Keywords⇥Abstract' . ($admin ? '⇥DOI' : '') . '"></textarea><button type="button" class="btn sm alt" id="gapply">Add pasted rows</button></div>';
    echo '<p class="hint">Abstract in the table is plain text; use the full chapter form for formatted abstracts.</p><button class="btn">Save table</button></form></details>';
    echo '<script>(function(){var tb=document.getElementById("gtb"),t=document.getElementById("grt");function add(v){var n=t.content.cloneNode(true),i=n.querySelectorAll("input:not([type=hidden])");if(v)v.forEach(function(x,k){if(i[k]&&x!==undefined)i[k].value=x.trim()});tb.appendChild(n)}document.getElementById("gadd").onclick=function(){add()};document.getElementById("gapply").onclick=function(){var ta=document.getElementById("gpaste");ta.value.split(/\r?\n/).forEach(function(l){if(l.trim())add(l.split("\t"))});ta.value=""}})();</script>';
    $admin ? admin_end() : acct_end();
}
function chapter_person_html(array $p): string {
    return '<div class="crow"><div class="row2"><div class="fld"><label>Name</label><input name="c_name[]" value="' . e($p['name']) . '"></div><div class="fld"><label>Email</label><input type="email" name="c_email[]" value="' . e($p['email'] ?? '') . '"></div></div><div class="fld"><label>Affiliation</label><input name="c_aff[]" value="' . e($p['affiliation'] ?? $p['aff'] ?? '') . '"></div><div class="fld"><label>Biography</label><textarea name="c_bio[]" rows="2">' . e($p['bio'] ?? '') . '</textarea></div><button type="button" class="btn sm red rm">Remove</button></div>';
}

// ---------- public chapter landing page ----------
function pub_chapter(string $bslug, string $cslug): void {
    $b = one(BOOK_SELECT . " WHERE b.slug = ? AND b.status = 'published'", [$bslug]);
    $c = $b ? one('SELECT * FROM chapters WHERE book_id = ? AND slug = ?', [$b['id'], $cslug]) : null;
    if (!$c) { pub_404(); return; }
    $au = chapter_authors((int)$c['id']); $canon = chapter_url($b, $c); $bookUrl = site_url('book/' . $b['slug']);
    $pages = $c['page_start'] ? $c['page_start'] . ($c['page_end'] ? '–' . $c['page_end'] : '') : '';
    $eds = contributors((int)$b['id'], 'editor'); $lang = $c['language'] ?: $b['language']; $lic = $c['license'] ?: $b['license']; $date = $c['publication_date'] ?: $b['publication_date'];
    $siblings = all('SELECT slug, title FROM chapters WHERE book_id = ? ORDER BY sort_order, id', [$b['id']]); $pos = -1; foreach ($siblings as $k => $x) if ($x['slug'] === $c['slug']) $pos = $k;
    $ld = array_filter(['@context' => 'https://schema.org', '@type' => 'Chapter', '@id' => $canon, 'url' => $canon, 'name' => $c['title'], 'alternativeHeadline' => $c['subtitle'], 'description' => rich_text($c['abstract']), 'keywords' => $c['keywords'], 'inLanguage' => $lang,
        'author' => array_map(fn($p) => array_filter(['@type' => 'Person', 'name' => $p['name'], 'affiliation' => $p['affiliation'] ? ['@type' => 'Organization', 'name' => $p['affiliation']] : null]), $au),
        'isPartOf' => array_filter(['@type' => 'Book', '@id' => $bookUrl, 'name' => $b['title'], 'isbn' => isbn_clean((string)$b['isbn']), 'url' => $bookUrl]),
        'pageStart' => $c['page_start'], 'pageEnd' => $c['page_end'], 'pagination' => $pages, 'datePublished' => $date,
        'publisher' => ['@type' => 'Organization', 'name' => $b['publisher_name'] ?: setting('publisher_name')], 'license' => license_url($lic),
        'isAccessibleForFree' => $b['access_mode'] === 'open', 'sameAs' => $c['doi'] ? doi_link($c['doi']) : null], fn($v) => $v !== null && $v !== '' && $v !== []);
    $m = fn($n, $v) => ($v === null || $v === '') ? '' : '<meta name="' . $n . '" content="' . e($v) . '">';
    $h = '<script type="application/ld+json">' . json_encode($ld, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) . '</script>' . $m('citation_title', $c['title']);
    foreach ($au as $p) $h .= $m('citation_author', $p['name']) . $m('citation_author_institution', $p['affiliation']);
    foreach ($eds as $p) $h .= $m('citation_editor', $p['name']);
    $h .= $m('citation_book_title', $b['title']) . $m('citation_publication_date', $date ? str_replace('-', '/', $date) : null) . $m('citation_isbn', isbn_clean((string)$b['isbn']))
        . $m('citation_firstpage', (string)$c['page_start']) . $m('citation_lastpage', (string)$c['page_end']) . $m('citation_doi', $c['doi']) . $m('citation_publisher', $b['publisher_name'] ?: setting('publisher_name'))
        . $m('citation_language', $lang) . $m('citation_keywords', $c['keywords']) . $m('citation_abstract_html_url', $canon);
    $openPdf = $b['access_mode'] === 'open' && $c['pdf_path'];
    $h .= dc_tags(meta_chapter($b, $c));
    if ($openPdf) $h .= $m('citation_pdf_url', site_url('download/' . $b['slug'] . '/chapter/' . $c['slug']));
    page_start($c['title'], ['description' => rich_text($c['abstract']) ?: $c['title'], 'canonical' => $canon, 'og_type' => 'article', 'extra_head' => $h]);
    echo '<div class="wrap" style="padding-top:26px"><p><a href="' . url('book/' . $b['slug']) . '">← ' . e($b['title']) . '</a></p><span class="tag">Chapter</span>' . ($b['type_name'] ? '<span class="tag gold">' . e($b['type_name']) . '</span>' : '') . '<h1 style="margin-bottom:.1em">' . e($c['title']) . '</h1>';
    if ($c['subtitle']) echo '<h3 style="margin:0;font-weight:400">' . e($c['subtitle']) . '</h3>';
    echo '<div class="book" style="grid-template-columns:200px 1fr"><div class="cvb"><a href="' . url('book/' . $b['slug']) . '"><img src="' . e(cover_url($b)) . '" alt="Cover of ' . e($b['title']) . '"></a></div><div>';
    foreach ($au as $p) echo '<p style="margin:.2em 0"><b>' . e($p['name']) . '</b>' . ($p['affiliation'] ? '<br><small>' . e($p['affiliation']) . '</small>' : '') . '</p>';
    if ($c['doi']) echo '<p>DOI: ' . doi_html($c['doi']) . '</p>';
    $act = '';
    if ($openPdf) $act = '<a class="btn" href="' . url('download/' . $b['slug'] . '/chapter/' . $c['slug']) . '">Download chapter PDF</a>';
    elseif ($b['access_mode'] !== 'open' && $b['pdf_path']) $act = '<a class="btn alt" href="' . url('read/' . $b['slug']) . '">Read in the book reader</a>';
    if ($act) echo '<div class="actions">' . $act . '</div>';
    if (has_text($c['abstract'])) echo '<h3>Abstract</h3><div class="rich">' . rich($c['abstract']) . '</div>';
    if ($c['keywords']) { echo '<p><b>Keywords:</b> '; foreach (array_filter(array_map('trim', explode(',', $c['keywords']))) as $k) echo '<a class="tag" href="' . url('catalogue?q=' . urlencode($k)) . '">' . e($k) . '</a>'; echo '</p>'; }
    $row = fn($k, $v) => ($v === null || $v === '') ? '' : '<tr><th>' . e($k) . '</th><td>' . $v . '</td></tr>';
    $lu = license_url($lic);
    echo '<table class="meta">' . $row('In book', '<a href="' . url('book/' . $b['slug']) . '">' . e($b['title']) . '</a>') . $row('Edited by', $eds ? e(implode(', ', array_column($eds, 'name'))) : '') . $row('Pages', e($pages))
        . $row('Book ISBN', $b['isbn'] ? e(isbn_pretty($b['isbn'])) : '') . $row('Language', e($lang)) . $row('Published', $date ? e(date('j F Y', strtotime($date))) : '') . $row('Publisher', e($b['publisher_name'] ?: setting('publisher_name')))
        . $row('Copyright', e(copyright_line($b))) . $row('Licence', $lic ? ($lu ? '<a rel="license" href="' . e($lu) . '">' . e($lic) . '</a>' : e($lic)) : '') . '</table>';
    if (has_text($c['references_text'])) echo '<h3>References</h3><div class="rich">' . rich($c['references_text']) . '</div>';
    foreach ($au as $p) if (has_text($p['bio'])) echo '<h4>About ' . e($p['name']) . '</h4><p>' . nl2br(e(rich_text($p['bio']))) . '</p>';
    if ($pos >= 0 && count($siblings) > 1) {
        echo '<div class="actions" style="justify-content:space-between;border-top:1px solid var(--line);padding-top:14px">';
        echo $pos > 0 ? '<a class="btn ghost sm" href="' . url('book/' . $b['slug'] . '/chapter/' . $siblings[$pos - 1]['slug']) . '">← ' . e(mb_strimwidth($siblings[$pos - 1]['title'], 0, 40, '…')) . '</a>' : '<span></span>';
        echo $pos < count($siblings) - 1 ? '<a class="btn ghost sm" href="' . url('book/' . $b['slug'] . '/chapter/' . $siblings[$pos + 1]['slug']) . '">' . e(mb_strimwidth($siblings[$pos + 1]['title'], 0, 40, '…')) . ' →</a>' : '<span></span>';
        echo '</div>';
    }
    echo '</div></div></div>'; page_end();
}
function pub_chapter_download(string $bslug, string $cslug): void {
    $b = one("SELECT * FROM books WHERE slug = ? AND status = 'published' AND access_mode = 'open'", [$bslug]);
    $c = $b ? one('SELECT * FROM chapters WHERE book_id = ? AND slug = ?', [$b['id'], $cslug]) : null;
    $f = $c && $c['pdf_path'] ? ROOT . '/storage/pdfs/' . basename($c['pdf_path']) : '';
    if (!$f || !is_file($f)) { pub_404(); return; }
    header('Content-Type: application/pdf'); header('Content-Length: ' . filesize($f)); header('Content-Disposition: attachment; filename="' . $b['slug'] . '-' . $c['slug'] . '.pdf"'); readfile($f); exit;
}

// ---------- DOI manager & Crossref ----------
function lang_code(string $l): string {
    $m = ['english' => 'en', 'hindi' => 'hi', 'spanish' => 'es', 'french' => 'fr', 'german' => 'de', 'arabic' => 'ar', 'urdu' => 'ur', 'bengali' => 'bn', 'portuguese' => 'pt', 'russian' => 'ru', 'chinese' => 'zh', 'japanese' => 'ja', 'italian' => 'it', 'tamil' => 'ta', 'marathi' => 'mr', 'gujarati' => 'gu'];
    return $m[strtolower(trim($l))] ?? 'en';
}
function xml_e($v): string { return htmlspecialchars((string)$v, ENT_XML1 | ENT_QUOTES, 'UTF-8'); }
function xml_person(array $p, string $role, bool $first): string {
    $parts = preg_split('~\s+~', trim($p['name'])); $sur = array_pop($parts) ?: $p['name']; $given = implode(' ', $parts);
    $x = '<person_name sequence="' . ($first ? 'first' : 'additional') . '" contributor_role="' . $role . '">' . ($given !== '' ? '<given_name>' . xml_e($given) . '</given_name>' : '') . '<surname>' . xml_e($sur) . '</surname>';
    $aff = $p['affiliation'] ?? ''; if ($aff !== '') $x .= '<affiliations><institution><institution_name>' . xml_e($aff) . '</institution_name></institution></affiliations>';
    return $x . '</person_name>';
}
function xml_contribs(array $people, string $role): string {
    if (!$people) return ''; $x = '<contributors>'; foreach (array_values($people) as $i => $p) $x .= xml_person($p, $role, $i === 0); return $x . '</contributors>';
}
function xml_media(): string { return setting('crossref_media_type', 'electronic') === 'print' ? 'print' : 'electronic'; }
function xml_date(?string $d): string {
    if (!$d) return ''; [$y, $m, $dd] = array_pad(explode('-', $d), 3, '');
    return '<publication_date media_type="' . (xml_media() === 'print' ? 'print' : 'online') . '">' . ($m ? '<month>' . (int)$m . '</month>' : '') . ($dd ? '<day>' . (int)$dd . '</day>' : '') . '<year>' . (int)$y . '</year></publication_date>';
}
function xml_abstract(?string $html): string { $t = rich_text($html); return $t === '' ? '' : '<jats:abstract><jats:p>' . xml_e($t) . '</jats:p></jats:abstract>'; }
function xml_license(string $lic, ?string $date): string {
    $u = license_url($lic); if (!$u) return '';
    return '<ai:program name="AccessIndicators"><ai:license_ref' . ($date ? ' start_date="' . xml_e($date) . '"' : '') . '>' . xml_e($u) . '</ai:license_ref></ai:program>';
}
function crossref_xml(array $bookIds): string {
    $x = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<doi_batch xmlns="http://www.crossref.org/schema/5.3.1" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance" xmlns:jats="http://www.ncbi.nlm.nih.gov/JATS1" xmlns:ai="http://www.crossref.org/AccessIndicators.xsd" version="5.3.1" xsi:schemaLocation="http://www.crossref.org/schema/5.3.1 https://www.crossref.org/schemas/crossref5.3.1.xsd"><head><doi_batch_id>bp-' . date('YmdHis') . '-' . bin2hex(random_bytes(3)) . '</doi_batch_id><timestamp>' . date('YmdHis') . '</timestamp>';
    $x .= '<depositor><depositor_name>' . xml_e(setting('crossref_depositor', setting('site_name'))) . '</depositor_name><email_address>' . xml_e(setting('crossref_email', setting('contact_email'))) . '</email_address></depositor><registrant>' . xml_e(setting('crossref_registrant', setting('publisher_name'))) . '</registrant></head><body>';
    foreach ($bookIds as $id) {
        $b = one(BOOK_SELECT . ' WHERE b.id = ?', [(int)$id]); if (!$b || !$b['doi']) continue;
        $auth = contributors((int)$b['id'], 'author'); $eds = contributors((int)$b['id'], 'editor');
        $type = $b['is_edited'] ? 'edited_book' : (stripos($b['type_name'], 'reference') !== false ? 'reference' : (in_array($b['type_slug'], ['other'], true) ? 'other' : 'monograph'));
        $x .= '<book book_type="' . $type . '"><book_metadata language="' . lang_code($b['language']) . '">' . ($b['is_edited'] ? xml_contribs($eds, 'editor') : xml_contribs($auth, 'author') . xml_contribs($eds, 'editor'));
        $x .= '<titles><title>' . xml_e($b['title']) . '</title>' . ($b['subtitle'] ? '<subtitle>' . xml_e($b['subtitle']) . '</subtitle>' : '') . '</titles>' . xml_abstract($b['abstract']);
        if ($b['edition'] && ctype_digit(trim($b['edition']))) $x .= '<edition_number>' . (int)$b['edition'] . '</edition_number>';
        $x .= xml_date($b['publication_date']);
        if ($b['isbn']) $x .= '<isbn media_type="' . xml_media() . '">' . xml_e(isbn_clean($b['isbn'])) . '</isbn>';
        $place = $b['publisher_place'] ?: setting('crossref_publisher_place');
        $x .= '<publisher><publisher_name>' . xml_e($b['publisher_name'] ?: setting('publisher_name')) . '</publisher_name>' . ($place ? '<publisher_place>' . xml_e($place) . '</publisher_place>' : '') . '</publisher>' . xml_license($b['license'], $b['publication_date']);
        $x .= '<doi_data><doi>' . xml_e($b['doi']) . '</doi><resource>' . xml_e($b['doi_resource_url'] ?: site_url('book/' . $b['slug'])) . '</resource></doi_data></book_metadata>';
        foreach (all('SELECT * FROM chapters WHERE book_id = ? AND doi IS NOT NULL AND doi <> "" ORDER BY sort_order, id', [$b['id']]) as $c) {
            $lang = lang_code($c['language'] ?: $b['language']); $date = $c['publication_date'] ?: $b['publication_date'];
            $x .= '<content_item component_type="chapter" level_sequence_number="1" publication_type="full_text" language="' . $lang . '">' . xml_contribs(chapter_authors((int)$c['id']), 'author');
            $x .= '<titles><title>' . xml_e($c['title']) . '</title>' . ($c['subtitle'] ? '<subtitle>' . xml_e($c['subtitle']) . '</subtitle>' : '') . '</titles>' . xml_abstract($c['abstract']) . xml_date($date);
            if ($c['page_start']) $x .= '<pages><first_page>' . (int)$c['page_start'] . '</first_page>' . ($c['page_end'] ? '<last_page>' . (int)$c['page_end'] . '</last_page>' : '') . '</pages>';
            $x .= xml_license($c['license'] ?: $b['license'], $date) . '<doi_data><doi>' . xml_e($c['doi']) . '</doi><resource>' . xml_e($c['doi_resource_url'] ?: chapter_url($b, $c)) . '</resource></doi_data></content_item>';
        }
        $x .= '</book>';
    }
    return $x . '</body></doi_batch>';
}
function adm_doi(): void {
    $prefix = trim(setting('doi_prefix'));
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $op = $_POST['op'] ?? '';
        if ($op === 'settings') {
            foreach (['doi_prefix', 'crossref_depositor', 'crossref_email', 'crossref_registrant', 'crossref_publisher_place'] as $k) set_setting($k, trim($_POST[$k] ?? ''));
            set_setting('crossref_media_type', ($_POST['crossref_media_type'] ?? '') === 'print' ? 'print' : 'electronic');
            $res = rtrim(trim($_POST['doi_resolver'] ?? ''), '/'); set_setting('doi_resolver', preg_match('~^https?://[^\s]+$~', $res) ? $res : '');
            if (setting('doi_prefix') !== '' && !preg_match('~^10\.\d{4,9}$~', trim($_POST['doi_prefix']))) { set_setting('doi_prefix', ''); flash('DOI prefix must look like 10.1234.', 'err'); }
            elseif (trim($_POST['doi_resolver'] ?? '') !== '' && $res !== rtrim(trim($_POST['doi_resolver']), '/')) flash('Resolver must be a full http(s) URL.', 'err'); else flash('DOI settings saved.');
        } elseif ($op === 'assign' && $prefix !== '') {
            $nb = 0; $nc = 0;
            foreach (all('SELECT * FROM books WHERE doi IS NULL OR doi = ""') as $b) {
                $suf = $b['isbn'] ? isbn_clean($b['isbn']) : 'bk' . $b['id']; $doi = "$prefix/$suf";
                if (!one('SELECT id FROM books WHERE doi = ?', [$doi])) { q('UPDATE books SET doi = ? WHERE id = ?', [$doi, $b['id']]); $nb++; notify_doi($b, $doi, $b['title'], site_url('book/' . $b['slug'])); }
            }
            foreach (all('SELECT c.*, b.doi bdoi, b.id bid FROM chapters c JOIN books b ON b.id = c.book_id WHERE (c.doi IS NULL OR c.doi = "") AND b.doi IS NOT NULL') as $c) {
                $n = (int)one('SELECT COUNT(*) n FROM chapters WHERE book_id = ? AND (sort_order < ? OR (sort_order = ? AND id <= ?))', [$c['bid'], $c['sort_order'], $c['sort_order'], $c['id']])['n'];
                $doi = $c['bdoi'] . '.c' . $n; if (!one('SELECT id FROM chapters WHERE doi = ?', [$doi])) { q('UPDATE chapters SET doi = ? WHERE id = ?', [$doi, $c['id']]); $nc++; }
            }
            flash("Assigned $nb book DOI(s) and $nc chapter DOI(s).");
        } elseif ($op === 'registered') {
            q(($_POST['kind'] ?? '') === 'chapter' ? 'UPDATE chapters SET doi_registered = ? WHERE id = ?' : 'UPDATE books SET doi_registered = ? WHERE id = ?', [(int)!empty($_POST['val']), (int)$_POST['id']]); flash('Updated.');
        } elseif ($op === 'grid') {
            $saved = 0; $bad = [];
            foreach (($_POST['g_id'] ?? []) as $i => $id) {
                $kind = ($_POST['g_kind'][$i] ?? '') === 'chapter' ? 'chapter' : 'book'; $tbl = $kind === 'chapter' ? 'chapters' : 'books'; $id = (int)$id;
                $doi = trim($_POST['g_doi'][$i] ?? ''); $res = trim($_POST['g_res'][$i] ?? ''); $ag = trim($_POST['g_agency'][$i] ?? ''); $rd = trim($_POST['g_date'][$i] ?? ''); $nt = trim($_POST['g_notes'][$i] ?? '');
                if (!one("SELECT id FROM $tbl WHERE id = ?", [$id])) continue;
                if ($doi !== '' && !doi_valid($doi)) { $bad[] = "#$id: invalid DOI “$doi”."; continue; }
                if ($doi !== '' && (one('SELECT id FROM books WHERE doi = ? AND NOT (? = "book" AND id = ?)', [$doi, $kind, $id]) || one('SELECT id FROM chapters WHERE doi = ? AND NOT (? = "chapter" AND id = ?)', [$doi, $kind, $id]))) { $bad[] = "$doi is used by another item."; continue; }
                if ($res !== '' && !preg_match('~^https?://[^\s]+$~', $res)) { $bad[] = "#$id: resource URL must start with http(s)://"; continue; }
                if ($rd !== '' && !preg_match('~^\d{4}-\d{2}-\d{2}$~', $rd)) { $bad[] = "#$id: bad registration date."; continue; }
                q("UPDATE $tbl SET doi = ?, doi_resource_url = ?, doi_agency = ?, doi_registered_at = ?, doi_registered = ?, doi_notes = ? WHERE id = ?", [$doi ?: null, $res ?: null, $ag ?: null, $rd ?: null, !empty($_POST['g_reg'][$i]) ? 1 : 0, $nt ?: null, $id]); $saved++;
            }
            flash("$saved DOI row(s) saved."); foreach ($bad as $x) flash($x, 'err');
        }
        redirect('admin/doi');
    }
    admin_start('DOI & Crossref', 'doi'); echo '<h1>DOI &amp; Crossref</h1>';
    echo '<form class="panel" method="post">' . csrf_field() . '<input type="hidden" name="op" value="settings"><h3>DOI links &amp; registration settings</h3><div class="row2"><div class="fld"><label>DOI prefix (e.g. 10.12345)</label><input name="doi_prefix" value="' . e(setting('doi_prefix')) . '"></div><div class="fld"><label>DOI resolver base URL (used for every DOI link)</label><input name="doi_resolver" value="' . e(setting('doi_resolver', 'https://doi.org')) . '" placeholder="https://doi.org"><span class="hint">Example link: <code>' . e(doi_link('10.1234/example')) . '</code></span></div>';
    echo '<div class="fld"><label>Registrant (publisher)</label><input name="crossref_registrant" value="' . e(setting('crossref_registrant', setting('publisher_name'))) . '"></div><div class="fld"><label>Depositor name</label><input name="crossref_depositor" value="' . e(setting('crossref_depositor', setting('site_name'))) . '"></div><div class="fld"><label>Depositor email</label><input name="crossref_email" value="' . e(setting('crossref_email', setting('contact_email'))) . '"></div>
    <div class="fld"><label>ISBN / edition format sent to Crossref</label><select name="crossref_media_type"><option value="electronic"' . (xml_media() === 'electronic' ? ' selected' : '') . '>Electronic — digital download &amp; online (media_type="electronic")</option><option value="print"' . (xml_media() === 'print' ? ' selected' : '') . '>Print (media_type="print")</option></select><span class="hint">Use the format your ISBN was registered for. Publication dates are sent as “online” for electronic.</span></div><div class="fld"><label>Default place of publication</label><input name="crossref_publisher_place" value="' . e(setting('crossref_publisher_place')) . '" placeholder="e.g. India"><span class="hint">Used when a book has no publisher place of its own.</span></div></div><button class="btn sm alt">Save</button></form>';
    echo '<div class="panel"><form method="post" style="display:inline">' . csrf_field() . '<input type="hidden" name="op" value="assign"><button class="btn" ' . ($prefix === '' ? 'disabled' : '') . '>Assign missing DOIs</button></form> <a class="btn ghost" href="' . url('admin/crossref?all=1') . '">Export all books with DOIs (Crossref XML)</a><p class="hint">Book DOI = prefix/ISBN; chapter DOI = book DOI + .c1, .c2… Existing DOIs are never overwritten. A DOI resolves only after you deposit the XML with your registration agency.</p></div>';
    echo '<form method="get" class="listbar"><input name="q" placeholder="Find a book or DOI" value="' . e((string)($_GET['q'] ?? '')) . '"><button class="btn alt">Search</button></form><form method="post">' . csrf_field() . '<input type="hidden" name="op" value="grid"><div class="panel"><h3>DOI table box — edit all DOIs and metadata</h3><p class="hint"><b>Resource URL</b> is where the DOI points (blank = the item\'s landing page on this site). <b>Agency</b>, <b>date</b> and <b>notes</b> are your registration metadata.</p><div class="grid-wrap"><table class="grid-table"><thead><tr><th>Item</th><th>DOI</th><th>Resource URL</th><th>Agency</th><th>Registered on</th><th>Reg.</th><th>Notes</th><th></th></tr></thead><tbody>';
    $line = function (string $kind, array $r, bool $child) {
        return '<tr><td style="padding:6px 8px;min-width:220px;' . ($child ? 'padding-left:24px' : 'font-weight:700') . '">' . ($child ? '↳ ' : '') . e($r['title']) . '<input type="hidden" name="g_id[]" value="' . $r['id'] . '"><input type="hidden" name="g_kind[]" value="' . $kind . '"></td><td><input name="g_doi[]" value="' . e($r['doi']) . '" style="min-width:190px"></td><td><input name="g_res[]" value="' . e($r['doi_resource_url']) . '" style="min-width:230px" placeholder="auto"></td><td><input name="g_agency[]" value="' . e($r['doi_agency']) . '" placeholder="Crossref" style="min-width:90px"></td><td><input type="date" name="g_date[]" value="' . e($r['doi_registered_at']) . '"></td><td style="text-align:center"><select name="g_reg[]" style="min-width:64px"><option value="0">No</option><option value="1"' . ($r['doi_registered'] ? ' selected' : '') . '>Yes</option></select></td><td><input name="g_notes[]" value="' . e($r['doi_notes']) . '" style="min-width:180px"></td><td style="padding:4px 8px;white-space:nowrap">' . ($kind === 'book' && $r['doi'] ? '<a class="btn sm" href="' . url('admin/crossref?ids=' . $r['id']) . '">XML</a>' : '') . '</td></tr>';
    };
    $dq = trim((string)($_GET['q'] ?? '')); $dw = $dq !== '' ? 'WHERE title LIKE ? OR doi LIKE ?' : ''; $da = $dq !== '' ? ['%' . $dq . '%', '%' . $dq . '%'] : [];
    $pgd = paginate((int)one("SELECT COUNT(*) n FROM books $dw", $da)['n'], per_page(true));
    foreach (all("SELECT id, title, doi, doi_resource_url, doi_agency, doi_registered_at, doi_registered, doi_notes FROM books $dw ORDER BY created_at DESC, id DESC LIMIT {$pgd['per']} OFFSET {$pgd['offset']}", $da) as $b) {
        echo $line('book', $b, false);
        foreach (all('SELECT id, title, doi, doi_resource_url, doi_agency, doi_registered_at, doi_registered, doi_notes FROM chapters WHERE book_id = ? ORDER BY sort_order, id', [$b['id']]) as $c) echo $line('chapter', $c, true);
    }
    echo '</tbody></table></div><p><button class="btn">Save DOI table</button></p></div></form>' . pager_html($pgd, true); admin_end();
}
function adm_crossref(): void {
    $ids = !empty($_GET['all']) ? array_column(all('SELECT id FROM books WHERE doi IS NOT NULL AND doi <> ""'), 'id') : array_map('intval', explode(',', (string)($_GET['ids'] ?? '')));
    $xml = crossref_xml($ids);
    if (strpos($xml, '<book ') === false) { flash('No books with a DOI to export.', 'err'); redirect('admin/doi'); }
    header('Content-Type: application/xml; charset=utf-8'); header('Content-Disposition: attachment; filename="crossref-' . date('Ymd-His') . '.xml"'); echo $xml; exit;
}
