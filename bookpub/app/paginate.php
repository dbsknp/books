<?php
/* Pagination: database-level LIMIT/OFFSET, selectable page size (remembered), First/Prev/numbers/Next/Last, responsive. */
const PER_PAGE_OPTIONS = [10, 20, 50, 100];

/** Default page size configured by the admin (Admin → Branding & Hero → Records per page). */
function per_page_default(bool $admin): int {
    $n = (int)setting($admin ? 'per_page_admin' : 'per_page_public', $admin ? '20' : '12');
    return ($n >= 5 && $n <= 200) ? $n : ($admin ? 20 : 12);
}
function per_page_options(int $default): array { $o = PER_PAGE_OPTIONS; if (!in_array($default, $o, true)) $o[] = $default; sort($o); return $o; }
/** Page-size for a list. $key '' = the main list of the page; use another key when a page shows several lists. */
function per_page(bool $admin = false, string $key = ''): int {
    $def = per_page_default($admin); $name = 'per' . ($key !== '' ? '_' . $key : ''); $sk = 'per:' . ($admin ? 'a' : 'p') . ':' . $key;
    if (isset($_GET[$name]) && ctype_digit((string)$_GET[$name]) && in_array((int)$_GET[$name], per_page_options($def), true)) $_SESSION[$sk] = (int)$_GET[$name];
    $v = (int)($_SESSION[$sk] ?? 0);
    return in_array($v, per_page_options($def), true) ? $v : $def;
}
/** @return array{page:int,pages:int,offset:int,per:int,total:int,from:int,to:int,key:string} */
function paginate(int $total, int $per, string $key = ''): array {
    $name = 'page' . ($key !== '' ? '_' . $key : ''); $pages = max(1, (int)ceil($total / max(1, $per)));
    $page = min($pages, max(1, (int)($_GET[$name] ?? 1))); $offset = ($page - 1) * $per;
    return ['page' => $page, 'pages' => $pages, 'offset' => $offset, 'per' => $per, 'total' => $total, 'from' => $total ? $offset + 1 : 0, 'to' => min($total, $offset + $per), 'key' => $key];
}
function pager_url(array $over): string {
    $path = (string)parse_url((string)$_SERVER['REQUEST_URI'], PHP_URL_PATH); $q = array_merge($_GET, $over);
    foreach ($q as $k => $v) if ($v === null) unset($q[$k]);
    return $path . ($q ? '?' . http_build_query($q) : '');
}
/** Pager markup: "Showing a–b of N", records-per-page select, and First ‹ 1 2 [3] 4 5 › Last. Keeps every filter/sort in the links. */
function pager_html(array $pg, bool $admin = false): string {
    if ($pg['total'] < 1) return '';
    $k = $pg['key']; $pn = 'page' . ($k !== '' ? '_' . $k : ''); $rn = 'per' . ($k !== '' ? '_' . $k : '');
    $o = '<div class="pager-wrap"><div class="pager-info">Showing <b>' . $pg['from'] . '–' . $pg['to'] . '</b> of <b>' . $pg['total'] . '</b></div>';
    if ($pg['pages'] > 1) {
        $a = fn(int $n, string $label, string $cls = '', string $title = '') => '<a class="' . $cls . '" href="' . e(pager_url([$pn => $n > 1 ? $n : null])) . '"' . ($title ? ' title="' . $title . '" aria-label="' . $title . '"' : '') . '>' . $label . '</a>';
        $off = fn(string $label, string $cls) => '<span class="off ' . $cls . '" aria-hidden="true">' . $label . '</span>';
        $p = $pg['page']; $n = $pg['pages']; $o .= '<nav class="pager" aria-label="Pagination">';
        $o .= $p > 1 ? $a(1, '« First', '', 'First page') . $a($p - 1, '‹ Prev', '', 'Previous page') : $off('« First', '') . $off('‹ Prev', '');
        $shown = array_unique(array_filter([1, $p - 2, $p - 1, $p, $p + 1, $p + 2, $n], fn($x) => $x >= 1 && $x <= $n)); sort($shown); $last = 0;
        foreach ($shown as $x) { if ($last && $x - $last > 1) $o .= '<span class="gap">…</span>'; $o .= $x === $p ? '<span class="cur num">' . $x . '</span>' : $a($x, (string)$x, 'num' . (abs($x - $p) === 1 ? ' near' : '')); $last = $x; }
        $o .= $p < $n ? $a($p + 1, 'Next ›', '', 'Next page') . $a($n, 'Last »', '', 'Last page') : $off('Next ›', '') . $off('Last »', '');
        $o .= '</nav>';
    }
    if ($pg['total'] > PER_PAGE_OPTIONS[0]) {
        $o .= '<form class="per-form" method="get" action="' . e((string)parse_url((string)$_SERVER['REQUEST_URI'], PHP_URL_PATH)) . '">';
        foreach (array_diff_key($_GET, [$rn => 1, $pn => 1]) as $hk => $hv) if (!is_array($hv)) $o .= '<input type="hidden" name="' . e((string)$hk) . '" value="' . e((string)$hv) . '">';
        $o .= '<label>Records per page <select name="' . $rn . '" onchange="this.form.submit()">';
        foreach (per_page_options(per_page_default($admin)) as $opt) $o .= '<option' . ($opt === $pg['per'] ? ' selected' : '') . '>' . $opt . '</option>';
        $o .= '</select></label><noscript><button class="btn sm">Go</button></noscript></form>';
    }
    return $o . '</div>';
}
