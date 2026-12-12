<?php
function adm_settings(): void {
    $text = ['site_name' => 'Site name', 'publisher_name' => 'Publisher name (default copyright holder)', 'tagline' => 'Tagline / default meta description', 'home_hero_title' => 'Hero title', 'home_hero_text' => 'Hero text',
        'hero_btn_text' => 'Hero button text (optional)', 'hero_btn_url' => 'Hero button link (optional, e.g. /account/submit)', 'footer_about' => 'Footer about text', 'contact_email' => 'Contact email', 'contact_phone' => 'Contact phone', 'contact_address' => 'Contact address',
        'submission_email' => 'Email address for email-based submissions (shown to authors)', 'notify_email' => 'Admin notification email (new submissions, payments)', 'header_tagline' => 'Header tagline under the publication name (blank = general tagline)'];
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        foreach ($text as $k => $_) set_setting($k, trim($_POST[$k] ?? ''));
        foreach (['color_primary', 'color_secondary'] as $k) if (preg_match('~^#[0-9a-f]{6}$~i', $_POST[$k] ?? '')) set_setting($k, $_POST[$k]);
        if (in_array($_POST['heading_font'] ?? '', HEAD_FONTS, true)) set_setting('heading_font', $_POST['heading_font']);
        if (in_array($_POST['body_font'] ?? '', BODY_FONTS, true)) set_setting('body_font', $_POST['body_font']);
        set_setting('hero_overlay', (string)max(0, min(90, (int)($_POST['hero_overlay'] ?? 55))));
        set_setting('hero_height', in_array($_POST['hero_height'] ?? '', ['compact', 'normal', 'tall'], true) ? $_POST['hero_height'] : 'normal');
        set_setting('hero_align', ($_POST['hero_align'] ?? '') === 'center' ? 'center' : 'left');
        foreach (bar_color_defaults() as $k => $def) {
            if (!empty($_POST['reset_bar_colors'])) { set_setting($k, ''); continue; }
            $v = $_POST[$k] ?? ''; if (!hex_ok($v)) continue;
            if (setting($k) === '' && strtolower($v) === strtolower($def)) continue;   // untouched default stays automatic
            set_setting($k, strtolower($v));
        }
        foreach (['show_empty_categories', 'show_empty_subjects', 'show_empty_types'] as $k) set_setting($k, empty($_POST[$k]) ? '0' : '1');
        foreach (['header_show_oa', 'header_show_peer', 'header_show_doi'] as $k) set_setting($k, empty($_POST[$k]) ? '0' : '1');
        set_setting('header_extra_badges', trim((string)($_POST['header_extra_badges'] ?? ''))); set_setting('footer_html', clean_html((string)($_POST['footer_html'] ?? '')));
        foreach (['per_page_public' => [5, 60, 12], 'per_page_admin' => [5, 200, 20]] as $k => [$lo, $hi, $def]) { $n = (int)($_POST[$k] ?? $def); set_setting($k, (string)(($n >= $lo && $n <= $hi) ? $n : $def)); }
        set_setting('book_layout', array_key_exists($_POST['book_layout'] ?? '', BOOK_LAYOUTS) ? $_POST['book_layout'] : 'classic');
        foreach (['logo' => ['png', 'jpg', 'jpeg', 'webp'], 'favicon' => ['png', 'ico', 'jpg', 'jpeg', 'webp'], 'hero_image' => ['png', 'jpg', 'jpeg', 'webp']] as $f => $exts) {
            $err = null; $n = save_upload($f, $exts, ROOT . '/uploads/site', 8 * 1048576, $err);
            if ($err) flash(ucfirst(str_replace('_', ' ', $f)) . ': ' . $err, 'err');
            elseif ($n) { if (setting($f)) @unlink(ROOT . '/uploads/site/' . basename(setting($f))); set_setting($f, $n); if ($f === 'favicon' && ($gi = @getimagesize(ROOT . '/uploads/site/' . $n)) && $gi[0] !== $gi[1]) flash('Favicon saved, but it is not square (' . $gi[0] . '×' . $gi[1] . '); browsers may crop or stretch it. Use a square image, 64×64 or larger.', 'err'); }
            if (!empty($_POST['remove_' . $f]) && setting($f)) { @unlink(ROOT . '/uploads/site/' . basename(setting($f))); set_setting($f, ''); }
        }
        flash('Settings saved.'); redirect('admin/settings');
    }
    admin_start('Settings', 'settings'); echo '<h1>Branding &amp; settings</h1><form method="post" enctype="multipart/form-data">' . csrf_field() . '<div class="panel"><h3>Site content</h3>';
    foreach ($text as $k => $l) echo '<div class="fld"><label>' . e($l) . '</label><input name="' . $k . '" value="' . e(setting($k)) . '"></div>';
    echo '</div><div class="panel"><h3>Colours, fonts &amp; logo</h3><div class="row2"><div class="fld"><label>Primary colour</label><input type="color" name="color_primary" value="' . e(setting('color_primary', '#14365d')) . '"></div><div class="fld"><label>Secondary colour</label><input type="color" name="color_secondary" value="' . e(setting('color_secondary', '#b8862b')) . '"></div>';
    echo '<div class="fld"><label>Heading font</label><select name="heading_font">'; foreach (HEAD_FONTS as $f) echo '<option' . (setting('heading_font') === $f ? ' selected' : '') . '>' . e($f) . '</option>'; echo '</select></div>';
    echo '<div class="fld"><label>Body font</label><select name="body_font">'; foreach (BODY_FONTS as $f) echo '<option' . (setting('body_font') === $f ? ' selected' : '') . '>' . e($f) . '</option>'; echo '</select></div></div>';
    echo '<div class="fld"><label>Logo (PNG/JPG/WebP)</label><input type="file" name="logo" accept="image/*">' . (setting('logo') ? '<img src="' . url('media/site/' . setting('logo')) . '" height="40" alt=""> <label><input type="checkbox" name="remove_logo" value="1" style="width:auto"> Remove</label>' : '') . '</div>
    <div class="fld"><label>Favicon (browser tab icon — square PNG or ICO, 64×64 or larger)</label><input type="file" name="favicon" accept=".png,.ico,image/png,image/x-icon,image/jpeg,image/webp">' . (setting('favicon') ? '<img src="' . e(url('media/site/' . setting('favicon'))) . '" height="32" width="32" alt="" style="border:1px solid #ddd;border-radius:4px;vertical-align:middle"> <label><input type="checkbox" name="remove_favicon" value="1" style="width:auto"> Remove</label>' : '') . '<span class="hint">Shown on the public site, admin panel and reader. If you do not see it right away, refresh the page (browsers cache icons).</span></div></div>';
    $cv = fn($k, $d) => e(hex_ok(setting($k)) ? setting($k) : $d); $bd = bar_color_defaults();
    $hc = ['color_topbar_bg' => 'Top bar background', 'color_topbar_text' => 'Top bar text', 'color_header_bg' => 'Header background (publication name)', 'color_header_text' => 'Header text', 'color_menu_bg' => 'Menu bar background', 'color_menu_text' => 'Menu bar text', 'color_footer_bg' => 'Footer background', 'color_footer_text' => 'Footer text & links'];
    echo '<div class="panel"><h3>Header &amp; footer colours</h3><p class="hint">Change the background and text colour of the top bar, the header (publication name and menus) and the footer. The preview updates as you pick.</p><div class="row3">';
    foreach ($hc as $k => $l) echo '<div class="fld"><label>' . $l . '</label><input type="color" id="' . $k . '" name="' . $k . '" value="' . $cv($k, $bd[$k]) . '" style="height:44px;padding:3px"></div>';
    echo '</div><div id="hfprev" style="border:1px solid #ddd;border-radius:10px;overflow:hidden;font-size:.9rem"><div id="pv_t" style="padding:6px 14px">✉ contact@example.com &nbsp; Log in &nbsp; Register</div><div id="pv_h" style="padding:14px"><b id="pv_b">' . e(setting('site_name', 'Publication name')) . '</b></div><div id="pv_m" style="padding:9px 14px;display:flex;gap:18px"><span>Home</span><span>Catalogue</span><span>About</span><span>Contact</span></div><div id="pv_f" style="padding:16px 14px">Footer — <u>links</u> and text</div></div>';
    echo '<p style="margin-top:10px"><label><input type="checkbox" name="reset_bar_colors" value="1" style="width:auto"> Reset all header/footer colours to the defaults</label></p></div>';
    echo '<script>(function(){function g(i){return document.getElementById(i)}function u(){var t=g("pv_t"),h=g("pv_h"),f=g("pv_f");t.style.background=g("color_topbar_bg").value;t.style.color=g("color_topbar_text").value;h.style.background=g("color_header_bg").value;h.style.color=g("color_header_text").value;g("pv_m").style.background=g("color_menu_bg").value;g("pv_m").style.color=g("color_menu_text").value;f.style.background=g("color_footer_bg").value;f.style.color=g("color_footer_text").value;}["color_topbar_bg","color_topbar_text","color_header_bg","color_header_text","color_menu_bg","color_menu_text","color_footer_bg","color_footer_text"].forEach(function(i){g(i).addEventListener("input",u)});u();})();</script>';
    echo '<div class="panel"><h3>Header badges &amp; footer</h3><label><input type="checkbox" name="header_show_oa" value="1" style="width:auto"' . (setting('header_show_oa', '1') !== '0' ? ' checked' : '') . '> “Open Access” badge</label> &nbsp; <label><input type="checkbox" name="header_show_peer" value="1" style="width:auto"' . (setting('header_show_peer', '1') !== '0' ? ' checked' : '') . '> “Peer Reviewed” badge</label> &nbsp; <label><input type="checkbox" name="header_show_doi" value="1" style="width:auto"' . (setting('header_show_doi', '1') !== '0' ? ' checked' : '') . '> DOI prefix badge (when a prefix is set)</label>';
    echo '<div class="fld" style="margin-top:10px"><label>Extra header badges (one per line: <code>Label | link</code>, link optional)</label><textarea name="header_extra_badges" rows="3">' . e(setting('header_extra_badges')) . '</textarea></div><div class="fld"><label>Footer extra content (HTML, optional — e.g. a counter, certificate image or link)</label><textarea name="footer_html" rows="3" style="font-family:monospace">' . e(setting('footer_html')) . '</textarea></div></div>';
    echo '<div class="panel"><h3>Empty categories, subjects &amp; book types</h3><p class="hint">By default a category, subject or book type is hidden from visitors until it has at least one published book. Tick to show them anyway (with “0 books”).</p>';
    foreach (['show_empty_categories' => 'Show empty categories (home page, footer, menu, catalogue filter)', 'show_empty_subjects' => 'Show empty subjects (catalogue filter)', 'show_empty_types' => 'Show empty book types (home page, catalogue filter)'] as $k => $l) echo '<label style="display:block;margin:4px 0"><input type="checkbox" name="' . $k . '" value="1" style="width:auto"' . (setting($k) === '1' ? ' checked' : '') . '> ' . $l . '</label>';
    echo '</div>';
    echo '<div class="panel"><h3>Records per page</h3><p class="hint">Default size of paginated lists. Visitors and admins can still pick 10, 20, 50 or 100 on any list; their choice is remembered.</p><div class="row2"><div class="fld"><label>Public pages (catalogue, account lists) — 5 to 60</label><input type="number" min="5" max="60" name="per_page_public" value="' . per_page_default(false) . '"></div><div class="fld"><label>Admin lists — 5 to 200</label><input type="number" min="5" max="200" name="per_page_admin" value="' . per_page_default(true) . '"></div></div></div>';
    echo '<div class="panel"><h3>Book display layout</h3><p class="hint">How books look in the home page, featured list and catalogue.</p><div class="layout-pick">';
    $mini = ['classic' => '<div class="lp col"><i></i><b></b></div>', 'side' => '<div class="lp"><i></i><b></b></div>', 'overlay' => '<div class="lp ov"><i></i></div>'];
    foreach (BOOK_LAYOUTS as $k => $l) echo '<label><input type="radio" name="book_layout" value="' . $k . '"' . (book_layout() === $k ? ' checked' : '') . '><b>' . e($l) . '</b>' . $mini[$k] . '</label>';
    echo '</div></div>';
    echo '<div class="panel"><h3>Home hero image</h3><p class="hint">Recommended 1920×700 px, landscape. Without an image the hero uses your primary colour.</p><div class="fld"><label>Hero background image</label><input type="file" name="hero_image" accept="image/*">' . (setting('hero_image') ? '<img src="' . url('media/site/' . setting('hero_image')) . '" height="70" alt=""> <label><input type="checkbox" name="remove_hero_image" value="1" style="width:auto"> Remove</label>' : '') . '</div>';
    echo '<div class="row3"><div class="fld"><label>Dark overlay (%)</label><input type="number" min="0" max="90" name="hero_overlay" value="' . (int)setting('hero_overlay', '55') . '"></div><div class="fld"><label>Height</label><select name="hero_height">'; foreach (['compact' => 'Compact', 'normal' => 'Normal', 'tall' => 'Tall'] as $k => $l) echo '<option value="' . $k . '"' . (setting('hero_height', 'normal') === $k ? ' selected' : '') . '>' . $l . '</option>'; echo '</select></div>';
    echo '<div class="fld"><label>Text alignment</label><select name="hero_align"><option value="left">Left</option><option value="center"' . (setting('hero_align') === 'center' ? ' selected' : '') . '>Centre</option></select></div></div></div><button class="btn">Save settings</button></form>';
    admin_end();
}

