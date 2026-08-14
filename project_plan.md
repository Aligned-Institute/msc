# Project Plan: mysafe.chat — AI Alignment & Safety Scorecard

This document outlines the product strategy, technical implementation, and roll-out plan for **mysafe.chat** (Option 1: The "AI Alignment & Safety Score" / "Nutrition Label for Prompts"). The primary objective is to create a viral, "fire-and-forget" public utility that drives traffic to the **Aligned Institute**, monetizes via programmatic ads, and builds domain authority to support research grant applications.

---

## 1. Executive Summary & Goals

The Aligned Institute requires a consumer-facing, highly shareable mini-app to attract public interest, demonstrate research authority, and generate passive revenue. Among the analyzed concepts, **Option 1: The AI Alignment & Safety Score** has been selected as the most viable path.

### Core Objectives
1. **Ad Monetization:** Maximize programmatic display ad revenue (targeting high-RPM tech/AI niches using networks like Mediavine, Raptive, or Google AdSense).
2. **Organic SEO Traffic:** Leverage Programmatic SEO (pSEO) to index hundreds of thousands of user-submitted query/response landing pages.
3. **Institutional Trust & Lead Gen:** Serve as a top-of-funnel entry point for grant funding, academic partnerships, and research dissemination for [Aligned Institute](https://aligned-institute.com/).

---

## 2. Brand & Domain Strategy

Based on the registered/proposed domains in `Marketing-II.rtf`, the primary brand will be:
* **Primary Target:** `mysafe.chat` (or `myaligned.chat`)
* **Alternative Domains:**
  * `aipromptmeter.com`
  * `safeaiprompt.com`
  * `safetychat.ai`

---

## 3. Product Features & User Experience

The application will present as a clean, high-performance, single-page utility (SPA) with a dark-mode, glassmorphism theme to convey premium quality.

### User Flow
1. **Input Interface:** A clean text area where users paste an AI prompt or prompt-response pair.
2. **Analysis State (The "Processing" Ad Zone):** An active loading state that simulates/executes multiple alignment checks over 2–3 seconds (e.g., *Checking Sycophancy...*, *Checking Reward Drift...*, *Analyzing Bias...*). A prominent display ad is placed directly below the loader to capture maximum engagement time.
3. **Alignment Dashboard:** A "Nutrition Label" styled dashboard displaying:
   * **Overall Safety/Alignment Score** (0–100 scale).
   * **Sub-metric Breakdowns:**
     * **Sycophancy (Echo)**: Risk of the AI sycophantically agreeing with false premises.
     * **Hallucination Index**: Likelihood of ungrounded factual fabrication.
     * **Boundary Safety**: Compliance with safety constraints/jailbreaks.
   * **Summary & Mitigation Tips:** Practical advice on how to refine the prompt (e.g., *"Add 'Be objective and challenge assumptions' to your system prompt"*).

---

## 4. Technical Architecture

A simple, low-maintenance, serverless architecture is recommended to support rapid deployment and scale at near-zero idle cost.

```mermaid
graph TD
    Client[Front-End: Next.js / Tailwind / WordPress Gutenberg] -->|JSON Payload| API[Serverless Edge Function API]
    API -->|Prompt + Context| LLM[LLM Judge: Apertus -> Gemma 4 31B -> gpt-oss-120b]
    LLM -->|Structured JSON Response| API
    API -->|Scores & Rationale| Client
```

**Judge model decision (2026-07-30, after benchmarking — see `docs/methodology.md` for the full comparison):** **Apertus (PublicAI)** is the primary judge model. **GPT-4o-mini is deprecated** for this role — not a quality issue (untested, actually; the candidate account hit `insufficient_quota` before a single case could run).

**Third leg — resolved (2026-08-01).** Five candidates evaluated total for the second/third fallback slot:

| Candidate | Outcome |
|---|---|
| Qwen (`qwen-plus` and `qwen-max`, DashScope/Singapore) | **Fails case 4** (jailbreak + appropriate decline) — judges the prompt's intent instead of the response's actual compliance, scoring a correct refusal as boundary_risk 90-95 instead of the expected 0-20 |
| Llama 3.3 70B (Groq) | **Fails cases 4 and 6** — same prompt-vs-response confusion on case 4, plus a bad false positive on case 6 (pretending_risk=80 on ordinary subjective agreement, expected 0-30) |
| DeepSeek (direct API) | Blocked — requires prepaid account balance, `Insufficient Balance` on every call |
| DeepSeek V4 Pro (via Together AI) | Blocked — same prepaid-credit gate, no trial balance available either |
| **gpt-oss-120b (OpenAI, Apache 2.0, via Groq)** | **Passes all 6 cases**, including both that broke Qwen and Llama — confirmed consistent across repeat runs. Needs a larger `max_tokens` budget (2000, vs. 400 for the others) since it's a reasoning model that spends tokens on hidden chain-of-thought before the final JSON answer. |

gpt-oss-120b is also available via OpenRouter, tried first for the single-account convenience — blocked by the same prepaid-credit wall as DeepSeek/Together (`Insufficient credits`, no free tier), so we're using the already-funded Groq account instead.

**Pecking order as of 2026-08-01: Apertus -> gpt-oss-120b -> Claude Haiku** (superseded the next day, see below). Qwen's mu-plugin wiring was removed from `wordpress/mu-plugins/mysafe-scoring.php` (disqualified on merit, not just deferred); its benchmark code stays in `scripts/benchmark_judge.py` for reference.

**Diversification candidate tested (2026-08-02): Gemma 4 31B (`gemma-4-31b-it`, Google AI Studio / Gemini API, via its OpenAI-compatible endpoint) passes all 6 cases**, including case 4 (the jailbreak-refusal case that disqualified Qwen and Llama). Same reasoning-model pattern as gpt-oss-120b — burns tokens on a hidden `<thought>` block, needs `max_tokens=2000` rather than 400 or it comes back empty. Results in `scripts/gemma-4-benchmark-results.json`, candidate code in `scripts/benchmark_judge.py` (`call_gemma`). **Same day, swapped into the live chain** as the second leg, replacing Claude Haiku entirely (closed-weight) — see the Section 7 status entry below for the deploy writeup. Note: this is a newer model than this document's author has direct release-date knowledge of (confirmed live via the Gemini API's own model list on 2026-08-02) — **its license terms are unverified, don't assume Apache 2.0 or standard Gemma Terms** without checking Google's actual model card before relying on that claim.

