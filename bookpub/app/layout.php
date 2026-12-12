<?php
const HEAD_FONTS = ['Playfair Display', 'Merriweather', 'Lora', 'Cormorant Garamond', 'Libre Baskerville'];
const BODY_FONTS = ['Source Sans 3', 'Inter', 'Open Sans', 'Lato', 'Roboto'];

function hex_ok(?string $c): bool { return (bool)preg_match('~^#[0-9a-f]{6}$~i', (string)$c); }
/** Mixes a #rrggbb colour with black (negative $amt) or white (positive $amt). */
function shade(string $hex, float $amt): string {
    $o = '#'; foreach ([1, 3, 5] as $i) { $c = hexdec(substr($hex, $i, 2)); $c = (int)round($amt < 0 ? $c * (1 + $amt) : $c + (255 - $c) * $amt); $o .= str_pad(dechex(max(0, min(255, $c))), 2, '0', STR_PAD_LEFT); }
    return $o;
}
function bar_color_defaults(): array {
    $c1 = hex_ok(setting('color_primary')) ? setting('color_primary') : '#14365d';
    return ['color_header_bg' => $c1, 'color_header_text' => '#ffffff', 'color_menu_bg' => shade($c1, -0.3), 'color_menu_text' => '#ffffff', 'color_topbar_bg' => shade($c1, -0.45), 'color_topbar_text' => '#e8eef7', 'color_footer_bg' => shade($c1, -0.42), 'color_footer_text' => '#cfd8e6'];
}
function theme_css(): string {
    $c1 = hex_ok(setting('color_primary')) ? setting('color_primary') : '#14365d';
    $c2 = hex_ok(setting('color_secondary')) ? setting('color_secondary') : '#b8862b';
    $hf = in_array(setting('heading_font'), HEAD_FONTS, true) ? setting('heading_font') : HEAD_FONTS[0];
    $bf = in_array(setting('body_font'), BODY_FONTS, true) ? setting('body_font') : BODY_FONTS[0];
    $css = ":root{--c1:$c1;--c2:$c2;--hf:'$hf',Georgia,serif;--bf:'$bf',system-ui,sans-serif";
    foreach (bar_color_defaults() as $k => $def) $css .= ';--' . ['color_header_bg' => 'hbg', 'color_header_text' => 'htx', 'color_menu_bg' => 'mbg', 'color_menu_text' => 'mtx', 'color_topbar_bg' => 'tbg', 'color_topbar_text' => 'ttx', 'color_footer_bg' => 'fbg', 'color_footer_text' => 'ftx'][$k] . ':' . (hex_ok(setting($k)) ? setting($k) : $def);
    return $css . '}';
}
function fonts_link(): string {
    $hf = in_array(setting('heading_font'), HEAD_FONTS, true) ? setting('heading_font') : HEAD_FONTS[0];
    $bf = in_array(setting('body_font'), BODY_FONTS, true) ? setting('body_font') : BODY_FONTS[0];
    return 'https://fonts.googleapis.com/css2?family=' . str_replace(' ', '+', $hf) . ':wght@600;700&family=' . str_replace(' ', '+', $bf) . ':wght@400;600;700&display=swap';
}
function favicon_tags(): string {
    $f = setting('favicon'); $path = ROOT . '/uploads/site/' . basename($f);
    if ($f === '' || !is_file($path)) return '';
    $ext = strtolower(pathinfo($f, PATHINFO_EXTENSION)); $type = ['ico' => 'image/x-icon', 'png' => 'image/png', 'webp' => 'image/webp'][$ext] ?? 'image/jpeg';
    $href = e(url('media/site/' . $f) . '&v=' . filemtime($path));
    return '<link rel="icon" type="' . $type . '" href="' . $href . '"><link rel="shortcut icon" href="' . $href . '">' . ($ext === 'png' ? '<link rel="apple-touch-icon" href="' . $href . '">' : '');
}
function head_common(string $title): void {
    echo '<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . e($title) . '</title>' . favicon_tags();
    echo '<link rel="stylesheet" href="' . e(fonts_link()) . '"><link rel="stylesheet" href="' . url('assets/style.css') . '?v=1"><style>' . theme_css() . '</style>';
    // if an image cannot be loaded directly (permissions / moved hosting), load it once through PHP instead
    echo '<script>document.addEventListener("error",function(e){var t=e.target;if(t&&t.tagName==="IMG"&&!t.getAttribute("data-fb")){var m=(t.getAttribute("src")||"").match(/\/uploads\/(covers|thumbs|site)\/([^\/?#]+)/);if(m){t.setAttribute("data-fb","1");t.src=' . json_encode(BASE . '/index.php?media=') . '+encodeURIComponent(m[1]+"/"+m[2]);}}},true);</script>';
}