function adm_banners(): void {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $op = $_POST['op'] ?? ''; $id = (int)($_POST['id'] ?? 0);
        if ($op === 'delete') { $r = one('SELECT image FROM banners WHERE id = ?', [$id]); if ($r) { @unlink(ROOT . '/uploads/site/' . basename($r['image'])); q('DELETE FROM banners WHERE id = ?', [$id]); } flash('Banner deleted.'); }
        elseif ($op === 'save') { q('UPDATE banners SET title=?, link_url=?, alt=?, sort_order=?, active=? WHERE id=?', [trim($_POST['title'] ?? '') ?: null, trim($_POST['link_url'] ?? '') ?: null, trim($_POST['alt'] ?? '') ?: null, (int)($_POST['sort_order'] ?? 0), empty($_POST['active']) ? 0 : 1, $id]); flash('Banner saved.'); }
        else {
            $err = null; $img = save_upload('image', ['jpg', 'jpeg', 'png', 'webp'], ROOT . '/uploads/site', 8 * 1048576, $err);
            if ($err || !$img) flash($err ?: 'Choose an image.', 'err');
            else { q('INSERT INTO banners (slug, title, image, link_url, alt, sort_order) VALUES (?,?,?,?,?,?)', [next_slug('banners', 'banners'), trim($_POST['title'] ?? '') ?: null, $img, trim($_POST['link_url'] ?? '') ?: null, trim($_POST['alt'] ?? '') ?: null, (int)($_POST['sort_order'] ?? 0)]); flash('Banner added.'); }
        }
        redirect('admin/banners');
    }
    admin_start('Banners', 'banners'); echo '<h1>Home page banners</h1><p class="hint">Shown as a slider below the hero. Recommended size 1600×400 px (4:1). One banner shows as a static image; several rotate automatically.</p>';
    echo '<form class="panel" method="post" enctype="multipart/form-data">' . csrf_field() . '<h3>Add banner</h3><div class="row2"><div class="fld"><label>Image *</label><input type="file" name="image" accept="image/*" required></div><div class="fld"><label>Link URL (optional)</label><input name="link_url" placeholder="/catalogue or https://…"></div><div class="fld"><label>Caption (optional)</label><input name="title"></div><div class="fld"><label>Alt text</label><input name="alt"></div></div><div class="fld" style="max-width:120px"><label>Order</label><input type="number" name="sort_order" value="0"></div><button class="btn">Upload banner</button></form>';
    $pgb = paginate((int)one('SELECT COUNT(*) n FROM banners')['n'], per_page(true));
    foreach (all("SELECT * FROM banners ORDER BY sort_order, id LIMIT {$pgb['per']} OFFSET {$pgb['offset']}") as $b) {
        echo '<form class="panel" method="post">' . csrf_field() . '<input type="hidden" name="id" value="' . $b['id'] . '"><img src="' . url('media/site/' . $b['image']) . '" style="max-width:100%;max-height:120px;border-radius:6px" alt=""><div class="row3" style="margin-top:10px"><div class="fld"><label>Caption</label><input name="title" value="' . e($b['title']) . '"></div><div class="fld"><label>Link</label><input name="link_url" value="' . e($b['link_url']) . '"></div><div class="fld"><label>Alt text</label><input name="alt" value="' . e($b['alt']) . '"></div></div>';
        echo '<div style="display:flex;gap:12px;align-items:center"><input type="number" name="sort_order" value="' . (int)$b['sort_order'] . '" style="width:90px"><label><input type="checkbox" name="active" value="1" style="width:auto"' . ($b['active'] ? ' checked' : '') . '> Active</label><button class="btn sm alt" name="op" value="save">Save</button><button class="btn sm red" name="op" value="delete" onclick="return confirm(\'Delete banner?\')">Delete</button></div></form>';
    }
    echo pager_html($pgb, true); admin_end();
}

function adm_menus(): void {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') { if (!empty($_POST['reset'])) set_setting('menu_text', ''); else set_setting('menu_text', trim($_POST['menu_text'] ?? '')); flash('Menu saved.'); redirect('admin/menus'); }
    admin_start('Menus', 'menus'); echo '<h1>Navigation menu</h1><form class="panel" method="post">' . csrf_field() . '<p>One item per line as <code>Label | link</code>. Start a line with <code>-</code> to place it in a dropdown under the item above. Links may be <code>/catalogue</code>, <code>/page/about</code> or a full URL. Leave empty to use the automatic menu.</p>';
    echo '<textarea name="menu_text" rows="16" style="font-family:monospace">' . e(setting('menu_text') ?: menu_default_text()) . '</textarea><p><button class="btn">Save menu</button> <button class="btn ghost" name="reset" value="1">Reset to automatic</button></p></form>'; admin_end();
}

