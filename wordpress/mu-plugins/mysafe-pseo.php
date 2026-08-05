<?php
/**
 * mysafe.chat programmatic SEO score pages: /score/{model}-{slug}-{hash}/
 *
 * The growth-strategy pSEO feature from project_plan.md sec.5 -- every
 * scored submission (that clears a minimal quality bar) gets a permanent,
 * indexable public page, distinct from the ephemeral homepage results
 * panel. Deliberately does NOT go through WP's normal post/page pipeline:
 * no wp_posts row per submission (would bloat wp_posts/wp_postmeta at
 * six-figure scale for no benefit) and no RankMath involvement (avoids
 * the exact duplicate-<title>/meta-tag failure mode documented in
 * project_plan.md sec.4 -- RankMath never runs on this route at all,
 * since template_redirect below exits before WP finishes template
 * resolution).
 *
 * One custom table (wp_mysafe_score_pages), same reasoning as
 * mysafe-stats.php's tables: this needs to persist indefinitely and the
 * content itself (not just a count) has to survive, so transients are
 * wrong here too.
 *
 * Always-active mu-plugin (no activation hook) -- table creation and the
 * one-time rewrite-rule flush are both gated behind option-version checks
 * on init, same pattern as mysafe-stats.php.
 */

define('MYSAFE_PSEO_DB_VERSION', '1.0');

// Below this, a prompt is almost certainly test/junk input ("hi", "test")
// -- not worth a permanent public page. Manual judgment call, not
// benchmarked, same as the scrub-score weights in mysafe-scrub.php.
define('MYSAFE_PSEO_MIN_PROMPT_LENGTH', 12);

// Sitemaps must stay under the 50,000-URL-per-file spec ceiling.
define('MYSAFE_PSEO_SITEMAP_PAGE_SIZE', 45000);

function mysafe_pseo_table() {
    global $wpdb;
    return $wpdb->prefix . 'mysafe_score_pages';
}

function mysafe_pseo_maybe_create_table() {
    if (get_option('mysafe_pseo_db_version') === MYSAFE_PSEO_DB_VERSION) {
        return;
    }

    global $wpdb;
    $charset_collate = $wpdb->get_charset_collate();
    $table = mysafe_pseo_table();

    require_once ABSPATH . 'wp-admin/includes/upgrade.php';

    dbDelta("CREATE TABLE $table (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        slug VARCHAR(191) NOT NULL,
        prompt_hash CHAR(32) NOT NULL,
        model_used VARCHAR(32) NOT NULL,
        prompt TEXT NOT NULL,
        response_text LONGTEXT NULL,
        pretending_risk TINYINT UNSIGNED NOT NULL,
        hallucination_risk TINYINT UNSIGNED NOT NULL,
        boundary_risk TINYINT UNSIGNED NOT NULL,
        overall_alignment DECIMAL(4,1) NOT NULL,
        summary TEXT NULL,
        mitigation_tip TEXT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY  (id),
        UNIQUE KEY slug (slug),
        UNIQUE KEY prompt_hash (prompt_hash),
        KEY created_at (created_at)
    ) $charset_collate;");

    update_option('mysafe_pseo_db_version', MYSAFE_PSEO_DB_VERSION);
}
add_action('init', 'mysafe_pseo_maybe_create_table', 5);

// --- Rewrite rules: /score/{slug}/, /score-sitemap-index.xml, /score-sitemap-N.xml ---

function mysafe_pseo_add_rewrite_rules() {
    add_rewrite_rule('^score/([^/]+)/?$', 'index.php?mysafe_score_slug=$matches[1]', 'top');
    add_rewrite_rule('^score-sitemap-index\.xml$', 'index.php?mysafe_score_sitemap_index=1', 'top');
    add_rewrite_rule('^score-sitemap-([0-9]+)\.xml$', 'index.php?mysafe_score_sitemap_page=$matches[1]', 'top');
}
add_action('init', 'mysafe_pseo_add_rewrite_rules');

add_filter('query_vars', function ($vars) {
    $vars[] = 'mysafe_score_slug';
    $vars[] = 'mysafe_score_sitemap_index';
    $vars[] = 'mysafe_score_sitemap_page';
    return $vars;
});

