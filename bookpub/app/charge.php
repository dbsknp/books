<?php
/* Publication-charge payments: stand-alone pay pages (no book needed) for Razorpay, PayPal and UPI.
   Mode "combined": one page /pay-online with a method choice.  Mode "separate": /pay-online/razorpay, /pay-online/paypal, /pay-online/upi.
   Links/buttons can be put in any page with [pay], [pay method="razorpay"] or [pay_url], or added automatically to a chosen page. */
const CHARGE_METHODS = ['razorpay' => ['Razorpay', 'UPI, cards, netbanking and wallets'], 'paypal' => ['PayPal', 'PayPal account or card'], 'upi' => ['UPI (scan QR)', 'Scan the QR code with any UPI app']];

function charge_on(): bool { return setting('chargepay_enabled') === '1'; }
function charge_currency(): string { $c = strtoupper(setting('chargepay_currency', 'INR')); return preg_match('~^[A-Z]{3}$~', $c) ? $c : 'INR'; }
function charge_mode(): string { return setting('chargepay_mode', 'combined') === 'separate' ? 'separate' : 'combined'; }
/** Methods switched on for charge pages AND fully configured (UPI only for INR). */
function charge_methods(): array {
    $saved = setting('chargepay_saved') === '1'; $o = [];
    foreach (CHARGE_METHODS as $m => $info) {
        if ($saved && setting("chargepay_m_$m") !== '1') continue;
        if (!gateway_ready($m)) continue; if ($m === 'upi' && charge_currency() !== 'INR') continue;
        $o[$m] = $info;
    }
    return $o;
}
function charge_url(?string $method = null): string {
    if ($method === null) return url('pay-online');
    return charge_mode() === 'separate' ? url('pay-online/' . $method) : url('pay-online') . '?method=' . rawurlencode($method);
}
function charge_buttons(?string $method = null, ?string $label = null): string {
    if (!charge_on() || !($ms = charge_methods())) return '';
    if ($method !== null) return isset($ms[$method]) ? '<a class="btn" href="' . e(charge_url($method)) . '">' . e($label ?: 'Pay by ' . $ms[$method][0]) . '</a>' : '';
    if (charge_mode() === 'separate') { $o = ''; foreach ($ms as $m => [$n]) $o .= '<a class="btn" href="' . e(charge_url($m)) . '">' . e('Pay by ' . $n) . '</a> '; return '<div class="actions">' . $o . '</div>'; }
    return '<a class="btn" href="' . e(charge_url()) . '">' . e($label ?: 'Pay online') . '</a>';
}
/** [pay] [pay method="razorpay" label="Pay now"] [pay_url] inside any page content. */
function charge_shortcodes(string $html): string {
    if (strpos($html, '[pay') === false) return $html;
    $html = str_replace('[pay_url]', e(charge_url()), $html);
    return preg_replace_callback('~\[pay(?:\s+method=(?:"|&quot;)?(\w+)(?:"|&quot;)?)?(?:\s+label=(?:"|&quot;)([^"\]]*?)(?:"|&quot;))?\s*\]~', fn($m) => charge_buttons(($m[1] ?? '') !== '' ? $m[1] : null, ($m[2] ?? '') !== '' ? $m[2] : null), $html);
}

// ---------------- public pages ----------------
function charge_amount_rules(): array { $fixed = (float)setting('chargepay_amount', '0'); $min = max(1.0, (float)setting('chargepay_min', '1')); return [$fixed > 0 ? $fixed : 0.0, $min]; }
function charge_head(string $title): void { page_start($title, ['extra_head' => '<meta name="robots" content="noindex,nofollow">']); }

