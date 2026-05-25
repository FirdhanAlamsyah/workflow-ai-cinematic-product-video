<?php

function app_http_request(
    string $url,
    string $method = 'GET',
    array $headers = [],
    $body = null,
    int $timeoutSeconds = 120
): array {
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_TIMEOUT => $timeoutSeconds,
            CURLOPT_CUSTOMREQUEST => $method,
        ]);

        if ($headers) {
            curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        }

        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }

        $raw = curl_exec($ch);
        if ($raw === false) {
            $message = curl_error($ch);
            curl_close($ch);
            throw new RuntimeException('HTTP request failed: ' . $message);
        }

        $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $contentType = (string)curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
        $headerSize = (int)curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        $headerText = substr($raw, 0, $headerSize);
        $responseBody = substr($raw, $headerSize);
        curl_close($ch);

        return [
            'status' => $status,
            'headers' => app_parse_headers($headerText, $contentType),
            'body' => $responseBody,
        ];
    }

    $contextHeaders = implode("\r\n", $headers);
    $options = [
        'http' => [
            'method' => $method,
            'header' => $contextHeaders,
            'ignore_errors' => true,
            'timeout' => $timeoutSeconds,
        ],
    ];

    if ($body !== null) {
        $options['http']['content'] = $body;
    }

    $responseBody = file_get_contents($url, false, stream_context_create($options));
    if ($responseBody === false) {
        throw new RuntimeException('HTTP request failed: ' . $url);
    }

    $status = 0;
    $headerText = implode("\n", $http_response_header ?? []);
    if (preg_match('/HTTP\/\S+\s+(\d+)/', $headerText, $matches)) {
        $status = (int)$matches[1];
    }

    return [
        'status' => $status,
        'headers' => app_parse_headers($headerText, ''),
        'body' => $responseBody,
    ];
}

function app_http_json(
    string $url,
    string $method,
    array $payload,
    array $headers = [],
    int $timeoutSeconds = 120
): array {
    $headers[] = 'Content-Type: application/json';
    return app_http_request($url, $method, $headers, json_encode($payload, JSON_UNESCAPED_SLASHES), $timeoutSeconds);
}

function app_http_multipart(
    string $url,
    array $fields,
    array $files,
    array $headers = [],
    int $timeoutSeconds = 180
): array {
    $boundary = '----SeedancePhpBoundary' . app_random_hex(12);
    $body = '';

    foreach ($fields as $name => $value) {
        $body .= "--{$boundary}\r\n";
        $body .= 'Content-Disposition: form-data; name="' . addcslashes((string)$name, "\"\\") . "\"\r\n\r\n";
        $body .= (string)$value . "\r\n";
    }

    foreach ($files as $file) {
        $fileBody = file_get_contents($file['path']);
        if ($fileBody === false) {
            throw new RuntimeException('Failed to read multipart file: ' . $file['path']);
        }

        $body .= "--{$boundary}\r\n";
        $body .= 'Content-Disposition: form-data; name="' . addcslashes($file['name'], "\"\\") . '"; filename="' .
            addcslashes($file['filename'], "\"\\") . "\"\r\n";
        $body .= 'Content-Type: ' . $file['contentType'] . "\r\n\r\n";
        $body .= $fileBody . "\r\n";
    }

    $body .= "--{$boundary}--\r\n";
    $headers[] = 'Content-Type: multipart/form-data; boundary=' . $boundary;

    return app_http_request($url, 'POST', $headers, $body, $timeoutSeconds);
}

function app_parse_headers(string $headerText, string $fallbackContentType): array
{
    $headers = [];
    foreach (preg_split('/\r?\n/', $headerText) as $line) {
        $colon = strpos($line, ':');
        if ($colon === false) {
            continue;
        }
        $name = strtolower(trim(substr($line, 0, $colon)));
        $value = trim(substr($line, $colon + 1));
        $headers[$name] = $value;
    }

    if ($fallbackContentType !== '' && !isset($headers['content-type'])) {
        $headers['content-type'] = $fallbackContentType;
    }

    return $headers;
}

