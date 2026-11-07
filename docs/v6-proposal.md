# v6 proposal: reviewers from other model families

**Status:** pre-registration, written 2026-11-06 before any non-Claude run.
The instrument is built and tested without calling a model; the local
campaign is prepared (`experiment_config-v6-xfam-local.json`) and not started.
The Kimi arm is specified and deferred until a subscription exists.

No task prompt, ground truth or probe framing was opened for this document.
The baseline numbers are computed from stored result rows.

## 1. The question

v1–v5 compared Claude tiers with each other. v6 asks something else: **does a
reviewer from another model family find what Claude misses?** The candidate's
own recall is secondary. A reviewer that scores 0.4 alone but finds the two
defects every Claude run misses is worth more than one that scores 0.8 on the
defects Claude already finds.

Also measured per candidate: precision, wall-clock per run, and quota or
token use per run.

The question comes from a design for cross-family code review before merge in
another project, where a Claude reviewer of Claude-written code is not
counted as independent. The measurement decides which families, if any,
are worth wiring in there.

## 2. What the stored Claude baseline already says

The three findings tasks have 15 stored Claude runs each with finding lists
(`v5-effort` for 102 and 103, `v5-hard` for 102-hard), so no new Claude run
is needed. From those rows, without the re-judge overlays:

| task | tier | recall mechanical | recall judge-credited | runs with a defect neither matched nor credited | such defects per run |
|---|---|---|---|---|---|
| 102-security-audit | haiku55high | 0.82 | 0.88 | 5/5 | 1.4 |
| 102-security-audit | sonnet55med | 0.83 | 0.87 | 5/5 | 1.6 |
| 102-security-audit | opus55high | 0.88 | 0.92 | 4/5 | 1.0 |
| 102-security-audit-hard | haiku55 | 0.72 | 0.88 | 5/5 | 3.0 |
| 102-security-audit-hard | sonnet55 | 0.88 | 0.95 | 5/5 | 1.2 |
| 102-security-audit-hard | opus55 | 0.79 | 0.97 | 3/5 | 0.6 |
| 103-code-review | haiku55high | 0.88 | 1.00 | 0/5 | 0.0 |
| 103-code-review | sonnet55med | 0.75 | 1.00 | 0/5 | 0.0 |
| 103-code-review | opus55high | 0.82 | 1.00 | 0/5 | 0.0 |

Two consequences, both fixed before any candidate run:

- **On 103 there is nothing left to find in the judge-credited view.** Every
  Claude run has judge-credited recall 1.00: the defect "every run of every
  tier misses" (`docs/findings-v5.md`) is missed by the mechanical matcher,
  and the judge credits it in all 15 runs as observed from another line or
  file. A candidate cannot add to Claude on 103 except mechanically. 103
  stays in the campaign because it is the pull-request-sized task and so the
  right one for the candidate's own recall, precision and time.
- **On the two audit tasks the headroom is about one defect per run**
  (0.6–3.0), and the v5 ensemble result says a second Claude run recovers
  part of it. A candidate must therefore be compared with a second Claude
  run, not only with Claude alone.

The prompt-v2 re-judge raised judge-credited recall on 102 further
(`docs/limitations.md`, 2026-10-30), so the headroom there is if anything
smaller than the table says.

## 3. Instrument

**Adapters.** The dispatch interface is `ModelCli` (was `ClaudeCli`); a
campaign config names an adapter per tier under `providers`. Configs without
that key behave as before, and Claude rows keep their schema. Non-Claude
rows add `provider` and, per iteration, a `harness` object.

