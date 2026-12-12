<?php
const MAIL_EVENTS = [
    'submission_received' => ['Submission received: {title}', "Dear {name},\n\nThank you for submitting \"{title}\". We have received your submission and our editorial team will review it shortly.\n\nYou can track its status at any time:\n{url}\n\nKind regards,\n{site}"],
    'revision_requested' => ['Revision requested: {title}', "Dear {name},\n\nOur editors have reviewed \"{title}\" and request a revision.\n\n{note}\n\nPlease update your submission here:\n{url}\n\nKind regards,\n{site}"],
    'approved' => ['Approved for publication: {title}', "Dear {name},\n\nWe are pleased to tell you that \"{title}\" has been approved for publication.\n\n{note}\n\nKind regards,\n{site}"],
    'published' => ['Published: {title}', "Dear {name},\n\n\"{title}\" is now published and available online:\n{url}\n\nThank you for publishing with {site}.\n\nKind regards,\n{site}"],
    'rejected' => ['Decision on your submission: {title}', "Dear {name},\n\nThank you for considering {site}. After review we are unable to accept \"{title}\" for publication.\n\n{note}\n\nKind regards,\n{site}"],
    'payment_received' => ['Payment received: {title}', "Dear {name},\n\nWe have received your payment of {amount} for \"{title}\". The complete book is now unlocked in the online reader:\n{url}\n\nThank you,\n{site}"],
    'doi_assigned' => ['DOI assigned: {title}', "Dear {name},\n\nA DOI has been assigned: {doi}\n\nTitle: {title}\nLink: {url}\n\nKind regards,\n{site}"],
    'password_reset' => ['Reset your password', "Dear {name},\n\nUse the link below to choose a new password (valid for 1 hour):\n{url}\n\nIf you did not request this, ignore this email.\n\n{site}"],
    'charge_received' => ['Payment received: {title}', "Dear {name},\n\nWe have received your payment of {amount} for {title}.\n\nPayment reference: {note}\nReceipt: {url}\n\nThank you,\n{site}"],
    'admin_notice' => ['{subject}', "{note}\n\n{url}"],
];

function mail_template(string $event): array {
    $d = MAIL_EVENTS[$event];
    return [setting("mail_{$event}_subject", $d[0]), setting("mail_{$event}_body", $d[1])];
}
/** Sends a templated email. $v keys: name,title,url,note,amount,doi,subject */
function notify(string $event, string $to, array $v = []): bool {
    if (!filter_var($to, FILTER_VALIDATE_EMAIL) || !isset(MAIL_EVENTS[$event])) return false;
    [$sub, $body] = mail_template($event);
    $v += ['name' => 'Author', 'title' => '', 'url' => '', 'note' => '', 'amount' => '', 'doi' => '', 'subject' => '', 'site' => setting('site_name')];
    $rep = function (string $t) use ($v) { foreach ($v as $k => $x) $t = str_replace('{' . $k . '}', (string)$x, $t); return $t; };
    return send_mail($to, trim($rep($sub)), trim(preg_replace("~\n{3,}~", "\n\n", $rep($body))));
}
function notify_admin(string $subject, string $note, string $url = ''): void {
    $to = setting('notify_email', setting('contact_email'));
    if ($to) notify('admin_notice', $to, ['subject' => $subject, 'note' => $note, 'url' => $url]);
}
function mail_html(string $text): string {
    $c = setting('color_primary', '#14365d');
    $body = nl2br(preg_replace('~(https?://[^\s<]+)~', '<a href="$1">$1</a>', e($text)), false);
    $body = preg_replace('~(https?://[^\s<&]+)~', '$1', $body);
    return '<div style="background:#f3f5f9;padding:24px 0;font-family:Arial,sans-serif"><div style="max-width:600px;margin:auto;background:#fff;border-radius:8px;overflow:hidden"><div style="background:' . e($c) . ';color:#fff;padding:18px 24px;font-size:20px;font-weight:bold">' . e(setting('site_name')) . '</div><div style="padding:24px;line-height:1.6;color:#222;font-size:15px">' . $body . '</div><div style="padding:14px 24px;background:#fafbfc;color:#888;font-size:12px">' . e(setting('site_name')) . '</div></div></div>';
}
function send_mail(string $to, string $subject, string $text): bool {
    $to = preg_replace('~[\r\n]+~', '', $to); $subject = preg_replace('~[\r\n]+~', ' ', $subject);
    $html = mail_html($text); $err = null;
    $from = setting('smtp_from_email', setting('contact_email', 'noreply@' . preg_replace('~:\d+$~', '', site_host())));
    $fromName = preg_replace('~[\r\n"]+~', '', setting('smtp_from_name', setting('site_name', 'Publisher')));
    if (setting('smtp_host') !== '') $ok = smtp_send($to, $subject, $html, $text, $from, $fromName, $err);
    else {
        [$headers, $msg] = mime_build($to, $subject, $html, $text, $from, $fromName, false);
        $ok = @mail($to, '=?UTF-8?B?' . base64_encode($subject) . '?=', $msg, $headers); if (!$ok) $err = 'mail() failed';
    }
    try { q('INSERT INTO email_log (to_email, subject, status, error) VALUES (?,?,?,?)', [$to, mb_substr($subject, 0, 250), $ok ? 'sent' : 'failed', $err ? mb_substr($err, 0, 500) : null]); } catch (Throwable $e) {}
    return $ok;
}
function mime_build(string $to, string $subject, string $html, string $text, string $from, string $fromName, bool $full): array {
    $b = 'bp_' . bin2hex(random_bytes(8));
    $h = "From: =?UTF-8?B?" . base64_encode($fromName) . "?= <$from>\r\nReply-To: $from\r\nMIME-Version: 1.0\r\nContent-Type: multipart/alternative; boundary=\"$b\"";
    if ($full) $h = "Date: " . date('r') . "\r\nMessage-ID: <" . bin2hex(random_bytes(8)) . '@' . preg_replace('~[^a-z0-9.-]~i', '', preg_replace('~:\d+$~', '', site_host())) . ">\r\nTo: <$to>\r\nSubject: =?UTF-8?B?" . base64_encode($subject) . "?=\r\n" . $h;
    $m = "--$b\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($text)) . "--$b\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($html)) . "--$b--\r\n";
    return [$h, $m];
}
function smtp_send(string $to, string $subject, string $html, string $text, string $from, string $fromName, ?string &$err): bool {
    $host = setting('smtp_host'); $port = (int)setting('smtp_port', '587'); $enc = setting('smtp_encryption', 'tls');
    $fp = @stream_socket_client(($enc === 'ssl' ? 'ssl://' : '') . "$host:$port", $en, $es, 15);
    if (!$fp) { $err = "Connect failed: $es"; return false; }
    stream_set_timeout($fp, 15);
    $read = function () use ($fp) { $r = ''; while (($l = fgets($fp, 515)) !== false) { $r .= $l; if (strlen($l) < 4 || $l[3] === ' ') break; } return $r; };
    $cmd = function (string $c, array $ok) use ($fp, $read, &$err) { if ($c !== '') fwrite($fp, $c . "\r\n"); $r = $read(); if (!in_array((int)substr($r, 0, 3), $ok, true)) { $err = trim($r); return false; } return true; };
    $ehlo = 'EHLO ' . preg_replace('~[^a-z0-9.-]~i', '', preg_replace('~:\d+$~', '', site_host()));
    if (!$cmd('', [220]) || !$cmd($ehlo, [250])) return false;
    if ($enc === 'tls') {
        if (!$cmd('STARTTLS', [220])) return false;
        if (!@stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) { $err = 'TLS negotiation failed'; return false; }
        if (!$cmd($ehlo, [250])) return false;
    }
    if (setting('smtp_user') !== '') {
        if (!$cmd('AUTH LOGIN', [334]) || !$cmd(base64_encode(setting('smtp_user')), [334]) || !$cmd(base64_encode(setting('smtp_pass')), [235])) return false;
    }
    if (!$cmd("MAIL FROM:<$from>", [250]) || !$cmd("RCPT TO:<$to>", [250, 251]) || !$cmd('DATA', [354])) return false;
    [$h, $m] = mime_build($to, $subject, $html, $text, $from, $fromName, true);
    fwrite($fp, preg_replace('~^\.~m', '..', $h . "\r\n\r\n" . $m) . "\r\n.\r\n");
    $ok = $cmd('', [250]); $cmd('QUIT', [221, 250, 0]); fclose($fp);
    return $ok;
}

