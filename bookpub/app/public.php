<?php
function pub_home(): void {
    $featured = all(BOOK_SELECT . " WHERE b.status='published' AND b.featured=1 ORDER BY b.published_at DESC LIMIT 6");
    $latest = all(BOOK_SELECT . " WHERE b.status='published' ORDER BY b.published_at DESC, b.id DESC LIMIT " . min(24, max(6, per_page_default(false))));
    $cats = visible_categories(); $types = visible_types();
    page_start('', ['description' => setting('home_hero_text')]);
    $img = setting('hero_image'); $ov = max(0, min(90, (int)setting('hero_overlay', '55'))) / 100;
    echo '<div class="hero h-' . e(setting('hero_height', 'normal')) . ($img ? ' has-img' : '') . (setting('hero_align') === 'center' ? ' center' : '') . '" style="--ov:' . $ov . ($img ? ';background-image:url(\'' . e(url('media/site/' . $img)) . '\')' : '') . '"><div class="wrap">' . (setting('home_hero_title') !== '' ? '<h1>' . e(setting('home_hero_title')) . '</h1>' : '') . (setting('home_hero_text') !== '' ? '<p>' . e(setting('home_hero_text')) . '</p>' : '') . '';
    if (setting('hero_btn_text')) echo '<a class="btn" href="' . e(preg_match('~^https?:~', setting('hero_btn_url')) ? setting('hero_btn_url') : url(ltrim(setting('hero_btn_url', '/catalogue'), '/'))) . '">' . e(setting('hero_btn_text')) . '</a>';
    echo '</div></div>';
    $banners = all('SELECT * FROM banners WHERE active = 1 ORDER BY sort_order, id');
    if ($banners) {
        echo '<div class="bslider" id="bs" aria-roledescription="carousel">';
        foreach ($banners as $i => $bn) {
            $tag = $bn['link_url'] ? 'a href="' . e(preg_match('~^https?:~', $bn['link_url']) ? $bn['link_url'] : url(ltrim($bn['link_url'], '/'))) . '"' : 'div';
            echo '<' . $tag . ' class="bslide' . ($i === 0 ? ' on' : '') . '"><img src="' . e(url('media/site/' . $bn['image'])) . '" alt="' . e($bn['alt'] ?: $bn['title']) . '"' . ($i ? ' loading="lazy"' : '') . '>' . ($bn['title'] ? '<div class="bcap">' . e($bn['title']) . '</div>' : '') . '</' . ($bn['link_url'] ? 'a' : 'div') . '>';
        }
        if (count($banners) > 1) {
            echo '<button class="bnav p" aria-label="Previous banner">‹</button><button class="bnav n" aria-label="Next banner">›</button><div class="bdots">' . str_repeat('<button aria-label="Banner"></button>', count($banners)) . '</div>';
            echo '<script>(function(){var r=document.getElementById("bs"),s=r.querySelectorAll(".bslide"),d=r.querySelectorAll(".bdots button"),i=0,t;function go(n){s[i].classList.remove("on");d[i].classList.remove("on");i=(n+s.length)%s.length;s[i].classList.add("on");d[i].classList.add("on")}function run(){clearInterval(t);t=setInterval(function(){go(i+1)},5000)}d.forEach(function(b,k){b.onclick=function(){go(k);run()}});d[0].classList.add("on");r.querySelector(".p").onclick=function(){go(i-1);run()};r.querySelector(".n").onclick=function(){go(i+1);run()};run()})();</script>';
        }
        echo '</div>';
    }
    if ($featured) { echo '<section class="blk"><div class="wrap"><div class="sec-h"><h2>Featured Books</h2></div><div class="' . book_grid_class() . '">'; foreach ($featured as $b) book_card($b); echo '</div></div></section>'; }
    $aside = journals_aside();
    if ($latest || $aside) {
        echo '<section class="blk"><div class="wrap' . ($aside ? ' with-aside' : '') . '"><div class="home-main">';
        if ($latest) { echo '<div class="sec-h"><h2>Latest Publications</h2><a href="' . url('catalogue') . '">View all →</a></div><div class="' . book_grid_class() . '">'; foreach ($latest as $b) book_card($b); echo '</div>'; }
        echo '</div>' . $aside . '</div></section>';
    }
    if ($cats) {
        echo '<section class="blk"><div class="wrap"><div class="sec-h"><h2>Browse by Category</h2></div><div class="cats">';
        foreach ($cats as $c) echo '<a href="' . url('catalogue?category=' . $c['slug']) . '"><h3 style="margin:0">' . e($c['name']) . '</h3><small>' . (int)$c['n'] . ' book' . ((int)$c['n'] === 1 ? '' : 's') . '</small></a>';
        echo '</div></div></section>';
    }
    if ($types) {
        echo '<section class="blk"><div class="wrap"><div class="sec-h"><h2>Browse by Book Type</h2></div><div>';
        foreach ($types as $t) echo '<a class="tag type-pill" href="' . url('catalogue?type=' . $t['slug']) . '">' . e($t['name']) . ' (' . (int)$t['n'] . ')</a>';
        echo '</div></div></section>';
    }
    page_end();
}