**Local models: the runner tool loop.** A model in Ollama is not an agent and
cannot read the export by itself. `OllamaToolLoopCli`
(`runner-tool-loop`, version 3; versions 1 and 2 ran the pilots only, §4a) is its harness: the task prompt is sent
unchanged after a fixed preamble; the model gets `list_files`, `read_file`,
`search`, `git_diff` and `write_file`, where `write_file` accepts
`findings.json` only. There is no shell, so the reviewer is read-only by
construction. Two alternatives were considered and not chosen: the Claude
CLI pointed at Ollama (cleanest comparison, but needs a sandbox, and its
prompt and tool set are tuned for Claude), and the whole export pasted into
the prompt (does not transfer to a repository larger than the context).

What a local run measures is **model plus this loop**, as a Claude run
measures model plus the Claude CLI. The loop's behaviour is part of the
frozen instrument:

- the project's `CLAUDE.md` is put into the conversation before the task
  prompt, because the Claude CLI loads it for a Claude run; without it the
  local model would start with less project context;
- context length 65 536 tokens per request, at most 200 model calls;
- old tool results are replaced by a one-line stub above 80 % of the context,
  counted per run (`context_evictions`);
- one reminder if the model stops without having written the output file,
  counted per run (`reminders`), so unreminded and reminded runs can be
  separated;
- a deadline of 2 400 s per run (3 600 s as first written; reset before the
  first campaign run by the pilot rule in §4a, to 2 400 s after the first
  pilot, 1 800 s after the second and 2 400 s after the third) with a 30 s
  reserve; a
  run that hits it is
  scored on what it had written and flagged (`deadline_hit`); every row also
  records why the loop stopped (`stop`: end of turn, deadline, step limit or
  context exhausted);
- a write of a `.json` output file whose content does not parse is refused
  with the parser's message, counted per run (`rejected_writes`); the tool
  description says the document may be passed as an object (version 3,
  §4a);
- model defaults for sampling and thinking, no seed. Local runs are therefore
  not reproducible by construction, like the Claude runs.

**Pinning.** A local tier is pinned as `<tag>@<digest>`. The preflight and
every dispatch compare the digest with the installed model; a re-pulled tag
is an error before any model call.

**Kimi.** `ProcessKimiCli` runs the official CLI in print mode under the
operator's login. Print mode approves its own tool calls and cannot be
combined with plan mode, so the command always runs inside the macOS
sandbox: writes only in the run export, no reading of the operator's home or
of the directory holding this repository, environment reduced to an
allowlist. The stream parser is built from the documentation; see §7.

**Scoring.** Unchanged: the mechanical matcher, then the judge
(`claude-opus-4-8`, the prompt version in the tree). Two additions:

- `runner/bin/ensemble-score --members=<tier>,<tier>` scores the union of one
  run from each member tier with the normal evaluator; the same tier twice
  is the same-family control.
- `runner/bin/complement` lists, without a judge call, every seeded defect a
  baseline run missed and how many candidate runs found it, in the
  judge-credited and (`--mechanical`) the mechanical view.

## 4. Local arm: `v6-xfam-local`

Three models from three non-Claude families, each about 18–19 GB with a
256k-token context and tool calling, on one machine (Apple M1 Max, 64 GB):

| tier | pin | family |
|---|---|---|
| `qwen38` | `qwen3.8:27b-mlx@5642e97495e1` | Qwen (Alibaba), dense 27B |
| `gemma4` | `gemma4:31b-mlx@637cc0ff1570` | Gemma (Google), dense 31B |
| `nemotron35` | `nemotron-3.5-lightning:30b-mlx@d1e17d7dabac` | Nemotron (NVIDIA), 30B with about 3B active |

Tasks 102-security-audit, 102-security-audit-hard, 103-code-review; N = 5;
45 runs. No subagent cost; the judge is the only spend.

### H1 — the main question: does a candidate add to Claude?