function adm_payments(): void {
    if (isset($_GET['proof'])) {   // payment screenshots are private: admin only, streamed from storage/
        $r = one('SELECT proof_path FROM payments WHERE id = ?', [(int)$_GET['proof']]); $f = $r && $r['proof_path'] ? ROOT . '/storage/proofs/' . basename($r['proof_path']) : '';
        if (!$f || !is_file($f)) { pub_404(); return; }
        $ext = strtolower(pathinfo($f, PATHINFO_EXTENSION)); header('Content-Type: ' . (['png' => 'image/png', 'webp' => 'image/webp'][$ext] ?? 'image/jpeg')); header('X-Content-Type-Options: nosniff'); header('Cache-Control: private, no-store'); readfile($f); exit;
    }
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $op = $_POST['op'] ?? '';
        if ($op === 'gateway') {
            $first = 'manual'; foreach (PAY_GATEWAYS as $g => $_) { $on = !empty($_POST['en_' . $g]); set_setting("pay_enabled_$g", $on ? '1' : '0'); if ($on && $first === 'manual') $first = $g; }
            set_setting('pay_enabled_saved', '1'); set_setting('pay_gateway', $first); set_setting('pay_manual_instructions', trim($_POST['pay_manual_instructions'] ?? ''));
            set_setting('pay_razorpay_key', trim($_POST['pay_razorpay_key'] ?? ''));
            set_setting('pay_paypal_client_id', trim($_POST['pay_paypal_client_id'] ?? '')); set_setting('pay_paypal_mode', ($_POST['pay_paypal_mode'] ?? '') === 'live' ? 'live' : 'sandbox');
            foreach (['pay_stripe_secret', 'pay_stripe_webhook_secret', 'pay_razorpay_secret', 'pay_paypal_secret'] as $k) if (trim($_POST[$k] ?? '') !== '') set_setting($k, trim($_POST[$k]));
            $vpa = trim($_POST['pay_upi_id'] ?? ''); if ($vpa !== '' && !preg_match('~^[\w.\-]{2,}@[A-Za-z0-9]{2,}$~', $vpa)) { flash('UPI ID must look like name@bank.', 'err'); $vpa = setting('pay_upi_id'); }
            set_setting('pay_upi_id', $vpa); set_setting('pay_upi_name', trim($_POST['pay_upi_name'] ?? '')); set_setting('pay_upi_note', trim($_POST['pay_upi_note'] ?? ''));
            $qe = null; $qr = save_upload('upi_qr', ['png', 'jpg', 'jpeg', 'webp'], ROOT . '/uploads/site', 3 * 1048576, $qe);
            if ($qe) flash('UPI QR: ' . $qe, 'err'); elseif ($qr) { if (setting('pay_upi_qr')) @unlink(ROOT . '/uploads/site/' . basename(setting('pay_upi_qr'))); set_setting('pay_upi_qr', $qr); }
            if (!empty($_POST['remove_upi_qr']) && setting('pay_upi_qr')) { @unlink(ROOT . '/uploads/site/' . basename(setting('pay_upi_qr'))); set_setting('pay_upi_qr', ''); }
            flash('Payment settings saved.');
        } elseif ($op === 'paid') {
            $r = one('SELECT gateway FROM payments WHERE id = ?', [(int)$_POST['id']]);
            if ($r && mark_paid((int)$_POST['id'], $r['gateway'] === 'upi' ? null : 'manual-approval')) flash('Marked paid; buyer notified and access unlocked.');
        } elseif ($op === 'reject') {
            $r = one('SELECT p.*, u.name, u.email, b.title FROM payments p JOIN users u ON u.id = p.user_id JOIN books b ON b.id = p.book_id WHERE p.id = ? AND p.status = \'pending\'', [(int)$_POST['id']]);
            if ($r) { q("UPDATE payments SET status = 'failed' WHERE id = ?", [$r['id']]); notify('admin_notice', $r['email'], ['subject' => 'Payment could not be verified: ' . $r['title'], 'note' => "Dear {$r['name']},\n\nWe could not verify your UPI payment (reference " . ($r['gateway_ref'] ?: '—') . ") for \"{$r['title']}\". Please check the details and submit the payment again, or contact us.", 'url' => site_url('contact')]); flash('Payment rejected; buyer notified.'); }
        }
        elseif ($op === 'refund') { q("UPDATE payments SET status = 'refunded' WHERE id = ?", [(int)$_POST['id']]); flash('Marked refunded; access removed.'); }
        elseif ($op === 'delete') { $r = one('SELECT proof_path FROM payments WHERE id = ?', [(int)$_POST['id']]); if ($r && $r['proof_path']) @unlink(ROOT . '/storage/proofs/' . basename($r['proof_path'])); q('DELETE FROM payments WHERE id = ?', [(int)$_POST['id']]); flash('Payment record deleted.'); }
        redirect('admin/payments');
    }
    $mask = fn($k) => setting($k) ? '•••• saved (leave blank to keep)' : 'not set';
    admin_start('Payments', 'payments'); echo '<h1>Payments</h1><form class="panel" method="post" enctype="multipart/form-data">' . csrf_field() . '<input type="hidden" name="op" value="gateway"><h3>Payment methods offered to readers</h3><p class="hint">Tick every method you want. If more than one is on, the reader sees a “Choose how to pay” page; with one, they go straight to it. A method is only offered once its keys below are filled in.</p><div class="layout-pick">';
    $enNow = enabled_gateways();
    foreach (PAY_GATEWAYS as $g => [$label, $desc]) { $ready = gateway_ready($g); echo '<label><input type="checkbox" name="en_' . $g . '" value="1"' . (setting('pay_enabled_saved') === '1' ? (setting("pay_enabled_$g") === '1' ? ' checked' : '') : (setting('pay_gateway', 'manual') === $g ? ' checked' : '')) . '><b>' . e($label) . '</b><br><small>' . e($desc) . '</small><br>' . (isset($enNow[$g]) ? '<span class="tag">Live for readers</span>' : ($ready ? '<span class="badge-empty">Ready — tick to offer</span>' : '<span class="badge-empty">Keys missing</span>')) . '</label>'; }
    echo '</div><div class="row2" style="margin-top:14px"><div class="fld"><label>Stripe secret key</label><input type="password" name="pay_stripe_secret" placeholder="' . e($mask('pay_stripe_secret')) . '" autocomplete="off"></div><div class="fld"><label>Stripe webhook signing secret</label><input type="password" name="pay_stripe_webhook_secret" placeholder="' . e($mask('pay_stripe_webhook_secret')) . '" autocomplete="off"></div>';
    echo '<div class="fld"><label>Razorpay key ID</label><input name="pay_razorpay_key" value="' . e(setting('pay_razorpay_key')) . '"></div><div class="fld"><label>Razorpay key secret</label><input type="password" name="pay_razorpay_secret" placeholder="' . e($mask('pay_razorpay_secret')) . '" autocomplete="off"></div></div>';
    echo '<div class="row2"><div class="fld"><label>PayPal Client ID</label><input name="pay_paypal_client_id" value="' . e(setting('pay_paypal_client_id')) . '" autocomplete="off"></div><div class="fld"><label>PayPal Secret</label><input type="password" name="pay_paypal_secret" placeholder="' . e($mask('pay_paypal_secret')) . '" autocomplete="off"></div><div class="fld"><label>PayPal mode</label><select name="pay_paypal_mode"><option value="sandbox"' . (setting('pay_paypal_mode', 'sandbox') === 'sandbox' ? ' selected' : '') . '>Sandbox (testing)</option><option value="live"' . (setting('pay_paypal_mode') === 'live' ? ' selected' : '') . '>Live (real payments)</option></select></div></div>';
    echo '<h3>UPI (your own QR code)</h3><p class="hint">Money comes straight to your UPI account. Readers scan your QR, pay, and send the UTR number; you confirm it below to unlock the book. Offered only for books priced in INR.</p><div class="row2"><div class="fld"><label>UPI QR code image</label><input type="file" name="upi_qr" accept="image/png,image/jpeg,image/webp">' . (setting('pay_upi_qr') ? '<img src="' . url('media/site/' . setting('pay_upi_qr')) . '" height="90" alt="" style="border:1px solid #ddd;border-radius:6px"> <label><input type="checkbox" name="remove_upi_qr" value="1" style="width:auto"> Remove</label>' : '') . '</div>';
    echo '<div><div class="fld"><label>UPI ID (optional, enables “Open UPI app” button)</label><input name="pay_upi_id" value="' . e(setting('pay_upi_id')) . '" placeholder="name@bank"></div><div class="fld"><label>Payee name shown to reader</label><input name="pay_upi_name" value="' . e(setting('pay_upi_name')) . '"></div></div></div><div class="fld"><label>Note for readers (optional)</label><textarea name="pay_upi_note" rows="2">' . e(setting('pay_upi_note')) . '</textarea></div>';
    echo '<div class="fld"><label>Bank transfer instructions (bank details etc.)</label><textarea name="pay_manual_instructions" rows="3">' . e(setting('pay_manual_instructions')) . '</textarea></div><p class="hint">Stripe webhook URL: <code>' . e(site_url('pay/stripe-webhook')) . '</code> (event: checkout.session.completed). Use your gateway\'s test mode first.</p><button class="btn">Save</button></form>';
    echo '<div class="panel"><table class="t"><tr><th>Date</th><th>Buyer</th><th>Book</th><th>Amount</th><th>Method / reference</th><th>Status</th><th></th></tr>';
    $pf = in_array($_GET['pstatus'] ?? '', ['pending', 'paid', 'failed', 'refunded'], true) ? $_GET['pstatus'] : ''; $pw = $pf ? 'WHERE p.status = ?' : ''; $pa = $pf ? [$pf] : [];
    $pgp = paginate((int)one("SELECT COUNT(*) n FROM payments p $pw", $pa)['n'], per_page(true));
    echo '<form method="get" class="listbar"><select name="pstatus"><option value="">All payments</option>' . implode('', array_map(fn($x) => '<option' . ($pf === $x ? ' selected' : '') . '>' . $x . '</option>', ['pending', 'paid', 'failed', 'refunded'])) . '</select><button class="btn alt">Filter</button></form>';
    foreach (all("SELECT p.*, u.name, u.email, b.title FROM payments p JOIN users u ON u.id = p.user_id JOIN books b ON b.id = p.book_id $pw ORDER BY p.created_at DESC, p.id DESC LIMIT {$pgp['per']} OFFSET {$pgp['offset']}", $pa) as $p) {
        $upi = $p['gateway'] === 'upi'; $submitted = !empty($p['gateway_ref']);
        echo '<tr><td>' . e(substr($p['created_at'], 0, 16)) . '</td><td>' . e($p['name']) . '<br><small>' . e($p['email']) . '</small></td><td>' . e($p['title']) . '</td><td>' . e($p['currency'] . ' ' . number_format((float)$p['amount'], 2)) . '</td><td>' . e($p['gateway']);
        if ($upi && $submitted) echo '<br><small>UTR <b>' . e($p['gateway_ref']) . '</b></small>' . ($p['note'] ? '<br><small>' . e($p['note']) . '</small>' : '') . ($p['proof_path'] ? '<br><a href="' . url('admin/payments?proof=' . $p['id']) . '" target="_blank">View screenshot</a>' : '');
        elseif ($upi) echo '<br><small>waiting for reader’s UTR</small>';
        echo '</td><td>' . e($p['status']) . '</td><td style="white-space:nowrap"><form method="post">' . csrf_field() . '<input type="hidden" name="id" value="' . $p['id'] . '">';
        if ($p['status'] === 'pending') {
            if (!$upi || $submitted) echo '<button class="btn sm alt" name="op" value="paid">' . ($upi ? 'Confirm received' : 'Mark paid') . '</button> ';
            if ($upi && $submitted) echo '<button class="btn sm ghost" name="op" value="reject">Reject</button> ';
            echo '<button class="btn sm red" name="op" value="delete" onclick="return confirm(\'Delete this payment record permanently?\')">Delete</button>';
        } elseif ($p['status'] === 'paid') echo '<button class="btn sm ghost" name="op" value="refund" onclick="return confirm(\'Refund and remove access?\')">Refund</button><button class="btn sm red" name="op" value="delete" onclick="return confirm(\'Delete this record permanently? The buyer will lose access to the book.\')">Delete</button>';
        else echo '<button class="btn sm red" name="op" value="delete" onclick="return confirm(\'Delete this payment record permanently?\')">Delete</button>';
        echo '</form></td></tr>';
    }
    echo '</table>' . pager_html($pgp, true) . '</div>'; admin_end();
}

