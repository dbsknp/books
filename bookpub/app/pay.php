<?php
const PAY_GATEWAYS = [
    'stripe' => ['Card (Stripe)', 'Visa, Mastercard, American Express and more'],
    'razorpay' => ['UPI / Cards / Netbanking (Razorpay)', 'Pay with UPI, debit or credit card, netbanking or wallet'],
    'paypal' => ['PayPal', 'Pay with your PayPal account or a card'],
    'upi' => ['UPI (scan QR)', 'Scan the QR code with any UPI app (GPay, PhonePe, Paytm, BHIM…) — INR only'],
    'manual' => ['Bank transfer', 'Access unlocks after we confirm your payment'],
];
function gateway_ready(string $g): bool {
    return match ($g) {
        'stripe' => setting('pay_stripe_secret') !== '',
        'razorpay' => setting('pay_razorpay_key') !== '' && setting('pay_razorpay_secret') !== '',
        'paypal' => setting('pay_paypal_client_id') !== '' && setting('pay_paypal_secret') !== '',
        'upi' => setting('pay_upi_qr') !== '' || setting('pay_upi_id') !== '',
        'manual' => true, default => false,
    };
}
/** Gateways the reader may choose from: switched on in Admin → Payments AND fully configured. */
function enabled_gateways(?string $currency = null): array {
    $saved = setting('pay_enabled_saved') === '1'; $out = [];
    foreach (PAY_GATEWAYS as $g => $info) {
        $on = $saved ? setting("pay_enabled_$g") === '1' : setting('pay_gateway', 'manual') === $g;
        if ($g === 'upi' && $currency !== null && strtoupper($currency) !== 'INR') continue;   // UPI works in rupees only
        if ($on && gateway_ready($g)) $out[$g] = $info;
    }
    return $out;
}
function pay_choose_page(array $b, array $u, array $enabled): void {
    page_start('Choose payment method', ['extra_head' => '<meta name="robots" content="noindex">']);
    echo '<div class="wrap" style="padding:36px 20px"><div class="prose" style="max-width:560px;margin:auto"><h2 style="margin-top:0">Choose how to pay</h2>';
    echo '<div style="display:flex;gap:14px;align-items:center;margin-bottom:16px"><img src="' . e(cover_url($b)) . '" width="64" style="border-radius:4px;aspect-ratio:2/3;object-fit:cover" alt=""><div><b>' . e($b['title']) . '</b><br><span style="font-size:1.25rem;color:var(--c1);font-weight:700">' . e($b['currency'] . ' ' . number_format((float)$b['price'], 2)) . '</span><br><small>Full access in the online reader</small></div></div>';
    echo '<form method="post" action="' . url('pay/' . $b['slug']) . '">' . csrf_field();
    foreach ($enabled as $g => [$label, $desc]) echo '<button class="gwbtn" name="gateway" value="' . e($g) . '"><b>' . e($label) . '</b><small>' . e($desc) . '</small><span aria-hidden="true">→</span></button>';
    echo '</form><p style="text-align:center;margin:14px 0 0"><a href="' . url('book/' . $b['slug']) . '">← Back to book</a></p></div></div>';
    page_end();
}
const ZERO_DEC = ['BIF', 'CLP', 'DJF', 'GNF', 'JPY', 'KMF', 'KRW', 'MGA', 'PYG', 'RWF', 'UGX', 'VND', 'VUV', 'XAF', 'XOF', 'XPF'];
function razorpay_api(): string { global $CFG; return !empty($CFG['razorpay_api']) ? rtrim((string)$CFG['razorpay_api'], '/') : 'https://api.razorpay.com/v1'; }
function minor_units(float $amt, string $cur): int { return in_array(strtoupper($cur), ZERO_DEC, true) ? (int)round($amt) : (int)round($amt * 100); }

