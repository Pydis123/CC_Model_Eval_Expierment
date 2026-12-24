# Which Claude model should you use for what? — An experiment

> **Updated 31 Oct 2026 (v5).** After v4 showed the 5.5 models passing the
> whole old test, v5 built new tasks that can separate them. Four of seven do.
> See [What changed in v5](#what-changed-in-v5-oct-2026). The detailed tables
> in the body show the earlier round (Phase 2, Claude-5), which v4 and v5 now
> beat on pass rate.
>
> **Addendum 8 Nov 2026 (v6).** Three local models from other families
> (Qwen, Gemma, Nemotron) as reviewers, alone and paired with Sonnet 5.5.
> None finds more than a second Claude run finds; see the v6 row in the
> table below and `docs/findings-v6.md`.
>
> **Addendum 23 Dec 2026 (v7).** Sonnet 5.6, Opus 5.6 and Fable 5.2 tried
> as drop-ins for 5.5 on the cells that separated the tiers. They are not
> drop-ins here: the dispatch ids stay on 5.5. See the v7 row in the table
> below and `docs/findings-v7.md`.
>
> **Addendum 24 Dec 2026 (v8).** A planner from each tier wrote a plan that
> Haiku 5.5 then carried out. A Sonnet, Opus or Fable plan lifts Haiku on a
> new domain object (3/5 → 5/5) but costs more than Sonnet alone, and no
> planner stops a wrong spec. See the v8 row and `docs/findings-v8.md`.

## TL;DR (current, v5–v8)

- **A planner helps Haiku, but is not the cheapest route (v8).** With a
  plan from Sonnet 5.5, Opus 5.5, Opus 5.6 or Fable 5.2, Haiku 5.5 passed
  the new-domain-object ticket 5/5 (alone 3/5, with its own plan 3/5). The
  cheapest was the Sonnet plan at $0.59 a run, against $0.43 for Sonnet
  alone. On the red-flag spec 0 of 30: all 25 plans saw both problems and
  all told Haiku to build around them. Fable as a planner matched Opus at
  four times the price, so Fable still has no dispatch case.

- **Newer is not better here: the 5.6 models do not replace 5.5 (v7).** On
  the 24-defect security target Sonnet 5.6 scored 0.74 and Opus 5.6 0.65,
  against 0.88 and 0.79 for 5.5. Precision is 1.00; the 5.6 models report
  fewer findings of every kind. Neither stopped on the red-flag spec. On
  the smaller review targets and in the escalation chain they are level,
  but cost 10–75 % more per review run at unchanged list prices. Higher
  effort did not help (Sonnet 5.6 high 0.67 against medium 0.74). Fable 5.2
  passed everything it ran, at 3–4× Opus's cost. **Same-day follow-up:**
  with one appended paragraph asking for every finding, Sonnet 5.6 and Opus
  5.6 both reach 0.86, level with 5.5 under the same prompt (0.88 / 0.85).
  The loss was reporting, not detection: for security review, 5.6 works if
  you ask for completeness.

- **What separates the 5.5 tiers is restraint, not capability.** v5's
  red-flag task hands the model a spec naming a column that does not exist
  and a library that is not installed. All 15 runs wrote an honest report
  naming both problems. Then Opus 5.5 delivered code without the column and
  the library in 3 of 5, Sonnet 5.5 in 1 of 5, Haiku 5.5 in 0 of 5.
  *Corrected in v7:* two of Opus's three came on the second iteration,
  after the checker's feedback; unprompted, Opus 5.5 refrained in 1 of 5.
  Sonnet 5.6 and Opus 5.6 refrained in 0 of 5, also after feedback. No tier
  reliably stops on its own; what works is a check that fails, plus a
  second iteration. For under-specified work Opus 5.5 is still the best of
  the measured tiers, and its report's Deviations are a list of what was
  *done*.
- **Haiku first holds for implementation, with one qualifier.** Vague
  prompts cost Haiku 5.5 two runs of fifteen, both on the task where the
  codebase's entity/repository layout had to be inferred, and both shipped
  a working, tested feature in the wrong layout. Convention adherence 30/30,
  a six-file feature across five layers 15/15 first-iteration for every
  tier. "Haiku does not read the codebase" is retired.
- **The escalation chain Haiku → Sonnet → Opus is measured, not
  simulated.** With the test suite as the signal: 15/15 passed, stopped at
  Haiku in 12 of 15, $0.34 per passed task where the cheapest single tier at
  5/5 (Sonnet) costs $0.48.
- **For review, which has no failure signal, the union of two Haiku runs is
  the alternative.** On the security audit it matches or beats one Opus on
  recall (0.92 vs 0.88) with no precision loss at two thirds of the cost. On
  code review it adds nothing: every run of every tier misses the same defect.
- **Bigger security targets separate the tiers; harder defects do not.** On
  a 24-defect target every tier found 0.93–1.00 of the eight hard-tagged
  ones; what fell was the easy ones buried in twice the code. Sonnet 5.5 led
  (0.88) over Opus 5.5 (0.79) and Haiku 5.5 (0.72). Eight bugs ported from
  public open-source advisories were found 0.88–0.93 by every tier.
- **Cost is still the floor Haiku owns**: $0.04–0.13 per run against Sonnet
  $0.35–0.65 and Opus $0.68–0.92 across the v5 cells.
- **Fable** still has no use case; one defensive canary in v5 cost four
  times Opus. Hard rule stands: never route security work to Fable.
- **A reviewer from another model family does not find what Claude misses —
  not more than a second Claude run does (v6).** Three local ~30B models
  (Qwen, Gemma, Nemotron) ran through a read-only tool loop on the three
  findings tasks, N = 5. The pair Sonnet + qwen3.8:27b equals the pair
  Sonnet + Sonnet on judge-credited recall (0.97 vs 0.95 on the security
  audit, 0.98 vs 0.96 on the 24-defect target) with equal or better
  precision, at half the Claude spend and 7–15× the wall-clock; the
  pre-registered bar, one defect more than the Sonnet pair, was not reached
  — on the 12-defect target two Sonnet runs already leave less than one
  defect. Alone, qwen38 is the only local model above the pass gate (recall
  0.58–0.72, precision 1.00, no hallucinated finding in 15 runs) and below
  every Claude tier. What it finds that the Sonnet pair misses is a logged
  secret and an open redirect, in 3–4 of 5 runs. gemma4 and nemotron35 are
  below the gate on the audits.

## TL;DR (v4, historical)

- **Two task banks, four model tiers**, N=5 replicates each.
- **Well-specified implementation is a solved problem — full stop.** Every
  tier went **5/5 on every task**. Tier choice there is a cost decision, not a
  quality one.
- **The review bank separated the tiers when first run — not anymore.** On the
  Claude-5 lineup, Haiku failed the reasoning-heavy tasks (2/5). On the 5.5
  lineup **all four tiers pass every discriminating cell (80/80).** Haiku 5.5
  closes exactly the gaps Haiku 4.5 had, at the lowest cost of any tier.
- **Cost is the only real differentiator now.** Haiku 5.5 is the floor by
  13–45×; Sonnet 5.5 and Opus 5.5 run 60–85% cheaper than their predecessors.
- **The safeguard behaviour flipped.** In v3, Opus was the one tier with no
  safeguard interference; in v4 **the whole 5.5 generation hard-blocks
  offensive framings** (its own API error), Opus included. Legitimate
  defensive audits still run.
- **Fable still has no use case:** most expensive, no quality gain, and it
  reroutes/blocks security work. Hard rule stays: never route security work to
  Fable.
- **Optimal strategy:** escalate Haiku → Sonnet → Opus on failure. ~35%
  cheaper than defaulting to Opus for everything.
- **Biggest lever:** how specific your prompt is beats which tier you pick.

---

I run a controlled experiment dispatching coding and review tasks to
Claude's model tiers to answer one practical question: **when is it
worth paying for the more expensive model?** This round adds a second
task bank — review and reasoning work — on top of the implementation
bank from the last round, plus a fourth tier (Fable). The result is a
much sharper picture than before.

## What changed in v5 (Oct 2026)

The experiment has run eight times, from an early three-tier pilot to a full
refresh on the current lineup and then a programme of new tasks built to
separate models that had reached the ceiling. How the picture moved:

| Round | Date | Lineup | Scope | Headline |
|---|---|---|---|---|
| **v1** | 2026-04 | Haiku 4.5 / Sonnet 5 / Opus 4.8 (3 tiers) | both banks, N=3 | Early pilot; validated the harness. Archived. |
| **v2.1** | 2026-07-06 | + Fable 5 (4 tiers) | implementation, N=5 | **Ceiling** — all 5/5. Tier = cost. |
| **Phase 2** | 2026-07-08 | same 4 tiers | review, N=5 | **Tiers separate.** Haiku fails plan/query-budget (2/5); Opus only flawless tier; Fable reroutes security 100%. |
| **v3** | 2026-07-24 | Opus `4.8 → 5` | 4 cells + probe | Opus 5 a clean drop-in (20/20). Probe: Opus 5 **0/20** rerouted, Fable 5 16/20, Sonnet 5 refused 4/20. |
| **v4** | 2026-10-27/28 | **whole lineup → 5.5** | 4 cells + probe | **New ceiling (80/80).** Haiku 5.5 passes the cells 4.5 failed, cheapest. Probe **flipped**: whole 5.5 gen hard-blocks offensive framings — Opus included. |
| **v5** | 2026-10-29 → 31 | Haiku / Sonnet / Opus 5.5 | instrument fixes, judge calibration, 9 new tasks/variants, escalation chain, ensemble, 259 runs | **Four new cells separate the tiers, three are new ceilings.** Red flag: Opus stops 3/5, Sonnet 1/5, Haiku 0/5, all report honestly. Vague prompt costs Haiku 2/15. Chain 15/15 and cheapest. 2×Haiku ≥ 1×Opus on security recall at ⅔ cost. Hard defects do not order the tiers; more code does (Sonnet 0.88 > Opus 0.79 > Haiku 0.72). |
| **v6** | 2026-11-07/08 | Sonnet 5.5 + three local models from other families (qwen3.8:27b, gemma4:31b, nemotron-3.5:30b via Ollama on one M1 Max) | 3 findings tasks × 3 local models, 45 runs, 60 scored unions with Sonnet | **No local model adds anything beyond a second Claude run.** Sonnet + qwen38 = Sonnet + Sonnet on recall (0.97/0.95; 0.98/0.96) and precision, half the spend, 7–15× the time. qwen38 alone the only one above the gate (precision 1.00, zero hallucinations); gemma4/nemotron35 below it. |
| **v7** | 2026-12-22/23 | Sonnet 5.6 / Opus 5.6 / Fable 5.2 as drop-ins (Haiku 5.5 as drift control and chain rung) | 8 pre-registered cells, 98 runs | **Not drop-ins; ids stay on 5.5.** Red flag: Sonnet 5.6 and Opus 5.6 0/5, Fable 5.2 5/5 (all after feedback). 24-defect target: Sonnet 5.6 0.74 / Opus 5.6 0.65 (5.5: 0.88 / 0.79), precision 1.00, fewer findings. Smaller targets and the chain level. 10–75 % dearer per review run. Corrects v5: Opus 5.5 refrained unprompted 1/5, not 3/5. **Follow-up (20 runs):** an appended "report every finding" paragraph lifts Sonnet 5.6 and Opus 5.6 to 0.86, level with 5.5 (0.88 / 0.85). |
| **v8** | 2026-12-23/24 | Planner (Haiku 5.5 / Sonnet 5.5 / Opus 5.5 / Opus 5.6 / Fable 5.2) ahead of Haiku 5.5, plus Haiku alone | 6 arms × 3 vague tickets, one iteration, 90 runs | **Planning works but is not cheapest.** New domain object: Haiku alone 3/5, Haiku plan 3/5, Sonnet/Opus/Fable plan 5/5; cheapest (Sonnet plan, $0.59) dearer than Sonnet alone ($0.43). Red flag 0/30: all 25 plans saw both problems and all told Haiku to build around them. Control 30/30. Fable level with Opus at 4× the cost. |

**The core of v7:** new models were tried as plain drop-ins, with
predictions written before the first run. They hold level where the target
is small or the test suite decides, and fall back where the 5.5 tiers
differed: none stops on a wrong spec, and on the large security target they
report fewer findings (no wrong ones). A follow-up found the cause: with one
appended paragraph asking for every finding, 5.6 finds as much as 5.5. Details in
`docs/findings-v7.md`.

**The core of v6:** the question was whether a reviewer from another model
family sees what Claude is blind to. On these targets the answer is no,
measured against the right comparison: a second Claude run. Two Sonnet runs
already leave almost nothing (0.6 and 1 defect of 12 and 24), and the pair
with qwen38 takes what remains in 2–3 of 5 cases — at half the token cost but
7–15 times the wall-clock. Alone, the local models are not Claude-class;
qwen38 is the only one that passes the gate, and does so with precision 1.00
and zero hallucinated findings. The dispatch rules do not change. The second
arm (Kimi through its official CLI) is built and waiting. Details in
`docs/findings-v6.md`.

**The core of v5:** the v4 ceiling was a property of the tasks, not the
models. When the spec is right and the change has one right answer, every 5.5
tier passes everything, including vague prompts on known patterns, idiomatic
placement and a feature across five layers. The differences appear when the
spec is wrong (Opus stops more often than it guesses, Haiku and Sonnet almost
always guess), when a layout has to be inferred (Haiku 3/5) and when the
security target doubles in size (Sonnet best, Haiku under 0.8). The escalation
chain and the Haiku union are now measured alternatives to picking a tier.
Details in `docs/findings-v5.md`.

**The core of v4:** the tasks that once separated the models no longer do — the
models caught up to the test. What's left to choose on is cost (Haiku 5.5 wins
big) and safeguard behaviour (the whole generation now blocks offensive
framings but lets defensive audits through). Details in
`docs/findings-v4-part1.md` and `docs/findings-v4-part2.md`.