function route_charge(array $seg): void {
    if (!charge_on() || !charge_methods()) { pub_404(); return; }
    $a = $seg[0] ?? '';
    switch ($a) {
        case '': charge_page(null); return;
        case 'razorpay': case 'paypal': case 'upi': charge_page($a); return;
        case 'razorpay-verify': charge_razorpay_verify(); return;
        case 'paypal-return': charge_paypal_return(); return;
        case 'upi-submit': charge_upi_submit(); return;
        case 'receipt': charge_receipt((int)($seg[1] ?? 0)); return;
    }
    pub_404();
}
function charge_page(?string $method): void {
    $ms = charge_methods(); $sep = charge_mode() === 'separate';
    if ($method !== null && !isset($ms[$method])) { pub_404(); return; }
    if ($method === null && $sep && $_SERVER['REQUEST_METHOD'] !== 'POST') {   // separate mode: /pay-online lists the per-method pages
        charge_head(setting('chargepay_title', 'Pay online')); echo '<div class="wrap" style="padding-top:28px"><h1>' . e(setting('chargepay_title', 'Pay online')) . '</h1>' . charge_intro() . '<div class="cats">';
        foreach ($ms as $m => [$n, $d]) echo '<a href="' . e(charge_url($m)) . '"><h3 style="margin:0">' . e($n) . '</h3><small>' . e($d) . '</small></a>'; echo '</div></div>'; page_end(); return;
    }
    $err = ''; [$fixed, $min] = charge_amount_rules(); $cur = charge_currency();
    $v = ['name' => '', 'email' => '', 'phone' => '', 'purpose' => '', 'reference' => '', 'amount' => $fixed > 0 ? number_format($fixed, 2, '.', '') : '', 'method' => $method ?? (string)($_GET['method'] ?? '')];
    if (($u = current_user())) { $v['name'] = $u['name']; $v['email'] = $u['email']; }
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check(); if (!empty($_POST['website'])) redirect('');
        foreach (['name', 'email', 'phone', 'purpose', 'reference', 'amount'] as $k) $v[$k] = trim((string)($_POST[$k] ?? ''));
        $v['method'] = $method ?? (string)($_POST['method'] ?? ($ms ? array_key_first($ms) : ''));
        $amt = $fixed > 0 ? $fixed : round((float)str_replace(',', '', $v['amount']), 2);
        if ($v['name'] === '' || !filter_var($v['email'], FILTER_VALIDATE_EMAIL)) $err = 'Please enter your name and a valid email address.';
        elseif (!isset($ms[$v['method']])) $err = 'Please choose a payment method.';
        elseif ($amt < $min || $amt > 10000000) $err = 'Enter an amount of at least ' . $cur . ' ' . number_format($min, 2) . '.';
        elseif (setting('chargepay_need_ref') === '1' && $v['reference'] === '') $err = 'Please enter the reference (manuscript / invoice number).';
        elseif (preg_match('~^[+0-9 ()\-]{0,40}$~', $v['phone']) !== 1) $err = 'Phone number can contain digits, spaces, + ( ) and - only.';
        else {
            q('INSERT INTO charge_payments (name, email, phone, purpose, reference, amount, currency, gateway, status, token) VALUES (?,?,?,?,?,?,?,?,?,?)', [mb_substr($v['name'], 0, 150), mb_substr($v['email'], 0, 190), $v['phone'] ?: null, mb_substr($v['purpose'], 0, 250) ?: null, mb_substr($v['reference'], 0, 190) ?: null, number_format($amt, 2, '.', ''), $cur, $v['method'], 'pending', bin2hex(random_bytes(16))]);
            charge_dispatch((int)last_id(), $v['method']); return;
        }
    }
    charge_head(setting('chargepay_title', 'Pay online'));
    echo '<div class="wrap" style="padding-top:28px"><h1>' . e(setting('chargepay_title', 'Pay online')) . '</h1><div class="prose" style="max-width:680px">' . charge_intro();
    if ($err) echo '<div class="flash err">' . e($err) . '</div>';
    echo '<form method="post" action="' . e($method ? url('pay-online/' . $method) : url('pay-online')) . '">' . csrf_field() . '<div style="display:none"><input name="website" tabindex="-1" autocomplete="off"></div>';
    if ($method === null && count($ms) > 1) {
        echo '<div class="fld"><label>Payment method</label><div class="gwlist">'; $first = true;
        foreach ($ms as $m => [$n, $d]) { $chk = ($v['method'] === $m || ($v['method'] === '' && $first)) ? ' checked' : ''; $first = false; echo '<label class="gwopt"><input type="radio" name="method" value="' . e($m) . '"' . $chk . '> <b>' . e($n) . '</b><small>' . e($d) . '</small></label>'; }
        echo '</div></div>';
    } elseif ($method === null) echo '<input type="hidden" name="method" value="' . e(array_key_first($ms)) . '">';
    else echo '<p><span class="tag gold">' . e($ms[$method][0]) . '</span> <small>' . e($ms[$method][1]) . '</small></p>';
    echo '<div class="row2"><div class="fld"><label>Full name *</label><input name="name" required value="' . e($v['name']) . '"></div><div class="fld"><label>Email *</label><input type="email" name="email" required value="' . e($v['email']) . '"></div></div>';
    echo '<div class="row2"><div class="fld"><label>Phone</label><input name="phone" value="' . e($v['phone']) . '"></div><div class="fld"><label>Reference (manuscript / invoice no.)' . (setting('chargepay_need_ref') === '1' ? ' *' : '') . '</label><input name="reference" value="' . e($v['reference']) . '"' . (setting('chargepay_need_ref') === '1' ? ' required' : '') . '></div></div>';
    echo '<div class="fld"><label>Payment for</label><input name="purpose" value="' . e($v['purpose'] ?: setting('chargepay_purpose')) . '" placeholder="e.g. Book publication charge"></div>';
    echo '<div class="fld"><label>Amount (' . e($cur) . ')' . ($fixed > 0 ? '' : ' *') . '</label>' . ($fixed > 0 ? '<input value="' . e(number_format($fixed, 2)) . '" disabled><span class="hint">Fixed amount</span>' : '<input name="amount" type="number" step="0.01" min="' . e((string)$min) . '" required value="' . e($v['amount']) . '">') . '</div>';
    echo '<button class="btn">Continue to payment</button></form></div></div>'; page_end();
}
function charge_intro(): string { $t = setting('chargepay_intro'); return $t !== '' ? '<div class="rich">' . clean_html($t) . '</div>' : ''; }