function adm_email(): void {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $op = $_POST['op'] ?? '';
        if ($op === 'smtp') {
            foreach (['smtp_host', 'smtp_port', 'smtp_user', 'smtp_from_email', 'smtp_from_name'] as $k) set_setting($k, trim($_POST[$k] ?? ''));
            set_setting('smtp_encryption', in_array($_POST['smtp_encryption'] ?? '', ['tls', 'ssl', 'none'], true) ? $_POST['smtp_encryption'] : 'tls');
            if (trim($_POST['smtp_pass'] ?? '') !== '') set_setting('smtp_pass', $_POST['smtp_pass']); flash('SMTP settings saved.');
        } elseif ($op === 'test') {
            $to = trim($_POST['test_to'] ?? ''); if (!filter_var($to, FILTER_VALIDATE_EMAIL)) flash('Enter a valid test address.', 'err');
            elseif (send_mail($to, 'Test email from ' . setting('site_name'), "This is a test email.\nIf you can read this, your email settings work.")) flash('Test email sent to ' . $to . '.'); else flash('Sending failed: ' . (one('SELECT error FROM email_log ORDER BY id DESC LIMIT 1')['error'] ?? 'unknown error'), 'err');
        } elseif ($op === 'templates') {
            foreach (MAIL_EVENTS as $ev => $d) { if ($ev === 'admin_notice') continue; set_setting("mail_{$ev}_subject", trim($_POST["s_$ev"] ?? '') ?: $d[0]); set_setting("mail_{$ev}_body", trim($_POST["b_$ev"] ?? '') ?: $d[1]); }
            flash('Email templates saved.');
        }
        redirect('admin/email');
    }
    admin_start('Email', 'email'); echo '<h1>Email &amp; notifications</h1><form class="panel" method="post">' . csrf_field() . '<input type="hidden" name="op" value="smtp"><h3>SMTP</h3><p class="hint">Leave host empty to use PHP mail(). Port 587 + TLS (STARTTLS) or 465 + SSL are typical.</p><div class="row3"><div class="fld"><label>Host</label><input name="smtp_host" value="' . e(setting('smtp_host')) . '"></div><div class="fld"><label>Port</label><input name="smtp_port" value="' . e(setting('smtp_port', '587')) . '"></div><div class="fld"><label>Encryption</label><select name="smtp_encryption">';
    foreach (['tls' => 'TLS (STARTTLS)', 'ssl' => 'SSL', 'none' => 'None'] as $k => $l) echo '<option value="' . $k . '"' . (setting('smtp_encryption', 'tls') === $k ? ' selected' : '') . '>' . $l . '</option>';
    echo '</select></div><div class="fld"><label>Username</label><input name="smtp_user" value="' . e(setting('smtp_user')) . '" autocomplete="off"></div><div class="fld"><label>Password</label><input type="password" name="smtp_pass" placeholder="' . (setting('smtp_pass') ? '•••• saved (leave blank to keep)' : '') . '" autocomplete="new-password"></div><div class="fld"><label>From email</label><input name="smtp_from_email" value="' . e(setting('smtp_from_email')) . '"></div><div class="fld"><label>From name</label><input name="smtp_from_name" value="' . e(setting('smtp_from_name')) . '"></div></div><button class="btn sm alt">Save SMTP</button></form>';
    echo '<form class="panel" method="post" style="display:flex;gap:8px;align-items:end">' . csrf_field() . '<input type="hidden" name="op" value="test"><div class="fld" style="flex:1;margin:0"><label>Send a test email to</label><input name="test_to" type="email" value="' . e(current_user()['email']) . '"></div><button class="btn">Send test</button></form>';
    echo '<form class="panel" method="post">' . csrf_field() . '<input type="hidden" name="op" value="templates"><h3>Email templates</h3><p class="hint">Placeholders: {name} {title} {url} {note} {amount} {doi} {site}. Clearing a field restores the default.</p>';
    foreach (MAIL_EVENTS as $ev => $d) { if ($ev === 'admin_notice') continue; [$s, $b] = mail_template($ev); echo '<div class="crow"><b>' . e(ucwords(str_replace('_', ' ', $ev))) . '</b><div class="fld"><label>Subject</label><input name="s_' . $ev . '" value="' . e($s) . '"></div><div class="fld"><label>Body</label><textarea name="b_' . $ev . '" rows="5">' . e($b) . '</textarea></div></div>'; }
    echo '<button class="btn">Save templates</button></form><div class="panel"><h3>Recent emails</h3><table class="t"><tr><th>When</th><th>To</th><th>Subject</th><th>Status</th></tr>';
    $pge = paginate((int)one('SELECT COUNT(*) n FROM email_log')['n'], per_page(true, 'e'), 'e');
    foreach (all("SELECT * FROM email_log ORDER BY id DESC LIMIT {$pge['per']} OFFSET {$pge['offset']}") as $m) echo '<tr><td>' . e($m['created_at']) . '</td><td>' . e($m['to_email']) . '</td><td>' . e($m['subject']) . '</td><td>' . e($m['status'] . ($m['error'] ? ': ' . $m['error'] : '')) . '</td></tr>';
    echo '</table>' . pager_html($pge, true) . '</div>'; admin_end();
}