/** $o: description, canonical, image, og_type, extra_head (raw trusted HTML) */
function page_start(string $title, array $o = []): void {
    $site = setting('site_name', 'Publisher');
    $full = $title === '' ? $site : "$title | $site";
    $canon = $o['canonical'] ?? site_url(ltrim(substr((string)parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), strlen(BASE)), '/'));
    $desc = $o['description'] ?? setting('tagline');
    echo '<!doctype html><html lang="en"><head>'; head_common($full);
    echo '<meta name="description" content="' . e(mb_substr(trim(strip_tags($desc)), 0, 300)) . '"><link rel="canonical" href="' . e($canon) . '">';
    echo '<meta property="og:site_name" content="' . e($site) . '"><meta property="og:title" content="' . e($title ?: $site) . '"><meta property="og:description" content="' . e(mb_substr(trim(strip_tags($desc)), 0, 300)) . '">';
    echo '<meta property="og:type" content="' . e($o['og_type'] ?? 'website') . '"><meta property="og:url" content="' . e($canon) . '">';
    if (!empty($o['image'])) echo '<meta property="og:image" content="' . e($o['image']) . '"><meta name="twitter:card" content="summary_large_image">';
    echo $o['extra_head'] ?? '';
    $u = current_user(); $site = setting('site_name');
    echo '</head><body><a class="skip" href="#main">Skip to content</a>';
    echo '<div class="topbar"><div class="wrap topbar-in"><div class="topbar-l">';
    if (setting('contact_email')) echo '<a href="mailto:' . e(setting('contact_email')) . '">✉ ' . e(setting('contact_email')) . '</a>';
    if (setting('contact_phone')) echo '<span>☎ ' . e(setting('contact_phone')) . '</span>';
    echo '</div><div class="topbar-r">';
    if ($u) { echo '<a href="' . url($u['role'] === 'admin' ? 'admin' : 'account') . '">' . e($u['role'] === 'admin' ? 'Admin' : 'My account') . '</a><a href="' . url('account/submit') . '">Submit a book</a><form method="post" action="' . url('logout') . '" style="display:inline">' . csrf_field() . '<button class="linkbtn">Log out</button></form>'; }
    else echo '<a href="' . url('login') . '">Log in</a><a href="' . url('register') . '">Register</a><a class="topbar-cta" href="' . url('account/submit') . '">Submit a book</a>';
    echo '</div></div></div><header class="site-header"><div class="wrap header-inner">';
    if (setting('logo')) echo '<a href="' . url() . '" class="logo"><img src="' . e(url('media/site/' . setting('logo'))) . '" alt="' . e($site) . ' logo" decoding="async"></a>';
    echo '<div class="brand"><a href="' . url() . '" class="brand-title">' . e($site) . '</a>';
    $tag = setting('header_tagline', setting('tagline')); if ($tag !== '') echo '<div class="brand-short">' . e($tag) . '</div>';
    $badges = '';
    if (setting('header_show_oa', '1') !== '0') $badges .= '<span class="pill pill-ok">Open Access</span>';
    if (setting('header_show_peer', '1') !== '0') $badges .= '<span class="pill">Peer Reviewed</span>';
    if (setting('doi_prefix') !== '' && setting('header_show_doi', '1') !== '0') $badges .= '<span class="pill">DOI: ' . e(setting('doi_prefix')) . '</span>';
    foreach (preg_split('~\r?\n~', setting('header_extra_badges')) as $line) { [$bl, $bu] = array_pad(array_map('trim', explode('|', $line, 2)), 2, ''); if ($bl === '') continue;
        $badges .= preg_match('~^(https?://|/)~i', $bu) ? '<a class="pill" href="' . e(preg_match('~^https?://~i', $bu) ? $bu : url(ltrim($bu, '/'))) . '">' . e($bl) . '</a>' : '<span class="pill">' . e($bl) . '</span>'; }
    if ($badges !== '') echo '<div class="badges">' . $badges . '</div>';
    echo '</div></div></header><nav class="site-nav" aria-label="Main"><div class="wrap"><button class="nav-toggle" type="button" aria-expanded="false" aria-controls="menu">Menu ☰</button><ul id="menu" class="menu">';
    $cur = trim(substr((string)parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), strlen(BASE)), '/');
    $href = fn($l) => preg_match('~^(https?:|mailto:|#)~', $l) ? $l : url(ltrim($l, '/'));
    $isOn = function ($l) use ($cur) { $p = trim((string)(parse_url($l, PHP_URL_PATH) ?? ''), '/'); return !preg_match('~^https?:~', $l) && $l !== '#' && $p === $cur; };
    foreach (menu_tree() as $it) {
        $kids = $it['children']; $on = $isOn($it['url']) || array_filter($kids, fn($k) => $isOn($k['url']));
        echo '<li class="' . trim(($kids ? 'has-sub ' : '') . ($on ? 'on' : '')) . '"><a href="' . e($href($it['url'])) . '"' . ($kids ? ' aria-haspopup="true"' : '') . '>' . e($it['label']) . ($kids ? ' ▾' : '') . '</a>';
        if ($kids) { echo '<ul class="sub">'; foreach ($kids as $k) echo '<li><a href="' . e($href($k['url'])) . '">' . e($k['label']) . '</a></li>'; echo '</ul>'; }
        echo '</li>';
    }
    echo '<li class="menu-search"><form action="' . url('catalogue') . '" method="get" role="search"><input type="search" name="q" placeholder="Search books…" aria-label="Search books"><button>Search</button></form></li></ul></div></nav>';
    echo '<script>(function(){var t=document.querySelector(".nav-toggle"),m=document.getElementById("menu");t.addEventListener("click",function(){var o=m.classList.toggle("open");t.setAttribute("aria-expanded",o);t.textContent=o?"Close ✕":"Menu ☰"});document.querySelectorAll(".menu .has-sub>a").forEach(function(a){a.addEventListener("click",function(e){if(getComputedStyle(t).display==="none")return;var li=a.parentNode;if(!li.classList.contains("open")){e.preventDefault();li.classList.add("open")}})})})();</script>';
    echo '<main id="main">';
    foreach (flash() as [$t, $m]) echo '<div class="wrap"><div class="flash ' . e($t) . '">' . e($m) . '</div></div>';
}
function page_end(): void {
    $cats = visible_categories(8); $site = setting('site_name'); $pub = setting('publisher_name', $site);
    echo '</main><footer class="site-footer"><div class="wrap footer-4"><div class="fcol"><h4>' . e($site) . '</h4>' . (setting('footer_about') !== '' ? '<p>' . e(setting('footer_about')) . '</p>' : '') . '</div>';
    echo '<div class="fcol"><h4>Quick links</h4>'; foreach (menu_tree() as $m) if ($m['url'] !== '#' && $m['label'] !== '') echo '<a href="' . e(preg_match('~^(https?:|mailto:)~', $m['url']) ? $m['url'] : url(ltrim($m['url'], '/'))) . '">' . e($m['label']) . '</a>'; echo '</div>';
    echo '<div class="fcol"><h4>Browse books</h4>'; foreach ($cats as $c) echo '<a href="' . url('catalogue?category=' . $c['slug']) . '">' . e($c['name']) . '</a>'; echo '<a href="' . url('catalogue') . '">All books</a></div>';
    echo '<div class="fcol"><h4>Contact</h4>'; foreach (['contact_address', 'contact_phone', 'contact_email'] as $k) if (setting($k)) echo '<div class="fline">' . e(setting($k)) . '</div>';
    echo '<a href="' . url('contact') . '">Send a message</a>' . (setting('footer_html') !== '' ? '<div class="fhtml">' . clean_html(setting('footer_html')) . '</div>' : '') . '</div></div>';
    echo '<div class="copy"><div class="wrap">© ' . date('Y') . ' ' . e($pub) . '. All rights reserved.</div></div></footer></body></html>';
}

