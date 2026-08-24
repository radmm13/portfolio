<?php
/**
 * BAOBAB ART — приём заявок с формы.
 * Токен бота живёт здесь, на сервере, и в браузер не попадает.
 */

declare(strict_types=1);

const TG_TOKEN = '8944951017:AAHAoLAONkqpRhZ0NKF_hREYar4iwAdoEXI';
const TG_CHAT  = '7599096860';

const RATE_LIMIT_SECONDS = 20;   // не чаще одной заявки в 20 сек с одного IP
const MAX_FIELD_LENGTH   = 2000;

header('Content-Type: application/json; charset=utf-8');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'method_not_allowed']);
    exit;
}

$raw   = file_get_contents('php://input') ?: '';
$input = json_decode($raw, true);
if (!is_array($input)) {
    $input = $_POST;
}

// honeypot: боты заполняют скрытое поле, живые люди — нет
if (!empty($input['botcheck'])) {
    echo json_encode(['ok' => true]);   // молча делаем вид, что всё прошло
    exit;
}

// простой rate limit по IP через файл во временной папке
$ip   = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
$lock = sys_get_temp_dir() . '/baobab_rl_' . md5($ip);
if (is_file($lock) && (time() - (int)filemtime($lock)) < RATE_LIMIT_SECONDS) {
    http_response_code(429);
    echo json_encode(['ok' => false, 'error' => 'too_many_requests']);
    exit;
}
@touch($lock);

$clean = static function ($value) : string {
    $value = is_string($value) ? $value : '';
    $value = trim(strip_tags($value));
    $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', $value) ?? '';
    if (mb_strlen($value) > MAX_FIELD_LENGTH) {
        $value = mb_substr($value, 0, MAX_FIELD_LENGTH) . '…';
    }
    return $value;
};

$direction = $clean($input['direction'] ?? '') ?: '—';
$contact   = $clean($input['contact']   ?? '');
$message   = $clean($input['message']   ?? '') ?: '—';

if ($contact === '') {
    http_response_code(422);
    echo json_encode(['ok' => false, 'error' => 'contact_required']);
    exit;
}

$text = "🆕 Заявка с сайта BAOBAB ART\n\n"
      . "📌 Направление: {$direction}\n"
      . "👤 Контакт: {$contact}\n"
      . "💬 Сообщение: {$message}\n\n"
      . "🕐 " . date('d.m.Y H:i');

$payload = http_build_query([
    'chat_id'                  => TG_CHAT,
    'text'                     => $text,
    'disable_web_page_preview' => 'true',
]);

$ch = curl_init('https://api.telegram.org/bot' . TG_TOKEN . '/sendMessage');
curl_setopt_array($ch, [
    CURLOPT_POST           => true,
    CURLOPT_POSTFIELDS     => $payload,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT        => 10,
    CURLOPT_SSL_VERIFYPEER => true,
]);
$response = curl_exec($ch);
$status   = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($status !== 200 || $response === false) {
    http_response_code(502);
    echo json_encode(['ok' => false, 'error' => 'telegram_unavailable']);
    exit;
}

echo json_encode(['ok' => true]);
