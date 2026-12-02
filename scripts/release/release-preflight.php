<?php

use App\Modules\Shared\Services\EmvcoQrisService;
use Dotenv\Dotenv;

require dirname(__DIR__, 2).'/vendor/autoload.php';

$mode = $argv[1] ?? '';
$path = $argv[2] ?? '';
if (! in_array($mode, ['production', 'simulation'], true) || ! is_readable($path)) {
    fwrite(STDERR, "Usage: php scripts/release/release-preflight.php production|simulation ENV_FILE [--tunnel] [--services]\n");
    exit(2);
}

try {
    $env = Dotenv::createArrayBacked(dirname($path), basename($path))->load();
} catch (Throwable) {
    fwrite(STDERR, "Unable to parse the environment file. Check dotenv syntax.\n");
    exit(1);
}

$value = static fn (string $key, string $default = ''): string => trim($env[$key] ?? $default);
$enabled = static fn (string $key): bool => in_array(strtolower($value($key)), ['1', 'true', '(true)'], true);
$url = static fn (string $key, array $schemes, string $default = ''): bool => filter_var($value($key, $default), FILTER_VALIDATE_URL) !== false
    && in_array(parse_url($value($key, $default), PHP_URL_SCHEME), $schemes, true);
$issues = [];
$check = static function (bool $ok, string $message) use (&$issues): void {
    if (! $ok) {
        $issues[] = $message;
    }
};
$services = ['nginx', 'php', 'mysql', 'redis', 'soketi', 'worker', 'worker_telemetry', 'scheduler'];

$key = $value('APP_KEY');
$check(str_starts_with($key, 'base64:') && strlen((string) base64_decode(substr($key, 7), true)) === 32, 'APP_KEY must be a base64-encoded 32-byte key.');
$check($value('APP_ENV') === $mode, 'APP_ENV must match the selected release profile.');
$check($value('DB_CONNECTION', 'sqlite') === 'mysql', 'DB_CONNECTION must be mysql for Compose.');
foreach (['DB_DATABASE', 'DB_USERNAME', 'DB_PASSWORD', 'DB_ROOT_PASSWORD'] as $name) {
    $check($value($name) !== '', "$name is required.");
}