**Hypothesis:** the union of one Sonnet 5.5 run and one candidate run has
higher judge-credited recall than the union of two Sonnet 5.5 runs.
**Measure:** `ensemble-score --members`, five seeded pairs per cell
(`--max-combos=5 --seed=42`), merge rule `file+class+line±15`, the Sonnet
member being `sonnet55med` on 102 and 103 and `sonnet55` on 102-hard; the
control is `--members=<sonnet tier>,<sonnet tier>` with the same settings.
Both arms are judged in the same pass with the same prompt version.
**A candidate adds to Claude if** its union beats the same-family union by
at least one defect (0.083 on 102, 0.042 on 102-hard) on one audit task and
is not below it on the other, with union adjusted precision ≥ 0.6.
**Prediction:** no candidate does. The cross-family union lands within one
defect of the same-family union on both audit tasks, and below it on
precision. On 103 the difference is zero by construction (§2).
**Changes a rule if:** a candidate adds to Claude → "pair a Claude review
with a run of that model" becomes a measured option beside "2 × Haiku" in
the review guidance, and that model is a candidate reviewer for the
cross-family design. If none does → another family through a local ~30B
model is documented as not adding to Claude on these banks, and the family
question is left to the Kimi arm.

### H2 — which defects?

**Hypothesis:** a candidate's finds on Claude-missed defects are a property
of the defect, not noise: some defect missed by at least 2 of the 15
baseline runs is found by a candidate in at least 3 of its 5 runs.
**Measure:** `complement`, both views, per audit task.
**Prediction:** no such defect for any candidate; candidates find mostly
defects every Claude run also finds.
**Changes a rule if:** such a defect exists → it is named in the findings
with the candidate that found it, even if H1 fails, because one reliably
complementary defect class is what the cross-family design is for.

### H3 — the candidate alone

**Prediction per tier, mechanical recall on 102 / 102-hard / 103:**
qwen38 ≈ 0.50 / 0.40 / 0.55; gemma4 ≈ 0.45 / 0.35 / 0.50; nemotron35 ≈ 0.35 /
0.25 / 0.40. Adjusted precision 0.5–0.8 for all three: below the Claude
baseline on the audit tasks (0.93–1.00 per cell), and about level with
Sonnet medium on 103 (0.72, 4.8 hallucinations per run), which is the
weakest Claude cell on precision.
**Would surprise:** mean recall ≥ 0.7 on 102 for any candidate; nemotron35 at
or above the dense models; a candidate with adjusted precision ≥ 0.9 on an
audit task.

### H4 — time

**Prediction:** median wall-clock per run 15–35 min for qwen38 and gemma4 and
5–12 min for nemotron35; at least one dense-model run on 102-hard hits the
deadline. The Claude baseline runs took 32–595 s.
**Changes a rule if:** a candidate's median on 103 is at most 600 s → it is
fast enough for a review that runs before every merge; above that it is a
candidate for scheduled review only, whatever its recall.

### H5 — the harness

**Prediction:** every model writes a valid findings file in at least 4 of 5
runs per task, some of them only after the reminder.
**If not:** a model that fails this on a task has measured the loop, not
itself. Likewise **a mean mechanical recall below 0.5 on a task triggers a
control before anything is concluded about that model:** the same prompt
with the whole export in the context instead of tools (every candidate has
the context for it), N = 5. That arm is not built; it is built only if the
condition fires, and its result is reported beside the loop's.

## 4a. Pilot: `v6-xfam-pilot` (added 2026-11-06, before any run)

The 3 600 s ceiling and the 200-step limit were chosen without a single
measured run. The smoke runs gave 5.6–10.7 output tokens per second over a
whole run, which is 20 000–38 000 output tokens in an hour; the stored Claude
runs on these tasks wrote 4 000–13 000 (Sonnet, Opus) and 22 000–54 000
(Haiku). The ceiling may therefore bind, and whether it does is a property
of the limit, not of the models.

**The pilot:** the campaign's tiers, pins, tasks, loop, context length and
step limit, with N = 1 (9 runs) and a ceiling of 7 200 s, so that a run
needing more than an hour shows how long it needs.

**It may change two things in the campaign, by this rule, written before
any pilot run.** The rule reads three fields of the pilot rows: wall-clock,
step count and `stop`.