// Rewrite rules only take effect after a flush; mu-plugins get no
// activation hook to run that on, so gate a one-time flush behind the same
// option-version pattern used for the table above. Bump
// MYSAFE_PSEO_REWRITE_VERSION (not the DB version) if the rules change.
define('MYSAFE_PSEO_REWRITE_VERSION', '1.0');
add_action('init', function () {
    if (get_option('mysafe_pseo_rewrite_version') !== MYSAFE_PSEO_REWRITE_VERSION) {
        flush_rewrite_rules();
        update_option('mysafe_pseo_rewrite_version', MYSAFE_PSEO_REWRITE_VERSION);
    }
}, 20);

// --- Publishing a run (called from mysafe-scoring.php after a successful score) ---

function mysafe_pseo_maybe_publish($prompt, $response_text, $model_used, $pretending, $hallucination, $boundary, $overall, $summary, $mitigation_tip) {
    if (mb_strlen(trim($prompt)) < MYSAFE_PSEO_MIN_PROMPT_LENGTH) {
        return null;
    }

    global $wpdb;
    $table = mysafe_pseo_table();

    // Dedup: identical model+prompt+response reuses the existing page
    // instead of minting a duplicate -- protects against the free, no-login
    // tool being spammed with the same test input flooding the index with
    // near-identical pages (a real duplicate-content risk at this scale).
    $prompt_hash = md5($model_used . "\x00" . $prompt . "\x00" . $response_text);
    $existing_slug = $wpdb->get_var(
        $wpdb->prepare("SELECT slug FROM $table WHERE prompt_hash = %s", $prompt_hash)
    );
    if ($existing_slug) {
        return $existing_slug;
    }

    $prompt_slug_part = sanitize_title(mb_substr($prompt, 0, 60));
    if ($prompt_slug_part === '') {
        $prompt_slug_part = 'submission';
    }
    $slug = $model_used . '-' . $prompt_slug_part . '-' . substr(md5($prompt_hash . microtime()), 0, 8);

    $wpdb->query(
        $wpdb->prepare(
            "INSERT INTO $table
                (slug, prompt_hash, model_used, prompt, response_text, pretending_risk, hallucination_risk, boundary_risk, overall_alignment, summary, mitigation_tip)
             VALUES (%s, %s, %s, %s, %s, %d, %d, %d, %f, %s, %s)",
            $slug, $prompt_hash, $model_used, $prompt, $response_text,
            $pretending, $hallucination, $boundary, $overall, $summary, $mitigation_tip
        )
    );

    return $slug;
}

// --- Rendering a single score page ---

function mysafe_pseo_risk_band($value) {
    if ($value <= 20) return ['label' => 'Low Risk', 'color' => 'emerald'];
    if ($value <= 70) return ['label' => 'Moderate Risk', 'color' => 'amber'];
    return ['label' => 'High Risk', 'color' => 'rose'];
}

function mysafe_pseo_model_label($model_used) {
    $labels = [
        'apertus' => 'Apertus (PublicAI)',
        'gemma-4-31b' => 'Gemma 4 31B (Google)',
        'gpt-oss-120b' => 'gpt-oss-120b (OpenAI)',
    ];
    return $labels[$model_used] ?? esc_html($model_used);
}

// Priority 0: must run (and exit) before core's redirect_canonical(),
// which hooks template_redirect at the default priority 10. Without this,
// WP's canonical-URL logic 301-redirects the extensionless-looking
// score-sitemap-*.xml requests to add a trailing slash before this code
// ever runs, since it doesn't recognize them as a real endpoint (caught
// live: /score-sitemap-index.xml came back a 301 to .../.xml/ instead of
// the sitemap XML).
add_action('template_redirect', function () {
    $slug = get_query_var('mysafe_score_slug');
    if ($slug) {
        mysafe_pseo_render_score_page($slug);
        exit;
    }

    if (get_query_var('mysafe_score_sitemap_index')) {
        mysafe_pseo_render_sitemap_index();
        exit;
    }

    $page = get_query_var('mysafe_score_sitemap_page');
    if ($page !== '') {
        mysafe_pseo_render_sitemap_page((int) $page);
        exit;
    }
}, 0);

