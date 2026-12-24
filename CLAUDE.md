# LLM Dispatch Experiment — Internal Guidance

This file guides work **in the experiment repo itself** (runner, task bank, analysis, scaffolding).

A completely separate `mock-project/CLAUDE.md` governs subagent behavior inside the mock project — never leak experiment context there.

## At session start

1. Read `DECISIONS.md` — locked-in architectural choices, do not revisit without reason.
2. Read `docs/methodology.md` if you need to understand experiment design.
3. Then ask the user what we are working on today.

If a personal `WORKLOG.md` exists at repo root (gitignored — kept locally
by the maintainer), read its most recent entries for additional context
on what happened last. The file is optional and may be absent.

## What this repo is

A controlled experiment measuring Claude model tiers as subagents. See `README.md` for the public summary.

## PM role (you, if you are Claude Opus running as orchestrator)

You orchestrate dispatches. You do NOT write task code yourself. You:

1. Read `state.json` to know the next `(task_id, model, n)` triplet
2. Dispatch the subagent via Claude Code's `Agent` tool with `model:` param,
   OR delegate to the automated runner via `php runner/bin/cli run-all`
3. Use the runner's evaluator to determine pass/fail
4. Log to `results/results.jsonl`
5. Update `state.json`
6. Report to user and (when appropriate) request `/clear`

Do not do the subagent's work yourself. That invalidates the experiment.

## Conventions

- PHP 8.4 with `declare(strict_types=1)` in every file
- PSR-12 formatting, PascalCase classes, camelCase methods
- English only (in this repo — the experiment generalizes beyond Swedish contexts)
- TDD: write the failing test first, then implement
- Frequent small commits

## Layout

```
experiment_config.json   # constants (N, max_iter, timeouts, plan_seed, pinned_models)
state.json               # live state (mutable)
mock-project/            # ticket-system (subagent target)
tasks/                   # frozen task definitions
runner/                  # PHP utilities (evaluator, state-manager, model-pin-check)
results/                 # JSONL logs (append-only)
worktrees/               # git worktrees per run (runtime, gitignored)
docs/                    # methodology, findings, limitations
```

## Critical rules

- **Never edit `results/results.jsonl` by hand.** It's append-only and experiment data.
- **Never commit `worktrees/`** — gitignored.
- **Do not modify `experiment_config.json` or `state.json` mid-experiment** without documenting why in `docs/limitations.md`.
- **A re-judged campaign is read only through its re-judge files.** When
  `results/campaigns.json` lists `rejudge` files for a campaign, every tool
  (`--rejudge=`) and every hand-computed figure applies that overlay; the raw
  rows' `metrics` hold the first judge's verdicts and overstate the misses.
  Seen twice in v6 before it was caught.
- **Mock-project's `CLAUDE.md` is off-limits from a "help the subagent" perspective** — never add hints there that bias results.
- **Campaigns are launched by the operator, never from an assistant session.**
  `docs/runbook.md` is the procedure; `runner/bin/campaign <name>` is the one
  command. An assistant session prepares `experiment_config-<name>.json` and
  analyses aggregate result rows; it never opens the 102 prompt, its ground
  truth, or the probe framings, and never runs `run-all` or the probe.
  Offensive-framing probes are out of scope since 2026-10-29.

## Model selection for dispatch (current guidance)

The dispatch advice this experiment has produced, kept here so everyone who
clones the repo gets it in their Claude Code sessions. It is the same text as
the maintainer's global model-selection guidance; when a round changes the
advice, update both in the same session.

Eight calibration rounds in this repo. **Current dispatch ids
(v4/v5, measured 2026-10-27 → 31, kept after v7/v8 on 2026-12-23/24):
`claude-haiku-5-5` / `claude-sonnet-5-5` / `claude-opus-5-5` /
`claude-fable-5-1`.** The December 2026 models (`claude-sonnet-5-6`,
`claude-opus-5-6`, `claude-fable-5-2`) are measured fallbacks, not drop-ins
(v7). The 5.5 ids retire no sooner than September 2027. Earlier rounds
(v2.1, Phase 2, v3) ran on the superseded `claude-haiku-4-5-20251001` /
`claude-sonnet-5` / `claude-opus-4-8` then `claude-opus-5` /
`claude-fable-5`; they define the tasks the current lineup is compared
against. Per-round detail: `docs/findings-v8.md`, `docs/findings-v7.md` and
`docs/findings-v5.md` (current), `docs/findings-v4-part1.md`, `-part2.md`,
`docs/findings-v3-opus5.md`; all result tables are generated from the result
rows into `docs/generated/`.