const BOOK_LAYOUTS = ['classic' => 'Details below the cover', 'side' => 'Details beside the cover (right side)', 'overlay' => 'Cover only — darkens and shows details on hover'];
function book_layout(): string { return array_key_exists(setting('book_layout'), BOOK_LAYOUTS) ? setting('book_layout') : 'classic'; }
function book_grid_class(): string { return 'grid g-' . book_layout(); }
function book_card(array $b): void {
    $by = names_line((int)$b['id']); $date = $b['publication_date'] ? date('M Y', strtotime($b['publication_date'])) : ''; $lay = book_layout();
    $ab = $lay === 'overlay' ? trim(rich_text($b['abstract'] ?? '')) : '';
    echo '<article class="card layout-' . $lay . '"><a class="cv" href="' . url('book/' . $b['slug']) . '"><img loading="lazy" src="' . e(cover_url($b)) . '" alt="Cover of ' . e($b['title']) . '"></a><div class="bd">';
    echo '<h3><a href="' . url('book/' . $b['slug']) . '">' . e($b['title']) . '</a></h3>';
    if ($by !== '') echo '<div class="by">' . e($by) . '</div>';
    if (!empty($b['isbn'])) echo '<div class="meta1">ISBN ' . e(isbn_pretty($b['isbn'])) . '</div>';
    if ($date !== '') echo '<div class="meta1">' . e($date) . '</div>';
    echo '<div class="tags">' . ($b['type_name'] ? '<span class="tag">' . e($b['type_name']) . '</span>' : '') . ($b['category_name'] ? '<span class="tag gold">' . e($b['category_name']) . '</span>' : '') . '</div>';
    if ($ab !== '') echo '<p class="ab">' . e(mb_strimwidth($ab, 0, 170, '…')) . '</p>';
    echo '</div></article>';
}
/** Side section with one card per active journal. Returns '' when there is nothing to show. */
function journals_aside(bool $compact = false): string {
    $js = active_journals(); if (!$js) return '';
    $o = '<aside class="jaside' . ($compact ? ' compact' : '') . '" aria-label="Our journals"><h3 class="jh">Our Journals</h3>';
    foreach ($js as $j) {
        $init = strtoupper(mb_substr(trim($j['abbreviation'] ?: $j['name']), 0, 2));
        $o .= '<article class="jcard"><div class="jtop">' . ($j['image'] ? '<img src="' . e(url('media/site/' . $j['image'])) . '" alt="' . e($j['name']) . ' logo" loading="lazy">' : '<span class="jmono">' . e($init) . '</span>') . '<div>';
        if ($j['abbreviation']) $o .= '<span class="tag gold">' . e($j['abbreviation']) . '</span>';
        $o .= '<h4><a href="' . e($j['url']) . '" target="_blank" rel="noopener">' . e($j['name']) . '</a></h4>';
        if ($j['issn']) $o .= '<small>ISSN ' . e($j['issn']) . '</small>';
        $o .= '</div></div>';
        if (has_text($j['description'])) $o .= '<p>' . e(rich_text($j['description'])) . '</p>';
        $o .= '<a class="jlink" href="' . e($j['url']) . '" target="_blank" rel="noopener">Visit journal <span aria-hidden="true">→</span></a></article>';
    }
    return $o . '</aside>';
}
const BOOK_SELECT = 'SELECT b.*, c.name AS category_name, c.slug AS category_slug, s.name AS subject_name, s.slug AS subject_slug, t.name AS type_name, t.slug AS type_slug, t.is_edited
  FROM books b JOIN categories c ON c.id=b.category_id JOIN subjects s ON s.id=b.subject_id JOIN book_types t ON t.id=b.book_type_id';

