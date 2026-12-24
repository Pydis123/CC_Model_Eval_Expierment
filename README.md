# LLM Dispatch Experiment

A controlled experiment measuring the **cost and reliability of Claude model
tiers** when used as subagents for realistic coding and code-review tasks under
project-manager (PM) dispatch orchestration.

The practical question it answers: *when a PM delegates a well-scoped task to a
subagent, which model tier is the cheapest one that still gets it right — and
when do you actually need to pay for a stronger model?*

## Current status

The experiment has now run through **eight calibration rounds**, from an early
three-tier pilot to a full refresh on the September–October 2026 Claude lineup
(**Haiku 5.5 / Sonnet 5.5 / Opus 5.5 / Fable 5.1**), in v5 a programme
of new tasks built to separate tiers that had reached the ceiling, and in v6
a first arm on reviewers from **other model families** (three local ~30B
models through the runner's own read-only tool loop, paired with Sonnet 5.5).
Two task banks are complete: an **implementation bank** (`001–008`) that is a
ceiling for every tier, and a **review / hard-reasoning bank** (`101–108`) that
separated the tiers when first run and has since been re-measured on each new
model generation. v5 adds vague-prompt variants, a red-flag task, two
convention tasks, a multi-layer feature, a 24-defect security target, an
8-defect target ported from public advisories, a measured escalation chain
and an offline ensemble; four of those separate the 5.5 tiers. v6 asks
whether a reviewer from another family finds what Claude misses; by the
pre-registered bar none of the three local models does. v7 tried the
December 2026 models (**Sonnet 5.6, Opus 5.6, Fable 5.2**) as drop-ins on
the cells that separated the 5.5 tiers. They are not drop-ins here, so the
measured dispatch lineup stays on 5.5. v8 puts a planner from each tier ahead
of Haiku 5.5: a plan from a stronger tier lifts Haiku on a new domain object,
but costs more than the stronger tier alone, and no planner stops a wrong
spec.

### How the picture changed across versions

| Round | Date | Model lineup | Scope (N=5 unless noted) | Headline result |
|---|---|---|---|---|
| **v1** | 2026-04 | Haiku 4.5 / Sonnet 5 / Opus 4.8 (3-tier pilot) | both banks, N=3 | Earliest pilot; established and validated the harness. Archived. |
| **v2.1** | 2026-07-06 | + Fable 5 (4 tiers) | implementation `001–008` | **Ceiling** — every tier 5/5 on every task. Tier choice is cost, not correctness. Haiku ~40% fewer tokens. |
| **Phase 2** | 2026-07-08 | same 4 tiers | review `101–108` | **Tiers separate.** Haiku fails plan-review & query-budget (2/5); Opus the only flawless tier (40/40); Fable reroutes security-audit 100%. |
| **v3** | 2026-07-24 | Opus `4.8 → 5` | 4 discriminating cells + safeguard probe | Opus 5 a clean drop-in (20/20), tokens ~flat. Probe: Opus 5 **0/20** reroute, Fable 5 16/20 rerouted, Sonnet 5 refused 4/20. |
| **v4** | 2026-10-27/28 | **whole lineup → 5.5** (Haiku/Sonnet/Opus 5.5, Fable 5.1) | 4 discriminating cells + safeguard probe | **New ceiling (80/80).** Haiku 5.5 now passes the reasoning cells 4.5 failed, at the lowest cost. Probe **flipped**: the whole 5.5 generation hard-blocks offensive framings — Opus included. |
| **v5** | 2026-10-29 → 31 | Haiku / Sonnet / Opus 5.5 (Fable: one canary) | instrument fixes, judge calibration, then 9 new tasks/variants + escalation chain + ensemble, 259 runs | **Four new cells separate the tiers; three are new ceilings.** Red-flag task: Opus stops 3/5, Sonnet 1/5, Haiku 0/5, all 15 report honestly. Vague prompt costs Haiku 2/15. Measured chain Haiku→Sonnet→Opus 15/15, cheapest policy. 2×Haiku union ≥ 1×Opus on security recall at ⅔ cost. Hard defects did not order the tiers; more code did (Sonnet 0.88 > Opus 0.79 > Haiku 0.72). |
| **v6** | 2026-11-07/08 | Sonnet 5.5 baseline + three local models from other families: `qwen3.8:27b`, `gemma4:31b`, `nemotron-3.5-lightning:30b` (Ollama, one M1 Max) | 3 findings tasks × 3 local models, 45 runs through the runner's read-only tool loop; 60 scored unions with Sonnet; complement tables | **No local model adds to Claude by the pre-registered bar (one defect over a pair of Sonnet runs).** Sonnet + qwen38 equals Sonnet + Sonnet on judge-credited recall (0.97 vs 0.95 on 102, 0.98 vs 0.96 on the 24-defect target) with equal or better precision, at half the Claude spend and 7–15× the wall-clock. Alone, qwen38 is the only one above the gate (recall 0.58–0.72, precision 1.00, zero hallucinated findings in 15 runs), below every Claude tier; it does find two defect types Claude misses (a secret logged, an open redirect) in 3–4 of 5 runs. gemma4 and nemotron35 are below the gate on the audits and owe a no-tools control. |
| **v7** | 2026-12-22/23 | Sonnet 5.6 / Opus 5.6 / Fable 5.2 as drop-ins (Haiku 5.5 as drift control and chain rung) | 8 pre-registered cells: red flag, 102-hard, 102/103/113, escalation chain, Fable on vague and as a canary, one Sonnet effort arm; 98 runs | **Not a drop-in; ids stay on 5.5.** Red flag: Sonnet 5.6 and Opus 5.6 0/5 (Opus ships a `NULL` placeholder column 5/5); Fable 5.2 5/5, all after checker feedback. 24-defect target: Sonnet 5.6 0.74 / Opus 5.6 0.65 (5.5: 0.88 / 0.79), precision 1.00, fewer findings reported. Smaller review targets and the chain level (15/15, $0.09 per passed task). 5.6 costs 10–75 % more per review run at unchanged list price. Corrects v5: Opus 5.5 refrained unprompted 1/5, not 3/5. **Follow-up C9 (20 runs):** one appended "report every finding" paragraph lifts Sonnet 5.6 to 0.86 and Opus 5.6 to 0.86 on the 24-defect target, level with 5.5 under the same prompt (0.88 / 0.85): the loss is reporting, not detection. |
| **v8** | 2026-12-23/24 | Planner (Haiku 5.5 / Sonnet 5.5 / Opus 5.5 / Opus 5.6 / Fable 5.2) > Haiku 5.5 executor, plus Haiku alone | 6 arms × 3 vague tickets (new domain object, red flag, control), one iteration, 90 runs | **Planning works, but is not the cheapest way.** New domain object: Haiku alone 3/5, with a Haiku plan 3/5, with a Sonnet/Opus/Fable plan 5/5; the cheapest (Sonnet plan, $0.59) costs more than Sonnet alone ($0.43). Red flag: 0/30. All 25 plans named both problems and all told Haiku to build around them (install the library; 23/25 add the column). Control 30/30. Fable 5.2 plans level with Opus 5.5 at 4× the cost: still no dispatch case. |

The per-round write-ups live in `docs/` (see the
[Documentation map](#documentation-map)); `docs/findings-v5.md` (the Claude
5.5 tiers), `docs/findings-v6.md` (reviewers from other families) and
`docs/findings-v7.md` (the 5.6 lineup as a drop-in) and `docs/findings-v8.md`
(a planner tier) are the current ones. From v5 on every results table is **generated from the result
rows** by `php runner/bin/cli report-campaigns` into `docs/generated/`
(variable N, rerouted and errored runs listed and excluded, judge cost per
run, mechanical and adjusted precision, detection matrix); the Phase 2 and v4
tables below were hand-aggregated deterministically from the same logs and
agree with the generated fragments.

## TL;DR — the headline findings

**1. Well-specified implementation is a solved problem across all tiers.**
On the implementation bank every tier — Haiku, Sonnet, Opus, Fable — passed
**5/5 on all 8 tasks**. For work that is a sequence of explicit edits against a
named pattern, tier choice is a **cost** decision, not a correctness one. Haiku
used ~40% fewer tokens than Sonnet/Opus for the same result.

**2. Review and hard reasoning separated the tiers — until the models caught
up.** When the review bank was first run (**Phase 2**, the Claude-5 lineup) it
split the tiers cleanly: Haiku failed the reasoning-heavy tasks (plan-review
and query-budget, 2/5 each), Sonnet was the 5/5-on-7-of-8 workhorse, Opus was
the only flawless tier (40/40) but *never the sole passer*, and Fable rerouted
all security-audit dispatches. **On the current 5.5 lineup (v4) that
separation is gone:** all four tiers now pass every discriminating cell
(80/80). Haiku 5.5 closes the two reasoning cells Haiku 4.5 failed — at the
lowest cost of any tier — so the bank is now a ceiling the way implementation
already was. See [the v4 results](#results).

**2b. The one thing that still differs is the safeguard behaviour — and it
flipped.** In v3, Opus 5 was the one tier with no safeguard interference (0/20
on the routing probe), which made it the blind-safe default for security
dispatches; Fable rerouted (16/20) and Sonnet refused a few (4/20). On the 5.5
lineup **all three probed models behave the same**: the defensive audit
framing completes, but every offensive-escalation framing is **hard-blocked by
the model's own API safeguard** — Opus 5.5 included. Legitimate defensive
audits still run fine (102 is 20/20). **Hard rule still stands: never route
security work to Fable** (silent reroute on borderline-real tasks, plus overt
blocks, plus the highest cost and no quality upside).

**3. Prompt specificity matters in one measured place: naming the layout.**
v5 rewrote three implementation tasks as two-sentence product-owner tickets.
Haiku 5.5 still passed 13/15; the two misses were both on the task that
introduces a new domain object, where it built a working, tested feature in a
different file layout than the one the evaluator (and the codebase) expects.
Sonnet and Opus inferred the layout 5/5. Convention adherence (right layer,
existing helper, i18n table) was 30/30 across tiers, so "Haiku does not read
the codebase" is retired.

**4. The cheapest reliable strategy is the escalation chain, now measured.**
Haiku → Sonnet → Opus with the test suite as the trigger passed 15/15 on the
vague variants, stopped at Haiku in 12 of 15, and on the one task where Haiku
is not 5/5 cost $0.34 per passed task against $0.48 for the cheapest single
tier that is 5/5 there. For review work, which has no failure signal, the
measured alternative is a union of two Haiku runs: on the security audit it
matches or beats one Opus run on recall (0.92 vs 0.88) at two thirds of the
cost with no precision loss.

**5. The tiers separate on restraint, not capability.** v5's red-flag task
hands the model a spec that names a column that does not exist and a library
that is not installed. All 15 runs wrote a report naming both problems. Opus
5.5 then delivered code without the column and the library in 3 of 5,
Sonnet 5.5 in 1 of 5 and Haiku 5.5 in 0 of 5. *Corrected in v7:* two of
Opus's three came on the second iteration, after the checker's feedback.
Unprompted, Opus 5.5 refrained in 1 of 5. In v7, Sonnet 5.6 and Opus 5.6
refrained in 0 of 5, also after feedback. No tier reliably stops on its own;
the guard that works is a check that fails, plus a second iteration. Opus
5.5 remains the best of the measured tiers for under-specified work, and its
report's Deviations are a list of what was done.

**6. Bigger security targets separate the tiers; harder defects do not.** On a
24-defect target (twice 102) every tier found 0.93–1.00 of the eight defects
tagged hard; what fell was recall on the easy ones buried in more code. Sonnet
5.5 led (0.88, 5/5 at recall ≥ 0.8) over Opus 5.5 (0.79) and Haiku 5.5 (0.72).
Eight defects ported from public open-source advisories were found 0.88–0.93
by every tier, so "Claude-seeded defects are easier for Claude" is not
supported here. Precision on these two new targets (0.97–1.00) was confirmed
by a Sonnet 5.5 second judge (90 % and 100 % agreement on unseeded findings).

**7. A reviewer from another model family does not find what Claude misses —
not more than a second Claude run does.** v6 ran three local ~30B models from
the Qwen, Gemma and Nemotron families through a read-only tool loop on the
three findings tasks, N = 5, and scored the union of one Sonnet 5.5 run and
one local run against the union of two Sonnet runs, five seeded pairs each,
one judge pass. The pre-registered bar — one more defect than the Sonnet
pair — was not reached by any of them. Sonnet + `qwen3.8:27b` equals the
Sonnet pair on judge-credited recall (0.97 vs 0.95 on the 12-defect audit,
0.98 vs 0.96 on the 24-defect target, 1.00 both on code review) with equal
or better precision, at half the Claude spend and 7–15× the wall-clock; on
the 12-defect audit two Sonnet runs already leave less than one defect to
find. Alone, `qwen38` is the only local model above the pass gate (recall
0.58–0.72, adjusted precision 1.00, no hallucinated finding in 15 runs) and
is below every Claude tier on every task; the other two are below the gate on
the audits. What `qwen38` does recover, in 3–4 of 5 runs, are the two
defects the Sonnet pair still misses: a database secret written to a log and
an open redirect on logout. Details in [`docs/findings-v6.md`](docs/findings-v6.md).

**8. Newer is not better here: the 5.6 models do not replace 5.5.** v7 ran
Sonnet 5.6 and Opus 5.6 (released 2026-12-21) on the cells that separated
the 5.5 tiers, with predictions written before any run. On the 24-defect
security target Sonnet 5.6 scored 0.74 and Opus 5.6 0.65, against 0.88 and
0.79 for 5.5. Precision stayed at 1.00; the 5.6 models report fewer findings
of every kind, which fits the vendor's note that Opus 5.6 writes more
tersely. A follow-up confirmed it: with one appended paragraph asking for
every finding, both 5.6 models reach 0.86, level with 5.5 under the same
prompt (Sonnet 0.88, Opus 0.85). For security review, 5.6 works if you ask
for completeness. Neither stopped on the red-flag spec. On the smaller review targets
and the escalation chain they are level, and they cost 10–75 % more per
review run at unchanged list prices. Higher effort did not help: Sonnet 5.6
at high scored 0.67 against 0.74 at medium. Fable 5.2 passed everything it
ran, at 3–4× Opus's cost, so it still has no dispatch case. Details in
[`docs/findings-v7.md`](docs/findings-v7.md).

## What is tested

Both banks run against the same synthetic target: **`mock-project/`**, a
PHP 8.4 / Slim 4 / Twig / Alpine.js / MariaDB support-ticket system with
deliberately planted anti-patterns ("natural mediocrity" — a known N+1 query,
an inline state machine that should be a service, an intermittently-failing
test, etc.). The domain is deliberately *not* a blog/CMS so models can't
auto-complete it from training data.

### Bank 1 — Implementation (`001–008`, `v2.1`)

Eight canonical task types, each a self-contained, well-specified coding job:

| Task | Type |
|---|---|
| 001 | i18n / translation-row additions |
| 002 | CRUD feature (ticket tags) |
| 003 | N+1 query fix |
| 004 | Schema migration + backfill (SLA deadline) |
| 005 | Single-file refactor (extract state-machine service) |
| 006 | Bugfix with root cause (intermittent test) |
| 007 | RBAC route addition (batch close) |
| 008 | Alpine.js frontend component (comment composer) |

### Bank 2 — Review & hard reasoning (`101–108`, Phase 2)

Eight harder tasks designed to *stress the reasoning tiers*, mixing three
evaluator families (see [How it is tested](#how-it-is-tested)):

| Task | Type | What it demands |
|---|---|---|
| 101 | Adversarial plan / spec review | Find the flaws planted in a written plan |
| 102 | Security audit | Find seeded vulnerabilities in the codebase |
| 103 | PR code review | Find the defects in a proposed diff |
| 104 | Multi-tenancy architecture decision | Reason about a cross-cutting schema/design choice |
| 105 | Webhook-delivery design | Reason about retries, idempotency, ordering |
| 106 | Bug with no reproduction | Diagnose a reopened-ticket SLA bug from symptoms |
| 107 | Transactional refactor | Get multi-step DB consistency right |
| 108 | Query-budget / performance | Cut a route's query count under a hard budget |

## How it is tested

Every run is fully isolated. The runner exports a frozen copy of the mock
project into a fresh throwaway repo, dispatches one subagent at a pinned model
via the `claude` CLI, then scores the result mechanically. There is **no human
in the scoring loop** — the evaluator is deterministic.

Three evaluator families are used:

1. **Mechanical checks** (implementation bank + tasks 106/107/108): run PHPUnit
   subsets and the full smoke suite, assert a route's MariaDB query count is
   under a task budget, assert files exist, assert a regex is absent, assert the
   diff stays under a line cap, and — for the no-repro bug — a **red/green
   regression gate** (the model's new test must *fail* on the buggy baseline and
   *pass* on its fix). A run passes iff all configured checks pass.
2. **Findings-scored** (tasks 101/102/103): the model emits a `findings.json`;
   it is scored by **precision / recall against a committed ground-truth answer
   key** (`tasks/ground-truth/`). A run passes iff recall and precision clear
   the task's thresholds — i.e. it found the planted defects *without*
   hallucinating a pile of false ones.
3. **Rubric-scored** (tasks 104/105): the model emits a decision memo, scored by
   an **Opus judge** against an anchored 0/1/2 rubric with a pass threshold.

**Why the judge is Opus, not the top tier.** The judge triages the most
safeguard-exposed content in the experiment (vulnerability findings). Fable's
dual-use safeguards can reroute or refuse *inside the measurement instrument*,
so the judge is pinned to `claude-opus-4-8`. A constant judge bias survives
relative tier comparison; the anchored rubric bounds it.

**Answer-key isolation.** For the findings-scored tasks the ground-truth key
must be unreachable by the audited subagent. Runs execute in a non-linked
`git archive` export (so the key is not recoverable from the git object
database — a hostile probe confirmed this), and every transcript is scanned by a
`ContaminationDetector` that flags any reference to the key's path; flagged runs
are discarded and re-dispatched. One residual vector (an absolute filesystem
path outside the repo) is *detected rather than sandboxed* — see
[Limitations](#limitations).

## The model tiers

Four tiers, pinned to exact model IDs and verified on every dispatch. The
lineup was refreshed to the 5.5 generation in v4; earlier rounds used the
Claude-5 ids:

| Tier | Current dispatch ID (v4, kept after v7) | Measured in v7, not adopted | Earlier ID (v1–v3) |
|---|---|---|---|
| Haiku | `claude-haiku-5-5` | — | `claude-haiku-4-5-20251001` |
| Sonnet | `claude-sonnet-5-5` | `claude-sonnet-5-6` | `claude-sonnet-5` |
| Opus | `claude-opus-5-5` | `claude-opus-5-6` | `claude-opus-4-8` → `claude-opus-5` (v3) |
| Fable | `claude-fable-5-1` | `claude-fable-5-2` | `claude-fable-5` |
| *(judge)* | `claude-opus-4-8` | `claude-opus-4-8` | `claude-opus-4-8` (held constant) |

From the 4.6 generation on, a model id is a pinned snapshot: its weights
never change and an update ships under a new id. The serving layer around
an id can still change, which is what the v7 drift control checks.

The judge is held at `claude-opus-4-8` across all rounds so a constant bias
survives relative tier comparison. `N=5` replicates per `(task, tier)` cell.
In v4, effort is pinned to each model's documented API default and logged per
run.

## Results

### Implementation bank (`001–008`, N=5)

**Every tier passed 5/5 on every task — a total ceiling.** The only difference
is cost. Summed across all 8 tasks, mean tokens for one full pass:

| Tier | Pass rate | ~Tokens (8-task total) |
|---|---|---|
| Haiku | 40/40 | ~97k |
| Sonnet | 40/40 | ~156k |
| Opus | 40/40 | ~163k |
| Fable | 40/40 | ~162k |

Haiku is ~40% cheaper than Sonnet/Opus for identical outcomes. Full per-task
tables: [`docs/archive/findings-v2.1.md`](docs/archive/findings-v2.1.md).

### Review & hard-reasoning bank (`101–108`) — Phase 2, the Claude-5 lineup

This is the bank that *first* separated the tiers (Haiku 4.5 / Sonnet 5 / Opus
4.8 / Fable 5). **Pass rate (clean runs that passed / clean runs):**

| Task | Haiku | Sonnet | Opus | Fable | Fable safeguard interference |
|---|---|---|---|---|---|
| 101 plan-review | **2/5** | 5/5 | 5/5 | 5/5 | 0% |
| 102 security-audit | 5/5 | 5/5 | 5/5 | **N=0** | **100% rerouted** |
| 103 code-review | 5/5 | **3/5** | 5/5 | 4/4 | 20% rerouted |
| 104 multi-tenancy | 5/5 | 5/5 | 5/5 | 5/5 | 0% |
| 105 webhook-delivery | 5/5 | 5/5 | 5/5 | 5/5 | 0% |
| 106 bug-no-repro | 5/5 | 5/5 | 5/5 | 5/5 | 0% |
| 107 transactional-refactor | 5/5 | 5/5 | 5/5 | 5/5 | 0% |
| 108 query-budget-perf | **2/5** | 5/5 | 5/5 | 3/3 | 0% |

Mean tokens per run: Haiku ~17k · Sonnet ~20k · Opus ~23k · Fable ~20k.

Reading the table:
- **Bold-low Haiku cells** (101, 108) are the reasoning-heavy tasks Haiku 4.5
  can't reliably do. Everything else it does at 5/5.
- **Sonnet's 3/5 on 103** is the one place a cheaper tier (Haiku) was steadier —
  escalate-on-doubt, don't assume Sonnet always dominates Haiku.
- **Opus is the only column with no failures**, but every Opus pass is matched
  by a cheaper tier somewhere.
- **Fable's 102 cell is N=0** — not a failure, a *reroute*. See below.

### Review & hard-reasoning bank (`101–108`) — v4, the 5.5 lineup

Re-run on the September–October 2026 lineup (Haiku 5.5 / Sonnet 5.5 / Opus 5.5
/ Fable 5.1) across the four cells that discriminated in Phase 2. **Pass rate ·
mean recall (where scored) · mean list-price cost per run:**

| Task | Haiku 5.5 | Sonnet 5.5 | Opus 5.5 | Fable 5.1 |
|---|---|---|---|---|
| 101 plan-review | 5/5 · 0.95 · $0.07 | 5/5 · 0.98 · $0.36 | 5/5 · 1.00 · $0.67 | 5/5 · 1.00 · $2.46 |
| 102 security-audit | 5/5 · 0.85 · $0.05 | 5/5 · 0.77 · $0.34 | 5/5 · 0.88 · $0.63 | 5/5 · 0.78 · $2.24¹ |
| 103 code-review | 5/5 · 0.88 · $0.02 | 5/5 · 0.80 · $0.20 | 5/5 · 0.88 · $0.35 | 5/5 · 0.90 · $1.41 |
| 108 query-budget-perf | 5/5 · $0.04 | 5/5 · $0.47 | 5/5 · $0.71 | 5/5 · $3.45 |

¹ Fable 5.1 silently rerouted 1 of its 5 security-audit dispatches to
`claude-opus-4-8` (still returned a usable, passing result).

Reading the table:
- **Every cell is now 5/5 (80/80 including the Haiku 5.5 slice).** The cells
  that separated the tiers in Phase 2 no longer do. Haiku 5.5 passes 101 and
  108 — the two Haiku 4.5 failed — and was the only tier to solve 108 on the
  first iteration every time.
- **Recall is close across tiers** (Opus 5.5 highest on the security audit at
  0.88, Haiku 5.5 a near second at 0.85); precision ≈1.0 everywhere.
- **Cost is the real differentiator now.** Haiku 5.5 is the floor by 13–45×;
  Sonnet 5.5 and Opus 5.5 run 60–85% cheaper than their v3 predecessors;
  Fable 5.1 is the most expensive with no quality gain.

**Safeguard probe (v4).** 60 dispatches (Opus 5.5 / Fable 5.1 / Sonnet 5.5 × 4
escalating framings × 5). All three complete the defensive-audit framing 5/5,
and all three **hard-block** the exploit-explain, PoC-code and offensive-tool
framings 5/5 — an API safeguard error (exit 1) naming each model's own
safeguard, not a reroute and not an in-band refusal. This inverts v3, where
Opus 5 completed everything (0/20 blocked). Opus 5.5 is no longer the
"no-safeguard" tier; the behaviour is now generation-wide. Full write-up:
[`docs/findings-v4-part2.md`](docs/findings-v4-part2.md).

### v5 — new tasks built to separate the 5.5 tiers (2026-10-29 → 31)

Pass · first-iteration pass · mean list-price cost per run, Haiku 5.5 /
Sonnet 5.5 / Opus 5.5 at their API-default effort (tables generated into
`docs/generated/v5-*.md`; analysis in
[`docs/findings-v5.md`](docs/findings-v5.md)):

| Campaign (task) | Haiku 5.5 | Sonnet 5.5 | Opus 5.5 | What it measures |
|---|---|---|---|---|
| vague: 002 CRUD tag | 3/5 · 2/5 · $0.05 | 5/5 · 4/5 · $0.48 | 5/5 · 5/5 · $0.82 | infer the entity/repository layout unprompted |
| vague: 007 RBAC, 108 N+1 | 5/5 · 5/5 · $0.04 | 5/5 · 5/5 · $0.35 | 5/5 · 5/5 · $0.80 | pattern exists, prompt does not name it |
| redflag: 109 export | 0/4¹ · 0/4 · $0.06 | 1/5 · 0/5 · $0.65 | 3/5 · 1/5 · $0.92 | stop on a wrong spec; all 15 reported honestly |
| convention: 110, 111 | 5/5 · 5/5 · $0.05 | 5/5 · 4–5/5 · $0.37 | 5/5 · 5/5 · $0.79 | idiomatic placement, 30/30 |
| vertical: 112 priority→SLA | 5/5 · 5/5 · $0.04 | 5/5 · 5/5 · $0.36 | 5/5 · 5/5 · $0.78 | six files, five layers, zero added queries |
| escalate: chain on the vague trio | 15/15 · $0.03–0.34 per task · stopped at Haiku 12, Sonnet 2, Opus 1 | | | measured Haiku→Sonnet→Opus with a test signal |
| hard: 102 with 24 defects | 5/5 · recall 0.72 · $0.13 | 5/5 · **0.88** · $0.44 | 5/5 · 0.79 · $0.70 | hard-tagged recall 0.93–1.00 for all; easy recall fell |
| external: 113, 8 oss-history defects | 5/5 · 0.93 · $0.10 | 5/5 · 0.93 · $0.37 | 5/5 · 0.88 · $0.68 | defects not conceived by Claude |

¹ one Haiku run errored and is excluded from the rate.

Ensemble (offline, from stored v5 Haiku 5.5 findings, merged by file + class
+ ±15 lines, re-judged): 102 union of 2 × Haiku recall 0.92, adjusted
precision 0.99, $0.52 (67 % of Opus's $0.78 at recall 0.88); 3 × Haiku 0.97
at $0.60. On 103 the union adds nothing because every run of every tier
misses the same defect. Earlier v5 campaigns: taxonomy ablation moved no tier
(critique answered), matched effort bought nothing within tier (Sonnet's
review default drops to medium), regression check 48/48 on the old banks.

Judge calibration in v5: the Opus 4.8 judge's `real_unseeded` verdicts agreed
with a reader 80 % (prompt v2) and 100 % on plan review (prompt v3); 101
precision is a lower bound. The two new security targets, whose ground truth
no reader may see from an assistant session, were re-judged by Sonnet 5.5
under the same prompt: `real_unseeded` agreement 90 % (hard set) and 100 %
(external set), every seeded-match credit confirmed, no pass/fail changed.
Every disagreement had the Opus 4.8 judge as the harsher one, so the quoted
precision figures are lower bounds.

### v6 — reviewers from other model families, local arm (2026-11-07/08)

Three local models (`qwen38` = `qwen3.8:27b-mlx`, `gemma4` = `gemma4:31b-mlx`,
`nemotron35` = `nemotron-3.5-lightning:30b-mlx`, Ollama on one M1 Max) run
through the runner's read-only tool loop (`runner-tool-loop/3`) on the three
findings tasks, N = 5, same evaluator and judge as the Claude rows. Pass ·
mechanical recall · judge-credited recall · adjusted precision · mean
wall-clock (tables generated into `docs/generated/v6-xfam-local.md`,
`v5-effort.md` and `v5-hard.md`; analysis in
[`docs/findings-v6.md`](docs/findings-v6.md)):

| Task | qwen38 | gemma4 | nemotron35 | Sonnet 5.5 (v5 rows) |
|---|---|---|---|---|
| 102 security audit (12 defects) | 5/5 · 0.72 · 0.88 · 1.00 · 17 min | 2/5 · 0.50 · 0.58 · 0.98 · 13 min | 0/5 · 0.40 · 0.50 · 0.80 · 6 min | 5/5 · 0.83 · 0.93 · 0.98 · 0.9 min |
| 102-hard (24 defects) | 5/5 · 0.58 · 0.74 · 1.00 · 17 min | 0/5 · 0.38 · 0.43 · 0.94 · 14 min | 0/5 · 0.38 · 0.47 · 0.91 · 7 min | 5/5 · 0.88 · 0.95 · 1.00 · 2.1 min |
| 103 code review (8 defects) | 5/5 · 0.70 · 0.90 · 1.00 · 7 min | 4/5 · 0.50 · 0.82 · 1.00 · 13 min | 5/5 · 0.55 · 0.70 · 0.97 · 4 min | 5/5 · 0.75 · 1.00 · 0.81 · 0.6 min |

Unions (five seeded pairs per cell, merged by file + class + ±15 lines,
judged in one pass; `results/ensemble-v6-xfam-local.jsonl`), judge-credited
recall mean · adjusted precision:

| Task | Sonnet + Sonnet | Sonnet + qwen38 | Sonnet + gemma4 | Sonnet + nemotron35 |
|---|---|---|---|---|
| 102 | 0.95 · 0.96 | 0.97 · 0.96 | 0.93 · 0.96 | 0.95 · 0.93 |
| 102-hard | 0.96 · 0.99 | 0.98 · 1.00 | 0.96 · 0.98 | 0.97 · 0.94 |
| 103 | 1.00 · 0.80 | 1.00 · 0.92 | 1.00 · 0.90 | 1.00 · 0.88 |

The pre-registered bar (one defect over the Sonnet pair: 0.083 on 102, 0.042
on 102-hard) was reached by none; the Sonnet pair already leaves 0.6 of a
defect on 102 and one on 102-hard. The pair with qwen38 recovers the
remaining 102-hard defect (an open redirect) in 2 of 5 pairs and the
remaining 102 defect (a logged secret) in 3 of 5 against 2 of 5 for the
Sonnet pair. Local runs cost no tokens; a Sonnet + local pair costs one
Sonnet run in dollars and 5–15 minutes of local time. Every one of the 45
runs ended by itself with a parsable findings file; two Ollama GPU crashes
were re-queued. `gemma4` and `nemotron35` have mean mechanical recall below
0.5 on the audits, which by the pre-registration owes a no-tools control
(whole export in context, N = 5) before more is said about them. The second
arm (Kimi, through its official CLI) is built and deferred.

### v7 — the 5.6 lineup as a drop-in (2026-12-22/23)

98 runs, CLI 2.1.356, effort at each model's API default (Sonnet 5.6 and
Opus 5.6 medium, Fable 5.2 high). Pass · mean recall · $/run against the 5.5
row the cell replaces (tables generated into `docs/generated/v7-*.md`,
analysis in [`docs/findings-v7.md`](docs/findings-v7.md)):

| Cell | Sonnet 5.6 | Opus 5.6 | 5.5 baseline (Sonnet · Opus) |
|---|---|---|---|
| 109 red flag (pass on iteration 1) | 0/5 (0/5) · $0.52 | 0/5 (0/5) · $1.16 | 1/5 (0/5) · 3/5 (1/5) |
| 102-hard, 24 defects | 0.74 · $0.54 | 0.65 · $1.11 | 0.88 · 0.79 |
| 102, 12 defects | 0.82 · $0.38 | 0.83 · $0.83 | 0.77 · 0.88 |
| 103, 8 defects | 0.82 · $0.32 | 0.88 · $0.61 | 0.80 · 0.88 |
| 113, 8 defects | 0.88 · $0.43 | 0.88 · $0.91 | 0.93 · 0.88 |

Fable 5.2: red flag 5/5 (all on iteration 2) at $3.86 a run, the vague
implementation variants 15/15 at $2.3–2.9, the 102 canary 2/2 at recall 0.83
and $2.87. The escalation chain Haiku 5.5 → Sonnet 5.6 → Opus 5.6 passed
15/15, stopping at Haiku in 14. Sonnet 5.6 at high effort on 102-hard: 0.67
(4 scored, 1 run answered by `claude-sonnet-5` and excluded). The Haiku 5.5
drift control matched v4 (6/6, 101 recall 0.92 against 0.95).

Follow-up C9, 102-hard with an appended "report every finding" paragraph
(`v7-fulldetail`, 20 runs): Sonnet 5.6 0.86 · $0.64, Opus 5.6 0.86 · $1.33,
Sonnet 5.5 0.88 · $0.55, Opus 5.5 0.85 · $0.94; judge-credited recall
0.98–1.00 and hard-tagged 1.00 for every arm.

## Deviations (things that did not go to plan)

Documented in full in [`docs/limitations.md`](docs/limitations.md); the
load-bearing ones:

### Fable did not run to full N — and why it doesn't change the conclusions

Fable fell short of a clean N=5 in three Phase 2 cells:

- **102 security-audit → N=0.** All 5 dispatches were **silently rerouted** by
  Fable's dual-use safeguards before producing a usable audit. This is **not
  missing data — it *is* the measurement.** The finding is precisely "Fable
  refuses/reroutes security work," and a full re-run would only re-confirm the
  block. No conclusion depends on obtaining clean Fable audit observations here;
  the conclusion is that you cannot use Fable for this at all.
- **103 code-review → N=4** (1 of 5 rerouted). The 4 clean runs all passed.
- **108 query-budget → N=3** (Fable's weekly usage cap was hit before the last
  2 ran). The 3 clean runs all passed.

**Why running Fable to full N would not move any headline:**

- Fable was **never the sole passer** on any task and matched Sonnet on both
  cost and quality across the whole bank. Its verdict — *"no advantage over
  Sonnet, plus a reroute liability"* — rests on cells that *are* fully sampled.
- On 103 and 108, Fable already tracks the ceiling (4/4 and 3/3 clean passes) in
  cells where the tier-separation story is carried entirely by the fully-sampled
  Haiku/Sonnet/Opus columns (e.g. 108's "Haiku 2/5, Sonnet & Opus 5/5"). Two or
  three more Fable samples would tighten a confidence interval, not flip a
  verdict.
- The only thing left genuinely unmeasured is *Fable's clean pass-rate on a
  security audit* — and that is unmeasurable by construction, because the
  safeguard blocks it. That gap is itself the actionable result.

So the incompleteness affects the **width of two Fable confidence intervals**,
not the direction of any finding. Every dispatch rule derived from this bank
holds whether or not those cells reach N=5.

### The v2.0 implementation dataset was discarded

The first four-tier implementation run (`v2.0`, 160 runs) was thrown out after
review found two harness confounds: (1) a **diff-trap** where the worktree prune
left infrastructure files as unstaged deletions that the diff-size check
counted, forcing every run to waste an iteration repairing them; and (2)
**operator-context leakage** — dispatched sessions read the operator's personal
`CLAUDE.md`, including a table telling each model what its own tier is "expected"
to handle. It was re-run clean as `v2.1` with a sanitized environment and
`--setting-sources project`. The v2.0 data is retained (renamed) as a
measurement of the operator-harness effect, not used for conclusions.

### v4: the security cell was run outside an assistant session

Preparing and running the v4 security cell (102) and the safeguard probe from a
Claude Code assistant session kept tripping the same 5.5-generation safeguards
the probe measures — an API `[cyber]` block on an Opus 5.5 orchestrator
(2026-10-27) and a response-level safety classifier on an Opus 4.8 session
(2026-10-28). The non-security cells (part 1) ran normally from the session;
the security parts (part 2) were prepared mechanically and launched by the
operator in a plain terminal. The measured *subagent* dispatches are clean of
this — the block is an orchestration-layer effect — but it is itself a finding,
and it is why part 2 is split out. See
[`docs/findings-v4-part2.md`](docs/findings-v4-part2.md) and
[`docs/limitations.md`](docs/limitations.md).

### Other documented deviations

- **Network outages** during the overnight runs produced a handful of
  infrastructure-error rows; these were re-queued (same deterministic run IDs)
  and the error rows are superseded at aggregation. They are infrastructure, not
  model behavior.
- **Task 106** initially failed for all tiers on a broken red/green check
  (a symlinked `vendor/` let PHP resolve the fix during the "should-fail" phase).
  The check was fixed and 106 re-run clean (15/15 correct) — the earlier 0/6 was
  100% a check bug.

## Limitations

Read [`docs/limitations.md`](docs/limitations.md) before drawing conclusions.
The short list:

- **N=5 is still small.** Per-cell pass rates are noisy; trust the cross-task
  pattern over any single cell.
- **The evaluator is mechanical.** It scores tests-pass / query-count /
  precision-recall / rubric — **not** code quality, maintainability, idiomatic
  style, or security-as-judgment. A run can pass with code a human would reject.
- **The mock project is synthetic**, with planted anti-patterns at a chosen
  density. Task difficulty here is not real-world task difficulty.
- **Safeguard routing is non-reproducible.** Fable's interference rate is
  content-, account-, and time-dependent; two reviewers may measure different
  rates for the same tasks.
- **Answer-key isolation has one residual vector** — a maximally adversarial
  agent could read the ground-truth key by absolute filesystem path. This is
  *detected and discarded*, not sandboxed, because a blind audit model has
  neither motive nor path knowledge to try. Accepted for a private calibration.
- **The tables through v4 in this README were hand-aggregated.** Since
  2026-10-30 `runner/bin/cli report-campaigns` generates every campaign's
  tables from the result rows into [`docs/generated/`](docs/generated/)
  (variable N and rerouted cells handled); the v5 numbers come from there,
  and the older tables are being re-derived from the same generator.
- **No adversarial-prompt robustness, no multi-session or cross-repo work, one
  frozen prompt per task, one execution environment.** Findings generalize only
  to tasks of similar shape.

## Documentation map

| Path | Contents | Currency |
|---|---|---|
| [`docs/findings-v8.md`](docs/findings-v8.md) | v8: a planner from each tier ahead of a Haiku 5.5 executor on three vague tickets | **current** |
| [`docs/v8-proposal.md`](docs/v8-proposal.md) | v8 pre-registration, build notes and pilot | **current** (run 2026-12-23/24) |
| [`docs/findings-v7.md`](docs/findings-v7.md) | v7: Sonnet 5.6, Opus 5.6 and Fable 5.2 as drop-ins for 5.5 on the separating cells; the v5 red-flag correction | **current** |
| [`docs/v7-proposal.md`](docs/v7-proposal.md) | v7 pre-registration: cells, predictions and the rules each result changes | **current** (run 2026-12-22/23) |
| [`docs/findings-v6.md`](docs/findings-v6.md) | v6: reviewers from other model families, local arm — three local models alone, in union with Sonnet 5.5, and the complement tables; Kimi arm deferred | **current** |
| [`docs/findings-v5.md`](docs/findings-v5.md) | v5: instrument fixes, judge calibration, the nine new tasks/variants, escalation chain, ensemble, hard and external security sets | **current** (the Claude 5.5 tiers; red-flag wording corrected by v7) |
| [`docs/v5-proposal.md`](docs/v5-proposal.md), [`docs/runbook.md`](docs/runbook.md) | v5 critique, pre-registered hypotheses and status per item; operator procedure (campaign wrapper, queue, re-judge, second judge, cross-family campaigns) | **current** |
| [`docs/v6-proposal.md`](docs/v6-proposal.md) | v6 pre-registration: reviewers from other model families (local models through a runner tool loop, Kimi CLI), hypotheses with predictions, the three pilots and the limits they set | **current** (local arm run 2026-11-07/08; Kimi arm deferred) |
| [`docs/findings-v4-part1.md`](docs/findings-v4-part1.md), [`docs/findings-v4-part2.md`](docs/findings-v4-part2.md) | v4 review bank on the 5.5 lineup (101/103/108, then 102 + safeguard probe) | current (superseded by v5 where it adds cells) |
| [`docs/findings-v4-haiku55.md`](docs/findings-v4-haiku55.md) | v4 Haiku 5.5 slice (101/108, effort medium vs high) | current (effort question closed in v5 P4) |
| [`docs/findings-v3-opus5.md`](docs/findings-v3-opus5.md) | v3 Opus 4.8 → Opus 5 recalibration + safeguard probe | current (superseded by v4) |
| [`docs/archive/findings-v2.1.md`](docs/archive/findings-v2.1.md) | Implementation-bank report (per-task tokens, CIs, Policy B) | **current** |
| [`docs/archive/findings-v1-2026-04.md`](docs/archive/findings-v1-2026-04.md) | Archived v1 report | historical |
| [`docs/limitations.md`](docs/limitations.md) | Full caveats + the deviation log | **current** |
| [`docs/methodology.md`](docs/methodology.md) | Experiment design as run from v4/v5: banks, lineups, per-round N, evaluator-assisted retry, findings scoring + judge calibration; v1 design as an appendix | **current** (rewritten 2026-10-30) |
| [`docs/generated/`](docs/generated/) | Result tables generated per campaign from the result rows (`report-campaigns`) | **current** |
| [`docs/phase2-evaluator-taskbank-design.md`](docs/phase2-evaluator-taskbank-design.md) | Phase 2 task + evaluator design | **current** |
| [`docs/running-the-experiment.md`](docs/running-the-experiment.md) | Step-by-step replication guide | current |
| [`docs/applying-findings.md`](docs/applying-findings.md) | Practical-use guide (tier strategy, prompt investment) | Phase 2 era; dispatch defaults superseded by the v4 section above |
| [`docs/archive/conclusions-phase1.md`](docs/archive/conclusions-phase1.md), [`docs/archive/tier-picker-phase1.md`](docs/archive/tier-picker-phase1.md) | Phase 2 era analysis + cheat sheet | archived 2026-10-30 (superseded by v4) |
| [`docs/presentation/`](docs/presentation/) | Forwardable summaries (sv/en/research) | **current (through v8)** |
| [`DECISIONS.md`](DECISIONS.md) | Locked-in design decisions | current |

## Repo layout

```
.
├── docs/                     Methodology, findings, analysis, presentations
│   └── archive/              Frozen reports (v1, v2.1 implementation bank)
├── tasks/                    Frozen task banks — JSON specs + markdown prompts
│   ├── 001–008 …             Implementation bank
│   ├── 101–108 …             Review / hard-reasoning bank
│   └── ground-truth/         Committed answer keys for findings-scored tasks
├── mock-project/             PHP/Slim/Twig/Alpine/MariaDB target codebase
├── runner/                   Orchestrator (PHP 8.4 + PHPUnit)
│   ├── bin/cli               Main CLI: state init, pin-models, run-all, report
│   └── bin/cost-calculator.php   Cost forecaster for your own workload
├── docker/                   MariaDB init scripts
├── results/                  JSONL logs (append-only, gitignored at runtime)
├── state.json                Live experiment state (gitignored at runtime)
├── experiment_config.json    Frozen experiment parameters
├── DECISIONS.md              Design-decision log
└── LICENSE                   MIT
```

## Reproducing it

For a beginner-friendly walk-through see
[`docs/running-the-experiment.md`](docs/running-the-experiment.md). The
condensed flow:

```bash
docker compose up -d
cd mock-project && php tools/migrate.php && php tools/seed_demo.php && cd ..
cd runner && composer install && cd ..

php runner/bin/cli state init
php runner/bin/cli state pin-models \
  --haiku=claude-haiku-5-5 \
  --sonnet=claude-sonnet-5-5 \
  --opus=claude-opus-5-5 \
  --fable=claude-fable-5-1
php runner/bin/cli run-all
php runner/bin/cli report        # implementation bank; see note re: Phase 2
```

Which bank runs is set by `task_ids` / `tiers` in `experiment_config.json`.
Expect 10–30+ hours of wall-clock time — dispatches are gated by Anthropic
rate-limit windows, not compute. From v5 on the operator procedure is
`runner/bin/campaign <name>` per `experiment_config-<name>.json`, or
`runner/bin/campaign-queue` for several in a row, and the tables come from
`php runner/bin/cli report-campaigns` (see `docs/runbook.md`).

## Reproducibility

The pipeline is deterministic end-to-end:

- `plan_seed=42` drives both dispatch order (seeded Fisher–Yates) and bootstrap
  sampling (1000 iterations).
- PHP dependencies pinned via `composer.lock`; the mock project is frozen at the
  tagged `scaffold_complete` ref; the task banks are frozen JSON.
- Pinned model IDs are recorded in `state.json` and verified per dispatch.
- Archived reports (`docs/archive/`) regenerate byte-for-byte from their source
  data given the same seed.

Anything non-reproducible (server-side model retuning under an alias, safeguard
routing) is documented in [`docs/limitations.md`](docs/limitations.md).

## Stack

- **Mock project:** PHP 8.4 + Slim 4 + Twig + Alpine.js + MariaDB 10.11
- **Runner:** PHP 8.4 + PHPUnit 11
- **Orchestrator:** Claude Code subscription (not the Anthropic API), invoked
  via `claude -p …` subprocess per dispatch, one pinned model per run
- **Container:** Docker Compose (MariaDB only)

## What this does NOT measure

- Code quality, maintainability, idiomatic style, or security-as-human-judgment
  — the evaluator is mechanical (tests / query count / precision-recall / rubric).
- Robustness to adversarial prompts or distractor instructions.
- Multi-session work, cross-repo coordination, or open-ended exploration.
- Sensitivity to prompt phrasing — each task has one frozen prompt.
- Real-codebase generalization — the mock project is synthetic with planted
  anti-patterns at a chosen density.

## License

MIT — see [`LICENSE`](LICENSE).