function charge_dispatch(int $id, string $method): void {
    $c = one('SELECT * FROM charge_payments WHERE id = ?', [$id]); $minor = minor_units((float)$c['amount'], $c['currency']); $back = url('pay-online' . (charge_mode() === 'separate' ? '/' . $method : ''));
    $fail = function (string $msg) use ($id, $back) { q("UPDATE charge_payments SET status = 'failed' WHERE id = ?", [$id]); flash($msg, 'err'); redirect($back); };
    if ($method === 'razorpay') {
        [$code, $j, $err] = http_call('POST', razorpay_api() . '/orders', ['Content-Type: application/json'], json_encode(['amount' => $minor, 'currency' => $c['currency'], 'receipt' => 'chg' . $id, 'notes' => ['charge_id' => (string)$id]]), setting('pay_razorpay_key') . ':' . setting('pay_razorpay_secret'));
        if ($code !== 200 || empty($j['id'])) $fail('Payment gateway error: ' . ($j['error']['description'] ?? ($err ?: 'could not create the order')));
        q('UPDATE charge_payments SET gateway_ref = ? WHERE id = ?', [$j['id'], $id]);
        $opt = ['key' => setting('pay_razorpay_key'), 'amount' => $minor, 'currency' => $c['currency'], 'order_id' => $j['id'], 'name' => setting('site_name'), 'description' => $c['purpose'] ?: 'Publication charge', 'prefill' => ['name' => $c['name'], 'email' => $c['email'], 'contact' => (string)$c['phone']], 'theme' => ['color' => setting('color_primary', '#14365d')]];
        charge_head('Complete payment'); echo '<div class="wrap" style="padding:40px 20px"><div class="prose" style="max-width:520px;margin:auto;text-align:center"><h2>' . e($c['purpose'] ?: 'Publication charge') . '</h2><p>Amount: <b>' . e($c['currency'] . ' ' . number_format((float)$c['amount'], 2)) . '</b></p>';
        echo '<form id="vf" method="post" action="' . e(url('pay-online/razorpay-verify')) . '">' . csrf_field() . '<input type="hidden" name="razorpay_payment_id" id="rp"><input type="hidden" name="razorpay_order_id" id="ro"><input type="hidden" name="razorpay_signature" id="rs"></form><button class="btn" id="paybtn">Pay now</button></div></div>';
        echo '<script src="https://checkout.razorpay.com/v1/checkout.js"></script><script>const o=' . json_encode($opt, JSON_HEX_TAG | JSON_HEX_AMP) . ';o.handler=function(r){document.getElementById("rp").value=r.razorpay_payment_id;document.getElementById("ro").value=r.razorpay_order_id;document.getElementById("rs").value=r.razorpay_signature;document.getElementById("vf").submit();};const rz=new Razorpay(o);document.getElementById("paybtn").onclick=function(){rz.open()};rz.open();</script>'; page_end(); return;
    }
    if ($method === 'paypal') {
        $tok = paypal_token($perr); if (!$tok) $fail('PayPal error: ' . $perr);
        $order = ['intent' => 'CAPTURE', 'purchase_units' => [['reference_id' => 'chg' . $id, 'custom_id' => 'chg' . $id, 'description' => mb_substr($c['purpose'] ?: 'Publication charge', 0, 120), 'amount' => ['currency_code' => $c['currency'], 'value' => paypal_amount((float)$c['amount'], $c['currency'])]]],
            'application_context' => ['brand_name' => mb_substr(setting('site_name'), 0, 120), 'user_action' => 'PAY_NOW', 'shipping_preference' => 'NO_SHIPPING', 'return_url' => site_url('pay-online/paypal-return'), 'cancel_url' => site_url('pay-online')]];
        [$code, $j, $err] = http_call('POST', paypal_base() . '/v2/checkout/orders', ['Content-Type: application/json', 'Authorization: Bearer ' . $tok, 'PayPal-Request-Id: chg' . $id . '-' . bin2hex(random_bytes(4))], json_encode($order));
        $ap = ''; foreach (($j['links'] ?? []) as $l) if (in_array($l['rel'] ?? '', ['approve', 'payer-action'], true)) $ap = $l['href'];
        if (!in_array($code, [200, 201], true) || empty($j['id']) || !preg_match('~^https?://~', $ap)) $fail('PayPal error: ' . ($j['details'][0]['description'] ?? $j['message'] ?? ($err ?: 'could not create the order')));
        q('UPDATE charge_payments SET gateway_ref = ? WHERE id = ?', [$j['id'], $id]); redirect($ap);
    }
    charge_upi_page($c);
}
function charge_razorpay_verify(): void {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') redirect('pay-online'); csrf_check();
    $oid = (string)($_POST['razorpay_order_id'] ?? ''); $pid = (string)($_POST['razorpay_payment_id'] ?? ''); $sig = (string)($_POST['razorpay_signature'] ?? '');
    $c = one("SELECT * FROM charge_payments WHERE gateway_ref = ? AND gateway = 'razorpay'", [$oid]);
    if ($c && hash_equals(hash_hmac('sha256', $oid . '|' . $pid, setting('pay_razorpay_secret')), $sig)) { charge_mark_paid((int)$c['id'], $pid); redirect('pay-online/receipt/' . $c['id'] . '?k=' . $c['token']); }
    flash('Payment could not be verified. If you were charged, please contact us with your payment details.', 'err'); redirect('pay-online');
}
function charge_paypal_return(): void {
    $oid = (string)($_GET['token'] ?? ''); $c = one("SELECT * FROM charge_payments WHERE gateway_ref = ? AND gateway = 'paypal'", [$oid]);
    if (!$c) { flash('Payment not found.', 'err'); redirect('pay-online'); }
    if ($c['status'] === 'paid') redirect('pay-online/receipt/' . $c['id'] . '?k=' . $c['token']);
    $tok = paypal_token($perr); if (!$tok) { flash('PayPal error: ' . $perr, 'err'); redirect('pay-online'); }
    [$code, $j] = http_call('POST', paypal_base() . '/v2/checkout/orders/' . rawurlencode($oid) . '/capture', ['Content-Type: application/json', 'Authorization: Bearer ' . $tok, 'PayPal-Request-Id: cap-' . $oid], '{}');
    $cap = $j['purchase_units'][0]['payments']['captures'][0] ?? [];
    $okAmt = ($cap['amount']['value'] ?? '') === paypal_amount((float)$c['amount'], $c['currency']) && strtoupper($cap['amount']['currency_code'] ?? '') === strtoupper($c['currency']);
    if (in_array($code, [200, 201], true) && ($j['status'] ?? '') === 'COMPLETED' && ($cap['status'] ?? '') === 'COMPLETED' && $okAmt) { charge_mark_paid((int)$c['id'], (string)($cap['id'] ?? $oid)); redirect('pay-online/receipt/' . $c['id'] . '?k=' . $c['token']); }
    flash('PayPal could not complete the payment. If you were charged, please contact us.', 'err'); redirect('pay-online');
}
function charge_upi_page(array $c): void {
    $vpa = setting('pay_upi_id'); $qr = setting('pay_upi_qr'); $amt = $c['currency'] . ' ' . number_format((float)$c['amount'], 2);
    charge_head('Pay with UPI'); echo '<div class="wrap" style="padding:36px 20px"><div class="prose" style="max-width:600px;margin:auto"><h2 style="margin-top:0">Pay with UPI</h2><p><b>' . e($c['purpose'] ?: 'Publication charge') . '</b><br><span style="font-size:1.3rem;color:var(--c1);font-weight:700">' . e($amt) . '</span></p>';
    echo '<ol style="padding-left:20px;line-height:1.7"><li>Open any UPI app and scan the QR code' . ($vpa ? ' or pay to the UPI ID' : '') . '.</li><li>Pay exactly <b>' . e($amt) . '</b>.</li><li>Enter the <b>UTR / transaction ID</b> below so we can match it.</li></ol><div style="text-align:center;margin:12px 0">';
    if ($qr) echo '<img src="' . e(url('media/site/' . $qr)) . '" alt="UPI QR code" style="max-width:260px;width:100%;border:1px solid var(--line);border-radius:12px;padding:8px;background:#fff">';
    if (setting('pay_upi_name') !== '') echo '<div style="margin-top:8px"><b>' . e(setting('pay_upi_name')) . '</b></div>';
    if ($vpa) echo '<div>UPI ID: <code id="vpa" style="font-size:1.05rem">' . e($vpa) . '</code></div><p><a class="btn" href="' . e(upi_link((float)$c['amount'], 'Charge ' . $c['id'])) . '">Open UPI app (mobile)</a></p>';
    echo '</div>' . (setting('pay_upi_note') !== '' ? '<p class="hint">' . nl2br(e(setting('pay_upi_note'))) . '</p>' : '');
    echo '<form method="post" action="' . e(url('pay-online/upi-submit')) . '" enctype="multipart/form-data">' . csrf_field() . '<input type="hidden" name="cid" value="' . (int)$c['id'] . '"><input type="hidden" name="k" value="' . e($c['token']) . '">';
    echo '<div class="fld"><label>UTR / transaction ID *</label><input name="utr" required pattern="[A-Za-z0-9]{8,30}" maxlength="30" autocomplete="off"></div><div class="fld"><label>Payment screenshot (optional)</label><input type="file" name="proof" accept="image/png,image/jpeg,image/webp"></div><button class="btn">I have paid — submit details</button></form></div></div>'; page_end();
}
function charge_upi_submit(): void {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') redirect('pay-online'); csrf_check();
    $c = one("SELECT * FROM charge_payments WHERE id = ? AND token = ? AND gateway = 'upi' AND status = 'pending'", [(int)($_POST['cid'] ?? 0), (string)($_POST['k'] ?? '')]); if (!$c) { flash('Payment request not found.', 'err'); redirect('pay-online'); }
    $utr = strtoupper(trim($_POST['utr'] ?? '')); $back = url('pay-online/receipt/' . $c['id'] . '?k=' . $c['token']);
    if (!preg_match('~^[A-Z0-9]{8,30}$~', $utr)) { flash('Enter a valid UTR / transaction ID (8–30 letters or digits).', 'err'); charge_upi_page($c); return; }
    if (one("SELECT id FROM charge_payments WHERE gateway = 'upi' AND gateway_ref = ? AND id <> ?", [$utr, $c['id']]) || one("SELECT id FROM payments WHERE gateway = 'upi' AND gateway_ref = ?", [$utr])) { flash('This transaction ID was already submitted. Please check it.', 'err'); redirect('pay-online'); }
    $err = null; $proof = save_upload('proof', ['jpg', 'jpeg', 'png', 'webp'], ROOT . '/storage/proofs', 5 * 1048576, $err); if ($err) { flash('Screenshot: ' . $err, 'err'); redirect('pay-online'); }
    q('UPDATE charge_payments SET gateway_ref = ?, proof_path = ? WHERE id = ?', [$utr, $proof, $c['id']]);
    notify_admin('UPI charge payment to verify', "{$c['name']} <{$c['email']}> — {$c['currency']} " . number_format((float)$c['amount'], 2) . " — " . ($c['purpose'] ?: 'publication charge') . "\nUTR: $utr", site_url('admin/charges'));
    flash('Thank you! We received your UPI payment details and will confirm the payment shortly.'); redirect($back);
}
function charge_mark_paid(int $id, ?string $ref = null): bool {
    $s = q("UPDATE charge_payments SET status = 'paid', gateway_ref = COALESCE(?, gateway_ref) WHERE id = ? AND status = 'pending'", [$ref, $id]); if ($s->rowCount() < 1) return false;
    $c = one('SELECT * FROM charge_payments WHERE id = ?', [$id]); $amt = $c['currency'] . ' ' . number_format((float)$c['amount'], 2);
    notify('charge_received', $c['email'], ['name' => $c['name'], 'title' => $c['purpose'] ?: 'your publication charge', 'amount' => $amt, 'note' => 'PC-' . $c['id'] . ($c['gateway_ref'] ? ' / ' . $c['gateway_ref'] : ''), 'url' => site_url('pay-online/receipt/' . $c['id'] . '?k=' . $c['token'])]);
    notify_admin('Charge payment received', "$amt from {$c['name']} <{$c['email']}> via {$c['gateway']}" . ($c['reference'] ? " — ref {$c['reference']}" : '') . '.', site_url('admin/charges')); return true;
}
function charge_receipt(int $id): void {
    $c = one('SELECT * FROM charge_payments WHERE id = ? AND token = ?', [$id, (string)($_GET['k'] ?? '')]); if (!$c) { pub_404(); return; }
    charge_head('Payment receipt'); $st = ['paid' => ['Paid', 'ok'], 'pending' => ['Waiting for confirmation', 'warn'], 'failed' => ['Not completed', 'err'], 'refunded' => ['Refunded', 'warn']][$c['status']];
    echo '<div class="wrap" style="padding:36px 20px"><div class="prose" style="max-width:600px;margin:auto"><h2 style="margin-top:0">Payment receipt <small>PC-' . (int)$c['id'] . '</small></h2><div class="flash ' . ($st[1] === 'warn' ? 'ok' : $st[1]) . '">' . e($st[0]) . '</div><table class="meta">';
    $row = fn($k, $v) => ($v === null || $v === '') ? '' : '<tr><th>' . e($k) . '</th><td>' . e($v) . '</td></tr>';
    echo $row('Name', $c['name']) . $row('Email', $c['email']) . $row('Phone', $c['phone']) . $row('Payment for', $c['purpose']) . $row('Reference', $c['reference']) . $row('Amount', $c['currency'] . ' ' . number_format((float)$c['amount'], 2)) . $row('Method', CHARGE_METHODS[$c['gateway']][0] ?? $c['gateway']) . $row('Transaction ID', $c['gateway_ref']) . $row('Date', $c['created_at']);
    echo '</table><p><button class="btn ghost" onclick="window.print()">Print receipt</button> <a class="btn" href="' . e(url()) . '">Back to website</a></p></div></div>'; page_end();
}