function http_call(string $method, string $url, array $headers = [], ?string $body = null, ?string $basic = null): array {
    if (!function_exists('curl_init')) return [0, null, 'PHP cURL extension is not enabled'];
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 25, CURLOPT_CUSTOMREQUEST => $method, CURLOPT_HTTPHEADER => $headers, CURLOPT_SSL_VERIFYPEER => true]);
    if ($body !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
    if ($basic) curl_setopt($ch, CURLOPT_USERPWD, $basic);
    $r = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); $err = curl_error($ch);   // curl_close() removed: no-op since PHP 8.0 and deprecated in 8.5 (handle is freed automatically)
    return [$code, $r === false ? null : json_decode((string)$r, true), $err];
}
function mark_paid(int $pid, ?string $ref = null): bool {
    $s = q("UPDATE payments SET status = 'paid', gateway_ref = COALESCE(?, gateway_ref) WHERE id = ? AND status = 'pending'", [$ref, $pid]);
    if ($s->rowCount() < 1) return false;
    $p = one('SELECT p.*, u.name, u.email, b.title, b.slug FROM payments p JOIN users u ON u.id = p.user_id JOIN books b ON b.id = p.book_id WHERE p.id = ?', [$pid]);
    $amt = $p['currency'] . ' ' . number_format((float)$p['amount'], 2);
    notify('payment_received', $p['email'], ['name' => $p['name'], 'title' => $p['title'], 'amount' => $amt, 'url' => site_url('read/' . $p['slug'])]);
    notify_admin('Payment received: ' . $p['title'], "$amt from {$p['name']} <{$p['email']}> via {$p['gateway']}.", site_url('admin/payments'));
    return true;
}

