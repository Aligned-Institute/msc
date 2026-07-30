<?php
/**
 * mysafe.chat SEO essentials: WebApplication schema for the homepage.
 * Title, meta description, canonical, and OG/Twitter cards are owned by
 * RankMath (set via its per-page meta fields) as of 2026-07-28 — this
 * mu-plugin used to duplicate those tags; only the JSON-LD block remains,
 * since RankMath's default schema doesn't cover WebApplication/Offer.
 * Always-active mu-plugin (no activation step, not deactivatable from the
 * plugins screen).
 */

add_action('wp_head', function () {
    if (!is_page(6)) {
        return;
    }
    $description = 'Paste any AI prompt or response and instantly check it for pretending, hallucination risk, and safety boundary violations. A free, no-login nutrition label for AI output, from the Aligned Institute.';
    $url = 'https://mysafe.chat/';
    ?>
    <script type="application/ld+json">
    <?php echo wp_json_encode([
        '@context' => 'https://schema.org',
        '@type' => 'WebApplication',
        'name' => 'mysafe.chat',
        'url' => $url,
        'applicationCategory' => 'UtilityApplication',
        'operatingSystem' => 'Any',
        'description' => $description,
        'offers' => [
            '@type' => 'Offer',
            'price' => '0',
            'priceCurrency' => 'USD',
        ],
        'publisher' => [
            '@type' => 'Organization',
            'name' => 'Aligned Institute',
            'url' => 'https://aligned-institute.com',
        ],
    ], JSON_UNESCAPED_SLASHES); ?>
    </script>
    <?php
}, 5);
