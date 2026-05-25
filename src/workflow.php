<?php

function app_clip_durations($totalDuration): array
{
    $total = (int)round(app_bounded_number($totalDuration, 10, 1, 60));
    if ($total <= MAX_CLIP_SECONDS) {
        return [$total];
    }

    $count = (int)ceil($total / MAX_CLIP_SECONDS);
    $base = (int)floor($total / $count);
    $remainder = $total % $count;
    $durations = [];

    for ($index = 0; $index < $count; $index++) {
        $value = $base + ($remainder > 0 ? 1 : 0);
        $remainder--;
        $durations[] = $value;
    }

    return $durations;
}

function app_seconds(float $value): string
{
    $rounded = round($value * 10) / 10;
    if (floor($rounded) == $rounded) {
        return (string)(int)$rounded . 's';
    }
    return number_format($rounded, 1, '.', '') . 's';
}

function app_range(float $duration, float $startPercent, float $endPercent): string
{
    return app_seconds($duration * $startPercent) . '-' . app_seconds($duration * $endPercent);
}

function app_aspect_label($ratioMode, $ratio): string
{
    return $ratioMode === 'smart' ? 'smart aspect ratio' : (($ratio ?: '9:16') . ' aspect ratio');
}

function app_openai_size_for_ratio($ratioMode, $ratio): string
{
    if ($ratioMode === 'smart') {
        return 'auto';
    }
    if ($ratio === '9:16' || $ratio === '3:4') {
        return '1024x1536';
    }
    if ($ratio === '16:9' || $ratio === '21:9' || $ratio === '4:3') {
        return '1536x1024';
    }
    return '1024x1024';
}

function app_build_product_sheet_prompt(array $input): string
{
    $brief = app_clean_brief($input['brief'] ?? '') ?: 'cinematic premium product video';
    $ratioText = app_aspect_label($input['ratioMode'] ?? null, $input['ratio'] ?? null);

    return implode("\n", [
        'Using the provided product photos as the only source of truth, create one clean product reference sheet for AI video generation.',
        '',
        "User intent: {$brief}.",
        "Canvas: {$ratioText}. Use a clean studio layout that is easy for video AI to read.",
        '',
        'Show the same single product identity across multiple consistent views: large front hero view, slight 3/4 angle view, side view, back view if visible from references, top or cap detail, material or texture macro, logo or main graphic placement detail, reflection/detail close-up.',
        '',
        'Keep identity locked: same shape, same proportions, same colors, same logo placement, same packaging structure, same surface finish, same accessory parts, same visible marks from the references. Do not invent new claims or readable micro text.',
        '',
        'Style: polished commercial product reference sheet, crisp photorealistic details, premium studio lighting, clean background, realistic reflections, organized composition, high-resolution.',
        '',
        'Avoid: humans, hands, faces, extra products, duplicated product identities, wrong colors, wrong cap or packaging shape, changed tag or logo placement, random text, watermark, messy labels, cartoon look, cheap CGI look.',
    ]);
}

