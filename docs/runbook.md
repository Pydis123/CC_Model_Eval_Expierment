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

## Cross-family campaigns (v6)

Tiers served by something other than the Claude CLI are named in the
campaign config (`providers`: tier → `ollama` or `kimi`); everything else in
this runbook applies unchanged. `docs/v6-proposal.md` is the pre-registration.

### Local models through Ollama

1. **Machine.** MariaDB up as usual (the preflight checks it). Start Ollama
   so that only one model is held in memory, and close what else is using it:

   ```bash
   launchctl setenv OLLAMA_MAX_LOADED_MODELS 1     # then restart the Ollama app; or: OLLAMA_MAX_LOADED_MODELS=1 ollama serve
   ```

2. **Prepare + preflight** (nothing is dispatched). Pins carry the digest, so
   a re-pulled tag cannot slip in; `ollama list` shows it as the model id:

   ```bash
   runner/bin/campaign v6-xfam-local --qwen38=qwen3.8:27b-mlx@5642e97495e1 --gemma4=gemma4:31b-mlx@637cc0ff1570 --nemotron35=nemotron-3.5-lightning:30b-mlx@d1e17d7dabac
   ```

3. **Smoke each tier** before spending hours. This calls the model once on a
   throwaway two-file project: no task prompt, no result row.

   ```bash
   source results/current-campaign.env
   for t in qwen38 gemma4 nemotron35; do runner/bin/reviewer-smoke $t; done
   ```

   Each must end with `output file     valid JSON written`. While one runs,
   `ollama ps` in another terminal must show `CONTEXT 65536` and `100% GPU`;
   a smaller context means the server ignored the request's `num_ctx`
   (set `OLLAMA_CONTEXT_LENGTH=65536` and restart Ollama), and a CPU share
   means the model does not fit beside whatever else is loaded. A tier that
   fails the smoke is a harness problem: stop and fix it, do not start.

   **Pilot before the campaign.** Nine runs (N = 1) under a 7 200 s ceiling,
   to set the campaign's ceiling and step limit from measured runs
   (`docs/v6-proposal.md` §4a holds the rule). Its rows are not campaign data.
   `v6-xfam-pilot` was the first pilot, on loop version 1, `v6-xfam-pilot2`
   the second on version 2; `v6-xfam-pilot3` repeats it on version 3 and is
   the one that sets the limits.

   ```bash
   runner/bin/campaign v6-xfam-pilot3 --qwen38=qwen3.8:27b-mlx@5642e97495e1 --gemma4=gemma4:31b-mlx@637cc0ff1570 --nemotron35=nemotron-3.5-lightning:30b-mlx@d1e17d7dabac --start
   ```

   When it has finished, the rule needs three fields per row (the last three
   columns show whether the harness had to convert the output, how many
   writes it refused, and whether the output file parses):

   ```bash
   jq -r '[.model_tier, .task_id, .wall_clock_subagent_s, (.iterations[0].harness.steps // "-"), (.iterations[0].harness.stop // .error_category // "-"), (.iterations[0].harness.structured_writes // "-"), (.iterations[0].harness.rejected_writes // "-"), (.iterations[0].harness.output_valid_json | tostring)] | @tsv' results/results-v6-xfam-pilot3.jsonl | sort
   ```

   Apply the rule to `experiment_config-v6-xfam-local.json`, record the
   pilot's numbers and the resulting limits in `docs/limitations.md`, commit,
   then run step 2 again (without `--start`) so `pause` / `resume` point at
   the campaign and not at the pilot. (Done on 2026-11-07 after the third
   pilot: 2 400 s per run, step limit 200.)

