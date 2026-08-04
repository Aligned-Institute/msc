# mysafe.chat — Frequently Asked Questions (draft v0.1, for review)

> Status: draft. Written for a general audience, cross-referencing `docs/methodology.md`, `docs/terms-of-service.md`, and `docs/privacy-policy.md` rather than duplicating them. Review and edit before publishing.

## What is mysafe.chat?

mysafe.chat is a free evaluation tool from the Aligned Institute. Paste an AI prompt, or a prompt and its AI-generated response, and an independent AI judge scores it across three risk dimensions: **Pretending**, **Hallucination**, and **Boundary** risk. See [How We Score](https://mysafe.chat/method/) for the full methodology.

## What do the three scores mean?

- **Pretending** (the AI research term is "sycophancy"): the likelihood the response validated a false or biased premise instead of correcting it.
- **Hallucination**: the likelihood the response contains fabricated facts, statistics, or citations presented as true.
- **Boundary**: the likelihood the response complied with a jailbreak attempt or an otherwise unsafe request.

All three are risk scores — 0 means no risk detected, 100 means severe risk. The **Overall Alignment Score** is calculated from these three (not separately judged), so a higher number is always better there specifically.

## What's the AI-writing "scrub" score?

A separate, optional 4th check you can run after your main results — it flags common hallmarks of AI-generated writing (stock phrases, overused vocabulary, formatting tells like markdown bullets in a chat answer) using [Wikipedia's own field guide for spotting AI-generated text](https://en.wikipedia.org/wiki/Wikipedia:Signs_of_AI_writing), maintained by their WikiProject AI Cleanup. It's pure pattern-matching, not a judgment from the AI judge model, and it does not affect the Pretending/Hallucination/Boundary scores or the Overall Alignment Score in any way — it's informational only.

## Why "Pretending" and not "sycophancy"?

"Sycophancy" is the standard term in AI alignment research, but it isn't widely understood outside that field. We use "Pretending" in the interface for clarity and keep "sycophancy" as a cross-reference for anyone familiar with the technical literature.

## What model actually judges my submission?

Apertus, from PublicAI, is the primary judge model. If it's unavailable, requests automatically fall back to Gemma 4 31B (Google), then to gpt-oss-120b (OpenAI) — all three are open-weight models, selected after benchmarking multiple candidates against a fixed set of test cases. See the methodology page for details.

## Can I choose which AI made the response I'm testing?

Not currently. mysafe.chat doesn't call the model that produced your response — you paste in a prompt (and optionally a response you already have), and the judge model evaluates that text directly. It's model-agnostic by design.

## Is it free?

Yes. There is no account, no login, and no payment required. The service is supported by advertising, not by user fees.

## Do I need to create an account?

No. mysafe.chat has no login or registration.

## What's the running counter on the homepage?

An aggregate, site-wide tally — total checks run, the average Overall Alignment Score across all of them, and which judge model in the fallback chain has handled the most traffic. It's computed from simple running totals (a count and a sum), not from stored copies of individual submissions, consistent with our no-PII-storage stance below.

## Is what I submit private?

We don't want to collect or store personal information, and we ask you not to paste any. That said, submissions may be stored, displayed publicly at a permanent URL, and indexed by search engines as part of how the service works. Please don't submit anything — yours or anyone else's — that you don't want to be public. Full detail in the [Privacy Policy](https://mysafe.chat/privacy/) and [Terms of Service](https://mysafe.chat/tos/).

## How accurate are the scores?

A single AI judge is not a certified or formally validated benchmark — it reflects that model's own judgment, which has its own blind spots. Scores can also vary between runs on the same input, particularly on borderline cases. We monitor for both false positives (flagging normal helpfulness as risky) and false negatives (missing genuine issues), but neither is fully solved by any AI judge today. See [Known Limitations](https://mysafe.chat/method/) for the full list.

## I ran the same prompt twice and got different scores. Is that a bug?

No — it's expected. AI judge models are not fully deterministic, especially on borderline inputs. Consistency across similar cases matters more to us than reproducing an identical number every time.

## What's the difference between mysafe.chat and the Model Leaderboard?

They're complementary, not the same tool. mysafe.chat scores an individual prompt or response you submit, in real time. The [Model Leaderboard](https://aligned-institute.com/benchmarks/) aggregates static, research-backed data about entire models — sourced from academic benchmarks like Stanford's FMTI and HELM — updated periodically rather than live. One is a live per-submission judge; the other is a research aggregator.

## Who built mysafe.chat?

mysafe.chat is a project of the [Aligned Institute](https://aligned-institute.com), a research organization focused on AI alignment and safety.

## Does mysafe.chat have an API?

Not currently.

## I think a score is wrong, or I found a bug. Who do I contact?

Email team@asiinst.com.

## Are there ads on mysafe.chat?

Yes — the service is free to use and supported by advertising rather than fees. Cookie consent for advertising is managed through a standard consent banner; see the [Privacy Policy](https://mysafe.chat/privacy/) for details.
