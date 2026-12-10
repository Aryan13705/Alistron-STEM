<?php
// Contact form endpoint for the Alistron site on HelioHost (Plesk).
//
// The site itself is a static Next.js export; .htaccess rewrites POST
// /api/contact to this file. Each valid enquiry is:
//   1. saved to private/enquiries.csv in the home folder (never web-accessible;
//      download it from Plesk File Manager)
//   2. queued as two emails in private/mail-queue/: the enquiry to the inbox,
//      and a fixed thank-you to the visitor (rate limited, and it never echoes
//      their message, so the form can't be used to spam others)
//   3. optionally pushed to a phone through a Telegram bot
// The visitor gets an answer as soon as 1-2 are on disk; the queue is then sent
// through the Resend API by a Plesk Scheduled Task that runs this same file
// every minute (CLI mode, see bottom). Emails that fail (Resend down, API key
// not set yet) stay queued and are retried with backoff.
// The visitor only sees success if the enquiry was saved or queued.
//
// Settings live in alistron-config.php in the home folder (next to httpdocs,
// never inside it). Template: deploy/heliohost/alistron-config.example.php
//
// Written for PHP 7.4+ so it runs on any PHP version Plesk offers.

// Warnings must never be printed into the JSON response.
ini_set('display_errors', '0');

const CONTACT_EMAIL = 'contact@alistron.in';
const UNAVAILABLE = "We couldn't send your enquiry right now. Please email us at " . CONTACT_EMAIL . " and we'll get back to you.";
const HOME_DIR_LEVELS = 2; // httpdocs/api/contact.php -> home folder
const QUEUE_MAX_ATTEMPTS = 12; // with backoff capped at 6 h this keeps retrying for ~2 days
const RESEND_TIMEOUT = 8; // seconds per Resend call, so a slow API can't hold up a visitor
// The Plesk Scheduled Task touches this file on every run. While it is fresh
// the task is sending the queue, so web requests can answer without sending.
const CRON_HEARTBEAT = '/mail-queue/.cron-heartbeat';
const CRON_FRESH_SECONDS = 600;

function send_json(array $body, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($body);
}

function respond(array $body, int $status = 200): void
{
    send_json($body, $status);
    exit;
}

function config(string $key, string $default = ''): string
{
    static $file = null;
    if ($file === null) {
        $path = dirname(__DIR__, HOME_DIR_LEVELS) . '/alistron-config.php';
        $file = is_readable($path) ? (array) (include $path) : [];
    }
    if (isset($file[$key]) && trim((string) $file[$key]) !== '') {
        return trim((string) $file[$key]);
    }
    $env = getenv($key);
    return ($env !== false && $env !== '') ? trim((string) $env) : $default;
}

function escape_html($value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8');
}

function str_len($value): int
{
    $value = (string) $value;
    return function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
}

function private_dir(): string
{
    return config('ENQUIRIES_DIR', dirname(__DIR__, HOME_DIR_LEVELS) . '/private');
}

// Appends the enquiry to a CSV outside the web root. Cells that a spreadsheet
// would treat as formulas are prefixed with ' so opening the file is safe.
function save_enquiry(array $row): bool
{
    $dir = private_dir();
    if (!is_dir($dir) && !@mkdir($dir, 0700, true)) {
        return false;
    }
    $path = $dir . '/enquiries.csv';
    $isNew = !file_exists($path);
    $fp = @fopen($path, 'ab');
    if ($fp === false) {
        return false;
    }
    flock($fp, LOCK_EX);
    if ($isNew) {
        fputcsv($fp, array_keys($row), ',', '"', '');
    }
    $safe = array_map(function ($value) {
        $value = (string) $value;
        return preg_match('/^[=+\-@\t\r]/', $value) ? "'" . $value : $value;
    }, array_values($row));
    $ok = fputcsv($fp, $safe, ',', '"', '') !== false;
    flock($fp, LOCK_UN);
    fclose($fp);
    return $ok;
}

