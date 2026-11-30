<?php
// 1. Check the URL is safe and valid
function validateUrl($url) {
    $url = trim($url);
    if ($url === '' || strlen($url) > 2000) return false;
    if (!filter_var($url, FILTER_VALIDATE_URL)) return false;

    $scheme = strtolower(parse_url($url, PHP_URL_SCHEME));
    if (!in_array($scheme, ['http', 'https'])) return false;

    // Block localhost and private network addresses
    $host = parse_url($url, PHP_URL_HOST);
    $ip = gethostbyname($host);
    if (!filter_var($ip, FILTER_VALIDATE_IP,
        FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) return false;

    return true;
}

// 2. Download the page
function fetchPage($url) {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 10,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS      => 3,
        CURLOPT_USERAGENT      => 'Mozilla/5.0 (FakeNewsProject)',
    ]);
    $html = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ($html !== false && $code === 200) ? $html : false;
}

// 3. Read title, author, date from the page
function extractMetadata($html) {
    libxml_use_internal_errors(true);
    $doc = new DOMDocument();
    $doc->loadHTML($html);

    $title = null;
    $t = $doc->getElementsByTagName('title');
    if ($t->length) $title = trim($t->item(0)->textContent);

    $meta = [];
    foreach ($doc->getElementsByTagName('meta') as $m) {
        $key = strtolower($m->getAttribute('property') ?: $m->getAttribute('name'));
        if ($key) $meta[$key] = $m->getAttribute('content');
    }

    return [
        'title'     => $meta['og:title'] ?? $title,
        'author'    => $meta['author'] ?? $meta['article:author'] ?? null,
        'published' => $meta['article:published_time'] ?? $meta['date'] ?? null,
    ];
}

// 4. Main function
function analyzeSource($url) {
    if (!validateUrl($url)) {
        return ['valid' => false, 'message' => 'Not a valid or allowed link'];
    }

    $parts = parse_url($url);
    $result = [
        'valid'     => true,
        'domain'    => $parts['host'],
        'https'     => strtolower($parts['scheme']) === 'https',
        'title'     => null,
        'author'    => null,
        'published' => null,
        'notes'     => [],
    ];

    $html = fetchPage($url);
    if ($html === false) {
        $result['notes'][] = 'Could not fetch the page. Limited source information.';
        return $result;
    }

    $result = array_merge($result, extractMetadata($html));
    if (!$result['author'])    $result['notes'][] = 'Author information not found';
    if (!$result['published']) $result['notes'][] = 'Publication date not found';

    return $result;
}

// Temporary test (delete later)
echo '<pre>';
print_r(analyzeSource("https://www.bbc.com/news"));
print_r(analyzeSource("hello"));
print_r(analyzeSource("http://localhost/phpmyadmin"));
echo '</pre>';