function pay_route(array $s): void {
    $a = $s[0] ?? '';
    if ($a === 'stripe-webhook') { pay_stripe_webhook(); return; }
    $u = current_user();
    if (!$u) { flash('Please log in to continue.', 'err'); $_SESSION['next'] = 'book/' . $a; redirect('login'); }
    if ($a === 'stripe-return') { pay_stripe_return($u); return; }
    if ($a === 'paypal-return') { pay_paypal_return($u); return; }
    if ($a === 'upi-submit') { pay_upi_submit($u); return; }
    if ($a === 'razorpay-verify') { pay_razorpay_verify($u); return; }
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') redirect('book/' . $a);
    csrf_check();
    $b = one("SELECT * FROM books WHERE slug = ? AND status = 'published' AND access_mode = 'paid'", [$a]); if (!$b) { pub_404(); return; }
    if (has_paid((int)$u['id'], (int)$b['id'])) redirect('read/' . $b['slug']);
    $enabled = enabled_gateways($b['currency']);
    if (!$enabled) { flash('Online purchase is not available right now. Please contact us.', 'err'); redirect('book/' . $b['slug']); }
    $gw = (string)($_POST['gateway'] ?? '');
    if ($gw === '') { if (count($enabled) === 1) $gw = array_key_first($enabled); else { pay_choose_page($b, $u, $enabled); return; } }
    if (!isset($enabled[$gw])) { flash('Please choose a valid payment method.', 'err'); redirect('book/' . $b['slug']); }
    q("DELETE FROM payments WHERE user_id = ? AND book_id = ? AND status = 'pending' AND gateway NOT IN ('manual', 'upi')", [$u['id'], $b['id']]);
    $reuse = $gw === 'upi' ? one("SELECT id FROM payments WHERE user_id = ? AND book_id = ? AND gateway = 'upi' AND status = 'pending' ORDER BY id DESC LIMIT 1", [$u['id'], $b['id']]) : null;
    if ($reuse) $pid = (int)$reuse['id'];
    else { q('INSERT INTO payments (user_id, book_id, amount, currency, gateway, status) VALUES (?,?,?,?,?,?)', [$u['id'], $b['id'], $b['price'], $b['currency'], $gw, 'pending']); $pid = last_id(); }
    if ($gw === 'upi') { pay_upi_page($b, $u, (int)$pid); return; }
    $minor = minor_units((float)$b['price'], $b['currency']);
    if ($gw === 'stripe') {
        $f = http_build_query(['mode' => 'payment', 'success_url' => site_url('pay/stripe-return') . '?sid={CHECKOUT_SESSION_ID}', 'cancel_url' => site_url('book/' . $b['slug']), 'client_reference_id' => $pid, 'customer_email' => $u['email'],
            'metadata' => ['payment_id' => $pid], 'line_items' => [['quantity' => 1, 'price_data' => ['currency' => strtolower($b['currency']), 'unit_amount' => $minor, 'product_data' => ['name' => $b['title']]]]]]);
        [$code, $j, $err] = http_call('POST', 'https://api.stripe.com/v1/checkout/sessions', ['Authorization: Bearer ' . setting('pay_stripe_secret'), 'Content-Type: application/x-www-form-urlencoded'], $f);
        if ($code === 200 && !empty($j['url'])) { q('UPDATE payments SET gateway_ref = ? WHERE id = ?', [$j['id'], $pid]); redirect($j['url']); }
        q("UPDATE payments SET status = 'failed' WHERE id = ?", [$pid]); flash('Payment gateway error: ' . ($j['error']['message'] ?? $err ?: 'could not start checkout'), 'err'); redirect('book/' . $b['slug']);
    }
    if ($gw === 'razorpay') {
        [$code, $j, $err] = http_call('POST', razorpay_api() . '/orders', ['Content-Type: application/json'], json_encode(['amount' => $minor, 'currency' => strtoupper($b['currency']), 'receipt' => 'bk' . $pid, 'notes' => ['payment_id' => (string)$pid]]), setting('pay_razorpay_key') . ':' . setting('pay_razorpay_secret'));
        if ($code !== 200 || empty($j['id'])) { q("UPDATE payments SET status = 'failed' WHERE id = ?", [$pid]); flash('Payment gateway error: ' . ($j['error']['description'] ?? $err ?: 'could not create order'), 'err'); redirect('book/' . $b['slug']); }
        q('UPDATE payments SET gateway_ref = ? WHERE id = ?', [$j['id'], $pid]);
        $opt = ['key' => setting('pay_razorpay_key'), 'amount' => $minor, 'currency' => strtoupper($b['currency']), 'order_id' => $j['id'], 'name' => setting('site_name'), 'description' => $b['title'], 'prefill' => ['name' => $u['name'], 'email' => $u['email']], 'theme' => ['color' => setting('color_primary', '#14365d')]];
        page_start('Complete payment', ['extra_head' => '<meta name="robots" content="noindex">']);
        echo '<div class="wrap" style="padding:40px 20px"><div class="prose" style="max-width:520px;margin:auto;text-align:center"><h2>' . e($b['title']) . '</h2><p>Amount: <b>' . e($b['currency'] . ' ' . number_format((float)$b['price'], 2)) . '</b></p>';
        echo '<form id="vf" method="post" action="' . url('pay/razorpay-verify') . '">' . csrf_field() . '<input type="hidden" name="razorpay_payment_id" id="rp"><input type="hidden" name="razorpay_order_id" id="ro"><input type="hidden" name="razorpay_signature" id="rs"></form>';
        echo '<button class="btn" id="paybtn">Pay now</button></div></div><script src="https://checkout.razorpay.com/v1/checkout.js"></script><script>const o=' . json_encode($opt, JSON_HEX_TAG | JSON_HEX_AMP) . ';o.handler=function(r){document.getElementById("rp").value=r.razorpay_payment_id;document.getElementById("ro").value=r.razorpay_order_id;document.getElementById("rs").value=r.razorpay_signature;document.getElementById("vf").submit();};const rz=new Razorpay(o);document.getElementById("paybtn").onclick=function(){rz.open()};rz.open();</script>';
        page_end(); return;
    }
    if ($gw === 'paypal') {
        $tok = paypal_token($perr);
        if (!$tok) { q("UPDATE payments SET status = 'failed' WHERE id = ?", [$pid]); flash('PayPal error: ' . $perr, 'err'); redirect('book/' . $b['slug']); }
        $order = ['intent' => 'CAPTURE', 'purchase_units' => [['reference_id' => 'bk' . $pid, 'custom_id' => (string)$pid, 'description' => mb_substr($b['title'], 0, 120),
            'amount' => ['currency_code' => strtoupper($b['currency']), 'value' => paypal_amount((float)$b['price'], $b['currency'])]]],
            'application_context' => ['brand_name' => mb_substr(setting('site_name'), 0, 120), 'user_action' => 'PAY_NOW', 'shipping_preference' => 'NO_SHIPPING', 'return_url' => site_url('pay/paypal-return'), 'cancel_url' => site_url('book/' . $b['slug'])]];
        [$code, $j, $err] = http_call('POST', paypal_base() . '/v2/checkout/orders', ['Content-Type: application/json', 'Authorization: Bearer ' . $tok, 'PayPal-Request-Id: bk' . $pid . '-' . bin2hex(random_bytes(4))], json_encode($order));
        $approve = ''; foreach (($j['links'] ?? []) as $l) if (($l['rel'] ?? '') === 'approve' || ($l['rel'] ?? '') === 'payer-action') $approve = $l['href'];
        if (in_array($code, [200, 201], true) && !empty($j['id']) && str_starts_with($approve, 'https://')) { q('UPDATE payments SET gateway_ref = ? WHERE id = ?', [$j['id'], $pid]); redirect($approve); }
        q("UPDATE payments SET status = 'failed' WHERE id = ?", [$pid]); flash('PayPal error: ' . ($j['details'][0]['description'] ?? $j['message'] ?? $err ?: 'could not create the order'), 'err'); redirect('book/' . $b['slug']);
    }
    // manual / bank transfer
    flash('Your purchase request is recorded. ' . (setting('pay_manual_instructions') ?: 'The publisher will contact you with payment instructions.') . ' Access unlocks once payment is confirmed.');
    notify_admin('Manual payment pending: ' . $b['title'], "{$u['name']} <{$u['email']}> requested access ({$b['currency']} {$b['price']}).", site_url('admin/payments'));
    redirect('book/' . $b['slug']);
}
function pay_stripe_return(array $u): void {
    $sid = (string)($_GET['sid'] ?? ''); $p = one("SELECT p.*, b.slug FROM payments p JOIN books b ON b.id = p.book_id WHERE p.gateway_ref = ? AND p.user_id = ? AND p.gateway = 'stripe'", [$sid, $u['id']]);
    if (!$p) { flash('Payment not found.', 'err'); redirect('account'); }
    [$code, $j] = http_call('GET', 'https://api.stripe.com/v1/checkout/sessions/' . rawurlencode($sid), ['Authorization: Bearer ' . setting('pay_stripe_secret')]);
    if ($code === 200 && ($j['payment_status'] ?? '') === 'paid' && (int)($j['amount_total'] ?? -1) === minor_units((float)$p['amount'], $p['currency'])) { mark_paid((int)$p['id']); flash('Payment successful — the full book is unlocked.'); redirect('read/' . $p['slug']); }
    flash('We have not received confirmation yet. If you were charged, access unlocks automatically within a minute.', 'err'); redirect('book/' . $p['slug']);
}
function pay_stripe_webhook(): void {
    $payload = file_get_contents('php://input'); $sig = $_SERVER['HTTP_STRIPE_SIGNATURE'] ?? ''; $secret = setting('pay_stripe_webhook_secret');
    $t = ''; $v1 = []; foreach (explode(',', $sig) as $part) { [$k, $v] = array_pad(explode('=', trim($part), 2), 2, ''); if ($k === 't') $t = $v; if ($k === 'v1') $v1[] = $v; }
    $calc = hash_hmac('sha256', $t . '.' . $payload, $secret); $ok = false; foreach ($v1 as $x) if (hash_equals($calc, $x)) $ok = true;
    if (!$secret || !$ok || abs(time() - (int)$t) > 300) { http_response_code(400); exit('bad signature'); }
    $ev = json_decode($payload, true); $o = $ev['data']['object'] ?? [];
    if (($ev['type'] ?? '') === 'checkout.session.completed' && ($o['payment_status'] ?? '') === 'paid') {
        $p = one('SELECT * FROM payments WHERE id = ?', [(int)($o['client_reference_id'] ?? 0)]);
        if ($p && (int)($o['amount_total'] ?? -1) === minor_units((float)$p['amount'], $p['currency'])) mark_paid((int)$p['id']);
    }
    echo 'ok';
}
function pay_razorpay_verify(array $u): void {
    csrf_check();
    $oid = (string)($_POST['razorpay_order_id'] ?? ''); $pidr = (string)($_POST['razorpay_payment_id'] ?? ''); $sig = (string)($_POST['razorpay_signature'] ?? '');
    $p = one("SELECT p.*, b.slug FROM payments p JOIN books b ON b.id = p.book_id WHERE p.gateway_ref = ? AND p.user_id = ? AND p.gateway = 'razorpay'", [$oid, $u['id']]);
    if ($p && hash_equals(hash_hmac('sha256', $oid . '|' . $pidr, setting('pay_razorpay_secret')), $sig)) { mark_paid((int)$p['id'], $oid); flash('Payment successful — the full book is unlocked.'); redirect('read/' . $p['slug']); }
    flash('Payment could not be verified. If you were charged, contact us.', 'err'); redirect($p ? 'book/' . $p['slug'] : 'account');
}

