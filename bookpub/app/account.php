<?php
function acct_start(string $title): void {
    page_start($title, ['extra_head' => '<meta name="robots" content="noindex,nofollow">']);
    echo '<div class="wrap" style="padding-top:24px"><div class="acct-nav"><a href="' . url('account') . '">My account</a><a href="' . url('account/submit') . '">Submit a book</a><a href="' . url('catalogue') . '">Catalogue</a></div>';
}
function acct_end(): void { echo '</div>' . editor_js(); page_end(); }
function safe_next(?string $n): string { return $n && preg_match('~^[a-z0-9/_-]+$~i', $n) ? $n : 'account'; }
function require_user(): array {
    $u = current_user(); if ($u) return $u;
    $_SESSION['next'] = ltrim(substr((string)parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), strlen(BASE)), '/'); flash('Please log in to continue.', 'err'); redirect('login');
}

function account_route(array $s): void {
    $a = $s[0] ?? '';
    switch ($a) {
        case 'login': acct_login(); return;
        case 'register': acct_register(); return;
        case 'forgot': acct_forgot(); return;
        case 'reset': acct_reset($s[1] ?? ''); return;
        case 'logout': csrf_check(); session_destroy(); session_start(); flash('You have been logged out.'); redirect(''); 
    }
    $u = require_user();
    if ($a === 'submit') { acct_book_form($u, 0); return; }
    if ($a === 'edit') { acct_book_form($u, (int)($s[1] ?? 0)); return; }
    if ($a === 'chapters') { chapter_manage((int)($s[1] ?? 0), 'account/chapters', false, $u); return; }
    if ($a === 'profile') { acct_profile($u); return; }
    acct_dashboard($u);
}

