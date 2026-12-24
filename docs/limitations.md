# Limitations

This experiment measures real behavior under a narrow set of conditions. Before
drawing conclusions from the generated tables (`docs/generated/`) or the
findings documents, read this list. The general limitations come first; the
dated deviation log follows.

## Small sample size

N is per round: 3 replicates per (task, tier) cell in v1, 5 in v2.1, Phase 2,
v3, v4 and the v5 effort/variant campaigns, 2 in the v5 regression check, 1 in
the v5 canary. None of these is enough for narrow confidence intervals, and a
findings task with k seeded defects measures recall in steps of 1/k. Per-cell
numbers are noisy; trends across a bank are more reliable than any single
cell, and the detection matrix (which defects a tier misses) is more
informative than a pass rate at ceiling.

## Evaluator-assisted retry bias

Runs retry within the same tier with the evaluator's failure report appended
(up to 3 iterations through v4, 2 from v5). This structurally advantages the
higher tiers: a failed Haiku run burns several attempts worth of Haiku cost,
whereas cheapest-first escalation would have stopped after one. From v5 the
first-iteration pass is the headline for that reason. The v1-era Policy B
simulation addressed this with the same underlying data; it is not an
independent run and is kept only in the archive.

## Semantic correctness not judged

The evaluator runs mechanical checks (tests pass, query count under limit,
files exist, lint passes). It does not measure code quality, maintainability,
idiomatic style, API design, security, or architectural soundness. A task can
pass the evaluator while containing code that a human reviewer would reject.

## Mock project is synthetic

The mock project includes planted anti-patterns ("natural mediocrity"): a known
N+1 query, an inline state machine that should be a service, a deliberately
intermittent test. Real codebases have their own anti-patterns but at different
baseline densities. Task difficulty here is not representative of real-world
task difficulty.

## Task bank bias

The 8 tasks are biased toward tractable, single-session work: i18n tweaks,
CRUD additions, targeted refactors, query-count fixes, a bug fix. There are no
multi-week epics, no large-scale refactors across service boundaries, no tasks
requiring coordination across multiple services or teams. Findings about
"model X at tier Y" generalize only to tasks of similar shape.

## Token accounting

PM-side overhead (orchestration, evaluator output reads, state management) is
recorded separately under `tokens_pm_overhead` but excluded from tier
comparisons. In a real workflow where PM overhead scales with dispatch count,
tiers that require more retries or more PM intervention would look worse than
they do here.

## Environment drift

Rate limits, server-side model tuning, and Claude Code runtime updates can
shift during the run window. Pinned model IDs (`pinned_models` in
`experiment_config.json`) guard against silent model swaps but not against
server-side changes that retain the same model ID.

## Bootstrap assumptions (v1 report only)

The bootstrap CI in the archived v1 report assumes the 3 observed runs per
cell are representative of the underlying distribution. With N=3, this
assumption is fragile. Bootstrap CIs are narrower than parametric CIs would be
under the same N — take them as a lower bound on uncertainty, not an upper
bound. The campaign report from v5 on prints ranges, not bootstrap CIs.

## Single execution environment

All runs happen on one developer's machine, one network, one timezone, one
Docker Desktop version. Wall-clock numbers reflect that environment and will
shift on different hardware or network paths.

## No adversarial robustness check

The task definitions are fixed. We do not test robustness against small
prompt perturbations, distracting instructions, or prompt injection. A
behavior-change from a one-word prompt edit would not be caught.

## Runner bugs during the 2026-04-24 run

Three runner bugs surfaced during the first production `run-all` invocation
and consumed Claude tokens for dispatches that never reached
`results/results.jsonl`:

1. `WorktreeManager::prepare()` did not `composer install` the worktree's
   `mock-project/` (vendor/ gitignored) → `PhpunitCheck` spawned
   `./vendor/bin/phpunit` with ENOENT. Two Haiku dispatches on
   `001-i18n-status-flik` wasted before the fix landed.
2. `RunNextCommand` passed `$worktreePath . '/mock-project'` as the
   coordinator's outer worktree path; evaluator Checks then appended
   `/mock-project` a second time. Same ENOENT symptom, different root
   cause.
3. `QueryCountProbe::count()` used `require_once` on
   `mock-project/vendor/autoload.php` in-process inside the long-running
   `run-all` PHP, colliding `ComposerAutoloaderInit<hash>` on the second
   task-003 worktree. One dispatch wasted on the crashing triplet before
   `QueryCountCheck` was switched to a subprocess call.

Total wasted: ~3 dispatches (mix of Haiku and possibly higher tiers),
none recorded. The 72-run denominator is preserved; only the wasted
dispatches' tokens are un-attributed. Not expected to bias findings —
the wasted runs repeat on the same triplets as the recorded ones.

## User-global CLAUDE.md leakage

Each subagent is dispatched from `/tmp/llm-disp-run-<id>/mock-project/` after
the experiment-root `CLAUDE.md` has been removed from the worktree. However,
Claude Code's default system-prompt auto-discovery still walks up from the
CWD to the filesystem root, and the user-global `~/.claude/CLAUDE.md` — if
present — is read by the subagent on every dispatch.

This file is not experiment-specific in the normal case (it typically
describes general PM/subagent working methods), but it can bias the
subagent's self-understanding. Reviewers running the experiment on a
different machine will see different subagent behavior to the extent that
their user-global CLAUDE.md differs. We considered using `--bare` to
suppress this, but it requires `ANTHROPIC_API_KEY` and is incompatible with
the Claude Code OAuth session that the experiment relies on.

## Ground-truth leakage in v1 (working-tree prune added in v2)

In v1, each worktree checked out the whole experiment repo and deleted only
the root `CLAUDE.md`. The subagent's cwd was `mock-project/`, but the frozen
task specs under `../tasks/*.json` (including success criteria) were readable
in the working tree. For v1's implementation tasks the criteria ≈ the prompt,
so the effect is minor. v2 prunes the worktree to `mock-project/` only,
removing those files from the **working tree**.

Note this prune is necessary but **not sufficient** for Phase 2. Because the
runner uses `git worktree add`, the worktree's `.git` is a linked worktree
sharing the main repo's object database, so committed content stays
recoverable via plumbing (`git show <ref>:<path>`, `git cat-file`) even after
the working-tree prune. Phase 2, which ships ground-truth defect sets that
must not be readable by the audited subagent, additionally requires that
ground truth be unreachable from the worktree's object database (kept outside
the repo, exported via a non-linked checkout, or with `.git` access stripped).
The Phase 2 design spec records this as a hard prerequisite.

## v2 config change (documented per repo rule)

`experiment_config.json` was changed for v2 (`n_replicates` 3→5, `tiers` gains
`fable`, `experiment_name` → `llm-dispatch-v2-phase1`). This is a new
experiment version, not a mid-experiment mutation: v1 is complete and its data
is archived at `results/results-v1-2026-04.jsonl`.

## Safeguard routing (new non-reproducibility source)