// Footer for emails sent to visitors: a short sign-off line and an Unsubscribe
// button linking to the site's /unsubscribe/ page. Table layout and inline
// styles so the button renders in Outlook and Gmail.
function email_footer(): string
{
    $unsubscribeUrl = 'https://alistron.in/unsubscribe/';
    return '
      <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:560px;margin-top:24px;border-top:1px solid #e2e8f0;font-family:Arial,Helvetica,sans-serif">
        <tr>
          <td align="center" style="padding:20px 0 8px;font-size:12px;line-height:1.6;color:#64748b">
            Alistron &middot; Robotics, STEM &amp; Bionics &middot; <a href="https://alistron.in" style="color:#64748b">alistron.in</a><br>
            Don&rsquo;t want to receive emails from us?
          </td>
        </tr>
        <tr>
          <td align="center" style="padding:4px 0 16px">
            <table role="presentation" cellpadding="0" cellspacing="0" border="0">
              <tr>
                <td align="center" bgcolor="#ffffff" style="border:1px solid #cbd5e1;border-radius:6px">
                  <a href="' . $unsubscribeUrl . '" target="_blank" style="display:inline-block;padding:8px 18px;font-size:13px;font-weight:600;color:#334155;text-decoration:none;font-family:Arial,Helvetica,sans-serif">Unsubscribe</a>
                </td>
              </tr>
            </table>
          </td>
        </tr>
      </table>
    ';
}

// Sends one email through the Resend REST API (https://resend.com/docs/api-reference/emails/send-email).
// Throws on any non-2xx answer so the caller can log it.
function resend_send(string $to, string $replyTo, string $subject, string $html, string $fromName = 'Alistron Website'): void
{
    $apiKey = config('RESEND_API_KEY');
    if ($apiKey === '') {
        throw new RuntimeException('RESEND_API_KEY is not configured');
    }
    $payload = json_encode([
        'from' => $fromName . ' <' . config('RESEND_FROM_EMAIL', 'noreply@alistron.in') . '>',
        'to' => [$to],
        'reply_to' => $replyTo,
        'subject' => str_replace(["\r", "\n"], ' ', $subject),
        'html' => $html,
    ]);
    $headers = ['Authorization: Bearer ' . $apiKey, 'Content-Type: application/json'];

    if (function_exists('curl_init')) {
        $ch = curl_init(config('RESEND_API_URL', 'https://api.resend.com/emails'));
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $payload,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => RESEND_TIMEOUT,
        ]);
        $body = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        if (PHP_VERSION_ID < 80000) {
            curl_close($ch); // a no-op (and deprecated) since PHP 8
        }
        if ($body === false) {
            throw new RuntimeException('Resend cURL error: ' . $error);
        }
    } else {
        $context = stream_context_create(['http' => [
            'method' => 'POST',
            'header' => implode("\r\n", $headers),
            'content' => $payload,
            'timeout' => RESEND_TIMEOUT,
            'ignore_errors' => true,
        ]]);
        $body = @file_get_contents(config('RESEND_API_URL', 'https://api.resend.com/emails'), false, $context);
        if ($body === false) {
            throw new RuntimeException('Resend request failed (no cURL, stream wrapper error)');
        }
        $responseHeaders = function_exists('http_get_last_response_headers') ? (array) http_get_last_response_headers() : ($http_response_header ?? []);
        $status = isset($responseHeaders[0]) && preg_match('#^HTTP/\S+\s+(\d{3})#', $responseHeaders[0], $m) ? (int) $m[1] : 0;
    }
    if ($status < 200 || $status >= 300) {
        throw new RuntimeException("Resend responded {$status}: {$body}", $status);
    }
}

// Writes one email to private/mail-queue/ as JSON. The temp-file + rename means
// the worker never reads a half-written file.
function queue_email(string $to, string $replyTo, string $subject, string $html, string $fromName): bool
{
    $dir = private_dir() . '/mail-queue';
    if (!is_dir($dir) && !@mkdir($dir, 0700, true)) {
        return false;
    }
    $name = sprintf('%d-%s.json', time(), bin2hex(random_bytes(6)));
    $json = json_encode([
        'to' => $to,
        'reply_to' => $replyTo,
        'subject' => $subject,
        'html' => $html,
        'from_name' => $fromName,
        'queued_at' => date('c'),
        'attempts' => 0,
        'next_try' => 0,
        'last_error' => '',
    ]);
    $tmp = "{$dir}/.{$name}.tmp";
    if ($json === false || @file_put_contents($tmp, $json, LOCK_EX) === false) {
        return false;
    }
    return @rename($tmp, "{$dir}/{$name}");
}

