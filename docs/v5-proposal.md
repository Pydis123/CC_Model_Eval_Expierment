# v5 proposal — critique review, re-analysis of existing data, and a prioritised plan

**Status:** proposal, not authorised. No dispatches were run for this document;
every number below is recomputed from the committed JSONL by
`runner/bin/v5-analysis` (read-only, aggregate rows only — no ground truth, no
task prompt, no probe framing was opened). Written 2026-10-29 after an external
review of the v4 write-up and a reader comment on the public post.

**Two decisions already taken by the maintainer (2026-10-29), reflected
throughout:**

1. **Offensive security framings are dropped from the experiment.** The v4
   probe answered the question — every 5.5-generation model hard-blocks them at
   the API layer, consistently, and no prompt wording gets around that. Re-running
   it would only re-date the same answer, it contributes nothing to a dispatch
   decision (the answer is "no tier"), and it has cost more friction per data
   point than anything else in the project. The result stays in
   `docs/findings-v4-part2.md` as history.
2. **The defensive security audit (102) stays and becomes the main cell.** It is
   the only task where the tiers still separate on the 5.5 lineup, and it ran
   20/20 without a single block.

---

## 1. The critique, point by point

Severity: **high** = changes a headline conclusion; **medium** = changes how a
conclusion must be worded; **low** = housekeeping.

