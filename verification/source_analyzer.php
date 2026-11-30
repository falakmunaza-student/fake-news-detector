<?php
function analyzeSource($url) {
    $parts = parse_url($url);
    return [
        'domain' => $parts['host'] ?? 'unknown',
        'https'  => ($parts['scheme'] ?? '') === 'https'
    ];
}

print_r(analyzeSource("https://www.bbc.com/news"));