function pub_catalogue(): void {
    foreach (['category' => 'category', 'subject' => 'subject', 'type' => 'type'] as $k => $sc) if (!empty($_GET[$k]) && is_string($_GET[$k]) && ($a = slug_alias($sc, $_GET[$k]))) $_GET[$k] = $a;
    $w = ["b.status='published'"]; $p = [];
    $qs = trim((string)($_GET['q'] ?? ''));
    if ($qs !== '') {
        $like = '%' . $qs . '%';
        $conds = ['b.title LIKE ?', 'b.subtitle LIKE ?', 'b.keywords LIKE ?', 'b.abstract LIKE ?', 'EXISTS (SELECT 1 FROM contributors x WHERE x.book_id=b.id AND x.name LIKE ?)'];
        array_push($p, $like, $like, $like, $like, $like);
        if (isbn_clean($qs) !== '') { $conds[] = 'b.isbn LIKE ?'; $p[] = '%' . isbn_clean($qs) . '%'; }
        $w[] = '(' . implode(' OR ', $conds) . ')';
    }
    foreach (['category' => 'c.slug', 'subject' => 's.slug', 'type' => 't.slug'] as $k => $col)
        if (!empty($_GET[$k])) { $w[] = "$col = ?"; $p[] = (string)$_GET[$k]; }
    if (!empty($_GET['language'])) { $w[] = 'b.language = ?'; $p[] = (string)$_GET['language']; }
    if (!empty($_GET['year']) && ctype_digit((string)$_GET['year'])) { $w[] = 'YEAR(b.publication_date) = ?'; $p[] = (int)$_GET['year']; }
    if (!empty($_GET['access']) && isset(ACCESS[$_GET['access']])) { $w[] = 'b.access_mode = ?'; $p[] = $_GET['access']; }
    $order = match ($_GET['sort'] ?? '') { 'title' => 'b.title ASC', 'oldest' => 'b.publication_date ASC', default => 'b.published_at DESC' };
    $where = implode(' AND ', $w);
    $per = per_page(false);
    $total = (int)one('SELECT COUNT(*) n FROM books b JOIN categories c ON c.id=b.category_id JOIN subjects s ON s.id=b.subject_id JOIN book_types t ON t.id=b.book_type_id WHERE ' . $where, $p)['n'];
    $pg = paginate($total, $per);
    $books = all(BOOK_SELECT . " WHERE $where ORDER BY $order, b.id DESC LIMIT {$pg['per']} OFFSET {$pg['offset']}", $p);
    $selC = (string)($_GET['category'] ?? ''); $selS = (string)($_GET['subject'] ?? ''); $selT = (string)($_GET['type'] ?? '');
    $cats = visible_categories(); $types = visible_types();
    $subs = visible_subjects();
    $accessPresent = array_column(all("SELECT DISTINCT access_mode FROM books WHERE status = 'published'"), 'access_mode');
    $langs = array_column(all("SELECT DISTINCT language FROM books WHERE status='published' ORDER BY language"), 'language');
    $years = array_column(all("SELECT DISTINCT YEAR(publication_date) y FROM books WHERE status='published' AND publication_date IS NOT NULL ORDER BY y DESC"), 'y');
    $sel = fn($k, $v) => (($_GET[$k] ?? '') === (string)$v) ? ' selected' : '';
    $robots = array_filter($_GET) ? '<meta name="robots" content="noindex,follow">' : '';
    page_start('Book Catalogue', ['description' => 'Browse published books by category, subject and book type.', 'canonical' => site_url('catalogue'), 'extra_head' => $robots]);
    $opt = function (string $name, string $label, array $items, callable $val, callable $txt) use ($sel) {
        if (!$items) return;
        echo '<label>' . e($label) . '</label><select name="' . $name . '"><option value="">All</option>';
        foreach ($items as $it) echo '<option value="' . e($val($it)) . '"' . $sel($name, $val($it)) . '>' . e($txt($it)) . '</option>';
        echo '</select>';
    };
    echo '<div class="wrap" style="padding-top:28px"><h1>Book Catalogue</h1><div class="layout"><div><form class="filters" method="get"><label>Search</label><input name="q" value="' . e($qs) . '" placeholder="Title, author, ISBN…">';
    $opt('category', 'Category', $cats, fn($c) => $c['slug'], fn($c) => $c['name']);
    $opt('subject', 'Subject', $subs, fn($s) => $s['slug'], fn($s) => $s['name'] . ' — ' . $s['cname']);
    $opt('type', 'Book type', $types, fn($t) => $t['slug'], fn($t) => $t['name']);
    $opt('language', 'Language', $langs, fn($l) => $l, fn($l) => $l);
    $opt('year', 'Year', $years, fn($y) => (string)$y, fn($y) => (string)$y);
    $opt('access', 'Access', array_values(array_intersect(array_keys(ACCESS), $accessPresent)), fn($k) => $k, fn($k) => ACCESS[$k]);
    echo '<label>Sort</label><select name="sort"><option value="">Newest</option><option value="oldest"' . $sel('sort', 'oldest') . '>Oldest</option><option value="title"' . $sel('sort', 'title') . '>Title A–Z</option></select>';
    echo '<p><button class="btn alt" style="width:100%">Apply filters</button></p><a href="' . url('catalogue') . '">Reset</a></form>' . journals_aside(true) . '</div><div>';
    echo '<p>' . $total . ' book' . ($total === 1 ? '' : 's') . ' found</p>';
    if (!$books) echo '<div class="prose">No books match your search.</div>';
    echo '<div class="' . book_grid_class() . '">'; foreach ($books as $b) book_card($b); echo '</div>' . pager_html($pg);
    echo '</div></div></div>'; page_end();
}

