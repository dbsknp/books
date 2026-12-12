<?php
function admin_nav(): array {
    // [group title, [[route, label, icon], ...]] — the first group has no title and is always visible
    return [['', [['', 'Dashboard', '🏠']]],
        ['Publishing', [['books', 'Books', '📚'], ['books/edit/new', 'Add a book', '➕'], ['books/email-submission', 'Log email submission', '✉️'], ['taxonomy', 'Types, categories, subjects', '🗂️']]],
        ['Identifiers & indexing', [['doi', 'DOI & Crossref', '🔗'], ['seo', 'SEO, sitemap & OAI-PMH', '🔍']]],
        ['Sales', [['payments', 'Book payments', '💳'], ['charges', 'Publication charges', '🧾']]],
        ['Website', [['pages', 'Pages', '📄'], ['banners', 'Home banners', '🖼️'], ['menus', 'Menus', '☰'], ['journals', 'Journals', '📰'], ['settings', 'Branding & settings', '🎨']]],
        ['Communication', [['messages', 'Messages', '💬'], ['email', 'Email & notifications', '📧']]],
        ['System', [['backup', 'Backup & restore', '💾'], ['check', 'System check', '✅'], ['tools', 'Site repair', '🛠️']]]];
}
function head_admin(string $title): void {
    echo '<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . e($title) . '</title><meta name="robots" content="noindex,nofollow">' . favicon_tags()
        . '<style>' . theme_css() . '</style><link rel="stylesheet" href="' . e(url('assets/admin.css')) . '?v=3">';
}
function admin_start(string $title, string $on = ''): void {
    $unread = (int)one('SELECT COUNT(*) n FROM messages WHERE is_read = 0')['n'];
    echo '<!doctype html><html lang="en"><head>'; head_admin($title . ' | Admin'); echo '</head><body class="adm-body"><div class="layout"><button class="side-toggle" type="button" aria-expanded="false" aria-controls="side">☰ Menu</button><aside class="side" id="side">';
    echo '<div class="side-brand">' . e(setting('site_name')) . '<small>Administration</small></div><div class="side-all"><button type="button" data-all="open">Expand all</button><button type="button" data-all="close">Collapse all</button></div>';
    $item = fn(string $href, string $label, string $icon, bool $on, string $extra = '') => '<a class="' . ($on ? 'on' : '') . '" href="' . e($href) . '"' . $extra . '><span class="ico" aria-hidden="true">' . $icon . '</span>' . e($label);
    foreach (admin_nav() as $gi => [$group, $items]) {
        if ($group === '') { foreach ($items as [$k, $l, $ic]) echo $item(url('admin' . ($k ? "/$k" : '')), $l, $ic, $on === $k) . '</a>'; continue; }
        echo '<div class="side-sec" data-g="g' . $gi . '"><button type="button" class="side-group" aria-expanded="true">' . e($group) . '<span class="tri" aria-hidden="true">▾</span></button><div class="side-items">';
        foreach ($items as [$k, $l, $ic]) echo $item(url('admin' . ($k ? "/$k" : '')), $l, $ic, $on === $k) . ($k === 'messages' && $unread ? ' <span class="tag gold">' . $unread . '</span>' : '') . '</a>';
        echo '</div></div>';
    }
    echo '<div class="side-sec" data-g="acct"><button type="button" class="side-group" aria-expanded="true">Account<span class="tri" aria-hidden="true">▾</span></button><div class="side-items">' . $item(url(), 'View website', '🌐', false, ' target="_blank" rel="noopener"') . ' ↗</a><form method="post" action="' . e(url('admin/logout')) . '">' . csrf_field() . '<button class="linklike"><span class="ico" aria-hidden="true">⏻</span>Log out</button></form></div></div></aside><main class="main">';
    foreach (flash() as [$t, $m]) echo '<div class="flash ' . e($t) . '">' . e($m) . '</div>';
}
function admin_end(): void {
    echo '</main></div>' . editor_js() . '<script>(function(){var b=document.querySelector(".side-toggle"),s=document.getElementById("side");b.addEventListener("click",function(){var o=s.classList.toggle("open");b.setAttribute("aria-expanded",o)});
var K="bp_side_v1",st={};try{st=JSON.parse(localStorage.getItem(K)||"{}")}catch(e){}function save(){try{localStorage.setItem(K,JSON.stringify(st))}catch(e){}}
function set(sec,closed){sec.classList.toggle("closed",closed);sec.querySelector(".side-group").setAttribute("aria-expanded",!closed)}
s.querySelectorAll(".side-sec").forEach(function(sec){var id=sec.getAttribute("data-g");set(sec,st[id]===0&&!sec.querySelector("a.on"));sec.querySelector(".side-group").addEventListener("click",function(){var c=!sec.classList.contains("closed");set(sec,c);st[id]=c?0:1;save()})});
s.querySelectorAll("[data-all]").forEach(function(x){x.addEventListener("click",function(){var close=x.getAttribute("data-all")==="close";s.querySelectorAll(".side-sec").forEach(function(sec){set(sec,close&&!sec.querySelector("a.on"));st[sec.getAttribute("data-g")]=close&&!sec.querySelector("a.on")?0:1});save()})});
var on=s.querySelector("a.on");if(on&&on.scrollIntoView)on.scrollIntoView({block:"nearest"})})();</script></body></html>';
}

function admin_route(array $s): void {
    $r = $s[0] ?? '';
    if ($r === 'login') { adm_login(); return; }
    if ($r === 'logout') { csrf_check(); session_destroy(); redirect('admin/login'); }
    require_admin();
    if ($_SERVER['REQUEST_METHOD'] === 'POST') csrf_check();
    switch ($r) {
        case '': adm_dashboard(); break;
        case 'books':
            if (($s[1] ?? '') === 'edit') adm_book_form(($s[2] ?? 'new') === 'new' ? 0 : (int)$s[2]);
            elseif (($s[1] ?? '') === 'status') adm_book_status();
            elseif (($s[1] ?? '') === 'note') adm_book_note();
            elseif (($s[1] ?? '') === 'access') adm_book_access();
            elseif (($s[1] ?? '') === 'file') adm_book_file();
            elseif (($s[1] ?? '') === 'email-submission') adm_emailsub();
            elseif (($s[1] ?? '') === 'chapters') chapter_manage((int)($s[2] ?? 0), 'admin/books/chapters', true, current_user());
            elseif (($s[1] ?? '') === 'delete') adm_book_delete();
            else adm_books();
            break;
        case 'taxonomy': adm_taxonomy(); break;
        case 'doi': adm_doi(); break;
        case 'seo': adm_seo(); break;
        case 'tools': adm_tools(); break;
        case 'backup': adm_backup(); break;
        case 'check': adm_check(); break;
        case 'journals': adm_journals(); break;
        case 'crossref': adm_crossref(); break;
        case 'payments': adm_payments(); break;
        case 'charges': adm_charges(); break;
        case 'charges': adm_charges(); break;
        case 'banners': adm_banners(); break;
        case 'menus': adm_menus(); break;
        case 'email': adm_email(); break;
        case 'settings': adm_settings(); break;
        case 'pages': adm_pages(); break;
        case 'messages': adm_messages(); break;
        default: pub_404();
    }
}