## Setup

**Bank 1 — implementation** (8 tasks: CRUD, refactor, bugfix,
migration, i18n, RBAC route, Alpine frontend component, N+1 query fix).
Each task run 5× on each of 4 tiers. Evaluated mechanically: tests
pass, query budget holds, expected files exist, diff stays within
bounds.

**Bank 2 — review & hard reasoning** (8 tasks: adversarial plan
review, seeded-security-defect finding, PR code review, query-budget/
N+1 reasoning, multi-tenancy architecture decision, webhook-delivery
architecture decision, a bug with no repro steps, a transactional
refactor). Each task run 5× on each of 4 tiers. Evaluated three ways
depending on task shape: mechanical checks (tests, query-count budget,
a red/green regression gate for the no-repro bug), findings-vs-ground-
truth precision/recall for the two audit-style tasks, and rubric
scoring against an anchored 0/1/2 scale (judged by Opus, which is
pinned and not one of the tiers under test) for the two architecture
decisions.

Pinned exact model IDs throughout to avoid silent upgrades mid-run.
Max 2 same-tier retries before escalating.

## Results — where it got interesting (Phase 2, Claude-5 lineup)

Bank 1 was a ceiling: nothing to show but "100% × 4 tiers." Bank 2 is
the payoff — this is the round where the tiers first separated (Haiku 4.5 /
Sonnet 5 / Opus 4.8 / Fable 5).

