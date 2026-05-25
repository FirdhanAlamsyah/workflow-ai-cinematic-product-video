<?php

function app_dispatch_request(): void
{
    $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
    $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';

    if (strpos($path, '/api/') === 0) {
        app_dispatch_api($method, $path);
        return;
    }

    require APP_ROOT . DIRECTORY_SEPARATOR . 'templates' . DIRECTORY_SEPARATOR . 'index.php';
}

function app_dispatch_api(string $method, string $path): void
{
    if ($method === 'GET' && $path === '/api/config') {
        app_send_json(200, [
            'baseUrl' => ARK_BASE_URL,
            'model' => ARK_MODEL,
            'hasApiKey' => ARK_API_KEY !== '',
            'hasOpenAIKey' => OPENAI_API_KEY !== '',
            'openAIImageModel' => OPENAI_IMAGE_MODEL,
            'maxClipSeconds' => MAX_CLIP_SECONDS,
        ]);
        return;
    }

    if ($method === 'POST' && $path === '/api/workflow/plan') {
        app_api_json(function () {
            return app_build_workflow_plan(app_read_json_body());
        });
        return;
    }

    if ($method === 'POST' && $path === '/api/product-sheet') {
        app_api_json(function () {
            return app_generate_product_sheet(app_read_json_body());
        });
        return;
    }

    if ($method === 'POST' && $path === '/api/continuation-assets') {
        app_api_json(function () {
            return app_prepare_continuation_assets(app_read_json_body());
        });
        return;
    }

    if ($method === 'POST' && $path === '/api/merge-clips') {
        app_api_json(function () {
            return app_merge_clips(app_read_json_body());
        });
        return;
    }

    if ($method === 'POST' && $path === '/api/tasks') {
        app_api_json(function () {
            $jobs = app_submit_many_tasks(app_read_json_body());
            $taskIds = [];
            foreach ($jobs as $job) {
                if (!empty($job['taskId'])) {
                    $taskIds[] = $job['taskId'];
                }
            }

            return [
                'count' => count($jobs),
                'jobs' => $jobs,
                'taskId' => $jobs[0]['taskId'] ?? null,
                'taskIds' => $taskIds,
            ];
        });
        return;
    }

    if ($method === 'POST' && $path === '/api/payload-preview') {
        app_api_json(function () {
            return app_redact_data_urls(app_build_ark_payload(app_read_json_body()));
        });
        return;
    }

    if ($method === 'GET' && preg_match('#^/api/tasks/([^/]+)$#', $path, $matches)) {
        app_api_json(function () use ($matches) {
            return app_poll_task(rawurldecode($matches[1]));
        });
        return;
    }

    if ($method === 'GET' && preg_match('#^/api/files/final/([^/]+)$#', $path, $matches)) {
        try {
            app_send_final_file($matches[1]);
        } catch (Throwable $error) {
            app_send_json(400, ['error' => $error->getMessage()]);
        }
        return;
    }

    app_send_json(404, ['error' => 'API route not found.']);
}

function app_api_json(callable $callback): void
{
    try {
        $result = $callback();
        app_send_json(200, is_array($result) ? $result : ['result' => $result]);
    } catch (Throwable $error) {
        app_send_json(400, ['error' => $error->getMessage()]);
    }
}

