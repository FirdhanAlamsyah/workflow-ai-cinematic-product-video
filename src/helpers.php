<?php

function app_env(string $key, $default = null)
{
    $value = $_ENV[$key] ?? getenv($key);
    return $value === false || $value === null || $value === '' ? $default : $value;
}

function app_load_env(string $path): void
{
    if (!is_file($path)) {
        return;
    }

    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines === false) {
        return;
    }

    foreach ($lines as $line) {
        $trimmed = trim($line);
        if ($trimmed === '' || strpos($trimmed, '#') === 0) {
            continue;
        }

        $eq = strpos($trimmed, '=');
        if ($eq === false) {
            continue;
        }

        $key = trim(substr($trimmed, 0, $eq));
        $value = trim(substr($trimmed, $eq + 1));
        $value = preg_replace('/^[\'"]|[\'"]$/', '', $value);

        if ($key !== '' && getenv($key) === false) {
            $_ENV[$key] = $value;
            putenv($key . '=' . $value);
        }
    }
}

function app_ensure_dir(string $path): void
{
    if (!is_dir($path) && !mkdir($path, 0775, true) && !is_dir($path)) {
        throw new RuntimeException('Failed to create directory: ' . $path);
    }
}

function app_send_json(int $status, array $data): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
}

function app_read_json_body(): array
{
    $contentLength = (int)($_SERVER['CONTENT_LENGTH'] ?? 0);
    if ($contentLength > MAX_BODY_BYTES) {
        throw new RuntimeException(
            'Request body too large. Limit is ' . round(MAX_BODY_BYTES / 1024 / 1024) . 'MB.'
        );
    }

    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') {
        return [];
    }

    $data = json_decode($raw, true);
    if (json_last_error() !== JSON_ERROR_NONE || !is_array($data)) {
        throw new RuntimeException('Request body must be valid JSON.');
    }

    return $data;
}

function app_redact_data_urls($value)
{
    if (is_array($value)) {
        $result = [];
        foreach ($value as $key => $item) {
            $result[$key] = app_redact_data_urls($item);
        }
        return $result;
    }

    if (is_string($value) && strpos($value, 'data:') === 0) {
        $comma = strpos($value, ',');
        $meta = $comma === false ? substr($value, 0, 60) : substr($value, 0, $comma);
        return $meta . ',<base64 redacted>';
    }

    return $value;
}

function app_clean_brief($value): string
{
    $text = trim((string)$value);
    $text = preg_replace('/\s+/', ' ', $text);
    return substr($text ?? '', 0, 700);
}

function app_bounded_number($value, float $fallback, float $min, float $max): float
{
    if (!is_numeric($value)) {
        return $fallback;
    }

    $parsed = (float)$value;
    return max($min, min($max, $parsed));
}

function app_random_hex(int $bytes = 3): string
{
    try {
        return bin2hex(random_bytes($bytes));
    } catch (Throwable $error) {
        return substr(str_replace('.', '', uniqid('', true)), -($bytes * 2));
    }
}

function app_now_ms(): int
{
    return (int)floor(microtime(true) * 1000);
}

function app_json_decode_response(string $body)
{
    $data = json_decode($body, true);
    if (json_last_error() === JSON_ERROR_NONE) {
        return $data;
    }
    return ['raw' => $body];
}

function app_path_starts_with(string $path, string $root): bool
{
    $normalizedPath = rtrim(str_replace('\\', '/', $path), '/');
    $normalizedRoot = rtrim(str_replace('\\', '/', $root), '/');
    return $normalizedPath === $normalizedRoot || strpos($normalizedPath, $normalizedRoot . '/') === 0;
}

