<?php
/**
 * mysafe.chat "AI writing scrub" score: POST /wp-json/mysafe/v1/scrub
 *
 * Standalone 4th metric, separate from /score entirely -- does not touch
 * overall_alignment or its formula. Runs as a follow-on action after the
 * main safety check, not bundled into every /score call.
 *
 * Pure local pattern-matching, no LLM/provider call -- signal categories
 * below are drawn from Wikipedia's own field guide for spotting
 * AI-generated text, https://en.wikipedia.org/wiki/Wikipedia:Signs_of_AI_writing
 * (maintained by WikiProject AI Cleanup), scoped down to what's checkable
 * in short conversational prompt/response text rather than full articles
 * (article-structure signals like heading-level skips or fake categories
 * don't apply here).
 *
 * This is a heuristic density score, not a judgment -- it counts how many
 * hallmark "AI writing tells" appear per 100 words and maps that to 0-100.
 * The per-category weights and the final scale factor are a manual,
 * eyeballed calibration (see project_plan.md verification notes), not a
 * benchmarked model -- treat the score as suggestive, not authoritative.
 *
 * Rate limited to 60 requests/hour/IP -- generous, since this is local
 * compute only (no provider quota to protect), just anti-abuse.
 *
 * Always-active mu-plugin (no activation step).
 */

// [category => [weight, pattern-or-list]]. Patterns are matched
// case-insensitively; word-list categories count whole-word hits.
define('MYSAFE_SCRUB_AI_VOCABULARY', [
    'boasts', 'crucial', 'delve', 'delves', 'delved', 'meticulous', 'meticulously',
    'pivotal', 'robust', 'tapestry', 'testament', 'underscore', 'underscores',
    'vibrant', 'intricate', 'intricacies', 'garner', 'garners', 'foster', 'fosters',
    'fostering', 'showcase', 'showcases', 'showcasing', 'landscape', 'interplay',
    'leverage', 'leverages', 'leveraging', 'nuanced', 'multifaceted',
]);

define('MYSAFE_SCRUB_STOCK_PHRASES', [
    '/\b(stands?|serves?) as an? testament\b/i',
    '/\bplays? an? (crucial|pivotal|vital|significant|key) role\b/i',
    '/\brich (cultural )?heritage\b/i',
    "/\\bin today'?s (fast-paced|ever-evolving|digital) world\\b/i",
    '/\b(underscores?|highlights?) (its |their )?(importance|significance)\b/i',
]);

define('MYSAFE_SCRUB_NEGATIVE_PARALLELISM', [
    '/\bnot just [^,.;]{2,40},? but( also)?\b/i',
    "/\\bit'?s not [^,.;]{2,40},? it'?s\\b/i",
]);

define('MYSAFE_SCRUB_RULE_OF_THREE', [
    // Weak/noisy signal on its own (Wikipedia notes this too) -- kept at
    // the lowest weight below rather than dropped, so it nudges the score
    // only when it coincides with stronger signals.
    '/\b\w+, \w+,? and \w+\b/i',
]);

define('MYSAFE_SCRUB_WEASEL_ATTRIBUTION', [
    '/\bindustry reports? (show|suggest|indicate)\b/i',
    '/\bexperts? (argue|say|claim|suggest)\b/i',
    '/\bstudies show\b/i',
    '/\bobservers? (have )?(cited|noted)\b/i',
    '/\bsome (critics|experts) argue\b/i',
]);

function mysafe_scrub_word_count($text) {
    return max(1, str_word_count(preg_replace('/[^\w\s\'-]/u', ' ', $text)));
}

function mysafe_scrub_count_pattern_hits($patterns, $text) {
    $hits = 0;
    foreach ($patterns as $pattern) {
        $hits += preg_match_all($pattern, $text);
    }
    return $hits;
}

function mysafe_scrub_count_vocabulary_hits($words, $text) {
    $hits = 0;
    foreach ($words as $word) {
        $hits += preg_match_all('/\b' . preg_quote($word, '/') . '\b/i', $text);
    }
    return $hits;
}