// Sends what is due in the queue, oldest first. Only one worker runs at a time.
// A failed send is retried later with exponential backoff (1 min .. 6 h); after
// QUEUE_MAX_ATTEMPTS, or on an error retrying can't fix (bad address), the email
// moves to private/mail-queue/failed/ and is logged. While RESEND_API_KEY is
// empty nothing is attempted, so queued emails go out once the key is added.
function flush_queue(int $maxSends, int $budgetSeconds): array
{
    $result = ['sent' => 0, 'retrying' => 0, 'failed' => 0, 'pending' => 0];
    $dir = private_dir() . '/mail-queue';
    if (!is_dir($dir)) {
        return $result;
    }
    $lock = @fopen("{$dir}/.lock", 'c');
    if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
        return $result; // another request is already sending
    }
    $start = time();
    $files = glob("{$dir}/*.json") ?: [];
    sort($files); // names start with the queue time

    if (config('RESEND_API_KEY') !== '') {
        foreach ($files as $path) {
            if ($result['sent'] + $result['retrying'] + $result['failed'] >= $maxSends || time() - $start >= $budgetSeconds) {
                break;
            }
            $mail = json_decode((string) @file_get_contents($path), true);
            if (!is_array($mail) || empty($mail['to'])) {
                @mkdir("{$dir}/failed", 0700);
                @rename($path, "{$dir}/failed/" . basename($path));
                $result['failed']++;
                continue;
            }
            if ((int) ($mail['next_try'] ?? 0) > time()) {
                continue;
            }
            try {
                resend_send($mail['to'], $mail['reply_to'], $mail['subject'], $mail['html'], $mail['from_name']);
                @unlink($path);
                $result['sent']++;
            } catch (Throwable $e) {
                $mail['attempts'] = (int) ($mail['attempts'] ?? 0) + 1;
                $mail['last_error'] = substr($e->getMessage(), 0, 500);
                $permanent = in_array($e->getCode(), [400, 404, 422], true);
                if ($permanent || $mail['attempts'] >= QUEUE_MAX_ATTEMPTS) {
                    @mkdir("{$dir}/failed", 0700);
                    @file_put_contents("{$dir}/failed/" . basename($path), json_encode($mail));
                    @unlink($path);
                    $result['failed']++;
                    error_log('[Contact] Gave up on queued email ' . basename($path) . ': ' . $mail['last_error']);
                } else {
                    $mail['next_try'] = time() + min(21600, 60 * (2 ** ($mail['attempts'] - 1)));
                    @file_put_contents($path, json_encode($mail), LOCK_EX);
                    $result['retrying']++;
                    error_log('[Contact] Queued email ' . basename($path) . ' will be retried: ' . $mail['last_error']);
                }
            }
        }
    }

    $result['pending'] = count(glob("{$dir}/*.json") ?: []);
    flock($lock, LOCK_UN);
    fclose($lock);
    return $result;
}

// Sliding-window limiter stored next to the enquiries. Keys are hashed so no
// raw IPs or addresses are kept. Returns true when the limit is already used up.
function rate_limited(string $key, int $max, int $windowSeconds): bool
{
    $dir = private_dir();
    if (!is_dir($dir)) {
        @mkdir($dir, 0700, true);
    }
    $fp = @fopen($dir . '/rate-limits.json', 'c+');
    if ($fp === false) {
        return false; // never block real visitors because of a storage problem
    }
    flock($fp, LOCK_EX);
    $data = json_decode((string) stream_get_contents($fp), true);
    $data = is_array($data) ? $data : [];
    $now = time();
    foreach ($data as $k => $times) {
        $data[$k] = array_values(array_filter((array) $times, function ($t) use ($now) {
            return $t > $now - 86400;
        }));
        if (!$data[$k]) {
            unset($data[$k]);
        }
    }
    $hash = hash('sha256', $key);
    $recent = array_filter($data[$hash] ?? [], function ($t) use ($now, $windowSeconds) {
        return $t > $now - $windowSeconds;
    });
    $limited = count($recent) >= $max;
    if (!$limited) {
        $data[$hash][] = $now;
    }
    ftruncate($fp, 0);
    rewind($fp);
    fwrite($fp, json_encode($data));
    flock($fp, LOCK_UN);
    fclose($fp);
    return $limited;
}

function http_post_json(string $url, array $payload): int
{
    $json = json_encode($payload);
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $json,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 8,
        ]);
        curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        return $status;
    }
    $context = stream_context_create(['http' => [
        'method' => 'POST',
        'header' => 'Content-Type: application/json',
        'content' => $json,
        'timeout' => 8,
        'ignore_errors' => true,
    ]]);
    $fp = @fopen($url, 'rb', false, $context);
    if ($fp === false) {
        return 0;
    }
    $statusLine = stream_get_meta_data($fp)['wrapper_data'][0] ?? '';
    fclose($fp);
    return preg_match('#^HTTP/\S+\s+(\d{3})#', $statusLine, $m) ? (int) $m[1] : 0;
}

