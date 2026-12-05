<?php
// TKT booking endpoint.
//   GET  /api/bookings.php?taken=1  -> which weekly slots are already booked
//   POST /api/bookings.php          -> save a booking, then email the student and Toby
// Secrets live in tkt-config.php, one folder above public_html. Never put them in this file.

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

function out($code, $data) {
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

// Weekly availability. Keep this in step with the booking page.
function availability() {
    $weekday = array('7:00 am', '8:00 am', '3:00 pm', '4:00 pm', '5:00 pm', '6:00 pm', '7:00 pm', '8:00 pm');
    $weekend = array('7:00 am', '8:00 am', '9:00 am', '10:00 am', '11:00 am', '12:00 pm', '1:00 pm', '2:00 pm', '3:00 pm', '4:00 pm', '5:00 pm', '6:00 pm');
    return array(
        'Mon' => $weekday,
        'Tue' => array('7:00 am', '8:00 am'),
        'Wed' => array(),
        'Thu' => $weekday,
        'Fri' => $weekday,
        'Sat' => $weekend,
        'Sun' => array(),
    );
}

$tz = new DateTimeZone('Australia/Melbourne');
$dow = array('Sun' => 0, 'Mon' => 1, 'Tue' => 2, 'Wed' => 3, 'Thu' => 4, 'Fri' => 5, 'Sat' => 6);

// "Mon 7:00 am" -> the next Monday 7:00 am that is at least 3 hours away.
function slot_start($label, $tz, $dow) {
    if (!preg_match('/^(Mon|Tue|Wed|Thu|Fri|Sat|Sun) (\d{1,2}):00 (am|pm)$/', $label, $m)) return null;
    $h = (int)$m[2];
    if ($h < 1 || $h > 12) return null;
    if ($m[3] === 'pm' && $h < 12) $h += 12;
    if ($m[3] === 'am' && $h === 12) $h = 0;
    $now = new DateTime('now', $tz);
    $offset = ($dow[$m[1]] - (int)$now->format('w') + 7) % 7;
    $c = clone $now;
    $c->setTime($h, 0, 0);
    if ($offset > 0) $c->modify('+' . $offset . ' days');
    $min = clone $now;
    $min->modify('+3 hours');
    if ($c < $min) $c->modify('+7 days');
    return $c;
}

function label_allowed($label) {
    $p = explode(' ', $label, 2);
    if (count($p) !== 2) return false;
    $a = availability();
    return isset($a[$p[0]]) && in_array($p[1], $a[$p[0]], true);
}

function read_rows($fh) {
    rewind($fh);
    $rows = array();
    while (($l = fgets($fh)) !== false) {
        $r = json_decode(trim($l), true);
        if (is_array($r)) $rows[] = $r;
    }
    return $rows;
}

// Start times of every booking that has not been cancelled.
function active_starts($rows) {
    $cancelled = array();
    foreach ($rows as $r) {
        if (isset($r['type']) && $r['type'] === 'cancel' && isset($r['id'])) $cancelled[$r['id']] = true;
    }
    $starts = array();
    foreach ($rows as $r) {
        if (!isset($r['type']) || $r['type'] !== 'booking' || isset($cancelled[$r['id']])) continue;
        foreach ($r['slots'] as $s) $starts[$s['start']] = true;
    }
    return $starts;
}

// Minimal SMTP client (SSL, AUTH LOGIN). Returns true, or a short error string.
function smtp_send($c, $to, $subject, $body, $replyTo) {
    $host = isset($c['smtp_host']) ? $c['smtp_host'] : 'smtp.hostinger.com';
    $port = isset($c['smtp_port']) ? (int)$c['smtp_port'] : 465;
    $secure = isset($c['smtp_secure']) ? $c['smtp_secure'] : 'ssl';
    $user = $c['smtp_user'];
    $pass = $c['smtp_pass'];
    $fp = @stream_socket_client(($secure === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port, $errno, $errstr, 15);
    if (!$fp) return 'connect failed: ' . $errstr;
    stream_set_timeout($fp, 15);
    $read = function () use ($fp) {
        $r = '';
        while (($l = fgets($fp, 515)) !== false) {
            $r .= $l;
            if (strlen($l) < 4 || $l[3] === ' ') break;
        }
        return $r;
    };
    $step = function ($line, $expect) use ($fp, $read) {
        if ($line !== null) fwrite($fp, $line . "\r\n");
        $r = $read();
        return in_array(substr($r, 0, 3), (array)$expect, true) ? true : trim($r);
    };
    $steps = array(
        array(null, '220'),
        array('EHLO tkongmuntutor.com', '250'),
        array('AUTH LOGIN', '334'),
        array(base64_encode($user), '334'),
        array(base64_encode($pass), '235'),
        array('MAIL FROM:<' . $user . '>', '250'),
        array('RCPT TO:<' . $to . '>', array('250', '251')),
        array('DATA', '354'),
    );
    foreach ($steps as $s) {
        $r = $step($s[0], $s[1]);
        if ($r !== true) { fclose($fp); return 'smtp: ' . $r; }
    }
    $headers = array(
        'From: TKT Maths Tutoring <' . $user . '>',
        'To: <' . $to . '>',
        'Reply-To: <' . $replyTo . '>',
        'Subject: =?UTF-8?B?' . base64_encode($subject) . '?=',
        'Date: ' . date('r'),
        'Message-ID: <' . bin2hex(random_bytes(8)) . '@tkongmuntutor.com>',
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=UTF-8',
        'Content-Transfer-Encoding: base64',
    );
    $msg = implode("\r\n", $headers) . "\r\n\r\n" . chunk_split(base64_encode($body), 76, "\r\n");
    fwrite($fp, $msg . ".\r\n");
    $r = $read();
    fwrite($fp, "QUIT\r\n");
    fclose($fp);
    return substr($r, 0, 3) === '250' ? true : 'smtp: ' . trim($r);
}

// ---- Setup -------------------------------------------------------------
$base = dirname($_SERVER['DOCUMENT_ROOT']);
$cfgFile = $base . '/tkt-config.php';
if (!is_file($cfgFile)) out(500, array('ok' => false, 'error' => 'Booking is not set up yet.'));
$cfg = require $cfgFile;
$dir = isset($cfg['data_dir']) ? $cfg['data_dir'] : $base . '/tkt-data';
if (!is_dir($dir) && !@mkdir($dir, 0700, true)) out(500, array('ok' => false, 'error' => 'Booking storage is not available.'));
$file = $dir . '/bookings.jsonl';

$method = $_SERVER['REQUEST_METHOD'];

// ---- GET: which slots are taken ---------------------------------------
if ($method === 'GET') {
    $starts = array();
    if (is_file($file)) {
        $fh = fopen($file, 'r');
        if ($fh) {
            flock($fh, LOCK_SH);
            $starts = active_starts(read_rows($fh));
            flock($fh, LOCK_UN);
            fclose($fh);
        }
    }
    $taken = array();
    foreach (availability() as $day => $times) {
        foreach ($times as $t) {
            $label = $day . ' ' . $t;
            $s = slot_start($label, $tz, $dow);
            if ($s && isset($starts[$s->format('Y-m-d H:i')])) $taken[] = $label;
        }
    }
    out(200, array('ok' => true, 'taken' => $taken));
}

if ($method !== 'POST') out(405, array('ok' => false, 'error' => 'Method not allowed.'));

// ---- POST: validate ----------------------------------------------------
$raw = file_get_contents('php://input');
if ($raw === false || strlen($raw) > 8192) out(413, array('ok' => false, 'error' => 'Request too large.'));
$in = json_decode($raw, true);
if (!is_array($in)) out(400, array('ok' => false, 'error' => 'Invalid request.'));
if (!empty($in['website'])) out(200, array('ok' => true)); // honeypot field: real people leave it empty

$name = trim((string)preg_replace('/[\x00-\x1F\x7F]+/u', ' ', (string)(isset($in['name']) ? $in['name'] : '')));
$email = trim((string)(isset($in['email']) ? $in['email'] : ''));
$note = trim((string)preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]+/u', ' ', (string)(isset($in['note']) ? $in['note'] : '')));

if ($name === '' || mb_strlen($name) > 80) out(400, array('ok' => false, 'error' => 'Please enter your name.'));
if (strlen($email) > 120 || !filter_var($email, FILTER_VALIDATE_EMAIL)) out(400, array('ok' => false, 'error' => 'Please enter a valid email address.'));
if (mb_strlen($note) > 500) out(400, array('ok' => false, 'error' => 'Your note is too long (500 characters max).'));

$labels = (isset($in['slots']) && is_array($in['slots'])) ? array_values(array_unique(array_filter($in['slots'], 'is_string'))) : array();
if (count($labels) < 1 || count($labels) > 8) out(400, array('ok' => false, 'error' => 'Please choose between 1 and 8 times.'));

$slots = array();
foreach ($labels as $label) {
    $s = label_allowed($label) ? slot_start($label, $tz, $dow) : null;
    if (!$s) out(400, array('ok' => false, 'error' => 'That time is not available. Please refresh and try again.'));
    $slots[] = array('label' => $label, 'start' => $s->format('Y-m-d H:i'));
}

// ---- POST: save first (locked, so two people cannot take the same slot) --
$fh = fopen($file, 'c+');
if (!$fh) out(500, array('ok' => false, 'error' => 'Could not save your booking.'));
flock($fh, LOCK_EX);
$rows = read_rows($fh);
$starts = active_starts($rows);

$ip = hash('sha256', (isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '') . (isset($cfg['ip_salt']) ? $cfg['ip_salt'] : 'tkt'));
$recent = 0;
foreach ($rows as $r) {
    if (isset($r['type']) && $r['type'] === 'booking' && isset($r['ip']) && $r['ip'] === $ip && isset($r['ts']) && $r['ts'] > time() - 600) $recent++;
}
if ($recent >= 5) {
    flock($fh, LOCK_UN);
    fclose($fh);
    out(429, array('ok' => false, 'error' => 'Too many bookings in a short time. Please try again later.'));
}

$conflict = array();
foreach ($slots as $s) {
    if (isset($starts[$s['start']])) $conflict[] = $s['label'];
}
if ($conflict) {
    flock($fh, LOCK_UN);
    fclose($fh);
    out(409, array('ok' => false, 'error' => 'Sorry, just booked by someone else: ' . implode(', ', $conflict) . '. Please choose another time.', 'taken' => $conflict));
}

$id = bin2hex(random_bytes(6));
$rec = array('type' => 'booking', 'id' => $id, 'ts' => time(), 'created' => date('c'), 'name' => $name, 'email' => $email, 'note' => $note, 'slots' => $slots, 'ip' => $ip);
fseek($fh, 0, SEEK_END);
$saved = fwrite($fh, json_encode($rec, JSON_UNESCAPED_UNICODE) . "\n") !== false;
fflush($fh);
flock($fh, LOCK_UN);
fclose($fh);
if (!$saved) out(500, array('ok' => false, 'error' => 'Could not save your booking.'));

// ---- POST: then send the emails ---------------------------------------
$lines = array();
foreach ($slots as $s) {
    $st = DateTime::createFromFormat('Y-m-d H:i', $s['start'], $tz);
    $en = clone $st;
    $en->modify('+1 hour');
    $lines[] = $st->format('l j F Y, g:i a') . ' to ' . $en->format('g:i a');
}
$when = '  ' . implode("\n  ", $lines);

$studentBody = "Hi $name,\n\nThanks for booking with TKT Maths Tutoring. Your session is booked for:\n\n$when\n\n"
    . "If you need to change or cancel, just reply to this email.\n\nToby\nTKT Maths Tutoring\ntkongmuntutor.com\n";
$adminBody = "New booking ($id)\n\nName: $name\nEmail: $email\n\nTimes:\n$when\n\nNote: " . ($note === '' ? '(none)' : $note) . "\n";

$adminTo = isset($cfg['admin_email']) ? $cfg['admin_email'] : $cfg['smtp_user'];
$r1 = smtp_send($cfg, $email, 'Your tutoring session is booked', $studentBody, $adminTo);
$r2 = smtp_send($cfg, $adminTo, 'New booking from ' . $name, $adminBody, $email);

$log = json_encode(array('id' => $id, 'time' => date('c'), 'student' => $r1 === true ? 'sent' : $r1, 'admin' => $r2 === true ? 'sent' : $r2));
@file_put_contents($dir . '/mail.log', $log . "\n", FILE_APPEND | LOCK_EX);

if ($r1 !== true) {
    out(200, array('ok' => true, 'id' => $id, 'times' => $lines, 'emailSent' => false,
        'message' => 'Your booking is saved, but the confirmation email could not be sent. Toby will be in touch.'));
}
out(200, array('ok' => true, 'id' => $id, 'times' => $lines, 'emailSent' => true));