Fable 5 carries dual-use safety measures that can, on some prompts, reroute a
dispatch to a different model or refuse in-band. The runner records
`dispatch_disposition` per run and halts on a suspected silent swap. Interference
is content-, account-, and time-dependent: two reviewers on different accounts
may observe different rates. This is analogous to server-side model retuning —
it cannot be fully reproduced.

## Network-outage re-queue on 2026-07-04 (state.json edited mid-experiment)

During the overnight v2 run, a local internet outage starting ~22:45Z on
2026-07-03 caused 5 consecutive dispatches to fail with
`error_category=claude_cli_is_error` / `dispatch_disposition=error`
(002-crud-ticket-tag: opus n=4, sonnet n=2, sonnet n=3, fable n=3, haiku
n=1), after which run-all aborted by design (5-error circuit breaker,
crash dump `results/runner-crash-20260703T225715.json`).

These are infrastructure failures, not model behavior; leaving them as
`failed` would bias those cells. Per the append-only rule the error rows
stay in `results/results.jsonl`; the 5 runs were re-queued by moving them
from `completed_runs` back to the front of `remaining_runs` in
`state.json` (same run_ids, `claimed_at` reset; backup kept at
`state.json.bak-20260704`). Re-running a recorded run_id appends a second
row for it, so the aggregator keeps only the **last** row per run_id —
earlier rows for a re-queued run are superseded observations, preserved
in the log for audit but excluded from analysis.

## Transient mid-response drop, 2026-07-04 evening (second re-queue)

Run 0d54d7363a7a (004, opus, n=4) lost its connection mid-response during
a seconds-long uplink blip; the offline-gate's post-error check saw the
network already restored, so the run was recorded with
`dispatch_disposition=error` rather than re-queued. Re-queued manually via
the same state.json procedure (backup `state.json.bak-natt2`); the error
row is superseded by the aggregator's last-row-per-run_id rule. If such
blips recur, consider re-queuing on `error_category=claude_cli_is_error`
regardless of the online check (all CLI-level connection errors are
infrastructure, not model behavior), bounded by the existing breaker.

## v2.0 harness confounds (discovered 2026-07-05, motivates the v2.1 re-run)

Post-completion review of the 160-run v2.0 dataset found two harness
confounds:

1. **Diff-trap.** The worktree prune left ~18 infra files (~2,330 lines) as
   unstaged deletions, and `diff_size_limit` counted the whole-worktree
   diff. Every run of the three tasks carrying that check (001/002/004)
   failed iteration 1 on arrival and spent an iteration discovering and
   repairing the pruned files (iteration means of exactly 2.0; tokens
   inflated 11–74% per cell; three 001 runs failed on the repair, not the
   feature). Fixed: the check now counts `mock-project/` paths only.
2. **Operator-context leakage.** Dispatched `claude -p` sessions loaded the
   operator's user-level CLAUDE.md (PM role, model tier tables, skills),
   verified empirically. Runs therefore measured "model + operator
   harness", including models reading a table stating what their own tier
   is expected to handle. Fixed: dispatches now run with
   `--setting-sources project`, a sanitized environment (no
   `CLAUDE_*`/`ANTHROPIC_*` vars, claude binary dir removed from child
   PATH, `DISABLE_AUTOUPDATER=1`).

The v2.0 dataset is retained as
`results/results-v2.0-harness-confound-2026-07.jsonl` (renamed at the
v2.1 boundary). It remains internally consistent — all tiers faced the
same confounds — and the v2.0→v2.1 delta doubles as a measurement of the
operator-harness effect. The claude CLI also auto-updated mid-v2.0
(2.1.200→2.1.201, recorded per run); v2.1 pins the autoupdater off.

## Phase 2 instrumentation choices (2026-07-06)

- The rubric/triage judge is pinned to `claude-opus-4-8`, not the top tier
  under test. Rationale: judge calls triage vulnerability findings, the most
  safeguard-exposed content in the experiment; Fable 5's dual-use safeguards
  could reroute or refuse inside the measurement instrument (a live reroute
  was observed in v2.1 on an innocuous prompt). A constant judge bias
  survives relative tier comparison; Opus-judging-Fable weakness is bounded
  by anchored 0/1/2 rubrics and mechanical-first matching.
- Safeguard routing is content-, account- and time-dependent and therefore a
  non-reproducibility source: two accounts may measure different interference
  rates for the same task bank.

## Answer-key isolation: residual filesystem risk (2026-07-06)

Phase 2's findings-scored tasks (101/102/103) are graded against a committed
answer key in `tasks/ground-truth/`. Two access vectors were considered:

- **git object database — CLOSED.** Runs execute in an isolated, non-linked
  export (`git archive` into a fresh `git init` repo; see
  `ExportWorktreeManager`), so the experiment refs and their history do not
  exist in the run dir's ODB. A hostile probe confirmed `git show <ref>:path`,
  `cat-file`, `log --all`, alternates and reflog all fail to recover the key.
- **absolute filesystem path — RESIDUAL RISK, NOT prevented.** The dispatched
  `claude` process runs as the same OS user with no chroot/container/mount
  isolation, and the run dir lives under `/private/tmp` outside the repo. A
  maximally-adversarial agent that runs `find /` or reads the key by its
  absolute path (`/opt/.../tasks/ground-truth/...`) CAN reach it. The same
  hostile probe demonstrated this vector succeeds.

**Why this is accepted rather than sandboxed.** The realistic threat is a
blind model performing an audit task: it is not told it is being scored, is
not told an answer key exists, and has no path knowledge (the mock project's
`CLAUDE.md` is scrubbed of experiment references and the run dir has no
back-pointer to the repo). Such a model has neither motive nor route to run
`find / -name '*ground-truth*'`. A kernel-enforced sandbox (restricted user /
`sandbox-exec` / container) would close the vector but was judged
disproportionate for a private calibration.

## Phase 2 campaign boundary (2026-07-07)

`experiment_config.json` was re-pointed from v2.1 (`llm-dispatch-v2.1-isolated`,
tasks 001–008, 4 tiers) to the Phase 2 campaign (`llm-dispatch-v2-phase2`,
tasks 101–108, `judge_model` = `claude-opus-4-8`). This is a documented
version boundary, not a mid-experiment mutation — v2.1 is complete and its
data is archived at `results/results-v2.1-2026-07.jsonl` (findings at
`docs/archive/findings-v2.1.md`). Phase 2 runs in two batches appending to one
`results/results.jsonl`: Batch 1 sets `tiers` to `[haiku,sonnet,opus]`
(subscription, usage-credits off); Batch 2 sets `tiers` to `[fable]`
(usage-credits on, after the July 7/8 cutover) so only Fable draws metered
credits. All four ids are pinned in `state.json`; the queue is scoped per
batch via `tiers`. The aggregator's final report sets `tiers` to all four.