function adm_login(): void {
    $err = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        q('DELETE FROM login_attempts WHERE created_at < (NOW() - INTERVAL 1 DAY)');
        $n = (int)one('SELECT COUNT(*) n FROM login_attempts WHERE ip = ? AND created_at > (NOW() - INTERVAL 15 MINUTE)', [client_ip()])['n'];
        if ($n >= 8) $err = 'Too many attempts. Try again in 15 minutes.';
        else {
            $u = one("SELECT * FROM users WHERE email = ? AND role = 'admin'", [trim($_POST['email'] ?? '')]);
            if ($u && password_verify($_POST['password'] ?? '', $u['password_hash'])) {
                q('DELETE FROM login_attempts WHERE ip = ?', [client_ip()]); session_regenerate_id(true); $_SESSION['uid'] = (int)$u['id']; redirect('admin');
            }
            q('INSERT INTO login_attempts (ip) VALUES (?)', [client_ip()]); $err = 'Invalid email or password.';
        }
    }
    echo '<!doctype html><html lang="en"><head>'; head_admin('Admin login'); echo '</head><body class="adm-body"><form class="login" method="post"><h2>' . e(setting('site_name')) . ' — admin</h2>';
    foreach (flash() as [$ft, $fm]) echo '<div class="flash ' . e($ft) . '">' . e($fm) . '</div>';
    if ($err) echo '<div class="flash err">' . e($err) . '</div>';
    echo csrf_field() . '<div class="fld"><label>Email</label><input type="email" name="email" required autofocus></div><div class="fld"><label>Password</label><input type="password" name="password" required></div><button class="btn" style="width:100%">Sign in</button><p style="text-align:center;margin:12px 0 0"><a href="' . e(url()) . '">← Back to website</a></p></form></body></html>';
}

function adm_dashboard(): void {
    admin_start('Dashboard');
    $c = array_column(all('SELECT status, COUNT(*) n FROM books GROUP BY status'), 'n', 'status');
    $msgs = (int)one('SELECT COUNT(*) n FROM messages WHERE is_read = 0')['n'];
    $pay = (int)one("SELECT COUNT(*) n FROM payments WHERE status='pending' AND (gateway='manual' OR (gateway='upi' AND gateway_ref IS NOT NULL))")['n'];
    echo '<h1>Dashboard</h1><div class="quick"><a class="btn" href="' . url('admin/books/edit/new') . '">+ Add a book</a><a class="btn alt" href="' . url('admin/books') . '">Manage books</a><a class="btn ghost" href="' . url('admin/backup') . '">Backup &amp; restore</a><a class="btn ghost" href="' . url() . '" target="_blank" rel="noopener">View website ↗</a></div>';
    $al = [];
    if (!(int)($c['published'] ?? 0)) $al[] = 'No book is published yet — the public catalogue is empty.';
    if (($c['submitted'] ?? 0) + ($c['under_review'] ?? 0) > 0) $al[] = (int)(($c['submitted'] ?? 0) + ($c['under_review'] ?? 0)) . ' submission(s) are waiting for review.';
    if ($msgs) $al[] = "$msgs unread message(s) in Messages.";
    if ($pay) $al[] = "$pay payment(s) are waiting for your confirmation.";
    if (setting('smtp_host') === '') $al[] = 'Email is using PHP mail(). Configure SMTP under Email & notifications for reliable delivery.';
    if (setting('doi_prefix') === '') $al[] = 'DOI prefix is not set (DOI & Crossref).';
    if ($al) { echo '<div class="alerts">'; foreach ($al as $m) echo '<div class="flash warn">' . e($m) . '</div>'; echo '</div>'; }
    echo '<div class="stats">';
    foreach (STATUSES as $k => $l) echo '<div class="stat"><b>' . (int)($c[$k] ?? 0) . '</b>' . e($l) . '</div>';
    echo '<div class="stat"><b>' . (int)one('SELECT COUNT(*) n FROM chapters')['n'] . '</b>Chapters</div><div class="stat"><b>' . (int)one("SELECT COUNT(*) n FROM users WHERE role <> 'admin'")['n'] . '</b>Registered users</div><div class="stat"><b>' . $msgs . '</b>Unread messages</div><div class="stat"><b>' . $pay . '</b>Payments to approve</div></div>';
    echo '<div class="panel"><h3>Recent books</h3><table class="t"><tr><th>Title</th><th>Type</th><th>Status</th><th>Added</th></tr>';
    foreach (all(BOOK_SELECT . ' ORDER BY b.created_at DESC, b.id DESC LIMIT 8') as $b)
        echo '<tr><td><a href="' . url('admin/books/edit/' . $b['id']) . '">' . e($b['title']) . '</a></td><td>' . e($b['type_name']) . '</td><td>' . e(STATUSES[$b['status']]) . '</td><td>' . e(substr($b['created_at'], 0, 10)) . '</td></tr>';
    echo '</table></div>'; admin_end();
}

