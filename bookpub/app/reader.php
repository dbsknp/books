<?php
function has_paid(int $uid, int $bookId): bool {
    return (bool)one("SELECT id FROM payments WHERE user_id = ? AND book_id = ? AND status = 'paid' LIMIT 1", [$uid, $bookId]);
}
/** level: full | preview | login */
function book_access(array $b, ?array $u): array {
    if ($u && $u['role'] === 'admin') return ['level' => 'full'];
    switch ($b['access_mode']) {
        case 'open': return ['level' => 'full'];
        case 'paid': return ['level' => ($u && has_paid((int)$u['id'], (int)$b['id'])) ? 'full' : 'preview'];
        default: return ['level' => $u ? 'full' : 'login'];
    }
}
function reader_file(array $b, string $level): ?string {
    $f = $level === 'preview' ? ($b['preview_pdf_path'] ? ROOT . '/storage/previews/' . basename($b['preview_pdf_path']) : null)
                              : ($b['pdf_path'] ? ROOT . '/storage/pdfs/' . basename($b['pdf_path']) : null);
    return $f && is_file($f) ? $f : null;
}
function find_bin(string $name): ?string {
    if (!function_exists('exec') || in_array('exec', array_map('trim', explode(',', (string)ini_get('disable_functions'))), true)) return null;
    $o = []; @exec('command -v ' . escapeshellarg($name) . ' 2>/dev/null', $o); return !empty($o[0]) ? $o[0] : null;
}
/** Builds a PDF holding only the first $n pages, using qpdf or Ghostscript when installed. */
function make_preview(string $src, string $dest, int $n): bool {
    $n = max(1, $n); $dir = dirname($dest); if (!is_dir($dir)) mkdir($dir, 0755, true);
    if ($bin = find_bin('qpdf')) @exec(escapeshellarg($bin) . ' --empty --pages ' . escapeshellarg($src) . " 1-$n -- " . escapeshellarg($dest) . ' 2>&1');
    if ((!is_file($dest) || filesize($dest) < 100) && ($bin = find_bin('gs')))
        @exec(escapeshellarg($bin) . " -q -dNOPAUSE -dBATCH -dSAFER -sDEVICE=pdfwrite -dFirstPage=1 -dLastPage=$n -sOutputFile=" . escapeshellarg($dest) . ' ' . escapeshellarg($src) . ' 2>&1');
    $ok = is_file($dest) && file_get_contents($dest, false, null, 0, 5) === '%PDF-';
    if (!$ok && is_file($dest)) @unlink($dest);
    return $ok;
}
/** (Re)builds the free-preview PDF for a book if possible. Returns true when a preview exists afterwards. */
function ensure_preview(int $bookId): bool {
    $b = one('SELECT * FROM books WHERE id = ?', [$bookId]); if (!$b || !$b['pdf_path']) return false;
    $pn = bin2hex(random_bytes(10)) . '.pdf';
    if (make_preview(ROOT . '/storage/pdfs/' . basename($b['pdf_path']), ROOT . '/storage/previews/' . $pn, max(1, (int)$b['free_pages']))) {
        if ($b['preview_pdf_path']) @unlink(ROOT . '/storage/previews/' . basename($b['preview_pdf_path']));
        q('UPDATE books SET preview_pdf_path = ? WHERE id = ?', [$pn, $bookId]); return true;
    }
    return (bool)$b['preview_pdf_path'];
}
function send_pdf(string $file): never {
    $size = filesize($file); $start = 0; $end = $size - 1;
    header('Content-Type: application/pdf'); header('Accept-Ranges: bytes'); header('X-Content-Type-Options: nosniff');
    header('Cache-Control: no-store, private'); header('Content-Disposition: inline; filename="book.pdf"');
    if (isset($_SERVER['HTTP_RANGE']) && preg_match('~bytes=(\d*)-(\d*)~', $_SERVER['HTTP_RANGE'], $m)) {
        if ($m[1] !== '') { $start = (int)$m[1]; if ($m[2] !== '') $end = min((int)$m[2], $end); }
        elseif ($m[2] !== '') $start = max(0, $size - (int)$m[2]);
        if ($start > $end || $start >= $size) { http_response_code(416); header("Content-Range: bytes */$size"); exit; }
        http_response_code(206); header("Content-Range: bytes $start-$end/$size");
    }
    header('Content-Length: ' . ($end - $start + 1));
    $fp = fopen($file, 'rb'); fseek($fp, $start); $left = $end - $start + 1;
    while ($left > 0 && !feof($fp)) { $chunk = fread($fp, min(65536, $left)); echo $chunk; $left -= strlen($chunk); flush(); }
    fclose($fp); exit;
}