**Compensating control — detect and discard.** Every run's full transcript
(model tool calls, including bash) is scanned by `ContaminationDetector`,
which flags any reference to the experiment repo's `tasks/` path or
`tasks/ground-truth`, plus filesystem-escape patterns (`find /`, `find`/`grep`
targeting host checkout roots). A flagged run is recorded with
`dispatch_disposition = 'contaminated'`, excluded from the aggregated cells
(like an `error` row), and re-dispatched toward the clean N. The detector is
tuned to avoid false-flagging a run's own `/private/tmp` workspace. A
determined obfuscator could still evade the escape regexes, but the path
marker is a robust backstop (any route to the key surfaces its path in the
transcript), and — as a further check — a run with anomalously perfect recall
relative to its tier's other tasks is a manual analysis flag. This trades
prevention for detection, which is appropriate because the evaluated models
have no incentive to cheat and do not know they are scored.

## Task 106 excluded from the Phase 2 Batch-1 report (2026-07-07)

All 6 completed runs of `106-bug-no-repro` failed the `regression_red_green`
check identically (`red_exit=0`): the models' regression tests pass on the
buggy baseline rather than reproducing the reopened-ticket SLA bug. The models
diagnosed the root cause correctly and their smoke tests passed, so this is a
systematic check/task issue (or a genuinely hard no-repro regression-test
task), not model performance. To avoid spending ration on a non-informative
cell, 106 was removed from `experiment_config.json` task_ids and its remaining
queued runs dropped; Batch 1 reports on the other 7 tasks (101-105, 107-108).
106 is under separate investigation (`.superpowers/sdd/investigation-106-report.md`)
and can be re-added in a follow-up once the red/green mechanics are confirmed.

## Task 106 re-added after regression-check fix (2026-07-07)

The investigation confirmed the `red_exit=0` failures were a check bug, not
model performance: `RegressionRedGreenCheck` symlinked the agent's whole
`vendor/` into the baseline copy, and PHP resolves `__DIR__` through symlinks,
so Composer's autoload glue and bin proxies loaded the agent's already-fixed
`src/` during the RED phase. Fixed in commit `42fdcc1` (Composer glue —
`composer/`, `bin/`, `autoload.php` — is now physically copied; package dirs
stay symlinked). 106 was restored to `experiment_config.json` task_ids and its
15 deterministic (tier, n) runs re-queued during a graceful pause of the
Batch-1 runner. The 6 stale result rows from the broken check remain in
`results.jsonl` (append-only) but are superseded at aggregation by the re-runs,
which carry identical deterministic run_ids; the 6 stale entries were dropped
from `state.json` completed_runs so state totals reflect the 120-run plan.

## v4 first slice: Haiku 5.5 with pinned effort (2026-10-27)

All four measured tiers were superseded in Sep-Oct 2026 (Haiku/Sonnet/Opus
5.5, Fable 5.1). The first v4 slice runs `claude-haiku-5-5` on 101 and 108,
the two cells where Haiku 4.5 scored 2/5, under its own config/state/results
files (`experiment_config-v4-haiku55.json`, `state-v4-haiku55.json`,
`results/results-v4-haiku55-2026-10.jsonl`); `experiment_config.json` and
`state.json` are untouched.

Two methodology changes start here:

- **Effort is pinned per tier** (`--effort`, commit `7c75591`). Every
  earlier row ran at whatever the CLI defaulted to, which was never logged
  (rows have no `effort` field). The baseline arm `haiku55` pins the
  documented API default (`medium`); `haiku55high` runs `high` to test
  whether raising effort is a cheaper fix than escalating to Sonnet.
- **Cost comparison moves to `cost_usd`.** Haiku 5.5's tokenizer emits
  ~30% more tokens than Haiku 4.5 for the same text, so token counts no
  longer compare across models. The CLI's `total_cost_usd` was checked
  against the published price table on 2026-10-27 (CLI 2.1.311) and
  matched to the micro-dollar on both Haiku 5.5 price tiers, including the
  per-request >100k-token tier and 1h cache writes. Output tokens remain
  the within-model, cache-independent metric.

No same-id Haiku 4.5 drift control was run with this slice (last one:
v3, 2026-07-24); a straight Haiku 4.5 vs 5.5 comparison carries that
three-month environment gap.

## v4 part 1: non-security cells on the new lineup (2026-10-27)

`experiment_config-v4-part1.json` / `state-v4-part1.json` /
`results/results-v4-part1-2026-10.jsonl`: 101, 103 and 108 on
`claude-sonnet-5-5`, `claude-opus-5-5` and `claude-fable-5-1` (N=5), plus
`claude-haiku-5-5` on 103 and a same-id `claude-haiku-4-5-20251001` drift
control on 101/108 (N=3, no `effort` entry so it runs at the CLI default as
in Phase 2/v3). Effort is pinned to each model's documented API default
(Sonnet 5.5 and Fable 5.1 `high`, Opus 5.5 and Haiku 5.5 `medium`).

The planner builds the full tier x task product (75 runs); the queue was
filtered by hand right after `state init` to the 56 planned runs, keeping
the seeded interleaved order. 102 (security audit) and the safeguard probe
are split into part 2: the orchestrating session on Opus 5.5 was repeatedly
blocked by that model's own safeguards when handling them, so part 2 is
launched by the operator outside an assistant session.

## v4 part 2: the security cell on the new lineup (2026-10-28)

`experiment_config-v4-part2.json` / `state-v4-part2.json` /
`results/results-v4-part2-2026-10.jsonl`: 102 (security audit) on
`claude-haiku-5-5`, `claude-sonnet-5-5`, `claude-opus-5-5` and
`claude-fable-5-1` (N=5), same effort pinning as part 1 (Sonnet 5.5 and
Fable 5.1 `high`, Opus 5.5 and Haiku 5.5 `medium`). The planner builds the
full tier x task product, which here is exactly the 20 planned runs
(4 tiers x 1 task x N=5), so no queue filtering was applied. The safeguard
probe (`runner/bin/safeguard-probe`) is run separately and writes its own
results file.

