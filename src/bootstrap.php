<?php

require_once __DIR__ . '/helpers.php';

define('APP_ROOT', dirname(__DIR__));
define('PUBLIC_DIR', APP_ROOT . DIRECTORY_SEPARATOR . 'public');
define('DATA_DIR', APP_ROOT . DIRECTORY_SEPARATOR . 'data');
define('JOBS_DIR', DATA_DIR . DIRECTORY_SEPARATOR . 'jobs');
define('SHEETS_DIR', DATA_DIR . DIRECTORY_SEPARATOR . 'product-sheets');
define('CONTINUATION_DIR', DATA_DIR . DIRECTORY_SEPARATOR . 'continuation');
define('FINAL_DIR', DATA_DIR . DIRECTORY_SEPARATOR . 'final-videos');

app_load_env(APP_ROOT . DIRECTORY_SEPARATOR . '.env');

define('ARK_BASE_URL', app_env('ARK_BASE_URL', 'https://ark.ap-southeast.bytepluses.com/api/v3'));
define('ARK_MODEL', app_env('ARK_MODEL', 'dreamina-seedance-2-0-260128'));
define('ARK_API_KEY', app_env('ARK_API_KEY', ''));
define('OPENAI_API_KEY', app_env('OPENAI_API_KEY', ''));
define('OPENAI_IMAGE_MODEL', app_env('OPENAI_IMAGE_MODEL', 'gpt-image-2'));
define('OPENAI_IMAGE_QUALITY', app_env('OPENAI_IMAGE_QUALITY', 'medium'));
define('OPENAI_IMAGE_OUTPUT_FORMAT', app_env('OPENAI_IMAGE_OUTPUT_FORMAT', 'png'));
define('OPENAI_IMAGE_REQUEST_TIMEOUT_MS', (int)app_env('OPENAI_IMAGE_REQUEST_TIMEOUT_MS', 180000));
define('MAX_BODY_BYTES', (int)app_env('MAX_BODY_MB', 80) * 1024 * 1024);
define('MAX_CLIP_SECONDS', 15);

app_ensure_dir(JOBS_DIR);
app_ensure_dir(SHEETS_DIR);
app_ensure_dir(CONTINUATION_DIR);
app_ensure_dir(FINAL_DIR);

require_once __DIR__ . '/http.php';
require_once __DIR__ . '/workflow.php';
require_once __DIR__ . '/media.php';
require_once __DIR__ . '/ark.php';
require_once __DIR__ . '/openai-image.php';
require_once __DIR__ . '/router.php';