// CLI mode: a Plesk Scheduled Task ("Run a PHP script": httpdocs/api/contact.php)
// sends whatever is waiting in the queue. Over the web this branch never runs.
if (PHP_SAPI === 'cli') {
    date_default_timezone_set(config('TIMEZONE', 'Asia/Kolkata'));
    @mkdir(private_dir() . '/mail-queue', 0700, true);
    @touch(private_dir() . CRON_HEARTBEAT);
    echo json_encode(flush_queue(200, 240)), "\n";
    exit(0);
}

// The GitHub Pages copy of the site posts here cross-origin. The form sends no
// cookies or credentials, so allowing any origin exposes nothing a direct POST
// couldn't already do.
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');
header('Access-Control-Max-Age: 86400');

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    respond(['error' => 'Method not allowed.'], 405);
}

$body = json_decode((string) file_get_contents('php://input'), true);
if (!is_array($body)) {
    respond(['error' => 'Invalid JSON payload.'], 400);
}

$name = $body['name'] ?? null;
$email = $body['email'] ?? null;
$orgPhone = $body['orgPhone'] ?? '';
$enquiryType = $body['enquiryType'] ?? '';
$message = $body['message'] ?? null;
$website = $body['website'] ?? '';
$privacyConsent = $body['privacyConsent'] ?? false;

// 1. Honeypot check (anti-spam)
if (is_string($website) && trim($website) !== '') {
    error_log('[AntiSpam] Honeypot field triggered by bot submission.');
    respond(['success' => true, 'simulated' => true]);
}

// 2. Server-side validation
if (!is_string($name) || str_len(trim($name)) < 2) {
    respond(['error' => 'A valid full name is required.'], 400);
}
if (str_len($name) > 120 || (is_scalar($orgPhone) && str_len($orgPhone) > 200) || (is_string($message) && str_len($message) > 5000)) {
    respond(['error' => 'Your enquiry is too long. Please shorten it and try again.'], 400);
}
if (!is_string($email) || strlen($email) > 254 || !preg_match('/^[^\s@]+@[^\s@]+\.[^\s@]+$/', trim($email))) {
    respond(['error' => 'A valid email address is required.'], 400);
}
if (!is_string($message) || str_len(trim($message)) < 5) {
    respond(['error' => 'Please provide detailed enquiry content (at least 5 characters).'], 400);
}
if (!$privacyConsent) {
    respond(['error' => 'Privacy consent is mandatory for enquiry submission.'], 400);
}

if (rate_limited('ip:' . ($_SERVER['REMOTE_ADDR'] ?? ''), 5, 600)) {
    respond(['error' => 'Too many enquiries from your connection. Please wait a few minutes, or email us at ' . CONTACT_EMAIL . '.'], 429);
}

date_default_timezone_set(config('TIMEZONE', 'Asia/Kolkata'));
$name = trim(str_replace(["\r", "\n"], ' ', $name));
$email = trim($email);
$orgPhone = is_scalar($orgPhone) ? trim((string) $orgPhone) : '';
$category = is_string($enquiryType) && $enquiryType !== '' ? $enquiryType : 'general';
$categoryLabels = ['neurotech' => 'Bionics', 'school' => 'School STEM', 'general' => 'General'];
$categoryLabel = $categoryLabels[$category] ?? $category;
$receivedAt = date('Y-m-d H:i:s T');

// 3. Store first, so the enquiry survives even if every notification fails.
$saved = save_enquiry([
    'received_at' => $receivedAt,
    'category' => $categoryLabel,
    'name' => $name,
    'email' => $email,
    'organisation_phone' => $orgPhone,
    'message' => trim($message),
]);
if (!$saved) {
    error_log('[Contact] Could not write private/enquiries.csv');
}