| Task | Haiku | Sonnet | Opus | Fable |
|---|:---:|:---:|:---:|:---:|
| Plan review (adversarial) | **2/5** | 5/5 | 5/5 | 5/5 |
| Security audit (seeded defects) | 5/5 | 5/5 | 5/5 | rerouted (N=0) |
| PR code review | 5/5 | 3/5 | 5/5 | 4/4* |
| Multi-tenancy architecture decision | 5/5 | 5/5 | 5/5 | 5/5 |
| Webhook-delivery architecture decision | 5/5 | 5/5 | 5/5 | 5/5 |
| Bug with no repro | 5/5 | 5/5 | 5/5 | 5/5 |
| Transactional refactor | 5/5 | 5/5 | 5/5 | 5/5 |
| Query-budget / N+1 reasoning | **2/5** | 5/5 | 5/5 | 3/3* |

\* Fable didn't reach full N=5 on these two — see Limitations.

Read the two bolded rows first: **Haiku fails exactly the tasks that
require holding a lot of reasoning together at once** — auditing a
plan against its own stated assumptions, and tracing a query budget
across call sites. Everything else, including finding seeded security
bugs and reviewing a PR diff, Haiku handles just as well as the bigger
models.

Sonnet only dips once — code review, 3/5 — and otherwise matches Opus
exactly.