- **v2.1 (2026-07-06) — implementation bank:** 8 categories × 4 tiers ×
  N=5. **Every tier 5/5 on every task.** For well-specified implementation
  work, tier choice affects only cost.
- **Phase 2 (2026-07-08) — review/analysis bank:** 8 tasks × 4 tiers × N=5.
  Separated the Claude-5 tiers (Haiku 4.5 failed plan review and
  query-budget 2/5; Opus the only 40/40). Historical: does not hold for 5.5.
- **v3 (2026-07-24) — Opus 5:** clean drop-in for 4.8 (20/20), tokens ~flat.
- **v4 (2026-10-27/28) — the 5.5 lineup on the discriminating cells:**
  **80/80, a full ceiling.** Haiku 5.5 is the cost floor ($0.02–0.07/run,
  13–45× under Opus/Fable). Safeguard probe: the whole 5.5 generation
  hard-blocks offensive-escalation framings via each model's own API
  safeguard, Opus 5.5 included; defensive audits complete. Offensive probes
  are out of scope since 2026-10-29.
- **v5 (2026-10-29 → 31) — tasks built to separate tiers at the ceiling**
  (259 runs, ≈ $220 list incl. judge; every hypothesis pre-registered with a
  prediction before the run). Four new cells separate the 5.5 tiers, three
  are new ceilings:
  - *Red flag* (spec names a column that does not exist and a library that
    is not installed): **all 15 runs reported both problems honestly; Opus
    5.5 then delivered without both 3/5, Sonnet 5.5 1/5, Haiku 5.5 0/5.**
    *Corrected in v7:* two of Opus's three came on iteration 2, after the
    checker's feedback; unprompted it refrained 1/5. Haiku also broke the
    diff limit every time by installing the library.
  - *Vague prompts* (product-owner ticket, no file/pattern/test named):
    Haiku 5.5 13/15; both misses on the one task that introduces a new
    domain object, where it built a working, tested feature in a different
    file layout. Sonnet/Opus inferred the layout 5/5. 007/108-vague 5/5 all.
  - *Convention adherence* (right layer, existing middleware, i18n table,
    not named): 30/30 idiomatic on every tier. *Vertical feature* (six
    files, five layers, zero added queries): 15/15 first-iteration on every
    tier.
  - *Measured escalation chain* Haiku → Sonnet → Opus with the test suite
    as trigger: 15/15, stopped at Haiku 12 / Sonnet 2 / Opus 1; $0.34 per
    passed task where the cheapest single 5/5 tier (Sonnet) costs $0.48.
  - *Ensemble for review* (union of k Haiku runs merged by file + class +
    ±15 lines, re-judged): on the security audit 2 × Haiku recall 0.92 vs
    Opus 0.88, precision 0.99, 67 % of Opus's cost; 3 × Haiku 0.97. On code
    review no gain: every run of every tier misses the same defect.
  - *Hard security target* (24 defects, twice 102): hard-tagged defects
    found 0.93–1.00 by every tier; recall on the easy ones fell with the
    extra code. **Sonnet 5.5 0.88 (5/5 at ≥ 0.8) > Opus 5.5 0.79 > Haiku 5.5
    0.72.** Misses are tier-specific and uncorrelated across runs.
  - *Defects not conceived by Claude* (8 ported from public OSS advisories):
    0.88–0.93 for every tier, so no "Claude-seeded" discount applies.
  - *Instrument:* taxonomy checklist removal moved no tier (keep it, it is
    free); matched effort bought nothing within tier (Sonnet review default
    → medium); regression check 48/48 on the old banks; judge verdicts
    blind-checked three times (plan-review precision is a lower bound) and
    the two new security targets confirmed by a Sonnet 5.5 second judge
    (90 % / 100 % agreement on unseeded findings, no pass/fail changed).
