<?php

function app_reference_to_image_file(array $ref, int $index, array &$tempFiles): array
{
    $url = (string)($ref['url'] ?? '');
    if ($url === '') {
        throw new RuntimeException('Reference ' . ($index + 1) . ' is missing a URL.');
    }

    if (strpos($url, 'data:') === 0) {
        $parsed = app_parse_data_url($url);
        if (strpos($parsed['contentType'], 'image/') !== 0) {
            throw new RuntimeException('Reference ' . ($index + 1) . ' is not an image.');
        }

        $ext = explode('/', $parsed['contentType'])[1] ?? 'png';
        $ext = preg_replace('/[^a-z0-9]/i', '', $ext) ?: 'png';
        $path = tempnam(sys_get_temp_dir(), 'seedance_ref_');
        if ($path === false) {
            throw new RuntimeException('Failed to create temp file for image reference.');
        }
        $target = $path . '.' . $ext;
        rename($path, $target);
        file_put_contents($target, $parsed['buffer']);
        $tempFiles[] = $target;

        return [
            'path' => $target,
            'filename' => 'reference-' . ($index + 1) . '.' . $ext,
            'contentType' => $parsed['contentType'],
        ];
    }

    $response = app_http_request($url, 'GET', [], null, 120);
    if ($response['status'] < 200 || $response['status'] >= 300) {
        throw new RuntimeException('Failed to download reference image ' . ($index + 1) . ': ' . $response['status']);
    }

    $contentType = $response['headers']['content-type'] ?? 'image/png';
    $contentType = trim(explode(';', $contentType)[0]);
    if (strpos($contentType, 'image/') !== 0) {
        throw new RuntimeException('Reference ' . ($index + 1) . ' URL did not return an image.');
    }

    $ext = explode('/', $contentType)[1] ?? 'png';
    $ext = preg_replace('/[^a-z0-9]/i', '', $ext) ?: 'png';
    $path = tempnam(sys_get_temp_dir(), 'seedance_ref_');
    if ($path === false) {
        throw new RuntimeException('Failed to create temp file for downloaded image reference.');
    }
    $target = $path . '.' . $ext;
    rename($path, $target);
    file_put_contents($target, $response['body']);
    $tempFiles[] = $target;

    return [
        'path' => $target,
        'filename' => 'reference-' . ($index + 1) . '.' . $ext,
        'contentType' => $contentType,
    ];
}

function app_generate_product_sheet(array $input): array
{
    if (OPENAI_API_KEY === '') {
        throw new RuntimeException('OPENAI_API_KEY is missing. Add it to seedance-byteplus-php/.env to generate product sheets.');
    }

    $prompt = trim((string)($input['prompt'] ?? app_build_product_sheet_prompt($input)));
    $imageReferences = [];
    foreach (($input['references'] ?? []) as $ref) {
        if (is_array($ref) && ($ref['type'] ?? null) === 'image_url' && !empty($ref['url'])) {
            $imageReferences[] = $ref;
        }
    }

    $size = $input['size'] ?? app_openai_size_for_ratio($input['ratioMode'] ?? null, $input['ratio'] ?? null);
    $outputFormat = $input['outputFormat'] ?? OPENAI_IMAGE_OUTPUT_FORMAT;
    $quality = $input['quality'] ?? OPENAI_IMAGE_QUALITY;
    $timeoutSeconds = max(1, (int)ceil(OPENAI_IMAGE_REQUEST_TIMEOUT_MS / 1000));
    $tempFiles = [];

    try {
        if (count($imageReferences) > 0) {
            $files = [];
            foreach ($imageReferences as $index => $ref) {
                $image = app_reference_to_image_file($ref, $index, $tempFiles);
                $files[] = [
                    'name' => 'image[]',
                    'filename' => $image['filename'],
                    'path' => $image['path'],
                    'contentType' => $image['contentType'],
                ];
            }

            $response = app_http_multipart(
                'https://api.openai.com/v1/images/edits',
                [
                    'model' => OPENAI_IMAGE_MODEL,
                    'prompt' => $prompt,
                    'n' => '1',
                    'size' => $size,
                    'quality' => $quality,
                    'output_format' => $outputFormat,
                ],
                $files,
                ['Authorization: Bearer ' . OPENAI_API_KEY],
                $timeoutSeconds
            );
        } else {
            $response = app_http_json(
                'https://api.openai.com/v1/images/generations',
                'POST',
                [
                    'model' => OPENAI_IMAGE_MODEL,
                    'prompt' => $prompt,
                    'n' => 1,
                    'size' => $size,
                    'quality' => $quality,
                    'output_format' => $outputFormat,
                ],
                ['Authorization: Bearer ' . OPENAI_API_KEY],
                $timeoutSeconds
            );
        }
    } finally {
        foreach ($tempFiles as $tempFile) {
            if (is_file($tempFile)) {
                @unlink($tempFile);
            }
        }
    }

    if ($response['status'] < 200 || $response['status'] >= 300) {
        throw new RuntimeException('OpenAI image request failed ' . $response['status'] . ': ' . substr($response['body'], 0, 900));
    }

    $data = json_decode($response['body'], true);
    if (json_last_error() !== JSON_ERROR_NONE || !is_array($data)) {
        throw new RuntimeException('OpenAI returned non-JSON response: ' . substr($response['body'], 0, 300));
    }

    $contentType = app_output_content_type($outputFormat);
    $images = [];
    foreach (($data['data'] ?? []) as $item) {
        if (!empty($item['b64_json'])) {
            $dataUrl = 'data:' . $contentType . ';base64,' . $item['b64_json'];
            $ext = explode('/', $contentType)[1] ?? 'png';
            $filePath = SHEETS_DIR . DIRECTORY_SEPARATOR . 'product-sheet-' . app_now_ms() . '.' . $ext;
            file_put_contents($filePath, base64_decode($item['b64_json']));
            $images[] = [
                'dataUrl' => $dataUrl,
                'filePath' => $filePath,
            ];
        } elseif (!empty($item['url'])) {
            $images[] = ['url' => $item['url']];
        }
    }

    if (!$images) {
        throw new RuntimeException('OpenAI response did not include an image: ' . substr($response['body'], 0, 500));
    }

    return [
        'provider' => 'openai',
        'model' => OPENAI_IMAGE_MODEL,
        'size' => $size,
        'quality' => $quality,
        'outputFormat' => $outputFormat,
        'images' => $images,
        'usage' => $data['usage'] ?? null,
    ];
}

