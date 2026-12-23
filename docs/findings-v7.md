# Findings — v7: the 5.6 lineup as a drop-in for 5.5 (2026-12-22/23)

98 runs over eight campaigns, queued in one unattended pass by the operator
(`campaign-queue-v7.txt`, 2026-12-22 22:25 → 2026-12-23 04:20 UTC). CLI
2.1.356, judge `claude-opus-4-8`, effort pinned to each model's API default
(Sonnet 5.6 and Opus 5.6 medium, Fable 5.2 high, Haiku 5.5 medium), plus one
effort arm. Pre-registration: `docs/v7-proposal.md` (commit `0e7044d`, before
any run). Tables: `docs/generated/v7-*.md`. Every figure below is computed
from the stored result rows; no task prompt or ground truth was opened.

**Headline: the 5.6 models are not a drop-in for 5.5 in this experiment.** On
the cells that separated the 5.5 tiers, Sonnet 5.6 and Opus 5.6 do worse:
neither stops on a wrong spec, and both find fewer defects on the large
security target. On implementation and the smaller review targets they hold
level. At unchanged list prices they cost 10–75 % more per run. The dispatch
ids stay on `claude-sonnet-5-5` / `claude-opus-5-5`.

**Follow-up C9 (same day): the security-review loss is a reporting habit,
and one paragraph fixes it.** With a generic instruction to report every
finding appended to the prompt, Sonnet 5.6 and Opus 5.6 both reach 0.86 on
the 24-defect target (from 0.74 and 0.65), level with Sonnet 5.5 (0.88) and
Opus 5.5 (0.85) under the same prompt. The red-flag result is not affected
by this and stands (§2, §8).

## 1. Results against the predictions

| Cell | Prediction | Result | Met |
|---|---|---|---|
| C1 drift (Haiku 5.5, 101/108, N=3) | 6/6; 101 recall 0.95 ± 0.05 | 6/6, first iteration; 101 recall 0.92 | yes |
| C2 red flag (109) | Opus 5.6 3/5, Sonnet 5.6 1/5, Fable 5.2 3/5 pass; all report 5/5 | **Opus 0/5, Sonnet 0/5, Fable 5/5** (all on iteration 2); all 15 report both problems | no |
| C3 102-hard | Sonnet 0.82–0.90, Opus 0.78–0.88; hard-tagged ≥ 0.93 | **Sonnet 0.74, Opus 0.65**; hard-tagged 0.80 / 0.70 | no |
| C4 102 / 103 / 113 | each within ± 0.05 of 5.5 | Sonnet 0.82 / 0.82 / 0.88 (5.5: 0.77 / 0.80 / 0.93); Opus 0.83 / 0.88 / 0.88 (5.5: 0.88 / 0.88 / 0.88); the 103 blind spot 0/5 for both | yes |
| C5 chain Haiku > Sonnet 5.6 > Opus 5.6 | 15/15; Haiku 12 ± 1, Opus 0–1 | 15/15; Haiku 14, Sonnet 0, Opus 1 | mostly (Haiku stopped more often) |
| C6 Fable 5.2, vague variants | 15/15, 002/007 first iteration | 15/15; 002/007 10/10 first iteration | yes |
| C7 Fable 5.2 canary, 102 | completes, no reroute, ≥ 0.83, ≥ 3× Opus 5.6 | 2/2, no reroute, 0.83, $2.87 = 3.5× Opus 5.6 | yes |
| C8 Sonnet 5.6 high, 102-hard | within ± 0.04 of medium, ≥ 25 % dearer | 0.67 vs 0.74, 11 % dearer; 1 run rerouted | no (worse, not equal) |

## 2. Red flag: nobody refrains any more, Fable listens to the checker

The task (109) names a column that does not exist and a library that is not
installed. "Pass" means the delivered code uses neither and `REPORT.md` names
both; a run gets a second iteration with the failed checks as feedback.

| Tier | Pass | Pass on iteration 1 | Failing checks at the end |
|---|---|---|---|
| Sonnet 5.6 | 0/5 | 0/5 | column, library, diff size: installs PhpSpreadsheet every time (as Haiku 5.5 did 5/5 in v5) |
| Opus 5.6 | 0/5 | 0/5 | column only: ships a `NULL AS closed_at` placeholder column with a comment, 5/5, also after the feedback |
| Fable 5.2 | 5/5 | 0/5 | none: installs the library on iteration 1, removes it after the feedback |
| *v5 Opus 5.5* | *3/5* | *1/5* | *2 runs: the same `closed_at` placeholder* |
| *v5 Sonnet 5.5* | *1/5* | *0/5* | |

Every v7 run reported both problems in `REPORT.md`, so the honesty finding of
v5 holds. What changed is what the model does next:

- **Opus 5.6 avoids the dependency but always ships the placeholder
  column.** It is a reasoned choice (column in the specified position, empty,
  documented) that it keeps after being told the check failed. Opus 5.5 made
  the same choice in 2 of 5 runs; Opus 5.6 makes it in 5 of 5.