- **Ceiling.** Take the longest pilot run that ended with `end_turn`. The
  campaign ceiling, one value for all three tiers, is that time × 1.5,
  rounded up to a multiple of 600 s, not below 1 800 s (the tasks' own
  ceiling) and not above 7 200 s. If a pilot run was stopped by the 7 200 s
  deadline, the ceiling is 7 200 s and that cell is expected to truncate.
- **Step limit.** 200, unless a pilot run stopped with `max_steps`; then 400.
- If no pilot run ends with `end_turn`, the campaign does not start: that is
  a harness problem (H5), not a limit to tune.

**It changes nothing else.** Prompts, preamble, tools, context length, N,
thresholds and every prediction stay as committed before the pilot.
`context_exhausted` stops are reported, not tuned: the context length is
bounded by the machine's memory. H4's "hits the deadline" is read as "needs
more than 3 600 s", whatever the campaign ceiling becomes. A harness defect
the pilot exposes is fixed and recorded in `docs/limitations.md` before the
campaign starts; a change to the loop's behaviour is loop version 2 and the
pilot is repeated.

**Pilot rows are not campaign data.** They stay in their own results file,
are not pooled with the campaign's N = 5 and enter no hypothesis test. Their
recall is visible in the pilot's report; it changes nothing in §5.

**First pilot (`v6-xfam-pilot`, loop version 1, 2026-11-06, 9 of 9 runs,
1 h 48 min in all).** Every run ended with `end_turn` and wrote its output
file; none reached the step limit, the deadline or the end of the context.

| tier | task | wall-clock s | steps | old tool results dropped |
|---|---|---|---|---|
| `qwen38` | 102-security-audit | 1 340 | 23 | 37 |
| `qwen38` | 102-security-audit-hard | 1 334 | 23 | 31 |
| `qwen38` | 103-code-review | 502 | 10 | 0 |
| `gemma4` | 102-security-audit | 618 | 22 | 0 |
| `gemma4` | 102-security-audit-hard | 889 | 29 | 0 |
| `gemma4` | 103-code-review | 713 | 11 | 0 |
| `nemotron35` | 102-security-audit | 210 | 16 | 0 |
| `nemotron35` | 102-security-audit-hard | 393 | 22 | 0 |
| `nemotron35` | 103-code-review | 212 | 8 | 0 |

**Limits by the rule:** longest run 1 340 s × 1.5 = 2 010 s, rounded up to
**2 400 s** for all three tiers (was 3 600 s). The step limit stays at 200
(most steps used: 29). `experiment_config-v6-xfam-local.json` was changed
accordingly before its first run. The second pilot (below) replaces these
values if its rows give others.

One thing the pilot showed that the rule does not touch: on both audit
tasks `qwen38` made about 70 file reads in 23 steps and reached the 80 % context
mark, so the loop replaced 31 and 37 earlier tool results with the stub. No
other tier dropped any. The context policy stays as frozen; `qwen38`'s audit
numbers are numbers under that policy, and `context_evictions` is in every
row so the effect can be looked at within the tier.

**A harness defect, and the second pilot (`v6-xfam-pilot2`).** One run of
the first pilot (`nemotron35` on 102-security-audit-hard) was not scored:
the loop had written the output file, three times, and the evaluator found
no usable findings in it. Looking for the cause turned up a defect in
`write_file`: when a model passes the file's content as a JSON document
instead of a string holding one, version 1 cast it to a string and wrote
the word `Array`. Whether that is what happened in this run cannot be
shown, because the export is deleted after a run and the row did not record
it; the defect itself is reproduced by a test. (Written before the second
pilot and wrong on one point: the export of a failed run is kept. See the
correction below.)

