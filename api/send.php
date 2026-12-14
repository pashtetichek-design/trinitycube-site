<?php
/* TRINITY — прийом заявок із сайту і відправка в групу Telegram */
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

require __DIR__ . '/config.php';

function reply(int $code, array $data): void {
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}
function field(string $key, int $max): string {
    $v = isset($_POST[$key]) ? (string)$_POST[$key] : '';
    $v = trim(preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $v) ?? '');
    return mb_substr($v, 0, $max);
}
function h(string $s): string {
    return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    reply(405, ['ok' => false, 'error' => 'method']);
}

// приманка для ботів: справжні люди це поле не бачать
if (field('website', 100) !== '') {
    reply(200, ['ok' => true]);
}

$name      = field('name', 80);
$phone     = field('phone', 20);
$direction = field('direction', 120);
$event     = field('event', 200);
$program   = field('program', 200);
$source    = field('source', 200);
$page      = field('page', 300);

$digits = preg_replace('/\D/', '', $phone) ?? '';
if (mb_strlen($name) < 2 || strlen($digits) < 10 || strlen($digits) > 13) {
    reply(422, ['ok' => false, 'error' => 'validation']);
}

// обмеження частоти: не більше FORM_RATE_LIMIT заявок з IP за 10 хвилин
$ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
$rlFile = sys_get_temp_dir() . '/trinity_rl_' . md5($ip);
$now = time();
$hits = [];
if (is_file($rlFile)) {
    $hits = array_filter(
        array_map('intval', explode(',', (string)file_get_contents($rlFile))),
        fn($t) => $t > $now - 600
    );
}
if (count($hits) >= FORM_RATE_LIMIT) {
    reply(429, ['ok' => false, 'error' => 'rate']);
}
$hits[] = $now;
@file_put_contents($rlFile, implode(',', $hits), LOCK_EX);

if (TELEGRAM_BOT_TOKEN === '' || str_starts_with(TELEGRAM_BOT_TOKEN, 'ВСТАВТЕ')) {
    reply(500, ['ok' => false, 'error' => 'not_configured']);
}

$lines = [
    '🌿 <b>Нова заявка з сайту TRINITY</b>',
    '',
    '👤 <b>Ім\'я:</b> ' . h($name),
    '📞 <b>Телефон:</b> ' . h($phone),
];
if ($direction !== '') $lines[] = '✨ <b>Напрям:</b> ' . h($direction);
if ($program !== '')   $lines[] = '💆 <b>Програма:</b> ' . h($program);
if ($event !== '')     $lines[] = '📅 <b>Подія:</b> ' . h($event);
if ($source !== '')    $lines[] = '📍 <b>Кнопка:</b> ' . h($source);
$lines[] = '🕒 ' . (new DateTime('now', new DateTimeZone('Europe/Kyiv')))->format('d.m.Y H:i');
if ($page !== '')      $lines[] = '🔗 ' . h($page);

$payload = http_build_query([
    'chat_id' => TELEGRAM_CHAT_ID,
    'text' => implode("\n", $lines),
    'parse_mode' => 'HTML',
    'disable_web_page_preview' => 'true',
]);
$url = 'https://api.telegram.org/bot' . TELEGRAM_BOT_TOKEN . '/sendMessage';

$response = false;
if (function_exists('curl_init')) {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $payload,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 10,
    ]);
    $response = curl_exec($ch);
    curl_close($ch);
} else {
    $ctx = stream_context_create(['http' => [
        'method' => 'POST',
        'header' => "Content-Type: application/x-www-form-urlencoded\r\n",
        'content' => $payload,
        'timeout' => 10,
    ]]);
    $response = @file_get_contents($url, false, $ctx);
}

$json = $response ? json_decode((string)$response, true) : null;
if (!is_array($json) || empty($json['ok'])) {
    error_log('TRINITY telegram error: ' . (string)$response);
    reply(502, ['ok' => false, 'error' => 'telegram']);
}

reply(200, ['ok' => true]);