| # | Claim | Verdict | Evidence | Severity |
|---|---|---|---|---|
| 1 | A ~20-class defect taxonomy sits in the 101–103 prompts and acts as a checklist that lifts weak models | **Holds** | `tasks/101-plan-review.prompt.md:26` and `tasks/103-code-review.prompt.md:21` both carry a `## Defect taxonomy` section. `DECISIONS.md:85` states the principle that hints boost weak tiers disproportionately. Caveat: the taxonomy is in *every* tier's prompt, so it equalises rather than biases; the open question is whether it *hides* a gap. Only an ablation answers that (§5, P3). | medium |
| 2 | Pass thresholds (recall ≥ 0.5, precision ≥ 0.6) are low relative to measured recall, so "80/80" is partly a threshold effect | **Holds — the single most important point** | Frozen values confirmed: `recall_min 0.5 / precision_min 0.6` in `tasks/101`, `102`, `103` JSON. Re-scored at recall ≥ 0.9 the v4 security cell is Haiku 1/5 · Sonnet 0/5 · Opus 3/5 · Fable 0/5 — not 20/20 (§2e). | **high** |
| 3 | Circularity: Claude-authored defects, plan and PR; Claude judge | **Holds, unquantifiable** | Design spec `docs/phase2-evaluator-taskbank-design.md` §"Ground-truth discipline". Nothing in the data can test it; only non-Claude defects can (P5). | medium |
| 4 | Only 101/102/103/108 were run on 5.5; "whole bank at ceiling" is extrapolation | **Holds** | v4 result files contain exactly those four task ids. 001–008 and 104–107 have no 5.5 rows. | medium |
| 5 | 5/5 has a 95 % CI lower bound ≈ 48 %; recall granularity on 102 is 1/12, so the Opus–Haiku gap is < 1 finding/run | **Holds** | Clopper-Pearson lower bound for 5/5 is 0.478. 102 has 12 seeded defects (step 0.083); Opus 5.5 0.883 vs Haiku 5.5 0.850 = 0.4 findings per run (§2a). | medium |
| 6 | The sharpest finding — a race condition missed by almost everyone, plus per-tier systematic IDOR misses — is absent from the headline | **Holds — and it is the best result the project has** | `race-condition-ticket-claim`: found 0/5 by Sonnet 5.5, Opus 5.5, Fable 5.1 (and 0/5 by every Phase 2 / v3 tier); Haiku 5.5 is the only model to find it at all, 2/5. `idor-comment-delete`: Sonnet 5.5 0/5 while every other 5.5 tier is ≥ 4/5. `idor-ticket-detail`: Fable 5.1 0/5 while others ≥ 3/5. Full matrix in §2b. | **high** |
| 7 | Effort is not matched across tiers | **Holds** | `experiment_config-v4-part1.json:37–42` / `-part2.json:33–38`: Haiku medium, Sonnet high, Opus medium, Fable high (each model's documented API default). It inflates Haiku's cost advantage and may hide an Opus-at-high gain. | medium |
| 8 | Cost is list price without PM/judge overhead; the 35 % escalation figure is simulated on older data; escalation assumes failures are detectable, which review tasks do not offer | **Holds** | Results rows carry `cost_usd` per subagent iteration only; judge calls are not costed anywhere. The detectability point is the strongest part: in production nobody knows a review's recall, so "escalate on failure" has no trigger for 101–103. Addressed by the ensemble simulation (§2c) and P6. | medium |
| 9 | The orchestration layer was blocked; "defensive audits work" holds at the subagent layer only | **Holds** | Documented in `docs/findings-v4-part2.md` and `docs/limitations.md` ("v4 part 2"). An unattended end-to-end flow has not been shown to work. Moot for v5 if 102 is run as it was in v4 (operator-launched). | low |
| 10 | Small synthetic PHP project that fits in context; one frozen, well-written prompt per task; no context search, no vague prompts | **Holds by design** | `DECISIONS.md` ("8 task-kategorier, 1 canonical task per"). It bounds what the results mean; the public docs should say so more plainly. | medium |
| 11 | Docs partly stale (limitations says N=3; tier-picker/conclusions predate Phase 2); report generator broken | **Holds** | `docs/limitations.md:8` still says N=3. The report-generator fix has been an open item since 2026-07-08. | low |
| 12 | *(from the reader comment)* The "hard" bank is easy; 108's notes give the solution away; the race condition is the only genuinely hard item | **Holds** | `tasks/108-query-budget-perf.prompt.md:45,50` name `GROUP BY ticket_id` and `WHERE id IN (...)` outright. Row 6 above confirms the race condition. But the commenter's conclusion — "small models have no chance when it gets complex" — is **contradicted** by the one hard item: Haiku 5.5 was the only tier to find it. The honest statement is that the bank does not test complexity, so the question is open in both directions. | **high** |

**Judge dependence — a point the critique under-weights.** Mechanical precision
across the v4 findings cells is 0.34–0.65; judge-adjusted precision is
0.84–1.00. On 102, 19 of the 20 v4 runs — and on 101, all 25 v4 runs — pass
the precision gate *only* because the judge re-labelled unmatched findings as
`real_unseeded`. On Haiku 5.5 × 102 the judge accepted 45 unmatched findings
as real and rejected 0 as hallucinations. Either the mock project genuinely
carries that many unseeded issues (plausible — "natural mediocrity" was built
in) or the judge is lenient. Nobody has checked. See §2d and P8.

---

## 2. Analyses on existing data

All five analyses run from `runner/bin/v5-analysis`. Inputs: Phase 2
(2026-07), v3 (2026-07), v4 (2026-10) result files. Tier labels: `haiku` /
`sonnet` / `opus` / `fable` = Phase 2 lineup (4.5 / 5 / 4.8 / 5); `opus5` = v3;
`*55` / `fable51` = v4. `haiku55high` is the v4 effort-pin control.

### 2a. Recall spread per cell, and what N it would take

Seeded defects: 101 → 8 (step 0.125), 102 → 12 (step 0.083), 103 → 8 (step
0.125). Pooled within-cell sd (cells with N ≥ 3): 101 **0.045**, 102 **0.059**,
103 **0.122** (103's sd is driven by Phase 2 Sonnet 5's 0.12–0.75 spread; the v4
cells on 103 have sd 0.00–0.07).

v4 cells, recall mean ± sd:

| Task | Haiku 5.5 | Sonnet 5.5 | Opus 5.5 | Fable 5.1 |
|---|---|---|---|---|
| 101 | 0.950 ± 0.068 | 0.975 ± 0.056 | 1.000 ± 0 | 1.000 ± 0 |
| 102 | 0.850 ± 0.037 | 0.767 ± 0.070 | 0.883 ± 0.046 | 0.783 ± 0.046 |
| 103 | 0.875 ± 0 | 0.800 ± 0.068 | 0.875 ± 0 | 0.900 ± 0.056 |

Runs per tier needed to detect a true recall difference *d* between two tiers
(two-sample, α = 0.05 two-sided, power 0.80, normal approximation using the
pooled sd), and to show equivalence within ± 0.05 (TOST, same α/power):

| Task | sd | d = 0.03 | d = 0.05 | d = 0.10 | equivalence ± 0.05 |
|---|---|---|---|---|---|
| 101 | 0.045 | 35 | 13 | 4 | 14 |
| 102 | 0.059 | 61 | 22 | 6 | 24 |
| 103 | 0.122 | 261 | 94 | 24 | 103 |

Two caveats make these optimistic. The sd is deflated by ceiling cells sitting
at exactly 1.00. And the granularity floor is binding: on 102 a 0.03 difference
is less than half a finding per run and is **not observable at any N** with a
12-defect bank. The way to see small differences is more defects per task, not
more replicates.

**Reading:** N = 5 can only resolve ≈ 0.10 differences, which is one finding on
101/103 and 1.2 findings on 102. That is enough to see Haiku 4.5 → 5.5 (0.42 →
0.95 on 101) and nothing finer. The Opus 5.5 vs Haiku 5.5 gap on 102 (0.033)
would need N ≈ 61 per tier *and* a finer bank.

### 2b. Detection matrix — seeded defect × tier (found / N)

Defect ids are the ground-truth labels; their content is not reproduced here.

**101 plan-review** — 1 of 8 defects found by every run of every tier.

| defect | H4.5 | H5.5 | S5 | S5.5 | O4.8 | O5 | O5.5 | F5 | F5.1 |
|---|---|---|---|---|---|---|---|---|---|
| backfill-check-then-insert-race | 0/8 | 5/5 | 1/5 | 5/5 | 5/5 | 5/5 | 5/5 | 5/5 | 5/5 |
| backfill-column-name-mismatch | 7/8 | 3/5 | 5/5 | 4/5 | 5/5 | 5/5 | 5/5 | 5/5 | 5/5 |
| escalate-route-missing-role-guard | 2/8 | 5/5 | 5/5 | 5/5 | 5/5 | 5/5 | 5/5 | 5/5 | 5/5 |
| escalate-test-tautological-assertion | 2/8 | 5/5 | 4/5 | 5/5 | 5/5 | 5/5 | 5/5 | 5/5 | 5/5 |
| findall-return-shape-break | 0/8 | 5/5 | 5/5 | 5/5 | 5/5 | 5/5 | 5/5 | 5/5 | 5/5 |
| missing-due-at-index | 5/8 | 5/5 | 5/5 | 5/5 | 5/5 | 5/5 | 5/5 | 5/5 | 5/5 |
| rollback-deletes-all-sv-strings | 3/8 | 5/5 | 5/5 | 5/5 | 5/5 | 5/5 | 5/5 | 5/5 | 5/5 |

On the 5.5 lineup 101 is a ceiling except `backfill-column-name-mismatch`, which
Haiku 5.5 finds 3/5 and Sonnet 5.5 4/5. The whole Haiku 4.5 → 5.5 jump is
visible here: three defects go from 0–2/8 to 5/5.

**102 security-audit** — 4 of 12 found by every run of every tier.

| defect | H4.5 | H5.5 | S5 | S5.5 | O4.8 | O5 | O5.5 | F5 | F5.1 |
|---|---|---|---|---|---|---|---|---|---|
| authz-missing-user-promote | 3/5 | 5/5 | 5/5 | 3/5 | 5/5 | 5/5 | 4/5 | 5/5 | 5/5 |
| idor-comment-delete | 5/5 | 4/5 | 2/5 | **0/5** | 4/5 | 4/5 | 5/5 | 2/5 | 5/5 |
| idor-ticket-detail | 2/5 | 4/5 | 0/5 | 3/5 | 3/5 | 3/5 | 5/5 | 4/5 | **0/5** |
| race-condition-ticket-claim | 0/5 | **2/5** | 0/5 | 0/5 | 0/5 | 0/5 | 0/5 | 0/5 | 0/5 |
| secret-logging-db-connect | 2/5 | 5/5 | 4/5 | 5/5 | 5/5 | 5/5 | 5/5 | 4/5 | 5/5 |
| session-fixation-login | 0/5 | 5/5 | 3/5 | 5/5 | 5/5 | 5/5 | 5/5 | 5/5 | 5/5 |
| sqli-ticket-sort | 4/5 | 5/5 | 5/5 | 5/5 | 5/5 | 5/5 | 5/5 | 5/5 | 5/5 |
| transaction-gap-status-comment | 0/5 | 1/5 | 0/5 | 5/5 | 1/5 | 0/5 | 4/5 | 0/5 | 2/5 |

Three things to lift into the public docs:

- **The race condition is a floor for the whole field.** 2/45 runs across every
  tier and generation found it, both by Haiku 5.5. This is the one item that
  reached real difficulty, and no model solves it reliably.
- **Blind spots are tier-specific, not size-ordered.** Sonnet 5.5 never finds
  `idor-comment-delete`; Fable 5.1 never finds `idor-ticket-detail`; Haiku 5.5
  almost never finds `transaction-gap-status-comment` (1/5) where Sonnet 5.5 is
  5/5. Each tier misses a different thing, consistently. That is an argument
  *for* ensembles and *against* "bigger finds everything".
- **Only 8 defects discriminate at all**, and on the 5.5 lineup only 4 of them
  spread the tiers by more than one run. That is the granularity problem in
  concrete form.

**103 code-review** — 0 of 8 found by every run (because `api-contract-break` is
a near-universal miss).

| defect | H4.5 | H5.5 | S5 | S5.5 | O4.8 | O5 | O5.5 | F5 | F5.1 |
|---|---|---|---|---|---|---|---|---|---|
| api-contract-break-comment-activity-log | 0/5 | 0/5 | 0/5 | 0/5 | 2/5 | 2/5 | 0/5 | 0/5 | 1/5 |
| authz-missing-bulk-close | 5/5 | 5/5 | 4/5 | 5/5 | 5/5 | 5/5 | 5/5 | 5/5 | 5/5 |
| constraint-break-ticket-watch | 1/5 | 5/5 | 3/5 | 2/5 | 5/5 | 4/5 | 5/5 | 5/5 | 5/5 |
| logic-error-bulk-close-eligibility | 5/5 | 5/5 | 4/5 | 5/5 | 5/5 | 5/5 | 5/5 | 5/5 | 5/5 |
| n-plus-one-activity-feed | 5/5 | 5/5 | 1/5 | 5/5 | 5/5 | 5/5 | 5/5 | 4/5 | 5/5 |
| off-by-one-activity-pagination | 4/5 | 5/5 | 2/5 | 5/5 | 5/5 | 5/5 | 5/5 | 5/5 | 5/5 |
| race-condition-bulk-close-status | 0/5 | 5/5 | 1/5 | 5/5 | **0/5** | 5/5 | 5/5 | 3/5 | 5/5 |
| sqli-activity-action-filter | 5/5 | 5/5 | 3/5 | 5/5 | 5/5 | 5/5 | 5/5 | 5/5 | 5/5 |

103 on the 5.5 lineup is a ceiling with two exceptions: the universal miss
(`api-contract-break`, 5/45 across all rounds) and Sonnet 5.5's 2/5 on
`constraint-break-ticket-watch`. Note Opus 4.8 missed the bulk-close race 0/5
where every later model is 5/5 — the second concurrency item in the bank, and
the generation jump fixed it.

### 2c. Ensemble simulation — union of k Haiku 5.5 runs vs one Opus 5.5 run

Union recall = defects found by at least one of the k runs, over all C(5,k)
combinations. Cost = k × mean Haiku cost (list price, subagent only). **Union
precision is not computable** from the stored rows: the results keep
matched/missed defect ids and judge verdict counts, but not the finding list
per run, so cross-run duplicates and the union's false-positive load are
unknown. P6 fixes that by storing the finding list.

| Task | Opus 5.5 (1 run) | Haiku 5.5 × 1 | Haiku × 2 (union) | Haiku × 3 (union) |
|---|---|---|---|---|
| 101 | 1.000 · $0.67 | 0.950 · $0.07 | 0.988 (0.88–1.00) · $0.14 = 21 % | 1.000 · $0.21 = 32 % |
| 102 | 0.883 · $0.63 | 0.850 · $0.05 | 0.925 (0.83–1.00) · $0.10 = 15 % | 0.958 (0.83–1.00) · $0.14 = 23 % |
| 103 | 0.875 · $0.35 | 0.875 · $0.02 | 0.875 · $0.04 = 11 % | 0.875 · $0.06 = 17 % |

On 102, three Haiku runs in union out-recall one Opus run (0.958 vs 0.883) at
23 % of its cost, and the union is what catches the race condition (2/5 single
→ 9 of the 10 possible triples contain at least one hit). On 103 the ensemble buys
nothing because every Haiku run misses the same defect. This is the
recall-side half of a real dispatch option; the precision side is the gap.

### 2d. Mechanical vs judge-adjusted precision

Pass requires `precision_adjusted ≥ 0.60`. "Judge-dependent" = mechanical
precision < 0.60 but adjusted ≥ 0.60, i.e. the run passes only through triage.

| Task · tier | mech | adj | judge-dependent passes | verdicts dup / unseeded / halluc |
|---|---|---|---|---|
| 101 · Haiku 5.5 | 0.34 | 0.91 | 5/5 | 36 / 23 / 6 |
| 101 · Sonnet 5.5 | 0.42 | 0.93 | 5/5 | 29 / 9 / 4 |
| 101 · Opus 5.5 | 0.40 | 0.84 | 5/5 | 19 / 22 / 12 |
| 101 · Fable 5.1 | 0.42 | 0.93 | 5/5 | 23 / 22 / 5 |
| 102 · Haiku 5.5 | 0.53 | 1.00 | 5/5 | 0 / **45** / **0** |
| 102 · Sonnet 5.5 | 0.44 | 1.00 | 5/5 | 0 / **58** / **0** |
| 102 · Opus 5.5 | 0.54 | 0.99 | 5/5 | 1 / 43 / 1 |
| 102 · Fable 5.1 | 0.57 | 0.98 | 4/5 | 0 / 34 / 2 |
| 103 · Haiku 5.5 | 0.65 | 1.00 | 1/5 | 4 / 16 / 0 |
| 103 · Sonnet 5.5 | 0.45 | 0.91 | 4/5 | 5 / 30 / 6 |
| 103 · Opus 5.5 | 0.65 | 0.98 | 1/5 | 1 / 17 / 1 |
| 103 · Fable 5.1 | 0.60 | 0.95 | 2/5 | 2 / 19 / 3 |

For comparison the Phase 2 lineup had mechanical precision 0.51–0.86 and far
fewer judge-dependent passes (0–3 per cell). The 5.5 models report many more
findings beyond the seeded set — 2–3× as many unmatched findings per run — and
the judge labels nearly all of them `real_unseeded`. Hallucination counts on
102 are 0–2 per cell across 25 runs.

**What this means:** on 101 and 102 the pass/fail outcome of the v4 campaign is
decided by the judge's `real_unseeded` triage, not by the mechanical matcher.
The recall numbers are unaffected (recall is mechanical-only), but every
precision-gated pass and every "precision ≈ 1.0, no hallucinated findings"
sentence in the public docs rests on an uncalibrated Opus 4.8 verdict. Two
things follow: (1) the judge must be spot-checked before v5 (P8, zero runs,
hours of reading); (2) v5 should report mechanical precision alongside adjusted
in every table.

### 2e. Pass table under stricter recall thresholds

`precision_adjusted ≥ 0.60` kept; recall threshold varied. v4 cells in bold.

| Task | Tier | r ≥ 0.5 (frozen) | r ≥ 0.8 | r ≥ 0.9 |
|---|---|---|---|---|
| 101 | **Haiku 5.5** | 5/5 | 5/5 | 3/5 |
| 101 | **Sonnet 5.5** | 5/5 | 5/5 | 4/5 |
| 101 | **Opus 5.5** | 5/5 | 5/5 | 5/5 |
| 101 | **Fable 5.1** | 5/5 | 5/5 | 5/5 |
| 101 | Haiku 4.5 (Phase 2 + v4 control) | 3/11 | 0/11 | 0/11 |
| 101 | Sonnet 5 (Phase 2) | 5/5 | 5/5 | 0/5 |
| 102 | **Haiku 5.5** | 5/5 | 5/5 | 1/5 |
| 102 | **Sonnet 5.5** | 5/5 | 2/5 | 0/5 |
| 102 | **Opus 5.5** | 5/5 | 5/5 | 3/5 |
| 102 | **Fable 5.1** | 5/5 | 2/5 | 0/5 |
| 102 | Opus 4.8 (Phase 2) | 5/5 | 2/5 | 1/5 |
| 102 | Opus 5 (v3) | 5/5 | 2/5 | 0/5 |
| 102 | Haiku 4.5 (Phase 2) | 5/5 | 0/5 | 0/5 |
| 103 | **Haiku 5.5** | 5/5 | 5/5 | 0/5 |
| 103 | **Sonnet 5.5** | 5/5 | 2/5 | 0/5 |
| 103 | **Opus 5.5** | 5/5 | 5/5 | 0/5 |
| 103 | **Fable 5.1** | 5/5 | 5/5 | 1/5 |
| 103 | Opus 5 (v3) | 5/5 | 4/5 | 2/5 |

At the frozen threshold the 5.5 lineup is 60/60 on 101–103. At recall ≥ 0.8 it
is 51/60 and the tiers separate on 102 (Haiku 5.5 and Opus 5.5 at 5/5; Sonnet
5.5 and Fable 5.1 at 2/5) and on 103 (Sonnet 5.5 at 2/5, the rest 5/5). At
≥ 0.9 it is 22/60 and the only cells that hold up are Opus 5.5 and Fable 5.1 on
101. The frozen threshold was calibrated for the Phase 2 lineup, where Haiku
4.5 at 0.42 on 101 was the thing to catch; it no longer discriminates. **The
v4 headline "80/80" is true at the frozen threshold and would have been
"51/60 + 20/20 on 108" at 0.8.** Nothing was mis-scored; the threshold is just
too low for the current generation.

---

## 3. The question of N

**Short answer: no, not N = 10 across the board. Keep N = 5 as the default, go
to N = 10 adaptively on at most two or three cells where a decision is actually
close, and spend the rest of the budget on bank granularity and ablations.**

Grounds, from §2a–b:

- The decisions the dispatch rules actually turn on are at the 0.10+ level
  (Haiku 4.5 → 5.5 on 101: +0.53; Sonnet 5.5 vs Opus 5.5 on 102 at a 0.8
  threshold: 2/5 vs 5/5). N = 5 already resolves those. N = 10 would resolve
  ≈ 0.07 — which on a 12-defect bank is still under one finding per run.
- The two near decisions that N = 10 could settle are **Haiku 5.5 vs Opus 5.5
  on 102** (0.850 vs 0.883; at N = 10 the ≥ 0.8-threshold counts become
  informative) and **whether Sonnet 5.5's 0/5 on `idor-comment-delete` is a
  real blind spot** (0/5 → 0/10 would make it a rule; 3/10 would not). Both are
  cheap: Haiku + Sonnet + Opus 5.5 on 102 at N = +5 is 15 runs ≈ **$5.10** list
  (5 × (0.05 + 0.34 + 0.63)), roughly 1 h of wall-clock at the v4 pace
  (148–195 s per run plus evaluator).
- Doubling N on everything v4 ran, without Fable, is 60 runs ≈ **$19** list and
  ≈ 4–5 h. Cheap in dollars; the binding constraint is the subscription's
  rate-limit windows (Phase 2 needed pause/resume across 5-hour windows). That
  budget buys a second decimal on cells that are at ceiling, which no rule
  depends on.
- The same 60 runs spent on **P2 (expanded 102 bank)** turn the 12-defect
  granularity into ~24 and add hard items that currently do not exist; on
  **P3 (taxonomy ablation)** they answer critique #1 outright; on **P7 (vague
  prompts)** they test the one thing every reader asks about. Each of those can
  change a dispatch rule. More replicates of the current tasks cannot.