// 4. Queue the enquiry for the inbox; replying answers the visitor directly.
$subject = str_replace(["\r", "\n"], ' ', '[Alistron Website Enquiry] ' . strtoupper($categoryLabel) . ': ' . $name);
$html = '
  <h2>New Alistron Web Enquiry</h2>
  <p><strong>Received:</strong> ' . escape_html($receivedAt) . '</p>
  <p><strong>Enquiry Category:</strong> ' . escape_html($categoryLabel) . '</p>
  <p><strong>Name:</strong> ' . escape_html($name) . '</p>
  <p><strong>Email:</strong> ' . escape_html($email) . '</p>
  <p><strong>Organization / Phone:</strong> ' . escape_html($orgPhone !== '' ? $orgPhone : 'Not provided') . '</p>
  <p><strong>Message:</strong></p>
  <blockquote style="background:#f4f6f9; padding:12px; border-left:4px solid #0B132B;">
    ' . nl2br(escape_html($message), false) . '
  </blockquote>
  <p><em>Privacy consent acknowledged by sender. Reply to this email to answer them directly.</em></p>
';
$inbox = config('RESEND_TO_EMAIL', CONTACT_EMAIL);
$queued = queue_email($inbox, $email, $subject, $html, 'Alistron Website');
if (!$queued) {
    error_log('[Contact] Could not write to private/mail-queue/');
}

// 5. Optional phone alert through a Telegram bot.
$pushed = false;
$telegramToken = config('TELEGRAM_BOT_TOKEN');
$telegramChat = config('TELEGRAM_CHAT_ID');
if ($telegramToken !== '' && $telegramChat !== '') {
    $text = "New website enquiry ({$categoryLabel})\n{$name} <{$email}>"
        . ($orgPhone !== '' ? "\n{$orgPhone}" : '')
        . "\n\n" . (function_exists('mb_substr') ? mb_substr(trim($message), 0, 3000) : substr(trim($message), 0, 3000));
    $status = http_post_json("https://api.telegram.org/bot{$telegramToken}/sendMessage", [
        'chat_id' => $telegramChat,
        'text' => $text,
        'disable_web_page_preview' => true,
    ]);
    $pushed = $status >= 200 && $status < 300;
    if (!$pushed) {
        error_log("[Contact] Telegram notification failed (HTTP {$status}).");
    }
}

if (!$saved && !$queued && !$pushed) {
    respond(['error' => UNAVAILABLE], 503);
}

// 6. Queue the thank-you email to the visitor. Fixed wording (only their name
// and the topic), at most two per address per day.
$confirmationQueued = false;
if (!rate_limited('to:' . strtolower($email), 2, 86400)) {
    $shortName = function_exists('mb_substr') ? mb_substr($name, 0, 60) : substr($name, 0, 60);
    $thanksHtml = '
      <div style="font-family:Arial,Helvetica,sans-serif;font-size:15px;line-height:1.6;color:#1e293b;max-width:560px">
        <p>Dear ' . escape_html($shortName) . ',</p>
        <p>Thank you for contacting <strong>Alistron</strong>. We have received your <strong>' . escape_html($categoryLabel) . '</strong> enquiry and our team will get back to you within 24&ndash;48 hours.</p>
        <p>If you need to add anything, simply reply to this email.</p>
        <p>Warm regards,<br>Team Alistron<br><a href="https://alistron.in" style="color:#2563eb">alistron.in</a> &middot; ' . CONTACT_EMAIL . '</p>
        <p style="font-size:12px;color:#64748b">You are receiving this because this address was entered in the enquiry form on alistron.in. If that wasn&rsquo;t you, please ignore this email.</p>
      </div>
    ' . email_footer();
    $confirmationQueued = queue_email($email, $inbox, 'Thank you for contacting Alistron', $thanksHtml, 'Alistron');
}

// 7. Answer the visitor without making them wait on Resend.
//  - PHP-FPM / LiteSpeed: close the connection first, then send the queue.
//  - mod_fcgid (HelioHost) can't close early, so the Scheduled Task sends the
//    queue (within a minute) and this request answers straight away. If the
//    task has stopped running, fall back to sending a little here, capped well
//    under the form's timeout, so emails are never stranded.
$response = ['success' => true, 'confirmationQueued' => $confirmationQueued];
ignore_user_abort(true);
if (function_exists('fastcgi_finish_request') || function_exists('litespeed_finish_request')) {
    send_json($response);
    function_exists('fastcgi_finish_request') ? fastcgi_finish_request() : litespeed_finish_request();
    flush_queue(20, 25);
    exit;
}
$heartbeat = @filemtime(private_dir() . CRON_HEARTBEAT);
if ($heartbeat === false || time() - $heartbeat > CRON_FRESH_SECONDS) {
    flush_queue(2, RESEND_TIMEOUT);
}
respond($response);
