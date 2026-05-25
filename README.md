# Seedance BytePlus PHP App

PHP port of the local cinematic product video workflow app.

The server/runtime is PHP:

- no Node.js server
- no npm build step
- no Composer dependency required
- PHP routes mirror the previous `/api/*` endpoints
- browser UI is served from `public/index.php`

## Structure

```text
seedance-byteplus-php/
  public/
    index.php        # front controller
    app.js           # browser-side UI logic
    styles.css       # UI styles
    .htaccess        # Apache rewrite
  src/
    bootstrap.php    # env/config/directories
    router.php       # API route dispatch
    workflow.php     # prompt and clip plan logic
    ark.php          # BytePlus ModelArk submit/poll
    openai-image.php # OpenAI product sheet generation
    media.php        # data URLs, ffmpeg, merge, final file serving
    http.php         # cURL/stream HTTP helpers
    helpers.php      # shared utilities
  templates/
    index.php        # HTML template
  data/
    jobs/
    product-sheets/
    continuation/
    final-videos/
```

## Setup

Copy the example env file:

```powershell
Copy-Item .env.example .env
```

Set your keys:

```text
ARK_API_KEY=...
ARK_BASE_URL=https://ark.ap-southeast.bytepluses.com/api/v3
ARK_MODEL=dreamina-seedance-2-0-260128

OPENAI_API_KEY=...
OPENAI_IMAGE_MODEL=gpt-image-2
OPENAI_IMAGE_QUALITY=medium
OPENAI_IMAGE_OUTPUT_FORMAT=png
```

`ffmpeg` must be installed and available in `PATH` for continuation assets and final merge.

## Run Locally

From this folder:

```powershell
php -S localhost:4321 -t public public/index.php
```

Open:

```text
http://localhost:4321
```

## API Routes

```text
GET  /api/config
POST /api/workflow/plan
POST /api/product-sheet
POST /api/continuation-assets
POST /api/merge-clips
POST /api/tasks
POST /api/payload-preview
GET  /api/tasks/:taskId
GET  /api/files/final/:filename
```

## Deployment Notes

Point the web server document root to `public/`.

For Apache, `public/.htaccess` rewrites non-file requests to `index.php`.

For Nginx, route missing files to `/index.php` and pass PHP requests to PHP-FPM.

Do not commit `.env` or generated files in `data/`.