function pub_book(string $slug): void {
    $b = one(BOOK_SELECT . " WHERE b.slug = ? AND b.status='published'", [$slug]);
    if (!$b) { pub_404(); return; }
    $auth = contributors((int)$b['id'], 'author'); $eds = contributors((int)$b['id'], 'editor'); $edited = (bool)$b['is_edited'];
    $byline = $edited ? $eds : ($auth ?: $eds);
    $canon = site_url('book/' . $b['slug']);
    $img = str_starts_with(cover_url($b, false), 'http') ? cover_url($b, false) : site_url(substr(cover_url($b, false), strlen(BASE) + 1));
    $person = fn($c) => array_filter(['@type' => 'Person', 'name' => $c['name'], 'email' => null, 'affiliation' => $c['affiliation'] ? ['@type' => 'Organization', 'name' => $c['affiliation']] : null]);
    $ld = array_filter([
        '@context' => 'https://schema.org', '@type' => 'Book', '@id' => $canon, 'url' => $canon, 'name' => $b['title'], 'alternativeHeadline' => $b['subtitle'],
        'isbn' => isbn_clean((string)$b['isbn']), 'bookEdition' => $b['edition'], 'inLanguage' => $b['language'], 'genre' => $b['type_name'],
        'description' => rich_text($b['abstract']), 'keywords' => $b['keywords'], 'image' => $img, 'datePublished' => $b['publication_date'], 'numberOfPages' => $b['page_count'] ?: null,
        'author' => $edited ? null : (array_map($person, $auth) ?: null), 'editor' => array_map($person, $eds) ?: null,
        'publisher' => ['@type' => 'Organization', 'name' => $b['publisher_name'] ?: setting('publisher_name')],
        'copyrightHolder' => ['@type' => 'Organization', 'name' => trim((string)$b['copyright_holder']) ?: ($b['publisher_name'] ?: setting('publisher_name'))],
        'copyrightYear' => $b['publication_date'] ? (int)substr($b['publication_date'], 0, 4) : null,
        'license' => license_url($b['license']), 'isAccessibleForFree' => $b['access_mode'] === 'open',
        'sameAs' => $b['doi'] ? doi_link($b['doi']) : null,
    ], fn($v) => $v !== null && $v !== '' && $v !== []);
    if ($b['doi']) $ld['identifier'] = ['@type' => 'PropertyValue', 'propertyID' => 'DOI', 'value' => $b['doi']];
    $m = function (string $n, ?string $v) { return $v === null || $v === '' ? '' : '<meta name="' . $n . '" content="' . e($v) . '">'; };
    $head = '<script type="application/ld+json">' . json_encode($ld, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) . '</script>';
    $head .= $m('citation_title', $b['title']);
    foreach ($byline as $c) $head .= $m('citation_author', $c['name']) . $m('citation_author_institution', $c['affiliation']);
    $head .= $m('citation_publication_date', $b['publication_date'] ? str_replace('-', '/', $b['publication_date']) : null) . $m('citation_isbn', isbn_clean((string)$b['isbn']))
        . $m('citation_doi', $b['doi']) . $m('citation_publisher', $b['publisher_name'] ?: setting('publisher_name')) . $m('citation_language', $b['language'])
        . $m('citation_keywords', $b['keywords']) . $m('citation_abstract_html_url', $canon);
    if ($b['access_mode'] === 'open' && $b['pdf_path']) $head .= $m('citation_pdf_url', site_url('download/' . $b['slug']));
    $pgch = paginate((int)one('SELECT COUNT(*) n FROM chapters WHERE book_id = ?', [$b['id']])['n'], max(20, per_page(false, 'ch')), 'ch');
    $chs = all("SELECT * FROM chapters WHERE book_id = ? ORDER BY sort_order, id LIMIT {$pgch['per']} OFFSET {$pgch['offset']}", [$b['id']]);
    if ($b['isbn']) $head .= '<meta property="book:isbn" content="' . e(isbn_clean($b['isbn'])) . '">';
    $head .= dc_tags(meta_book($b));
    page_start($b['title'], ['description' => rich_text($b['abstract']) ?: $b['title'], 'canonical' => $canon, 'image' => $img, 'og_type' => 'book', 'extra_head' => $head]);
    echo '<div class="wrap"><div class="book"><div class="cvb"><img src="' . e(cover_url($b, false)) . '" alt="Cover of ' . e($b['title']) . '"></div><div>';
    echo '<div><a class="tag" href="' . url('catalogue?type=' . $b['type_slug']) . '">' . e($b['type_name']) . '</a><a class="tag gold" href="' . url('catalogue?category=' . $b['category_slug']) . '">' . e($b['category_name']) . '</a><a class="tag" href="' . url('catalogue?subject=' . $b['subject_slug']) . '">' . e($b['subject_name']) . '</a><span class="tag">' . e(ACCESS[$b['access_mode']]) . '</span></div>';
    echo '<h1 style="margin:.4em 0 .1em">' . e($b['title']) . '</h1>'; if ($b['subtitle']) echo '<h3 style="margin:0;font-weight:400">' . e($b['subtitle']) . '</h3>';
    if (($nl = names_line((int)$b['id'])) !== '') echo '<p class="byline">' . ($edited ? 'Edited by ' : 'By ') . e(preg_replace('~ \(Eds?\.\)$~', '', $nl)) . '</p>';
    if ($b['isbn']) echo '<div class="isbn">ISBN: ' . e(isbn_pretty($b['isbn'])) . '</div>';
    if ($b['doi']) echo '<p>DOI: ' . doi_html($b['doi']) . '</p>';
    $u = current_user(); $acc = book_access($b, $u); $hasFile = (bool)$b['pdf_path'];
    ob_start();
    if ($hasFile && $b['access_mode'] === 'open') echo '<a class="btn" href="' . url('read/' . $b['slug']) . '">Read online</a><a class="btn ghost" href="' . url('download/' . $b['slug']) . '">Download PDF</a>';
    elseif ($hasFile && $b['access_mode'] === 'paid') {
        if ($acc['level'] === 'full') echo '<a class="btn" href="' . url('read/' . $b['slug']) . '">Read full book</a>';
        else { if ($b['preview_pdf_path']) echo '<a class="btn ghost" href="' . url('read/' . $b['slug']) . '">Read free preview (' . (int)$b['free_pages'] . ' pages)</a>';
            if (enabled_gateways($b['currency'])) echo $u ? '<form method="post" action="' . url('pay/' . $b['slug']) . '">' . csrf_field() . '<button class="btn">Buy full access — ' . e($b['currency'] . ' ' . number_format((float)$b['price'], 2)) . '</button></form>' : '<a class="btn" href="' . url('login') . '">Log in to buy — ' . e($b['currency'] . ' ' . number_format((float)$b['price'], 2)) . '</a>'; }
    } elseif ($hasFile && $b['access_mode'] === 'protected') echo '<a class="btn" href="' . url($u ? 'read/' . $b['slug'] : 'login') . '">' . ($u ? 'Read online (secure reader)' : 'Log in to read online') . '</a>';
    $act = ob_get_clean(); if (trim($act) !== '') echo '<div class="actions">' . $act . '</div>';
    if ($hasFile && $b['access_mode'] === 'protected') echo '<p class="hint">Read-only in a secure reader: download, print and copy are disabled.</p>';
    if (has_text($b['abstract'])) echo '<h3>Abstract</h3><div class="rich">' . rich($b['abstract']) . '</div>';
    if ($b['keywords']) { echo '<p><b>Keywords:</b> '; foreach (array_filter(array_map('trim', explode(',', $b['keywords']))) as $k) echo '<a class="tag" href="' . url('catalogue?q=' . urlencode($k)) . '">' . e($k) . '</a>'; echo '</p>'; }
    echo '<h3>Publication details</h3><table class="meta">';
    $row = fn($k, $v) => $v === null || $v === '' ? '' : '<tr><th>' . e($k) . '</th><td>' . $v . '</td></tr>';
    echo $row('Book type', e($b['type_name'])) . $row('Category', e($b['category_name'])) . $row('Subject', e($b['subject_name'])) . $row('Edition', e($b['edition']))
        . $row('Publication date', $b['publication_date'] ? e(date('j F Y', strtotime($b['publication_date']))) : '') . $row('Language', e($b['language']))
        . $row('Pages', $b['page_count'] ? (int)$b['page_count'] : '') . $row('Publisher', e(trim($b['publisher_name'] . ' ' . ($b['publisher_place'] ? '(' . $b['publisher_place'] . ')' : ''))))
        . $row('Copyright', e(copyright_line($b)));
    $lu = license_url($b['license']); echo $row('Licence', $lu ? '<a rel="license" href="' . e($lu) . '">' . e($b['license']) . '</a>' : e($b['license']));
    echo '</table>';
    if ($chs) {
        echo '<h3>Chapters (' . $pgch['total'] . ')</h3>';
        foreach ($chs as $c) { $pg = $c['page_start'] ? 'pp. ' . $c['page_start'] . ($c['page_end'] ? '–' . $c['page_end'] : '') : '';
            echo '<div class="chap"><h4><a href="' . url('book/' . $b['slug'] . '/chapter/' . $c['slug']) . '">' . e($c['title']) . '</a></h4><small>' . e(implode(', ', array_column(chapter_authors((int)$c['id']), 'name'))) . ($pg ? ' · ' . e($pg) : '') . ($c['doi'] ? ' · DOI ' . e($c['doi']) : '') . '</small></div>'; }
        echo pager_html($pgch);
    }
    foreach ($edited ? [['Editors', $eds]] : [['Authors', $auth], ['Editors', $eds]] as [$lab, $list]) if ($list) {
        echo '<h3>' . $lab . '</h3>';
        foreach ($list as $c) echo '<p><b>' . e($c['name']) . '</b>' . ($c['affiliation'] ? '<br><small>' . e($c['affiliation']) . '</small>' : '') . (has_text($c['bio']) ? '<br>' . nl2br(e(rich_text($c['bio']))) : '') . '</p>';
    }
    echo '</div></div></div>'; page_end();
}