function adm_books(): void {
    $w = ['1=1']; $p = [];
    if (!empty($_GET['status']) && isset(STATUSES[$_GET['status']])) { $w[] = 'b.status = ?'; $p[] = $_GET['status']; }
    if (!empty($_GET['q'])) { $w[] = '(b.title LIKE ? OR b.isbn LIKE ?)'; $p[] = '%' . $_GET['q'] . '%'; $p[] = '%' . isbn_clean($_GET['q']) . '%'; }
    $sorts = ['new' => 'b.created_at DESC, b.id DESC', 'old' => 'b.created_at ASC, b.id ASC', 'title' => 'b.title ASC, b.id ASC', 'status' => 'b.status ASC, b.title ASC'];
    $sort = isset($sorts[$_GET['sort'] ?? '']) ? $_GET['sort'] : 'new';
    $total = (int)one('SELECT COUNT(*) n FROM books b WHERE ' . implode(' AND ', $w), $p)['n'];
    $pg = paginate($total, per_page(true));
    $rows = all(BOOK_SELECT . ' WHERE ' . implode(' AND ', $w) . ' ORDER BY ' . $sorts[$sort] . " LIMIT {$pg['per']} OFFSET {$pg['offset']}", $p);
    admin_start('Books', 'books');
    echo '<h1>Books <a class="btn sm" href="' . url('admin/books/edit/new') . '">+ Add book</a> <a class="btn sm ghost" href="' . url('admin/books/email-submission') . '">+ Log email submission</a></h1><div class="panel"><form method="get" class="listbar"><input name="q" placeholder="Title or ISBN" value="' . e($_GET['q'] ?? '') . '"><select name="sort" title="Sort">' . implode('', array_map(fn($k, $l) => '<option value="' . $k . '"' . ($sort === $k ? ' selected' : '') . '>' . $l . '</option>', ['new', 'old', 'title', 'status'], ['Newest first', 'Oldest first', 'Title A–Z', 'Status'])) . '</select><select name="status"><option value="">All statuses</option>';
    foreach (STATUSES as $k => $l) echo '<option value="' . $k . '"' . (($_GET['status'] ?? '') === $k ? ' selected' : '') . '>' . e($l) . '</option>';
    echo '</select><button class="btn alt">Filter</button></form></div><div class="panel"><table class="t"><tr><th></th><th>Title / ISBN</th><th>Type</th><th>Access</th><th>Status</th><th></th></tr>';
    foreach ($rows as $b) {
        echo '<tr><td><img src="' . e(cover_url($b)) . '" width="40" alt=""></td><td><a href="' . url('admin/books/edit/' . $b['id']) . '"><b>' . e($b['title']) . '</b></a><br><small>' . e(isbn_pretty((string)$b['isbn'])) . ' · slug <b>' . e($b['slug']) . '</b></small></td><td>' . e($b['type_name']) . '</td><td><form method="post" action="' . url('admin/books/access') . '" style="display:flex;gap:4px;align-items:center;flex-wrap:wrap">' . csrf_field() . '<input type="hidden" name="id" value="' . $b['id'] . '"><select name="access_mode" onchange="this.form.price.style.display=this.value===\'paid\'?\'\':\'none\'">' . implode('', array_map(fn($k, $l) => '<option value="' . $k . '"' . ($b['access_mode'] === $k ? ' selected' : '') . '>' . e($l) . '</option>', array_keys(ACCESS), ACCESS)) . '</select><input name="price" type="number" step="0.01" min="0" value="' . e($b['price']) . '" placeholder="Price" title="Price (' . e($b['currency']) . ')" style="width:80px;' . ($b['access_mode'] === 'paid' ? '' : 'display:none') . '"><button class="btn sm alt">Set</button></form></td><td>';
        echo '<form method="post" action="' . url('admin/books/status') . '" style="display:flex;gap:4px">' . csrf_field() . '<input type="hidden" name="id" value="' . $b['id'] . '"><select name="status">';
        foreach (STATUSES as $k => $l) echo '<option value="' . $k . '"' . ($b['status'] === $k ? ' selected' : '') . '>' . e($l) . '</option>';
        echo '</select><button class="btn sm alt">Set</button></form></td><td><form method="post" action="' . url('admin/books/delete') . '" onsubmit="return confirm(\'Delete this book permanently?\')">' . csrf_field() . '<input type="hidden" name="id" value="' . $b['id'] . '"><button class="btn sm red">Delete</button></form></td></tr>';
    }
    if (!$rows) echo '<tr><td colspan="6">No books found.</td></tr>';
    echo '</table>' . pager_html($pg, true) . '</div>'; admin_end();
}
function adm_book_status(): void {
    $st = $_POST['status'] ?? ''; if (!isset(STATUSES[$st])) redirect('admin/books');
    set_book_status((int)$_POST['id'], $st); flash('Status updated.'); redirect('admin/books');
}
function adm_book_access(): void {
    $id = (int)($_POST['id'] ?? 0); $b = one('SELECT * FROM books WHERE id = ?', [$id]); $m = $_POST['access_mode'] ?? '';
    if (!$b || !isset(ACCESS[$m])) { flash('Choose a valid access mode.', 'err'); redirect('admin/books'); }
    $price = ($_POST['price'] ?? '') !== '' ? max(0, (float)$_POST['price']) : (float)$b['price']; $free = ($_POST['free_pages'] ?? '') !== '' ? max(0, (int)$_POST['free_pages']) : (int)$b['free_pages'];
    if ($m === 'paid' && $price <= 0) { flash('Enter a price above zero to switch "' . $b['title'] . '" to Paid access.', 'err'); redirect('admin/books'); }
    q('UPDATE books SET access_mode = ?, price = ?, free_pages = ? WHERE id = ?', [$m, number_format($price, 2, '.', ''), $free, $id]);
    $msg = '"' . $b['title'] . '" is now ' . ACCESS[$m] . '.'; $warn = false;
    if ($m === 'paid' && $b['pdf_path'] && (!$b['preview_pdf_path'] || $free !== (int)$b['free_pages'])) { if (!ensure_preview($id)) { $msg .= ' No free-preview PDF could be created automatically — upload one on the edit page.'; $warn = true; } }
    flash($msg, $warn ? 'err' : 'ok'); redirect('admin/books');
}
function adm_book_file(): void {   // admin-only view of a private PDF
    $id = (int)($_GET['id'] ?? 0); $kind = $_GET['kind'] ?? 'pdf'; $f = '';
    if ($kind === 'chapter') { $r = one('SELECT pdf_path FROM chapters WHERE id = ?', [$id]); $f = $r && $r['pdf_path'] ? ROOT . '/storage/pdfs/' . basename($r['pdf_path']) : ''; }
    else { $r = one('SELECT pdf_path, preview_pdf_path FROM books WHERE id = ?', [$id]); if ($r) $f = $kind === 'preview' ? ($r['preview_pdf_path'] ? ROOT . '/storage/previews/' . basename($r['preview_pdf_path']) : '') : ($r['pdf_path'] ? ROOT . '/storage/pdfs/' . basename($r['pdf_path']) : ''); }
    if (!$f || !is_file($f)) { flash('That file is not on the server (see Site Repair).', 'err'); redirect('admin/books'); }
    send_pdf($f);
}
function adm_book_delete(): void {
    $b = one('SELECT * FROM books WHERE id = ?', [(int)$_POST['id']]);
    if ($b) {
        if ($b['pdf_path']) @unlink(ROOT . '/storage/pdfs/' . basename($b['pdf_path']));
        if ($b['cover_path']) @unlink(ROOT . '/uploads/covers/' . basename($b['cover_path']));
        if ($b['thumb_path']) @unlink(ROOT . '/uploads/thumbs/' . basename($b['thumb_path']));
        q('DELETE FROM books WHERE id = ?', [$b['id']]); flash('Book deleted.');
    }
    redirect('admin/books');
}