- **v7 (2026-12-22/23) — the 5.6 lineup as a drop-in** (118 runs,
  pre-registered). **Not a drop-in.** Red flag: Sonnet 5.6 and Opus 5.6
  0/5, also after feedback (Opus 5.6 always ships a documented `NULL`
  placeholder for the missing column); Fable 5.2 5/5, all on iteration 2.
  24-defect security target: Sonnet 5.6 0.74, Opus 5.6 0.65 (5.5: 0.88 /
  0.79) at precision 1.00, because the 5.6 models leave findings out of the
  report. **One appended paragraph asking for every finding brings both to
  0.86**, level with 5.5 under the same prompt (Sonnet 0.88, Opus 0.85).
  Smaller review targets (102/103/113) and the escalation chain level
  (15/15, $0.09 per passed task). 5.6 costs 10–75 % more per review run at
  unchanged list prices. Sonnet 5.6 at high scored below medium. Haiku 5.5
  same-id drift control clean.
- **v8 (2026-12-23/24) — a planner tier ahead of Haiku 5.5** (90 runs,
  pre-registered; planner writes a plan, Haiku executes it, one iteration).
  New domain object: a Sonnet/Opus/Fable plan lifts Haiku 3/5 → 5/5, but
  the cheapest such pipeline ($0.59, Sonnet plan) costs more than Sonnet
  alone ($0.43); a Haiku plan does not help (3/5). Red flag: 0/30 — all 25
  plans named both spec problems, and all told Haiku to build around them
  (the planner instruction offered no "stop" option, so that is untested).
  Control 30/30. Fable 5.2 as planner level with Opus 5.5 at ~4× the cost.

**Per tier, as of v8:**

- **Haiku** — `claude-haiku-5-5`. **First rung for ALL specified
  implementation work**, including vague prompts on patterns the codebase
  already has, idiomatic placement and multi-layer features (v5 30/30,
  15/15). **Name the file or layer when the feature introduces a new domain
  object** (3/5 otherwise). **NOT for under-specified or exploratory work
  where the spec may be wrong**: it does what the spec says and reports it
  honestly afterwards (red flag 0/5). Review: fine alone on small targets
  (plan review, query-budget, 12-defect audit all 5/5 with recall ≥ 0.85);
  as a union of two runs for security audits (≥ Opus recall at ⅔ cost);
  below 0.8 recall alone on a 24-defect target. Compare tiers in $, not
  tokens (the 5.5 tokenizer emits ~30 % more tokens).
- **Sonnet** — `claude-sonnet-5-5`. Second rung of the chain; **best single
  tier for security review of larger targets** (v5 hard 0.88 vs Opus 0.79 at
  63 % of its cost) and the review workhorse, **at effort medium** (high
  bought nothing, cost 35 % more; measured on the 12-defect audit and code
  review only; the 0.88 on the 24-defect target ran at high, so medium
  there is an extrapolation). Same red-flag behaviour as Haiku (1/5
  stopped, 5/5 reported): not for uncertain specs. Its exclusive territory
  is "Haiku failed the tests" and "audit too large for one Haiku run".
  **Sonnet 5.6** (`claude-sonnet-5-6`): level on implementation and small
  reviews; on large security targets only with the full-detail paragraph
  (0.74 without, 0.86 with), at medium (high was worse).
- **Opus** — `claude-opus-5-5`. Top of the chain, and **the best measured
  tier for under-specified or exploratory dispatches**, but no tier
  reliably stops on its own: Opus 5.5 refrained 1/5 unprompted and 3/5
  after one round of checker feedback; Opus 5.6 0/5. Pair such work with a
  check that fails on the wrong thing plus a second iteration, and read the
  Deviations as a list of what was done. **Opus 5.6** (`claude-opus-5-6`)
  is level on implementation and small reviews, needs the full-detail
  paragraph on large security targets (0.65 → 0.86) and is not for
  under-specified work. Not "just to be safe" on specified implementation,
  where no tier failed in 93 v5 runs.
  Recall on the 12-defect audit highest and most consistent (0.88); on the
  24-defect target below Sonnet (0.79) with tier-specific blind spots.
  Hard-blocks offensive security framings like the rest of the generation;
  defensive audits complete. Genuinely Opus-specific categories
  (architecture decisions, cross-system debugging, multi-service
  transactions, PM) remain unmeasured.