function pub_pdf(string $slug): void {
    $b = one("SELECT * FROM books WHERE slug = ? AND status = 'published'", [$slug]);
    $u = current_user(); if (!$b) { http_response_code(404); exit; }
    $acc = book_access($b, $u);
    $tok = $_SESSION['rt'][$b['id']] ?? null;
    if ($acc['level'] === 'login' || !$tok || !hash_equals($tok, (string)($_GET['t'] ?? ''))) { http_response_code(403); exit('Forbidden'); }
    if (in_array($_SERVER['HTTP_SEC_FETCH_DEST'] ?? 'empty', ['document', 'iframe', 'embed', 'object', 'frame'], true)) { http_response_code(403); exit('Open this book in the reader.'); }
    $f = reader_file($b, $acc['level']); if (!$f) { http_response_code(404); exit; }
    session_write_close(); send_pdf($f);
}

function pub_read(string $slug): void {
    $u = current_user();
    $b = one(BOOK_SELECT . " WHERE b.slug = ? AND b.status = 'published'", [$slug]); if (!$b) { pub_404(); return; }
    $acc = book_access($b, $u);
    if ($acc['level'] === 'login') { flash('Please log in to read this book.', 'err'); $_SESSION['next'] = 'read/' . $slug; redirect('login'); }
    if (!reader_file($b, $acc['level'])) { flash('This book is not available for reading yet.', 'err'); redirect('book/' . $slug); }
    $tok = $_SESSION['rt'][$b['id']] = bin2hex(random_bytes(16));
    $resume = 1; $bms = [];
    if ($u) {
        $pr = one('SELECT last_page FROM reading_progress WHERE user_id = ? AND book_id = ?', [$u['id'], $b['id']]); if ($pr) $resume = (int)$pr['last_page'];
        $bms = array_map('intval', array_column(all('SELECT page FROM bookmarks WHERE user_id = ? AND book_id = ? ORDER BY page', [$u['id'], $b['id']]), 'page'));
    }
    $prot = $b['access_mode'] === 'protected';
    $cfg = ['slug' => $b['slug'], 'pdf' => url('pdf/' . $b['slug'] . '?t=' . $tok), 'level' => $acc['level'], 'total' => (int)$b['page_count'], 'resume' => $resume, 'bookmarks' => $bms,
        'csrf' => csrf_token(), 'loggedIn' => (bool)$u, 'protected' => $prot, 'watermark' => $prot && $u ? $u['email'] : '', 'api' => url('api'), 'back' => url('book/' . $b['slug']),
        'buy' => ($acc['level'] === 'preview' && enabled_gateways($b['currency'])) ? ['url' => url('pay/' . $b['slug']), 'label' => $b['currency'] . ' ' . number_format((float)$b['price'], 2), 'login' => url('login')] : null];
    $_SESSION['next_read'] = 'read/' . $slug;
    echo '<!doctype html><html lang="en"><head>'; head_common($b['title'] . ' — Reader');
    echo '<meta name="robots" content="noindex,nofollow"><meta name="referrer" content="same-origin"><style>' . READER_CSS . '</style></head><body class="' . ($prot ? 'prot' : '') . '">';
    echo '<div id="bar"><a class="rb" href="' . e(url('book/' . $b['slug'])) . '" title="Back to book">✕</a><div class="ttl">' . e($b['title']) . '</div>';
    echo '<div class="grp"><button class="rb" id="prev" title="Previous">‹</button><span><input id="pg" type="number" min="1" value="1"> / <span id="tot">–</span></span><button class="rb" id="next" title="Next">›</button></div>';
    echo '<div class="grp"><button class="rb" id="zo" title="Zoom out">−</button><button class="rb" id="fit" title="Fit width">⤢</button><button class="rb" id="zi" title="Zoom in">+</button></div>';
    echo '<div class="grp"><button class="rb" id="bm" title="Bookmark this page">☆</button><button class="rb" id="bml" title="Bookmarks">☰</button><button class="rb" id="fs" title="Fullscreen">⛶</button></div></div>';
    echo '<div id="prog"><i id="pb"></i></div>';
    if ($prot) echo '<div id="note">Protected reading: download, print and copy are disabled. Screenshots and screen recording cannot be fully prevented on every device.</div>';
    echo '<div id="bmp" hidden><b>Bookmarks</b><div id="bmlist"></div></div><div id="stage"><div id="sheet"><canvas id="cv"></canvas><canvas id="cv2"></canvas><div id="fshade"></div></div></div>';
    echo '<div id="lock" hidden><div class="lc"><h2>Free preview ended</h2><p>Unlock the complete book to keep reading.</p><div id="lockact"></div><p><a href="' . e(url('book/' . $b['slug'])) . '" style="color:#9ab">Back to book page</a></p></div></div><div id="shield">Reading paused</div><div id="msg" hidden></div>';
    echo '<script src="https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.min.js"></script><script>const CFG=' . json_encode($cfg, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) . ';' . READER_JS . '</script></body></html>';
}