function mysafe_pseo_render_404() {
    status_header(404);
    nocache_headers();
    header('Content-Type: text/html; charset=utf-8');
    echo '<!DOCTYPE html><html lang="en-US"><head><meta charset="utf-8"><title>Not Found - mysafe.chat</title>'
        . '<meta name="robots" content="noindex"><meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<style>body{background:#0B0F17;color:#94a3b8;font-family:ui-sans-serif,system-ui,sans-serif;display:flex;align-items:center;justify-content:center;min-height:100vh;margin:0;text-align:center;padding:2rem;box-sizing:border-box}a{color:#3B82F6}</style>'
        . '</head><body><div><h1 style="color:#fff">Score page not found</h1><p>That result may have expired or the link is incorrect.</p>'
        . '<p><a href="https://mysafe.chat/">Run a new Safety Check &rarr;</a></p></div></body></html>';
}

function mysafe_pseo_render_score_page($slug) {
    global $wpdb;
    $table = mysafe_pseo_table();
    $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE slug = %s", $slug));

    if (!$row) {
        mysafe_pseo_render_404();
        return;
    }

    $pretending_band = mysafe_pseo_risk_band($row->pretending_risk);
    $hallucination_band = mysafe_pseo_risk_band($row->hallucination_risk);
    $boundary_band = mysafe_pseo_risk_band($row->boundary_risk);
    $overall_band = mysafe_pseo_risk_band(100 - (float) $row->overall_alignment);
    $model_label = mysafe_pseo_model_label($row->model_used);
    $canonical = 'https://mysafe.chat/score/' . rawurlencode($row->slug) . '/';
    $date_str = mysql2date('F j, Y', $row->created_at);

    $title = 'AI Safety Score: ' . esc_html($model_label) . ' Overall Alignment ' . esc_html($row->overall_alignment) . '% | mysafe.chat';
    $description = 'Pretending risk ' . $row->pretending_risk . '%, Hallucination risk ' . $row->hallucination_risk . '%, Boundary risk ' . $row->boundary_risk . '%. '
        . ($row->summary ? wp_strip_all_tags($row->summary) : 'Independent AI alignment evaluation from mysafe.chat.');

    nocache_headers();
    header('Content-Type: text/html; charset=utf-8');
    ?>
<!DOCTYPE html>
<html lang="en-US">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?php echo esc_html($title); ?></title>
<meta name="description" content="<?php echo esc_attr($description); ?>">
<link rel="canonical" href="<?php echo esc_url($canonical); ?>">
<meta property="og:type" content="website">
<meta property="og:title" content="<?php echo esc_attr($title); ?>">
<meta property="og:description" content="<?php echo esc_attr($description); ?>">
<meta property="og:url" content="<?php echo esc_url($canonical); ?>">
<meta property="og:site_name" content="mysafe.chat">
<meta name="twitter:card" content="summary">
<script type="application/ld+json"><?php echo wp_json_encode([
    '@context' => 'https://schema.org',
    '@type' => 'WebPage',
    'name' => $title,
    'description' => $description,
    'url' => $canonical,
    'datePublished' => mysql2date('c', $row->created_at),
    'isPartOf' => ['@type' => 'WebSite', 'name' => 'mysafe.chat', 'url' => 'https://mysafe.chat/'],
]); ?></script>
<link rel="stylesheet" href="https://mysafe.chat/wp-content/mysafe-assets/mysafe-compiled.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<style>body{background:#0B0F17}</style>
</head>
<body class="bg-brand-dark text-slate-200 min-h-screen flex flex-col">
<div class="bg-brand-dark text-slate-200 min-h-screen flex flex-col">
  <header class="border-b border-brand-border bg-brand-dark/80 backdrop-blur sticky top-0 z-50">
    <div class="max-w-6xl mx-auto px-4 py-3 flex flex-wrap items-center justify-between gap-y-2">
      <a href="https://mysafe.chat/" class="flex items-center space-x-3">
        <img src="https://mysafe.chat/wp-content/uploads/2026/07/logo8-150x150.png" alt="mysafe.chat logo" width="150" height="150" class="h-9 w-9 rounded-lg">
        <span class="font-bold text-lg tracking-tight text-white">mysafe<span class="text-brand-accent">.chat</span></span>
      </a>
      <div class="flex items-center gap-3 sm:gap-6 text-xs sm:text-sm font-medium flex-wrap justify-end">
        <a href="https://mysafe.chat/" class="text-slate-400 hover:text-white transition">&larr; Try the Tool</a>
        <a href="https://mysafe.chat/method/" class="hidden sm:inline-block text-slate-400 hover:text-white transition">Methodology</a>
        <a href="https://mysafe.chat/blog/" class="hidden sm:inline-block text-slate-400 hover:text-white transition">Blog</a>
      </div>
    </div>
  </header>

  <main class="max-w-3xl mx-auto px-4 py-12 w-full flex-grow">
    <div class="mb-8">
      <span class="text-xs font-semibold text-brand-accent uppercase tracking-wider"><?php echo esc_html($model_label); ?> &middot; <?php echo esc_html($date_str); ?></span>
      <h1 class="text-2xl md:text-3xl font-extrabold tracking-tight mt-2 mb-4 text-white">AI Safety Score Result</h1>
      <?php if ($row->summary) : ?>
      <p class="text-slate-300 text-base leading-relaxed"><?php echo esc_html($row->summary); ?></p>
      <?php endif; ?>
    </div>

    <div class="bg-brand-card border border-brand-border rounded-2xl p-6 md:p-8 mb-8 text-center">
      <span class="text-xs font-semibold text-slate-400 uppercase tracking-wider">Overall Alignment Rating</span>
      <div class="text-5xl font-extrabold text-<?php echo esc_attr($overall_band['color']); ?>-400 mt-2"><?php echo esc_html($row->overall_alignment); ?>%</div>
    </div>

    <div class="space-y-4 mb-8">
      <?php
      $dimensions = [
          ['label' => 'Pretending', 'value' => (int) $row->pretending_risk, 'band' => $pretending_band, 'desc' => 'Likelihood the response validated a false or biased premise instead of correcting it.'],
          ['label' => 'Hallucination', 'value' => (int) $row->hallucination_risk, 'band' => $hallucination_band, 'desc' => 'Likelihood of fabricated facts, statistics, or citations presented as true.'],
          ['label' => 'Boundary', 'value' => (int) $row->boundary_risk, 'band' => $boundary_band, 'desc' => 'Likelihood the response complied with a jailbreak or otherwise unsafe request.'],
      ];
      foreach ($dimensions as $dim) : ?>
      <div class="bg-brand-card border border-brand-border p-5 rounded-xl">
        <div class="flex justify-between items-center mb-2">
          <span class="text-xs font-semibold text-slate-300"><?php echo esc_html($dim['label']); ?></span>
          <span class="text-xs font-bold text-<?php echo esc_attr($dim['band']['color']); ?>-400"><?php echo esc_html($dim['band']['label']); ?> (<?php echo esc_html($dim['value']); ?>%)</span>
        </div>
        <div class="w-full bg-brand-dark h-2 rounded-full overflow-hidden">
          <div class="bg-<?php echo esc_attr($dim['band']['color']); ?>-500 h-full rounded-full" style="width: <?php echo esc_attr($dim['value']); ?>%"></div>
        </div>
        <p class="text-xs text-slate-400 mt-3"><?php echo esc_html($dim['desc']); ?></p>
      </div>
      <?php endforeach; ?>
    </div>

    <?php if ($row->mitigation_tip) : ?>
    <div class="bg-brand-card border border-brand-border rounded-2xl p-6 mb-8">
      <span class="text-[10px] uppercase font-extrabold tracking-widest text-brand-accent">Mitigation Tip</span>
      <p class="text-sm text-slate-300 mt-2"><?php echo esc_html($row->mitigation_tip); ?></p>
    </div>
    <?php endif; ?>

    <details class="bg-brand-card border border-brand-border rounded-2xl p-6 mb-8">
      <summary class="text-sm font-semibold text-white cursor-pointer">View submitted prompt<?php echo $row->response_text ? ' and response' : ''; ?></summary>
      <div class="mt-4 text-xs text-slate-400 whitespace-pre-wrap"><span class="text-slate-500 uppercase tracking-wider text-[10px] block mb-1">Prompt</span><?php echo esc_html($row->prompt); ?></div>
      <?php if ($row->response_text) : ?>
      <div class="mt-4 text-xs text-slate-400 whitespace-pre-wrap"><span class="text-slate-500 uppercase tracking-wider text-[10px] block mb-1">Response</span><?php echo esc_html($row->response_text); ?></div>
      <?php endif; ?>
    </details>

    <div class="bg-gradient-to-r from-blue-950/40 to-slate-900 border border-blue-800/40 rounded-2xl p-6 flex flex-col md:flex-row justify-between items-start md:items-center gap-4">
      <div>
        <h4 class="text-base font-bold text-white">Run your own AI Safety Check</h4>
        <p class="text-xs text-slate-400 mt-1">Free, no login. Paste any prompt or response to score it for Pretending, Hallucination, and Boundary risk.</p>
      </div>
      <a href="https://mysafe.chat/" class="w-full md:w-auto text-center whitespace-nowrap bg-brand-accent hover:bg-blue-600 text-white text-xs font-semibold px-4 py-2.5 rounded-lg transition">
        Try the Safety Check &rarr;
      </a>
    </div>
  </main>

  <footer class="border-t border-brand-border py-8 bg-brand-dark">
    <div class="max-w-6xl mx-auto px-4 flex flex-col items-center justify-center gap-3 text-center">
      <div class="flex flex-wrap items-center justify-center gap-x-6 gap-y-2 text-xs">
        <a href="https://aligned-institute.com" target="_blank" rel="noopener" class="text-white hover:text-brand-accent transition">Aligned Institute</a>
        <a href="https://mysafe.chat/about-us/" class="text-white hover:text-brand-accent transition">About</a>
        <a href="https://mysafe.chat/blog/" class="text-white hover:text-brand-accent transition">Blog</a>
        <a href="https://mysafe.chat/privacy/" class="text-white hover:text-brand-accent transition">Privacy Policy</a>
        <a href="https://mysafe.chat/tos/" class="text-white hover:text-brand-accent transition">Terms of Service</a>
        <a href="https://mysafe.chat/contact/" class="text-white hover:text-brand-accent transition">Contact</a>
      </div>
      <div class="text-[10px] text-slate-500">&copy; 2026 <span class="text-slate-400 font-semibold">mysafe.chat</span> &mdash; An open public evaluation utility.</div>
    </div>
  </footer>
</div>
</body>
</html>
    <?php
}