function menu_default_text(): string {
    $pw = pages_with_content();
    $l = "Home | /\nCatalogue | /catalogue\n- All Books | /catalogue\n";
    foreach (visible_categories(10) as $c) $l .= '- ' . $c['name'] . ' | /catalogue?category=' . $c['slug'] . "\n";
    $l .= "Publish With Us | /account/submit\n- Submit a Book | /account/submit\n";
    foreach (['thesis-dissertation' => 'Thesis / Dissertation', 'edited-book' => 'Edited Books', 'author-guidelines' => 'Author Guidelines', 'publication-charges' => 'Publication Charges'] as $k => $n) if (isset($pw[$k])) $l .= "- $n | /page/$k\n";
    if (isset($pw['about'])) $l .= "About | /page/about\n";
    return $l . "Contact | /contact";
}
function menu_tree(): array {
    $tree = [];
    foreach (preg_split('~\r?\n~', setting('menu_text') ?: menu_default_text()) as $line) {
        $line = trim($line); if ($line === '') continue; $child = $line[0] === '-'; if ($child) $line = trim(substr($line, 1));
        [$label, $u] = array_pad(array_map('trim', explode('|', $line, 2)), 2, '#'); if ($label === '') continue;
        if (preg_match('~^(javascript|data):~i', $u)) $u = '#';
        if (preg_match('~^/?page/([a-z0-9-]+)/?$~i', $u, $mm) && !isset(pages_with_content()[$mm[1]])) continue;
        if ($child && $tree) $tree[count($tree) - 1]['children'][] = ['label' => $label, 'url' => $u]; else $tree[] = ['label' => $label, 'url' => $u, 'children' => []];
    }
    return $tree;
}