function paypal_base(): string { global $CFG; if (!empty($CFG['paypal_base'])) return rtrim((string)$CFG['paypal_base'], '/'); return setting('pay_paypal_mode', 'sandbox') === 'live' ? 'https://api-m.paypal.com' : 'https://api-m.sandbox.paypal.com'; }
function paypal_amount(float $amt, string $cur): string { return number_format($amt, in_array(strtoupper($cur), ['JPY', 'HUF', 'TWD'], true) ? 0 : 2, '.', ''); }
function paypal_token(?string &$err = null): ?string {
    [$code, $j, $e] = http_call('POST', paypal_base() . '/v1/oauth2/token', ['Accept: application/json', 'Content-Type: application/x-www-form-urlencoded'], 'grant_type=client_credentials', setting('pay_paypal_client_id') . ':' . setting('pay_paypal_secret'));
    if ($code === 200 && !empty($j['access_token'])) return $j['access_token'];
    $err = $j['error_description'] ?? $e ?: 'could not authenticate (check Client ID, Secret and Live/Sandbox mode)'; return null;
}
function pay_paypal_return(array $u): void {
    $oid = (string)($_GET['token'] ?? '');
    $p = one("SELECT p.*, b.slug FROM payments p JOIN books b ON b.id = p.book_id WHERE p.gateway_ref = ? AND p.user_id = ? AND p.gateway = 'paypal'", [$oid, $u['id']]);
    if (!$p) { flash('Payment not found.', 'err'); redirect('account'); }
    if ($p['status'] === 'paid') redirect('read/' . $p['slug']);
    $tok = paypal_token($perr); if (!$tok) { flash('PayPal error: ' . $perr, 'err'); redirect('book/' . $p['slug']); }
    [$code, $j, $err] = http_call('POST', paypal_base() . '/v2/checkout/orders/' . rawurlencode($oid) . '/capture', ['Content-Type: application/json', 'Authorization: Bearer ' . $tok, 'PayPal-Request-Id: cap-' . $oid], '{}');
    $cap = $j['purchase_units'][0]['payments']['captures'][0] ?? [];
    $okAmt = ($cap['amount']['value'] ?? '') === paypal_amount((float)$p['amount'], $p['currency']) && strtoupper($cap['amount']['currency_code'] ?? '') === strtoupper($p['currency']);
    if (in_array($code, [200, 201], true) && ($j['status'] ?? '') === 'COMPLETED' && ($cap['status'] ?? '') === 'COMPLETED' && $okAmt) {
        mark_paid((int)$p['id'], (string)($cap['id'] ?? $oid)); flash('Payment successful — the full book is unlocked.'); redirect('read/' . $p['slug']);
    }
    $already = ($j['details'][0]['issue'] ?? '') === 'ORDER_ALREADY_CAPTURED';
    flash($already ? 'This payment was already processed.' : 'PayPal could not complete the payment' . (($cap['status'] ?? '') === 'PENDING' ? ' (it is pending review — access unlocks after approval)' : '') . '. If you were charged, please contact us.', 'err');
    redirect('book/' . $p['slug']);
}