function adm_emailsub(): void {
    $types = all('SELECT * FROM book_types ORDER BY sort_order, name'); $cats = all('SELECT * FROM categories ORDER BY sort_order, name'); $subs = all('SELECT * FROM subjects ORDER BY name');
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $t = trim($_POST['title'] ?? ''); $an = trim($_POST['author_name'] ?? ''); $ae = trim($_POST['author_email'] ?? '');
        $ok = $t !== '' && $an !== '' && filter_var($ae, FILTER_VALIDATE_EMAIL) && one('SELECT id FROM subjects WHERE id = ? AND category_id = ?', [(int)$_POST['subject_id'], (int)$_POST['category_id']]) && one('SELECT id FROM book_types WHERE id = ?', [(int)$_POST['book_type_id']]);
        if (!$ok) flash('Title, author name, valid email, type, category and matching subject are required.', 'err');
        else {
            $pe = null; $pdf = save_upload('pdf', ['pdf'], ROOT . '/storage/pdfs', 300 * 1048576, $pe); if ($pe) flash('PDF: ' . $pe, 'err');
            q("INSERT INTO books (title,category_id,subject_id,book_type_id,publisher_name,slug,status,submission_source,author_notes,pdf_path,page_count) VALUES (?,?,?,?,?,?,'submitted','email',?,?,?)", [$t, (int)$_POST['category_id'], (int)$_POST['subject_id'], (int)$_POST['book_type_id'], setting('publisher_name'), next_slug('books', 'books'), trim($_POST['notes'] ?? '') ?: null, $pdf, $pdf ? pdf_page_count(ROOT . '/storage/pdfs/' . $pdf) : null]);
            $id = last_id(); q('INSERT INTO contributors (book_id, role, name, email, sort_order) VALUES (?,?,?,?,0)', [$id, 'author', $an, $ae]);
            $u = one('SELECT id FROM users WHERE email = ?', [$ae]); if ($u) q('UPDATE books SET submitted_by = ? WHERE id = ?', [$u['id'], $id]);
            if (!empty($_POST['send_ack'])) notify('submission_received', $ae, ['name' => $an, 'title' => $t, 'url' => site_url('account')]);
            flash('Email submission recorded. Complete the metadata now.'); redirect('admin/books/edit/' . $id);
        }
    }
    admin_start('Log email submission', 'books'); echo '<h1>Log an email submission</h1><p class="hint">When an author emails ' . e(setting('submission_email') ?: 'your submissions address') . ', record it here to enter it into the workflow. Then finish the details on the next screen.</p><form class="panel" method="post" enctype="multipart/form-data">' . csrf_field();
    echo '<div class="fld"><label>Title *</label><input name="title" required></div><div class="row2"><div class="fld"><label>Author name *</label><input name="author_name" required></div><div class="fld"><label>Author email *</label><input type="email" name="author_email" required></div></div>';
    echo '<div class="row3"><div class="fld"><label>Book type *</label><select name="book_type_id" required>'; foreach ($types as $t) echo '<option value="' . $t['id'] . '">' . e($t['name']) . '</option>'; echo '</select></div><div class="fld"><label>Category *</label><select name="category_id" id="cat" required>'; foreach ($cats as $c) echo '<option value="' . $c['id'] . '">' . e($c['name']) . '</option>'; echo '</select></div><div class="fld"><label>Subject *</label><select name="subject_id" id="sub" required>'; foreach ($subs as $s) echo '<option value="' . $s['id'] . '" data-cat="' . $s['category_id'] . '">' . e($s['name']) . '</option>'; echo '</select></div></div>';
    echo '<div class="fld"><label>Manuscript PDF (attachment from the email)</label><input type="file" name="pdf" accept="application/pdf"></div><div class="fld"><label>Notes</label><textarea name="notes"></textarea></div><label><input type="checkbox" name="send_ack" value="1" checked style="width:auto"> Send the author a "submission received" email</label><p><button class="btn">Record submission</button></p></form>';
    echo '<script>const cat=document.getElementById("cat"),sub=document.getElementById("sub");function fs(){[...sub.options].forEach(o=>{const ok=o.dataset.cat===cat.value;o.hidden=!ok;o.disabled=!ok;});if(sub.selectedOptions[0]&&sub.selectedOptions[0].disabled){const f=[...sub.options].find(o=>!o.disabled);if(f)sub.value=f.value;}}cat.onchange=fs;fs();</script>'; admin_end();
}

function adm_book_note(): void {
    $id = (int)$_POST['id']; $b = one('SELECT * FROM books WHERE id = ?', [$id]); if (!$b) redirect('admin/books');
    $note = trim($_POST['note'] ?? ''); $toAuthor = !empty($_POST['to_author']) ? 1 : 0; $st = $_POST['status'] ?? '';
    if ($note !== '') q('INSERT INTO review_notes (book_id, user_id, note, to_author) VALUES (?,?,?,?)', [$id, current_user()['id'], $note, $toAuthor]);
    if ($st !== '' && isset(STATUSES[$st])) set_book_status($id, $st, $toAuthor ? $note : '');
    elseif ($note !== '' && $toAuthor) { [$to, $name] = book_recipient($b); if ($to) notify('admin_notice', $to, ['subject' => 'Message about your submission: ' . $b['title'], 'note' => "Dear $name,\n\n$note", 'url' => site_url('account')]); }
    flash('Saved.'); redirect('admin/books/edit/' . $id);
}


function sitemap_count(): array {
    return ['books' => (int)one("SELECT COUNT(*) n FROM books WHERE status = 'published'")['n'], 'chapters' => (int)one("SELECT COUNT(*) n FROM chapters c JOIN books b ON b.id = c.book_id WHERE b.status = 'published'")['n'], 'pages' => count(pages_with_content())];
}
function adm_seo(): void {
    $file = ROOT . '/sitemap.xml';
    if (($_GET['download'] ?? '') === '1') { $xml = sitemap_xml(); header('Content-Type: application/xml; charset=utf-8'); header('Content-Disposition: attachment; filename="sitemap.xml"'); echo $xml; exit; }
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $op = $_POST['op'] ?? '';
        if ($op === 'options') {
            set_setting('sitemap_pages', empty($_POST['sitemap_pages']) ? '0' : '1'); set_setting('sitemap_chapters', empty($_POST['sitemap_chapters']) ? '0' : '1');
            set_setting('sitemap_changefreq', in_array($_POST['sitemap_changefreq'] ?? '', ['daily', 'weekly', 'monthly', 'yearly'], true) ? $_POST['sitemap_changefreq'] : 'weekly');
            flash('Sitemap options saved.' . (is_file($file) ? ' Regenerate the static file to apply them.' : ''));
        } elseif ($op === 'generate') {
            if (@file_put_contents($file, sitemap_xml()) === false) flash('Could not write sitemap.xml — the site folder is not writable. Use Download instead.', 'err'); else flash('Static sitemap.xml written to the site root.');
        } elseif ($op === 'renumber') {
            $d = renumber_slugs(); flash($d ? 'Slugs converted to numbers: ' . implode(', ', array_map(fn($k, $v) => "$k $v", array_keys($d), $d)) . '. Old links redirect automatically.' : 'Nothing to convert — every dynamic item already has a numeric slug.');
        } elseif ($op === 'oai') {
            set_setting('oai_enabled', empty($_POST['oai_enabled']) ? '0' : '1'); $em = trim($_POST['oai_admin_email'] ?? '');
            if ($em !== '' && !filter_var($em, FILTER_VALIDATE_EMAIL)) flash('Enter a valid OAI admin email.', 'err'); else { set_setting('oai_admin_email', $em); flash('OAI-PMH settings saved.'); }
        } elseif ($op === 'remove') { if (is_file($file)) @unlink($file); flash('Static file removed — /sitemap.xml is generated live again.'); }
        redirect('admin/seo');
    }
    $n = sitemap_count(); $has = is_file($file);
    admin_start('SEO & Sitemap', 'seo'); echo '<h1>SEO &amp; sitemap</h1><div class="panel"><h3>sitemap.xml</h3><p>Live address: <a href="' . e(site_url('sitemap.xml')) . '" target="_blank">' . e(site_url('sitemap.xml')) . '</a> — always up to date (' . $n['books'] . ' books' . (setting('sitemap_chapters', '1') === '1' ? ', ' . $n['chapters'] . ' chapters' : '') . (setting('sitemap_pages', '1') === '1' ? ', ' . $n['pages'] . ' pages' : '') . ' plus home, catalogue and contact).</p>';
    echo '<p><a class="btn" href="' . url('admin/seo?download=1') . '">⬇ Export / download sitemap.xml</a> ';
    echo '<form method="post" style="display:inline">' . csrf_field() . '<button class="btn alt" name="op" value="generate">Write static sitemap.xml to site root</button></form> ' . ($has ? '<form method="post" style="display:inline">' . csrf_field() . '<button class="btn ghost" name="op" value="remove">Remove static file (back to live)</button></form>' : '') . '</p>';
    echo '<p class="hint">' . ($has ? 'A static sitemap.xml file currently exists and is served instead of the live one — regenerate it after publishing new books.' : 'No static file exists; the live sitemap is served.') . ' Submit the address to Google Search Console. Submitting does not guarantee indexing. Only published books, chapters of published books, and pages with content are listed.</p></div>';
    echo '<form class="panel" method="post">' . csrf_field() . '<input type="hidden" name="op" value="options"><h3>Sitemap options</h3><label><input type="checkbox" name="sitemap_chapters" value="1" style="width:auto"' . (setting('sitemap_chapters', '1') === '1' ? ' checked' : '') . '> Include chapter landing pages</label><br><label><input type="checkbox" name="sitemap_pages" value="1" style="width:auto"' . (setting('sitemap_pages', '1') === '1' ? ' checked' : '') . '> Include content pages</label>';
    echo '<div class="fld" style="max-width:240px;margin-top:10px"><label>Change frequency</label><select name="sitemap_changefreq">'; foreach (['daily', 'weekly', 'monthly', 'yearly'] as $f) echo '<option' . (setting('sitemap_changefreq', 'weekly') === $f ? ' selected' : '') . '>' . $f . '</option>'; echo '</select></div><button class="btn sm alt">Save options</button></form>';
    $pend = slug_pending_counts();
    echo '<div class="panel"><h3>Numeric slugs</h3><p>Every item you add (books, chapters, categories, subjects, book types, new pages, journals, banners) automatically gets the next number — 1, 2, 3… — and numbers are never reused. Predefined slugs (the starting categories, book types, pages and the two journals) are left as they are.</p>';
    if ($pend) { echo '<p><b>Still using title-based slugs:</b> ' . e(implode(', ', array_map(fn($k, $v) => "$k ($v)", array_keys($pend), $pend))) . '.</p><form method="post" onsubmit="return confirm(\'Convert these slugs to numbers? Old links will redirect to the new numbered links.\')">' . csrf_field() . '<button class="btn" name="op" value="renumber">Convert them to numbers now</button></form><p class="hint">Old links keep working: visitors and Google are redirected (301) to the new numbered address.</p>'; }
    else echo '<p class="tag">All dynamic items already use numeric slugs ✔</p>';
    echo '</div>';
    $oaiN = (int)one("SELECT COUNT(*) n FROM books WHERE status = 'published'")['n'] + (int)one("SELECT COUNT(*) n FROM chapters c JOIN books b ON b.id = c.book_id WHERE b.status = 'published'")['n']; $oaiOn = setting('oai_enabled', '1') !== '0';
    echo '<form class="panel" method="post">' . csrf_field() . '<input type="hidden" name="op" value="oai"><h3>OAI-PMH repository &amp; Google Scholar metadata</h3><p>Base URL: <code>' . e(site_url('oai')) . '</code> — ' . ($oaiOn ? '<b style="color:#146c2e">enabled</b>, exposing ' . $oaiN . ' records (published books and their chapters, format oai_dc)' : '<b style="color:#b3261e">disabled</b>') . '.</p>';
    echo '<label><input type="checkbox" name="oai_enabled" value="1" style="width:auto"' . ($oaiOn ? ' checked' : '') . '> Enable the OAI-PMH endpoint</label><div class="fld" style="max-width:380px;margin-top:10px"><label>Repository admin email</label><input name="oai_admin_email" value="' . e(setting('oai_admin_email')) . '" placeholder="' . e(setting('contact_email')) . '"></div><button class="btn sm alt">Save</button>';
    if ($oaiOn) echo '<p style="margin:12px 0 0">Test: ' . implode(' · ', array_map(fn($v, $x) => '<a href="' . e(site_url('oai') . '?verb=' . $v . $x) . '" target="_blank" rel="noopener">' . $v . '</a>', ['Identify', 'ListMetadataFormats', 'ListSets', 'ListIdentifiers', 'ListRecords'], ['', '', '', '&metadataPrefix=oai_dc', '&metadataPrefix=oai_dc'])) . '</p>';
    echo '<p class="hint">Every book and chapter landing page also carries Google Scholar tags (citation_*), Dublin Core tags (DC.*) and Schema.org data. Indexing by search engines is never guaranteed.</p></form>';
    echo '<div class="panel"><h3>Other SEO tools</h3><p><a href="' . url('robots.txt') . '" target="_blank">robots.txt</a> is generated automatically. DOI links and metadata: <a href="' . url('admin/doi') . '">DOI &amp; Crossref</a>.</p></div>'; admin_end();
}