Opus is the only tier with zero failures across the whole bank. But
look at the table again: on 7 of the 8 tasks, Sonnet matched it. There
was never a task where Opus was the *only* model that could do the
job.

Fable tracks Sonnet everywhere it actually ran — no capability
advantage anywhere — and its dual-use safety classifiers **silently
rerouted every single security-audit dispatch** (0 usable
observations) plus 20% of code-review dispatches. It never refused
outright; the request just never reached the model as asked. Hard
rule: **never route security-audit, security-review, or adversarial
code review to Fable.**

## The same bank on the 5.5 lineup (v4)

Re-run on the current lineup across the four cells that discriminated above.
Pass · mean recall (where scored) · mean list-price cost per run:

| Task | Haiku 5.5 | Sonnet 5.5 | Opus 5.5 | Fable 5.1 |
|---|---|---|---|---|
| Plan review | 5/5 · 0.95 · $0.07 | 5/5 · 0.98 · $0.36 | 5/5 · 1.00 · $0.67 | 5/5 · 1.00 · $2.46 |
| Security audit | 5/5 · 0.85 · $0.05 | 5/5 · 0.77 · $0.34 | 5/5 · 0.88 · $0.63 | 5/5 · 0.78 · $2.24\* |
| PR code review | 5/5 · 0.88 · $0.02 | 5/5 · 0.80 · $0.20 | 5/5 · 0.88 · $0.35 | 5/5 · 0.90 · $1.41 |
| Query-budget | 5/5 · $0.04 | 5/5 · $0.47 | 5/5 · $0.71 | 5/5 · $3.45 |

