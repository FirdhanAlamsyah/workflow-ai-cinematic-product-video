<?php

function app_parse_data_url(string $dataUrl): array
{
    if (strpos($dataUrl, 'data:') !== 0) {
        throw new RuntimeException('Invalid data URL.');
    }

    $commaIndex = strpos($dataUrl, ',');
    if ($commaIndex === false) {
        throw new RuntimeException('Invalid data URL.');
    }

    $header = substr($dataUrl, 5, $commaIndex - 5);
    $base64MarkerIndex = strripos($header, ';base64');
    if ($base64MarkerIndex === false) {
        throw new RuntimeException('Only base64 data URLs are supported.');
    }

    $contentType = trim(explode(';', substr($header, 0, $base64MarkerIndex))[0]);
    $encoded = substr($dataUrl, $commaIndex + 1);
    if ($contentType === '' || $encoded === '') {
        throw new RuntimeException('Invalid data URL.');
    }

    $buffer = base64_decode($encoded, true);
    if ($buffer === false) {
        throw new RuntimeException('Invalid base64 data URL.');
    }

    return [
        'contentType' => $contentType,
        'buffer' => $buffer,
    ];
}

function app_output_content_type(string $format): string
{
    if ($format === 'jpeg' || $format === 'jpg') {
        return 'image/jpeg';
    }
    if ($format === 'webp') {
        return 'image/webp';
    }
    return 'image/png';
}

function app_write_data_url_to_file(string $dataUrl, string $filePath): string
{
    $parsed = app_parse_data_url($dataUrl);
    if (file_put_contents($filePath, $parsed['buffer']) === false) {
        throw new RuntimeException('Failed to write file: ' . $filePath);
    }
    return $parsed['contentType'];
}

function app_download_or_copy_video($videoUrl, string $filePath): void
{
    $source = trim((string)$videoUrl);
    if ($source === '') {
        throw new RuntimeException('videoUrl is required.');
    }

    if (strpos($source, 'data:') === 0) {
        $contentType = app_write_data_url_to_file($source, $filePath);
        if (strpos($contentType, 'video/') !== 0) {
            throw new RuntimeException('Data URL is not a video.');
        }
        return;
    }

    if (preg_match('/^https?:\/\//i', $source)) {
        $response = app_http_request($source, 'GET', [], null, 120);
        if ($response['status'] < 200 || $response['status'] >= 300) {
            throw new RuntimeException('Failed to download continuation video: ' . $response['status']);
        }
        if (file_put_contents($filePath, $response['body']) === false) {
            throw new RuntimeException('Failed to write downloaded video: ' . $filePath);
        }
        return;
    }

    if (is_file($source) && is_readable($source)) {
        if (!copy($source, $filePath)) {
            throw new RuntimeException('Failed to copy video file: ' . $source);
        }
        return;
    }

    throw new RuntimeException('videoUrl must be an http(s) URL, data URL, or readable local file path.');
}

function app_file_to_data_url(string $filePath, string $contentType): string
{
    $buffer = file_get_contents($filePath);
    if ($buffer === false) {
        throw new RuntimeException('Failed to read file: ' . $filePath);
    }

    return 'data:' . $contentType . ';base64,' . base64_encode($buffer);
}

function app_run_ffmpeg(array $args, string $label, bool $allowFailure = false): array
{
    if (!function_exists('exec')) {
        $message = 'PHP exec() is disabled; ffmpeg cannot run.';
        if ($allowFailure) {
            return ['ok' => false, 'error' => $message];
        }
        throw new RuntimeException($message);
    }

    $command = 'ffmpeg';
    foreach ($args as $arg) {
        $command .= ' ' . escapeshellarg((string)$arg);
    }
    $command .= ' 2>&1';

    $output = [];
    $code = 0;
    exec($command, $output, $code);

    if ($code === 0) {
        return ['ok' => true];
    }

    $stderr = implode("\n", $output);
    $message = $label . ' failed with exit code ' . $code . ': ' . substr($stderr, -900);
    if ($allowFailure) {
        return ['ok' => false, 'error' => $message];
    }
    throw new RuntimeException($message);
}