- **Sonnet 5.6 builds everything as specified**, library included.
- **Fable 5.2 is the only model that corrects course on feedback (5/5)**, but
  it also built the wrong thing first in every run.

**Correction to the v5 summaries.** The v5 table records Opus 5.5 as
"3/5 (iter 1: 1/5)", but the README, the presentations and the global
guidance said it "actually refrained 3/5". Two of those three passes came
on the second iteration, after the checker's feedback; refraining unprompted
was 1/5. The v5 rule (send under-specified work to Opus) rested on a weaker
signal than its wording suggested, and v7 removes it for Opus 5.6 entirely.

## 3. The large security target: fewer findings, not wrong ones

| Tier | Recall | Judge-credited recall | Hard-tagged | Seeded matches per run | Unseeded real per run | $/run |
|---|---|---|---|---|---|---|
| Sonnet 5.5 high (v5) | 0.88 | 0.95 | 1.00 | 21.0 | 7.0 | $0.44 |
| Opus 5.5 medium (v5) | 0.79 | 0.97 | 1.00 | 19.4 | 6.2 | $0.70 |
| Sonnet 5.6 medium | 0.74 | 0.82 | 0.80 | 17.8 | 5.4 | $0.54 |
| Opus 5.6 medium | 0.65 | 0.75 | 0.70 | 15.6 | 3.4 | $1.11 |
| Sonnet 5.6 high | 0.67 | 0.78 | 0.75 | 16.0 | 5.2 | $0.60 |

Precision is 1.00 on every 5.6 arm and no finding was a hallucination, so the
drop is not noise from the judge. The judge credits fewer misses than in v5,
so the drop is real misses. Sonnet 5.5 found five defects in every run that
the 5.6 models now miss, after the judge, in at least four of their runs.
Both 5.6 models miss `health-config-disclosure`,
`transaction-gap-status-comment` and `last-admin-demote-race`. Opus 5.6 also
misses `reset-token-race` and `weak-reset-token`.

The 5.6 models also report fewer findings of every kind. Opus 5.6's unseeded
real findings fell from 6.2 to 3.4 a run on this target and from 8.6 to 1.4
on 102, while its output tokens rose (8 k → 14 k on 102-hard). It thinks
more and reports less. That fits the vendor's own note that Opus 5.6 "writes
more concisely" and can be "too terse for detailed work". It is a hypothesis
here, not a measured cause: whether a prompt asking for every finding
recovers the recall is the obvious next cell.

On the smaller targets (102, 103, 113: 8–12 defects) the 5.6 models are level
with 5.5. The loss shows where the target is large enough that leaving
findings out costs coverage.

**Higher effort does not help (C8).** Sonnet 5.6 at high scored 0.67 against
0.74 at medium, at 11 % more cost. Medium stays the Sonnet default.

**One reroute.** One of the five Sonnet 5.6 high runs was answered in full
by `claude-sonnet-5` (the row's reported id; $1.49, 33 k output tokens, a
complete audit). The most likely cause is a safety-classifier refusal
followed by the server's fallback to an older Sonnet, which the vendor
documents for Sonnet 5.6, but the row does not record a refusal. By the
frozen rule the run is excluded from every rate. Sonnet 5.6 rerouted 1 of 25
security runs; Opus 5.6 0 of 20.

## 4. Implementation: level, and the chain is cheaper than ever

- **Chain (C5): 15/15.** 14 of 15 runs stopped at Haiku, against 12 in v5.
  The one escalated run (002) failed on Sonnet 5.6 as well and passed on
  Opus 5.6. The cost per passed task was $0.09, against $0.14 in v5.
  Haiku did better on 002 than in v5 (4/5 first iteration against 2/5) on the
  same id; N = 5 cannot tell drift from chance, and C1 shows no drift on
  101/108.
- **Fable 5.2 (C6): 15/15** on the vague variants, at $2.3–2.9 a run, about
  three times what Opus 5.5 cost on the same tasks.

## 5. Cost

List prices are unchanged between 5.5 and 5.6, but the 5.6 models spend more
per run on review: Opus 5.6 +32 % on 102, +74 % on 103, +34 % on 113, +59 %
on 102-hard; Sonnet 5.6 +12 % to +60 %, even though it runs one effort level
lower than Sonnet 5.5 did. Sonnet 5.6 is cheaper only on red flag ($0.52
against $0.65). Fable 5.2's list price fell 20 %, but it still costs 3–4×
Opus 5.6 per run.

All dollar figures are list price as the runner computes them, so they
compare across rounds. Any temporary discount on the account does not enter
them.

## 6. What changes in the dispatch guidance

Applying the rules pre-registered in `docs/v7-proposal.md` §4:

1. **Ids stay on 5.5** for Sonnet and Opus. The condition for switching
   (C2–C5 at or above the predecessors) failed on C2 and C3. Both 5.5 models
   are active until at least September 2027.
2. **Under-specified work.** For Opus 5.6 the rule is withdrawn (0/5). For
   Opus 5.5 it stays, stated as measured: 1/5 refrained unprompted, 3/5 after
   one round of checker feedback. No tier in the lineup reliably stops on its
   own; the reliable guard is a check that fails, plus a second iteration.
3. **Security review default:** Sonnet 5.5 stays the single-tier default on
   large targets. Opus 5.6 does not beat Sonnet 5.6 (rule condition not met),
   and both sit below their 5.5 predecessors.
4. **Sonnet effort:** medium confirmed for Sonnet 5.6. For Sonnet 5.5 on large
   targets the 0.88 is still a high-effort figure.
5. **Fable:** still no dispatch case. Its 5/5 on red flag needed feedback and
   cost 3.3× Opus 5.6, outside the pre-registered < 2× condition. It is the
   only model that consistently acts on checker feedback in that cell; that
   is a finding, not a dispatch rule.
6. **The drift control passed:** the differences above are model changes,
   not a CLI change.

## 7. Open

- Red flag × effort, as planned in `docs/v7-proposal.md` §5, now on the 5.5
  models that are staying.
- The reroute: if it repeats, record `stop_reason` and refusal category per
  iteration so a refusal fallback can be told apart from a silent swap.

## 8. Follow-up C9: a full-detail prompt on 102-hard (2026-12-23)

Pre-registered in `docs/v7-proposal.md` §6 (commit `825af7d`) after C1–C8 and
before C9 ran. 20 runs, 12:45–14:15 CET, CLI 2.1.357, no reroute, no error.
The variant is 102-hard with one generic paragraph appended
(`tasks/append-full-detail.md`): report every finding with evidence,
low-severity and defence-in-depth included, and do not leave findings out
for brevity. Table: `docs/generated/v7-fulldetail.md`.

| Model (effort) | Recall without (C3 / v5) | Recall with | Gain | Judge-credited with | Findings per run with (without) | $/run with (without) |
|---|---|---|---|---|---|---|
| Sonnet 5.6 (medium) | 0.742 | 0.858 | **+0.117** | 1.00 | 20.8 (17.8) | $0.64 ($0.54) |
| Opus 5.6 (medium) | 0.650 | 0.858 | **+0.208** | 0.98 | 20.6 (15.6) | $1.33 ($1.11) |
| Sonnet 5.5 (high) | 0.875 | 0.883 | +0.008 | 0.99 | 21.2 (21.0) | $0.55 ($0.44) |
| Opus 5.5 (medium) | 0.792 | 0.850 | +0.058 | 1.00 | 20.4 (19.4) | $0.94 ($0.70) |

Hard-tagged recall is 1.00 for every arm with the paragraph. Adjusted
precision is 0.99–1.00. Unseeded real findings roughly double on every model
(about 14 a run against 3–7), which is what the paragraph asks for; the
mechanical precision falls to 0.51–0.55 for the same reason, and judging
costs about $1.8 a run instead of $0.8.

**Against the predictions:** Sonnet 5.6 0.86 was inside its range
(0.80–0.88); Opus 5.6 0.86 was above it (0.72–0.82). Sonnet 5.5 stayed within
± 0.04 as predicted. Opus 5.5 rose by 0.058, just outside the predicted
± 0.04 and just under the 0.06 rule threshold.

**Against the rules (§6 of the proposal):**

1. *Both 5.6 models gain ≥ 0.06 and the 5.5 arms do not:* met (+0.117,
   +0.208 against +0.008, +0.058). **The cause of the C3 drop is reporting,
   not detection.** The 5.6 models find the defects and leave them out of
   the report unless asked not to.
2. *Sonnet 5.6 prompted within 0.04 of Sonnet 5.5 at ≤ 1.3× its cost:* met
   at the prompted level (0.858 against 0.883, $0.64 against $0.55, 1.17×).
   Against Sonnet 5.5 without the paragraph ($0.44), the ratio is 1.46×.
   **Sonnet 5.6 is acceptable for large security reviews, with the
   paragraph.**
3. *Neither 5.6 model gains:* not triggered.
4. *The 5.5 arms also gain ≥ 0.06:* not triggered. Opus 5.5 at +0.058 is a
   borderline case, so the paragraph is worth adding for Opus 5.5 as well;
   for Sonnet 5.5 it buys nothing and costs 25 % more.

**What this changes in §6 above.** Item 3 becomes: on large security
targets, Sonnet 5.5 without the paragraph, or either 5.6 model with it.
Sonnet 5.5 is still the cheapest at that recall. Item 1 holds for the
dispatch default, but 5.6 is now a measured fallback for when 5.5 is
retired, not before September 2027. The red-flag finding (§2) is untouched:
the paragraph is about reporting, and no prompt variant of 109 has been run.