function adm_book_form(int $id): void {
    $b = $id ? one('SELECT * FROM books WHERE id = ?', [$id]) : null;
    if ($id && !$b) { pub_404(); return; }
    $d = $b ?: ['title' => '', 'subtitle' => '', 'isbn' => '', 'publication_date' => '', 'edition' => '', 'language' => 'English', 'abstract' => '', 'keywords' => '', 'category_id' => 0, 'subject_id' => 0, 'book_type_id' => 0, 'entry_mode' => 'complete',
        'publisher_name' => setting('publisher_name'), 'publisher_place' => '', 'copyright_holder' => '', 'license' => 'All rights reserved', 'access_mode' => 'open', 'free_pages' => 10, 'price' => '0.00', 'currency' => 'USD', 'doi' => '', 'status' => 'submitted', 'featured' => 0, 'cover_path' => '', 'pdf_path' => '', 'preview_pdf_path' => ''];
    $types = all('SELECT * FROM book_types ORDER BY sort_order, name'); $cats = all('SELECT * FROM categories ORDER BY sort_order, name'); $subs = all('SELECT * FROM subjects ORDER BY name');
    $crows = $b ? contributors($id) : [['role' => 'author', 'name' => '', 'email' => '', 'affiliation' => '', 'bio' => '']];
    $errs = [];
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $in = $_POST; foreach (['title','subtitle','isbn','publication_date','edition','language','abstract','keywords','publisher_name','publisher_place','copyright_holder','license','access_mode','currency','doi','status'] as $k) $d[$k] = trim((string)($in[$k] ?? ''));
        $d['abstract'] = clean_html($d['abstract']); $d['entry_mode'] = ($in['entry_mode'] ?? '') === 'chapters' ? 'chapters' : 'complete';
        foreach (['category_id','subject_id','book_type_id','free_pages'] as $k) $d[$k] = (int)($in[$k] ?? 0);
        $d['price'] = (string)max(0, (float)($in['price'] ?? 0)); $d['featured'] = empty($in['featured']) ? 0 : 1;
        $crows = [];
        foreach (($in['c_name'] ?? []) as $i => $nm) if (trim($nm) !== '') $crows[] = ['role' => ($in['c_role'][$i] ?? '') === 'editor' ? 'editor' : 'author', 'name' => trim($nm), 'email' => trim($in['c_email'][$i] ?? ''), 'affiliation' => trim($in['c_aff'][$i] ?? ''), 'bio' => trim($in['c_bio'][$i] ?? '')];
        if ($d['title'] === '') $errs[] = 'Title is required.';
        if ($d['isbn'] === '') { if (in_array($d['status'], ['approved', 'published'], true)) $errs[] = 'A valid ISBN is mandatory before a book can be approved or published.'; }
        elseif (!isbn_valid($d['isbn'])) $errs[] = 'The ISBN is not a valid ISBN-10 or ISBN-13.';
        else { $d['isbn'] = isbn_clean($d['isbn']); if (one('SELECT id FROM books WHERE isbn = ? AND id <> ?', [$d['isbn'], $id])) $errs[] = 'This ISBN already exists.'; }
        $type = one('SELECT * FROM book_types WHERE id = ?', [$d['book_type_id']]); if (!$type) $errs[] = 'Select a book type.';
        if (!$type || !$type['is_edited']) $d['entry_mode'] = 'complete';
        if (!one('SELECT id FROM categories WHERE id = ?', [$d['category_id']])) $errs[] = 'Select a category.';
        if (!one('SELECT id FROM subjects WHERE id = ? AND category_id = ?', [$d['subject_id'], $d['category_id']])) $errs[] = 'Select a subject belonging to the chosen category.';
        if (!isset(ACCESS[$d['access_mode']])) $errs[] = 'Select an access mode.';
        if (!isset(STATUSES[$d['status']])) $errs[] = 'Invalid status.';
        if (!in_array($d['license'], LICENSES, true)) $errs[] = 'Invalid licence.';
        if ($d['publication_date'] !== '' && !preg_match('~^\d{4}-\d{2}-\d{2}$~', $d['publication_date'])) $errs[] = 'Publication date must be a valid date.';
        if ($d['doi'] !== '' && !doi_valid($d['doi'])) $errs[] = 'DOI must look like 10.xxxx/suffix.';
        elseif ($d['doi'] !== '' && one('SELECT id FROM books WHERE doi = ? AND id <> ?', [$d['doi'], $id])) $errs[] = 'This DOI is already used.';
        if ($d['access_mode'] === 'paid' && (float)$d['price'] <= 0) $errs[] = 'Paid access needs a price above zero.';
        if (!preg_match('~^[A-Z]{3}$~', strtoupper($d['currency']))) $errs[] = 'Currency must be a 3-letter code.'; $d['currency'] = strtoupper($d['currency']);
        if (!$crows) $errs[] = 'Add at least one author or editor.';
        elseif ($type && $type['is_edited'] && !array_filter($crows, fn($c) => $c['role'] === 'editor')) $errs[] = 'This book type needs at least one editor.';
        foreach ($crows as $c) if ($c['email'] !== '' && !filter_var($c['email'], FILTER_VALIDATE_EMAIL)) $errs[] = 'Invalid email for ' . $c['name'] . '.';
        $ce = $pe = null;
        $cover = save_upload('cover', ['jpg', 'jpeg', 'png', 'webp'], ROOT . '/uploads/covers', 15 * 1048576, $ce); if ($ce) $errs[] = 'Cover: ' . $ce;
        $pdf = save_upload('pdf', ['pdf'], ROOT . '/storage/pdfs', 300 * 1048576, $pe); if ($pe) $errs[] = 'PDF: ' . $pe;
        if (!$errs && $d['status'] === 'published') {
            if ($d['entry_mode'] === 'chapters') { if (!$b || !(int)one('SELECT COUNT(*) n FROM chapters WHERE book_id = ?', [$id])['n']) $errs[] = 'Add at least one chapter before publishing a chapter-by-chapter book.'; }
            elseif (!$pdf && !($b && $b['pdf_path'] && (empty($in['remove_pdf']) || $b['status'] === 'published'))) $errs[] = 'Upload a PDF before publishing.';
        }
        if ($errs) { foreach ([$cover ? ['covers', $cover] : null, $pdf ? ['pdfs', $pdf] : null] as $f) if ($f) @unlink(ROOT . ($f[0] === 'pdfs' ? '/storage/pdfs/' : '/uploads/covers/') . $f[1]); }
        else {
            $thumb = null; $warn = '';
            if ($cover) {
                [$w, $h] = getimagesize(ROOT . '/uploads/covers/' . $cover);
                if (abs($w / $h - 2 / 3) > 0.03) $warn = ' Cover is not 2:3 (' . $w . '×' . $h . '); thumbnails were cropped to 2:3. Recommended: 1200×1800.';
                elseif ($w < 800) $warn = ' Cover resolution is low; 1200×1800 recommended.';
                $tn = pathinfo($cover, PATHINFO_FILENAME) . '.jpg'; if (make_thumb(ROOT . '/uploads/covers/' . $cover, ROOT . '/uploads/thumbs/' . $tn)) $thumb = $tn;
            }
            $pages = $pdf ? pdf_page_count(ROOT . '/storage/pdfs/' . $pdf) : null;
            $vals = [$d['title'], $d['subtitle'] ?: null, $d['isbn'] ?: null, $d['publication_date'] ?: null, $d['edition'] ?: null, $d['language'] ?: 'English', $d['abstract'] ?: null, $d['keywords'] ?: null,
                $d['category_id'], $d['subject_id'], $d['book_type_id'], $d['publisher_name'] ?: null, $d['publisher_place'] ?: null, $d['copyright_holder'] ?: null, $d['license'],
                $d['access_mode'], $d['free_pages'], $d['price'], $d['currency'], $d['doi'] ?: null, $d['status'], $d['featured']];
            global $PDO; $PDO->beginTransaction();
            try {
                if ($b) {
                    q('UPDATE books SET title=?,subtitle=?,isbn=?,publication_date=?,edition=?,language=?,abstract=?,keywords=?,category_id=?,subject_id=?,book_type_id=?,publisher_name=?,publisher_place=?,copyright_holder=?,license=?,access_mode=?,free_pages=?,price=?,currency=?,doi=?,status=?,featured=?,published_at=IF(status="published" AND published_at IS NULL,NOW(),published_at) WHERE id=?', [...$vals, $id]);
                } else {
                    q('INSERT INTO books (title,subtitle,isbn,publication_date,edition,language,abstract,keywords,category_id,subject_id,book_type_id,publisher_name,publisher_place,copyright_holder,license,access_mode,free_pages,price,currency,doi,status,featured,slug,published_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
                        [...$vals, next_slug('books', 'books'), $d['status'] === 'published' ? date('Y-m-d H:i:s') : null]);
                    $id = last_id();
                }
                if ($b && $d['status'] === 'published' && !$b['published_at']) q('UPDATE books SET published_at = NOW() WHERE id = ?', [$id]);
                q('UPDATE books SET entry_mode = ? WHERE id = ?', [$d['entry_mode'], $id]);
                if ($cover) q('UPDATE books SET cover_path=?, thumb_path=? WHERE id=?', [$cover, $thumb, $id]);
                if ($pdf) q('UPDATE books SET pdf_path=?, page_count=? WHERE id=?', [$pdf, $pages, $id]);
                q('DELETE FROM contributors WHERE book_id = ?', [$id]);
                foreach ($crows as $i => $c) q('INSERT INTO contributors (book_id,role,name,email,affiliation,bio,sort_order) VALUES (?,?,?,?,?,?,?)', [$id, $c['role'], $c['name'], $c['email'] ?: null, $c['affiliation'] ?: null, $c['bio'] ?: null, $i]);
                $PDO->commit();
            } catch (Throwable $ex) {
                $PDO->rollBack(); if ($cover) @unlink(ROOT . '/uploads/covers/' . $cover); if ($pdf) @unlink(ROOT . '/storage/pdfs/' . $pdf);
                $errs[] = 'Could not save: ' . (str_contains($ex->getMessage(), 'Duplicate') ? 'duplicate ISBN, DOI or slug.' : 'database error.');
            }
            if (!$errs) {
                $cur = one('SELECT * FROM books WHERE id = ?', [$id]); $pw = [];
                if (!empty($in['remove_cover']) && !$cover && $cur['cover_path']) { @unlink(ROOT . '/uploads/covers/' . basename($cur['cover_path'])); if ($cur['thumb_path']) @unlink(ROOT . '/uploads/thumbs/' . basename($cur['thumb_path'])); q('UPDATE books SET cover_path = NULL, thumb_path = NULL WHERE id = ?', [$id]); $cur['cover_path'] = $cur['thumb_path'] = null; }
                if (!empty($in['remove_pdf']) && !$pdf && $cur['pdf_path'] && ($cur['status'] !== 'published' || $cur['entry_mode'] === 'chapters')) { @unlink(ROOT . '/storage/pdfs/' . basename($cur['pdf_path'])); if ($cur['preview_pdf_path']) @unlink(ROOT . '/storage/previews/' . basename($cur['preview_pdf_path'])); q('UPDATE books SET pdf_path = NULL, preview_pdf_path = NULL, page_count = NULL WHERE id = ?', [$id]); $cur['pdf_path'] = $cur['preview_pdf_path'] = null; }
                $pv = null; $pve = null; $manual = save_upload('preview', ['pdf'], ROOT . '/storage/previews', 100 * 1048576, $pve); if ($pve) $pw[] = 'Preview PDF: ' . $pve;
                if ($manual) { if ($cur['preview_pdf_path']) @unlink(ROOT . '/storage/previews/' . basename($cur['preview_pdf_path'])); q('UPDATE books SET preview_pdf_path = ? WHERE id = ?', [$manual, $id]); $cur['preview_pdf_path'] = $manual; }
                elseif ($d['access_mode'] === 'paid' && $cur['pdf_path'] && ($pdf || !$cur['preview_pdf_path'] || (int)($b['free_pages'] ?? -1) !== (int)$d['free_pages'])) {
                    $pn = bin2hex(random_bytes(10)) . '.pdf';
                    if (make_preview(ROOT . '/storage/pdfs/' . basename($cur['pdf_path']), ROOT . '/storage/previews/' . $pn, max(1, (int)$d['free_pages']))) {
                        if ($cur['preview_pdf_path']) @unlink(ROOT . '/storage/previews/' . basename($cur['preview_pdf_path'])); q('UPDATE books SET preview_pdf_path = ? WHERE id = ?', [$pn, $id]); $cur['preview_pdf_path'] = $pn;
                    } else $pw[] = 'Could not generate the free preview automatically (qpdf/Ghostscript not available). Upload a preview PDF with only the free pages.';
                }
                if ($d['access_mode'] === 'paid' && $cur['pdf_path'] && !$cur['preview_pdf_path']) $pw[] = 'Access mode saved, but there is no free-preview PDF yet (the server could not create one). Upload a preview PDF below; until then readers see the Buy option but no free pages.';
                if ($b && $b['status'] !== $d['status']) notify_status($cur, $d['status']);
                if (!$b && in_array($d['status'], ['approved', 'published', 'rejected', 'revision'], true)) notify_status($cur, $d['status']);
                if ($d['doi'] && (!$b || $b['doi'] !== $d['doi'])) notify_doi($cur, $d['doi'], $d['title'], site_url('book/' . $cur['slug']));
                foreach ($pw as $w) flash($w, 'err');
                if ($b && $cover) { if ($b['cover_path']) @unlink(ROOT . '/uploads/covers/' . basename($b['cover_path'])); if ($b['thumb_path']) @unlink(ROOT . '/uploads/thumbs/' . basename($b['thumb_path'])); }
                if ($b && $pdf && $b['pdf_path']) @unlink(ROOT . '/storage/pdfs/' . basename($b['pdf_path']));
                flash('Book saved.' . $warn, $warn ? 'err' : 'ok');
                redirect($d['entry_mode'] === 'chapters' && !$b ? 'admin/books/chapters/' . $id . '?c=new' : 'admin/books/edit/' . $id);
            }
        }
    }
    $sel = fn($a, $b2) => (string)$a === (string)$b2 ? ' selected' : '';
    admin_start($id ? 'Edit book' : 'Add book', 'books');
    echo '<h1>' . ($id ? 'Edit book' : 'Add book') . '</h1>';
    foreach ($errs as $x) echo '<div class="flash err">' . e($x) . '</div>';
    echo '<form method="post" enctype="multipart/form-data" id="bookform">' . csrf_field();
    echo '<div class="panel"><h3>Basics</h3>' . ($b ? '<p class="hint">URL slug (fixed): <code>' . e($b['slug']) . '</code> — <code>/book/' . e($b['slug']) . '</code></p>' : '<p class="hint">A sequential numeric slug (1, 2, 3…) is assigned automatically when you save.</p>') . '<div class="fld"><label>Title *</label><input name="title" required value="' . e($d['title']) . '"></div><div class="fld"><label>Subtitle</label><input name="subtitle" value="' . e($d['subtitle']) . '"></div>';
    echo '<div class="row3"><div class="fld"><label>ISBN (mandatory to approve/publish)</label><input name="isbn" value="' . e($d['isbn']) . '"></div><div class="fld"><label>Publication date</label><input type="date" name="publication_date" value="' . e($d['publication_date']) . '"></div><div class="fld"><label>Edition</label><input name="edition" value="' . e($d['edition']) . '"></div></div>';
    echo '<div class="row3"><div class="fld"><label>Book type *</label><select name="book_type_id" required><option value="">Select…</option>'; foreach ($types as $t) echo '<option value="' . $t['id'] . '"' . ' data-edited="' . (int)$t['is_edited'] . '"' . $sel($d['book_type_id'], $t['id']) . '>' . e($t['name']) . '</option>'; echo '</select></div>';
    echo '<div class="fld"><label>Catalogue category *</label><select name="category_id" id="cat" required><option value="">Select…</option>'; foreach ($cats as $c) echo '<option value="' . $c['id'] . '"' . $sel($d['category_id'], $c['id']) . '>' . e($c['name']) . '</option>'; echo '</select></div>';
    echo '<div class="fld"><label>Subject *</label><select name="subject_id" id="sub" required><option value="">Select…</option>'; foreach ($subs as $s) echo '<option value="' . $s['id'] . '" data-cat="' . $s['category_id'] . '"' . $sel($d['subject_id'], $s['id']) . '>' . e($s['name']) . '</option>'; echo '</select></div></div>';
    echo '<div class="row2"><div class="fld"><label>Language</label><input name="language" value="' . e($d['language']) . '"></div><div class="fld"><label>Keywords (comma separated)</label><input name="keywords" value="' . e($d['keywords']) . '"></div></div>';
    echo rte_field('abstract', 'Abstract', $d['abstract']) . '</div>';
    echo '<div class="panel" id="modepanel" style="display:none"><h3>How do you want to add this edited book?</h3><div class="modebox"><label><input type="radio" name="entry_mode" value="complete"' . (($d['entry_mode'] ?? 'complete') !== 'chapters' ? ' checked' : '') . '><b>Add the complete book</b><br><small>Upload one PDF for the whole book. Chapters are optional.</small></label><label><input type="radio" name="entry_mode" value="chapters"' . (($d['entry_mode'] ?? '') === 'chapters' ? ' checked' : '') . '><b>Add individual chapters</b><br><small>Save the book details, then add each chapter with its own full form (title, abstract, authors, affiliations, emails, keywords, DOI…). The full-book PDF is optional; chapter PDFs are open access.</small></label></div></div>';
    echo '<div class="panel"><h3>Contributors</h3><p class="hint">Authors for single/multi-author books; editors for edited books and proceedings.</p><div id="crows">';
    foreach ($crows as $c) echo crow_html($c);
    echo '</div><button type="button" class="btn sm ghost" onclick="addRow()">+ Add person</button></div>';
    echo '<div class="panel"><h3>Publisher, rights &amp; identifiers</h3><div class="row3"><div class="fld"><label>Publisher name</label><input name="publisher_name" value="' . e($d['publisher_name']) . '"></div><div class="fld"><label>Publisher place</label><input name="publisher_place" value="' . e($d['publisher_place']) . '"></div>';
    echo '<div class="fld"><label>Copyright holder</label><input name="copyright_holder" value="' . e($d['copyright_holder']) . '" placeholder="Blank = publisher"><span class="hint">Leave blank so the publisher is the copyright holder.</span></div></div>';
    echo '<div class="row2"><div class="fld"><label>Licence</label><select name="license">'; foreach (LICENSES as $l) echo '<option' . $sel($d['license'], $l) . '>' . e($l) . '</option>'; echo '</select></div><div class="fld"><label>Book DOI</label><input name="doi" value="' . e($d['doi']) . '" placeholder="10.xxxx/xxxxx"></div></div></div>';
    $coverOk = $d['cover_path'] && is_file(ROOT . '/uploads/covers/' . basename($d['cover_path'])); $pdfFile = $d['pdf_path'] ? ROOT . '/storage/pdfs/' . basename($d['pdf_path']) : ''; $canRemovePdf = $b && $d['pdf_path'] && ($b['status'] !== 'published' || ($b['entry_mode'] ?? '') === 'chapters');
    echo '<div class="panel"><h3>Files</h3><div class="row2"><div class="fld"><label>Cover image (2:3, 1200×1800 recommended)</label>';
    if ($d['cover_path']) echo '<div style="display:flex;gap:12px;align-items:center;margin-bottom:8px"><img src="' . e(cover_url($d)) . '" width="84" style="border-radius:4px;border:1px solid #ddd" alt="Current cover"><div><b>Current cover</b>' . ($coverOk ? '' : '<br><span class="badge-empty">file missing on server</span>') . '<br><label style="font-weight:400"><input type="checkbox" name="remove_cover" value="1" style="width:auto"> Remove this cover</label></div></div>';
    echo '<input type="file" name="cover" accept="image/jpeg,image/png,image/webp"><span class="hint">' . ($d['cover_path'] ? 'Choose a new image to <b>change</b> the cover. The old one is replaced and the thumbnail is rebuilt.' : 'Upload a cover image.') . '</span></div>';
    echo '<div class="fld"><label>Book PDF</label>';
    if ($d['pdf_path']) echo '<p style="margin:0 0 8px"><b>Current PDF</b>: ' . ($pdfFile && is_file($pdfFile) ? '<a href="' . url('admin/books/file?id=' . $id . '&kind=pdf') . '" target="_blank">view</a> (' . round(filesize($pdfFile) / 1048576, 1) . ' MB' . ($d['page_count'] ? ', ' . (int)$d['page_count'] . ' pages' : '') . ')' : '<span class="badge-empty">file missing on server</span>') . ($canRemovePdf ? '<br><label style="font-weight:400"><input type="checkbox" name="remove_pdf" value="1" style="width:auto"> Remove this PDF</label>' : '') . '</p>';
    echo '<input type="file" name="pdf" accept="application/pdf"><span class="hint">' . ($d['pdf_path'] ? 'Choose a new PDF to <b>replace</b> the current one' . ($b && $b['status'] === 'published' ? ' (the book stays published; the page count and free preview are refreshed)' : '') . '.' : 'Upload the full-book PDF.') . ' Server upload limits (upload_max_filesize, post_max_size) must allow your file size.</span></div></div></div>';
    echo '<div class="panel"><h3>PDF access &amp; status</h3><p class="hint">Paid access: the free pages are served from a separate preview PDF so locked pages never reach the browser. It is generated automatically when qpdf or Ghostscript exists on the server (' . (find_bin('qpdf') ? 'qpdf found' : (find_bin('gs') ? 'Ghostscript found' : 'none detected')) . '); otherwise upload a preview PDF containing only the free pages. ' . ($d['preview_pdf_path'] ?? '' ? 'Preview PDF is ready.' : '') . '</p><div class="fld"><label>Preview PDF (optional override)</label><input type="file" name="preview" accept="application/pdf"></div><div class="row3"><div class="fld"><label>Access mode</label><select name="access_mode" id="am">'; foreach (ACCESS as $k => $l) echo '<option value="' . $k . '"' . $sel($d['access_mode'], $k) . '>' . e($l) . '</option>'; echo '</select></div>';
    echo '<div class="fld"><label>Status</label><select name="status">'; foreach (STATUSES as $k => $l) echo '<option value="' . $k . '"' . $sel($d['status'], $k) . '>' . e($l) . '</option>'; echo '</select></div><div class="fld"><label><input type="checkbox" name="featured" value="1" style="width:auto"' . ($d['featured'] ? ' checked' : '') . '> Featured on home page</label></div></div>';
    echo '<div class="row3" id="paid"><div class="fld"><label>Free preview pages</label><input type="number" min="0" name="free_pages" value="' . (int)$d['free_pages'] . '"></div><div class="fld"><label>Price</label><input type="number" step="0.01" min="0" name="price" value="' . e($d['price']) . '"></div><div class="fld"><label>Currency</label><input name="currency" maxlength="3" value="' . e($d['currency']) . '"></div></div></div>';
    echo '<button class="btn">Save book</button> <a class="btn ghost" href="' . url('admin/books') . '">Cancel</a>' . ($id ? ' <a class="btn alt" href="' . url('admin/books/chapters/' . $id) . '">Manage chapters (' . (int)one('SELECT COUNT(*) n FROM chapters WHERE book_id = ?', [$id])['n'] . ')</a>' . ($b['status'] === 'published' ? ' <a class="btn ghost" target="_blank" href="' . url('book/' . $b['slug']) . '">View page ↗</a>' : '') : '') . '</form>';
    if ($id) {
        echo '<form class="panel" method="post" action="' . url('admin/books/note') . '" style="margin-top:22px">' . csrf_field() . '<input type="hidden" name="id" value="' . $id . '"><h3>Review &amp; communication</h3><p class="hint">Source: ' . e($b['submission_source'] ?? 'admin') . '. Changing the status here emails the author automatically.</p>';
        echo '<div class="fld"><label>Note</label><textarea name="note" rows="3" placeholder="Reviewer comments, revision requests…"></textarea></div><div class="row2"><div class="fld"><label>Change status (optional)</label><select name="status"><option value="">— keep ' . e(STATUSES[$b['status']]) . ' —</option>';
        foreach (STATUSES as $k => $l) if ($k !== $b['status']) echo '<option value="' . $k . '">' . e($l) . '</option>'; echo '</select></div><div class="fld"><label><input type="checkbox" name="to_author" value="1" style="width:auto" checked> Show note to author &amp; email it</label></div></div><button class="btn sm alt">Save note / update</button>';
        foreach (all('SELECT * FROM review_notes WHERE book_id = ? ORDER BY created_at DESC LIMIT 20', [$id]) as $n) echo '<p style="border-top:1px solid #eee;margin:10px 0 0;padding-top:8px"><small>' . e($n['created_at']) . ($n['to_author'] ? ' · sent to author' : ' · internal') . '</small><br>' . nl2br(e($n['note'])) . '</p>';
        if (!empty($b['author_notes'])) echo '<p style="background:#f4f7fb;padding:10px;border-radius:6px"><b>Author message:</b><br>' . nl2br(e($b['author_notes'])) . '</p>';
        echo '</form>';
    }
    echo code_panel('bookform') . '<template id="tpl">' . crow_html(['role' => 'author', 'name' => '', 'email' => '', 'affiliation' => '', 'bio' => '']) . '</template>';
    echo '<script>(function(){var t=document.querySelector("[name=book_type_id]"),m=document.getElementById("modepanel");function f(){var o=t.options[t.selectedIndex];m.style.display=o&&o.dataset.edited==="1"?"block":"none"}t.onchange=f;f();})();</script>';
    echo '<script>const cat=document.getElementById("cat"),sub=document.getElementById("sub"),am=document.getElementById("am");