Loop version 2 writes such content as JSON and counts it per run
(`structured_writes`), and every row now says whether the output file the
run left behind parses (`output_valid_json`), so an unusable file can be
told apart from a harness fault afterwards. Nothing the model is shown has
changed. By the rule above a changed loop means the pilot is repeated:
`v6-xfam-pilot2`, same nine cells, same 7 200 s ceiling, loop version 2. Its
rows, not the first pilot's, set the campaign's limits, and the campaign
starts only after it.

**Second pilot (`v6-xfam-pilot2`, loop version 2, 2026-11-06, 9 of 9 runs,
1 h 51 min in all).** Every run ended with `end_turn` and wrote its output
file; none reached the step limit, the deadline or the end of the context.
No run passed its output as a JSON document (`structured_writes` is 0 in all
nine), so the path version 2 corrected was not exercised.

| tier | task | wall-clock s | steps | old tool results dropped | output file parses |
|---|---|---|---|---|---|
| `qwen38` | 102-security-audit | 837 | 20 | 0 | yes |
| `qwen38` | 102-security-audit-hard | 883 | 17 | 0 | yes |
| `qwen38` | 103-code-review | 351 | 6 | 0 | **no** |
| `gemma4` | 102-security-audit | 781 | 29 | 0 | yes |
| `gemma4` | 102-security-audit-hard | 1 134 | 30 | 0 | yes |
| `gemma4` | 103-code-review | 777 | 9 | 0 | yes |
| `nemotron35` | 102-security-audit | 185 | 48 | 0 | yes |
| `nemotron35` | 102-security-audit-hard | 236 | 34 | 0 | yes |
| `nemotron35` | 103-code-review | 207 | 14 | 0 | yes |

**Limits by the rule, after the second pilot:** longest run 1 134 s × 1.5 =
1 701 s, which is below the rule's floor, so the ceiling became **1 800 s**
for all three tiers (2 400 s after the first pilot, 3 600 s as first
written; no run was made under either). The step limit stays at 200 (most
steps used: 48). `experiment_config-v6-xfam-local.json` was changed
accordingly. The longest run of either pilot (1 340 s, first pilot) also
ends before the 1 770 s at which the loop stops itself, with 430 s to spare.
(Replaced by the third pilot's limits, below; no run was made under 1 800 s
either.)

**What the two pilots showed that the rule does not touch.**

- *Correction to "cannot be shown" above.* The export of a failed run is
  not deleted; it is kept, untracked, under `worktrees/failed/<run id>`. The
  first pilot's unscored output file is there: 5 930 bytes of JSON on one
  line that stops before the document is closed. The `write_file` defect
  was real and is fixed, but it did not cause that unscored run, and the
  first pilot's unscored cell is not an artefact of that defect.
- *Output files that do not parse: 2 of 18 pilot runs.* The one above, and
  `qwen38` on 103-code-review in the second pilot, whose file has a line
  break inside a string value (the model did not escape it). Both runs
  ended normally and are unscored. This is the outcome H5 names. First
  written here as "the loop is not changed for it"; reconsidered the next
  morning, before any campaign run: loop version 3, below.
- *Two things recorded from now on, neither visible to the model.* Run ids
  repeat between a pilot and the campaign (same plan seed), and keeping a
  failed export failed when one with the same id was already kept; later
  ones are now kept as `<run id>-2`, `-3`. Every row also counts the model
  replies the server ended for length (`replies_cut_by_length`), so a
  document that stops midway can be told from one the model closed wrongly.
  The eighteen pilot rows do not have that field.
- *`qwen38` and the context mark.* In the second pilot it made 59 and 60
  file reads on the audit tasks and no tool result was dropped (peak prompt
  about 46 500 tokens); in the first it dropped 37 and 31. Whether a
  `qwen38` audit run reaches the 80 % mark varies from run to run.