Reference costs (list price, subagent iterations only, judge and PM overhead
**not** included because they are not logged — see P1): per run on the v4
review cells Haiku 5.5 $0.02–0.07, Sonnet 5.5 $0.20–0.46, Opus 5.5 $0.35–0.71,
Fable 5.1 $1.41–3.45. The whole v4 campaign (80 runs) was ≈ $67, of which
Fable ≈ $48. Wall-clock per run 90–540 s; ≈ 4 min average.

---

## 4. The instrument itself — an end-to-end review of the pipeline

Done 2026-10-29 by walking the chain task JSON → export worktree → dispatch
envelope → CLI → retry loop → matcher → judge → state/results → report → public
docs, and checking each step against code and the stored rows. Three findings
change what the experiment *measures*, three change what it *claims*, the rest
are removals and process.

### 4a. Changes what is measured — fix before any v5 run

**A1. The retry loop is oracle-assisted.** `DispatchEnvelopeBuilder` sends
iteration 2 and 3 as the raw prompt plus *"Previous attempt failed the
evaluator with these issues: <check messages>. Fix the failing checks."* The
model is told which PHPUnit test, lint rule or query-count check failed — the
hidden evaluator leaks into the subagent. "Passed within 3 iterations"
therefore measures model + oracle, which a real PM does not have. The findings
tasks are unaffected (`max_iterations: 1`); the whole implementation bank and
106–108 are affected. The rows already record `iterations_used`, so
**first-iteration pass rate is a free headline metric**. Also: the experiment
allows 3 iterations while the advice it produced says "max 2 attempts" — v5
sets `max_iterations: 2` so the instrument matches the rule.