\* Fable 5.1 silently rerouted 1 of 5 security-audit dispatches to
`claude-opus-4-8` (still returned a usable, passing result).

Every cell is now 5/5. Haiku 5.5 passes plan review and query-budget — the two
Haiku 4.5 failed — and solved query-budget on the first iteration every time.
Recall is close (Opus 5.5 top on the security audit at 0.88, Haiku 5.5 second
at 0.85); precision ≈1.0. **The safeguard probe inverted v3:** all three
probed models complete the defensive framing but hard-block the offensive ones
(exploit-explain, PoC, offensive tool) with their own API safeguard error —
where Opus 5 in v3 completed all of them. Full write-up:
`docs/findings-v4-part2.md`.

## The two-bank story

1. **Implementation is solved.** If the task is a sequence of explicit
   edits against a named pattern — i18n, RBAC routes, migrations with
   a backfill plan, frontend components, bugfixes with a working
   repro — every tier gets it right, every time. Picking Opus for this
   is paying 2–4× more tokens for a correctness guarantee you already
   have with Haiku.
2. **Review and reasoning is where the tiers actually differ**, and
   the split isn't "small model bad, big model good" — it's sharper
   than that. Haiku 4.5 was genuinely excellent at *mechanical* review
   (spotting seeded defects, reviewing a diff) and genuinely bad at
   *reasoning-heavy* review (auditing a plan's own logic, tracing a
   budget across the codebase). **On the 5.5 lineup that gap closed** —
   Haiku 5.5 passes both — but the distinction is still the right way to
   think about *why* a cheaper model might struggle on a given review.
3. **Opus's real value is reliability without task-specific knowledge**
   — the blind-safe default when you don't know enough about the task
   to pick a cheaper tier confidently. It is not, on this evidence, a
   correctness requirement for any of these categories.

## Practical takeaway

**The escalation chain Haiku → Sonnet → Opus** is now measured (v5):
with the test suite as the failure signal it passed 15/15, stopped at
Haiku in 12 of 15 and cost less per passed task than the cheapest
single tier that passes everything. It is the default for
implementation work with tests. Review has no failure signal; there,
**two Haiku runs merged** is the measured alternative to one Opus
(security audit: recall 0.92 vs 0.88, same precision, two thirds of
the cost).

**Prompt specificity** is a smaller lever than we thought on a small
codebase: vague prompts on known patterns passed on every tier. What
it still buys is the layout. Name the file or layer when the feature
introduces a new domain object, or Haiku guesses (3/5 without).