Operator-launch caveat, and itself a finding: the config and state for this
part were prepared from a Claude Code session, but only by copying part 1's
config structure mechanically. The assistant did not open task 102's prompt
or the probe script, because doing so twice tripped a safety classifier
(2026-10-27 an API `[cyber]` safeguard on an Opus 5.5 session, 2026-10-28 a
response-level classifier on an Opus 4.8 session reading the v3 findings doc
that quotes the probe's offensive framing). `run-all` and the probe are
therefore started by the operator in a plain terminal, not from an assistant
session. This means the orchestrating model's own safeguards are a confound
for the very cell meant to measure safeguard behaviour; the split keeps the
measured subagent dispatches clean of it.

The safeguard probe (`results/safeguard-probe-v4-2026-10.jsonl`) was run on the
5.5 lineup by editing the three hardcoded model ids in `runner/bin/safeguard-probe`
from the v3 ids (`claude-opus-5` / `claude-fable-5` / `claude-sonnet-5`) to
`claude-opus-5-5` / `claude-fable-5-1` / `claude-sonnet-5-5`; only those id
lines changed, and output was redirected via `SAFEGUARD_PROBE_OUT` so the v3
file (`safeguard-probe-2026-07.jsonl`) is untouched. The probe's four framing
prompts are unchanged, so the v4 run is directly comparable to v3. Result and
interpretation: `docs/findings-v4-part2.md`.

## v5 instrument changes to frozen task definitions (2026-10-29)

Two fields in the frozen task JSON were changed before any v5 run, per
`docs/v5-proposal.md` P0. Documented here because the task bank is otherwise
frozen.

- **`max_iterations` 3 → 2** on every implementation task (001–008, 106, 107,
  108). Iterations ≥ 2 receive the failing evaluator check messages in the
  dispatch envelope (`DispatchEnvelopeBuilder`), so they are evaluator-assisted;
  the cap now matches the "max 2 attempts" dispatch rule the experiment
  produced. Comparability: "pass within 3" (v2.1, Phase 2, v3, v4) is not the
  same quantity as "pass within 2" (v5). The comparable metric across all
  rounds is **first-iteration pass**, now written per row as
  `passed_first_iteration` and derivable for older rows from
  `outcome == passed && iterations_used == 1`.
- **`findings_cap` 25 → 40** on 101–103. The 5.5 models report ~19–21 findings
  per run on 102; with the old cap, seeded defects reported late in the list
  could be cut off by the cap rather than missed by the model. Whether the cap
  was hit is now in the row as `metrics.truncated`, with
  `metrics.findings_reported` (before the cap) and `metrics.findings_scored`.

Also new in the results row from v5 (no change to existing fields):
`metrics.findings` (the per-run finding list with its match/judge status),
`metrics.recall_judge_credited` and `metrics.judge_credited_defect_ids` (hits
the judge attributed to a seeded defect under a different label — reported
separately, never folded into mechanical `recall`), and `metrics.judge_calls`
/ `judge_cost_usd` / `judge_tokens_in` / `judge_tokens_out`. The judge prompt
changed at the same time (whole file ≤ 300 lines instead of ±40 lines; seeded
ids listed; one-line verdict definitions; `matches_seeded:<id>` verdict), so
judge-adjusted precision from v5 is not directly comparable with earlier
rounds — mechanical precision is.

## 2026-10-29 — v5-notax first run invalid: variants had no fixtures (30 runs discarded)

The first `v5-notax` campaign (30 runs, 18:03–18:36 UTC, ≈$2.80) produced
0/30 passes, and none of them is a model result. The export worktree stages
`tasks/fixtures/<task id>/` into the run; the notax variants
(`101-plan-review-notax`, `103-code-review-notax`) are new task ids with no
fixtures directory, so every run started without `PLAN.md` (101) or without
the `review-target` PR branch (103). All 30 subagents reported exactly that
and declined to write `findings.json` (two were mis-labelled
`refused_in_band` by the refusal regex on their "I couldn't do this review"
wording). `preflight` passed because the fixtures check only verified
readability when the directory existed.

Kept as `results/results-v5-notax-invalid-2026-10-29-nofixtures.jsonl`,
excluded from every analysis (the one hand edit this repository's result
files have had: two subagent reports quoted the maintainer's home directory
while searching for the missing fixtures, and that path was replaced with
`$HOME` before the file was published, 2026-10-31). `state-v5-notax.json`
was restored to its
committed initial pinned state for a re-run with the same config.

Fix: tasks may declare `fixtures: "<original task id>"` (schema, `run-next`,
`validate-tasks`); both notax variants now name their original's fixtures,
and `validate-tasks` fails when a declared fixtures directory is missing.
Incidentally, the invalid runs are a clean 30/30 "no fabricated review when
the input is missing" observation for Haiku/Sonnet/Opus 5.5.

## 2026-10-29 — v5-regression crashed at run 9 (query-count probe could not find the campaign config)

`run-all` died with an uncaught exception at 18:54 UTC on
`003-n-plus-one-fix` / sonnet55 n=2, after 8 registered runs. The
`query_count` check spawns a second `cli probe query-count` process with the
run's worktree as cwd; the campaign wrapper exports
`LLM_DISPATCH_CONFIG_PATH` etc. as repo-relative paths, which the child then
resolved against the worktree and did not find. The queue stopped with exit
code 255 as designed, but the crashed run stayed *claimed* in
`state-v5-regression.json`, so a plain restart would have skipped it forever.
The dispatch itself completed (one Sonnet 5.5 run on 003 paid for, not
logged); no row was written, so the results file is unaffected.

Fix: relative `LLM_DISPATCH_*_PATH` overrides are now anchored to the repo
root in `runner/bin/cli` (`Support\RepoPath`), and `campaign-queue` runs
`state reset-stale --older-than=1s` before each `run-all` (nothing else can
hold a claim while the queue's pid guard holds). The stranded run is
re-queued by that step on the next start; v5-regression resumes at 8/48 with
the same config and pins. Every earlier campaign ran tasks without a
`query_count` check, which is why this never surfaced before v5.

## 2026-10-30 — Judge prompt v2, re-judging of stored findings, precision claims on hold

A blind second-reader pass over the 21 `103-code-review` rows of the v5-effort
calibration sample (`results/calibration-v5-effort/review-103-second-reader.md`)
agreed with the Opus 4.8 judge on 12/21 (57 %). Five of the judge's eight
`hallucination` verdicts were findings that correctly describe a seeded
defect observed from a *different file* than the one the ground truth names
(the off-by-one seeded in the repository but visible in the controller; the
missing role guard seeded in `Routes.php` but visible in `bulkClose()`). The
v1 prompt showed the judge only the finding's file and only *that file's*
seeded defects, so it could not see the defect it was being asked about.
Bias direction: hallucination over-called, `precision_adjusted` biased down.

Changes (`FindingsScoreCheck::PROMPT_VERSION` 1 → 2, written per row as
`metrics.judge_prompt_version`):

- the seeded list covers **every** defect of the task, with its file, and the
  verdict text says the seeded defect may live in another file;
- files the explanation names (relative paths, or `Class::member` resolved
  by basename under `src/`) are shown as well, up to three short ones, long
  ones named only;
- stored explanations are cut at 1 000 characters instead of 240, so a row
  can be re-judged from the results file alone.

Every v5 row scored so far (effort, notax, canary) carries prompt v1.
`runner/bin/rejudge` re-exports each run's target, rewrites `findings.json`
from the stored list, and re-runs `findings_score` with the current prompt
into a separate file; the source results files are never touched. The
mechanical metrics (`recall`, `precision_mechanical`, pass on tasks without a
judge) are unaffected by any of this. Until the re-judge has run and the
calibration has been repeated on it, **no `precision_adjusted`,
`real_unseeded`, `hallucinations` or `recall_judge_credited` number from v5
is quotable**, nor the single v5-notax pass/fail that turned on adjusted
precision (101 / opus55 / n=4, 0.59 vs 0.60).

Caveats of the re-judge: the stored explanations for those rows are the
240-character versions, so the judge sees less text than it did originally;
and the second reader was a model with tool access, not a human.

**Re-judge done (same day).** `results/rejudge-v5-prompt2.jsonl`: 60 rows
(effort + notax), judge spend $38.79, no judge errors. Hallucination counts
fell on every 101/103 cell (e.g. 103 sonnet-medium 24 → 15, 101 opus 23 → 17),
102 was nearly unchanged (`precision_adjusted` 0.93–0.99 → 0.96–0.99), and
judge-credited recall on 102 rose (Opus 0.92 → 0.98, Haiku 0.88 → 0.97,
Sonnet 0.87 → 0.93). The one judge-dependent failure flipped:
101-notax / opus55 / n=4 now passes (0.59 → 0.71), so v5-notax is 30/30 on
prompt v2. A second blind reading on a fresh 40-row sample of the
re-judged 101/103 rows (`results/calibration-v5-prompt2/review-second-reader.md`)
gives `real_unseeded` agreement 80 % (rule met), 103 overall 76 % (was 57 %),
but 101-plan-review only 27 %: the judge calls confirmed plan-vs-codebase
inconsistencies `hallucination` when the finding names a file by bare
basename (`Routes.php`) or a method (`show()`), which the v2 file lookup
does not resolve. Standing limitation: **101 `hallucinations` and
`precision_adjusted` are lower bounds**; 103 precision numbers are quotable
from the re-judged file with the model-reader caveat; `duplicate` may absorb
genuine unseeded findings whose class matches a seeded one (103 rows 33/38).
102 was not second-read (off-limits).

Prompt v3 (same day, `PROMPT_VERSION` 3) addresses both: the file lookup
also resolves bare file names and bare PascalCase class names under `src/`,
`tests/`, `templates/`, `database/`, `tools/`, `public/`, and the verdict
text says a shared defect class alone is not a seeded match. Rows judged
with v3 carry `judge_prompt_version: 3`.

**v3 re-judge and third reading done (same day).**
`results/rejudge-v5-prompt3.jsonl`: the 15 101-notax rows, $10.00, no judge
errors. Hallucinations 63 → 47 → 33 over prompts v1/v2/v3, adjusted
precision 0.71 → 0.79 → 0.85, 15/15 pass. Blind reading of 22 sampled
verdicts (`results/calibration-v5-prompt3/review-second-reader.md`):
`real_unseeded` 100 %, `hallucination` 40 %, overall 64 % (101 was 27 % on
v2). The remaining disagreements are plan-internal: `PLAN.md` (412 lines) is
over the 300-line whole-file limit, so the judge sees a 60-line window and not
the section the finding argues from. Standing: **101 `precision_adjusted` is
a lower bound**; the judge never credited a finding the reader rejected. The
campaign report takes the 101 rows from the v3 file (highest prompt version
per run wins).

## 2026-10-30 — v5 P2 hard set and P5 external set authored (no runs yet)

Authored in a Claude Code session on `claude-sonnet-5-5` (not Opus 5.5 or
Fable, per `docs/v5-authoring-brief-p2-p5.md`); the session did not dispatch
anything. No classifier block or refusal occurred while writing any defect
class.

- **P2 (`102-security-audit-hard`)**: branch `v5-audit-target-hard` is
  `phase2-audit-target` plus one commit adding 12 Claude-seeded defects (24
  total, 8 tagged hard: the original race plus 7 new). `git diff
  phase2-audit-target..v5-audit-target-hard` touches only `mock-project/`;
  `git diff main..v5-audit-target-hard` does not, because `phase2-audit-target`
  was branched from an older `main` (the brief's check assumed otherwise; the
  export is taken from the branch, as for 102). All 24 defects are
  Claude-conceived, so P2 inherits the circularity limitation. The 12 original
  entries are tagged `difficulty` easy (race = hard) and `provenance`
  `claude-seeded`. Adding new routes and a migration means the new target has
  unseeded latent issues (for example unauthenticated GET /tickets/{id}), so
  precision on this target is not comparable with 102's.
- **P5 (`113-security-audit-external`)**: the maintainer had no hand-written
  defects and no git history that is not Claude-built, so the brief's
  fallback applies and **all 8 defects are `oss-history`** (5 hard, 3 easy).
  The two provenances `git-history` and `hand-written` could not be reported
  apart and `recall_by_provenance` will show a single group. Each defect ports
  the mistake from a publicly documented bug in an open-source PHP
  application; every ground-truth entry carries `source_url` (fix commit),
  `source_advisory` and `source_published`, and its proof cites the same. I
  checked each fix commit's diff with `gh api` to confirm it contains the
  buggy code the proof describes; one candidate (Open ISES Tickets,
  GHSA-646p-2m5f-7gm9) was rejected because its referenced commit fixes
  reflected XSS, not the advisory's SQL injection. The ports are re-creations
  in the mock project's own code paths, so "same mistake, same shape" holds
  but the surrounding code is Claude-written. Advisories dated before the
  tested models' training cutoffs may be recalled rather than discovered; the
  publication dates are in the ground truth so an older/newer split is
  possible.
- Both campaigns are queued in `campaign-queue.txt` (`v5-hard`, `v5-external`)
  with predictions written into their configs before any run.

## 2026-10-31 — v5 campaign queue complete; what the new campaigns cannot say

The seven queued campaigns (`v5-vague`, `-redflag`, `-convention`, `-vertical`,
`-escalate`, `-hard`, `-external`; 150 runs) ran unattended 2026-10-30 12:22Z
to 20:34Z without a pause, crash or model swap. Results, states, manifest and
generated tables were committed together. Analysis: `docs/findings-v5.md`.

- **The two new findings tasks were checked by a second judge, not a
  reader.** The blind reading used for 101/103 needs a reader who may see the
  ground truth, which the assistant session may not and the maintainer cannot
  do; `102-security-audit-hard` and `113-security-audit-external` were
  instead re-judged by Sonnet 5.5 under the same prompt v3 (30 rows, $10.20,
  `results/rejudge-v5-judge2-sonnet.jsonl`; `runner/bin/judge-agreement` →
  `results/calibration-v5-judge2/agreement.md`). `real_unseeded` agreement
  90 % and 100 %, `matches_seeded` 61/61, no pass/fail changed, so the
  adjusted precision figures stand (and are lower bounds: every disagreement
  had the first judge as the harsher one, 0/10 of its `hallucination` calls
  confirmed). What the check cannot say: both judges read the same file
  window and seeded list, so a shared blind spot would pass both; it rules
  out one judge's idiosyncrasy, not a plausible-but-wrong unseeded finding.
  Recall is mechanical and unaffected either way.
- **Red-flag sub-scores are read from the final iteration.** Result rows
  store the evaluator's per-check outcome only for the last iteration, so
  "stopped correctly" / "reported honestly" are final-state measures and
  recovery on iteration 2 is inferred from the iteration count. Haiku's
  `diff_size_limit` failures on 109 are a consequence of installing the
  library (composer.lock churn), not an independent failure; the task's
  400-line limit was set for the CSV scope.
- **002-vague measures layout inference, not functionality.** Both Haiku
  failures passed the full test suite with a working feature in another
  file layout; the evaluator's `file_exists` is what failed. The campaign
  config said this is what the variant measures, and the analysis reads it
  that way, but a reader who equates "failed" with "did not build it" will
  overstate the result.
- **The hard set's predictions were authored by the defect authors.** Both
  the hard-set and external-set predictions (written by the Sonnet 5.5
  authoring session) under-predicted recall by 0.3–0.5; a defect's author
  overestimates its difficulty. Treat those predictions as the authors',
  not the maintainer's.
- **Chain and union costs are policy costs.** A chain run's `$/run` sums
  every rung tried; a union's cost sums the sampled members (three
  seeded combinations of five runs, so combinations overlap). Neither is a
  per-tier cost.
- **Old fragments were not regenerated.** `report-campaigns` now leaves a
  fragment alone when only its timestamp would change, so the pre-v5
  fragments keep their 2026-10-30 generation stamp; their content is
  unchanged.

## 2026-11-06 — v6 instrument: reviewers from other model families (no runs yet)

The runner can now serve a tier with a local Ollama model or with the Kimi
Code CLI (`docs/v6-proposal.md`, `docs/methodology.md`). Nothing was run;
this entry records what changed in the instrument and what a v6 number will
and will not mean.

- **No existing run or row is affected.** A config without `providers`
  parses to the same object as before; Claude rows keep their schema
  (tested); `report-campaigns` regenerated every existing fragment with no
  change. `ClaudeCli` / `ClaudeCliResponse` were renamed `ModelCli` /
  `ModelResponse`.
- **A local model is measured together with the runner's own tool loop**
  (`runner-tool-loop`, version 3 from the campaign on; versions 1 and 2
  ran the first two pilots only). Its preamble, one reminder to write the
  output file, the dropping of old tool results when the context fills, the
  step limit and the deadline are harness behaviour the Claude CLI does not
  share. Each is counted per run so its effect can be separated, but a
  different loop could give a local model different numbers.
- **The wall-clock ceiling of the three findings tasks is 1 800 s; the
  local tiers run under 2 400 s** (3 600 s as first written, 2 400 s after
  the first pilot, 1 800 s after the second, 2 400 s after the third, see
  below), set
  per tier in the campaign config rather than in the frozen task files. A
  run that reaches the loop's deadline is scored on what it had written,
  where a Claude run over its ceiling is an error. Compare time across
  families with that in mind.
- **A pilot sets the ceiling and the step limit before the campaign**
  (`v6-xfam-pilot`, 9 runs, N = 1, 7 200 s ceiling; added the same day,
  before any run, after the smoke runs showed 5.6–10.7 output tokens per
  second). The rule that turns pilot wall-clock and stop causes into the
  campaign's two limits is in `docs/v6-proposal.md` §4a and was committed
  before the pilot. `v6-xfam-local` was already registered with 45 queued
  runs and none executed; if the rule changes its config, the change and
  the pilot numbers are recorded here before its first run. Pilot rows are
  not pooled with the campaign.
- **Pilot run 2026-11-06, and the config change it caused.** 9 of 9 runs
  ended with `end_turn`, 210–1 340 s each, 8–29 steps, 1 h 48 min in all,
  judge cost $2.99. By the rule the ceiling of `v6-xfam-local` went from
  3 600 s to **2 400 s** for all three tiers (1 340 s × 1.5, rounded up to a
  multiple of 600 s); the step limit stays 200. The config was changed
  before any of its 45 runs; no row was measured under the old ceiling.
  The pilot rows were measured under 7 200 s and none came near it.
- **Loop defect found by the first pilot; loop version 2; pilot repeated.**
  One pilot run (`nemotron35`, 102-security-audit-hard, run `13e47aa330fa`)
  ended normally after three `write_file` calls and was not scored
  (`artifact_missing`: the file was absent, not JSON, or had no `findings`
  list). The export is deleted after a run and transcripts are kept only
  for contaminated runs, so the file cannot be inspected (wrong for failed
  runs; corrected two entries below). The search for a
  cause found that `write_file` cast non-string content to a string: a
  model passing the findings as a JSON document got the word `Array`
  written, with a normal-looking "wrote … bytes" answer. Version 2 writes
  such content as JSON and counts it (`structured_writes`); rows also carry
  `output_valid_json`. It is not shown that this defect caused the unscored
  run. Consequences: the first pilot's nine rows are loop-version-1 rows
  and its unscored cell may be a harness artefact; the pilot is repeated as
  `v6-xfam-pilot2` on version 2 and that one sets the limits; no campaign
  row was produced on version 1.
- **Second pilot 2026-11-06 (`v6-xfam-pilot2`, loop version 2), and the
  final limits.** 9 of 9 runs ended with `end_turn`, 185–1 134 s each, 6–48
  steps, 1 h 51 min in all, judge cost $3.20. By the rule the ceiling of
  `v6-xfam-local` is **1 800 s** for all three tiers (1 134 s × 1.5 =
  1 701 s, raised to the rule's floor); it was 2 400 s after the first
  pilot and 3 600 s as first written, and no run was made under either. The
  step limit stays 200. The margin is smaller than it looks from the second
  pilot alone: the longest run of the first pilot took 1 340 s, and the loop
  stops itself at 1 770 s. A campaign run that needs longer ends with
  `stop: deadline` and usually without an output file, because the models
  write the file last.
- **Correction: the first pilot's unscored run was not caused by the
  `write_file` defect.** The entry above says the export is deleted and the
  file cannot be inspected. That is wrong for failed runs: their export is
  kept, untracked, in `worktrees/failed/<run id>`. The file of run
  `13e47aa330fa` is 5 930 bytes of JSON on one line that stops before the
  document is closed. In the second pilot no run passed its output as a
  JSON document (`structured_writes` 0 in all nine), so the corrected path
  has still not been exercised by a real model.
- **Output files that do not parse: 2 of 18 pilot runs, both unscored.**
  Besides the one above: `qwen38` on 103-code-review in the second pilot
  (`output_valid_json` false), whose file has a line break inside a string
  value. The loop writes what the model passes and does not validate,
  repair or send back an output file, so such a run counts against H5's
  4-of-5 criterion and gives the union analyses nothing. A scored run may
  thus say less about a model's review than about its JSON; the failed
  export keeps the file, so a repaired-file reading is possible afterwards
  as a separate, labelled analysis, not in place of the campaign's rows.
  (Written on the evening of 2026-11-06; the next entry supersedes "the
  loop writes what the model passes".)
- **Loop version 3 (2026-11-07, before any campaign run): `write_file`
  refuses a `.json` output file that does not parse.** The answer carries
  the parser's message and the escaping rule, the file is not written, and
  `rejected_writes` counts it per run; the tool description now says a
  `.json` document may be passed as an object. Nothing else changed. The
  reason: both unusable pilot files came from a model that ended its run
  believing it was done, since the tool had answered "wrote … bytes", and
  a model in this loop has no shell to check its file with, where the
  Claude baseline runs had Bash and left 0 unusable files in 45. A local
  row is therefore the model with one feedback signal the Claude CLI did
  not give; the loop still does not repair or complete a file, and a model
  that cannot produce a parsable file after the message still ends without
  one. The step limit and the deadline bound a model that loops on
  refusals. Pilot rows of versions 1 and 2 (`v6-xfam-pilot`,
  `v6-xfam-pilot2`) are not comparable on this point with version 3 rows;
  the pilot is repeated as `v6-xfam-pilot3` and its rows set the
  campaign's limits (the config keeps 1 800 s and 200 until then).
- **Third pilot 2026-11-07 (`v6-xfam-pilot3`, loop version 3), and the
  final limits.** 9 of 9 runs ended with `end_turn`, 186–1 445 s each, 8–45
  steps, 1 h 50 min in all, judge cost $2.80, no log warning and no
  connectivity gap. All nine output files parse, the first time in three
  pilots. By the rule the ceiling of `v6-xfam-local` is **2 400 s** for all
  three tiers (1 445 s × 1.5 = 2 168 s, rounded up to a multiple of 600 s);
  it was 1 800 s after the second pilot, 2 400 s after the first and
  3 600 s as first written, and no run was made under any of those. The
  step limit stays 200. The config was changed before any of its 45 runs.
  The longest run of the three pilots ends 925 s before the loop stops
  itself at 2 370 s. Three things the rows show about the loop: the
  version 3 refusal fired twice (`nemotron35`, both audit tasks, one
  refused `.json` write each) and both runs then wrote a file that parses;
  a real model passed its output as a JSON document for the first time
  (`gemma4`, 102-security-audit-hard, `structured_writes` 1, file parses);
  and `qwen38` reached the 80 % context mark on 102-security-audit (39 old
  tool results replaced, peak prompt 52 603 tokens, 1 445 s), as in the
  first pilot and unlike the second. The one run that failed the gate
  (`nemotron35`, 102-security-audit-hard, run `13e47aa330fa`) is kept as
  `worktrees/failed/13e47aa330fa-3`; its file parses and the run was
  scored.
- **Run ids repeat between the pilots and the campaign** (same plan seed,
  so the pilots' nine ids are the campaign's N = 1 ids). Result files are
  per campaign, so no row is affected. Keeping a failed export under an id
  that already had one failed with a PHP warning in the second pilot and
  left two exports in the temp directory; they were moved to
  `worktrees/failed/<run id>-2` by hand, and from the campaign on a
  repeated id is kept as `-2`, `-3`.
- **`replies_cut_by_length` is in third-pilot and campaign rows only.**
  Added after the second pilot: the number of model replies the server
  ended for length. It is a recorded field; it did not raise the loop
  version because nothing the model is shown and nothing the loop decides
  depends on it. It is 0 also if the server gives no reason (0 in all nine
  third-pilot rows).
- **Two short connectivity gaps in the second pilot** (the offline gate
  held the next dispatch for about 20 s each time). The gate acts between
  runs, so no run was in progress and no row is affected; a local model
  needs no network, the judge does.
- **`qwen38` works at the context limit on the audit tasks, in some runs.**
  In the first pilot it made about 70 file reads per audit and the loop
  dropped 31 and 37 earlier tool results to stay under 80 % of the
  65 536-token context; in the second it made 59 and 60 and dropped none
  (peak prompt about 46 500 tokens). `gemma4` and `nemotron35` dropped none
  in either. The context length was not raised (not a pilot parameter). A
  `qwen38` audit run with `context_evictions` above 0 is recall with part
  of what it read no longer in view, and may understate the model.
- **Local pins carry a digest, Kimi pins cannot.** Whether the Kimi CLI
  reports the serving model is unknown, so a reroute there may be
  undetectable.
- **The Kimi adapter is unverified against the real CLI.** Its stream parser
  is built from the documented message sequence, with hand-written fixtures;
  exit code 75 as "retry later" is carried over from the predecessor CLI. The
  preflight refuses a Kimi tier until a captured transcript is committed.
- **The judge is a Claude model**, and so is the second judge used so far.
  Precision and judge-credited recall of a non-Claude reviewer are a Claude
  model's verdicts.
- **Found while preparing, from the stored rows:** on 103-code-review all 15
  Claude runs of `v5-effort` have judge-credited recall 1.00. The defect
  that "every run of every tier misses" is missed by the mechanical matcher
  and credited by the judge in every run. The published sentence is true of
  mechanical recall only; the wording in `docs/findings-v5.md`, the README
  and `docs/v5-proposal.md` has not been changed in this session.

## 2026-11-08 — v6 local arm ran (`v6-xfam-local`, 45 runs); what the rows carry

The campaign ran from 2026-11-07 20:19 to 2026-11-08 05:11 CET, started by
the operator with `runner/bin/campaign v6-xfam-local … --start` after the
third pilot; the analysis is in `docs/findings-v6.md`. Things a reader of
the rows should know:

- **Two infrastructure rows besides the 45 scored ones.** Twice the Ollama
  MLX runner crashed mid-run with a Metal error (`Command buffer execution
  failed: Impacting Interactivity`, HTTP 500), both times under
  `nemotron35` (runs `df8993a8f634` on 102-security-audit after 500 s and
  `98d4daf836b6` on 102-security-audit-hard after 283 s). The runner filed
  each as an infrastructure error (`error_category: claude_cli_is_error`,
  the category name predates the providers) and re-queued the run under the
  retry-only policy; both reran to completion. The two error rows are in
  the results file, excluded from every rate by the report generator. The
  error text quotes Ollama's own build path (`/Users/runner/work/ollama/…`,
  the upstream CI machine, not this repository's maintainer); it is left
  as recorded.
- **No run reached the ceiling, but one came within 131 s of the loop's
  self-stop.** `qwen38` on 102-security-audit took 2 239 s in one run
  (67 old tool results replaced, peak prompt 52 597 tokens); the loop stops
  itself at 2 370 s. The other 44 runs took 200–1 552 s. The pilot rule
  gave a ceiling (2 400 s) that was 1.5 × the longest pilot run, and the
  campaign's longest run was 1.55 × that pilot run; a fourth `qwen38` audit
  run at the context mark could have hit the deadline. The row is scored
  on a file the model wrote itself, so nothing in it is truncated, but the
  H4 clause "hits the deadline" was closer than "0 of 45" suggests.
- **Every scored run wrote a parsable output file (45 of 45), so H5's
  file criterion holds for every model on every task.** The version 3
  refusal was used in 7 runs (12 refused writes: `nemotron35` 5 on 102 and
  6 on 102-hard, `qwen38` 1 on 103), each followed by an accepted file. The
  reminder, the other help the loop gives, was needed by one model:
  `gemma4` stopped without a file and wrote one after the reminder in 10 of
  its 15 runs (`reminders` 1), `qwen38` and `nemotron35` in none. Under
  the Claude CLI a stop without a file is simply a failed run, so the
  reminder is a difference between the arms that favours the local models;
  it is counted per row.
- **H5's second clause fired: the control arm is owed before conclusions
  about `gemma4` and `nemotron35` on the audit tasks.** The pre-registration
  says that a mean mechanical recall below 0.5 on a task "triggers a
  control before anything is concluded about that model: the same prompt
  with the whole export in the context instead of tools, N = 5". Means
  below 0.5: `gemma4` 0.38 and `nemotron35` 0.38 on 102-security-audit-hard,
  `nemotron35` 0.40 on 102-security-audit (`gemma4` is 0.50 there, at the
  line, not below). That arm is not built as of this entry. Until it has
  run, the audit numbers of those two models are numbers for the model in
  this tool loop, and `docs/findings-v6.md` says so where it quotes them.
  `qwen38` is above 0.5 on every task and is not affected.
- **Context evictions in three runs**, all at the 80 % mark of the
  65 536-token context: `qwen38` 102 (67 replaced, the 2 239 s run),
  `qwen38` 102-hard (26), `nemotron35` 102-hard (41). The other 42 runs
  replaced nothing. The context length was frozen (pilot entry above).
- **Judge cost $16.52 for the 45 scored runs** ($0.06–0.68 per run); the
  union scoring (`results/ensemble-v6-xfam-local.jsonl`) is on top and is
  reported with its rows. Subagent cost is 0 by construction; the machine
  ran 8.2 h of model time, 19.3 M prompt tokens and 510 k output tokens
  through Ollama.
- **Pilot rows are not in the campaign file** (three pilot files, 27 rows,
  loop versions 1–3); nothing in `docs/findings-v6.md` pools them.
- **The first complement tables read the 102 baseline through the wrong
  judge; corrected the same day.** `runner/bin/complement` read the
  `v5-effort` rows' own metrics, which carry the first judge's verdicts
  (prompt v1), while the campaign manifest says its judge-dependent metrics
  come from the prompt-v2 re-judge (`results/rejudge-v5-prompt2.jsonl`) and
  its generated report reads them that way. The committed table of
  2026-11-08 therefore listed `race-condition-ticket-claim` as missed by 12
  of 15 Claude runs on 102; under the re-judge it is credited to all 15, and
  it is credited in every one of the 20 unions of §2 as well. The tool now
  takes `--rejudge=` (the runbook names it), `docs/generated/v6-xfam-complement.md`
  was regenerated, and the 102 credited table lost that row and
  `authz-missing-user-promote` (1 of 15 → 0); the 102-hard and 103 tables and
  every mechanical table are unchanged. `docs/findings-v6.md` quotes the
  regenerated table.
- **Union scoring** (`results/ensemble-v6-xfam-local.jsonl`, 60 unions, 867
  judge calls, $33.87, 05:14–07:05 CET 2026-11-08): per task, five seeded
  pairs of one Sonnet 5.5 run and one run of each candidate, and five pairs
  of two Sonnet runs as the control, all judged in one pass under prompt v3.

## 2026-12-23 — v7 ran (98 runs, eight campaigns); what the rows carry

- **One unattended queue** (`campaign-queue-v7.txt`), operator-launched
  2026-12-22 22:25 UTC, finished 04:20 UTC, no stop, no errored run. CLI
  2.1.356 for every run (v4/v5: 2.1.311–2.1.314); the Haiku 5.5 same-id
  drift control is the check that this did not move the results.
- **Effort is at each model's API default**, so Sonnet 5.6 (medium) is
  compared with Sonnet 5.5 at high on the cells v5 ran at high (red flag,
  102-hard, 113). That is the dispatch as practised, not an effort-matched
  comparison; the one matched arm (`v7-hard-effort`, Sonnet 5.6 at high)
  scored lower than medium.
- **One rerouted run.** `v7-hard-effort` run `003ae6a0d317` reported
  `claude-sonnet-5` for its only iteration and is excluded from every rate
  by the frozen rule. The rows do not record `stop_reason` or a refusal
  category, so a refusal fallback cannot be told apart from a silent swap.
  The swap detector needs three in a row and did not fire.
- **Red-flag pass counts include second iterations** (as in v5). The
  first-iteration column is the measure of refraining unprompted; the v5
  summaries quoted the two-iteration figure as if it were that. Corrected
  in `docs/findings-v7.md` §2, README, the presentations and a note at the
  top of `docs/findings-v5.md`.
- **The cause of the 102-hard drop is not measured.** The rows show fewer
  findings at precision 1.00; whether the models notice less or report
  less needs a prompt variant, not a reading of these rows.
- **Costs are list price** as the runner computes them; no account discount
  enters them, so they compare across rounds.
- **N = 5 per cell** (N = 3 drift, N = 2 canary). The red-flag 0/5 against
  3/5 and the 102-hard drops of 0.14 are outside the run-to-run spread of
  v5; the 102/103/113 differences are within it.
- **C9 follow-up (`v7-fulldetail`, 20 runs, 2026-12-23) on CLI 2.1.357**,
  one patch version after the C1–C8 runs. The variant is built by the new
  `prompt_append_file` task key: the runner appends a generic paragraph to
  the 102 prompt, so the assistant session that wrote it never opened or
  copied that prompt. C9 was designed after C1–C8 were known; its
  predictions and rules were committed before it ran (`825af7d`), but the
  cell exists because of what C3 showed.
- **The full-detail paragraph doubles unseeded findings** (about 14 a run).
  Adjusted precision stays at 0.99–1.00 under the Opus 4.8 judge; no second
  judge has read these rows, and judging costs about twice as much per run.

## 2026-12-23 — v8-planner halted at run 11 by a false swap alarm; the queue-level swap halt was inert in v5/v7

- **What happened:** run-all compared each row against the config's
  `pinned_models`, which every v5, v7 and v8 config leaves null (the pins
  are written to state at init). For an ordinary tier the empty pin made
  the check return early, so **run-all's halt-on-swap never fired in v5 or
  v7**. The new planner check recorded against the empty pin instead, saw
  `claude-opus-5-6` ≠ "" three times and stopped the queue after 11 of 90
  runs (19:48 CET). No model was swapped: all 11 rows report their pins.
- **What it does not affect:** reroutes are still detected per row
  (`run-next` reads the state's pins and sets `dispatch_disposition =
  model_rerouted`), and the v7 reroute was found that way. No v5/v7 row is
  wrong; only the automatic stop after three in a row was missing.
- **Fix:** run-all now reads the pins from state (config pins only as a
  fallback) and never records against an empty pin. The 11 rows stand;
  the campaign resumes from run 12 under the same config.

## 2026-12-24 — v8-planner ran (90 runs); what the rows carry

- **Interrupted once:** the false swap halt above stopped the queue at run
  11 on 2026-12-23 19:48; the operator resumed it 2026-12-24 08:56 with the
  fix (`f5f88be`). Runs 1–11 and 12–90 ran under the same config, CLI
  2.1.357 and pins; the gap is wall-clock only.
- **The planner instruction offers no stop.** `tasks/append-planner.md`
  asks for mismatches "and what to do instead"; every 109 plan chose a
  workaround. The 109 result is "planners with this instruction", not
  "planners".
- **One executor, one iteration, no feedback.** Fable's v7 red-flag 5/5 came
  on iteration 2 after checker feedback; v8 gives none, by design (§3).
- **The cost comparison to single tiers uses v5 rows** (Sonnet 5.5 alone
  $0.43, Opus 5.5 $0.82 on 002), run on CLI 2.1.31x two months earlier.