// ---------------- admin: Publication charges ----------------
function adm_charges(): void {
    if (isset($_GET['proof'])) {
        $r = one('SELECT proof_path FROM charge_payments WHERE id = ?', [(int)$_GET['proof']]); $f = $r && $r['proof_path'] ? ROOT . '/storage/proofs/' . basename($r['proof_path']) : '';
        if (!$f || !is_file($f)) { pub_404(); return; }
        $ext = strtolower(pathinfo($f, PATHINFO_EXTENSION)); header('Content-Type: ' . (['png' => 'image/png', 'webp' => 'image/webp'][$ext] ?? 'image/jpeg')); header('X-Content-Type-Options: nosniff'); header('Cache-Control: private, no-store'); readfile($f); exit;
    }
    $f = in_array($_GET['status'] ?? '', ['pending', 'paid', 'failed', 'refunded'], true) ? $_GET['status'] : ''; $gm = isset(CHARGE_METHODS[$_GET['method'] ?? '']) ? $_GET['method'] : ''; $qs = trim((string)($_GET['q'] ?? ''));
    $w = []; $a = []; if ($f) { $w[] = 'status = ?'; $a[] = $f; } if ($gm) { $w[] = 'gateway = ?'; $a[] = $gm; }
    if ($qs !== '') { $w[] = '(name LIKE ? OR email LIKE ? OR reference LIKE ? OR purpose LIKE ? OR gateway_ref LIKE ?)'; array_push($a, ...array_fill(0, 5, '%' . $qs . '%')); }
    $where = $w ? 'WHERE ' . implode(' AND ', $w) : '';
    if (($_GET['export'] ?? '') === 'csv') {
        while (ob_get_level()) @ob_end_clean(); header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="charge-payments-' . gmdate('Ymd') . '.csv"'); $o = fopen('php://output', 'w'); fwrite($o, "\xEF\xBB\xBF");
        fputcsv($o, ['ID', 'Date', 'Name', 'Email', 'Phone', 'Payment for', 'Reference', 'Amount', 'Currency', 'Method', 'Transaction ID', 'Status', 'Note'], ',', '"', '\\');
        foreach (all("SELECT * FROM charge_payments $where ORDER BY id DESC", $a) as $r) fputcsv($o, ['PC-' . $r['id'], $r['created_at'], $r['name'], $r['email'], $r['phone'], $r['purpose'], $r['reference'], $r['amount'], $r['currency'], $r['gateway'], $r['gateway_ref'], $r['status'], $r['note']], ',', '"', '\\'); exit;
    }
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $op = $_POST['op'] ?? ''; $id = (int)($_POST['id'] ?? 0);
        if ($op === 'settings') {
            set_setting('chargepay_enabled', empty($_POST['chargepay_enabled']) ? '0' : '1'); set_setting('chargepay_mode', ($_POST['chargepay_mode'] ?? '') === 'separate' ? 'separate' : 'combined'); set_setting('chargepay_saved', '1');
            foreach (CHARGE_METHODS as $m => $_) set_setting("chargepay_m_$m", empty($_POST["m_$m"]) ? '0' : '1');
            $cur = strtoupper(trim($_POST['chargepay_currency'] ?? 'INR')); set_setting('chargepay_currency', preg_match('~^[A-Z]{3}$~', $cur) ? $cur : 'INR');
            set_setting('chargepay_amount', (string)max(0, (float)($_POST['chargepay_amount'] ?? 0))); set_setting('chargepay_min', (string)max(1, (float)($_POST['chargepay_min'] ?? 1)));
            set_setting('chargepay_title', trim($_POST['chargepay_title'] ?? '') ?: 'Pay online'); set_setting('chargepay_purpose', trim($_POST['chargepay_purpose'] ?? '')); set_setting('chargepay_intro', clean_html((string)($_POST['chargepay_intro'] ?? '')));
            set_setting('chargepay_need_ref', empty($_POST['chargepay_need_ref']) ? '0' : '1'); $ap = (string)($_POST['chargepay_autopage'] ?? ''); set_setting('chargepay_autopage', one('SELECT slug FROM pages WHERE slug = ?', [$ap]) ? $ap : '');
            flash('Payment page settings saved.');
        } elseif ($op === 'paid') { if (charge_mark_paid($id)) flash('Marked paid; the payer was emailed a receipt.'); }
        elseif ($op === 'reject') { $c = one("SELECT * FROM charge_payments WHERE id = ? AND status = 'pending'", [$id]); if ($c) { q("UPDATE charge_payments SET status = 'failed' WHERE id = ?", [$id]); notify('admin_notice', $c['email'], ['subject' => 'Payment could not be verified', 'note' => "Dear {$c['name']},\n\nWe could not verify your payment (reference " . ($c['gateway_ref'] ?: '—') . "). Please check the details and try again, or contact us.", 'url' => site_url('contact')]); flash('Payment rejected; payer notified.'); } }
        elseif ($op === 'refund') { q("UPDATE charge_payments SET status = 'refunded' WHERE id = ?", [$id]); flash('Marked refunded.'); }
        elseif ($op === 'delete') { $r = one('SELECT proof_path FROM charge_payments WHERE id = ?', [$id]); if ($r) { if ($r['proof_path']) @unlink(ROOT . '/storage/proofs/' . basename($r['proof_path'])); q('DELETE FROM charge_payments WHERE id = ?', [$id]); flash('Payment record deleted.'); } }
        elseif ($op === 'bulk_delete') {
            $ids = array_values(array_filter(array_map('intval', (array)($_POST['ids'] ?? [])))); $n = 0;
            foreach ($ids as $i) { $r = one('SELECT proof_path FROM charge_payments WHERE id = ?', [$i]); if ($r) { if ($r['proof_path']) @unlink(ROOT . '/storage/proofs/' . basename($r['proof_path'])); q('DELETE FROM charge_payments WHERE id = ?', [$i]); $n++; } }
            flash($n ? "$n payment record(s) deleted." : 'Tick the records you want to delete.', $n ? 'ok' : 'err');
        }
        redirect('admin/charges' . ($_GET ? '?' . http_build_query($_GET) : ''));
    }
    $pg = paginate((int)one("SELECT COUNT(*) n FROM charge_payments $where", $a)['n'], per_page(true));
    $rows = all("SELECT * FROM charge_payments $where ORDER BY id DESC LIMIT {$pg['per']} OFFSET {$pg['offset']}", $a); $ms = charge_methods(); $sep = charge_mode() === 'separate';
    admin_start('Publication charges', 'charges'); echo '<h1>Publication charge payments</h1>';
    echo '<form class="panel" method="post">' . csrf_field() . '<input type="hidden" name="op" value="settings"><h3>Payment pages</h3><p class="hint">Stand-alone pages where authors pay a publication / processing charge through Razorpay, PayPal or UPI — no book needed. Gateway keys and the UPI QR are set in <a href="' . e(url('admin/payments')) . '">Payments</a>.</p>';
    echo '<label><input type="checkbox" name="chargepay_enabled" value="1" style="width:auto"' . (charge_on() ? ' checked' : '') . '> <b>Enable payment pages</b></label><div class="row2" style="margin-top:12px"><div class="fld"><label>Page layout</label><select name="chargepay_mode"><option value="combined"' . (!$sep ? ' selected' : '') . '>One page for all methods (/pay-online)</option><option value="separate"' . ($sep ? ' selected' : '') . '>A separate page for each method (/pay-online/razorpay …)</option></select></div>';
    echo '<div class="fld"><label>Add the payment buttons automatically to this page</label><select name="chargepay_autopage"><option value="">— none (I will place a link myself) —</option>'; foreach (all('SELECT slug, title FROM pages ORDER BY title') as $p) echo '<option value="' . e($p['slug']) . '"' . (setting('chargepay_autopage') === $p['slug'] ? ' selected' : '') . '>' . e($p['title']) . ' (/page/' . e($p['slug']) . ')</option>'; echo '</select></div></div>';
    echo '<div class="fld"><label>Payment methods on these pages</label><div class="layout-pick">'; $saved = setting('chargepay_saved') === '1';
    foreach (CHARGE_METHODS as $m => [$n, $d]) { $ready = gateway_ready($m) && !($m === 'upi' && charge_currency() !== 'INR'); echo '<label><input type="checkbox" name="m_' . $m . '" value="1"' . (!$saved || setting("chargepay_m_$m") === '1' ? ' checked' : '') . '><b>' . e($n) . '</b><br><small>' . e($d) . '</small><br>' . (isset($ms[$m]) ? '<span class="tag">Live</span>' : ($ready ? '<span class="badge-empty">Ready — tick &amp; save</span>' : '<span class="badge-empty">' . ($m === 'upi' && charge_currency() !== 'INR' ? 'UPI needs INR' : 'Keys missing') . '</span>')) . '</label>'; }
    echo '</div></div><div class="row3"><div class="fld"><label>Currency</label><input name="chargepay_currency" maxlength="3" value="' . e(charge_currency()) . '"></div><div class="fld"><label>Fixed amount (0 = payer enters it)</label><input type="number" step="0.01" min="0" name="chargepay_amount" value="' . e(setting('chargepay_amount', '0')) . '"></div><div class="fld"><label>Minimum amount</label><input type="number" step="0.01" min="1" name="chargepay_min" value="' . e(setting('chargepay_min', '1')) . '"></div></div>';
    echo '<div class="row2"><div class="fld"><label>Page title</label><input name="chargepay_title" value="' . e(setting('chargepay_title', 'Pay online')) . '"></div><div class="fld"><label>Default “Payment for” text</label><input name="chargepay_purpose" value="' . e(setting('chargepay_purpose')) . '" placeholder="Book publication charge"></div></div>';
    echo '<div class="fld"><label>Text shown above the form (HTML allowed)</label><textarea name="chargepay_intro" rows="3">' . e(setting('chargepay_intro')) . '</textarea></div><label><input type="checkbox" name="chargepay_need_ref" value="1" style="width:auto"' . (setting('chargepay_need_ref') === '1' ? ' checked' : '') . '> Reference (manuscript / invoice no.) is required</label><p><button class="btn">Save</button></p></form>';
    echo '<div class="panel"><h3>Links to put in your Publication Charges page</h3><p class="hint">Type these codes anywhere in a page (Admin → Pages), or copy a link. Buttons appear only while the pages are enabled.</p><table class="t"><tr><th>What you want</th><th>Code / link</th></tr>';
    $lk = fn($t) => '<code>' . e($t) . '</code>';
    echo '<tr><td>Buttons according to the layout above</td><td>' . $lk('[pay]') . '</td></tr><tr><td>One method only</td><td>' . $lk('[pay method="razorpay"]') . ' ' . $lk('[pay method="paypal"]') . ' ' . $lk('[pay method="upi" label="Pay by UPI"]') . '</td></tr><tr><td>Plain web address</td><td>' . $lk('[pay_url]') . ' → <a href="' . e(site_url('pay-online')) . '" target="_blank" rel="noopener">' . e(site_url('pay-online')) . '</a></td></tr>';
    foreach (CHARGE_METHODS as $m => [$n]) echo '<tr><td>' . e($n) . ' page</td><td><a href="' . e(site_url('pay-online/' . $m)) . '" target="_blank" rel="noopener">' . e(site_url('pay-online/' . $m)) . '</a></td></tr>'; echo '</table></div>';
    echo '<div class="panel"><h3>Payments received <span class="tag">' . $pg['total'] . '</span></h3><form method="get" class="listbar"><input name="q" placeholder="Name, email, reference, transaction ID" value="' . e($qs) . '"><select name="status"><option value="">All statuses</option>' . implode('', array_map(fn($x) => '<option' . ($f === $x ? ' selected' : '') . '>' . $x . '</option>', ['pending', 'paid', 'failed', 'refunded'])) . '</select><select name="method"><option value="">All methods</option>' . implode('', array_map(fn($m, $i) => '<option value="' . $m . '"' . ($gm === $m ? ' selected' : '') . '>' . e($i[0]) . '</option>', array_keys(CHARGE_METHODS), CHARGE_METHODS)) . '</select><button class="btn alt">Filter</button> <a class="btn ghost" href="' . e(pager_url(['export' => 'csv', 'page' => null])) . '">Export CSV</a></form>';
    echo '<table class="t"><tr><th style="width:28px"><input type="checkbox" onclick="document.querySelectorAll(\'.chk\').forEach(c=>c.checked=this.checked)" aria-label="Select all"></th><th>Date</th><th>Payer</th><th>Payment for</th><th>Amount</th><th>Method / reference</th><th>Status</th><th></th></tr>';
    foreach ($rows as $r) {
        $upi = $r['gateway'] === 'upi'; $sub = !empty($r['gateway_ref']);
        echo '<tr><td><input type="checkbox" class="chk" name="ids[]" value="' . $r['id'] . '" form="bulk"></td><td>' . e(substr($r['created_at'], 0, 16)) . '<br><small>PC-' . $r['id'] . '</small></td><td><b>' . e($r['name']) . '</b><br><small>' . e($r['email']) . ($r['phone'] ? '<br>' . e($r['phone']) : '') . '</small></td><td>' . e($r['purpose']) . ($r['reference'] ? '<br><small>Ref: ' . e($r['reference']) . '</small>' : '') . '</td><td>' . e($r['currency'] . ' ' . number_format((float)$r['amount'], 2)) . '</td><td>' . e(CHARGE_METHODS[$r['gateway']][0] ?? $r['gateway']);
        if ($sub) echo '<br><small>' . e($r['gateway_ref']) . '</small>'; elseif ($upi) echo '<br><small>waiting for UTR</small>'; if ($r['proof_path']) echo '<br><a href="' . e(url('admin/charges?proof=' . $r['id'])) . '" target="_blank">View screenshot</a>';
        echo '</td><td>' . e($r['status']) . '</td><td style="white-space:nowrap"><form method="post" style="display:flex;gap:4px;flex-wrap:wrap">' . csrf_field() . '<input type="hidden" name="id" value="' . $r['id'] . '">';
        if ($r['status'] === 'pending') { if (!$upi || $sub) echo '<button class="btn sm alt" name="op" value="paid">' . ($upi ? 'Confirm received' : 'Mark paid') . '</button>'; if ($upi && $sub) echo '<button class="btn sm ghost" name="op" value="reject">Reject</button>'; }
        elseif ($r['status'] === 'paid') echo '<button class="btn sm ghost" name="op" value="refund" onclick="return confirm(\'Mark as refunded?\')">Refund</button>';
        echo '<button class="btn sm red" name="op" value="delete" onclick="return confirm(\'Delete this payment record permanently?\')">Delete</button></form></td></tr>';
    }
    if (!$rows) echo '<tr><td colspan="8">No payments yet.</td></tr>';
    echo '</table><form method="post" id="bulk" style="margin-top:8px">' . csrf_field() . '<button class="btn sm red" name="op" value="bulk_delete" onclick="return confirm(\'Delete all ticked payment records permanently?\')">Delete ticked records</button></form>' . pager_html($pg, true) . '</div>'; admin_end();
}