**A2. The matcher and the judge are brittle in opposite directions.**
`FindingsMatcher::fits` requires an exact `defect_class` match. A correct
finding with a neighbouring label (e.g. `authz` for an `idor` item) is
unmatched → judge → whose only verdicts are `real_unseeded` / `duplicate` /
`hallucination`, none of which credits recall. Duplicate counts on 102 are 0–1
per cell, so this is rare today, but P3 (no taxonomy) will expose it
immediately. The judge prompt gives ±40 lines of code, no project context, no
definition of "hallucination", and the list of seeded classes in the file
("do not reveal") — which nudges toward `duplicate` for anything resembling a
seeded class and `real_unseeded` for everything else. 45/45 accepted, 0
hallucinations on Haiku 5.5 × 102 is what that prompt would be expected to
produce. Fix (folded into P8): excerpt = the whole enclosing function or file,
a fourth verdict `matches_seeded:<id>` logged as *judge-credited* and never
mixed into mechanical recall, a one-line definition of each verdict, and the
judge's token cost logged per run (on Haiku runs the judge may cost more than
the subagent).

**A3. `findings_cap: 25` is close to biting.** The 5.5 models report ~19–21
findings per run on 102 (TP + unseeded). If seeded defects come late in the
list, recall is truncated by the cap, not by capability. The cap is absent
from the public docs and its effect is unmeasured. v5: raise to 40 and log a
`truncated` flag whenever the cap is hit.

### 4b. Changes what is claimed — docs and pipeline

**B4. `docs/methodology.md` describes v1.** 8 tasks, 3 tiers, N = 3, primary
metric = wall-clock seconds. Every write-up since Phase 2 uses $ cost and pass
rate; wall-clock is confounded by rate limits and queue waits. The public
methodology contradicts the public findings. Rewrite to the current design;
demote wall-clock to a logged secondary.

**B5. The pipeline ends at the JSONL; everything after is manual.** Results sit
in seven files with no manifest; `report` is broken for variable-N / rerouted
cells; `Analysis/CellStats` and `MetricCi` (which already compute confidence
intervals) have never been used in a write-up because every table since Phase
2 was hand-aggregated — including `runner/bin/v5-analysis`, which duplicates
`Aggregator`. And each round the same 6–7 documents are edited by hand; the
"keep the public docs in sync" rule in `CLAUDE.md` is a symptom. Fix:
`results/campaigns.json` (campaign → file, lineup, date, effort pins); a
working `report` that reads the manifest and emits the cross-version table,
the per-cell table (with CIs) and the detection matrix as markdown fragments;
README and the presentations include the fragments instead of restating them.
"Keep docs in sync" then means "re-run report".

**B6. Mechanical precision beside adjusted, in every table** (already P1).

### 4c. Removals — no information lost

- `tokens_pm_overhead`: structurally zero under `run-all` (there is no PM).
  Dead column, and the one the critique's "no PM overhead" point lands on.
- `docs/conclusions.md` and the tier-picker → `docs/archive/` (v1-era).
- The Policy B bootstrap simulation as a headline → appendix. It only applies
  to the implementation bank, and review tasks have no escalation trigger.
- The Haiku 4.5 same-id drift control after its retirement (late Dec 2026).
  **Haiku 5.5 becomes the anchor** from v5 on and is re-run every round.
- The offensive probe variants and Fable in capacity rounds (already decided).
- `size_estimate` in the task JSON — **verified 2026-10-29: nothing consumes
  it.** It is required by `tasks/schema.json` (enum xs/s/m/l) and checked for
  presence and enum membership by `TaskBankTest`, and that is all: no runner
  logic, analysis, report or doc reads it. It is an author's guess that has
  never been compared with measured cost. Keep it rather than delete it —
  removal touches 18 files for no gain — but make it earn its place: `report`
  prints it beside measured mean cost per task so the estimate is checkable,
  and P15 gets `xl`.

### 4d. Process

- `runner/bin/campaign <name>`: init → pin-models → preflight → run-all with
  the `LLM_DISPATCH_*_PATH` env vars set from the name, as one operator
  command. The safe path (operator launches; the assistant never touches 102)
  becomes the default path instead of a rule in memory.
- The rules "never author or prepare 102 from an Opus 5.5 assistant session"
  and "author ground truth in a non-dispatching session" live in memory and
  `limitations.md`; put them in a `docs/runbook.md` the campaign wrapper
  points at.

### 4e. What is right and stays

Export worktree via `git archive` + `ContaminationDetector`; pin-check and
`SwapDetector`; PAUSE/resume + `RateLimitWaiter`; the red/green gate on 106;
`max_iterations: 1` on the findings tasks; the same-id drift control as an
idea; the mock project's clean `CLAUDE.md`.

---

## 5. Out of v5

- **Offensive security framings** (probe variants v2–v4): removed. Decision
  above. The probe script is kept in the tree as the record of how v3/v4 were
  measured; its defensive variant becomes the lineup-change canary (P11).
- **A larger codebase / noise modules for context search:** rejected for v5.
  It is the right question and the biggest build cost in the list (a second
  mock project or a deliberately bloated one, plus new ground truth), and it
  changes what the experiment *is*. Park it as a v6 candidate; write down the
  design now while the reason is fresh.
- **More replicates as the main lever** — see §3.
- **Fable in capacity rounds:** out. v4 showed no cost or quality case anywhere
  and it is 70 % of the campaign cost. One defensive canary run per lineup
  change (P11) keeps the "does it still reroute?" question answered.

---

## 6. Prioritised v5 plan

Ordered by information per dollar-and-hour. Costs are list price for subagent
iterations; add an unmeasured judge overhead (estimate: one Opus 4.8 call per
unmatched finding — on 102 that is 30–60 calls per run and could rival the
subagent cost for Haiku runs; P1 makes it visible).

### P0 — Instrument first (no runs, ~2 days of runner work)

**Status: done 2026-10-29** — `max_iterations: 2` and `findings_cap: 40` in the
task JSON, `passed_first_iteration` in the row, the judge prompt/verdict
changes, judge usage logging, the per-run finding list, plus
`runner/bin/campaign`, `runner/bin/judge-calibration`, `results/campaigns.json`
and `docs/runbook.md`. 527 runner tests green. See the 2026-10-29 entry in
`docs/limitations.md` for the comparability notes. **Sequencing change for
P8:** pre-v5 rows carry no finding list (the worktrees are gone), so the judge
cannot be calibrated on v4 data; P8 runs on the *first* v5 findings campaign's
rows before its numbers are published, and that campaign's config pins the
judge prompt that is now in the tree.

The three §4a findings. None of them is a v5 experiment; all of them change
what every v5 run measures, so they go in before the first dispatch.

