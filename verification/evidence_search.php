<?php
// 1. Read the API key from .env
function loadEnv($path) {
    $vars = [];
    if (!file_exists($path)) return $vars;
    foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        if (strpos($line, '=') === false || $line[0] === '#') continue;
        [$k, $v] = explode('=', $line, 2);
        $vars[trim($k)] = trim($v);
    }
    return $vars;
}

// 2. Search fact-checks for a claim
function findEvidence($claim) {
    $env = loadEnv(__DIR__ . '/.env');
    $key = $env['FACTCHECK_API_KEY'] ?? '';
    if ($key === '') {
        return ['ok' => false, 'error' => 'API key missing', 'results' => []];
    }

    $claim = trim($claim);
    if ($claim === '' || strlen($claim) > 500) {
        return ['ok' => false, 'error' => 'Invalid claim', 'results' => []];
    }

    $url = 'https://factchecktools.googleapis.com/v1alpha1/claims:search?' . http_build_query([
        'query'        => $claim,
        'languageCode' => 'en',
        'pageSize'     => 5,
        'key'          => $key,
    ]);

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 10,
    ]);
    $response = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($response === false || $code !== 200) {
        return ['ok' => false, 'error' => "Search service unavailable (HTTP $code)", 'results' => []];
    }

    $data = json_decode($response, true);
    $results = [];
    foreach (($data['claims'] ?? []) as $c) {
        foreach (($c['claimReview'] ?? []) as $r) {
            $results[] = [
                'claim_text' => $c['text'] ?? '',
                'publisher'  => $r['publisher']['name'] ?? 'Unknown',
                'title'      => $r['title'] ?? '',
                'url'        => $r['url'] ?? '',
                'rating'     => $r['textualRating'] ?? '',
                'date'       => $r['reviewDate'] ?? '',
            ];
        }
    }

    // Empty results is NORMAL. It means "could not verify", not "false".
    return ['ok' => true, 'error' => null, 'results' => $results];
}

// Temporary test (delete later)
echo '<pre>';
print_r(findEvidence("The moon landing was faked"));
print_r(findEvidence("Some made up claim zzzqqq 12345"));
echo '</pre>';