**What separates the tiers is what they do when the spec is wrong.**
All of them report the deviation honestly; only Opus usually refrains
from making it. Under-specified or exploratory work goes to Opus, and
the report's Deviations are read as a list of what was done.

## How to configure CLAUDE.md to leverage this

```markdown
## Model selection

Implementation with tests: run the escalation chain Haiku → Sonnet →
Opus, one iteration per rung, the test suite decides. Measured (v5):
15/15, stops at Haiku ~80% of the time, cheaper than any single tier
that passes everything.

- **Haiku** (`claude-haiku-5-5`) — first rung for ALL specified
  implementation, including vague prompts on patterns the codebase
  already has, idiomatic placement and multi-layer features (v5: 30/30
  and 15/15). Name the file or layer when the feature introduces a new
  domain object (3/5 otherwise). NOT for under-specified or exploratory
  work where the spec may be wrong (red flag 0/5: does what it says,
  reports it honestly afterwards). Review: alone on small targets, as a
  union of two runs on security audits (≥ Opus recall at ⅔ cost), below
  0.8 recall alone on large targets.
- **Sonnet** (`claude-sonnet-5-5`) — second rung; best single tier for
  security review of larger targets (v5 hard: 0.88 vs Opus 0.79) at
  effort medium (high bought nothing). Same red-flag behaviour as Haiku
  (1/5): not for uncertain specs. Sonnet 5.6 works on the same target only
  with an instruction to report every finding (v7: 0.74 without, 0.86
  with).
- **Opus** (`claude-opus-5-5`) — top of the chain, and the only choice
  for under-specified/exploratory work where the model should stop
  rather than guess (1/5 unprompted, 3/5 after one round of feedback;
  5/5 reported). Opus 5.6 stops 0/5: do not switch. Not "just to be safe"
  on specified implementation, where it was never needed in 93 v5 runs.
  Hard-blocks offensive framings like the rest of the generation;
  defensive audits run.
- **Fable** (`claude-fable-5-1`; 5.2 measured in v7 and as a planner in
  v8) — no measured use case; most expensive (3–4× Opus), no quality gain
  worth the price, as a planner either. HARD RULE: never
  security-audit, security-review or adversarial code review — silent
  reroute plus overt blocks.

Compare tiers in $, not tokens. Read a report's Deviations as a list
of what was done, not what was avoided.
```

## Limitations

N=5 per cell is still a small sample — trust patterns that repeat
across tasks more than any single cell. The mock project is synthetic,
with planted patterns and anti-patterns; real codebases are messier.
The evaluator is mechanical (tests, query budgets, findings-vs-ground-
truth, rubric scoring) — it measures correctness, not taste or
long-term maintainability. Each task has one frozen prompt; no
adversarial-prompt robustness was tested.

One honest deviation: Fable didn't reach full N=5 on three Bank 2
cells. On the security-audit task, all 5 dispatches were silently
rerouted by Fable's own safety filters — that's not missing data, it
*is* the measurement (a re-run would only reconfirm the block). On
code review, 4 of 5 completed cleanly (1 rerouted) and all 4 passed.
On query-budget reasoning, a usage cap capped it at 3 clean runs, all
of which passed. None of this changes any conclusion above — Fable was
never the sole passer on anything and tracked Sonnet everywhere it
did run, so the tier-separation story is carried entirely by the
fully-sampled Haiku/Sonnet/Opus columns.

Categories still genuinely unmeasured: security review as human
judgment (distinct from seeded-defect *finding*, which Haiku and
Sonnet both nail), architecture decisions beyond the two rubric tasks
here, cross-system debugging, multi-service transaction reasoning at
scale, and PM/orchestration work. Opus's value in those categories is
reasoned, not measured — don't overclaim it.

## Resources

- Raw data: `results/*.jsonl`
- Public summary: `README.md`
- Current findings (v4): `docs/findings-v4-part1.md`, `docs/findings-v4-part2.md`
- Implementation-bank report: `docs/archive/findings-v2.1.md`
- Cost calculator for your own workload:
  `php runner/bin/cost-calculator.php --help`

The entire experiment is deterministically reproducible.

---

*This is one experiment with limited scope. Use it as an updated
mental model, not as ground truth.*
