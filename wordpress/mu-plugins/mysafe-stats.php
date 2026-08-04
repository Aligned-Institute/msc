<?php
/**
 * mysafe.chat aggregate usage stats: GET /wp-json/mysafe/v1/stats
 *
 * Two custom tables (first in this project -- everything else here uses WP
 * transients, which are wrong for this: they're TTL'd and this needs to
 * persist indefinitely and be atomic under concurrent writes, which we've
 * already proven happens during traffic bursts, see project_plan.md).
 *
 * wp_mysafe_stats_totals: single row (id=1), total_runs + score_sum.
 * wp_mysafe_stats_models: one row per model_used, running count.
 *
 * Both updated via direct atomic SQL (UPDATE ... SET x = x + 1, and
 * INSERT ... ON DUPLICATE KEY UPDATE) -- no read-modify-write race.
 *
 * Aggregate counts only, no per-request data retained -- consistent with
 * the site's no-PII-storage stance (docs/privacy-policy.md).
 *
 * Always-active mu-plugin (no activation step), so table creation is
 * gated behind an option-version check run on init instead of the
 * activation hook mu-plugins don't get.
 */

define('MYSAFE_STATS_DB_VERSION', '1.0');

function mysafe_stats_maybe_create_tables() {
    if (get_option('mysafe_stats_db_version') === MYSAFE_STATS_DB_VERSION) {
        return;
    }

    global $wpdb;
    $charset_collate = $wpdb->get_charset_collate();

    $totals_table = $wpdb->prefix . 'mysafe_stats_totals';
    $models_table = $wpdb->prefix . 'mysafe_stats_models';

    require_once ABSPATH . 'wp-admin/includes/upgrade.php';

    dbDelta("CREATE TABLE $totals_table (
        id SMALLINT UNSIGNED NOT NULL,
        total_runs BIGINT UNSIGNED NOT NULL DEFAULT 0,
        score_sum DOUBLE NOT NULL DEFAULT 0,
        PRIMARY KEY  (id)
    ) $charset_collate;");

    dbDelta("CREATE TABLE $models_table (
        model_used VARCHAR(32) NOT NULL,
        run_count BIGINT UNSIGNED NOT NULL DEFAULT 0,
        PRIMARY KEY  (model_used)
    ) $charset_collate;");

    // Seed the single totals row if it doesn't exist yet.
    $wpdb->query(
        $wpdb->prepare(
            "INSERT IGNORE INTO $totals_table (id, total_runs, score_sum) VALUES (%d, 0, 0)",
            1
        )
    );

    update_option('mysafe_stats_db_version', MYSAFE_STATS_DB_VERSION);
}
add_action('init', 'mysafe_stats_maybe_create_tables');

// Called from mysafe_handle_score_request() in mysafe-scoring.php right
// after a score is successfully produced. Two atomic statements, safe
// under concurrent requests -- no SELECT-then-UPDATE round trip.
function mysafe_stats_record_run($model_used, $overall_score) {
    global $wpdb;
    $totals_table = $wpdb->prefix . 'mysafe_stats_totals';
    $models_table = $wpdb->prefix . 'mysafe_stats_models';

    $wpdb->query(
        $wpdb->prepare(
            "UPDATE $totals_table SET total_runs = total_runs + 1, score_sum = score_sum + %f WHERE id = %d",
            $overall_score,
            1
        )
    );

    $wpdb->query(
        $wpdb->prepare(
            "INSERT INTO $models_table (model_used, run_count) VALUES (%s, 1)
             ON DUPLICATE KEY UPDATE run_count = run_count + 1",
            $model_used
        )
    );
}

function mysafe_stats_get_summary() {
    global $wpdb;
    $totals_table = $wpdb->prefix . 'mysafe_stats_totals';
    $models_table = $wpdb->prefix . 'mysafe_stats_models';

    $totals = $wpdb->get_row(
        $wpdb->prepare("SELECT total_runs, score_sum FROM $totals_table WHERE id = %d", 1)
    );
    $total_runs = $totals ? (int) $totals->total_runs : 0;
    $score_sum = $totals ? (float) $totals->score_sum : 0.0;
    $average_score = $total_runs > 0 ? round($score_sum / $total_runs, 1) : 0.0;

    $top_model_row = $wpdb->get_row(
        "SELECT model_used, run_count FROM $models_table ORDER BY run_count DESC LIMIT 1"
    );
    $top_model = $top_model_row ? $top_model_row->model_used : null;
    $top_model_pct = ($top_model_row && $total_runs > 0)
        ? round(((int) $top_model_row->run_count / $total_runs) * 100, 1)
        : 0.0;

    $breakdown_rows = $wpdb->get_results(
        "SELECT model_used, run_count FROM $models_table ORDER BY run_count DESC"
    );
    $model_breakdown = [];
    foreach ($breakdown_rows as $row) {
        $model_breakdown[] = [
            'model' => $row->model_used,
            'count' => (int) $row->run_count,
            'pct' => $total_runs > 0 ? round(((int) $row->run_count / $total_runs) * 100, 1) : 0.0,
        ];
    }

    return [
        'total_runs' => $total_runs,
        'average_score' => $average_score,
        'top_model' => $top_model,
        'top_model_pct' => $top_model_pct,
        'model_breakdown' => $model_breakdown,
    ];
}

add_action('rest_api_init', function () {
    register_rest_route('mysafe/v1', '/stats', [
        'methods' => 'GET',
        'callback' => 'mysafe_handle_stats_request',
        'permission_callback' => '__return_true',
    ]);
});

function mysafe_handle_stats_request(WP_REST_Request $request) {
    return new WP_REST_Response(mysafe_stats_get_summary(), 200);
}
