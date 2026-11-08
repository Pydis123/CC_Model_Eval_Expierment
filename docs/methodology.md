# Methodology

Current design, as run from v4 (2026-10) and v5 (2026-10/11). The v1 design this
document used to describe (8 implementation tasks, 3 tiers, N=3, wall-clock
as the primary metric, Policy B simulated by bootstrap) is kept as an appendix
because the v1 data and its report still exist; nothing in it is the current
procedure.

## Research question

When a project manager (a Claude Code session) dispatches a self-contained
task to a subagent, which model tier should it pick? Measured as: for each
task category, does the tier solve the task at the frozen evaluator gate, and
what does a solved task cost in dollars? Wall-clock is logged as a secondary.

## Two task banks

- **Implementation bank** `tasks/001-*` … `008-*`: i18n row, CRUD, N+1 fix,
  migration + backfill, refactor to a named pattern, bugfix with reproduction,
  RBAC route, frontend component. Scored mechanically (tests, lint, query
  budget, grep guards, diff size).
- **Review / hard-reasoning bank** `tasks/101-*` … `108-*`: plan review (101),
  security audit (102), PR code review (103), multi-tenancy memo (104),
  webhook delivery memo (105), bug with no reproduction (106), transactional
  refactor (107), query budget (108). 101–103 are **findings tasks**: the
  subagent writes `findings.json` and is scored against a committed answer key
  of seeded defects. 104–107 are scored by a rubric judge. 108 mechanically.
- **Variants** share a task's fixtures through the `fixtures` key: `-notax`
  (v5 P3) drops the defect-class list from the prompt; later variants (vague
  prompts, new defect sets) follow the same mechanism.

Every task is frozen JSON with its evaluator configuration; `validate-tasks`
checks the bank before a campaign. The subagent works in an isolated export
of `mock-project/` (a PHP 8.4 / Slim ticket system) with its own git history,
so committed answer keys are not reachable through the object database.

## Tiers, lineups, N

Four tiers: Haiku, Sonnet, Opus, Fable. Model ids are pinned per campaign
(`pinned_models` in the campaign config, verified before the first dispatch,
drift detected and halted on). Each round is a lineup:

| round | date | lineup | banks | N per cell |
|---|---|---|---|---|
| v1 | 2026-04 | haiku-4-5 / sonnet-4-6 / opus-4-7 | 001–008 | 3 |
| v2.1 | 2026-07 | haiku-4-5 / sonnet-5 / opus-4-8 / fable-5 | 001–008 | 5 |
| Phase 2 | 2026-07 | same | 101–108 | 5 |
| v3 | 2026-07 | opus-5 (+ haiku-4-5 drift control) | 101/102/103/108 | 5 |
| v4 | 2026-10 | haiku-5-5 / sonnet-5-5 / opus-5-5 / fable-5-1 (+ haiku-4-5 control) | 101/102/103/108 | 5 |
| v5 | 2026-10/11 | the v4 lineup | effort grid, variants, regression, canary, new tasks | 5 (regression 2, canary 1) |

N is per round and per campaign; the report prints the actual N of every cell.
From v4 the **effort** parameter is pinned per tier and logged per run; v5 P4
completes the effort grid so tiers are compared within tier across effort as
well as across tiers at matched effort. Haiku 5.5 is the drift anchor from v5
(a same-id control re-run in each new round); the Haiku 4.5 control is retired.

## Dispatch and iteration

One run = one (task, tier, replicate). The runner (`runner/bin/cli`) dispatches
through the Claude Code CLI with the pinned model id and effort, evaluates,
and on failure re-dispatches the **same** tier with the evaluator's failure
report appended: **evaluator-assisted retry**. `max_iterations_per_run` was 3
through v4 and is 2 from v5 (P0): three same-tier attempts were measured to be
coin-flips that consume the budget. Two numbers are recorded per run:

- `outcome` — passed if any iteration passed (the pipeline-compat view);
- `passed_first_iteration` — the headline from v5: did the tier solve it
  unaided. Pre-v5 rows derive it from the first iteration's evaluator outcome.

Campaigns are launched by the operator from their own terminal
(`runner/bin/campaign`, `docs/runbook.md`), never from an assistant session.
An assistant session prepares configs and reads aggregate rows.

### Tiers served by another model family (v6, local arm run 2026-11-07/08)

A campaign config may name an adapter per tier (`providers`). Tiers without
one go through the Claude CLI exactly as before. Two adapters exist:

- **`ollama`**: a local model has no agent CLI, so the runner is its
  harness. `OllamaToolLoopCli` sends the task prompt unchanged (after the
  project's `CLAUDE.md`, which the Claude CLI also loads), offers
  read-only project tools (`list_files`, `read_file`, `search`, `git_diff`)
  and `write_file` for `findings.json` only, and loops until the model
  answers without a tool call. A run measures the model together with this
  loop; the loop's name and version are in every row.
- **`kimi`**: the official Kimi Code CLI in print mode under the operator's
  login, always inside the macOS sandbox because print mode approves its own
  tool calls.

Their rows add `provider` and a per-iteration `harness` object (steps, tool
calls, context settings, stop cause, `deadline_hit`); `cost_usd` is 0. A
local tier is pinned as `<tag>@<digest>` and may carry its own wall-clock
ceiling (`max_wall_clock_seconds_by_tier`); the loop stops itself just before
it, and such a run is scored on what it had written. The design, its
hypotheses and its limits are in `docs/v6-proposal.md`.

## Metrics

Per run, one JSONL row (append-only, one file per campaign, listed in
`results/campaigns.json`):

- **Primary:** `outcome`, `passed_first_iteration`, and **cost in dollars**
  (`iterations[].cost_usd`, list price, summed over the run's iterations; the
  judge's cost is recorded separately in `metrics.judge_cost_usd`). Dollars,
  not tokens: the 5.5 tokenizer emits ~30 % more tokens than 4.5 for the same
  work, so tokens do not compare across generations.
- **Secondary:** `wall_clock_subagent_s`, `tokens_subagent_in/out`,
  `iterations_used`.
- **Disposition:** `dispatch_disposition` = `completed`, `model_rerouted` (the
  platform served a different model id; excluded from every rate and counted),
  `error`, `refused_in_band`. Rerouted runs are never counted as passes.
- `tokens_pm_overhead` is still written (always 0) for schema stability; it is
  not used.

### Findings tasks (101–103)

The subagent's `findings.json` (file, line, defect class, explanation; capped
at `findings_cap` = 40 from v5) is scored in two stages:

1. **Mechanical matcher**: a finding matches a seeded defect when file, line
   (or span) and class agree (`class_match: false` for the `-notax` variants,
   where no class list is given). Gives `recall`, `true_positives`,
   `duplicates`, `missed_defect_ids`, `precision_mechanical`.
2. **Judge** (`judge_model`, Opus 4.8): every unmatched finding is classified
   `matches_seeded:<id>` (seeded defect observed from another line or file;
   credited in `recall_judge_credited`, not in mechanical recall), `real_unseeded`
   (genuine, not in the key), or `hallucination`. `precision_adjusted` =
   (mechanical matches + judge-credited + real unseeded) / scored findings.
   The judge prompt is versioned (`metrics.judge_prompt_version`); stored
   finding lists allow re-judging without re-running the subagent
   (`runner/bin/rejudge`).

The pass gate is `recall ≥ recall_min` (0.5, frozen) and
`precision_adjusted ≥ precision_min` (0.6). The report also prints pass at
recall ≥ 0.8 and ≥ 0.9, the recall distribution, and the detection matrix
(which seeded defect each tier missed), because at the 0.5 gate the 5.5 lineup
is at ceiling and only the distribution still separates tiers.

**Judge calibration** (P8): after a findings campaign, a stratified blind
sample of judge verdicts is re-read (`runner/bin/judge-calibration`); agreement
below 70 % on `real_unseeded` withdraws the precision claims until the prompt
is fixed and the rows re-judged. The reader so far is a model with tool
access, not a human; this is stated wherever a precision number is quoted.

### Rubric tasks (104–107)

An Opus judge scores the memo or patch against a per-task rubric
(`metrics.rubric_total`), pass at a frozen threshold.

## Report

`runner/bin/cli report-campaigns` reads `results/campaigns.json` and writes one
markdown fragment per campaign to `docs/generated/` from the result rows (and
any re-judge files the manifest lists). Variable N and rerouted cells are
reported as they are. The public documents quote these fragments; hand
aggregation is no longer part of the procedure.

## Reproducibility

- Campaign config, state and results files are committed per campaign;
  the manifest ties them together with the pinned ids and effort.
- Task bank, fixtures, answer keys and the mock project are frozen commits;
  the export ref is named in each task.
- Run order is a seeded shuffle (`plan_seed`); judge calls are recorded with
  model, prompt version and cost.
- Not reproducible by construction: the platform's safeguard routing and any
  server-side model change; both are detected (reroute, drift halt) and
  logged, not controlled.

## What is not measured

Adversarial prompts, multi-session work, cross-repo work, more than one
execution environment, and human review of the judge. See
`docs/limitations.md` for the dated deviation log.

---

## Appendix — the v1 design (2026-04, historical)

8 implementation tasks × 3 tiers × N = 3 = 72 runs on haiku-4-5 /
sonnet-4-6 / opus-4-7. Primary metric was `wall_clock_subagent_s`, secondary
total subagent tokens. **Policy A** (same-tier retry, up to 3 iterations) was
run; **Policy B** (cheapest-first escalation haiku → sonnet → opus) was
*simulated* from the Policy A rows by a seeded bootstrap (1 000 draws,
`runner/src/Analysis/BootstrapSimulator.php`), reporting mean and 2.5/97.5
percentiles. That report (`runner/bin/cli report`) is kept for the archived
v1 and v2.1 data (`docs/archive/`); it hard-requires a full N and predates the
reroute disposition, which is why the campaign report above replaced it.
