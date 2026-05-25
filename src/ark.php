<?php

function app_normalize_reference($ref): ?array
{
    if (!is_array($ref) || empty($ref['url']) || empty($ref['type'])) {
        return null;
    }

    if ($ref['type'] === 'image_url') {
        return [
            'type' => 'image_url',
            'image_url' => ['url' => $ref['url']],
            'role' => $ref['role'] ?? 'reference_image',
        ];
    }

    if ($ref['type'] === 'video_url') {
        return [
            'type' => 'video_url',
            'video_url' => ['url' => $ref['url']],
            'role' => $ref['role'] ?? 'reference_video',
        ];
    }

    if ($ref['type'] === 'audio_url') {
        return [
            'type' => 'audio_url',
            'audio_url' => ['url' => $ref['url']],
            'role' => $ref['role'] ?? 'reference_audio',
        ];
    }

    return null;
}

function app_build_ark_payload(array $input): array
{
    $prompt = trim((string)($input['prompt'] ?? ''));
    if ($prompt === '') {
        throw new RuntimeException('Prompt is required');
    }

    $references = [];
    foreach (($input['references'] ?? []) as $ref) {
        $normalized = app_normalize_reference($ref);
        if ($normalized !== null) {
            $references[] = $normalized;
        }
    }

    $payload = [
        'model' => $input['model'] ?? ARK_MODEL,
        'content' => array_merge([
            [
                'type' => 'text',
                'text' => $prompt,
            ],
        ], $references),
        'watermark' => !empty($input['watermark']),
    ];

    if (($input['ratioMode'] ?? null) !== 'smart') {
        $ratio = $input['ratio'] ?? '9:16';
        if (!in_array($ratio, ['21:9', '16:9', '4:3', '1:1', '3:4', '9:16'], true)) {
            throw new RuntimeException('Unsupported ratio: ' . $ratio);
        }
        $payload['ratio'] = $ratio;
    }

    if (($input['durationMode'] ?? null) !== 'smart') {
        $duration = (float)($input['duration'] ?? 10);
        if (!is_finite($duration) || $duration < 1 || $duration > MAX_CLIP_SECONDS) {
            throw new RuntimeException('Duration must be between 1 and ' . MAX_CLIP_SECONDS . ' seconds per Seedance task.');
        }
        $payload['duration'] = $duration + 0;
    }

    if (!empty($input['resolution'])) {
        if (!in_array($input['resolution'], ['480p', '720p', '1080p'], true)) {
            throw new RuntimeException('Unsupported resolution: ' . $input['resolution']);
        }
        $payload['resolution'] = $input['resolution'];
    }

    $payload['generate_audio'] = ($input['outputSoundMode'] ?? null) !== 'off';

    return $payload;
}

function app_summarize_ark_payload(array $payload): array
{
    $content = is_array($payload['content'] ?? null) ? $payload['content'] : [];
    $imageCount = 0;
    $audioCount = 0;
    $videoCount = 0;
    $referenceOrder = [];

    foreach ($content as $item) {
        if (($item['type'] ?? '') === 'text') {
            continue;
        }

        if (($item['type'] ?? '') === 'image_url') {
            $imageCount++;
            $referenceOrder[] = [
                'slot' => 'Image ' . $imageCount,
                'type' => $item['type'],
                'role' => $item['role'] ?? 'reference_image',
            ];
            continue;
        }

        if (($item['type'] ?? '') === 'audio_url') {
            $audioCount++;
            $referenceOrder[] = [
                'slot' => 'Audio ' . $audioCount,
                'type' => $item['type'],
                'role' => $item['role'] ?? 'reference_audio',
            ];
            continue;
        }

        if (($item['type'] ?? '') === 'video_url') {
            $videoCount++;
            $referenceOrder[] = [
                'slot' => 'Video ' . $videoCount,
                'type' => $item['type'],
                'role' => $item['role'] ?? 'reference_video',
            ];
            continue;
        }

        $referenceOrder[] = [
            'slot' => 'Unknown',
            'type' => $item['type'] ?? '',
            'role' => $item['role'] ?? '',
        ];
    }

    return [
        'model' => $payload['model'] ?? null,
        'duration' => $payload['duration'] ?? null,
        'ratio' => $payload['ratio'] ?? 'smart',
        'resolution' => $payload['resolution'] ?? null,
        'generateAudio' => $payload['generate_audio'] ?? null,
        'totalReferences' => count(array_filter($content, function ($item) {
            return ($item['type'] ?? '') !== 'text';
        })),
        'referenceOrder' => $referenceOrder,
    ];
}

function app_save_job(array $job): void
{
    $file = JOBS_DIR . DIRECTORY_SEPARATOR . $job['localJobId'] . '.json';
    if (file_put_contents($file, json_encode($job, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)) === false) {
        throw new RuntimeException('Failed to save job: ' . $file);
    }
}

function app_submit_task(array $input): array
{
    if (ARK_API_KEY === '') {
        throw new RuntimeException('ARK_API_KEY is missing. Set it before running the app.');
    }

    $payload = app_build_ark_payload($input);
    $response = app_http_json(
        rtrim(ARK_BASE_URL, '/') . '/contents/generations/tasks',
        'POST',
        $payload,
        ['Authorization: Bearer ' . ARK_API_KEY]
    );

    $data = app_json_decode_response($response['body']);
    if ($response['status'] < 200 || $response['status'] >= 300) {
        throw new RuntimeException('BytePlus submit failed ' . $response['status'] . ': ' . $response['body']);
    }

    $localJobId = 'job_' . app_now_ms() . '_' . app_random_hex(3);
    $taskId = $data['id']
        ?? $data['task_id']
        ?? ($data['data']['id'] ?? null)
        ?? ($data['data']['task_id'] ?? null)
        ?? ($data['task']['id'] ?? null);

    $job = [
        'localJobId' => $localJobId,
        'taskId' => $taskId,
        'status' => 'submitted',
        'createdAt' => date('c'),
        'provider' => 'byteplus-modelark',
        'requestSummary' => app_summarize_ark_payload($payload),
        'request' => $payload,
        'submitResponse' => $data,
    ];
    app_save_job($job);
    return $job;
}

function app_submit_many_tasks(array $input): array
{
    $buildQuantity = max(1, min(4, (int)($input['buildQuantity'] ?? 1)));
    $jobs = [];

    for ($index = 0; $index < $buildQuantity; $index++) {
        $copy = $input;
        $copy['clientBuildIndex'] = $index + 1;
        $jobs[] = app_submit_task($copy);
    }

    return $jobs;
}

function app_poll_task(string $taskId): array
{
    if (ARK_API_KEY === '') {
        throw new RuntimeException('ARK_API_KEY is missing. Set it before running the app.');
    }
    if ($taskId === '') {
        throw new RuntimeException('taskId is required');
    }

    $response = app_http_request(
        rtrim(ARK_BASE_URL, '/') . '/contents/generations/tasks/' . rawurlencode($taskId),
        'GET',
        ['Authorization: Bearer ' . ARK_API_KEY]
    );

    $data = app_json_decode_response($response['body']);
    if ($response['status'] < 200 || $response['status'] >= 300) {
        throw new RuntimeException('BytePlus poll failed ' . $response['status'] . ': ' . $response['body']);
    }

    return is_array($data) ? $data : ['raw' => $response['body']];
}