function app_build_clip_prompt(array $input, int $clipIndex, int $clipCount, int $duration): string
{
    $brief = app_clean_brief($input['brief'] ?? '') ?: 'cinematic premium product video';
    $ratioText = app_aspect_label($input['ratioMode'] ?? null, $input['ratio'] ?? null);
    $isFirst = $clipIndex === 1;
    $isFinal = $clipIndex === $clipCount;
    $isSingle = $clipCount === 1;

    if ($isSingle) {
        $continuity = 'This is a complete single-clip product video with a clear final hero reveal.';
    } elseif ($isFirst) {
        $continuity = 'This is clip 1 of a longer video. Do not make it feel finished. End with ongoing motion so the next clip can continue naturally.';
    } elseif ($isFinal) {
        $continuity = "This is clip {$clipIndex} of {$clipCount}, the final continuation clip. Continue the same product identity and visual world, then end with a polished hero reveal.";
    } else {
        $continuity = "This is clip {$clipIndex} of {$clipCount}, a middle continuation clip. Keep it moving and do not create an ending.";
    }

    $endingScene = $isFinal
        ? 'Final hero reveal. The product is centered and clearly readable on a glossy clean studio surface. The camera slowly settles into a stable premium hero frame with tasteful empty space for future text overlay.'
        : 'Continuation bridge. Keep the product moving through the same studio world with a slow glide or orbit. Do not show a final packshot, CTA, freeze frame, or ending pose. End mid-motion with consistent lighting and background.';

    return implode("\n", [
        "Create a {$duration}-second cinematic product video using the provided product reference sheet as the main visual reference.",
        '',
        "User brief: {$brief}.",
        "Format: {$ratioText}.",
        $continuity,
        '',
        'Use the product sheet only as reference for product identity. Do not show the product sheet layout itself. Show only one single hero product at a time. The product must remain visually consistent throughout the clip: same shape, same proportions, same colors, same surface finish, same logo/main graphic placement, same packaging structure, and same overall commercial product look.',
        $clipIndex > 1
            ? 'If an additional continuation image reference is provided from the previous clip, use it only for background, lighting, color palette, camera direction, and atmosphere continuity. Do not treat it as the first frame, do not freeze on it, and do not duplicate the exact previous shot. If an audio reference is provided, use it only as rhythm, pacing, and energy guidance; avoid replaying the exact same ending.'
            : '',
        '',
        app_range($duration, 0, 0.25) . ':',
        $isFirst
            ? "Opening reveal. Start with an elegant studio atmosphere that matches the user's mood. Reveal the product with a smooth cinematic push-in, controlled light streaks, soft reflections, and clean background depth."
            : 'Continuation opening. Begin directly inside the same visual world as the previous clip, with the product already present. Continue camera motion naturally, avoiding any hard reset or repeated intro feeling.',
        '',
        app_range($duration, 0.25, 0.5) . ':',
        'Macro identity detail. Glide across the main graphic area, material texture, cap/edge/detail, water droplets or packaging finish if present. Keep the product sharp and realistic. Do not emphasize or invent small printed words.',
        '',
        app_range($duration, 0.5, 0.75) . ':',
        'Dynamic product scene. Show a controlled 3/4 angle, slow lateral slide, or small 10-degree orbit. Use polished commercial lighting, smooth movement, realistic reflections, and a premium but natural studio look.',
        '',
        app_range($duration, 0.75, 1) . ':',
        $endingScene,
        '',
        'Visual style: cinematic product commercial, premium studio lighting, clean reflections, smooth camera movement, shallow depth of field, crisp product detail, photorealistic 4K look, polished color grading that follows the user brief.',
        '',
        'Strict constraints: one product only, no people, no hands, no body parts, no face, no model, no duplicate product, no extra product variants, no grid layout, no newly generated readable text, no random labels, no watermark, no interface elements, no distorted product shape, no aggressive camera spin, no full 360 rotation, no cartoon look, no cheap plastic CGI look.',
    ]);
}

function app_build_workflow_plan(array $input): array
{
    $durations = app_clip_durations($input['totalDuration'] ?? ($input['duration'] ?? 10));
    $productSheetPrompt = app_build_product_sheet_prompt($input);
    $clips = [];

    foreach ($durations as $index => $duration) {
        $clipIndex = $index + 1;
        $clips[] = [
            'index' => $clipIndex,
            'duration' => $duration,
            'isFinal' => $index === count($durations) - 1,
            'prompt' => app_build_clip_prompt($input, $clipIndex, count($durations), $duration),
        ];
    }

    return [
        'totalDuration' => array_sum($durations),
        'clipCount' => count($clips),
        'maxClipSeconds' => MAX_CLIP_SECONDS,
        'productSheetPrompt' => $productSheetPrompt,
        'clips' => $clips,
        'notes' => [
            'Product sheet is the main identity lock for Seedance.',
            'For durations above 15 seconds, submit one Seedance task per clip, then merge clips later.',
            'For consistent music, generate or edit the final soundtrack after clips are assembled.',
        ],
    ];
}