function fs(){[...sub.options].forEach(o=>{if(!o.dataset.cat)return;const ok=o.dataset.cat===cat.value;o.hidden=!ok;o.disabled=!ok;});if(sub.selectedOptions[0]&&sub.selectedOptions[0].disabled)sub.value="";}
function fa(){document.getElementById("paid").style.display=am.value==="paid"?"grid":"none";}
cat.onchange=fs;am.onchange=fa;fs();fa();
function addRow(){document.getElementById("crows").appendChild(document.getElementById("tpl").content.cloneNode(true));}
document.addEventListener("click",e=>{if(e.target.matches(".rm"))e.target.closest(".crow").remove();});</script>';
    admin_end();
}
function crow_html(array $c): string {
    $o = fn($v) => ($c['role'] === $v ? ' selected' : '');
    return '<div class="crow"><div class="row3"><div class="fld"><label>Role</label><select name="c_role[]"><option value="author"' . $o('author') . '>Author</option><option value="editor"' . $o('editor') . '>Editor</option></select></div>'
        . '<div class="fld"><label>Name</label><input name="c_name[]" value="' . e($c['name']) . '"></div><div class="fld"><label>Email</label><input type="email" name="c_email[]" value="' . e($c['email'] ?? '') . '"></div></div>'
        . '<div class="fld"><label>Affiliation</label><input name="c_aff[]" value="' . e($c['affiliation'] ?? '') . '"></div><div class="fld"><label>Biography</label><textarea name="c_bio[]" rows="2">' . e($c['bio'] ?? '') . '</textarea></div><button type="button" class="btn sm red rm">Remove</button></div>';
}