function adm_journals(): void {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $op = $_POST['op'] ?? ''; $id = (int)($_POST['id'] ?? 0);
        if ($op === 'delete') { $r = one('SELECT image FROM journals WHERE id = ?', [$id]); if ($r) { if ($r['image']) @unlink(ROOT . '/uploads/site/' . basename($r['image'])); q('DELETE FROM journals WHERE id = ?', [$id]); } flash('Journal removed.'); redirect('admin/journals'); }
        $name = trim($_POST['name'] ?? ''); $url = trim($_POST['url'] ?? ''); $issn = strtoupper(trim($_POST['issn'] ?? ''));
        if ($name === '' || !preg_match('~^https?://[^\s]+$~i', $url)) flash('Journal name and a full website address (https://…) are required.', 'err');
        elseif ($issn !== '' && !preg_match('~^\d{4}-\d{3}[\dX]$~', $issn)) flash('ISSN must look like 1234-567X.', 'err');
        else {
            $img = null; $err = null; $img = save_upload('image', ['jpg', 'jpeg', 'png', 'webp'], ROOT . '/uploads/site', 3 * 1048576, $err); if ($err) flash('Logo: ' . $err, 'err');
            $f = [$name, trim($_POST['abbreviation'] ?? '') ?: null, $url, $issn ?: null, trim($_POST['description'] ?? '') ?: null, (int)($_POST['sort_order'] ?? 0), empty($_POST['active']) ? 0 : 1];
            try {
            if ($op === 'save' && $id) {
                q('UPDATE journals SET name=?, abbreviation=?, url=?, issn=?, description=?, sort_order=?, active=? WHERE id=?', [...$f, $id]);
                if ($img) { $o = one('SELECT image FROM journals WHERE id = ?', [$id]); if ($o && $o['image']) @unlink(ROOT . '/uploads/site/' . basename($o['image'])); q('UPDATE journals SET image = ? WHERE id = ?', [$img, $id]); }
                if (!empty($_POST['remove_image'])) { $o = one('SELECT image FROM journals WHERE id = ?', [$id]); if ($o && $o['image']) @unlink(ROOT . '/uploads/site/' . basename($o['image'])); q('UPDATE journals SET image = NULL WHERE id = ?', [$id]); }
                flash('Journal saved.');
            } else { q('INSERT INTO journals (name, abbreviation, url, issn, description, sort_order, active, slug, image) VALUES (?,?,?,?,?,?,?,?,?)', [...$f, next_slug('journals', 'journals'), $img]); flash('Journal added.'); }
            } catch (Throwable $ex) { if (function_exists('schema_heal') && preg_match('~Unknown column|doesn.t exist~i', $ex->getMessage())) { $fix = schema_heal(); flash('The database structure was incomplete and has been repaired — please save again.', 'err'); } else flash('Could not save the journal: ' . $ex->getMessage(), 'err'); @mkdir(ROOT . '/storage/logs', 0755, true); @file_put_contents(ROOT . '/storage/logs/error.log', gmdate('c') . ' journals: ' . $ex->getMessage() . "\n", FILE_APPEND); }
        }
        redirect('admin/journals');
    }
    $card = function (array $j) {
        $new = !$j; $j += ['id' => 0, 'name' => '', 'abbreviation' => '', 'url' => '', 'issn' => '', 'description' => '', 'sort_order' => 0, 'active' => 1, 'image' => ''];
        echo '<form class="panel" method="post" enctype="multipart/form-data">' . csrf_field() . '<input type="hidden" name="id" value="' . $j['id'] . '"><h3>' . ($new ? 'Add a journal' : e($j['name'])) . '</h3><div class="row3"><div class="fld"><label>Journal name *</label><input name="name" required value="' . e($j['name']) . '"></div><div class="fld"><label>Short name</label><input name="abbreviation" value="' . e($j['abbreviation']) . '"></div><div class="fld"><label>ISSN</label><input name="issn" value="' . e($j['issn']) . '" placeholder="1234-567X"></div></div>';
        echo '<div class="fld"><label>Journal website address *</label><input name="url" required value="' . e($j['url']) . '" placeholder="https://…"></div><div class="fld"><label>Short description</label><textarea name="description" rows="2">' . e($j['description']) . '</textarea></div><div class="row3"><div class="fld"><label>Logo (optional)</label><input type="file" name="image" accept="image/*">' . ($j['image'] ? '<img src="' . url('media/site/' . $j['image']) . '" height="40" alt=""> <label><input type="checkbox" name="remove_image" value="1" style="width:auto"> remove</label>' : '') . '</div><div class="fld"><label>Order</label><input type="number" name="sort_order" value="' . (int)$j['sort_order'] . '"></div><div class="fld"><label><input type="checkbox" name="active" value="1" style="width:auto"' . ($j['active'] ? ' checked' : '') . '> Show on website</label></div></div>';
        echo '<button class="btn sm alt" name="op" value="' . ($new ? 'add' : 'save') . '">' . ($new ? 'Add journal' : 'Save') . '</button>' . ($new ? '' : ' <button class="btn sm red" name="op" value="delete" onclick="return confirm(\'Remove this journal?\')">Delete</button>') . '</form>';
    };
    admin_start('Journals', 'journals'); echo '<h1>Journals</h1><p class="hint">Shown as cards in the “Our Journals” side section on the home page and catalogue. Only the details you fill in are displayed; a card without a website address is not shown.</p>';
    $pgj = paginate((int)one('SELECT COUNT(*) n FROM journals')['n'], per_page(true));
    foreach (all("SELECT * FROM journals ORDER BY sort_order, id LIMIT {$pgj['per']} OFFSET {$pgj['offset']}") as $j) $card($j);
    echo pager_html($pgj, true); $card([]); admin_end();
}