function api_route(string $what): void {
    header('Content-Type: application/json'); $u = current_user();
    if (!$u || $_SERVER['REQUEST_METHOD'] !== 'POST' || !hash_equals($_SESSION['csrf'] ?? '', (string)($_POST['_csrf'] ?? ''))) { http_response_code(403); echo '{"error":"forbidden"}'; return; }
    $b = one("SELECT * FROM books WHERE slug = ? AND status = 'published'", [(string)($_POST['slug'] ?? '')]);
    if (!$b || book_access($b, $u)['level'] === 'login') { http_response_code(404); echo '{"error":"not found"}'; return; }
    $page = max(1, min(100000, (int)($_POST['page'] ?? 1)));
    if ($what === 'progress') {
        q('INSERT INTO reading_progress (user_id, book_id, last_page) VALUES (?,?,?) ON DUPLICATE KEY UPDATE last_page = VALUES(last_page)', [$u['id'], $b['id'], $page]); echo '{"ok":true}';
    } elseif ($what === 'bookmark') {
        if (one('SELECT id FROM bookmarks WHERE user_id=? AND book_id=? AND page=?', [$u['id'], $b['id'], $page])) q('DELETE FROM bookmarks WHERE user_id=? AND book_id=? AND page=?', [$u['id'], $b['id'], $page]);
        else q('INSERT INTO bookmarks (user_id, book_id, page) VALUES (?,?,?)', [$u['id'], $b['id'], $page]);
        echo json_encode(['bookmarks' => array_map('intval', array_column(all('SELECT page FROM bookmarks WHERE user_id=? AND book_id=? ORDER BY page', [$u['id'], $b['id']]), 'page'))]);
    } else { http_response_code(404); echo '{}'; }
}