function adm_taxonomy(): void {
    $T = ['type' => 'book_types', 'category' => 'categories', 'subject' => 'subjects'];
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $ent = $_POST['entity'] ?? ''; $op = $_POST['op'] ?? ''; $tbl = $T[$ent] ?? null; if (!$tbl) redirect('admin/taxonomy');
        $name = trim($_POST['name'] ?? ''); $sort = (int)($_POST['sort_order'] ?? 0); $id = (int)($_POST['id'] ?? 0);
        try {
            if ($op === 'delete') { q("DELETE FROM $tbl WHERE id = ?", [$id]); flash('Deleted.'); }
            elseif ($name === '') flash('Name is required.', 'err');
            elseif ($ent === 'subject' && !one('SELECT id FROM categories WHERE id = ?', [(int)$_POST['category_id']])) flash('Choose a category.', 'err');
            elseif ($op === 'add') {
                $slug = next_slug($tbl, $tbl);
                if ($ent === 'type') q('INSERT INTO book_types (name,slug,sort_order,is_edited) VALUES (?,?,?,?)', [$name, $slug, $sort, empty($_POST['is_edited']) ? 0 : 1]);
                elseif ($ent === 'category') q('INSERT INTO categories (name,slug,sort_order) VALUES (?,?,?)', [$name, $slug, $sort]);
                else q('INSERT INTO subjects (category_id,name,slug,sort_order) VALUES (?,?,?,?)', [(int)$_POST['category_id'], $name, $slug, $sort]);
                flash('Added.');
            } else {
                if ($ent === 'type') q('UPDATE book_types SET name=?, sort_order=?, is_edited=? WHERE id=?', [$name, $sort, empty($_POST['is_edited']) ? 0 : 1, $id]);
                elseif ($ent === 'category') q('UPDATE categories SET name=?, sort_order=? WHERE id=?', [$name, $sort, $id]);
                else q('UPDATE subjects SET name=?, sort_order=?, category_id=? WHERE id=?', [$name, $sort, (int)$_POST['category_id'], $id]);
                flash('Saved.');
            }
        } catch (PDOException $ex) {
            flash(in_array($ex->getCode(), ['23000', 23000], true) && str_contains($ex->getMessage(), 'foreign key') ? 'Cannot delete: it is in use. Reassign those books first.' : 'That name already exists or the change is not allowed.', 'err');
        }
        redirect('admin/taxonomy');
    }
    $cats = all('SELECT * FROM categories ORDER BY sort_order, name');
    admin_start('Types, Categories, Subjects', 'taxonomy'); echo '<h1>Book types, categories &amp; subjects</h1>';
    $form = function (string $ent, array $r, array $cats) {
        $isNew = !$r; $r += ['id' => 0, 'name' => '', 'sort_order' => 0, 'is_edited' => 0, 'category_id' => 0];
        echo '<form method="post" class="row3" style="align-items:end;margin-bottom:8px;grid-template-columns:2fr 1fr 1.4fr auto">' . csrf_field() . '<input type="hidden" name="entity" value="' . $ent . '"><input type="hidden" name="id" value="' . $r['id'] . '">';
        echo '<input name="name" required placeholder="Name" value="' . e($r['name']) . '"><input type="number" name="sort_order" title="Sort order" value="' . (int)$r['sort_order'] . '">';
        if ($ent === 'subject') { echo '<select name="category_id">'; foreach ($cats as $c) echo '<option value="' . $c['id'] . '"' . ((int)$r['category_id'] === (int)$c['id'] ? ' selected' : '') . '>' . e($c['name']) . '</option>'; echo '</select>'; }
        elseif ($ent === 'type') echo '<label style="font-size:.85rem"><input type="checkbox" name="is_edited" value="1" style="width:auto"' . ($r['is_edited'] ? ' checked' : '') . '> Needs editors</label>';
        else echo '<span></span>';
        echo '<span style="display:flex;gap:4px"><button class="btn sm alt" name="op" value="' . ($isNew ? 'add' : 'save') . '">' . ($isNew ? 'Add' : 'Save') . '</button>';
        if (!$isNew) echo '<button class="btn sm red" name="op" value="delete" onclick="return confirm(\'Delete?\')">✕</button>';
        echo '</span></form>';
    };
    foreach (['type' => ['Book types', 'SELECT * FROM book_types ORDER BY sort_order, name'], 'category' => ['Catalogue categories', 'SELECT * FROM categories ORDER BY sort_order, name'], 'subject' => ['Subjects', 'SELECT * FROM subjects ORDER BY category_id, sort_order, name']] as $ent => [$lab, $sql]) {
        $tbl = ['type' => 'book_types', 'category' => 'categories', 'subject' => 'subjects'][$ent]; $k = ['type' => 't', 'category' => 'c', 'subject' => 's'][$ent];
        $pgx = paginate((int)one("SELECT COUNT(*) n FROM $tbl")['n'], per_page(true, $k), $k);
        echo '<div class="panel"><h3>' . $lab . ' <span class="tag">' . $pgx['total'] . '</span></h3>'; $form($ent, [], $cats); echo '<hr>';
        foreach (all($sql . " LIMIT {$pgx['per']} OFFSET {$pgx['offset']}") as $r) $form($ent, $r, $cats);
        echo pager_html($pgx, true) . '</div>';
    }
    admin_end();
}