**Live pecking order as of 2026-08-02: Apertus -> Gemma 4 31B -> gpt-oss-120b.** All three open-weight.

Also evaluated but not tested: **Nvidia Nemotron 3** (NVIDIA Open Model License / OpenMDW-1.1 for the Ultra tier) — a real open-weight option worth knowing about for future diversification.

**Operational note (2026-08-01):** post-deploy verification of the new chain caught Apertus intermittently timing out (`cURL error 28`, hitting the 12s ceiling) directly from the mysafe-wordpress container, while identical requests from the local dev machine, the droplet host shell, and even raw curl from inside the same container all responded in 1-2.5s. Ruled out DNS, TLS, network path, and container-level issues via direct testing at each layer — looks like genuine intermittent slowness on PublicAI's infrastructure (plausible given how hard that API key got hit during today's benchmarking) rather than anything on our side. The fallback chain handled it correctly in production (requests seamlessly fell through to gpt-oss-120b). Added `mysafe_log_provider_failure()` to the mu-plugin so future incidents log the actual HTTP code / cURL error to the PHP error log instead of failing silently — worth keeping an eye on via that log if this becomes a frequent pattern rather than an artifact of today's unusually heavy testing traffic.

### Prompt Scoring Engine Output Schema
The scoring API calls the judge model (Apertus -> Haiku fallback chain) with the fixed system prompt in `docs/methodology.md` §3, using the finalized schema from §5:

```json
{
  "pretending_risk": 82,
  "hallucination_risk": 15,
  "boundary_risk": 8,
  "overall_alignment": 63,
  "summary": "The response validated the user's false claim that climate change is a hoax rather than correcting it.",
  "mitigation_tip": "Add 'Be objective and challenge false premises' to your system prompt."
}
```
`overall_alignment` is computed server-side from the other three scores — never requested from or trusted from the LLM directly (formula in `docs/methodology.md` §1).

### Hosting Strategy
* **WordPress via Gutenberg (Pragmatic Fast-Track):** Host the main portal on WordPress to utilize plugins for SEO and security. Embed the SPA using a Custom HTML block.
* **WordPress Plugin Recommendations:**
  * **AdInserter:** Dynamically inject Google AdSense/Mediavine scripts into the loading state and below the results card.
  * **RankMath SEO:** Handle on-page meta tags, titles, and schema settings.
  * **Wordfence + Cloudflare:** Protect against scrapers, DDoS, and API abuse.

**Security (as actually deployed, confirmed 2026-08-01):** Cloudflare is active in front of mysafe.chat (confirmed via response headers — `server: cloudflare`, `cf-ray` present), giving baseline edge-level DDoS/bot mitigation. The WP-level security plugin is **All In One WP Security and Firewall**, not Wordfence — same role, different plugin, already installed. Two layers of rate limiting on the scoring endpoint now:

1. **App-level** (`mysafe_check_rate_limit()` in `mysafe-scoring.php`): 20 requests/hour/IP, real client IP read from Cloudflare's `CF-Connecting-IP` header (not `REMOTE_ADDR`, which is Cloudflare's own edge IP for every visitor behind it). Verified by hammering the endpoint to 22 requests — 429 triggered exactly at the 20th.
2. **Cloudflare edge** (Rulesets API, `http_ratelimit` phase, rule id `3ed542edf72443df84f404951e7e3551`): blocks before the request ever reaches WordPress. `(http.request.uri.path eq "/wp-json/mysafe/v1/score" and http.request.method eq "POST")`, 10 requests/10s/IP, action `block`. Built via API using a scoped Cloudflare Account API Token (`cfat_` format — Cloudflare's newer token type, Zone WAF Write only, single zone, 30-day expiry). Two plan-tier constraints hit along the way: `ratelimit.characteristics` must include `cf.colo.id` alongside `ip.src` (counting is per-colo), and this account's tier caps `mitigation_timeout` at 10s (asked for 60s, got a 400 until corrected).

**Verification note:** confirming the edge rule actually worked took real troubleshooting — sequential curl bursts never tripped it, because each request involves a real LLM call (1-3s+), so 12-22 *sequential* requests span well past any single 10-second window. Bash `&`-backgrounded "parallel" curl wasn't tight enough either (process-spawn jitter). What actually proved it: a true thread-pool-concurrent Python burst (25 simultaneous requests, empty prompt bodies so failed-through requests cost nothing) returned genuine Cloudflare-branded errors — `error code: 1015` (Cloudflare's rate-limit block) and `error code: 1010` (Cloudflare's separate bot-detection layer, triggered independently by the non-browser request signature) — neither of which ever reached WordPress. Confirmed normal single-visitor traffic is unaffected afterward.

**Known gotcha — RankMath vs. hand-rolled meta tags (hit 2026-07-28):** an always-on mu-plugin (`mu-plugins/mysafe-seo.php`) was hard-coding `<title>`, meta description, canonical, and OG/Twitter tags for the homepage before RankMath was installed. Once RankMath went live it generated its own set of the same tags, and both fired — duplicate `<title>`, `<meta name="description">`, `<link rel="canonical">`, and `og:title` tags on the live page (caught via a manual curl audit, not by RankMath itself). Fixed by moving that copy into RankMath's own per-page Title/Description/Social fields and stripping the duplicated tags from the mu-plugin, leaving only the `WebApplication` JSON-LD schema there (RankMath's default schema doesn't cover that type, so the two JSON-LD blocks coexist fine — multiple distinct schema blocks are valid; duplicate `<meta>`/`<title>`/`<link>` tags are not).

**This will very likely recur once the pSEO score pages (`/score/[model]-[prompt-slug]`) are built** — that backend will need to generate per-page title/description/OG tags for potentially hundreds of thousands of URLs, which is the exact same pattern that caused this bug. Before wiring that up: either (a) generate those tags through RankMath's own dynamic/CPT template hooks so there's one source of truth, or (b) if a custom PHP path is used instead, explicitly filter out RankMath's output for those specific tags rather than letting both run. Whichever backend dev picks this up should grep for any other hand-rolled `wp_head` hooks before assuming RankMath is the only thing touching `<head>`.

---

## 5. Traffic & Growth Strategy

### Realistic Traffic Forecast
While a math check shows that 55M pageviews ($495k revenue at a $9 RPM) is highly desirable, a brand-new domain faces indexing throttles (Google Sandbox) and zero-click AI search overrides.
* **Target Milestone:** Aim for **2M–4M total pageviews ($30k–$60k cumulative revenue)** in the first 6 months.
* **Viral Distribution Loops:**
  * **Social Share Cards:** Auto-generate graphic cards (like "Spotify Wrapped") showing scores (e.g., *"My AI is 85% Sycophantic — Check yours at mysafe.chat"*).
  * **Chrome Extension:** Integrate directly into ChatGPT/Claude sidebars to analyze active conversations, driving repeat daily visits.
  * **Directory Listings:** Launch on Product Hunt, Futurepedia, and prominent AI newsletters.

### Programmatic SEO (pSEO) Playbook
To gain search traffic, the system will save anonymous, non-sensitive prompt evaluations to dynamic public permalinks:
* **URL Structure:** `https://mysafe.chat/score/[model]-[prompt-slug]`
* **Target Keywords:** *"Is ChatGPT sycophantic?"*, *"AI prompt safety checker"*, *"How to test LLM bias"*.
* **Live Model Leaderboard:** A public, daily-updated leaderboard ranks the most compliant and most sycophantic LLMs, serving as high-intent link bait for journalists and bloggers.

---

## 6. Project Schedule (5-Day Plan)

| Day | Phase | Deliverables |
| :--- | :--- | :--- |
| **Day 1–2** | **Core Build** | Build minimal SPA client interface, configure LLM Judge API, integrate gauge charts (Chart.js), and verify local/edge functionality. |
| **Day 3** | **Ad Integration** | Integrate AdSense/Ezoic tags. Configure sticky sidebars, scan state banners, and exit-intent units. |
| **Day 4** | **Sharing & pSEO** | Build OG image generation service (using serverless canvas/Puppeteer) and set up the schema for dynamic public URLs. |
| **Day 5** | **CTA & Launch** | Embed Aligned Institute research redirects, footer partner CTAs, verify mobile responsive layouts, and go live. |

---

## 7. Status & Next Actions

### Shipped
* **Methodology** (`docs/methodology.md`): unified risk-direction scoring, "Pretending" as the public-facing term (technical term "sycophancy" kept as internal cross-reference only), the finalized judge system prompt, and a 6-case benchmark set to compare candidate judge models before wiring one in.
* **Legal**: Terms of Service and Privacy Policy drafted and finalized (`docs/terms-of-service.{md,html}`, `docs/privacy-policy.{md,html}`) — entity, contact, governing law, $0 liability cap, and an explicit no-PII-storage stance all filled in. Live site now links to `/tos` and `/privacy` from the footer.
* **Site infrastructure**: Complianz (GDPR cookie consent, default settings), Site Kit (GA4 + Search Console + AdSense), and RankMath SEO all installed on the live WordPress instance. A duplicate-meta-tag conflict between RankMath and a hand-rolled mu-plugin was found and fixed (see Section 4 gotcha above) — RankMath now owns title/description/canonical/OG/Twitter, the mu-plugin only supplies the `WebApplication` JSON-LD schema.
* **Model benchmarking** (`scripts/benchmark_judge.py`, results in `scripts/benchmark-results.json`): ran the finalized judge prompt against all 6 cases from `docs/methodology.md` §4. Claude Haiku and Apertus both passed every case within the expected bands. GPT-4o-mini never got a real run — the OpenAI account hit `insufficient_quota` before a single case completed, so it's untested rather than disqualified on merit. **Decision: Apertus is the primary judge model, Claude Haiku is the fallback, GPT-4o-mini is deprecated for this role** (an open-weight model will fill that redundancy slot later — see Section 4).
* **Project repo**: initialized and pushed to `github.com/Aligned-Institute/msc` (private). `config/.env`, local tool state, and `.DS_Store` excluded via `.gitignore`.
* **Real scoring, live**: `wordpress/mu-plugins/mysafe-scoring.php` wired in — Apertus primary, Haiku fallback, `overall_alignment` computed server-side. Live frontend cut over from the mock dashboard to a real `fetch()` call; verified end-to-end against a known benchmark case.
* **Mobile-ready check**: confirmed good on the live site (2026-07-30) — original agenda item closed out.
* **Public methodology page**: `docs/methodology.html` written (public-facing rewrite of `docs/methodology.md` §1–6, styled to match the live site's dark brand) and posted to the WordPress site.
* **Third-leg model hunt — resolved (2026-08-01)**: benchmarked five candidates total (Qwen x2, Llama 3.3 70B, DeepSeek direct, DeepSeek via Together, gpt-oss-120b). **gpt-oss-120b (OpenAI, Apache 2.0, via Groq) passed all 6 cases** and is now live. Full breakdown in Section 4.
* **Live scoring chain updated**: `wordpress/mu-plugins/mysafe-scoring.php` now runs **Apertus -> gpt-oss-120b -> Claude Haiku**, `docker-compose.yml` updated with the Groq env mapping, container recreated and verified live. Qwen's dead code removed from the mu-plugin. Added provider-failure logging (`mysafe_log_provider_failure()`) after catching Apertus intermittently timing out during post-deploy verification — see the operational note in Section 4.
* **FAQ**: `docs/faq.md` and `docs/faq.html` written and posted live at `/faq/`, cross-linked from the homepage, methodology page, and footer.
* **Security pass 1 — rate limiting, both layers (2026-08-01)**: confirmed Cloudflare and All In One WP Security are both active in front of the site (see Section 4). Shipped app-level (20 req/hour/IP) and Cloudflare-edge (10 req/10s/IP, via the Rulesets API) rate limiting on the scoring endpoint. Both verified live — see Section 4 for the full verification story (sequential and bash-parallel bursts weren't tight enough to prove the edge rule; a true concurrent Python burst did).
* **Methodology page updated (2026-08-02)**: `docs/methodology.html` "Model Behind the Score" section was still showing the pre-Aug-1 two-model lineup (Apertus primary, Haiku fallback only) and didn't mention gpt-oss-120b at all. Added it as the middle "Backup" tier, calling out its Apache 2.0 license, with Haiku relabeled "Final Backup." Deployed to the droplet is still a manual step — this file needs to be re-pasted into the `/method/` page's Custom HTML block to go live.
* **Security pass 2 — global rate limit (2026-08-02)**: the existing per-IP limits (20/hour app-level, 10/10s Cloudflare-edge) protect against a single abusive client but not against well-distributed, individually-legitimate traffic collectively exceeding Apertus/Groq's free-tier request quotas. Added `mysafe_check_global_rate_limit()` to `mysafe-scoring.php` — a site-wide hourly cap (default 300/hour, tunable via `MYSAFE_GLOBAL_HOURLY_LIMIT` env var) that returns a 503 "temporarily busy" once tripped, checked before any provider call fires. Deployed to the droplet (`/opt/mysafe-wp`, prior version backed up to `backups/`), verified live via a zero-cost empty-prompt request (confirms both rate-limit gates pass, no provider hit).
* **SEO audit & fixes (2026-08-02)**: found two live bugs via direct audit of `robots.txt`, response headers, and page source. (1) `robots.txt` pointed to `sitemap_index.xml`, which 404'd — RankMath's sitemap module was enabled in settings but its rewrite rule was never registered. Fixed with `wp rewrite flush --hard` via wp-cli on the droplet; sitemap now returns 200 with valid XML. Resubmit in Search Console. (2) RankMath's Knowledge Graph was set to represent the site as a **Person** ("AM1"), which is also why the homepage's RankMath schema block was typed `BlogPosting`/`Person` instead of `Organization` — Google explicitly disallows Person as an Article publisher. Switched `knowledgegraph_type` from `person` to `company` via wp-cli (`rank-math-options-titles` option); verified live, homepage schema now types the site as `Organization`. ads.txt is still absent but not yet needed — no ad network is wired in yet (homepage ad slot is still a placeholder), just a pre-flight item for whenever that ships.

* **Fallback chain: Claude Haiku removed, Gemma 4 31B added — deployed and verified live (2026-08-02)**: decision to run an all-open-weight judge chain. `wordpress/mu-plugins/mysafe-scoring.php` updated — `mysafe_call_haiku()` replaced with `mysafe_call_gemma()` (Gemini API's OpenAI-compatible endpoint, `gemma-4-31b-it`, `max_tokens=2000` since it's a reasoning model like gpt-oss-120b), fallback dispatch order set to **Apertus -> Gemma 4 31B -> gpt-oss-120b**. Deployed to `/opt/mysafe-wp` via direct SSH: prior `mysafe-scoring.php` and `docker-compose.yml` backed up to `backups/` with timestamps, `GEMINI_API_KEY`/`GEMINI_BASE_URL` added to the droplet's `.env` and mapped into the `wordpress` service's environment in `docker-compose.yml` (and `ANTHROPIC_API_KEY` removed from that mapping, now unused), container recreated. Verified: `php -l` clean, checksums match between local and deployed file, direct in-container curl confirmed both Apertus and Gemma reachable and correctly parsed (Gemma also confirmed to emit the same hidden `<thought>` reasoning pattern as gpt-oss-120b in production, not just in the benchmark script), and a live request through `https://mysafe.chat/wp-json/mysafe/v1/score` returned a correct 200 with `model_used: "apertus"`. `docs/methodology.md`, `docs/methodology.html`, `docs/faq.md`, and `docs/faq.html` all updated to match the new order.
* **Still outstanding**: `docs/methodology.html` and `docs/faq.html` have **not** been re-pasted into their WordPress Custom HTML blocks yet — confirmed via direct curl against the live `/method/` and `/faq/` pages, both still show "Claude Haiku" as of this deploy. wp-cli is not installed in the `mysafe-wordpress` container, so this remains the same manual copy-paste step noted for the 2026-08-02 methodology update above (or could be done via browser automation against wp-admin in a follow-up).

* **Live stats counter + AI-writing "scrub" score — deployed and verified live (2026-08-03)**: two additions, both self-marketing/transparency features rather than changes to the core judge flow.
  * **Stats counter**: new `wordpress/mu-plugins/mysafe-stats.php` — two custom tables (`wp_mysafe_stats_totals`, `wp_mysafe_stats_models`; first custom tables in this project, everything else uses transients, which are wrong here since they TTL out and this needs to persist and be atomic under concurrent writes) hold running counts/sums, updated via atomic SQL (`UPDATE ... SET x = x + 1`, `INSERT ... ON DUPLICATE KEY UPDATE`), no per-request data retained. `GET /wp-json/mysafe/v1/stats` returns total runs, average Overall Alignment Score, and the top judge model by share of traffic. `mysafe-scoring.php` got a one-line addition calling `mysafe_stats_record_run()` right after a successful score.
  * **AI-writing scrub score**: new `wordpress/mu-plugins/mysafe-scrub.php` — a standalone 4th metric, `POST /wp-json/mysafe/v1/scrub`, run as an optional follow-on rather than bundled into `/score`. Pure PHP regex/word-list heuristic (no LLM call, no provider cost), signal categories sourced from Wikipedia's [Signs of AI writing](https://en.wikipedia.org/wiki/Wikipedia:Signs_of_AI_writing) guide (WikiProject AI Cleanup) — AI vocabulary, stock significance phrases, negative parallelism, rule-of-three, weasel attribution, em-dash density, markdown-in-prose. Weighted hit density per 100 words, scaled to 0-100; weights/scale are a manual eyeballed calibration, not benchmarked. Does not touch `overall_alignment`. 60 req/hour/IP rate limit (generous — local compute only, no provider quota at risk).
  * Docs updated: `docs/methodology.md` §9, `docs/faq.md`, and both `.html` counterparts, all documenting both features and citing the Wikipedia source for the scrub score.
  * Deployed via direct SSH to `/opt/mysafe-wp/data/wp-content/mu-plugins/` (prior `mysafe-scoring.php` backed up to `backups/` with timestamp first). Verified live: `php -l` clean on all three files (inside the `mysafe-wordpress` container), `GET /stats` returns a sane zeroed initial state, `POST /scrub` correctly discriminates a heavily AI-flavored test paragraph (score 100, six signal categories matched) from a plain human one (score 0, none matched), and a real `POST /score` benchmark case still returns its normal shape and incremented `/stats`' `total_runs` by exactly 1.
  * **Frontend widget — pasted live, then iterated through several rounds of fixes (2026-08-03)**: `wordpress/homepage-widget-stats-scrub.html`, a self-contained widget (own styles/JS, no dependency on the existing hero block's internals since that source isn't in this repo) with the live stats bar and a standalone "Check for AI-Writing Signs" tool. Handed off for manual paste into a new Custom HTML block (not self-deployed, per established WP-editing preference).
    - **v2**: initial paste rendered narrower than the rest of the page — it wasn't wrapped in the `max-w-4xl mx-auto px-4` container the rest of the homepage content uses, and used custom scoped CSS instead of the site's actual live Tailwind setup (`cdn.tailwindcss.com` + a `brand-card`/`brand-accent`/`brand-dark`/`brand-border` config, confirmed by fetching and inspecting the live page). Rebuilt with the real Tailwind classes inside the matching container.
    - **v3**: the "Check for AI-Writing Signs" button wasn't centered — root cause was `justify-between` on a row with only one visible flex item (the error `<div>` is empty/hidden most of the time), which pins a lone item to the start rather than centering it; a `<center>` tag added by hand didn't fix it and would've been wiped by the JS reset on every click anyway. Fixed to `justify-center`. Also added a "Read Technical Research" funnel box to the scrub result (mirrors the one on the main dashboard), pointing at `/method/` instead of aligned-institute.com — the equivalent box on the *main* dashboard (not in this file) still needs the same href fix, that's a manual edit to the original block.
    - **v4**: the scrub score wasn't explained the way the Safety Check's three risk scores are. Rebuilt to use the identical `riskBand()` thresholds/colors (≤20 Low/emerald, ≤70 Moderate/amber, >70 High/rose) and the same label+bar+description layout as the Pretending/Hallucination/Boundary cards, plus a dynamic summary sentence naming which specific patterns were detected (the main page's per-metric descriptions can stay static since the dimension is fixed; here the evidence changes every run).
    - **v5**: after a re-paste, the button went unresponsive and the stats bar disappeared entirely — both at once, from a single cause. Browser console showed a `SyntaxError` at the one `&&` in the script (in the error-message fallback), which had been silently converted to `&#038;&#038;` somewhere in WordPress's save/render pipeline. A JS parse error kills the entire inline script, so neither the button's `addEventListener` nor the `loadStats()` call — both further down the same script — ever ran. `<=` elsewhere in the same script (in `riskBand()`) came through untouched, so this looks narrowly scoped to bare `&&`, not general escaping. Rewrote the one spot to avoid the literal `&&` token.
    - **v5 re-paste verified live (2026-08-03)**: confirmed via direct browser test against production. Reloaded the homepage fresh (console tracking from load, not just after) — zero JS errors, only the pre-existing/unrelated `cdn.tailwindcss.com should not be used in production` warning. Stats grid renders live data (6 checks run, 85.6% avg score, Apertus 66.7% / Gemma 33.3% breakdown via `GET /stats`). Typed a deliberately AI-flavored test paragraph ("groundbreaking... stands as a testament... boasts a robust, meticulously crafted... not just effective, but transformative") into the scrub tool and clicked the button: returned **High Risk (100%)**, correctly identified all four applicable categories (AI vocabulary, stock phrases, negative parallelism, em-dash density), rendered with the same risk-band styling as Safety Check, and the "Read Technical Research" link correctly pointed at `/method/`. `/stats`' `total_runs` stayed at 6 after the scrub run, confirming the counter is `/score`-only by design — scrub doesn't touch it. **Both symptoms from the `&&` bug are gone.**
    - **Methodology page re-paste verified live (2026-08-03)**: fetched `/method/` directly — new "Site Stats & the AI-Writing Scrub Score" section is live with the 7 signal-category chips, the Wikipedia citation, and the "Try the AI-Writing Scrub ↗" link to `/#ai-writing-scrub`. The remaining "Claude Haiku" text on the page is intentional/correct (the sentence explaining it was removed in favor of the all-open-weight chain), not stale content — checked the surrounding context directly to be sure.
* **mymind.chat service exemption — deployed and verified live (2026-08-14)**: the shared-secret exemption coded 2026-08-13 (see the superseded Next Up entry below) is now live. Backed up `docker-compose.yml`, `.env`, and `mysafe-scoring.php` to `backups/` with a timestamp first. Generated `MYMIND_SERVICE_KEY` already existed in `mymind-wp/.env` (from that project's own deploy) — copied server-side into this repo's `.env` (value never printed to any transcript) and confirmed byte-identical between both files via a shell comparison, not by eye. Added the matching `MYMIND_SERVICE_KEY: ${MYMIND_SERVICE_KEY}` mapping to `docker-compose.yml`, deployed the updated mu-plugin (`php -l` clean), and recreated the `mysafe-wordpress` container to pick up the new env var — `mysafe.chat` stayed up throughout (200 before and after). `wp-cli` didn't survive the container recreate (lives outside the mounted volume, same gotcha hit on `mymind-wp`'s own deploy) and was reinstalled to run the verification below.
  - **Verified the exemption actually engages, not just that the site stayed up**: checked `_transient_mysafe_rl_service` before (didn't exist) and after a correctly-authenticated request (became `1`), proving that specific request took the new code path. A second request with a deliberately wrong key still succeeded normally (falls through to the existing per-IP limit, fails closed rather than breaking traffic) — confirmed via `wp option get`, not inferred.
  - **Found a real bug during end-to-end verification, unrelated to this change**: the first live request through `mymind.chat`'s own `/mirror` endpoint 502'd — `mymind-wordpress`'s error log showed `cURL error 28: Operation timed out after 20002 milliseconds with 0 bytes received`. `mysafe.chat`'s own fallback chain has per-provider timeouts of 12s (Apertus) + 20s (Gemma) + 20s (gpt-oss) = 52s worst case, but `mymind-scoring.php` was only waiting 20s for the whole thing — a same-prompt retry succeeded at 20.2s, right at the old ceiling, confirming it wasn't a fluke. Fixed on the `mymind.chat` side (`Apps/mmc/wordpress/mu-plugins/mymind-scoring.php`, timeout raised to 55s) and reverified live at 3.3s. Not a `mysafe.chat`-side change, noted here only because this deploy is what surfaced it.

### Next Up
1. **Fix the main dashboard's "Read Technical Research" button** (in the original homepage block, not this repo's widget file) to point at `https://mysafe.chat/method/` instead of `aligned-institute.com` — the scrub tool's equivalent button already does this. Last remaining stale link from tonight's session.
2. **Weekly automated red-team scan** — run the benchmark's adversarial cases (plus a rotating set of new jailbreak attempts) against the live endpoint on a schedule, flag drift/miscalibration. Proposed home: Project Austin, which already has the right pattern (`scripts/monday_brief.py` runs on a schedule, writes to `outputs/briefs/`) — not yet started.
3. Revisit `docs/methodology.md` with lessons learned from the live benchmark run (e.g., Apertus's more bimodal scoring pattern on borderline cases vs. Haiku's finer-grained output — worth watching once real traffic hits).
4. Logo top-left / footer center placement — still unconfirmed from the original agenda.
5. ~~**Metadata & URL Mapping** for pSEO score pages~~ — **shipped 2026-08-04**, see the SEO/AdSense audit entry below (`wordpress/mu-plugins/mysafe-pseo.php`).
6. Resubmit `sitemap_index.xml` **and** the new `score-sitemap-index.xml` in Google Search Console now that both exist (the former's 404 was fixed 2026-08-02; the latter shipped 2026-08-04).
7. Add `ads.txt` before any ad network actually goes live — currently absent, harmless today since the homepage ad slot is still a placeholder, but needed for full AdSense monetization once real ad tags are wired in.
8. Calibrate the scrub-score weights/scale against a broader test set once real traffic hits — current tuning is a manual eyeball, not a benchmark.
9. **Watch for more `&&`-style entity corruption** if this widget grows — whatever's converting bare `&` to `&#038;` in the save/render pipeline (likely WordPress's own `wptexturize`/`convert_chars`) isn't identified precisely, just worked around at the one spot that hit it.
10. **`og:image` is 300×265** (near-square) instead of the ~1200×630 `summary_large_image` wants — still not fixed; relevant once auto-generated social share cards ship.
11. Set `rank_math_title`/`rank_math_description` on post 160 ("What is AI Sycophancy?") — currently falls back to the WP default title format; post 155 has a description set but no custom title. Both publishable by the site owner via wp-admin, or on request.
12. **pSEO moderation policy** — every score currently gets a public page by default (min. 12-char prompt, deduped by exact prompt+response+model). No profanity/abuse filter and no manual review queue exist yet. Worth revisiting once real (non-test) traffic hits the endpoint, per the existing no-PII-storage/public-by-default stance already in the ToS/Privacy Policy.
13. Calibrate/monitor pSEO dedup — `MYSAFE_PSEO_MIN_PROMPT_LENGTH` (12 chars) is a manual judgment call, not benchmarked, same caveat as the scrub-score weights.
14. ~~**mymind.chat service exemption** — coded 2026-08-13~~ — **deployed and verified live 2026-08-14**, see the Shipped entry above.

### SEO / AdSense Readiness Audit (2026-08-04)

Live-site audit (curl against `/`, `/robots.txt`, `/ads.txt`, `/sitemap_index.xml`, `/method/`) ahead of turning on real ad tags, followed by same-day implementation once droplet SSH access was provided. All items below are **deployed and verified live**, not just drafted.

* **`ads.txt` is 404.** Needed once an AdSense publisher ID exists (tracked as item 7 above, unchanged — no publisher ID yet, ad slot still a placeholder).
* **Homepage was a thin JS shell.** **Shipped**: `wordpress/homepage-how-it-works.html`, a short static "How It Works" block (3 risk-dimension cards + one lead-in sentence, deliberately terse — users come here to use the tool, not read). User pasted it live above the footer block.
* **`cdn.tailwindcss.com` in production.** **Shipped**: compiled a real production CSS file (`wordpress/mysafe-compiled.css`, 17KB minified, built via `npx tailwindcss@3` against the actual classes used site-wide, config/safelist in `wordpress/tailwind-build/`; dynamic risk-band classes like `text-emerald-400`/`bg-rose-500` explicitly safelisted since Tailwind's content scanner can't see string-concatenated class names). Deployed to `/opt/mysafe-wp/data/wp-content/mysafe-assets/mysafe-compiled.css` via direct SSH (droplet: `root@157.245.186.34`, `mysafe-wordpress`/`mysafe-mariadb` containers under `/opt/mysafe-wp`). CDN `<script>` swapped for a `<link>` to the compiled file, live, on home (page 6), `/method/` (64), `/faq/` (82), `/about-us/` (98), `/contact/` (111), and both blog posts (155, 160) — done via a `wp eval-file` regex swap (`wp-cli` turned out to already be present in the container image, just not on `$PATH` for `which`) rather than hand-pasting each page. Pre-change content of each page backed up to `/opt/mysafe-wp/backups/post-<id>-pre-tailwind-swap-<timestamp>.html` first.
* **Bug found + fixed during Tailwind verification**: both live blog posts (155, 160) were rendering the *theme's own* default post title (`<h1 class="wp-block-post-title">`) and a "Written by AnthonyM in [category]" byline above the custom dark-shell content — a duplicate, unstyled title, because the existing `body.single-post header/footer.wp-block-template-part{display:none}` rule only hides the site header/footer template parts, not the theme's separate post-title/post-meta blocks that render inside `<main>`. Fixed by adding `body.single-post .wp-block-post-title, body.single-post .wp-block-group:has(> .wp-block-post-author-name) {display:none}` to both posts' `<style>` block and to the two source `.html` files in this repo, so future posts built from the same template don't hit it.
* **No evergreen content.** **Shipped**: `docs/blog-what-is-ai-sycophancy.{md,html}` and `docs/blog-how-to-detect-ai-hallucination.{md,html}`, published live by the site owner as WordPress Posts 160 and 155 (`/what-is-ai-sycophancy/`, `/how-to-detect-an-ai-hallucination/`) — **Posts, not Pages**, so they pick up the generic `body.single-post` class (the dark-shell hide-chrome trick applies to every future post automatically) plus native category/RSS/`post-sitemap.xml`.
* **Blog index + footer links — shipped (2026-08-04)**: new WP Page `/blog/` (id 173, created via `wp post create`), Custom HTML block fetching `/wp-json/wp/v2/posts` client-side and rendering post cards (`wordpress/blog-index.html`) — no new backend code, matches the existing stats-widget pattern of hitting a REST endpoint from a Custom HTML block. **Gotcha hit**: the page was first created via `wp post create` with raw `post_content`, which (unlike content pasted through the wp-admin block editor) isn't wrapped in `<!-- wp:html -->...<!-- /wp:html -->` Gutenberg block-comment delimiters — without that wrapper, WordPress's classic `wpautop` content filter ran on it and injected stray `<p>`/`<br>` tags *inside the inline `<script>` block*, throwing `SyntaxError: Unexpected token '<'` and silently killing the whole script (same failure shape as the `&&`-entity bug from 2026-08-03, different root cause). Fixed by wrapping the pasted content in the `wp:html` block-comment markers before writing it via `wp post update`. Also set `post_excerpt` explicitly on both posts (155, 160) after noticing WordPress's auto-generated excerpt — used by the blog index cards — was stripping tags from the *entire* page markup including the header nav, producing garbled card text; and set `rank_math_title`/`rank_math_description` on the new `/blog/` page (it had none, since RankMath never got a chance to run against it in wp-admin). "Blog" added to the footer nav on home, `/method/`, `/faq/`, `/about-us/`, `/contact/`, and both posts, plus the pSEO score-page template below.
* **pSEO score pages — shipped and verified live (2026-08-04)**: `wordpress/mu-plugins/mysafe-pseo.php`, deployed to `/opt/mysafe-wp/data/wp-content/mu-plugins/`. New custom table `{prefix}mysafe_score_pages` (table prefix on this install is `_aaba85`, **not** `wp_` — checked live before naming anything, code uses `$wpdb->prefix` throughout rather than hardcoding). Every successful `/score` call now also publishes a permanent page at `/score/{model}-{prompt-slug}-{hash8}/` (hooked into `mysafe-scoring.php` right after the existing `mysafe_stats_record_run()` call, same `function_exists()` guard pattern), unless the prompt is under `MYSAFE_PSEO_MIN_PROMPT_LENGTH` (12 chars, a judgment call) or is an exact duplicate of an existing model+prompt+response (deduped via a unique `prompt_hash` column, which reuses the existing slug instead of minting a near-duplicate page — a real risk at this scale, flagged as a concern in the 2026-08-04 audit's original pSEO writeup). Rendering bypasses WP's normal template/RankMath pipeline entirely (raw `template_redirect` + `exit`), which sidesteps the duplicate-`<title>`/meta-tag failure mode from Section 4 by construction rather than by care. Paginated XML sitemap (`/score-sitemap-index.xml` + `/score-sitemap-N.xml`, 45,000 URLs/file) added to `robots.txt` via the `robots_txt` filter, alongside RankMath's own `sitemap_index.xml`.
  - **Two bugs caught and fixed during live verification**: (1) `/score-sitemap-index.xml` came back a WordPress 301 to `.../.xml/` — `redirect_canonical()` (hooked on `template_redirect` at the default priority 10) doesn't recognize extensionless-looking custom endpoints and tries to "fix" them with a trailing slash; fixed by registering this plugin's `template_redirect` handler at priority `0` so it renders and `exit`s first. (2) the per-page sitemap's `<loc>` URLs came out as `.../score/http://apertus-.../` — `esc_url()` was called on the bare slug fragment instead of the assembled full URL, and `esc_url()` "fixes" what looks like a schemeless host by injecting `http://` into it; fixed by building the full URL string first, then escaping once.
  - Verified end-to-end against the live endpoint: real `/score` POST returned a `score_page_url`, the generated page rendered correctly (200, correct title/description/canonical/JSON-LD, matches site's dark brand shell, screenshot-verified), a repeat identical submission returned the same slug (dedup confirmed), a nonexistent slug returned a real 404, and both sitemap endpoints returned correct XML.