function adm_check(): void {
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['op'] ?? '') === 'thumbs') {
        $n = 0; foreach (all("SELECT id, cover_path FROM books WHERE cover_path IS NOT NULL AND cover_path <> ''") as $b) {
            $src = ROOT . '/uploads/covers/' . basename($b['cover_path']); $tn = pathinfo($b['cover_path'], PATHINFO_FILENAME) . '.jpg';
            if (is_file($src) && !is_file(ROOT . '/uploads/thumbs/' . $tn) && make_thumb($src, ROOT . '/uploads/thumbs/' . $tn)) { q('UPDATE books SET thumb_path = ? WHERE id = ?', [$tn, $b['id']]); $n++; }
        }
        flash("$n thumbnail(s) rebuilt from the original covers."); redirect('admin/check');
    }
    $ok = fn($b) => $b ? '<span class="tag">OK</span>' : '<span class="badge-empty">Problem</span>';
    admin_start('System Check', 'check'); echo '<h1>System check</h1><p class="hint">Useful after moving the site (XAMPP → cPanel, new server, new domain).</p>';
    echo '<div class="panel"><h3>Server</h3><table class="t"><tr><td>PHP version</td><td>' . e(PHP_VERSION) . '</td><td>' . $ok(version_compare(PHP_VERSION, '8.1.0', '>=')) . ' needs 8.1 or newer</td></tr>';
    foreach (['pdo_mysql', 'mbstring', 'curl', 'gd', 'dom', 'iconv', 'openssl', 'ctype', 'json'] as $x) echo '<tr><td>Extension ' . $x . '</td><td>' . (extension_loaded($x) ? 'loaded' : 'missing') . '</td><td>' . $ok(extension_loaded($x)) . '</td></tr>';
    echo '<tr><td>Detected site address</td><td colspan="2">' . e(site_url()) . ' <small>(folder: ' . e(BASE === '' ? '/' : BASE) . ')</small></td></tr></table></div>';
    echo '<div class="panel"><h3>Folders &amp; protection files</h3><table class="t">';
    foreach (['uploads/covers', 'uploads/thumbs', 'uploads/site', 'storage/pdfs', 'storage/previews', 'storage/proofs'] as $d) echo '<tr><td>' . $d . '</td><td>' . (is_dir(ROOT . "/$d") ? (is_writable(ROOT . "/$d") ? 'exists, writable' : 'exists, NOT writable (set permission 755; owner must be your cPanel user)') : 'missing — create it') . '</td><td>' . $ok(is_dir(ROOT . "/$d") && is_writable(ROOT . "/$d")) . '</td></tr>';
    foreach ([['.htaccess', 'site .htaccess (pretty URLs)'], ['uploads/.htaccess', 'uploads/.htaccess'], ['storage/.htaccess', 'storage/.htaccess (keeps PDFs private)'], ['app/.htaccess', 'app/.htaccess']] as [$f, $l]) echo '<tr><td>' . e($l) . '</td><td>' . (is_file(ROOT . "/$f") ? 'present' : 'MISSING — hidden files are skipped by some zip tools; copy it from the original package') . '</td><td>' . $ok(is_file(ROOT . "/$f")) . '</td></tr>';
    echo '</table></div>';
    // files referenced in the database but absent on disk
    $checks = [['Book covers', "SELECT title t, cover_path f FROM books WHERE cover_path <> ''", 'uploads/covers'], ['Book thumbnails', "SELECT title t, thumb_path f FROM books WHERE thumb_path <> ''", 'uploads/thumbs'], ['Book PDFs', "SELECT title t, pdf_path f FROM books WHERE pdf_path <> ''", 'storage/pdfs'], ['Preview PDFs', "SELECT title t, preview_pdf_path f FROM books WHERE preview_pdf_path <> ''", 'storage/previews'],
        ['Chapter PDFs', "SELECT title t, pdf_path f FROM chapters WHERE pdf_path <> ''", 'storage/pdfs'], ['Banners', "SELECT COALESCE(title, 'banner') t, image f FROM banners", 'uploads/site'], ['Journal logos', "SELECT name t, image f FROM journals WHERE image <> ''", 'uploads/site'], ['Payment screenshots', "SELECT gateway_ref t, proof_path f FROM payments WHERE proof_path <> ''", 'storage/proofs']];
    foreach (['logo', 'favicon', 'hero_image', 'pay_upi_qr'] as $k) if (setting($k) !== '') $checks[] = [ucfirst(str_replace('_', ' ', $k)), "SELECT '" . $k . "' t, v f FROM settings WHERE k = '" . $k . "'", 'uploads/site'];
    echo '<div class="panel"><h3>Files the database expects</h3><p class="hint">The database stores only file names — the files themselves live in <code>uploads/</code> and <code>storage/</code> and must be copied separately.</p><table class="t"><tr><th>Type</th><th>Expected</th><th>Missing</th><th>Folder</th></tr>';
    $anyMissing = false; $detail = '';
    foreach ($checks as [$label, $sql, $dir]) {
        $rows = all($sql); $miss = array_values(array_filter($rows, fn($r) => !is_file(ROOT . "/$dir/" . basename((string)$r['f'])))); if ($miss) $anyMissing = true;
        echo '<tr><td>' . e($label) . '</td><td>' . count($rows) . '</td><td>' . ($miss ? '<span class="badge-empty">' . count($miss) . ' missing</span>' : '<span class="tag">0</span>') . '</td><td>' . e($dir) . '</td></tr>';
        foreach (array_slice($miss, 0, 5) as $m) $detail .= '<li>' . e($label) . ': <code>' . e($dir . '/' . $m['f']) . '</code> — ' . e($m['t']) . '</li>';
    }
    echo '</table>' . ($detail ? '<p><b>Examples of missing files:</b></p><ul>' . $detail . '</ul><p class="hint">Copy these files from the old site into the same folders (File Manager → upload, or FTP). Keep the exact file names.</p>' : '') . (!$anyMissing ? '<p class="tag">Every file referenced in the database exists ✔</p>' : '') . '<form method="post" style="margin-top:10px">' . csrf_field() . '<button class="btn sm ghost" name="op" value="thumbs">Rebuild missing thumbnails from covers</button></form></div>';
    // leftovers of the old address
    $old = ["%localhost%", "%127.0.0.1%"]; $hits = [];
    foreach ([['Pages', "SELECT slug x FROM pages WHERE content LIKE ? OR content LIKE ?"], ['Settings (menu, texts…)', "SELECT k x FROM settings WHERE v LIKE ? OR v LIKE ?"], ['Books (DOI target URL)', "SELECT slug x FROM books WHERE doi_resource_url LIKE ? OR doi_resource_url LIKE ?"], ['Chapters (DOI target URL)', "SELECT slug x FROM chapters WHERE doi_resource_url LIKE ? OR doi_resource_url LIKE ?"], ['Banners (links)', "SELECT slug x FROM banners WHERE link_url LIKE ? OR link_url LIKE ?"]] as [$l, $sql]) { $r = all($sql, $old); if ($r) $hits[] = $l . ': ' . implode(', ', array_slice(array_column($r, 'x'), 0, 6)); }
    $sm = ROOT . '/sitemap.xml'; if (is_file($sm) && preg_match('~localhost|127\.0\.0\.1~', (string)file_get_contents($sm))) $hits[] = 'Static sitemap.xml still lists the old address — regenerate it in SEO &amp; Sitemap.';
    echo '<div class="panel"><h3>Old address left over</h3>' . ($hits ? '<ul><li>' . implode('</li><li>', array_map(fn($h) => str_contains($h, '&amp;') ? $h : e($h), $hits)) . '</li></ul><p class="hint">These still contain <code>localhost</code>/<code>127.0.0.1</code>. Edit them to the new address.</p>' : '<p class="tag">No leftover localhost addresses found ✔</p>') . '</div>';
    admin_end();
}