function adm_pages(): void {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $rawSlug = trim($_POST['slug'] ?? ''); $title = trim($_POST['title'] ?? '');
        $slug = ($rawSlug !== '' && one('SELECT slug FROM pages WHERE slug = ?', [$rawSlug])) ? $rawSlug : null;   // existing pages keep their slug; new pages get the next number
        if (($_POST['op'] ?? '') === 'delete') { if (!in_array($slug, ['about', 'thesis-dissertation', 'edited-book', 'author-guidelines', 'publication-charges'], true)) { q('DELETE FROM pages WHERE slug = ?', [$slug]); flash('Page deleted.'); } else flash('Core pages cannot be deleted.', 'err'); }
        elseif ($title === '') flash('Title is required.', 'err');
        else { if ($slug === null) $slug = next_slug('pages', 'pages'); q('INSERT INTO pages (slug,title,content,meta_description) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE title=VALUES(title), content=VALUES(content), meta_description=VALUES(meta_description)', [$slug, $title, $_POST['content'] ?? '', trim($_POST['meta_description'] ?? '') ?: null]); flash('Page saved.'); }
        redirect('admin/pages' . (($_POST['op'] ?? '') === 'delete' ? '' : '?edit=' . $slug));
    }
    $edit = isset($_GET['edit']) ? one('SELECT * FROM pages WHERE slug = ?', [$_GET['edit']]) : null; $new = isset($_GET['new']);
    admin_start('Pages', 'pages'); echo '<h1>Pages <a class="btn sm" href="' . url('admin/pages?new=1') . '">+ New page</a></h1>';
    if ($edit || $new) {
        $p = $edit ?: ['slug' => '', 'title' => '', 'content' => '', 'meta_description' => ''];
        echo '<form class="panel" method="post">' . csrf_field() . '<div class="row2"><div class="fld"><label>Title</label><input name="title" required value="' . e($p['title']) . '"></div><div class="fld"><label>Slug</label>' . ($edit ? '<input name="slug" readonly value="' . e($p['slug']) . '">' : '<input disabled value="Assigned automatically (next number)">') . '</div></div>';
        echo '<div class="fld"><label>Meta description</label><input name="meta_description" value="' . e($p['meta_description']) . '"></div>' . rte_field('content', 'Content (visual editor or HTML code)', $p['content'], ['start' => 'code', 'rows' => 18]) . '<p class="hint">Pages with no content are hidden from the public site and menus.</p><button class="btn">Save page</button></form>';
    }
    $pgp = paginate((int)one('SELECT COUNT(*) n FROM pages')['n'], per_page(true));
    echo '<div class="panel"><table class="t"><tr><th>Title</th><th>URL</th><th></th></tr>';
    foreach (all("SELECT slug,title FROM pages ORDER BY title LIMIT {$pgp['per']} OFFSET {$pgp['offset']}") as $p) echo '<tr><td>' . e($p['title']) . (isset(pages_with_content()[$p['slug']]) ? '' : ' <span class="badge-empty">empty — hidden</span>') . '</td><td>/page/' . e($p['slug']) . '</td><td><a class="btn sm alt" href="' . url('admin/pages?edit=' . $p['slug']) . '">Edit</a> <form method="post" style="display:inline" onsubmit="return confirm(\'Delete page?\')">' . csrf_field() . '<input type="hidden" name="slug" value="' . e($p['slug']) . '"><button class="btn sm red" name="op" value="delete">Delete</button></form></td></tr>';
    echo '</table>' . pager_html($pgp, true) . '</div>'; admin_end();
}