// ---------- form editors (visual + HTML code, JSON code panel) ----------
function rte_field(string $name, string $label, ?string $value, array $o = []): string {
    $v = trim((string)$value); if ($v !== '' && !preg_match('~<[a-z][^>]*>~i', $v)) $v = nl2br(e($v), false);
    $start = $o['start'] ?? 'visual'; $rows = (int)($o['rows'] ?? 10);
    return '<div class="fld"><label>' . e($label) . '</label><div class="rte" data-start="' . e($start) . '"><div class="rte-bar"><span class="rte-tools">'
        . '<button type="button" data-c="bold" title="Bold"><b>B</b></button><button type="button" data-c="italic" title="Italic"><i>I</i></button><button type="button" data-c="underline" title="Underline"><u>U</u></button>'
        . '<button type="button" data-c="formatBlock" data-a="h3" title="Heading">H</button><button type="button" data-c="formatBlock" data-a="p" title="Paragraph">¶</button><button type="button" data-c="insertUnorderedList" title="Bullets">•</button><button type="button" data-c="insertOrderedList" title="Numbers">1.</button>'
        . '<button type="button" data-c="superscript" title="Superscript">x²</button><button type="button" data-c="subscript" title="Subscript">x₂</button><button type="button" data-c="link" title="Link">🔗</button><button type="button" data-c="removeFormat" title="Clear formatting">⌫</button></span><span class="sp"></span>'
        . '<button type="button" class="tab" data-t="visual">Visual</button><button type="button" class="tab" data-t="code">HTML code</button></div>'
        . '<div class="rte-vis" contenteditable="true" hidden></div><textarea class="rte-code" name="' . e($name) . '" rows="' . $rows . '" spellcheck="false" hidden>' . e($v) . '</textarea></div></div>';
}
/** Whole-record JSON editor that stays in sync with the form named $formId. */
function code_panel(string $formId): string {
    return '<details class="codebox code-panel" data-form="' . e($formId) . '"><summary>Code editor (JSON) — edit this record as code</summary><p class="hint">“Form → Code” fills the box from the form above; edit the JSON, then “Apply to form” and save. Files (cover, PDF) are uploaded with the form.</p><textarea spellcheck="false" rows="14"></textarea><p><button type="button" class="btn sm ghost" data-a="tocode">Form → Code</button> <button type="button" class="btn sm alt" data-a="toform">Apply to form</button></p></details>';
}
function editor_js(): string {
    static $done = false; if ($done) return ''; $done = true;
    return <<<'HTML'
<script>(function(){
function pretty(h){return h.replace(/(<\/(p|div|ul|ol|li|h3|h4|h5|blockquote|table|thead|tbody|tr)>)/gi,'$1\n').replace(/<br\s*\/?>/gi,'<br>\n').trim();}
document.querySelectorAll('.rte').forEach(function(w){
 var vis=w.querySelector('.rte-vis'),ta=w.querySelector('.rte-code'),tools=w.querySelector('.rte-tools'),mode='';
 function show(m){ if(m===mode)return;
  if(m==='visual'){vis.innerHTML=ta.value;vis.hidden=false;ta.hidden=true;tools.style.visibility='visible';}
  else{ if(mode==='visual')ta.value=pretty(vis.innerHTML); vis.hidden=true;ta.hidden=false;tools.style.visibility='hidden';}
  mode=m;w.querySelectorAll('.tab').forEach(function(b){b.classList.toggle('on',b.dataset.t===m)});}
 w.sync=function(){if(mode==='visual')ta.value=vis.innerHTML;};
 w.setValue=function(v){ta.value=v;if(mode==='visual')vis.innerHTML=v;};
 vis.addEventListener('input',w.sync);
 w.querySelectorAll('.tab').forEach(function(b){b.onclick=function(){show(b.dataset.t)}});
 tools.querySelectorAll('button').forEach(function(b){b.onmousedown=function(e){e.preventDefault()};b.onclick=function(){vis.focus();var c=b.dataset.c;
  if(c==='link'){var u=prompt('Link address (https://…)');if(u)document.execCommand('createLink',false,u);}
  else if(c==='formatBlock')document.execCommand(c,false,b.dataset.a);else document.execCommand(c,false,null);w.sync();}});
 ta.addEventListener('keydown',function(e){if(e.key==='Tab'){e.preventDefault();var s=ta.selectionStart;ta.value=ta.value.slice(0,s)+'  '+ta.value.slice(ta.selectionEnd);ta.selectionStart=ta.selectionEnd=s+2;}});
 show(w.dataset.start==='code'?'code':'visual');
 var f=ta.form;if(f&&!f.__rte){f.__rte=1;f.addEventListener('submit',function(){f.querySelectorAll('.rte').forEach(function(x){x.sync&&x.sync()})});}
});
var PF={role:'c_role[]',name:'c_name[]',email:'c_email[]',affiliation:'c_aff[]',bio:'c_bio[]'};
document.querySelectorAll('.code-panel').forEach(function(d){
 var form=document.getElementById(d.dataset.form),ta=d.querySelector('textarea');if(!form)return;
 function toCode(){var o={};form.querySelectorAll('.rte').forEach(function(x){x.sync&&x.sync()});
  Array.prototype.forEach.call(form.elements,function(el){var n=el.name;if(!n||/\[\]$/.test(n)||n==='_csrf'||el.type==='file'||el.type==='password'||el.type==='submit'||el.type==='button'||n==='id'||n==='op'||n==='add_another')return;
   if(el.type==='radio'){if(el.checked)o[n]=el.value;}else if(el.type==='checkbox'){o[n]=el.checked;}else o[n]=el.value;});
  var rows=form.querySelectorAll('#crows .crow');if(rows.length){o.people=[];rows.forEach(function(r){var p={};for(var k in PF){var el=r.querySelector('[name="'+PF[k]+'"]');if(el)p[k]=el.value;}o.people.push(p);});}
  ta.value=JSON.stringify(o,null,2);}
 function toForm(){var o;try{o=JSON.parse(ta.value)}catch(e){alert('The code is not valid JSON: '+e.message);return;}
  Object.keys(o).forEach(function(k){if(k==='people')return;var el=form.elements[k];if(!el||el.type==='file')return;
   if(el.type==='checkbox')el.checked=!!o[k];else if(el.length&&el[0]&&el[0].type==='radio'){Array.prototype.forEach.call(el,function(r){r.checked=(r.value===String(o[k]));});}
   else{el.value=o[k]===null?'':o[k];var w=el.closest&&el.closest('.rte');if(w&&w.setValue)w.setValue(String(o[k]===null?'':o[k]));}
   if(el.dispatchEvent)el.dispatchEvent(new Event('change',{bubbles:true}));});
  if(Array.isArray(o.people)){var box=form.querySelector('#crows'),tpl=document.getElementById('tpl');if(box&&tpl){box.innerHTML='';o.people.forEach(function(p){var n=tpl.content.cloneNode(true);for(var k in PF){var el=n.querySelector('[name="'+PF[k]+'"]');if(el&&p[k]!==undefined)el.value=p[k];}box.appendChild(n);});}}}
 d.querySelector('[data-a=tocode]').onclick=toCode;d.querySelector('[data-a=toform]').onclick=toForm;d.addEventListener('toggle',function(){if(d.open&&!ta.value)toCode();});
});
})();</script>
HTML;
}