if ($mode === 'simulation') {
    $check($value('DB_DATABASE') === 'FastCargo_simulation', 'DB_DATABASE must be FastCargo_simulation.');
    $check(in_array($value('QUEUE_CONNECTION'), ['sync', 'database'], true), 'QUEUE_CONNECTION must use sync or the isolated simulation database.');
    $check(in_array($value('MAIL_MAILER', 'log'), ['log', 'array'], true), 'Simulation mail must use log or array.');
    foreach (['WAG_ENABLED', 'PAYG_ENABLED', 'AI_ENABLED', 'CLI_PAYMENT_HELPER_ENABLED'] as $name) {
        $check(in_array(strtolower($value($name)), ['false', '(false)', '0'], true), "$name must be explicitly disabled in the isolated simulation profile.");
    }
    $check(! in_array('--tunnel', $argv, true), 'The isolated simulation profile cannot start a tunnel.');
} else {
    $check(! in_array($value('DB_DATABASE'), ['FastCargo_test', 'FastCargo_simulation', 'FastCargo_uas'], true), 'DB_DATABASE cannot point at a test or simulation database.');
    $check(in_array(strtolower($value('APP_DEBUG', 'false')), ['false', '(false)', '0'], true), 'APP_DEBUG must be false.');
    $check($enabled('SESSION_SECURE_COOKIE'), 'SESSION_SECURE_COOKIE must be true.');
    $check(in_array(strtolower($value('SESSION_DOMAIN')), ['', 'null', '(null)'], true), 'SESSION_DOMAIN must be null for host-only cookies.');
    $check(! $enabled('TELEMETRY_SIMULATION_ARRIVALS') && ! $enabled('CLI_PAYMENT_HELPER_ENABLED'), 'Disable simulation arrivals and CLI payment helpers in production.');
    foreach (['APP_URL', 'CUSTOMER_URL', 'OPERATOR_URL', 'ADMIN_URL'] as $name) {
        $check($url($name, ['https']), "$name must be HTTPS.");
    }
    foreach (['DB_PASSWORD', 'DB_ROOT_PASSWORD'] as $name) {
        $check(strlen($value($name)) >= 16, "$name must contain at least 16 bytes.");
    }
    $check($value('QUEUE_CONNECTION') === 'redis', 'QUEUE_CONNECTION must be redis for the production workers.');
    $secret = $value('PUSHER_APP_SECRET');
    $check(strlen($secret) >= 16 && $secret !== 'fastcargo-secret', 'Set a private PUSHER_APP_SECRET of at least 16 bytes for Soketi.');
    if ($value('BROADCAST_CONNECTION', 'null') === 'pusher') {
        foreach (['PUSHER_APP_ID', 'PUSHER_APP_KEY', 'PUSHER_HOST'] as $name) {
            $check($value($name) !== '', "$name is required for Pusher broadcasting.");
        }
    }

    $mailer = $value('MAIL_MAILER', 'log');
    $check(in_array($mailer, ['log', 'array', 'resend', 'smtp'], true), 'MAIL_MAILER must be log, array, resend, or smtp for this release.');
    if (in_array($mailer, ['resend', 'smtp'], true)) {
        $check(filter_var($value('MAIL_FROM_ADDRESS'), FILTER_VALIDATE_EMAIL) !== false, 'MAIL_FROM_ADDRESS is required for outbound mail.');
    }
    if ($mailer === 'resend') {
        $check($value('RESEND_API_KEY') !== '', 'RESEND_API_KEY is required for Resend.');
    }
    if ($mailer === 'smtp') {
        $check($url('MAIL_URL', ['smtp', 'smtps']) || (
            $value('MAIL_HOST') !== '' && $value('MAIL_USERNAME') !== '' && $value('MAIL_PASSWORD') !== ''
            && filter_var($value('MAIL_PORT'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]]) !== false
        ), 'Set MAIL_URL or MAIL_HOST, MAIL_PORT, MAIL_USERNAME and MAIL_PASSWORD for SMTP.');
    }

    if ($enabled('PAYG_ENABLED') || $enabled('WAG_ENABLED') || in_array($mailer, ['resend', 'smtp'], true)) {
        $check($enabled('PILOT_ENABLED'), 'PILOT_ENABLED must be true for pilot payments or outbound notifications.');
    }
    if ($enabled('PILOT_ENABLED')) {
        $emails = array_map('trim', explode(',', $value('PILOT_EMAILS')));
        $check(array_all($emails, fn (string $email): bool => filter_var($email, FILTER_VALIDATE_EMAIL) !== false), 'PILOT_EMAILS requires a private allowlist of valid addresses.');
        if ($enabled('WAG_ENABLED')) {
            $phones = array_map('trim', explode(',', $value('PILOT_PHONES')));
            $check(array_all($phones, fn (string $phone): bool => preg_match('/^[1-9][0-9]{7,14}$/D', $phone) === 1), 'PILOT_PHONES requires a private allowlist of international digits.');
        }
    }
    if ($enabled('WAG_ENABLED')) {
        $services[] = 'wag';
        $check($url('WAG_BASE_URL', ['http', 'https'], 'http://wag:8080'), 'WAG_BASE_URL must be an HTTP endpoint.');
        $check($value('WAG_APP_ENV') === 'production' && $value('WAG_WHATSAPP_MODE') === 'whatsmeow', 'Set WAG_APP_ENV=production and WAG_WHATSAPP_MODE=whatsmeow.');
        $check(strlen($value('WAG_SECRET')) >= 32, 'WAG_SECRET must contain at least 32 bytes.');
        $hash = password_get_info($value('WAG_ADMIN_PASSWORD_HASH'));
        $check($hash['algoName'] === 'bcrypt' && in_array($hash['options']['cost'] ?? null, range(10, 14), true), 'WAG_ADMIN_PASSWORD_HASH must be a bcrypt hash with cost 10–14.');
        $check($url('WAG_WEBHOOK_URL', ['https']), 'WAG_WEBHOOK_URL must be HTTPS.');
    }
    if ($enabled('PAYG_ENABLED')) {
        $services[] = 'payg';
        $check($url('PAYG_SERVICE_URL', ['http', 'https'], 'http://payg:8085'), 'PAYG_SERVICE_URL must be an HTTP endpoint.');
        $check(in_array($value('PAYG_APP_ENV'), ['', 'production'], true), 'PAYG_APP_ENV must be production.');
        $check(strlen($value('PAYG_SECRET')) >= 32, 'PAYG_SECRET must contain at least 32 bytes.');
        $qris = new EmvcoQrisService;
        $check($qris->isPilotMerchantQr($qris->parseEmvcoMetadata($value('PAYG_QRIS_STATIC_PAYLOAD'))), 'PAYG_QRIS_STATIC_PAYLOAD must be a valid static GoPay merchant QRIS.');
    }
    if ($enabled('AI_ENABLED')) {
        $provider = $value('AI_DEFAULT_PROVIDER', 'custom');
        $check(in_array($provider, ['custom', 'rest_llm', 'gemini'], true), 'AI_DEFAULT_PROVIDER must be custom, rest_llm or gemini.');
        if ($provider === 'custom' || $value('CUSTOM_AI_API_KEY') !== '') {
            $check($value('CUSTOM_AI_API_KEY') !== '' && $url('CUSTOM_AI_BASE_URL', ['http', 'https']) && $value('CUSTOM_AI_MODEL') !== '', 'CUSTOM_AI_API_KEY, CUSTOM_AI_BASE_URL and CUSTOM_AI_MODEL are required for OpenAI-compatible AI.');
        }
        if ($provider !== 'custom' || $value('GEMINI_API_KEY') !== '') {
            $check($value('GEMINI_API_KEY') !== '' && $value('GEMINI_MODEL', 'gemini-flash-lite-latest') !== '', 'GEMINI_API_KEY and GEMINI_MODEL are required for Gemini.');
        }
    }
    if ($value('FILESYSTEM_DISK', 'local') === 's3') {
        $check($value('AWS_BUCKET') !== '' && $value('AWS_DEFAULT_REGION') !== '', 'AWS_BUCKET and AWS_DEFAULT_REGION are required for S3.');
        $check(($value('AWS_ACCESS_KEY_ID') === '') === ($value('AWS_SECRET_ACCESS_KEY') === ''), 'Set both S3 credential fields or use an AWS role.');
    }
    if (in_array('--tunnel', $argv, true)) {
        $services[] = 'cloudflared';
        $check($value('CLOUDFLARE_TUNNEL_TOKEN') !== '', 'CLOUDFLARE_TUNNEL_TOKEN is required with --tunnel.');
    }
}

if ($issues !== []) {
    fwrite(STDERR, implode("\n", $issues)."\n");
    exit(1);
}

echo in_array('--services', $argv, true) ? implode("\n", $services)."\n" : "Release preflight passed ($mode).\n";