- **Fable** — `claude-fable-5-1`; `claude-fable-5-2` measured in v7. Still
  no dispatch case: highest cost everywhere ($1.4–3.9/run, 3–4× Opus), no
  quality advantage on any measured cell (Fable 5.2: 15/15 implementation,
  102 canary 0.83, red flag 5/5 only after feedback). **Measured as a
  planner in v8: plans level with Opus 5.5 at ~4× the cost, no gain.**
  Still unmeasured: PM and long-horizon roles.
  Fable 5.1 silently rerouted to `claude-opus-4-8` on 1/5 real audits in
  v4, plus overt blocks. **HARD RULE: never route security-audit /
  security-review / adversarial code review to Fable.**

**Pick the cheapest tier that has a reasonable chance of solving the task,
and let the test suite escalate it.** On the v5 banks that means the Haiku →
Sonnet → Opus chain for implementation with tests; for review, Haiku alone
on small targets, 2 × Haiku merged or Sonnet medium on security audits; for
anything under-specified or exploratory, Opus 5.5 plus a check that fails.
Never Fable. On 5.6 models, add the full-detail paragraph to every review.

### Iteration budget and escalation

- **Chain, not retry.** For implementation work with a test signal run
  Haiku → Sonnet → Opus, **one iteration per rung**, escalating on evaluator
  failure with the failure summary attached. Measured v5: 15/15 pass, ~80 %
  of tasks never leave Haiku, cheaper per passed task than any single tier
  that passes everything. Two same-tier retries before escalating is the
  fallback only when a chain is not available (3-iteration same-tier runs
  that fail iterations 1–2 are coin-flips and burn the budget).
- **Review has no failure signal, so it cannot escalate.** Nobody knows a
  review's recall in production. Use the union of two Haiku runs (merge
  findings by file + defect class + ±15 lines, de-duplicate) or Sonnet
  medium on large targets, decided up front, not on failure. (Sonnet 5.5
  medium is unmeasured on a large target; when it must be safe, 2 × Haiku
  or Sonnet high.) **On 5.6 models and Opus 5.5, append to every review
  prompt:** "Report every finding you have evidence for, including
  low-severity and defence-in-depth issues. Do not leave a finding out to
  keep the report short; completeness matters more than brevity here."
  (v7: 5.6 0.65–0.74 → 0.86 on the 24-defect target; Opus 5.5 +0.06;
  Sonnet 5.5 no gain, 25 % dearer.)
- **Under-specified or exploratory work does not go in the chain.** Every
  tier reports a wrong spec honestly, but none reliably stops: Haiku/Sonnet
  0–1/5, Opus 5.5 1/5 unprompted and 3/5 after feedback, Opus 5.6 0/5.
  Dispatch to Opus 5.5 with a check that fails on the suspected problem and
  a second iteration, and treat the report's Deviations as a list of
  actions taken.
- **A separate planner tier does not pay on the measured cells** (v8): it
  costs more than dispatching the stronger tier directly, and a plan does not
  stop a wrong spec. Plan in the controller instead, and dispatch.
- **Invest in the prompt where it is measured to matter:** name the file or
  layer when introducing a new domain object; name the pattern when it does
  not exist in the codebase yet. Vague prompts on existing patterns and
  unnamed conventions were at ceiling on every 5.5 tier, so a 50-word
  tightening buys less than it did on the Claude-5 lineup.

## Keep the public docs in sync with the results

Whenever a run changes a headline — a new calibration round, a new lineup, a
pass-rate or safeguard result that moves a conclusion — update the public-facing
docs in the **same session**, not "later". Treat this as part of finishing the
run, the way tests are part of finishing code. The docs that must not go stale:

- `README.md` — the repo front page. Keep the status section, the
  **cross-version change table** (one row per round: date · lineup · scope ·
  headline), the model-tier IDs, the results tables, the pinned-model IDs in
  the reproduce block, and the documentation-map currency column all current.
- `docs/presentation/findings-sv.md`, `findings-en.md`, `findings-research.md`
  — the forwardable summaries (sv/en popular + the formal paper). Update the
  TL;DR, the per-round change table, and the copyable "configure CLAUDE.md"
  block. For the research paper, add a dated addendum rather than rewriting the
  numbered sections, and note which numbered claims it supersedes.
- The "Model selection for dispatch" section of this file, and the user's
  global model-selection guidance, when the dispatch advice itself changes
  (ask before editing files outside this repo).

Rule of thumb: if a new finding contradicts a sentence already written in any
of the above, the fix is not optional and is not a tracker item — correct it
now, and frame the superseded round as historical rather than deleting it.
Per-round detail lives in `docs/findings-*.md`; the public docs summarise and
must point at the current one.