function pub_page(string $slug): void {
    $pg = one('SELECT * FROM pages WHERE slug = ?', [$slug]); if (!$pg || !isset(pages_with_content()[$slug])) { pub_404(); return; }
    page_start($pg['title'], ['description' => $pg['meta_description'] ?: rich_text(preg_replace('~\[pay[^\]]*\]~', '', (string)$pg['content']))]);
    $body = charge_shortcodes((string)$pg['content']);
    if (setting('chargepay_autopage') === $slug && strpos((string)$pg['content'], '[pay') === false) $body .= '<div class="charge-cta">' . charge_buttons() . '</div>';
    echo '<div class="wrap" style="padding-top:28px"><h1>' . e($pg['title']) . '</h1><div class="prose">' . $body . '</div></div>'; page_end();
}

function pub_contact(): void {
    $err = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        $n = trim($_POST['name'] ?? ''); $em = trim($_POST['email'] ?? ''); $sj = trim($_POST['subject'] ?? ''); $bd = trim($_POST['body'] ?? '');
        if (!empty($_POST['website'])) redirect('contact');           // honeypot
        if ($n === '' || !filter_var($em, FILTER_VALIDATE_EMAIL) || $bd === '') $err = 'Please enter your name, a valid email and a message.';
        elseif (time() - ($_SESSION['last_msg'] ?? 0) < 30) $err = 'Please wait a moment before sending another message.';
        else {
            q('INSERT INTO messages (name,email,subject,body) VALUES (?,?,?,?)', [mb_substr($n, 0, 150), mb_substr($em, 0, 190), mb_substr($sj, 0, 250), mb_substr($bd, 0, 5000)]);
            $_SESSION['last_msg'] = time(); flash('Thank you — your message has been sent.'); redirect('contact');
        }
    }
    page_start('Contact Us');
    $pub = setting('publisher_name', setting('site_name')); $addr = setting('contact_address'); $tel = setting('contact_phone'); $mail = setting('contact_email');
    $info = ($pub !== '' ? '<div class="ci"><span class="ico">🏛</span><div><small>Publisher</small><b>' . e($pub) . '</b></div></div>' : '')
        . ($addr !== '' ? '<div class="ci"><span class="ico">📍</span><div><small>Address</small>' . nl2br(e($addr)) . '</div></div>' : '')
        . ($tel !== '' ? '<div class="ci"><span class="ico">☎</span><div><small>Contact number</small><a href="tel:' . e(preg_replace('~[^+0-9]~', '', $tel)) . '">' . e($tel) . '</a></div></div>' : '')
        . ($mail !== '' ? '<div class="ci"><span class="ico">✉</span><div><small>Email</small><a href="mailto:' . e($mail) . '">' . e($mail) . '</a></div></div>' : '');
    echo '<div class="wrap" style="padding-top:28px"><h1>Contact Us</h1><div class="' . ($info ? 'contact-grid' : '') . '">' . ($info ? '<aside class="prose cinfo"><h3 style="margin-top:0">Get in touch</h3>' . $info . '</aside>' : '') . '<div class="prose" style="' . ($info ? '' : 'max-width:720px') . '">';
    if ($err) echo '<div class="flash err">' . e($err) . '</div>';
    echo '<form method="post">' . csrf_field() . '<div style="display:none"><input name="website" tabindex="-1" autocomplete="off"></div>';
    echo '<div class="row2"><div class="fld"><label>Name</label><input name="name" required value="' . e($_POST['name'] ?? '') . '"></div><div class="fld"><label>Email</label><input type="email" name="email" required value="' . e($_POST['email'] ?? '') . '"></div></div>';
    echo '<div class="fld"><label>Subject</label><input name="subject" value="' . e($_POST['subject'] ?? '') . '"></div><div class="fld"><label>Message</label><textarea name="body" required>' . e($_POST['body'] ?? '') . '</textarea></div><button class="btn">Send message</button></form></div></div></div>';
    page_end();
}