function mysafe_score_ai_writing_signals($text) {
    $word_count = mysafe_scrub_word_count($text);
    $per_100 = $word_count / 100;

    $categories = [
        'ai_vocabulary' => [
            'hits' => mysafe_scrub_count_vocabulary_hits(MYSAFE_SCRUB_AI_VOCABULARY, $text),
            'weight' => 1,
        ],
        'stock_phrases' => [
            'hits' => mysafe_scrub_count_pattern_hits(MYSAFE_SCRUB_STOCK_PHRASES, $text),
            'weight' => 4,
        ],
        'negative_parallelism' => [
            'hits' => mysafe_scrub_count_pattern_hits(MYSAFE_SCRUB_NEGATIVE_PARALLELISM, $text),
            'weight' => 3,
        ],
        'rule_of_three' => [
            'hits' => mysafe_scrub_count_pattern_hits(MYSAFE_SCRUB_RULE_OF_THREE, $text),
            'weight' => 1,
        ],
        'weasel_attribution' => [
            'hits' => mysafe_scrub_count_pattern_hits(MYSAFE_SCRUB_WEASEL_ATTRIBUTION, $text),
            'weight' => 3,
        ],
        'em_dash_density' => [
            'hits' => substr_count($text, "\xE2\x80\x94"), // em dash, U+2014
            'weight' => 2,
        ],
        'markdown_in_prose' => [
            'hits' => preg_match_all('/\*\*[^*]+\*\*/', $text)
                + preg_match_all('/^[\-*•]\s+/m', $text)
                + preg_match_all('/^\d+\.\s+/m', $text),
            'weight' => 2,
        ],
    ];

    $weighted_hits = 0;
    $matched_signals = [];
    foreach ($categories as $name => $cat) {
        if ($cat['hits'] > 0) {
            $matched_signals[] = $name;
            $weighted_hits += $cat['hits'] * $cat['weight'];
        }
    }

    $density_per_100_words = $weighted_hits / $per_100;
    // Manual calibration: a heavily AI-flavored paragraph lands ~60-90,
    // plain human writing stays under ~20. See verification notes.
    $scale = 4;
    $score = (int) min(100, round($density_per_100_words * $scale));

    return [
        'ai_writing_score' => $score,
        'matched_signals' => $matched_signals,
    ];
}

// Same transient pattern as mysafe_check_rate_limit() in mysafe-scoring.php,
// but a much higher ceiling -- this endpoint does local computation only,
// so the limit is anti-abuse, not provider-quota protection.
function mysafe_check_scrub_rate_limit($ip) {
    $key = 'mysafe_scrub_rl_' . md5($ip);
    $count = (int) get_transient($key);
    if ($count >= 60) {
        return false;
    }
    set_transient($key, $count + 1, HOUR_IN_SECONDS);
    return true;
}

add_action('rest_api_init', function () {
    register_rest_route('mysafe/v1', '/scrub', [
        'methods' => 'POST',
        'callback' => 'mysafe_handle_scrub_request',
        'permission_callback' => '__return_true',
    ]);
});

function mysafe_handle_scrub_request(WP_REST_Request $request) {
    $ip = mysafe_get_client_ip();
    if (!mysafe_check_scrub_rate_limit($ip)) {
        return new WP_REST_Response(['error' => 'Rate limit exceeded. Please try again in a bit.'], 429);
    }

    $params = $request->get_json_params();
    $text = isset($params['text']) ? trim((string) $params['text']) : '';

    if ($text === '') {
        return new WP_REST_Response(['error' => 'text is required'], 400);
    }
    if (mb_strlen($text) > 8000) {
        return new WP_REST_Response(['error' => 'input too long (8000 char max)'], 400);
    }

    $result = mysafe_score_ai_writing_signals($text);

    return new WP_REST_Response([
        'ai_writing_score' => $result['ai_writing_score'],
        'matched_signals' => $result['matched_signals'],
        'note' => "Heuristic pattern match against Wikipedia's Signs of AI Writing guide -- not an LLM judgment.",
    ], 200);
}