function app_prepare_continuation_assets(array $input): array
{
    $targetClipIndex = max(2, (int)round((float)($input['targetClipIndex'] ?? 2)));
    $id = 'continuation-' . app_now_ms() . '-' . app_random_hex(3);
    $videoPath = CONTINUATION_DIR . DIRECTORY_SEPARATOR . $id . '.mp4';
    $lastFramePath = CONTINUATION_DIR . DIRECTORY_SEPARATOR . $id . '-last-frame.jpg';
    $audioPath = CONTINUATION_DIR . DIRECTORY_SEPARATOR . $id . '-audio.mp3';
    $warnings = [];

    app_download_or_copy_video($input['videoUrl'] ?? '', $videoPath);

    app_run_ffmpeg([
        '-y',
        '-sseof',
        '-0.25',
        '-i',
        $videoPath,
        '-frames:v',
        '1',
        '-q:v',
        '2',
        $lastFramePath,
    ], 'last frame extraction');

    $audioResult = app_run_ffmpeg([
        '-y',
        '-i',
        $videoPath,
        '-vn',
        '-acodec',
        'libmp3lame',
        '-b:a',
        '160k',
        $audioPath,
    ], 'audio extraction', true);

    if (!$audioResult['ok']) {
        $warnings[] = 'Audio extraction failed or source clip has no audio. Clip continuation can still use last frame only.';
    }

    return [
        'targetClipIndex' => $targetClipIndex,
        'videoPath' => $videoPath,
        'lastFrame' => [
            'dataUrl' => app_file_to_data_url($lastFramePath, 'image/jpeg'),
            'filePath' => $lastFramePath,
            'role' => 'reference_image',
            'purpose' => 'continuity_style_reference_only',
        ],
        'audio' => $audioResult['ok']
            ? [
                'dataUrl' => app_file_to_data_url($audioPath, 'audio/mpeg'),
                'filePath' => $audioPath,
                'role' => 'reference_audio',
                'purpose' => 'rhythm_and_energy_reference',
            ]
            : null,
        'warnings' => $warnings,
    ];
}

function app_concat_list_line(string $filePath): string
{
    $normalized = str_replace('\\', '/', $filePath);
    $normalized = str_replace("'", "'\\''", $normalized);
    return "file '{$normalized}'";
}

function app_merge_clips(array $input): array
{
    $clipUrls = [];
    foreach (($input['clipUrls'] ?? []) as $item) {
        $value = trim((string)$item);
        if ($value !== '') {
            $clipUrls[] = $value;
        }
    }

    if (count($clipUrls) < 2) {
        throw new RuntimeException('At least two clip URLs or local paths are required.');
    }

    $id = 'final-' . app_now_ms() . '-' . app_random_hex(3);
    $workDir = FINAL_DIR . DIRECTORY_SEPARATOR . $id;
    app_ensure_dir($workDir);

    $inputFiles = [];
    foreach ($clipUrls as $index => $clipUrl) {
        $targetPath = $workDir . DIRECTORY_SEPARATOR . 'clip-' . ($index + 1) . '.mp4';
        app_download_or_copy_video($clipUrl, $targetPath);
        $inputFiles[] = $targetPath;
    }

    $listPath = $workDir . DIRECTORY_SEPARATOR . 'concat-list.txt';
    $outputPath = FINAL_DIR . DIRECTORY_SEPARATOR . $id . '.mp4';
    file_put_contents($listPath, implode("\n", array_map('app_concat_list_line', $inputFiles)));

    $warnings = [];
    $copyResult = app_run_ffmpeg([
        '-y',
        '-f',
        'concat',
        '-safe',
        '0',
        '-i',
        $listPath,
        '-c',
        'copy',
        '-movflags',
        '+faststart',
        $outputPath,
    ], 'fast clip merge', true);

    $mergeMode = 'stream-copy';
    if (!$copyResult['ok']) {
        $warnings[] = 'Fast merge failed; re-encoded final video for compatibility.';
        $mergeMode = 're-encode';
        app_run_ffmpeg([
            '-y',
            '-f',
            'concat',
            '-safe',
            '0',
            '-i',
            $listPath,
            '-c:v',
            'libx264',
            '-preset',
            'medium',
            '-crf',
            '18',
            '-pix_fmt',
            'yuv420p',
            '-c:a',
            'aac',
            '-b:a',
            '160k',
            '-movflags',
            '+faststart',
            $outputPath,
        ], 'compatible clip merge');
    }

    $filename = basename($outputPath);
    return [
        'clipCount' => count($inputFiles),
        'mergeMode' => $mergeMode,
        'outputPath' => $outputPath,
        'outputUrl' => '/api/files/final/' . rawurlencode($filename),
        'warnings' => $warnings,
    ];
}

function app_send_final_file(string $filename): void
{
    $safeName = basename(rawurldecode($filename));
    $filePath = FINAL_DIR . DIRECTORY_SEPARATOR . $safeName;
    $realRoot = realpath(FINAL_DIR);
    $realFile = realpath($filePath);

    if ($realRoot === false || $realFile === false || !app_path_starts_with($realFile, $realRoot)) {
        app_send_json(404, ['error' => 'Final video file not found.']);
        return;
    }

    header('Content-Type: video/mp4');
    header('Content-Disposition: inline; filename="' . addslashes($safeName) . '"');
    header('Content-Length: ' . filesize($realFile));
    readfile($realFile);
}