function safe_htaccess_files(): array {
    $deny = "<IfModule mod_authz_core.c>\n  Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n  Order deny,allow\n  Deny from all\n</IfModule>\n";
    return [
        ROOT . '/app/.htaccess' => "# Private: never served to browsers\n" . $deny,
        ROOT . '/storage/.htaccess' => "# Private: never served to browsers\n" . $deny,
        ROOT . '/uploads/.htaccess' => "# Never execute scripts from the upload folders (no php_flag/Options, so it cannot cause a 500 error on any host)\n<FilesMatch \"(?i)\\.(php[0-9]?|phtml|phar|pl|py|cgi|sh)$\">\n  <IfModule mod_authz_core.c>\n    Require all denied\n  </IfModule>\n  <IfModule !mod_authz_core.c>\n    Order allow,deny\n    Deny from all\n  </IfModule>\n</FilesMatch>\n",
    ];
}
/** Every file the database points to, with where it should be on disk. */
function referenced_files(): array {
    $f = [];
    foreach (all('SELECT id, title, cover_path, thumb_path, pdf_path, preview_pdf_path FROM books') as $b) {
        if ($b['cover_path']) $f[] = ['Book cover', $b['title'], 'uploads/covers/' . basename($b['cover_path']), 'books', 'cover_path', $b['id']];
        if ($b['thumb_path']) $f[] = ['Cover thumbnail', $b['title'], 'uploads/thumbs/' . basename($b['thumb_path']), 'books', 'thumb_path', $b['id']];
        if ($b['pdf_path']) $f[] = ['Book PDF', $b['title'], 'storage/pdfs/' . basename($b['pdf_path']), null, null, 0];
        if ($b['preview_pdf_path']) $f[] = ['Preview PDF', $b['title'], 'storage/previews/' . basename($b['preview_pdf_path']), null, null, 0];
    }
    foreach (all('SELECT c.title, c.pdf_path FROM chapters c WHERE c.pdf_path IS NOT NULL') as $c) $f[] = ['Chapter PDF', $c['title'], 'storage/pdfs/' . basename($c['pdf_path']), null, null, 0];
    foreach (['logo' => 'Logo', 'favicon' => 'Favicon', 'hero_image' => 'Hero image', 'pay_upi_qr' => 'UPI QR code'] as $k => $l) if (setting($k) !== '') $f[] = [$l, '', 'uploads/site/' . basename(setting($k)), null, null, 0];
    foreach (all('SELECT id, title, image FROM banners') as $b) $f[] = ['Banner', (string)$b['title'], 'uploads/site/' . basename($b['image']), null, null, 0];
    foreach (all('SELECT name, image FROM journals WHERE image IS NOT NULL') as $j) $f[] = ['Journal logo', $j['name'], 'uploads/site/' . basename($j['image']), null, null, 0];
    return $f;
}
function adm_tools(): void {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $op = $_POST['op'] ?? '';
        if ($op === 'perms') {
            $n = 0; foreach ([ROOT . '/uploads', ROOT . '/storage'] as $base) { if (!is_dir($base)) { @mkdir($base, 0755, true); continue; }
                $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);
                foreach ($it as $p) { if ($p->isDir()) @chmod($p->getPathname(), 0755); else { @chmod($p->getPathname(), 0644); $n++; } } @chmod($base, 0755); }
            foreach (['covers', 'thumbs', 'site'] as $d) if (!is_dir(ROOT . '/uploads/' . $d)) @mkdir(ROOT . '/uploads/' . $d, 0755, true);
            foreach (['pdfs', 'previews', 'proofs'] as $d) if (!is_dir(ROOT . '/storage/' . $d)) @mkdir(ROOT . '/storage/' . $d, 0755, true);
            flash("Permissions fixed on $n files; missing folders recreated.");
        } elseif ($op === 'heal') {
            $d = schema_heal(); flash($d ? 'Database structure repaired: ' . implode('; ', $d) . '.' : 'Database structure is complete — nothing to repair.', $d && preg_grep('~^FAILED~', $d) ? 'err' : 'ok');
        } elseif ($op === 'clearlog') { @unlink(ROOT . '/storage/logs/error.log'); flash('Error log cleared.');
        } elseif ($op === 'htaccess') {
            $ok = 0; foreach (safe_htaccess_files() as $path => $txt) if (@file_put_contents($path, $txt) !== false) $ok++; flash("$ok protection files rewritten in the safe, host-compatible form.");
        } elseif ($op === 'thumbs') {
            $n = 0; foreach (all('SELECT id, cover_path FROM books WHERE cover_path IS NOT NULL') as $b) {
                $src = ROOT . '/uploads/covers/' . basename($b['cover_path']); if (!is_file($src)) continue;
                $tn = pathinfo($b['cover_path'], PATHINFO_FILENAME) . '.jpg'; if (make_thumb($src, ROOT . '/uploads/thumbs/' . $tn)) { q('UPDATE books SET thumb_path = ? WHERE id = ?', [$tn, $b['id']]); $n++; } }
            flash("$n thumbnails rebuilt from the original covers.");
        } elseif ($op === 'backslash') {
            $n = 0; foreach (scandir(ROOT) ?: [] as $nm) {
                if (strpos($nm, '\\') === false || !is_file(ROOT . '/' . $nm)) continue; $rel = str_replace('\\', '/', $nm);
                if (!preg_match('~^(uploads|storage|assets)/[A-Za-z0-9._/-]+$~', $rel) || strpos($rel, '..') !== false) continue;
                @mkdir(dirname(ROOT . '/' . $rel), 0755, true); if (@rename(ROOT . '/' . $nm, ROOT . '/' . $rel)) { @chmod(ROOT . '/' . $rel, 0644); $n++; }
            }
            flash("$n files moved into their correct folders.");
        } elseif ($op === 'clean') {
            $n = 0; foreach (referenced_files() as [$kind, $name, $rel, $tbl, $col, $id]) if ($tbl && !is_file(ROOT . '/' . $rel)) { q("UPDATE $tbl SET $col = NULL WHERE id = ?", [$id]); $n++; }
            flash("$n broken cover references cleared — those books now show the placeholder until you upload a new cover.");
        }
        redirect('admin/tools');
    }
    $files = referenced_files(); $missing = []; $unreadable = 0;
    foreach ($files as $r) { $p = ROOT . '/' . $r[2]; if (!is_file($p)) $missing[] = $r; elseif (!is_readable($p) || !(fileperms($p) & 0004)) $unreadable++; }
    $dirsOk = []; foreach (['uploads/covers', 'uploads/thumbs', 'uploads/site', 'storage/pdfs', 'storage/previews'] as $d) $dirsOk[$d] = is_dir(ROOT . '/' . $d) && is_writable(ROOT . '/' . $d);
    $stray = 0; foreach (scandir(ROOT) ?: [] as $nm) if (strpos($nm, '\\') !== false && is_file(ROOT . '/' . $nm)) $stray++;
    admin_start('Site repair', 'tools'); echo '<h1>Site repair &amp; health</h1><p class="hint">Use this after moving the site to another hosting account. Copy the <b>uploads</b> and <b>storage</b> folders together with the database; this page shows what is missing and fixes common problems.</p>';
    echo '<div class="stats"><div class="stat"><b>' . count($files) . '</b>files referenced</div><div class="stat"><b style="color:' . ($missing ? '#b42318' : '#146c2e') . '">' . count($missing) . '</b>missing on disk</div><div class="stat"><b style="color:' . ($unreadable ? '#b42318' : '#146c2e') . '">' . $unreadable . '</b>not readable by the web server</div></div>';
    echo '<div class="panel"><h3>Folders</h3><p>'; foreach ($dirsOk as $d => $ok) echo '<span class="tag' . ($ok ? '' : ' gold') . '">' . ($ok ? '✓ ' : '✗ ') . e($d) . '</span>'; echo '</p><p class="hint">Images that cannot be loaded directly are automatically loaded through PHP, so covers and logos still appear even if file permissions are wrong. Fixing permissions below makes them load directly (faster).</p></div>';
    echo '<div class="panel"><h3>Fixes</h3><form method="post" style="display:flex;gap:8px;flex-wrap:wrap">' . csrf_field() . '<button class="btn alt" name="op" value="perms">Fix permissions &amp; recreate folders</button><button class="btn alt" name="op" value="thumbs">Rebuild cover thumbnails</button><button class="btn ghost" name="op" value="htaccess">Rewrite protection (.htaccess) files safely</button><button class="btn alt" name="op" value="heal">Repair database structure</button>';
    echo '<button class="btn red" name="op" value="clean" onclick="return confirm(\'Clear database references to covers that are missing from the disk?\')">Clear broken cover references</button></form></div>';
    if ($stray) echo '<div class="panel" style="border-left:4px solid #b42318"><h3>' . $stray . ' file(s) landed in the wrong place</h3><p>Your zip was made on Windows, so file names contain backslashes (like <code>uploads\covers\name.jpg</code>) instead of being inside folders. This is the usual reason images vanish after moving from XAMPP to cPanel.</p><form method="post">' . csrf_field() . '<button class="btn" name="op" value="backslash">Move them into the correct folders</button></form></div>';
    $log = ROOT . '/storage/logs/error.log';
    if (is_file($log)) { $ln = array_slice(file($log, FILE_IGNORE_NEW_LINES) ?: [], -15); echo '<div class="panel"><h3>Recent errors <span class="tag gold">' . count($ln) . '</span></h3><pre style="white-space:pre-wrap;font-size:.8rem;max-height:260px;overflow:auto">' . e(implode("\n", array_reverse($ln))) . '</pre><form method="post">' . csrf_field() . '<button class="btn sm red" name="op" value="clearlog">Clear log</button></form></div>'; }
    echo '<div class="panel"><h3>Image test</h3><p class="hint">The first books with a cover. The picture is loaded exactly the way visitors get it. “No cover” means the file is not at the path shown.</p><table class="t"><tr><th>Book</th><th>File on disk</th><th>Result</th></tr>';
    foreach (all('SELECT title, cover_path, thumb_path FROM books WHERE cover_path IS NOT NULL ORDER BY id DESC LIMIT 4') as $b) {
        $cp = ROOT . '/uploads/covers/' . basename($b['cover_path']); $ex = is_file($cp);
        echo '<tr><td>' . e($b['title']) . '</td><td><code>uploads/covers/' . e(basename($b['cover_path'])) . '</code><br>' . ($ex ? 'found, ' . round(filesize($cp) / 1024) . ' KB, permission ' . substr(sprintf('%o', fileperms($cp)), -4) : '<b style="color:#b42318">NOT FOUND on this server</b>') . '</td><td><img src="' . e(url('media/thumbs/' . basename($b['thumb_path'] ?: $b['cover_path']))) . '" width="60" alt=""></td></tr>';
    }
    echo '</table><p class="hint">Site folder on this server: <code>' . e(ROOT) . '</code></p></div>';
    echo '<div class="panel"><h3>Missing files</h3>'; if (!$missing) echo '<p>Nothing is missing. ✓</p>'; else {
        echo '<p class="hint">These are in the database but not on the disk. Copy them from the old hosting (same folder and file name), or upload the file again from the book/branding page.</p><table class="t"><tr><th>Type</th><th>Item</th><th>Expected file</th></tr>';
        foreach (array_slice($missing, 0, 200) as $r) echo '<tr><td>' . e($r[0]) . '</td><td>' . e($r[1]) . '</td><td><code>' . e($r[2]) . '</code></td></tr>'; echo '</table>'; }
    echo '</div>'; admin_end();
}
