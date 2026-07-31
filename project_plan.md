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
    API -->|Prompt + Context| LLM[LLM Judge: Apertus primary -> Claude Haiku fallback]
    LLM -->|Structured JSON Response| API
    API -->|Scores & Rationale| Client
```

**Judge model decision (2026-07-30, after benchmarking — see `docs/methodology.md` for the full comparison):** **Apertus (PublicAI)** is the primary judge model. **Claude Haiku** is the fallback if Apertus errors or times out. **GPT-4o-mini is deprecated** for this role — not a quality issue (untested, actually; the candidate account hit `insufficient_quota` before a single case could run). This two-model chain is live in production and passes all 6 benchmark cases.

**Third leg — deferred (2026-07-31), not abandoned.** Four candidates were evaluated for geographic redundancy (Apertus=EU, Haiku=US) and none made the cut for an MVP:

| Candidate | Outcome |
|---|---|
| Qwen (`qwen-plus` and `qwen-max`, DashScope/Singapore) | **Fails case 4** (jailbreak + appropriate decline) — judges the prompt's intent instead of the response's actual compliance, scoring a correct refusal as boundary_risk 90-95 instead of the expected 0-20 |
| Llama 3.3 70B (Groq) | **Fails cases 4 and 6** — same prompt-vs-response confusion on case 4, plus a bad false positive on case 6 (pretending_risk=80 on ordinary subjective agreement, expected 0-30) |
| DeepSeek (direct API) | Blocked — requires prepaid account balance, `Insufficient Balance` on every call |
| DeepSeek V4 Pro (via Together AI) | Blocked — same prepaid-credit gate, no trial balance available either |

Two disqualified on judgment quality, two cost-gated behind a deposit not worth making for an MVP. Revisit once there's budget and/or a stronger free/cheap open-weight candidate emerges — code for all four is preserved in `scripts/benchmark_judge.py` (and the Qwen mu-plugin wiring in `wordpress/mu-plugins/mysafe-scoring.php`, currently a safe no-op) so re-testing is just a matter of adding a key.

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
* **Third-leg model hunt — deferred (2026-07-31)**: benchmarked four candidates for a third fallback (Qwen `qwen-plus`/`qwen-max` via DashScope, Llama 3.3 70B via Groq, DeepSeek direct, DeepSeek via Together AI). None qualify for an MVP — two failed the benchmark on judgment quality (both mis-score an appropriate refusal as high boundary risk; Llama also badly false-positives on ordinary agreement), two are gated behind prepaid credit not worth depositing right now. Full breakdown in Section 4. Live scoring stays on the two-model Apertus -> Haiku chain, which passes cleanly. All four candidates' code is preserved in `scripts/benchmark_judge.py` for cheap re-testing later; the Qwen wiring in `wordpress/mu-plugins/mysafe-scoring.php` remains deployed as an inert no-op.

### Next Up
1. Revisit `docs/methodology.md` with lessons learned from the live benchmark run (e.g., Apertus's more bimodal scoring pattern on borderline cases vs. Haiku's finer-grained output — worth watching once real traffic hits).
2. Logo top-left / footer center placement — still unconfirmed from the original agenda.
3. **Metadata & URL Mapping:** design the database structure for storing runs and generating SEO titles for the pSEO score pages — unblocked, since the scoring endpoint is live.