function acct_login(): void {
    $err = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        $n = (int)one('SELECT COUNT(*) n FROM login_attempts WHERE ip = ? AND created_at > (NOW() - INTERVAL 15 MINUTE)', [client_ip()])['n'];
        if ($n >= 8) $err = 'Too many attempts. Try again in 15 minutes.';
        else {
            $u = one('SELECT * FROM users WHERE email = ?', [trim($_POST['email'] ?? '')]);
            if ($u && password_verify($_POST['password'] ?? '', $u['password_hash'])) {
                q('DELETE FROM login_attempts WHERE ip = ?', [client_ip()]); $next = $_SESSION['next'] ?? null; session_regenerate_id(true); $_SESSION['uid'] = (int)$u['id']; unset($_SESSION['next']);
                redirect($next ? safe_next($next) : ($u['role'] === 'admin' ? 'admin' : 'account'));
            }
            q('INSERT INTO login_attempts (ip) VALUES (?)', [client_ip()]); $err = 'Invalid email or password.';
        }
    }
    page_start('Log in', ['extra_head' => '<meta name="robots" content="noindex">']);
    echo '<div class="wrap"><form class="login" method="post" style="margin:8vh auto"><h2>Log in</h2>' . ($err ? '<div class="flash err">' . e($err) . '</div>' : '') . csrf_field();
    echo '<div class="fld"><label>Email</label><input type="email" name="email" required autofocus></div><div class="fld"><label>Password</label><input type="password" name="password" required></div><button class="btn alt" style="width:100%">Log in</button>';
    echo '<p style="text-align:center"><a href="' . url('forgot') . '">Forgot password?</a> · <a href="' . url('register') . '">Create account</a></p></form></div>'; page_end();
}
function acct_register(): void {
    $err = ''; $v = ['name' => trim($_POST['name'] ?? ''), 'email' => trim($_POST['email'] ?? '')];
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        if (!empty($_POST['website'])) redirect('');
        if ($v['name'] === '' || !filter_var($v['email'], FILTER_VALIDATE_EMAIL)) $err = 'Enter your name and a valid email.';
        elseif (strlen($_POST['password'] ?? '') < 8) $err = 'Password must be at least 8 characters.';
        elseif (($_POST['password'] ?? '') !== ($_POST['password2'] ?? '')) $err = 'Passwords do not match.';
        elseif (one('SELECT id FROM users WHERE email = ?', [$v['email']])) $err = 'An account with this email already exists.';
        else {
            q('INSERT INTO users (name,email,password_hash,role) VALUES (?,?,?,?)', [mb_substr($v['name'], 0, 150), $v['email'], password_hash($_POST['password'], PASSWORD_DEFAULT), 'author']);
            session_regenerate_id(true); $_SESSION['uid'] = last_id(); $next = $_SESSION['next'] ?? null; unset($_SESSION['next']); flash('Welcome! Your account is ready.'); redirect($next ? safe_next($next) : 'account');
        }
    }
    page_start('Create account', ['extra_head' => '<meta name="robots" content="noindex">']);
    echo '<div class="wrap"><form class="login" method="post" style="margin:6vh auto"><h2>Create account</h2><p class="hint">One account lets you read books, track progress, buy access and submit manuscripts.</p>' . ($err ? '<div class="flash err">' . e($err) . '</div>' : '') . csrf_field() . '<div style="display:none"><input name="website" tabindex="-1" autocomplete="off"></div>';
    echo '<div class="fld"><label>Full name</label><input name="name" required value="' . e($v['name']) . '"></div><div class="fld"><label>Email</label><input type="email" name="email" required value="' . e($v['email']) . '"></div><div class="fld"><label>Password (8+ characters)</label><input type="password" name="password" required></div><div class="fld"><label>Confirm password</label><input type="password" name="password2" required></div><button class="btn alt" style="width:100%">Register</button></form></div>'; page_end();
}
function acct_forgot(): void {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check(); $u = one('SELECT * FROM users WHERE email = ?', [trim($_POST['email'] ?? '')]);
        if ($u && time() - ($_SESSION['last_reset'] ?? 0) > 30) {
            $tok = bin2hex(random_bytes(24)); q('DELETE FROM password_resets WHERE user_id = ?', [$u['id']]);
            q('INSERT INTO password_resets (user_id, token_hash, expires_at) VALUES (?,?,?)', [$u['id'], hash('sha256', $tok), date('Y-m-d H:i:s', time() + 3600)]);
            notify('password_reset', $u['email'], ['name' => $u['name'], 'url' => site_url('reset/' . $tok)]); $_SESSION['last_reset'] = time();
        }
        flash('If that email is registered, a reset link has been sent.'); redirect('forgot');
    }
    page_start('Forgot password', ['extra_head' => '<meta name="robots" content="noindex">']);
    echo '<div class="wrap"><form class="login" method="post" style="margin:8vh auto"><h2>Reset password</h2>' . csrf_field() . '<div class="fld"><label>Your email</label><input type="email" name="email" required></div><button class="btn alt" style="width:100%">Send reset link</button></form></div>'; page_end();
}
function acct_reset(string $tok): void {
    $r = preg_match('~^[a-f0-9]{48}$~', $tok) ? one('SELECT * FROM password_resets WHERE token_hash = ? AND expires_at > NOW()', [hash('sha256', $tok)]) : null;
    if (!$r) { flash('This reset link is invalid or has expired.', 'err'); redirect('forgot'); }
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        if (strlen($_POST['password'] ?? '') >= 8 && ($_POST['password'] ?? '') === ($_POST['password2'] ?? '')) {
            q('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($_POST['password'], PASSWORD_DEFAULT), $r['user_id']]); q('DELETE FROM password_resets WHERE user_id = ?', [$r['user_id']]);
            flash('Password updated. Please log in.'); redirect('login');
        }
        flash('Passwords must match and be at least 8 characters.', 'err');
    }
    page_start('Choose a new password', ['extra_head' => '<meta name="robots" content="noindex">']);
    echo '<div class="wrap"><form class="login" method="post" style="margin:8vh auto"><h2>New password</h2>' . csrf_field() . '<div class="fld"><label>New password</label><input type="password" name="password" required></div><div class="fld"><label>Confirm</label><input type="password" name="password2" required></div><button class="btn alt" style="width:100%">Save password</button></form></div>'; page_end();
}
function acct_profile(array $u): void {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check(); $name = trim($_POST['name'] ?? '');
        if ($name !== '') q('UPDATE users SET name = ? WHERE id = ?', [mb_substr($name, 0, 150), $u['id']]);
        if (($_POST['password'] ?? '') !== '') {
            $row = one('SELECT password_hash FROM users WHERE id = ?', [$u['id']]);
            if (!password_verify($_POST['current'] ?? '', $row['password_hash'])) flash('Current password is incorrect.', 'err');
            elseif (strlen($_POST['password']) < 8) flash('New password must be at least 8 characters.', 'err');
            else { q('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($_POST['password'], PASSWORD_DEFAULT), $u['id']]); flash('Password changed.'); }
        } else flash('Profile saved.');
        redirect('account/profile');
    }
    acct_start('Profile'); echo '<h1>Profile</h1><form class="panel" method="post" style="max-width:520px">' . csrf_field() . '<div class="fld"><label>Name</label><input name="name" value="' . e($u['name']) . '"></div><div class="fld"><label>Email</label><input value="' . e($u['email']) . '" disabled></div><h3>Change password</h3><div class="fld"><label>Current password</label><input type="password" name="current"></div><div class="fld"><label>New password</label><input type="password" name="password"></div><button class="btn">Save</button></form>'; acct_end();
}

function acct_dashboard(array $u): void {
    $pgs = paginate((int)one('SELECT COUNT(*) n FROM books WHERE submitted_by = ?', [$u['id']])['n'], per_page(false, 's'), 's');
    $mine = all(BOOK_SELECT . " WHERE b.submitted_by = ? ORDER BY b.created_at DESC, b.id DESC LIMIT {$pgs['per']} OFFSET {$pgs['offset']}", [$u['id']]);
    $pgr = paginate((int)one('SELECT COUNT(*) n FROM reading_progress WHERE user_id = ?', [$u['id']])['n'], per_page(false, 'r'), 'r');
    $lib = all("SELECT b.slug, b.title, b.page_count, b.access_mode, rp.last_page, rp.updated_at FROM reading_progress rp JOIN books b ON b.id = rp.book_id WHERE rp.user_id = ? ORDER BY rp.updated_at DESC LIMIT {$pgr['per']} OFFSET {$pgr['offset']}", [$u['id']]);
    $pgp = paginate((int)one("SELECT COUNT(*) n FROM payments WHERE user_id = ? AND status = 'paid'", [$u['id']])['n'], per_page(false, 'p'), 'p');
    $bought = all("SELECT b.slug, b.title, p.created_at FROM payments p JOIN books b ON b.id = p.book_id WHERE p.user_id = ? AND p.status = 'paid' ORDER BY p.created_at DESC LIMIT {$pgp['per']} OFFSET {$pgp['offset']}", [$u['id']]);
    $pend = all("SELECT b.title, p.gateway FROM payments p JOIN books b ON b.id = p.book_id WHERE p.user_id = ? AND p.status = 'pending' AND (p.gateway = 'manual' OR (p.gateway = 'upi' AND p.gateway_ref IS NOT NULL))", [$u['id']]);
    acct_start('My account'); echo '<h1>Hello, ' . e($u['name']) . '</h1><p><a class="btn" href="' . url('account/submit') . '">Submit a new book</a> <a class="btn ghost" href="' . url('account/profile') . '">Profile &amp; password</a>';
    echo ' <form method="post" action="' . url('logout') . '" style="display:inline">' . csrf_field() . '<button class="btn ghost">Log out</button></form></p>';
    echo '<div class="panel"><h3>My submissions</h3><table class="t"><tr><th>Title</th><th>Type</th><th>Status</th><th></th></tr>';
    foreach ($mine as $b) {
        $notes = all('SELECT note, created_at FROM review_notes WHERE book_id = ? AND to_author = 1 ORDER BY created_at DESC LIMIT 3', [$b['id']]); $canEdit = in_array($b['status'], ['submitted', 'revision'], true);
        echo '<tr><td><b>' . e($b['title']) . '</b>' . ($b['status'] === 'published' ? ' — <a href="' . url('book/' . $b['slug']) . '">view</a>' : '') . '</td><td>' . e($b['type_name']) . '</td><td><span class="tag' . ($b['status'] === 'revision' ? ' gold' : '') . '">' . e(STATUSES[$b['status']]) . '</span></td><td style="white-space:nowrap">';
        if ($canEdit) echo '<a class="btn sm alt" href="' . url('account/edit/' . $b['id']) . '">' . ($b['status'] === 'revision' ? 'Revise' : 'Edit') . '</a> <a class="btn sm ghost" href="' . url('account/chapters/' . $b['id']) . '">Chapters</a>';
        echo '</td></tr>';
        foreach ($notes as $n) echo '<tr><td colspan="4" style="background:#fbf7ee"><small>' . e(substr($n['created_at'], 0, 10)) . ' — Publisher note:</small> ' . nl2br(e($n['note'])) . '</td></tr>';
    }
    if (!$mine) echo '<tr><td colspan="4">You have not submitted any books yet.</td></tr>';
    echo '</table>' . pager_html($pgs) . '</div>';
    if ($pend) { echo '<div class="panel"><h3>Awaiting payment confirmation</h3>'; foreach ($pend as $p) echo '<p>' . e($p['title']) . '</p>'; echo '</div>'; }
    echo '<div class="panel"><h3>My reading</h3>';
    foreach ($lib as $r) echo '<p><a href="' . url('read/' . $r['slug']) . '"><b>' . e($r['title']) . '</b></a> — last read page ' . (int)$r['last_page'] . ($r['page_count'] ? ' of ' . (int)$r['page_count'] : '') . ' <a class="btn sm" href="' . url('read/' . $r['slug']) . '">Continue</a></p>';
    if (!$lib) echo '<p>Books you read online will appear here with your last page.</p>'; echo pager_html($pgr) . '</div>';
    if ($bought) { echo '<div class="panel"><h3>Purchased books</h3>'; foreach ($bought as $r) echo '<p><a href="' . url('read/' . $r['slug']) . '">' . e($r['title']) . '</a> <small>(' . e(substr($r['created_at'], 0, 10)) . ')</small></p>'; echo pager_html($pgp) . '</div>'; }
    acct_end();
}

function acct_book_form(array $u, int $id): void {
    $b = $id ? one('SELECT * FROM books WHERE id = ? AND submitted_by = ?', [$id, $u['id']]) : null;
    if ($id && (!$b || !in_array($b['status'], ['submitted', 'revision'], true))) { pub_404(); return; }
    $d = $b ?: ['title' => '', 'subtitle' => '', 'isbn' => '', 'edition' => '', 'language' => 'English', 'abstract' => '', 'keywords' => '', 'category_id' => 0, 'subject_id' => 0, 'book_type_id' => 0, 'entry_mode' => 'complete', 'license' => 'All rights reserved', 'author_notes' => '', 'publication_date' => '', 'cover_path' => '', 'pdf_path' => ''];
    $types = all('SELECT * FROM book_types ORDER BY sort_order, name'); $cats = all('SELECT * FROM categories ORDER BY sort_order, name'); $subs = all('SELECT * FROM subjects ORDER BY name');
    $crows = $b ? contributors($id) : [['role' => 'author', 'name' => $u['name'], 'email' => $u['email'], 'affiliation' => '', 'bio' => '']]; $errs = [];
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check(); $in = $_POST;
        foreach (['title', 'subtitle', 'isbn', 'edition', 'language', 'abstract', 'keywords', 'license', 'author_notes', 'publication_date'] as $k) $d[$k] = trim((string)($in[$k] ?? ''));
        $d['abstract'] = clean_html($d['abstract']); $d['entry_mode'] = ($in['entry_mode'] ?? '') === 'chapters' ? 'chapters' : 'complete';
        foreach (['category_id', 'subject_id', 'book_type_id'] as $k) $d[$k] = (int)($in[$k] ?? 0);
        $crows = []; foreach (($in['c_name'] ?? []) as $i => $nm) if (trim($nm) !== '') $crows[] = ['role' => ($in['c_role'][$i] ?? '') === 'editor' ? 'editor' : 'author', 'name' => trim($nm), 'email' => trim($in['c_email'][$i] ?? ''), 'affiliation' => trim($in['c_aff'][$i] ?? ''), 'bio' => trim($in['c_bio'][$i] ?? '')];
        if ($d['title'] === '') $errs[] = 'Title is required.';
        if ($d['isbn'] !== '') { if (!isbn_valid($d['isbn'])) $errs[] = 'The ISBN you entered is not valid.'; else { $d['isbn'] = isbn_clean($d['isbn']); if (one('SELECT id FROM books WHERE isbn = ? AND id <> ?', [$d['isbn'], $id])) $errs[] = 'This ISBN already exists in our system.'; } }
        $type = one('SELECT * FROM book_types WHERE id = ?', [$d['book_type_id']]); if (!$type) $errs[] = 'Select a book type.';
        if (!$type || !$type['is_edited']) $d['entry_mode'] = 'complete';
        if (!one('SELECT id FROM subjects WHERE id = ? AND category_id = ?', [$d['subject_id'], $d['category_id']])) $errs[] = 'Select a category and a matching subject.';
        if (!in_array($d['license'], LICENSES, true)) $errs[] = 'Invalid licence.';
        if (!$crows) $errs[] = 'Add at least one author or editor.';
        elseif ($type && $type['is_edited'] && !array_filter($crows, fn($c) => $c['role'] === 'editor')) $errs[] = 'This book type needs at least one editor.';
        foreach ($crows as $c) if ($c['email'] !== '' && !filter_var($c['email'], FILTER_VALIDATE_EMAIL)) $errs[] = 'Invalid email for ' . $c['name'] . '.';
        if (empty($in['confirm'])) $errs[] = 'Please confirm the copyright declaration.';
        $ce = $pe = null; $cover = save_upload('cover', ['jpg', 'jpeg', 'png', 'webp'], ROOT . '/uploads/covers', 15 * 1048576, $ce); if ($ce) $errs[] = 'Cover: ' . $ce;
        $pdf = save_upload('pdf', ['pdf'], ROOT . '/storage/pdfs', 300 * 1048576, $pe); if ($pe) $errs[] = 'Manuscript: ' . $pe;
        if (!$errs && $d['entry_mode'] !== 'chapters' && !$pdf && !($b && $b['pdf_path'])) $errs[] = 'Upload your manuscript as a PDF.';
        if ($errs) { if ($cover) @unlink(ROOT . '/uploads/covers/' . $cover); if ($pdf) @unlink(ROOT . '/storage/pdfs/' . $pdf); }
        else {
            global $PDO; $PDO->beginTransaction();
            try {
                $f = [$d['title'], $d['subtitle'] ?: null, $d['isbn'] ?: null, $d['publication_date'] ?: null, $d['edition'] ?: null, $d['language'] ?: 'English', $d['abstract'] ?: null, $d['keywords'] ?: null, $d['category_id'], $d['subject_id'], $d['book_type_id'], $d['license'], $d['author_notes'] ?: null];
                if ($b) q("UPDATE books SET title=?,subtitle=?,isbn=?,publication_date=?,edition=?,language=?,abstract=?,keywords=?,category_id=?,subject_id=?,book_type_id=?,license=?,author_notes=?,copyright_confirmed=1,status='submitted' WHERE id=?", [...$f, $id]);
                else { q("INSERT INTO books (title,subtitle,isbn,publication_date,edition,language,abstract,keywords,category_id,subject_id,book_type_id,license,author_notes,copyright_confirmed,submitted_by,submission_source,publisher_name,slug,status) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,1,?,'online',?,?,'submitted')", [...$f, $u['id'], setting('publisher_name'), next_slug('books', 'books')]); $id = last_id(); }
                q('UPDATE books SET entry_mode = ? WHERE id = ?', [$d['entry_mode'], $id]);
                if ($cover) { $tn = pathinfo($cover, PATHINFO_FILENAME) . '.jpg'; $th = make_thumb(ROOT . '/uploads/covers/' . $cover, ROOT . '/uploads/thumbs/' . $tn) ? $tn : null; q('UPDATE books SET cover_path=?, thumb_path=? WHERE id=?', [$cover, $th, $id]); }
                if ($pdf) q('UPDATE books SET pdf_path=?, page_count=? WHERE id=?', [$pdf, pdf_page_count(ROOT . '/storage/pdfs/' . $pdf), $id]);
                q('DELETE FROM contributors WHERE book_id = ?', [$id]);
                foreach ($crows as $i => $c) q('INSERT INTO contributors (book_id,role,name,email,affiliation,bio,sort_order) VALUES (?,?,?,?,?,?,?)', [$id, $c['role'], $c['name'], $c['email'] ?: null, $c['affiliation'] ?: null, $c['bio'] ?: null, $i]);
                $PDO->commit();
            } catch (Throwable $ex) { $PDO->rollBack(); if ($cover) @unlink(ROOT . '/uploads/covers/' . $cover); if ($pdf) @unlink(ROOT . '/storage/pdfs/' . $pdf); $errs[] = 'Could not save your submission. Please try again.'; }
            if (!$errs) {
                if ($b && $cover) { if ($b['cover_path']) @unlink(ROOT . '/uploads/covers/' . basename($b['cover_path'])); if ($b['thumb_path']) @unlink(ROOT . '/uploads/thumbs/' . basename($b['thumb_path'])); }
                if ($b && $pdf && $b['pdf_path']) @unlink(ROOT . '/storage/pdfs/' . basename($b['pdf_path']));
                $nb = one('SELECT * FROM books WHERE id = ?', [$id]);
                notify('submission_received', $u['email'], ['name' => $u['name'], 'title' => $d['title'], 'url' => site_url('account')]);
                notify_admin(($b ? 'Resubmitted: ' : 'New submission: ') . $d['title'], 'From ' . $u['name'] . ' <' . $u['email'] . '>', site_url('admin/books/edit/' . $id));
                flash($b ? 'Your revised submission was sent.' : 'Submission received. We have emailed you a confirmation.' . ($d['entry_mode'] === 'chapters' && !$b ? ' Now add your chapters.' : '')); redirect($d['entry_mode'] === 'chapters' && !$b ? 'account/chapters/' . $id . '?c=new' : 'account');
            }
        }
    }
    $sel = fn($a, $c) => (string)$a === (string)$c ? ' selected' : '';
    acct_start($id ? 'Edit submission' : 'Submit a book'); echo '<h1>' . ($id ? 'Edit submission' : 'Submit a book') . '</h1>';
    foreach ($errs as $x) echo '<div class="flash err">' . e($x) . '</div>';
    echo '<form method="post" enctype="multipart/form-data" id="authform">' . csrf_field() . '<div class="panel"><h3>Book details</h3><div class="fld"><label>Title *</label><input name="title" required value="' . e($d['title']) . '"></div><div class="fld"><label>Subtitle</label><input name="subtitle" value="' . e($d['subtitle']) . '"></div>';
    echo '<div class="row3"><div class="fld"><label>Book type *</label><select name="book_type_id" required><option value="">Select…</option>'; foreach ($types as $t) echo '<option value="' . $t['id'] . '" data-edited="' . (int)$t['is_edited'] . '"' . $sel($d['book_type_id'], $t['id']) . '>' . e($t['name']) . '</option>'; echo '</select></div>';
    echo '<div class="fld"><label>Category *</label><select name="category_id" id="cat" required><option value="">Select…</option>'; foreach ($cats as $c) echo '<option value="' . $c['id'] . '"' . $sel($d['category_id'], $c['id']) . '>' . e($c['name']) . '</option>'; echo '</select></div>';
    echo '<div class="fld"><label>Subject *</label><select name="subject_id" id="sub" required><option value="">Select…</option>'; foreach ($subs as $s) echo '<option value="' . $s['id'] . '" data-cat="' . $s['category_id'] . '"' . $sel($d['subject_id'], $s['id']) . '>' . e($s['name']) . '</option>'; echo '</select></div></div>';
    echo '<div class="row3"><div class="fld"><label>ISBN (if you already have one)</label><input name="isbn" value="' . e($d['isbn']) . '"><span class="hint">Mandatory before publication; we can assign one.</span></div><div class="fld"><label>Edition</label><input name="edition" value="' . e($d['edition']) . '"></div><div class="fld"><label>Language</label><input name="language" value="' . e($d['language']) . '"></div></div>';
    echo '<div class="fld"><label>Keywords (comma separated)</label><input name="keywords" value="' . e($d['keywords']) . '"></div>' . rte_field('abstract', 'Abstract', $d['abstract']);
    echo '<div class="fld"><label>Preferred licence</label><select name="license">'; foreach (LICENSES as $l) echo '<option' . $sel($d['license'], $l) . '>' . e($l) . '</option>'; echo '</select></div></div>';
    echo '<div class="panel" id="modepanel" style="display:none"><h3>How do you want to submit this edited book?</h3><div class="modebox"><label><input type="radio" name="entry_mode" value="complete"' . (($d['entry_mode'] ?? 'complete') !== 'chapters' ? ' checked' : '') . '><b>Submit the complete book</b><br><small>Upload one manuscript PDF for the whole book.</small></label><label><input type="radio" name="entry_mode" value="chapters"' . (($d['entry_mode'] ?? '') === 'chapters' ? ' checked' : '') . '><b>Submit individual chapters</b><br><small>Save the book details, then fill in a full form for each chapter (authors, affiliations, emails, abstract, keywords…).</small></label></div></div>';
    echo '<div class="panel"><h3>Authors &amp; editors</h3><div id="crows">'; foreach ($crows as $c) echo crow_html($c); echo '</div><button type="button" class="btn sm ghost" onclick="addRow()">+ Add person</button></div>';
    echo '<div class="panel"><h3>Files</h3><div class="row2"><div class="fld"><label>Manuscript (PDF) — required unless you submit chapter by chapter</label><input type="file" name="pdf" accept="application/pdf">' . ($d['pdf_path'] ? '<span class="hint">Manuscript uploaded. Choose a new PDF to replace it.</span>' : '') . '</div><div class="fld"><label>Cover image (2:3, 1200×1800 recommended)</label>' . ($d['cover_path'] ? '<img src="' . e(cover_url($d)) . '" width="72" style="border-radius:4px;display:block;margin-bottom:6px" alt="Current cover">' : '') . '<input type="file" name="cover" accept="image/jpeg,image/png,image/webp">' . ($d['cover_path'] ? '<span class="hint">Choose a new image to change the cover.</span>' : '') . '</div></div>';
    echo '<div class="fld"><label>Message to the publisher</label><textarea name="author_notes" rows="3">' . e($d['author_notes']) . '</textarea></div><label><input type="checkbox" name="confirm" value="1" style="width:auto"' . ($b ? ' checked' : '') . '> I confirm this is my original work, I hold the rights to submit it, and I agree to the publisher\'s terms. *</label></div>';
    echo '<button class="btn">' . ($id ? 'Resubmit' : 'Submit book') . '</button></form>' . code_panel('authform') . '<template id="tpl">' . crow_html(['role' => 'author', 'name' => '', 'email' => '', 'affiliation' => '', 'bio' => '']) . '</template>';
    echo '<script>(function(){var t=document.querySelector("[name=book_type_id]"),m=document.getElementById("modepanel");function f(){var o=t.options[t.selectedIndex];m.style.display=o&&o.dataset.edited==="1"?"block":"none"}t.onchange=f;f();})();</script>';
    echo '<script>const cat=document.getElementById("cat"),sub=document.getElementById("sub");function fs(){[...sub.options].forEach(o=>{if(!o.dataset.cat)return;const ok=o.dataset.cat===cat.value;o.hidden=!ok;o.disabled=!ok;});if(sub.selectedOptions[0]&&sub.selectedOptions[0].disabled)sub.value="";}cat.onchange=fs;fs();function addRow(){document.getElementById("crows").appendChild(document.getElementById("tpl").content.cloneNode(true));}document.addEventListener("click",e=>{if(e.target.matches(".rm"))e.target.closest(".crow").remove();});</script>';
    acct_end();
}