function upi_link(float $amount, string $note): string {
    return 'upi://pay?' . http_build_query(['pa' => setting('pay_upi_id'), 'pn' => setting('pay_upi_name', setting('site_name')), 'am' => number_format($amount, 2, '.', ''), 'cu' => 'INR', 'tn' => $note], '', '&', PHP_QUERY_RFC3986);
}
function pay_upi_page(array $b, array $u, int $pid): void {
    $p = one('SELECT * FROM payments WHERE id = ? AND user_id = ?', [$pid, $u['id']]); if (!$p) { pub_404(); return; }
    $amt = $b['currency'] . ' ' . number_format((float)$b['price'], 2); $vpa = setting('pay_upi_id'); $qr = setting('pay_upi_qr');
    page_start('Pay with UPI', ['extra_head' => '<meta name="robots" content="noindex">']);
    echo '<div class="wrap" style="padding:36px 20px"><div class="prose" style="max-width:600px;margin:auto"><h2 style="margin-top:0">Pay with UPI</h2>';
    echo '<div style="display:flex;gap:14px;align-items:center;margin-bottom:14px"><img src="' . e(cover_url($b)) . '" width="64" style="border-radius:4px;aspect-ratio:2/3;object-fit:cover" alt=""><div><b>' . e($b['title']) . '</b><br><span style="font-size:1.3rem;color:var(--c1);font-weight:700">' . e($amt) . '</span></div></div>';
    if (!empty($p['gateway_ref'])) {
        echo '<div class="flash ok">We have received your payment details (reference <b>' . e($p['gateway_ref']) . '</b>). Your access unlocks as soon as we confirm the payment. You will get an email.</div><p><a class="btn" href="' . url('book/' . $b['slug']) . '">Back to book</a> <a class="btn ghost" href="' . url('account') . '">My account</a></p></div></div>'; page_end(); return;
    }
    echo '<ol style="padding-left:20px;line-height:1.7"><li>Open any UPI app and scan the QR code' . ($vpa ? ' or pay to the UPI ID' : '') . '.</li><li>Pay exactly <b>' . e($amt) . '</b>.</li><li>Enter the <b>UTR / transaction ID</b> from the payment receipt below, so we can match it.</li></ol>';
    echo '<div style="text-align:center;margin:12px 0">';
    if ($qr) echo '<img src="' . e(url('media/site/' . $qr)) . '" alt="UPI QR code" style="max-width:260px;width:100%;border:1px solid var(--line);border-radius:12px;padding:8px;background:#fff">';
    if (setting('pay_upi_name') !== '') echo '<div style="margin-top:8px"><b>' . e(setting('pay_upi_name')) . '</b></div>';
    if ($vpa) echo '<div>UPI ID: <code id="vpa" style="font-size:1.05rem">' . e($vpa) . '</code> <button type="button" class="btn sm ghost" onclick="navigator.clipboard&&navigator.clipboard.writeText(document.getElementById(\'vpa\').textContent);this.textContent=\'Copied\'">Copy</button></div>';
    if ($vpa) echo '<p><a class="btn" href="' . e(upi_link((float)$b['price'], 'Book order ' . $pid)) . '">Open UPI app (mobile)</a></p>';
    echo '</div>';
    if (setting('pay_upi_note') !== '') echo '<p class="hint">' . nl2br(e(setting('pay_upi_note'))) . '</p>';
    echo '<form method="post" action="' . url('pay/upi-submit') . '" enctype="multipart/form-data">' . csrf_field() . '<input type="hidden" name="pid" value="' . $pid . '">';
    echo '<div class="fld"><label>UTR / transaction ID *</label><input name="utr" required pattern="[A-Za-z0-9]{8,30}" maxlength="30" placeholder="e.g. 412345678901" autocomplete="off"><span class="hint">12-digit UTR (or reference number) shown after payment.</span></div>';
    echo '<div class="fld"><label>Your name or UPI ID (optional)</label><input name="note" maxlength="200"></div><div class="fld"><label>Payment screenshot (optional)</label><input type="file" name="proof" accept="image/png,image/jpeg,image/webp"></div>';
    echo '<button class="btn">I have paid — submit details</button></form></div></div>'; page_end();
}
function pay_upi_submit(array $u): void {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') redirect('account');
    csrf_check();
    $p = one("SELECT p.*, b.slug, b.title FROM payments p JOIN books b ON b.id = p.book_id WHERE p.id = ? AND p.user_id = ? AND p.gateway = 'upi' AND p.status = 'pending'", [(int)($_POST['pid'] ?? 0), $u['id']]);
    if (!$p) { flash('Payment request not found.', 'err'); redirect('account'); }
    $utr = strtoupper(trim($_POST['utr'] ?? ''));
    if (!preg_match('~^[A-Z0-9]{8,30}$~', $utr)) { flash('Enter a valid UTR / transaction ID (8–30 letters or digits).', 'err'); redirect('book/' . $p['slug']); }
    if (one("SELECT id FROM payments WHERE gateway = 'upi' AND gateway_ref = ? AND id <> ?", [$utr, $p['id']])) { flash('This transaction ID was already submitted. Please check it.', 'err'); redirect('book/' . $p['slug']); }
    $err = null; $proof = save_upload('proof', ['jpg', 'jpeg', 'png', 'webp'], ROOT . '/storage/proofs', 5 * 1048576, $err);
    if ($err) { flash('Screenshot: ' . $err, 'err'); redirect('book/' . $p['slug']); }
    q('UPDATE payments SET gateway_ref = ?, note = ?, proof_path = ? WHERE id = ?', [$utr, mb_substr(trim($_POST['note'] ?? ''), 0, 250) ?: null, $proof, $p['id']]);
    notify_admin('UPI payment to verify: ' . $p['title'], "{$u['name']} <{$u['email']}> paid {$p['currency']} " . number_format((float)$p['amount'], 2) . " via UPI.\nUTR: $utr", site_url('admin/payments'));
    flash('Thank you! We received your UPI payment details. Access unlocks once we confirm the payment.'); redirect('book/' . $p['slug']);
}