// ---- workflow notifications ----
function book_recipient(array $b): array {
    if (!empty($b['submitted_by']) && ($u = one('SELECT name, email FROM users WHERE id = ?', [$b['submitted_by']]))) return [$u['email'], $u['name']];
    $c = one("SELECT name, email FROM contributors WHERE book_id = ? AND email IS NOT NULL AND email <> '' ORDER BY (role='author') DESC, sort_order LIMIT 1", [$b['id']]);
    return $c ? [$c['email'], $c['name']] : ['', ''];
}
function notify_status(array $b, string $status, string $note = ''): void {
    $map = ['revision' => 'revision_requested', 'approved' => 'approved', 'published' => 'published', 'rejected' => 'rejected', 'submitted' => null, 'under_review' => null];
    $ev = $map[$status] ?? null; if (!$ev) return;
    [$to, $name] = book_recipient($b); if (!$to) return;
    $url = $status === 'published' ? site_url('book/' . $b['slug']) : site_url('account');
    notify($ev, $to, ['name' => $name, 'title' => $b['title'], 'url' => $url, 'note' => $note]);
}
function set_book_status(int $id, string $status, string $note = ''): void {
    $b = one('SELECT * FROM books WHERE id = ?', [$id]); if (!$b || !isset(STATUSES[$status]) || $b['status'] === $status) return;
    if (in_array($status, ['approved', 'published'], true) && !$b['isbn']) { flash('A valid ISBN is mandatory before approving or publishing "' . $b['title'] . '".', 'err'); return; }
    if ($status === 'published' && $b['entry_mode'] === 'chapters') { if (!(int)one('SELECT COUNT(*) n FROM chapters WHERE book_id = ?', [$id])['n']) { flash('Add at least one chapter before publishing "' . $b['title'] . '".', 'err'); return; } }
    elseif ($status === 'published' && !$b['pdf_path']) { flash('Upload a PDF before publishing.', 'err'); return; }
    if ($status === 'published' && $b['entry_mode'] !== 'chapters' && $b['access_mode'] === 'paid' && !$b['preview_pdf_path']) ensure_preview($id);
    q('UPDATE books SET status = ?, published_at = IF(? = "published" AND published_at IS NULL, NOW(), published_at) WHERE id = ?', [$status, $status, $id]);
    notify_status($b, $status, $note);
}
function notify_doi(array $b, string $doi, string $title, string $url): void {
    [$to, $name] = book_recipient($b); if ($to) notify('doi_assigned', $to, ['name' => $name, 'title' => $title, 'doi' => doi_link($doi), 'url' => $url]);
}