function adm_messages(): void {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $id = (int)$_POST['id'];
        if (($_POST['op'] ?? '') === 'delete') q('DELETE FROM messages WHERE id = ?', [$id]); else q('UPDATE messages SET is_read = 1 WHERE id = ?', [$id]);
        redirect('admin/messages');
    }
    $f = ($_GET['show'] ?? '') === 'unread' ? 'WHERE is_read = 0' : ''; $qm = trim((string)($_GET['q'] ?? ''));
    $args = []; if ($qm !== '') { $f .= ($f ? ' AND' : 'WHERE') . ' (name LIKE ? OR email LIKE ? OR subject LIKE ? OR body LIKE ?)'; $args = array_fill(0, 4, '%' . $qm . '%'); }
    $pg = paginate((int)one("SELECT COUNT(*) n FROM messages $f", $args)['n'], per_page(true));
    admin_start('Messages', 'messages'); echo '<h1>Messages</h1><form method="get" class="listbar"><input name="q" placeholder="Search messages" value="' . e($qm) . '"><select name="show"><option value="">All</option><option value="unread"' . (($_GET['show'] ?? '') === 'unread' ? ' selected' : '') . '>Unread only</option></select><button class="btn alt">Filter</button></form>';
    foreach (all("SELECT * FROM messages $f ORDER BY created_at DESC, id DESC LIMIT {$pg['per']} OFFSET {$pg['offset']}", $args) as $m) {
        echo '<div class="panel"' . ($m['is_read'] ? '' : ' style="border-left:4px solid var(--c2)"') . '><b>' . e($m['subject'] ?: '(no subject)') . '</b><br><small>' . e($m['name']) . ' &lt;<a href="mailto:' . e($m['email']) . '">' . e($m['email']) . '</a>&gt; · ' . e($m['created_at']) . '</small><p>' . nl2br(e($m['body'])) . '</p>';
        echo '<form method="post" style="display:flex;gap:6px">' . csrf_field() . '<input type="hidden" name="id" value="' . $m['id'] . '">' . ($m['is_read'] ? '' : '<button class="btn sm alt" name="op" value="read">Mark read</button>') . '<button class="btn sm red" name="op" value="delete" onclick="return confirm(\'Delete?\')">Delete</button></form></div>';
    }
    if (!$pg['total']) echo '<div class="panel">No messages.</div>';
    echo pager_html($pg, true); admin_end();
}
