<?php

declare(strict_types=1);

function simulator_h(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

function simulator_base_url(): string
{
    $scriptName = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? '/index.php'));
    $basePath = rtrim((string) dirname($scriptName), '/');

    if ($basePath === '.' || $basePath === '/') {
        return '';
    }

    return $basePath;
}

function simulator_normalize_path(string $path): string
{
    $path = trim($path);

    if ($path === '') {
        return '/';
    }

    $normalized = '/' . ltrim($path, '/');

    if ($normalized !== '/' && str_ends_with($normalized, '/')) {
        $normalized = rtrim($normalized, '/');
    }

    return $normalized === '' ? '/' : $normalized;
}

function simulator_strip_entrypoint(string $path): string
{
    if ($path === '/index.php') {
        return '/';
    }

    if (str_starts_with($path, '/index.php/')) {
        $path = substr($path, strlen('/index.php'));
        $path = $path === false || $path === '' ? '/' : $path;
    }

    return simulator_normalize_path($path);
}

function simulator_server_path_value(string $value): string
{
    $rawPath = parse_url($value, PHP_URL_PATH);
    $path = simulator_normalize_path((string) ($rawPath ?: $value));
    $baseUrl = simulator_base_url();

    if ($baseUrl !== '' && str_starts_with($path, $baseUrl . '/')) {
        $path = substr($path, strlen($baseUrl));
        $path = $path === false || $path === '' ? '/' : $path;
    } elseif ($baseUrl !== '' && $path === $baseUrl) {
        $path = '/';
    }

    return simulator_strip_entrypoint($path);
}

function simulator_request_path(): string
{
    $candidates = array();

    $rewrittenRoute = $_GET['__route'] ?? null;
    if (is_string($rewrittenRoute) && trim($rewrittenRoute) !== '') {
        $path = simulator_server_path_value($rewrittenRoute);
        if (!in_array($path, $candidates, true)) {
            $candidates[] = $path;
        }
    }

    foreach (array('PATH_INFO', 'ORIG_PATH_INFO', 'REDIRECT_URL', 'UNENCODED_URL', 'REQUEST_URI') as $key) {
        $value = $_SERVER[$key] ?? null;
        if (!is_string($value) || trim($value) === '') {
            continue;
        }

        $path = simulator_server_path_value($value);
        if (!in_array($path, $candidates, true)) {
            $candidates[] = $path;
        }
    }

    foreach ($candidates as $path) {
        if (str_starts_with($path, '/api/')) {
            return $path;
        }
    }

    return $candidates[0] ?? '/';
}

function simulator_asset_url(string $path): string
{
    $baseUrl = simulator_base_url();
    $relativePath = ltrim($path, '/');
    $url = ($baseUrl !== '' ? $baseUrl : '') . '/assets/' . $relativePath;
    $filePath = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath);

    if (is_file($filePath)) {
        $url .= '?v=' . (string) filemtime($filePath);
    }

    return $url;
}

function simulator_instance_id(): string
{
    // Instancias: cada persona/equipo puede trabajar con su propio estado usando ?instance=nombre.
    $rawInstance = $_GET['instance'] ?? ($_SERVER['HTTP_X_SIMULATOR_INSTANCE'] ?? 'default');
    $instance = is_string($rawInstance) ? strtolower(trim($rawInstance)) : 'default';
    $instance = preg_replace('/[^a-z0-9_-]+/', '-', $instance);
    $instance = trim((string) $instance, '-_');

    if ($instance === '') {
        return 'default';
    }

    return substr($instance, 0, 40);
}

function simulator_instance_state_file(string $instanceId): string
{
    // Instancias: default usa el archivo original; las demas guardan estado aislado por instancia.
    $root = dirname(__DIR__, 2);

    if ($instanceId === 'default') {
        return $root . '/storage/state.json';
    }

    return $root . '/storage/instances/' . $instanceId . '/state.json';
}

function jsonResponse(array $payload, int $statusCode = 200): void
{
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
}

function getJsonInput(): array
{
    $rawInput = file_get_contents('php://input');

    if ($rawInput === false || trim($rawInput) === '') {
        return [];
    }

    $decoded = json_decode($rawInput, true);

    return is_array($decoded) ? $decoded : [];
}

function nowIso(): string
{
    return date('c');
}

function formatMoney(int $cents): string
{
    return number_format($cents / 100, 2, ',', '.') . ' EUR';
}

function normalizeAmountToCents(mixed $value): ?int
{
    if (is_int($value)) {
        return $value >= 0 ? $value : null;
    }

    if (is_float($value)) {
        return $value >= 0 ? (int) round($value * 100) : null;
    }

    if (!is_string($value)) {
        return null;
    }

    $trimmed = trim($value);

    if ($trimmed === '') {
        return null;
    }

    if (preg_match('/^\d+$/', $trimmed) === 1) {
        return (int) $trimmed;
    }

    $normalized = str_replace(',', '.', $trimmed);

    if (!is_numeric($normalized)) {
        return null;
    }

    $amount = (float) $normalized;

    return $amount >= 0 ? (int) round($amount * 100) : null;
}