const READER_CSS = <<<'CSS'
html,body{margin:0;height:100%;background:#1d2128;color:#e8ecf2;font-family:system-ui,sans-serif;overflow:hidden}
#bar{display:flex;align-items:center;gap:10px;padding:6px 10px;background:#12151a;flex-wrap:wrap;position:relative;z-index:5}
.ttl{flex:1;min-width:80px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;font-weight:600}.grp{display:flex;align-items:center;gap:4px}
.rb{background:#262b34;color:#fff;border:0;border-radius:6px;min-width:36px;height:36px;font-size:1.1rem;cursor:pointer;text-decoration:none;display:inline-flex;align-items:center;justify-content:center}.rb:hover{background:#343b47}
#pg{width:58px;background:#262b34;color:#fff;border:1px solid #3a414d;border-radius:6px;padding:6px;text-align:center}
#prog{height:3px;background:#2a303a}#pb{display:block;height:100%;width:0;background:var(--c2,#b8862b);transition:width .3s}
#stage{position:absolute;top:var(--top,50px);bottom:0;left:0;right:0;overflow:auto;text-align:center;padding:12px;-webkit-overflow-scrolling:touch}
#sheet{position:relative;display:inline-block;vertical-align:top;perspective:2600px}
#cv,#cv2{background:#fff;box-shadow:0 6px 28px #000a;max-width:none;display:block;position:relative;backface-visibility:hidden}
#cv2{position:absolute;left:0;top:0;visibility:hidden}
#fshade{position:absolute;inset:0;pointer-events:none;opacity:0;background:linear-gradient(90deg,rgba(0,0,0,.5),rgba(0,0,0,0) 60%)}
#note{background:#3b2f0c;color:#ffe9a8;font-size:.8rem;padding:5px 12px;text-align:center}
#bmp{position:absolute;right:10px;top:60px;background:#12151a;border:1px solid #333;border-radius:8px;padding:10px;z-index:6;min-width:160px;max-height:60%;overflow:auto}#bmp a{display:block;color:#9cc2ff;padding:4px 0;cursor:pointer}
#lock{position:absolute;inset:0;background:#000c;display:flex;align-items:center;justify-content:center;z-index:7;text-align:center}.lc{background:#fff;color:#222;padding:28px;border-radius:12px;max-width:380px;margin:16px}.lc h2{color:#14365d;margin-top:0}
#lock .btn{margin:4px}#shield{position:fixed;inset:0;background:#000;color:#777;display:none;align-items:center;justify-content:center;z-index:99;font-size:1.1rem}body.shield #shield{display:flex}
#msg{position:fixed;bottom:16px;left:50%;transform:translateX(-50%);background:#000c;padding:8px 16px;border-radius:8px;z-index:20}
body.prot,body.prot *{-webkit-user-select:none;user-select:none;-webkit-touch-callout:none}
@media print{html,body{display:none!important}}
CSS;

const READER_JS = <<<'JS'
pdfjsLib.GlobalWorkerOptions.workerSrc='https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js';
const $=id=>document.getElementById(id);let pdf,page=CFG.resume||1,zoom=1,busy=false,queued=null,bms=new Set(CFG.bookmarks||[]),saveT;
const limited=CFG.level==='preview';
function toast(t){const m=$('msg');m.textContent=t;m.hidden=false;clearTimeout(toast.t);toast.t=setTimeout(()=>m.hidden=true,2200);}
function layout(){document.documentElement.style.setProperty('--top',($('bar').offsetHeight+3+($('note')?$('note').offsetHeight:0))+'px');}
function total(){return CFG.total||pdf.numPages;}
function updUI(){$('pg').value=page;$('tot').textContent=total();$('pb').style.width=Math.min(100,page/total()*100)+'%';$('bm').textContent=bms.has(page)?'★':'☆';
 const l=$('bmlist');l.innerHTML='';[...bms].sort((a,b)=>a-b).forEach(p=>{const a=document.createElement('a');a.textContent='Page '+p;a.onclick=()=>{go(p);$('bmp').hidden=true};l.appendChild(a)});if(!bms.size)l.textContent='None yet';}
async function paint(c,n){
 const pg=await pdf.getPage(n);const st=$('stage');const base=pg.getViewport({scale:1});const fit=(st.clientWidth-24)/base.width;
 const vp=pg.getViewport({scale:fit*zoom});const dpr=window.devicePixelRatio||1;
 c.width=Math.floor(vp.width*dpr);c.height=Math.floor(vp.height*dpr);c.style.width=Math.floor(vp.width)+'px';c.style.height=Math.floor(vp.height)+'px';
 const ctx=c.getContext('2d');await pg.render({canvasContext:ctx,viewport:vp,transform:dpr!==1?[dpr,0,0,dpr,0,0]:null}).promise;
 if(CFG.watermark){ctx.save();ctx.scale(dpr,dpr);ctx.globalAlpha=.11;ctx.fillStyle='#000';ctx.font='bold 15px sans-serif';ctx.rotate(-Math.PI/6);
  const t=CFG.watermark+'  '+new Date().toISOString().slice(0,10);for(let y=-vp.width;y<vp.height*1.5;y+=90)for(let x=-vp.height;x<vp.width*1.5;x+=260)ctx.fillText(t,x,y);ctx.restore();}
}
let drawn=false,flipping=false,pendingGo=null;
const reduceMotion=window.matchMedia&&matchMedia('(prefers-reduced-motion: reduce)').matches;
async function render(n){
 if(busy){queued=n;return;}busy=true;
 try{await paint($('cv'),n);drawn=true;}catch(e){toast('Could not render page');}
 busy=false;if(queued!==null){const q=queued;queued=null;render(q);}
}
/* book-style page turn: dir 1 = next (current page lifts off its left spine), dir -1 = previous (page folds back over) */
async function flipTo(n,dir){
 const c=$('cv'),c2=$('cv2'),sh=$('fshade');
 try{
  while(busy)await new Promise(r=>setTimeout(r,20));busy=true;
  try{await paint(c2,n);}finally{busy=false;}
  c2.style.visibility='visible';c.style.transformOrigin='left center';c2.style.transformOrigin='left center';
  const opt={duration:720,easing:'cubic-bezier(.45,.05,.25,1)',fill:'forwards'};let anim;
  if(dir>0){c2.style.zIndex=1;sh.style.zIndex=2;c.style.zIndex=3;
   anim=c.animate([{transform:'rotateY(0deg)',filter:'brightness(1)'},{transform:'rotateY(-112deg)',filter:'brightness(.65)'}],opt);
   sh.animate([{opacity:.75},{opacity:0}],opt);
  }else{c.style.zIndex=1;sh.style.zIndex=2;c2.style.zIndex=3;
   anim=c2.animate([{transform:'rotateY(-112deg)',filter:'brightness(.65)'},{transform:'rotateY(0deg)',filter:'brightness(1)'}],opt);
   sh.animate([{opacity:0},{opacity:.75}],opt);
  }
  await anim.finished;
  c.width=c2.width;c.height=c2.height;c.style.width=c2.style.width;c.style.height=c2.style.height;c.getContext('2d').drawImage(c2,0,0);
  anim.cancel();sh.getAnimations().forEach(a=>a.cancel());
 }catch(e){await render(n);}
 c.style.zIndex='';c.style.transform='';c.style.filter='';c2.style.zIndex='';c2.style.visibility='hidden';c2.style.transform='';c2.style.filter='';sh.style.zIndex='';sh.style.opacity=0;
 drawn=true;
}
function save(){if(!CFG.loggedIn)return;clearTimeout(saveT);saveT=setTimeout(()=>{const f=new FormData();f.append('_csrf',CFG.csrf);f.append('slug',CFG.slug);f.append('page',page);fetch(CFG.api+'/progress',{method:'POST',body:f,credentials:'same-origin'}).catch(()=>{})},700);}
function go(n){n=Math.max(1,Math.floor(n)||1);
 if(limited&&n>pdf.numPages){showLock();return;}
 if(!limited&&n>total())n=total();
 if(flipping){pendingGo=n;return;}
 const d=n-page;if(d===0&&drawn)return;
 $('lock').hidden=true;page=n;updUI();save();$('stage').scrollTop=0;
 if(!reduceMotion&&drawn&&Math.abs(d)===1&&typeof $('cv').animate==='function'){
  flipping=true;flipTo(n,d>0?1:-1).then(function(){flipping=false;if(pendingGo!==null){var p=pendingGo;pendingGo=null;go(p);}});
 }else render(n);
}
function showLock(){const a=$('lockact');a.innerHTML='';const b=CFG.buy;if(!b){$('lock').hidden=false;return;}
 if(CFG.loggedIn){const f=document.createElement('form');f.method='post';f.action=b.url;f.innerHTML='<input type="hidden" name="_csrf" value="'+CFG.csrf+'"><button class="btn">Buy full access — '+b.label+'</button>';a.appendChild(f);}
 else{a.innerHTML='<a class="btn" href="'+b.login+'">Log in to buy — '+b.label+'</a>';}
 $('lock').hidden=false;}
$('prev').onclick=()=>pdf&&go(page-1);$('next').onclick=()=>pdf&&go(page+1);$('pg').onchange=e=>{if(pdf)go(+e.target.value)};
$('zi').onclick=()=>{zoom=Math.min(4,zoom+.25);render(page)};$('zo').onclick=()=>{zoom=Math.max(.5,zoom-.25);render(page)};$('fit').onclick=()=>{zoom=1;render(page)};
$('fs').onclick=()=>{const d=document.documentElement;if(document.fullscreenElement)document.exitFullscreen();else if(d.requestFullscreen)d.requestFullscreen().catch(()=>toast('Fullscreen not supported'));else toast('Fullscreen not supported');};
$('bml').onclick=()=>{$('bmp').hidden=!$('bmp').hidden};
$('bm').onclick=()=>{if(!CFG.loggedIn){toast('Log in to save bookmarks');return;}const f=new FormData();f.append('_csrf',CFG.csrf);f.append('slug',CFG.slug);f.append('page',page);
 fetch(CFG.api+'/bookmark',{method:'POST',body:f,credentials:'same-origin'}).then(r=>r.json()).then(j=>{bms=new Set(j.bookmarks||[]);updUI()}).catch(()=>toast('Could not save bookmark'));};
document.addEventListener('keydown',e=>{if(e.target.id==='pg')return;
 if(pdf){if(e.key==='ArrowRight'||e.key==='PageDown')go(page+1);else if(e.key==='ArrowLeft'||e.key==='PageUp')go(page-1);}
 if(CFG.protected){const k=e.key.toLowerCase();if((e.ctrlKey||e.metaKey)&&['p','s','c','u','a'].includes(k)||k==='printscreen'||k==='f12'){e.preventDefault();shield(true);if(k==='printscreen'){try{navigator.clipboard.writeText('')}catch(_){}setTimeout(()=>shield(false),2500);}}}});
let tx=0,ty=0;const st=$('stage');st.addEventListener('touchstart',e=>{tx=e.touches[0].clientX;ty=e.touches[0].clientY},{passive:true});
st.addEventListener('touchend',e=>{if(zoom>1.05)return;const dx=e.changedTouches[0].clientX-tx,dy=e.changedTouches[0].clientY-ty;if(Math.abs(dx)>70&&Math.abs(dx)>Math.abs(dy)*1.5)go(page+(dx<0?1:-1));},{passive:true});
window.addEventListener('resize',()=>{layout();render(page)});
function shield(on){document.body.classList.toggle('shield',on);}
if(CFG.protected){
 ['contextmenu','copy','cut','dragstart','selectstart'].forEach(ev=>document.addEventListener(ev,e=>e.preventDefault()));
 document.addEventListener('visibilitychange',()=>shield(document.hidden));window.addEventListener('blur',()=>shield(true));window.addEventListener('focus',()=>shield(false));
 window.addEventListener('beforeprint',()=>shield(true));window.addEventListener('afterprint',()=>shield(false));
}
window.addEventListener('pagehide',()=>{if(!CFG.loggedIn)return;const f=new FormData();f.append('_csrf',CFG.csrf);f.append('slug',CFG.slug);f.append('page',page);navigator.sendBeacon&&navigator.sendBeacon(CFG.api+'/progress',f);});
layout();
pdfjsLib.getDocument({url:CFG.pdf,withCredentials:true}).promise.then(d=>{pdf=d;if(!CFG.total)CFG.total=d.numPages;
 if(limited&&page>d.numPages)page=d.numPages;if(page>total())page=1;$('pg').max=total();updUI();render(page);
 if(limited&&page===d.numPages&&CFG.resume>d.numPages)showLock();
}).catch(e=>{toast('Could not open this book');console.error(e)});
JS;