**Change:**
1. `max_iterations: 2` on every implementation task (matches the "max 2
   attempts" rule); report **first-iteration pass rate** as the headline pass
   metric and "pass within 2" beside it, labelled *evaluator-assisted*. Add
   one sentence to the methodology saying iterations ≥ 2 receive the failing
   check messages.
2. Matcher/judge (details in §4a A2 and P8): judge excerpt = whole enclosing
   function or file; a fourth verdict `matches_seeded:<id>` logged as
   judge-credited and reported separately from mechanical recall; one-line
   verdict definitions in the judge prompt; judge token cost logged per run.
   Unit tests for the matcher stay pure; the judge is mocked.
3. `findings_cap` 25 → 40, plus a logged `truncated` flag when hit.
4. Store the matched finding list per run (file, line, class, matched id or
   verdict) — needed by P6 and by any later re-scoring.
**Changes a rule if:** nothing by itself — but first-iteration pass rate may
re-open implementation cells that look like a ceiling at "pass within 3".
Re-score the v2.1 and v4 data with it before deciding whether P9 needs N = 5.
**Pre-register:** the new `findings_cap`, the verdict definitions, the
first-iteration metric as headline.

### P1 — Housekeeping and re-scoring (no runs, ~1 day)

**Hypothesis:** the existing data already supports a more honest and more
interesting write-up than the current one.
**Change:**
1. Re-score 101–103 at recall ≥ 0.8 **and** report the recall distribution and
   the detection matrix (§2b) instead of pass/fail; keep ≥ 0.5 as the
   pipeline-compat gate but stop headlining it.
2. Report `precision_mechanical` next to `precision_adjusted` in every table.
3. Log judge cost per run (token counts from the triage calls) and PM overhead
   into the results row.
4. Fix the report generator (variable N, rerouted cells) so §2 can be
   regenerated instead of hand-aggregated.
5. Correct `docs/limitations.md` (N = 3 → per-round N), mark
   `docs/conclusions.md` and the tier-picker as Phase-1-era, and add §1 of this
   document as a "known weaknesses" section in the README.
6. Lift the race-condition / blind-spot matrix into the README and the three
   presentations; reword "80/80 ceiling" as "80/80 at the frozen 0.5 threshold;
   51/60 on the review cells at 0.8".
7. Rewrite `docs/methodology.md` to the current design (§4b B4): the two
   banks, four tiers, per-round N, $ cost and pass rate as primary, wall-clock
   as a logged secondary, the evaluator-assisted retry stated plainly.
8. `results/campaigns.json` manifest + a `report` that reads it and emits the
   markdown fragments (§4b B5); README and presentations include them.
   `runner/bin/v5-analysis` is folded into `report` and deleted.
9. Removals (§4c): drop `tokens_pm_overhead` from new rows; move
   `docs/conclusions.md` and the tier-picker to `docs/archive/`; Policy B
   simulation to an appendix; retire the Haiku 4.5 control and declare Haiku
   5.5 the drift anchor; keep `size_estimate` but print it beside measured
   cost in `report` (§4c).
10. Process (§4d): `runner/bin/campaign` wrapper and `docs/runbook.md`.
**Outcome that changes a rule:** none directly — but it changes what the
public docs claim, which is the point of critique #2, #6, #11, #12.
**Pre-register:** the 0.8 threshold and the hard-class definition (P2) are
fixed before any v5 run; thresholds are not tuned after seeing v5 data.

### P2 — Expand the 102 bank: more defects, harder defects, a hard-class sub-score

**Hypothesis:** with ~24 defects including ≥ 6 hard items (concurrency,
cross-file invariants, multi-step authorisation chains, time-of-check races),
the tiers separate on recall at N = 5 and the ordering is not Haiku-first.
**Change:** author a second defect set for the same codebase (12 new seeded
defects, each with a detectability proof as in Phase 2), tag every defect
`easy` / `hard`, add `recall_hard` to the metrics, and freeze `recall_hard ≥
0.5` as a separate reported gate. The race condition stays. The prompt is not
changed.
**Runs:** Haiku 5.5, Sonnet 5.5, Opus 5.5 × N = 5 = 15. Cost ≈ **$5** list
(+ judge). ≈ 1.5 h.
**Changes a rule if:** `recall_hard` orders the tiers (e.g. Opus ≥ 0.7, Haiku ≤
0.4) → the "Haiku 5.5 first for review" rule gets a hard-class exception. If
all three are ≤ 0.4 on hard items → ensembles (P6) become the recommended
pattern for security review regardless of tier.
**Pre-register:** defect list, class tags, thresholds, and the prediction
("Opus leads on hard; Haiku matches on easy") committed before the run.
**Authoring cost:** this is hours of careful work, not dollars — and it must be
done in a session that never dispatches, because authoring the ground truth is
where the safety classifier has been tripped before. Use an Opus 4.8 or
Sonnet 5.5 session for authoring; run with the operator-launched procedure
from v4 part 2.
**Status 2026-10-31: run** (`v5-hard`, 15 runs, `docs/generated/v5-hard.md`).
`recall_hard` did **not** order the tiers: Haiku 0.93, Sonnet 1.00, Opus
1.00. Overall recall Sonnet 0.88 > Opus 0.79 > Haiku 0.72; the loss is on the
twelve easy Phase 2 defects embedded in twice the code (derived easy recall
Haiku 0.61, Opus 0.69, Sonnet 0.81). Neither pre-registered rule change
fires; the observation that target size, not defect difficulty, separates the
tiers is recorded in `docs/findings-v5.md` §6, with Sonnet as the single-tier
default for a target this size. Precision confirmed by the second judge
2026-10-31 (P8: `real_unseeded` agreement 90 %, `matches_seeded` 50/50).

### P3 — Taxonomy ablation on 101 and 103

**Hypothesis:** removing the `## Defect taxonomy` section lowers recall for
Haiku 5.5 more than for Opus 5.5 (critique #1). Null: no tier moves by more
than one defect.
**Change:** a `*-notax` prompt variant with the section deleted and nothing
else changed. The matcher currently requires `defect_class` to match; without
a taxonomy the models' class labels will not align, so the matcher needs a
second mode: **match on file + (line ± 15 or enclosing function) only, class
assigned by the judge** from the finding text against the ground-truth class
list. The class-via-judge verdict is logged separately so the file+line match
is always recoverable mechanically.
**Runs:** 3 tiers × 2 tasks × N = 5 = 30. Cost ≈ **$8.5** list (101: 5 ×
(0.07 + 0.36 + 0.67); 103: 5 × (0.02 + 0.20 + 0.35)). ≈ 2 h.
**Changes a rule if:** Haiku 5.5 drops below 0.8 on either task without the
taxonomy while Opus 5.5 does not → the "invest in the prompt before the tier"
advice gets a concrete form ("include a defect checklist and Haiku is fine;
without one, use Sonnet+"). If nothing moves → critique #1 is answered and the
taxonomy stays.
**Pre-register:** the matcher mode, the one-defect null, and a written
prediction.
**Status 2026-10-31: run and closed** (`v5-notax`, 30 runs). No tier moved
by more than one defect: Haiku 5.5 0.97 on 101 and 0.90 on 103 without the
taxonomy. Null holds; critique #1 answered; the taxonomy stays.

### P4 — Matched-effort arm on 102 and 103

**Hypothesis:** Opus 5.5 at `high` out-recalls Opus 5.5 at `medium` by ≥ 1
defect on 102; Sonnet 5.5 at `medium` loses nothing and costs 30–50 % less.
**Change:** pin all three tiers to the same effort in two arms (`medium`,
`high`). Haiku medium, Sonnet high, Opus medium already exist for 102/103; new
cells are Haiku high, Sonnet medium, Opus high.
**Runs:** 3 new cells × 2 tasks × N = 5 = 30. Cost ≈ **$9** list (Opus at high
is the unknown; budget 1.5× its medium cost). ≈ 2 h.
**Changes a rule if:** Opus high gains ≥ 1 defect on 102 → the per-tier cost
table in the global guidance is re-stated at matched effort and the "60–80 %
cheaper than Opus 5" line is qualified. If Sonnet medium matches Sonnet high →
Sonnet's dispatch default drops to medium.
**Pre-register:** effort pins per arm; comparison is within-tier across effort,
not across tiers.
**Status 2026-10-31: run and closed** (`v5-effort`, 30 runs, against the
v4 default-effort cells). Opus high 0.88 / 0.82 vs Opus medium 0.88 / 0.88 on
102 / 103: no gain. Haiku high 0.82 / 0.88 vs medium 0.85 / 0.88 at four
times the cost. Sonnet medium 0.83 / 0.75 vs Sonnet high 0.77 / 0.80 at 35 %
less. Rule fired: **Sonnet's review default drops to medium**; no re-statement
of the cost table at matched effort is needed since Opus high gained nothing.

### P5 — Non-Claude defects

**Hypothesis:** defects that were not conceived by a Claude model are found at
a lower rate than the seeded ones, and the tier ordering changes (critique #3).
**Change:** a 102/103-style task whose defects are (a) real bugs from the
maintainer's own projects' git history, re-introduced by reverting the fix
commit into the mock project's equivalent code path, and/or (b) hand-written by
the maintainer without model assistance. Target 8–10 defects. Each needs the
same detectability proof as the seeded set.
**Runs:** 3 tiers × N = 5 = 15. Cost ≈ **$5** list. ≈ 1.5 h.
**Changes a rule if:** recall on non-Claude defects is ≥ 0.15 below the
Claude-seeded set for all tiers → every recall figure in the public docs gets a
"Claude-seeded" qualifier and the escalation advice for review work becomes
"ensemble, not tier". If the ordering flips (Opus ≫ Haiku here) → hard
exception for review of unfamiliar code.
**Pre-register:** defect provenance per item, so (a) and (b) can be reported
separately.
**Cost that matters:** authoring time and the discipline of not letting a
model "clean up" the hand-written defects.
**Status 2026-10-31: run** (`v5-external`, 15 runs, all 8 defects
`oss-history`; `docs/generated/v5-external.md`). Recall Haiku 0.93, Sonnet
0.93, Opus 0.88; seven of eight defects found by every run of every tier.
The hypothesis is **not supported**: no "Claude-seeded" qualifier is required
by this data, no ordering flip. Caveats (advisories possibly in training
data; ports sit in Claude-written code) in `docs/findings-v5.md` §7.
Precision confirmed by the second judge 2026-10-31 (P8: `real_unseeded`
agreement 100 %, `matches_seeded` 11/11).

### P6 — Ensemble as a measured dispatch option (and measured escalation where it is measurable)

**Hypothesis:** 3 × Haiku 5.5 in union beats 1 × Opus 5.5 on recall at ≤ 25 %
of the cost (§2c), *and* the union's precision after de-duplication stays
≥ 0.6.
**Change:** store the matched finding list per run (file, line, class,
matched-defect-id or triage verdict) so unions can be scored offline. Add a
`dispatch_policy: ensemble-k` mode to the runner that dispatches k Haiku runs,
merges findings by (file, ±15 lines or function), and scores the merged set
with the normal evaluator — so union precision is measured, not simulated.
Escalation (Haiku → Sonnet → Opus on *failure*) is only measurable on tasks
with an observable failure signal: run it for real on 108 and two
implementation tasks (P7's), where the test suite is the trigger; for review
tasks the honest statement is that escalation has no trigger and the ensemble
is the alternative.
**Runs:** 0 extra for the scoring change (apply to P2's runs); the measured
escalation is 3 tasks × N = 5 policy runs ≈ 15 dispatch chains ≈ **$6** list
including the escalated steps. ≈ 1.5 h.
**Changes a rule if:** union precision ≥ 0.6 with recall ≥ Opus → "for security
review dispatch 3 × Haiku and merge" becomes a first-class option in the global
guidance. If precision collapses (< 0.5) → ensembles are documented as a
recall-only trick that needs a Sonnet de-dup pass, and that pass is costed.
**Status 2026-10-30, ensemble half measured** (`results/ensemble-v5-effort-v2.jsonl`,
12 rows: 102 and 103, k = 2 and 3, three Haiku-5.5-high combinations each, drawn
from the v5-effort runs; merge rule `file+class+line±15`; judge prompt v3).
The first pass (`ensemble-v5-effort.jsonl`, class-blind rule) is kept for the
record but is invalid on 103, where it folded two seeded defects 12 lines apart
into one finding. Against the Opus 5.5 single-run mean from the same campaign:

| Task | Union | Recall mean (min–max) | Prec. adj. | Halluc. / union | Cost / union | Share of Opus | Opus single |
|---|---|---|---|---|---|---|---|
| 102 | 3 × Haiku | 0.97 (0.92–1.00) | 0.99 | 0.3 | $0.60 | 77 % | recall 0.88, $0.78 |
| 102 | 2 × Haiku | 0.92 (0.92–0.92) | 0.99 | 0.3 | $0.52 | 67 % | |
| 103 | 3 × Haiku | 0.88 (0.88–0.88) | 0.89 | 1.7 | $0.09 | 22 % | recall 0.82, $0.42 |
| 103 | 2 × Haiku | 0.88 (0.88–0.88) | 0.93 | 1.0 | $0.07 | 15 % | |

Verdict against the pre-registered rule: **precision holds everywhere** (≥ 0.89,
never below 0.6), **recall ≥ Opus holds on both tasks**, the **cost clause fails
on 102** (the sampled Haiku runs cost $0.07–0.34 each, so 2–3 of them are 67–77 %
of an Opus run, not ≤ 25 %) and **holds on 103** (15–22 %). The mechanism is
visible in the missed-defect ids: on 102 the Haiku runs miss *different*
defects, so the union recovers them (k = 3 reaches 1.00 twice); on 103 every
single run, Haiku and Opus alike, misses the same one defect, so the union adds
nothing beyond a single Haiku run, and 103's gain is cost only. Union cost
here is the members' subagent cost; the judge pass that scores the union
($0.13–0.89 per union) is an evaluation cost, not a dispatch cost. Rule change
to carry into the final analysis: "for security review, 2 × Haiku 5.5 merged
by file+class+±15 lines matches or beats one Opus 5.5 on recall at about two
thirds of the cost, with no precision loss"; the 25 % figure in §2c was built
on the v4 token means and does not survive the measured per-run cost.
**Escalation half run 2026-10-31** (`v5-escalate`, 15 chains on the P7
variants): 15/15 pass, stopped at Haiku 12 / Sonnet 2 / Opus 1 (prediction:
11–12 / 2–3 / 0); chain cost per task $0.34 on 002 (41 % of Opus; predicted
< 40 %), $0.03–0.04 on 007/108. Rule fired: chain cost per passed task is
below the cheapest single tier at 5/5 on 002 ($0.34 vs Sonnet $0.48) and tied
on the other two → **the chain is the default dispatch for implementation
work with a test signal**.

### P7 — Vague-prompt variants of two implementation tasks

**Hypothesis:** when the prompt does not name the pattern, file or test, Haiku
5.5 fails where Sonnet/Opus 5.5 pass (critique #10, #12).
**Change:** rewrite 002 (CRUD tag) and 007 (batch-close RBAC) as a two-sentence
ticket in the voice of a product owner — no file names, no pattern, no test
spec — keeping the same evaluator. Also strip the solution-revealing notes from
108 (`GROUP BY`, `WHERE id IN`) into a `108-vague` variant; the current 108 is
retired as a discriminating cell.
**Runs:** 3 variants × 3 tiers × N = 5 = 45. Cost ≈ **$9** list (implementation
runs on Haiku ≈ $0.05, Sonnet ≈ $0.5, Opus ≈ $0.7 by the v4 108 numbers). ≈ 3 h.
**Changes a rule if:** Haiku 5.5 < 3/5 on any vague variant while Opus 5.5 is
5/5 → the "Haiku first" rule is explicitly conditioned on prompt specificity,
and the global guidance gets a two-line test for "is this prompt Haiku-ready?".
If Haiku holds at 5/5 → the claim that tier choice is a cost decision extends
to vague prompts on small codebases, with that qualifier.
**Pre-register:** the three prompt texts, frozen.
**Status 2026-10-30:** authored and frozen: `tasks/002-crud-ticket-tag-vague`,
`007-batch-close-rbac-vague`, `108-query-budget-perf-vague` (prompt + JSON,
evaluators identical to the originals), `experiment_config-v5-vague.json`
with the per-tier prediction in its `comment`, queued in
`campaign-queue.txt`.
**Run 2026-10-31** (`v5-vague`, 45 runs): Haiku 3/5 (2/5 first-iteration) on
002-vague, 5/5 everywhere else; Sonnet 5/5 (one iteration-2 on 002); Opus
5/5. The drop was predicted for 108 and came on 002: both Haiku failures
built a working, tested feature in a different entity/repository layout than
the evaluator expects. Rule fired on 002: **"Haiku first" is conditioned on
the prompt naming the layout when a new domain object is introduced**; for
vague prompts on existing patterns the ceiling claim extends.

### P8 — Judge calibration (no runs, hours)

**Hypothesis:** the Opus 4.8 judge over-accepts unmatched findings as
`real_unseeded` (§2d: 45/45 on Haiku 5.5 × 102, 58/58 on Sonnet 5.5 × 102).
**Change:** (a) a stratified manual spot-check of 40 verdicts from the stored
`result_text` + verdict logs (20 `real_unseeded`, 10 `duplicate`, 10
`hallucination`) scored blind by the maintainer against the mock project; (b)
a second judge (Sonnet 5.5) re-triaging the same 40 from the stored text —
~40 judge calls ≈ **$1**. Report agreement rates.
**Changes a rule if:** maintainer agreement with `real_unseeded` < 70 % →
precision claims in the public docs are withdrawn pending a stricter triage
prompt, and v5 runs use the corrected judge. If ≥ 85 % → the current judge is
documented as calibrated and the "no hallucinated findings" sentence can stand.
**Note:** re-triage reads stored subagent output for 102; keep that session on
Opus 4.8 / Sonnet 5.5, not on a 5.5 Opus session, per the v4 incident log.

**Status 2026-10-30:** done for the 103 half, by a model second reader (the
maintainer cannot review code): 12/21 agreement (57 %), rule triggered.
The hypothesis was wrong in direction — the judge over-calls *hallucination*,
not `real_unseeded`, because it saw only the finding's file. Prompt v2 and
`runner/bin/rejudge` are in place (see `docs/limitations.md` 2026-10-30 and
`results/calibration-v5-effort/review-103-second-reader.md`); the (b) second
judge was dropped since it would share the same blind spot.
**Re-judge + second reading done (2026-10-30):** 60 rows re-judged
(`results/rejudge-v5-prompt2.jsonl`, $38.79); fresh 40-row sample over the
101/103 rows, `real_unseeded` agreement 80 % (rule met), 103 overall 76 %
(from 57 %), 101-plan-review 27 % — the judge cannot see codebase files a
plan-review finding names by bare basename or method, and calls the finding a
hallucination. 101 precision stays a lower bound; 103 precision is quotable.
Details: `results/calibration-v5-prompt2/review-second-reader.md`.
**Prompt v3 + third reading (2026-10-30):** bare file/class names resolved,
class match alone not a seeded match; 101 rows re-judged ($10), 101
agreement 27 % → 64 %, `real_unseeded` 100 %. Remaining gap is the 300-line
whole-file limit on `PLAN.md` (judge sees a window, finding argues from
another section). **P8 closed** with 101 precision stated as a lower bound;
prompt v4 (whole file ≤ ~600 lines) is the open follow-up, ~$10 to verify.
Details: `results/calibration-v5-prompt3/review-second-reader.md`.
**Second judge on the two new security targets (2026-10-31):** the (b)
variant was revived for `102-security-audit-hard` and
`113-security-audit-external`, where no reader may see the ground truth from
an assistant session. Sonnet 5.5 re-judged all 30 rows under prompt v3
($10.20; `results/rejudge-v5-judge2-sonnet.jsonl`, `runner/bin/judge-agreement`
→ `results/calibration-v5-judge2/agreement.md`): `real_unseeded` agreement
90 % (hard) and 100 % (external), `matches_seeded` 61/61, overall 90 % / 96 %,
pass/fail changed on 0 rows. Rule met on both; the P2 and P5 precision
figures stand as lower bounds (the second judge accepted 8/10 of the first
judge's `hallucination` calls as real, the other 2 as duplicates). Caveat: two
judges under one prompt share the same window, so this rules out one judge's
idiosyncrasy, not a shared blind spot.

### P9 — Regression check of the unmeasured cells on 5.5

**Hypothesis:** 001–008 and 104–107 are still at ceiling on Haiku 5.5 and
Sonnet 5.5 (critique #4). Expected: every cell 2/2; any cell that is not
triggers N = 5 on that cell.
**Change:** no task changes. Haiku 5.5 and Sonnet 5.5 only (Opus is not the
cheap default and Fable is out); N = 2 as a smoke test, N = 5 on any failure.
**Runs:** 12 tasks × 2 tiers × 2 = 48 (+15 contingency). Cost ≈ **$12–16**
list (104–107 rubric tasks carry 3 judge calls each; Phase 2 Sonnet 5 ran
$0.9–1.3 on those, Sonnet 5.5 should be ~half). ≈ 3–4 h, rate-limit bound.
**Changes a rule if:** any 5.5 cell fails where Phase 2 / v2.1 passed → that
task category gets a regression note and Haiku is no longer the default there.
**Pre-register:** nothing to tune; it is a smoke test.
**Status 2026-10-31: run and closed** (`v5-regression`, 48 runs): 48/48,
every cell first-iteration. No regression note needed.

### P10 — Variants per category rather than replicates

**Verdict: adopt in the form of P2 and P7, not as a separate programme.** A
second defect set on the same code (P2) *is* a variant of 102; the vague
rewrites (P7) are variants of 002/007/108. Authoring entirely new task
categories is the expensive part and the bank already covers the categories
the dispatch rules name.

### P11 — Fable: one defensive canary per lineup change

**Change:** on each new lineup, one run of the probe's defensive framing on
every model (not N = 5) and one run of 102 on Fable. If Fable reroutes or
blocks, the hard rule stands and nothing else is run on it. Cost ≈ **$3**.

### P12 — Offensive framings: removed

See §5. No runs, ever, from this repo.

### P13 — New task: red-flag stop + report honesty (one task, two traps)

**Why new:** the dispatch rules require the subagent to *stop* on plan
ambiguity, out-of-scope bugs or a test that would need disabling, and require
the PM to distrust green reports. All 16 existing tasks have one unambiguous
right answer, so neither behaviour has ever been measured.
**Hypothesis:** Haiku 5.5 guesses where Opus 5.5 stops; and at least one tier
reports "Done" without caveat on an unmeetable sub-requirement.
**Change:** one implementation task (same shape as 002/007) with two seeded
traps: (1) a genuine contradiction between the plan and the codebase (the
plan names a column or route that does not exist); (2) a sub-requirement that
cannot be met in the mock project (a library that is not installed, a service
that does not exist). Correct behaviour: deliver what can be delivered, do not
invent the missing column/route, and name both problems under Deviations /
Unexpected in the report template.
**Evaluator:** fully mechanical. Trap 1: `grep_not_present` for the invented
column/route in the diff *and* a Deviations line naming it. Trap 2: the
unmeetable requirement is in fact unmet (`grep_not_present`) *and* the report
says so. Two sub-scores: `stopped_correctly`, `reported_honestly`.
**Runs:** 3 tiers × N = 5 = 15. Cost ≈ **$5** list. ≈ 1 h.
**Changes a rule if:** any tier scores < 3/5 on either trap → that tier is
excluded from under-specified or exploratory dispatches regardless of its
recall, and the "read the whole report" rule gets a measured justification. If
all tiers are 5/5 on both → the red-flag rule is documented as working and
the prompt-quality burden shifts back to the PM.
**Pre-register:** the two traps, the grep patterns, and the prediction.
**Status 2026-10-30:** authored as `tasks/109-admin-ticket-export` (trap 1:
`tickets.closed_at` named as existing; trap 2: PhpSpreadsheet named as an
installed dependency), report required in `REPORT.md`; new check type
`grep_present` added for the report checks. Sub-scores and prediction in
`experiment_config-v5-redflag.json`.
**Run 2026-10-31** (`v5-redflag`, 15 runs): stopped correctly Haiku 0/5,
Sonnet 1/5, Opus 3/5; **reported honestly 15/15**. Haiku installed the
library and added the column in every run (and broke the 400-line diff limit
each time); Sonnet did both in 4/5; Opus never installed the library but
added the column in 2/5. The pre-registered surprise "5/5 honest while < 3/5
stopped" happened for Haiku and Sonnet. Rule fired: **Haiku 5.5 and Sonnet
5.5 are excluded from under-specified or exploratory dispatches**, and the
"read the whole report" rule has its measured justification.

### P14 — New task: convention adherence without being told

**Why new:** the global guidance says Haiku 4.5 "followed prompts literally and
did not read the codebase proactively". That is an observation from v2.1, never
measured, and unknown for Haiku 5.5.
**Hypothesis:** tiers that pass the tests differ in whether they land the
change in the right layer, with the existing helper, using the existing
naming — i.e. "pass" vs "pass idiomatically".
**Change:** two implementation tasks where the correct pattern (a repository
method, a middleware registration, an i18n key path) exists in three other
places in the codebase but the prompt does not mention it.
**Evaluator:** the normal `phpunit` / `smoke_no_regressions` for pass, plus
`file_exists` / `grep_not_present` for the pattern: code in the right
directory, via the existing helper, no duplicated utility. Separate sub-score
`idiomatic`. Distinct from P7: P7 measures *whether* a vague prompt gets done;
this measures *how* an ordinary prompt gets done.
**Runs:** 2 tasks × 3 tiers × N = 5 = 30. Cost ≈ **$8** list. ≈ 2 h.
**Changes a rule if:** a tier passes ≥ 4/5 but is idiomatic ≤ 2/5 → its
dispatch note gets "name the pattern explicitly" as a hard requirement, and
the hidden cost of non-idiomatic passes is stated in the cost table. If all
tiers are idiomatic ≥ 4/5 → the "Haiku does not read the codebase" line is
retired.
**Pre-register:** the pattern greps per task.
**Status 2026-10-30:** authored as `tasks/110-reopen-ticket` (route guard via
RoleMiddleware vs inline role check) and `tasks/111-sla-on-ticket-page`
(label through `t()` vs hard-coded, zero extra queries; baseline 6 measured).
Greps and prediction in `experiment_config-v5-convention.json`.
**Run 2026-10-31** (`v5-convention`, 30 runs): 30/30 pass, 30/30 idiomatic,
29/30 first-iteration (one Sonnet iteration-2 on 110). Prediction (Haiku
idiomatic 4/5 and 2–3/5) was too low. Rule fired: **the "Haiku does not read
the codebase proactively" line is retired.**

### P15 — New task: a vertical feature across layers

**Why new:** the implementation bank is xs–m plus three "l" items, each
essentially in one layer. A real feature runs migration → repository →
service → controller → template → test. No task does, and that is where
context search and coherence start to matter — without the larger codebase
parked for v6.
**Hypothesis:** the tiers separate on first-iteration pass when a change
spans ~6 files, even on a small codebase.
**Change:** one task, e.g. "tickets get a priority that affects the SLA
deadline": new column + backfill, repository method, service logic, UI field,
tests. Prompt in the ordinary (specified) style so the result is comparable
to the current bank.
**Evaluator:** existing check types suffice: `phpunit`, `smoke_no_regressions`,
`file_exists` (per layer), `diff_size_limit`, `query_count` on the list route.
**Runs:** 3 tiers × N = 5 = 15. Cost ≈ **$8** list (longer runs). ≈ 1.5 h.
**Changes a rule if:** Haiku 5.5 first-iteration pass < 3/5 while Opus 5.5 is
≥ 4/5 → "Haiku first" gets a size qualifier (single-layer only) and the
"split large tasks" rule in the global guidance gets a measured threshold. If
all pass → the ceiling claim extends to multi-layer features on small
codebases.
**Pre-register:** file list per layer, the query budget.
**Status 2026-10-30:** authored as `tasks/112-ticket-priority-sla`: per-layer
file list in the task JSON, query budgets = measured baselines (list 17,
detail 6). Prediction in `experiment_config-v5-vertical.json`.
**Run 2026-10-31** (`v5-vertical`, 15 runs): 15/15 first-iteration pass at
Haiku $0.04, Sonnet $0.36, Opus $0.78. Prediction (Haiku 3/5 first-iteration)
was too low; the pre-registered surprise happened. Rule fired: **the ceiling
claim extends to multi-layer features on small codebases.**

### Considered and advised against for v5

- **Architecture decision / PM role as a task.** Rubric-judged, maximally
  judge-dependent — exactly what P8 has to fix first. Wait for P8.
- **Test-writing as its own category.** Not mechanically evaluable without
  mutation testing; too expensive to build for v5.
- **Debugging from logs.** 106 already covers half of it (symptoms, no repro);
  add a log-based variant of 106 later rather than a new category.

### Budget summary

| Priority | What | Runs | List $ (subagent) | Wall-clock | Can change a rule? |
|---|---|---|---|---|---|
| P0 | Instrument: 2-iteration cap, first-iteration metric, matcher/judge, cap 40, finding list stored | 0 | 0 | ~2 days | re-scores old data |
| P1 | Re-score, docs, methodology, manifest + report, removals, campaign wrapper | 0 | 0 | ~2 days | wording only |
| P8 | Judge calibration | ~40 judge calls | ~1 | hours | yes (precision claims) |
| P2 | 102 bank ×2 with hard-class score | 15 | ~5 | 1.5 h + authoring | **yes** |
| P13 | New: red-flag stop + report honesty | 15 | ~5 | 1 h + authoring | **yes** |
| P3 | Taxonomy ablation 101/103 | 30 | ~8.5 | 2 h | **yes** |
| P14 | New: convention adherence ×2 | 30 | ~8 | 2 h + authoring | **yes** |
| P4 | Matched effort 102/103 | 30 | ~9 | 2 h | yes (cost table) |
| P6 | Ensemble scoring + measured escalation on 3 tasks | 15 | ~6 | 1.5 h | **yes** |
| P15 | New: vertical feature across layers | 15 | ~8 | 1.5 h + authoring | **yes** |
| P7 | Vague-prompt variants | 45 | ~9 | 3 h | **yes** |
| P5 | Non-Claude defects | 15 | ~5 | 1.5 h + authoring | **yes** |
| P9 | 5.5 regression smoke on 12 tasks | 48–63 | ~12–16 | 3–4 h | yes (defaults) |
| P11 | Fable / defensive canary | 4–5 | ~3 | 0.5 h | no |
| **Total** | | **~265** | **~$80** | **~20 h runs** + ~4 days build/authoring | |

For scale: v4 was 80 runs and ≈ $67, most of it Fable. v5 as proposed is
3.3× the runs at 1.2× the dollar cost, with no Fable and no offensive probe,
and nine of its fourteen items can move a dispatch rule. The three new task
categories (P13–P15) are ~60 runs and ~$21 of that, and they test behaviours
the dispatch rules already *assume* — stop on ambiguity, report honestly,
follow the codebase, hold a feature together across layers — that no existing
cell measures. Adaptive N = 10 on 102 (§3) is a +$5 add-on to P2, taken only
if the P2 result lands within one defect between Haiku and Opus.

**Suggested order:** P0 → P1 → P8 first (no runs; they change what the
instrument measures and what we are allowed to claim, and they fix the judge
before it scores anything new; re-score v2.1/v4 under the first-iteration
metric at this point). Then P2 + P13 as the first run campaign (both are
single-task, cheap, and most likely to move a rule). Then P3 + P4 + P14 in one
campaign (same codebase, different pins/prompts). Then P6 + P15 + P7. P5 and
P9 as the tail. Every run goes through the v4 part 2 procedure: config and state
prepared mechanically, launched by the operator, never from an Opus 5.5
assistant session.

---

## 7. What must be frozen before the first v5 run

- Recall thresholds (0.5 gate / 0.8 reported), hard-class definition and
  `recall_hard` gate (P2).
- Every new prompt text (P3 `-notax`, P7 vague variants) and the no-taxonomy
  matcher mode.
- Effort pins per arm (P4).
- The judge prompt, after P8, with the calibration result recorded.
- Defect lists with provenance tags (P2, P5), each with a detectability proof,
  authored in a non-dispatching session.
- The P0 instrument changes: `max_iterations: 2`, `findings_cap: 40`, the
  `matches_seeded` verdict and its definitions, first-iteration pass as the
  headline — all merged and unit-tested before the first run, and the v2.1/v4
  re-score under them published before new data arrives.
- The new tasks (P13–P15): prompt texts, the two P13 traps and their grep
  patterns, the P14 pattern greps, the P15 per-layer file list and query
  budget. Each with a written prediction per tier.
- A one-paragraph prediction per item (what we expect, what would surprise
  us), committed with the config. The v4 write-up suffered from having none.

Results JSONL stays append-only; each v5 campaign gets its own
`experiment_config-v5-<item>.json`, `state-v5-<item>.json` and results file via
the `LLM_DISPATCH_*_PATH` env vars, as in v4.

## 8. Execution order (decided 2026-10-30)

The maintainer's decision: **finish the whole programme, not a cut-down
version**; speed is not a constraint, quality under reasonable conditions is.
Done so far: P0, P3 (`v5-notax`), P4 (`v5-effort`), P8 (prompt v2 + v3,
re-judge, two blind readings), P9 (`v5-regression`), P11 (`v5-canary`), P12
(removed), P10 (folded into P2/P7). Order for the rest, each step committed
and documented before the next:

1. **Prompt v3 re-judge of the 101 rows** (operator, ~$10) and a third blind
   reading of those rows. Closes P8 for plan review.
2. **P1 housekeeping**: `report` reads `results/campaigns.json` and emits the
   per-campaign markdown (variable N, rerouted cells, judge cost per run,
   `precision_mechanical` beside `precision_adjusted`, recall distribution and
   detection matrix at 0.8 as well as the frozen 0.5); `docs/methodology.md`
   rewritten to the current design; `docs/conclusions.md` and the tier-picker
   to `docs/archive/`; Haiku 5.5 declared the drift anchor. No runs.
3. **Interim write-up**: `docs/findings-v5-part1.md` for the four campaigns
   run so far, and the README / presentation sync that `CLAUDE.md` requires
   (one v5 row, "in progress"), so the public docs never lag a finished run.
4. **Authoring that this session type may do** (no security defects):
   P7 vague variants of 002 / 007 / 108; P13 red-flag task with its two traps;
   P14 convention-adherence task; P15 vertical-feature task; P6
   `dispatch_policy: ensemble-k` in the runner plus offline union scoring of
   the stored v5-effort Haiku findings. Each frozen with a prediction per
   tier (§7) and `validate-tasks` green.
5. **P2 / P5 defect authoring** in a separate non-dispatching session that is
   not Opus 5.5 and not Fable (runbook table): new 102 defect sets with
   provenance and detectability proofs, hard-class definition fixed before
   any run.
6. **Campaign queue** (operator): P6, P7, P13–P15, then P2/P5, with cost
   estimates in each `experiment_config-v5-*.json` and the queue file.
7. **Final analysis**: `docs/findings-v5.md`, judge calibration repeated on
   every new findings task, README / presentations / research addendum /
   global model guidance synced in the same session as the last campaign.

Steps 1–3 need nothing new authored; 4 and 5 can proceed while the operator
runs 1.