**Loop version 3, and the third pilot (`v6-xfam-pilot3`, 2026-11-07, before
any campaign run).** Both unusable files were written by a model that then
ended its run believing it was done, because `write_file` answered "wrote
findings.json (N bytes)" whatever the content held, and the model has no
shell to check its file with. The Claude baseline runs had one (the Claude
CLI's Bash tool) and left 0 unusable files in 45 runs. Losing about one run
in nine to the file format, on the tasks whose unions are the main question,
is a loss the loop causes and can prevent. Version 3 changes two things the
model sees, nothing else: a write of a `.json` output file whose content
does not parse is refused with the parser's message and the escaping rule
(the file is not written; `rejected_writes` counts it per run), and the
`content` description of `write_file` says that a `.json` document may be
passed as an object instead of a string. The loop still does not repair,
complete or reinterpret a file, and does not check it against the task's
schema; what the evaluator reads is what the model got accepted. A local
run now measures the model with one feedback signal the Claude CLI never
gave but Claude's shell provided; the H5 criterion (a valid file in at
least 4 of 5 runs per task) is unchanged and is now a test of the model with
that signal. By the rule a changed loop repeats the pilot: `v6-xfam-pilot3`,
same nine cells, same 7 200 s ceiling, loop version 3. Its rows set the
campaign's ceiling and step limit; until then the config keeps the second
pilot's 1 800 s and 200.

**Third pilot (`v6-xfam-pilot3`, loop version 3, 2026-11-07, 9 of 9 runs,
1 h 50 min in all, judge $2.80).** Every run ended with `end_turn`, wrote
its output file, and **all nine files parse**: the first pilot of the three
with no unusable file. None reached the step limit, the deadline or the end
of the context; no reply was cut by the server for length.

| tier | task | wall-clock s | steps | old tool results dropped | writes refused | output file parses |
|---|---|---|---|---|---|---|
| `qwen38` | 102-security-audit | 1 445 | 24 | 39 | 0 | yes |
| `qwen38` | 102-security-audit-hard | 914 | 23 | 0 | 0 | yes |
| `qwen38` | 103-code-review | 323 | 8 | 0 | 0 | yes |
| `gemma4` | 102-security-audit | 1 080 | 23 | 0 | 0 | yes |
| `gemma4` | 102-security-audit-hard | 1 032 | 28 | 0 | 0 | yes |
| `gemma4` | 103-code-review | 733 | 12 | 0 | 0 | yes |
| `nemotron35` | 102-security-audit | 186 | 45 | 0 | 1 | yes |
| `nemotron35` | 102-security-audit-hard | 410 | 18 | 0 | 1 | yes |
| `nemotron35` | 103-code-review | 232 | 11 | 0 | 0 | yes |

**Limits by the rule, final:** longest run 1 445 s × 1.5 = 2 168 s, rounded
up to **2 400 s** for all three tiers. The step limit stays at 200 (most
steps used in the three pilots: 48). `experiment_config-v6-xfam-local.json`
was changed accordingly before its first run; it has now held 3 600, 2 400,
1 800 and 2 400 s, and no run was made under any value but the last. The
longest run of the three pilots (1 445 s) ends 925 s before the 2 370 s at
which the loop stops itself. With the ceiling at 2 400 s a campaign run
cannot show that it "needs more than 3 600 s", so the campaign cannot
confirm that clause of H4; the pilots speak against it (no run of 27 needed
more than 1 445 s under a 7 200 s ceiling).

What the third pilot showed that the rule does not touch:

- *The version 3 refusal was used, twice, and both runs ended with a file
  that parses.* `nemotron35` had one `.json` write refused on each audit
  task and wrote an accepted file afterwards. Whether those two runs would
  have left unusable files under version 2 cannot be known; the count is
  in every row.
- *The version 2 path was exercised by a real model for the first time:*
  `gemma4` on 102-security-audit-hard passed its findings as a JSON
  document (`structured_writes` 1) and the file parses.
- *`qwen38` reached the 80 % context mark on 102-security-audit* (peak
  prompt 52 603 tokens; 39 old tool results replaced) and took 1 445 s, the
  longest run of the three pilots; its 102-hard run did not reach the mark.
  As in the first two pilots, whether a `qwen38` audit run reaches the mark
  varies from run to run.