function pub_download(string $slug): void {
    $b = one("SELECT * FROM books WHERE slug = ? AND status='published' AND access_mode='open'", [$slug]);
    $file = $b && $b['pdf_path'] ? ROOT . '/storage/pdfs/' . basename($b['pdf_path']) : '';
    if (!$file || !is_file($file)) { pub_404(); return; }
    header('Content-Type: application/pdf'); header('Content-Length: ' . filesize($file));
    header('Content-Disposition: attachment; filename="' . $b['slug'] . '.pdf"'); header('X-Content-Type-Options: nosniff');
    readfile($file); exit;
}

function sitemap_xml(): string {
    $opt = fn($k, $d = '1') => setting($k, $d) === '1';
    $freq = in_array(setting('sitemap_changefreq'), ['daily', 'weekly', 'monthly', 'yearly'], true) ? setting('sitemap_changefreq') : 'weekly';
    $u = function ($loc, $mod = null, $pri = null) use ($freq) { return '<url><loc>' . e($loc) . '</loc>' . ($mod ? '<lastmod>' . date('c', strtotime($mod)) . '</lastmod>' : '') . '<changefreq>' . $freq . '</changefreq>' . ($pri ? '<priority>' . $pri . '</priority>' : '') . '</url>'; };
    $x = '<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
    $x .= $u(site_url(), null, '1.0');
    if ((int)one("SELECT COUNT(*) n FROM books WHERE status = 'published'")['n']) $x .= $u(site_url('catalogue'), null, '0.9');
    $x .= $u(site_url('contact'), null, '0.3');
    if ($opt('sitemap_pages')) foreach (pages_with_content() as $slug => $_) $x .= $u(site_url('page/' . $slug), null, '0.5');
    foreach (all("SELECT slug, updated_at FROM books WHERE status = 'published' ORDER BY id") as $b) $x .= $u(site_url('book/' . $b['slug']), $b['updated_at'], '0.8');
    if ($opt('sitemap_chapters')) foreach (all("SELECT b.slug bs, c.slug cs, b.updated_at FROM chapters c JOIN books b ON b.id = c.book_id WHERE b.status = 'published' ORDER BY c.id") as $c) $x .= $u(site_url('book/' . $c['bs'] . '/chapter/' . $c['cs']), $c['updated_at'], '0.6');
    return $x . '</urlset>';
}
function pub_sitemap(): void { header('Content-Type: application/xml; charset=utf-8'); echo sitemap_xml(); exit; }

function pub_404(): void { http_response_code(404); page_start('Page not found'); echo '<div class="wrap" style="padding:60px 20px"><h1>Page not found</h1><p><a href="' . url() . '">Return home</a></p></div>'; page_end(); }
