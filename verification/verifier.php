<?php
require_once __DIR__ . '/evidence_search.php';

// Break text into simple lowercase words (ignores short words)
function keyWords($text) {
    preg_match_all('/[a-z0-9]+/', strtolower($text), $m);
    $words = [];
    foreach ($m[0] as $w) {
        if (strlen($w) > 3) $words[] = rtrim($w, 's'); // landings -> landing
    }
    return array_unique($words);
}

// Is this fact-check actually about the user's claim?
function isRelevant($claim, $resultClaim) {
    $a = keyWords($claim);
    $b = keyWords($resultClaim);
    if (count($a) === 0) return false;
    return count(array_intersect($a, $b)) / count($a) >= 0.3;
}

// Turn a fact-checker's rating text into one of 4 labels
function classifyRating($rating) {
    $r = strtolower($rating);

    $mixed     = ['partly', 'partially', 'mixture', 'half', 'unproven',
                  'needs context', 'missing context', 'mostly true', 'misattributed'];
    $conflicts = ['false', 'fake', 'incorrect', 'misleading', 'not true',
                  'no evidence', 'hoax', 'fabricated', 'pants on fire',
                  'out of context', 'untrue', 'debunked'];
    $supports  = ['true', 'correct', 'accurate', 'verified', 'legit'];

    foreach ($mixed as $k)     if (strpos($r, $k) !== false) return 'mixed';
    foreach ($conflicts as $k) if (strpos($r, $k) !== false) return 'conflicts';
    foreach ($supports as $k)  if (preg_match('/\b' . $k . '\b/', $r)) return 'supports';
    return 'unclear';
}

function verifyClaim($claim) {
    $search = findEvidence($claim);

    if (!$search['ok']) {
        return [
            'claim'      => $claim,
            'status'     => 'service_error',
            'assessment' => 'Verification service is unavailable right now.',
            'evidence'   => [],
        ];
    }

    // Keep only relevant fact-checks and label each one
    $evidence = [];
    $count = ['supports' => 0, 'conflicts' => 0, 'mixed' => 0, 'unclear' => 0];
    foreach ($search['results'] as $r) {
        if (!isRelevant($claim, $r['claim_text'])) continue;
        $r['label'] = classifyRating($r['rating']);
        $count[$r['label']]++;
        $evidence[] = $r;
    }

    if (count($evidence) === 0) {
        $status = 'could_not_verify';
        $text = 'Could not verify. No relevant fact-checks were found. This does not mean the claim is false.';
    } else {
        $decided = $count['supports'] + $count['conflicts'];
        if ($decided >= 2 && $count['conflicts'] >= (2 / 3) * $decided) {
            $status = 'evidence_conflicts';
            $text = 'Evidence conflicts with the claim.';
        } elseif ($decided >= 2 && $count['supports'] >= (2 / 3) * $decided) {
            $status = 'evidence_supports';
            $text = 'Evidence supports the claim.';
        } else {
            $status = 'limited_evidence';
            $text = 'Limited evidence found. Results are few, mixed, or unclear.';
        }
    }

    return [
        'claim'      => $claim,
        'status'     => $status,
        'assessment' => $text,
        'counts'     => $count,
        'evidence'   => $evidence,
    ];
}

// Temporary test (delete later)
echo '<pre>';
foreach (["The moon landing was faked", "Some made up claim zzzqqq 12345"] as $c) {
    $v = verifyClaim($c);
    echo "CLAIM: {$v['claim']}\n";
    echo "STATUS: {$v['status']}\n";
    echo "ASSESSMENT: {$v['assessment']}\n";
    foreach ($v['evidence'] as $e) {
        echo " - [{$e['label']}] {$e['publisher']}: {$e['url']}\n";
    }
    echo "\n";
}
echo '</pre>';