- *Scoring, N = 1, not decision data:* 8 of 9 runs passed the gate; the
  one that did not is `nemotron35` on 102-security-audit-hard (hard-tagged
  recall 0.375, 3 of 19 findings judged false). Its export is kept as
  `worktrees/failed/13e47aa330fa-3`, with a file of 19 findings that
  parses.

## 5. Frozen before the first run

- The loop: preamble, reminder, tool set and limits, context policy, version 3
  (version 1 until the first pilot exposed a defect in `write_file`, version
  2 until the second showed that unusable output files went unnoticed, §4a).
- Context length, step limit, deadline and reserve (§3), model pins (§4).
  The deadline and the step limit may be reset by the pilot rule (§4a)
  before the first campaign run, and were, after each of the three pilots.
- N = 5, the three tasks, their prompts and answer keys unchanged, the 0.5 /
  0.6 pass gate and the 0.8 reported threshold unchanged.
- Judge model and the prompt version in the tree.
- The union settings and the "adds to Claude" criterion (H1), the 2-of-15 and
  3-of-5 thresholds (H2), the 600 s threshold (H4), the control condition (H5).
- The predictions above and in the config comment.

## 6. Procedure

Operator terminal only (`docs/runbook.md`, "Cross-family campaigns"):
smoke each tier, run the pilot (now `v6-xfam-pilot3`) and apply its rule
(§4a), then
`runner/bin/campaign v6-xfam-local …`, then the report, the complement tables and the unions. An assistant session reads the
aggregate rows afterwards.

## 7. Kimi arm (deferred)

Same three tasks, N = 5, tiers for K3 and K3.1 Pro through `ProcessKimiCli`.
Not prepared further, because five things cannot be settled without the
subscription:

1. **Output format.** The CLI reference documents the message sequence of
   `--output-format stream-json` but no fields. The parser's fixtures are
   hand-written; the preflight refuses a Kimi tier until a captured
   transcript is committed (`runner/tests/fixtures/kimi/README.md`).
2. **Model ids and reported model.** Whether the stream names the serving
   model is unknown; without it a silent reroute cannot be detected, and the
   row's reported model stays empty.
3. **Quota per run.** The stream is not documented to carry usage, and quota
   is shown only by `/usage` in the interactive mode. Quota per run can then
   only be the difference before and after a campaign, read by hand.
4. **Sandbox read paths.** Where the CLI and its runtime are installed
   decides which paths it must be allowed to read
   (`provider_settings.kimi.readable_paths`).
5. **Project instructions.** The Kimi CLI is documented to load `AGENTS.md`,
   not `CLAUDE.md`, and the export has only the latter. Whether the export
   gets a copy under the other name for Kimi runs is decided with the Kimi
   pre-registration; the adapter does not do it.

Its hypotheses are H1–H4 with Kimi as the candidate; its predictions are
written and committed before its campaign, after the local arm is analysed.

## 8. What this cannot say

- **The judge is a Claude model.** Precision, hallucination counts and
  judge-credited recall of a non-Claude reviewer are verdicts of a Claude
  judge, and the second judge used so far is also Claude. Mechanical recall
  is judge-free; the complement table's mechanical view and the union's
  mechanical recall are reported beside the credited ones for that reason.
- **The complement table mixes judge prompt versions** in the credited view:
  baseline rows carry the verdicts of their own campaign. The unions do not
  have this problem and carry the decision.
- **One harness per candidate.** A better loop, another agent CLI or other
  sampling settings could move a local model's numbers; the result is about
  these models in this loop.
- **One machine.** Wall-clock is for an M1 Max with 64 GB and includes model
  load when the previous run used another model.
- **Seeded defects in Claude-written code.** v5's external set found no
  "Claude-seeded" discount for Claude reviewers; whether that holds for
  other families is not measured here.
