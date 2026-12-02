<?php
function requestDevApi(string $url): array
{
    if (!function_exists('curl_init')) return [0, null];

    $request = curl_init($url);
    curl_setopt_array($request, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 2,
        CURLOPT_TIMEOUT => 4,
        CURLOPT_HTTPHEADER => ['Accept: application/vnd.forem.api-v1+json'],
        CURLOPT_USERAGENT => 'CWT Insights/1.0',
    ]);
    $response = curl_exec($request);
    $status = curl_getinfo($request, CURLINFO_RESPONSE_CODE);
    return [$status, is_string($response) ? json_decode($response, true) : null];
}

function devCoverImage(array $article): string
{
    $url = $article['cover_image'] ?? '';
    if (!is_string($url) || !filter_var($url, FILTER_VALIDATE_URL)) return '';

    $parts = parse_url($url);
    return ($parts['scheme'] ?? '') === 'https' && !isset($parts['user']) ? $url : '';
}