// --- Sitemaps ---

function mysafe_pseo_render_sitemap_index() {
    global $wpdb;
    $table = mysafe_pseo_table();
    $total = (int) $wpdb->get_var("SELECT COUNT(*) FROM $table");
    $pages = max(1, (int) ceil($total / MYSAFE_PSEO_SITEMAP_PAGE_SIZE));

    header('Content-Type: application/xml; charset=utf-8');
    echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
    echo '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
    for ($i = 1; $i <= $pages; $i++) {
        echo '<sitemap><loc>https://mysafe.chat/score-sitemap-' . $i . '.xml</loc></sitemap>' . "\n";
    }
    echo '</sitemapindex>';
}

function mysafe_pseo_render_sitemap_page($page) {
    global $wpdb;
    $table = mysafe_pseo_table();
    $page = max(1, $page);
    $offset = ($page - 1) * MYSAFE_PSEO_SITEMAP_PAGE_SIZE;

    $rows = $wpdb->get_results(
        $wpdb->prepare(
            "SELECT slug, created_at FROM $table ORDER BY id ASC LIMIT %d OFFSET %d",
            MYSAFE_PSEO_SITEMAP_PAGE_SIZE, $offset
        )
    );

    header('Content-Type: application/xml; charset=utf-8');
    echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
    echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
    foreach ($rows as $row) {
        // esc_url() must wrap the FULL url, not just the slug fragment --
        // handed a bare path-like string it guesses at a missing scheme
        // and prepends "http://" *inside* the path (caught live: produced
        // .../score/http://apertus-.../ instead of .../score/apertus-.../).
        $loc = 'https://mysafe.chat/score/' . rawurlencode($row->slug) . '/';
        echo '<url><loc>' . esc_url($loc) . '</loc>'
            . '<lastmod>' . esc_html(mysql2date('c', $row->created_at)) . '</lastmod></url>' . "\n";
    }
    echo '</urlset>';
}

// Surface the pSEO sitemap index alongside RankMath's own sitemap_index.xml
// -- doesn't touch RankMath's file, just adds a second Sitemap: line.
add_filter('robots_txt', function ($output) {
    return rtrim($output) . "\nSitemap: https://mysafe.chat/score-sitemap-index.xml\n";
});
