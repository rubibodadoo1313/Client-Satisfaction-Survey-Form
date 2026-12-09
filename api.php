<?php
declare(strict_types=1);

// Public, write-only companion to OME. Never add response listing or admin routes here.
date_default_timezone_set('UTC');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');

final class SurveyError extends RuntimeException {
    public function __construct(int $status, string $message) { parent::__construct($message, $status); }
}
function fail(int $status, string $message): never { throw new SurveyError($status, $message); }
function reply(int $status, array $value): never {
    http_response_code($status);
    echo json_encode($value, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
    exit;
}
function text_value(mixed $value, int $max): string {
    if (!is_string($value)) return '';
    $value = trim($value);
    return function_exists('mb_substr') ? mb_substr($value, 0, $max, 'UTF-8') : substr($value, 0, $max);
}
function json_body(): array {
    if (!str_starts_with(strtolower($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json')) fail(415, 'JSON request required');
    if ((int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 15000) fail(413, 'Request too large');
    $raw = file_get_contents(PHP_SAPI === 'cli' ? 'php://stdin' : 'php://input');
    if ($raw === false || strlen($raw) > 15000) fail(413, 'Request too large');
    try { $body = json_decode($raw, true, 32, JSON_THROW_ON_ERROR); }
    catch (JsonException) { fail(400, 'Invalid JSON'); }
    if (!is_array($body) || array_is_list($body)) fail(400, 'JSON object required');
    return $body;
}
function same_origin(): void {
    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    if ($origin === '') return;
    $host = strtolower($_SERVER['HTTP_HOST'] ?? '');
    $url = parse_url($origin);
    if (!$url || !isset($url['scheme'], $url['host']) || !in_array($url['scheme'], ['http', 'https'], true)) fail(403, 'Origin not allowed');
    $originHost = strtolower($url['host']) . (isset($url['port']) ? ':' . $url['port'] : '');
    if ($originHost !== $host) fail(403, 'Origin not allowed');
}
function valid_date(mixed $value): bool {
    if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) return false;
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    return $date !== false && $date->format('Y-m-d') === $value;
}
function encryption_key(array $config): string {
    $hex = $config['pii_key'] ?? '';
    if (!is_string($hex) || !preg_match('/^[a-fA-F0-9]{64}$/', $hex)) fail(503, 'Personal-details encryption is not configured');
    return hex2bin($hex);
}
function encrypted_details(array $details, string $key): string {
    $nonce = random_bytes(12);
    $cipher = openssl_encrypt(json_encode($details, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag);
    if ($cipher === false) throw new RuntimeException('Encryption failed');
    return 'v1:' . base64_encode($nonce . $tag . $cipher);
}
function clean_comment(mixed $input): string {
    $value = text_value($input, 5000);
    $value = preg_replace('/\S+@\S+/u', '[email removed]', $value);
    return preg_replace('/(\+?63|0)9\d{9}/u', '[number removed]', $value);
}
function rate_limit(PDO $db, string $key): void {
    // Reuse OME's login_attempts table with a distinct HMAC namespace. Ten public
    // submissions per IP per hour; raw IP addresses are never stored in MySQL.
    $db->prepare('INSERT INTO login_attempts (ip_hash, attempts, reset_at) VALUES (?, 1, DATE_ADD(UTC_TIMESTAMP(), INTERVAL 1 HOUR)) ON DUPLICATE KEY UPDATE attempts = IF(reset_at <= UTC_TIMESTAMP(), 1, attempts + 1), reset_at = IF(reset_at <= UTC_TIMESTAMP(), DATE_ADD(UTC_TIMESTAMP(), INTERVAL 1 HOUR), reset_at)')->execute([$key]);
    $stmt = $db->prepare('SELECT attempts FROM login_attempts WHERE ip_hash = ?');
    $stmt->execute([$key]);
    if ((int) $stmt->fetchColumn() > 10) fail(429, 'Too many submissions. Please try again later.');
}

try {
    $action = $_GET['action'] ?? '';
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    if ($method === 'GET' && $action === 'form') {
        $metadata = json_decode(file_get_contents(__DIR__ . '/private/form.json'), true, 32, JSON_THROW_ON_ERROR);
        reply(200, ['form' => $metadata['form'], 'lists' => [
            'cc1' => $metadata['form']['cc1'], 'cc2' => $metadata['form']['cc2'], 'cc3' => $metadata['form']['cc3']
        ]]);
    }
    if ($method !== 'POST' || $action !== 'submit') fail(404, 'Not found');
    same_origin();
    $input = json_body();
    if (text_value($input['website'] ?? '', 100) !== '') reply(201, ['id' => 'CSS-RECEIVED']); // Invisible honeypot.
    if (($input['consent'] ?? false) !== true) fail(400, 'Consent is required');

    $configFile = is_file(__DIR__ . '/private/config.php')
        ? __DIR__ . '/private/config.php'
        : dirname(__DIR__) . '/private/config.php';
    if (!is_file($configFile)) fail(503, 'Database is not configured');
    $config = require $configFile;
    if (!is_array($config)) fail(503, 'Database configuration is invalid');
    $key = encryption_key($config);
    $db = new PDO(
        sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $config['db_host'], $config['db_port'], $config['db_name']),
        $config['db_user'], $config['db_password'],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]
    );
    $db->exec("SET time_zone = '+00:00'");
    $rateKey = hash_hmac('sha256', 'css-public:' . ($_SERVER['REMOTE_ADDR'] ?? ''), $key);
    rate_limit($db, $rateKey);

    if (!valid_date($input['date'] ?? null)) fail(400, 'Enter a valid response date');
    $today = new DateTimeImmutable('today', new DateTimeZone('Asia/Manila'));
    if ($input['date'] > $today->format('Y-m-d')) fail(400, 'Response date cannot be in the future');
    $metadata = json_decode(file_get_contents(__DIR__ . '/private/form.json'), true, 32, JSON_THROW_ON_ERROR);
    $structure = $metadata['form']['structure'];
    $office = text_value($input['office'] ?? null, 250);
    $officeConfig = null;
    foreach ($structure as $entry) if ($entry['office'] === $office) { $officeConfig = $entry; break; }
    if ($officeConfig === null) fail(400, 'Choose a valid office');
    $unit = text_value($input['unit'] ?? '', 250);
    if (count($officeConfig['units']) && !in_array($unit, $officeConfig['units'], true)) fail(400, 'Choose a valid unit');
    if (!$officeConfig['units']) $unit = '';
    $service = text_value($input['service'] ?? '', 500);
    $gender = text_value($input['gender'] ?? '', 100);
    $type = text_value($input['type'] ?? '', 100);
    if ($service === '' || $gender === '' || $type === '') fail(400, 'Service and client details are required');
    $cc = [];
    foreach (['cc1', 'cc2', 'cc3'] as $field) {
        $value = $input[$field] ?? null;
        if (!is_int($value) || $value < -1 || $value > 5) fail(400, 'Invalid Citizen’s Charter answer');
        $cc[$field] = $value;
    }
    if ($cc['cc1'] < 0 || $cc['cc1'] > 3) fail(400, 'Answer the Citizen’s Charter questions');
    if ($cc['cc1'] === 3) { $cc['cc2'] = -1; $cc['cc3'] = -1; }
    elseif ($cc['cc2'] < 0 || $cc['cc2'] > 3 || $cc['cc3'] < 0 || $cc['cc3'] > 2) fail(400, 'Answer the Citizen’s Charter questions');
    $sqd = $input['sqd'] ?? null;
    if (!is_array($sqd) || count($sqd) !== 11) fail(400, 'Rate all 11 service-quality statements');
    foreach ($sqd as $rating) if (!is_int($rating) || $rating < 0 || $rating > 5) fail(400, 'Invalid service-quality rating');

    $details = [
        'legalName' => text_value($input['legalName'] ?? '', 250),
        'contact' => text_value($input['contact'] ?? '', 80),
        'email' => text_value($input['email'] ?? '', 254),
        'staff' => text_value($input['staff'] ?? '', 250)
    ];
    if ($details['email'] !== '' && !filter_var($details['email'], FILTER_VALIDATE_EMAIL)) fail(400, 'Enter a valid email address');
    $id = 'CSS-' . strtoupper(bin2hex(random_bytes(6)));
    $db->beginTransaction();
    try {
        $db->prepare('INSERT INTO responses (id,response_date,office,unit,service,gender,client_type,cc1,cc2,cc3,sqd,comment,routed,source) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)')->execute([
            $id, $input['date'], $office, $unit, $service, $gender, $type,
            $cc['cc1'], $cc['cc2'], $cc['cc3'], implode('', $sqd), clean_comment($input['comment'] ?? ''), 0, 'web'
        ]);
        if (implode('', $details) !== '') {
            $db->prepare('INSERT INTO respondent_details (response_id, encrypted_data) VALUES (?, ?)')->execute([$id, encrypted_details($details, $key)]);
        }
        $db->commit();
    } catch (Throwable $error) {
        $db->rollBack();
        throw $error;
    }
    reply(201, ['id' => $id]);
} catch (SurveyError $error) {
    reply($error->getCode(), ['error' => $error->getMessage()]);
} catch (Throwable $error) {
    error_log('CSS public survey failed: ' . $error->getMessage());
    reply(500, ['error' => 'The survey could not save your response. Please try again later.']);
}
