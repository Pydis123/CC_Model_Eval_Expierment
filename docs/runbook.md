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

## Never

- Launch `run-all`, the probe, or any dispatch from an assistant session.
- Open the 102 prompt, `tasks/ground-truth/102-*.json`, or the probe's
  framings in an assistant session.
- Run offensive-framing probes at all (out of scope since 2026-10-29).
- Edit `results/*.jsonl` by hand, or change a config/state file mid-campaign
  without a `docs/limitations.md` entry.
- Commit `worktrees/`.
