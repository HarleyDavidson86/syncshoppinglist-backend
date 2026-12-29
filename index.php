<?php
declare(strict_types=1);

ini_set('display_errors', '0');
date_default_timezone_set('Europe/Berlin');
require __DIR__ . '/ItemStore.php';

const MAX_BODY_BYTES = 10_000;
const MAX_NAME_BYTES = 255;

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

function respond(int $status, mixed $body = null): never
{
    http_response_code($status);
    if ($body !== null) {
        echo json_encode($body, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }
    exit;
}

function methodNotAllowed(string $allowed): never
{
    header("Allow: $allowed");
    respond(405, ['error' => 'Method not allowed']);
}

/** Reads the request body; anything but a JSON object or list counts as empty. */
function readBody(): array
{
    $raw = (string) file_get_contents('php://input', false, null, 0, MAX_BODY_BYTES + 1);
    if (strlen($raw) > MAX_BODY_BYTES) {
        respond(413, ['error' => 'Request body too large']);
    }
    try {
        $data = json_decode($raw, true, 8, JSON_THROW_ON_ERROR);
    } catch (JsonException) {
        respond(400, ['error' => 'Invalid JSON']);
    }
    return is_array($data) ? $data : [];
}

/** Returns the validated "name" of a request body. */
function validName(array $body): string
{
    $name = $body['name'] ?? null;
    if (!is_string($name)) {
        respond(400, ['error' => 'Field "name" (string) is required']);
    }
    // Replace control characters (incl. line breaks) with a space, then trim; json_decode already guarantees valid UTF-8.
    $name = trim(preg_replace('/\p{Cc}+/u', ' ', $name));
    if ($name === '' || strlen($name) > MAX_NAME_BYTES) {
        respond(400, ['error' => 'Field "name" must be 1-' . MAX_NAME_BYTES . ' bytes long']);
    }
    return $name;
}

/**
 * Returns the validated fields of a PUT body as [name, checked]; null means "not sent, leave unchanged".
 * App version 1.0.0 only sends "name", so "checked" must stay optional.
 *
 * @return array{?string, ?bool}
 */
function validChanges(array $body): array
{
    $checked = $body['checked'] ?? null;
    if ($checked !== null && !is_bool($checked)) {
        respond(400, ['error' => 'Field "checked" must be a boolean']);
    }
    // Without "checked", "name" is required.
    $name = $checked === null || isset($body['name']) ? validName($body) : null;
    return [$name, $checked];
}

try {
    // --- Config: environment variable wins over config.php ---
    $config = is_file(__DIR__ . '/config.php') ? require __DIR__ . '/config.php' : [];
    $apiKey = (string) (getenv('SHOPPINGLIST_API_KEY') ?: ($config['api_key'] ?? ''));
    if (strlen($apiKey) < 32) {
        error_log('shoppinglist: API key missing or shorter than 32 characters, refusing all requests');
        respond(500, ['error' => 'Server misconfigured']);
    }

    // --- Authentication (constant-time comparison) ---
    $givenKey = $_SERVER['HTTP_API_KEY'] ?? '';
    if (!is_string($givenKey) || !hash_equals($apiKey, $givenKey)) {
        respond(401, ['error' => 'Unauthorized']);
    }

    // --- Routing: [<install dir>]/api/v1/shoppingitems[/{id}] ---
    $path = rtrim((string) parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH), '/');
    // Installed in a subdirectory (e.g. /einkaufsliste with the app's base URL https://host/einkaufsliste):
    // strip that directory. When installed as /api itself, the path already starts with /api/v1.
    $baseDir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
    if ($baseDir !== '' && str_starts_with($path, $baseDir . '/api/')) {
        $path = substr($path, strlen($baseDir));
    }
    if (!preg_match('#^/api/v1/shoppingitems(?:/(\d{1,9}))?$#', $path, $m)) {
        respond(404, ['error' => 'Not found']);
    }
    $id = isset($m[1]) ? (int) $m[1] : null;
    $store = new ItemStore($config['data_file'] ?? __DIR__ . '/data/shoppingitems.json');
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

    if ($id === null) {
        match ($method) {
            'GET' => respond(200, $store->all()),
            'POST' => respond(200, $store->create(validName(readBody()))),
            default => methodNotAllowed('GET, POST'),
        };
    }

    $notFound = ['error' => 'Item not found'];
    match ($method) {
        'GET' => ($item = $store->find($id)) ? respond(200, $item) : respond(404, $notFound),
        'PUT' => ($item = $store->update($id, ...validChanges(readBody()))) ? respond(200, $item) : respond(404, $notFound),
        'DELETE' => $store->delete($id) ? respond(204) : respond(404, $notFound),
        default => methodNotAllowed('GET, PUT, DELETE'),
    };
} catch (Throwable $e) {
    error_log('shoppinglist: ' . $e);
    respond(500, ['error' => 'Internal server error']);
}
