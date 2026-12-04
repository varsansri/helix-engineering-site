<?php
// helixenggproducts.com quote form handler.
// Saves every enquiry to ~/enquiries/enquiries.csv (outside the website) and emails it to Ashwin.
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function out($ok, $code = 200, $err = '') {
    http_response_code($code);
    echo json_encode($err === '' ? array('ok' => $ok) : array('ok' => $ok, 'error' => $err));
    exit;
}
function field($key, $max) {
    $v = isset($_POST[$key]) ? (string)$_POST[$key] : '';
    $v = str_replace(array("\r", "\0"), '', $v);
    return trim(mb_substr($v, 0, $max, 'UTF-8'));
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') out(false, 405, 'post only');
if (field('website', 200) !== '') out(true);               // spam trap: bots fill the hidden field

$name    = str_replace("\n", ' ', field('name', 120));
$email   = field('email', 200);
$product = str_replace("\n", ' ', field('product', 200));
$message = field('message', 5000);
if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) out(false, 400, 'name and email needed');

$dir = dirname(__DIR__) . '/enquiries';
if (!is_dir($dir)) @mkdir($dir, 0700, true);

// at most 5 enquiries per visitor address in 10 minutes
$ip = isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '';
$rl = $dir . '/rate-' . md5($ip) . '.txt';
$now = time();
$hits = array();
if (is_file($rl)) foreach (file($rl, FILE_IGNORE_NEW_LINES) as $t) if ((int)$t > $now - 600) $hits[] = (int)$t;
if (count($hits) >= 5) out(false, 429, 'too many');
$hits[] = $now;
@file_put_contents($rl, implode("\n", $hits));

$when = gmdate('Y-m-d H:i') . ' UTC';
$saved = false;
$fh = @fopen($dir . '/enquiries.csv', 'a');
if ($fh) {
    if (flock($fh, LOCK_EX)) {
        $saved = fputcsv($fh, array($when, $name, $email, $product, $message, $ip)) !== false;
        flock($fh, LOCK_UN);
    }
    fclose($fh);
}

$to      = 'ashwin@helixengineering.co.in';
$subject = 'Quote request - ' . ($product !== '' ? $product : 'Helix website');
$body    = "New quote request from helixenggproducts.com\n\n"
         . "Name: $name\nEmail: $email\n" . ($product !== '' ? "Product: $product\n" : '')
         . "\nRequirement:\n$message\n\nSent: $when\nReply to this email to answer the customer.\n";
$headers = "From: Helix Website <noreply@helixenggproducts.com>\r\n"
         . "Reply-To: $email\r\n"
         . "MIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\n";
$mailed = @mail($to, '=?UTF-8?B?' . base64_encode($subject) . '?=', $body, $headers, '-fnoreply@helixenggproducts.com');

@file_put_contents($dir . '/mail-log.txt', "$when mailed=" . ($mailed ? 'yes' : 'NO') . " saved=" . ($saved ? 'yes' : 'NO') . " $email\n", FILE_APPEND);
out($saved || $mailed);
