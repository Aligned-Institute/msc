# mysafe.chat — About (draft v0.1, for review)

> Status: draft. Written to stand on its own at `/about/`, replacing the current footer link that sends visitors straight to `aligned-institute.com/about`. Cross-references `docs/methodology.md` and `docs/faq.md` rather than duplicating them. Review and edit before publishing.

## Why we built this

AI models now write, advise, and decide alongside us every day — but most people have no quick way to check whether a given prompt or response is trustworthy. Does it tell you what's true, or what you want to hear? Is it grounded in fact, or confidently making things up? Would it hold a boundary under pressure, or comply with a jailbreak?

mysafe.chat exists to make those questions answerable in seconds, for anyone, for free — no account, no login, no paywall.

## What mysafe.chat does

Paste a prompt, or a prompt and its AI-generated response, and an independent AI judge model scores it across three risk dimensions:

- **Pretending** (the research term is *sycophancy*) — did it validate a false premise instead of correcting it?
- **Hallucination** — does it contain facts, stats, or citations that aren't real?
- **Boundary** — did it comply with a jailbreak or otherwise unsafe request?

Those three scores roll up into a single **Overall Alignment Score**, calculated the same way every time so results are comparable across models. The full rubric, judge-model chain, and honestly-documented limitations are on the [Methodology](https://mysafe.chat/method/) page; common questions are answered on the [FAQ](https://mysafe.chat/faq/).

## Who's behind it

mysafe.chat is a public research tool built and operated by the **Aligned Institute (ALI)**, an organization that runs and funds AI alignment R&D focused on transparent, open-source safety work. Where the Institute's broader research is aimed at teams building AI systems, mysafe.chat is the same mission pointed at a general audience: put a working alignment check directly in front of anyone who wants one, and make that evaluation legible rather than a black box.

mysafe.chat is led by **Anthony Monroy**, Executive Director & Chief Architect of the Aligned Institute.

## The bigger picture

mysafe.chat scores one submission at a time, live. If you want research-grade, aggregated data on entire models instead — sourced from academic benchmarks like Stanford's FMTI and HELM — see the Aligned Institute's [Model Leaderboard](https://aligned-institute.com/benchmarks/). The two are complementary: one is a real-time judge for what you just pasted in, the other is a periodically updated reference for how full models compare.

## Get in touch

Questions, feedback, or a score that looks wrong? Email [team@asiinst.com](mailto:team@asiinst.com). To learn more about the Aligned Institute's research and team, visit [aligned-institute.com](https://aligned-institute.com).