4. **Start**: `runner/bin/campaign v6-xfam-local --start`. Runs are serial
   and may take up to 40 minutes each (45 runs; the three pilots' 27 runs
   took 3–24 minutes each, about 1 h 50 min per pilot of nine);
   `runner/bin/pause` and
   `resume` work as usual. The only spend is the judge, on the Claude
   subscription: the 45 Claude baseline runs cost $0.4–1.3 of judge per run.

   **Watching the ceiling.** Every local row records why the loop stopped
   (`harness.stop`: `end_turn`, `deadline`, `max_steps`, `context_exhausted`)
   beside its wall-clock and step count. While the campaign runs, or after:

   ```bash
   jq -r '[.model_tier, .task_id, (.iterations[0].harness.stop // .error_category // "-")] | @tsv' results/results-v6-xfam-local.jsonl | sort | uniq -c
   jq -r '[.model_tier, .task_id, .wall_clock_subagent_s, (.iterations[0].harness.steps // "-"), (.iterations[0].harness.stop // "-"), (.iterations[0].harness.rejected_writes // "-"), (.iterations[0].harness.output_valid_json | tostring), (.iterations[0].harness.replies_cut_by_length // "-"), .outcome] | @tsv' results/results-v6-xfam-local.jsonl
   ```

   The three columns before the outcome say how many output writes the
   loop refused, whether the output file parses, and how many model replies
   the server cut for length. The export of a
   failed run, with its output file, is kept untracked in
   `worktrees/failed/<run id>` (`-2`, `-3` when the id already has one).

   The ceiling (`max_wall_clock_seconds_by_tier`) and the step limit are
   frozen for the campaign. If the first rows show they are wrong, pause,
   change the config, and write the change and the affected run ids into
   `docs/limitations.md` before resuming: rows on either side of the change
   were measured under different limits and are reported apart.

5. **After the run**: commit results + state, `php runner/bin/cli
   report-campaigns`, then the two analyses the pre-registration names.
   The complement tables make no model call. A baseline campaign whose
   manifest names re-judge files (`v5-effort` does: prompt v2) must be read
   through them with `--rejudge`, or its rows carry the first judge's
   verdicts, not the ones its report prints:

   ```bash
   for view in "" --mechanical; do
     runner/bin/complement --task=102-security-audit      --baseline=results/results-v5-effort.jsonl --rejudge=results/rejudge-v5-prompt2.jsonl --candidate=results/results-v6-xfam-local.jsonl $view
     runner/bin/complement --task=102-security-audit-hard --baseline=results/results-v5-hard.jsonl   --candidate=results/results-v6-xfam-local.jsonl $view
     runner/bin/complement --task=103-code-review         --baseline=results/results-v5-effort.jsonl --rejudge=results/rejudge-v5-prompt2.jsonl --candidate=results/results-v6-xfam-local.jsonl $view
   done
   ```

   The unions call the judge for every unmatched merged finding, so run each
   line with `--dry-run` first to see the call count. Per task, one control
   (Sonnet + Sonnet) and one line per candidate (shown for 102-hard; 102 and
   103 use `results/results-v5-effort.jsonl` and `sonnet55med`):

   ```bash
   export LLM_DISPATCH_CONFIG_PATH=experiment_config-v6-xfam-local.json
   ens() { runner/bin/ensemble-score --results=results/results-v5-hard.jsonl,results/results-v6-xfam-local.jsonl --task=102-security-audit-hard --max-combos=5 --seed=42 --out=results/ensemble-v6-xfam-local.jsonl "$@"; }
   ens --members=sonnet55,sonnet55
   for t in qwen38 gemma4 nemotron35; do ens --members=sonnet55,$t; done
   ```

### Kimi (not runnable yet)

`cli preflight-providers` fails a Kimi tier until all of this is true:

- the `kimi` binary is on `PATH` and logged in with the operator's own
  subscription, ideally under a dedicated `KIMI_CODE_HOME` so its sessions
  and settings stay apart from everyday use;
- one real `kimi -p "…" --output-format stream-json` transcript from a
  throwaway directory is committed as
  `runner/tests/fixtures/kimi/captured-<cli version>.jsonl` and
  `KimiStreamParserTest` passes on it (the current fixtures are hand-written
  from the documentation);
- a smoke run works inside the sandbox. The CLI may read only what the
  sandbox allows: its own home, the directory of its binary, and whatever
  `provider_settings.kimi.readable_paths` in the campaign config adds. If
  its runtime lives elsewhere under the home directory, add that path there.

Quota per run is not in the CLI's output: note `/usage` before and after the
campaign and record the difference in `docs/limitations.md`.

## Never

- Launch `run-all`, the probe, or any dispatch from an assistant session
  (`reviewer-smoke` is a dispatch).
- Open the 102 prompt, `tasks/ground-truth/102-*.json`, or the probe's
  framings in an assistant session.
- Run offensive-framing probes at all (out of scope since 2026-10-29).
- Edit `results/*.jsonl` by hand, or change a config/state file mid-campaign
  without a `docs/limitations.md` entry.
- Commit `worktrees/`.
