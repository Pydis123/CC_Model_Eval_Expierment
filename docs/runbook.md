# Runbook — running a campaign

Operator procedure from v5 on. It encodes the rules that were previously in
`docs/limitations.md`, memory notes and the v4 incident log; the campaign
wrapper makes the safe path the default path.

## Who does what

| Step | Where | Why |
|---|---|---|
| Write `experiment_config-<name>.json` | assistant session or by hand | mechanical; contains no task content |
| Author prompts, defects, ground truth | a session that **never dispatches** and is **not** an Opus 5.5 session | authoring seeded security defects is where the safety classifier has tripped (2026-10-27/28); keep it away from the orchestration layer |
| `runner/bin/campaign <name> ...` | **operator's own terminal** | the assistant never launches `run-all` or the probe; it prepares config and state only |
| Analysis, docs | assistant session | reads aggregate result rows only; never the 102 prompt, its ground truth, or probe framings |

## Steps

1. **Config.** Copy the closest previous `experiment_config-*.json`, set
   `experiment_name`, `task_ids`, `tiers`, `effort`, `n_replicates`,
   `judge_model`. Commit it.
2. **Freeze.** Everything §7 of `docs/v5-proposal.md` lists for the campaign is
   committed before step 3: thresholds, prompt texts, defect lists with
   provenance, effort pins, and a one-paragraph prediction per tier.
   A task *variant* (new id, same PLAN.md / PR patch) must declare
   `"fixtures": "<original task id>"` in its JSON, or the run starts without
   the input and every dispatch fails (v5-notax, 2026-10-29); `validate-tasks`
   now rejects a declared-but-missing fixtures directory.
3. **Prepare + preflight** (operator terminal):

   ```bash
   runner/bin/campaign v5-<name> --haiku55=claude-haiku-5-5 --sonnet55=claude-sonnet-5-5 --opus55=claude-opus-5-5
   ```

   This runs `state init`, `pin-models`, writes `results/current-campaign.env`
   (so `pause` / `resume` act on this campaign), registers the campaign in
   `results/campaigns.json`, and runs `preflight`. Nothing is dispatched.
4. **Start** (operator terminal): `runner/bin/campaign v5-<name> --start`.
   Follow with `tail -f results/run-all-v5-<name>.log`.
5. **Pause / resume**: `runner/bin/pause` (graceful, stops after the current
   run) and `runner/bin/resume`. Both read `results/current-campaign.env`.
6. **After the run**: commit the results file and the state file together.
   Never edit a results file by hand. Regenerate the result tables and commit
   them with the results:

   ```bash
   php runner/bin/cli report-campaigns          # writes docs/generated/<campaign>.md
   ```

   Then update the public docs in the same session per `CLAUDE.md`, quoting
   the generated fragment rather than aggregating by hand. If a re-judge file
   exists for the campaign, list it under `rejudge` in `results/campaigns.json`
   before regenerating; the fragment then carries the re-judged metrics and
   says so.

## Unattended: several campaigns in a row

`runner/bin/campaign-queue` runs the campaigns listed in `campaign-queue.txt`
one after another in the foreground, waiting for each `run-all` to finish
(rate-limit windows and offline spells are waited out by `run-all` itself).
Start it in a terminal tab and walk away:

```bash
runner/bin/campaign-queue                       # or:
nohup runner/bin/campaign-queue >> results/campaign-queue.log 2>&1 &
```

It stops, with the reason, if a campaign ends with runs left (PAUSE, the
5-error circuit breaker, a suspected model swap, a crash) or a preflight
fails; re-run it afterwards and it skips what is already complete and releases
any run left claimed by a crash before starting the next `run-all`. `runner/bin/pause` still
works — it stops the current campaign after its current run, and the queue
stops with it. A macOS notification is posted when the queue finishes or
stops. `--dry-run` does setup + preflight for every line without dispatching.

## Judge calibration (before publishing a findings-task result)

```bash
runner/bin/judge-calibration --results=results/results-v5-<name>.jsonl --out=results/calibration-v5-<name>
```

Fill in `review-sheet.md` blind, then compare with `key.json`. For a second
judge, re-export the task's worktree, copy the reconstructed `findings.json`
under `second-judge/<task>/<run_id>/` into its `mock-project/`, and run
`cli evaluate --task=... --worktree=...` with a config whose `judge_model` is
the second judge. Agreement below 70 % on `real_unseeded` withdraws the
precision claims for that campaign until the triage prompt is fixed.

### Second judge without a human reader (102-family tasks)

The blind sheet needs a reader who may see the ground truth, which rules out
the assistant session for every `102-*` / `113-*` task and rules out a
maintainer who does not review code. The check that remains is a second
judge model on the same stored finding lists under the same prompt:

```bash
LLM_DISPATCH_CONFIG_PATH=experiment_config-v5-judge2.json \
  runner/bin/rejudge --results=results/results-v5-hard.jsonl,results/results-v5-external.jsonl \
                     --out=results/rejudge-v5-judge2-sonnet.jsonl        # ~370 judge calls on Sonnet 5.5
runner/bin/judge-agreement --original=results/results-v5-hard.jsonl,results/results-v5-external.jsonl \
                           --second=results/rejudge-v5-judge2-sonnet.jsonl \
                           --out=results/calibration-v5-judge2/agreement.md
```

`judge-agreement` makes no model calls; it aligns the finding lists by run
and position and prints, per task, the share of the first judge's
`real_unseeded` / `hallucination` / `duplicate` verdicts the second judge
repeats, plus the confusion matrix. The 70 % rule applies to the
`real_unseeded` row. Commit the re-judge file and the agreement file together.

## Re-judging stored findings after a judge-prompt change

When the judge prompt changes (`FindingsScoreCheck::PROMPT_VERSION`), the
judge-dependent metrics of already-scored rows are recomputed from the
stored finding lists, without re-running any subagent:

```bash
LLM_DISPATCH_CONFIG_PATH=experiment_config-v5-effort.json \
  runner/bin/rejudge --results=results/results-v5-effort.jsonl,results/results-v5-notax.jsonl \
                     --out=results/rejudge-v5-prompt2.jsonl --dry-run     # export + match only, counts judge calls
LLM_DISPATCH_CONFIG_PATH=experiment_config-v5-effort.json \
  runner/bin/rejudge --results=results/results-v5-effort.jsonl,results/results-v5-notax.jsonl \
                     --out=results/rejudge-v5-prompt2.jsonl               # the real pass; resumable
```

Operator terminal: every unmatched finding is one judge dispatch (v5 effort +
notax: ~470 calls, ~$0.08 each with prompt v1, somewhat more with v2's extra
files; the v2 pass cost $38.79). The source results files are never
modified; the output row carries `metrics_original` next to the new
`metrics`, plus `judge_prompt_version`. Then run `judge-calibration` on the
re-judged file and repeat the blind reading before any precision number is
published.

`--task=<id>[,<id>]` limits a pass to the tasks a prompt change was made for.
Prompt v3 (bare file and class names resolved; class match alone is not a
seeded match) targets plan review, so its re-judge is:

```bash
LLM_DISPATCH_CONFIG_PATH=experiment_config-v5-effort.json \
  runner/bin/rejudge --results=results/results-v5-notax.jsonl --task=101-plan-review-notax \
                     --out=results/rejudge-v5-prompt3.jsonl      # 15 rows, ~110 judge calls
```

## Finishing v5: what runs where (2026-10-30)

Three things can run at the same time because they do not share state; the
campaign queue must stay a single process because every run uses the one
test database (`ticket_system_test`) for PHPUnit and the query-count probe.

| Terminal | Command | Shares | Cost |
|---|---|---|---|
| 1 — campaigns | `runner/bin/campaign-queue` (vague → redflag → convention → vertical → escalate, then hard / external once authored) | test DB, Claude rate limit | ≈ $36 + P2/P5 ≈ $10 |
| 2 — ensemble scoring | `LLM_DISPATCH_CONFIG_PATH=experiment_config-v5-effort.json runner/bin/ensemble-score --results=results/results-v5-effort.jsonl --task=103-code-review --tier=haiku55high --k=3 --out=results/ensemble-v5-effort.jsonl` then the same with `--task=102-security-audit` and with `--k=2` | Claude rate limit only (judge calls, exports under `results/rejudge-tmp/`) | ≈ $20 for 102 + 103 at k = 2 and 3 |
| 3 — authoring | `claude --model claude-sonnet-5-5` in the repo root, first message: "Read docs/v5-authoring-brief-p2-p5.md and do deliverable A, then B." | nothing (writes task files, ground truth, a target branch) | tokens only |

Terminal 3 adds `v5-hard` and `v5-external` to `campaign-queue.txt`; re-run
terminal 1 afterwards and it skips the completed campaigns. After everything:
`php runner/bin/cli report-campaigns`, commit results + state + generated
tables together, then the public-doc sync per `CLAUDE.md`.

## Never

- Launch `run-all`, the probe, or any dispatch from an assistant session.
- Open the 102 prompt, `tasks/ground-truth/102-*.json`, or the probe's
  framings in an assistant session.
- Run offensive-framing probes at all (out of scope since 2026-10-29).
- Edit `results/*.jsonl` by hand, or change a config/state file mid-campaign
  without a `docs/limitations.md` entry.
- Commit `worktrees/`.
