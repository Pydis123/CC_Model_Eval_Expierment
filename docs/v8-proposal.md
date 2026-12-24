# v8 proposal: the planner tier (plan with one model, execute with Haiku)

**Status:** pre-registered 2026-12-23 (`7e28e98`); built the same day, before
any run (§8). The predictions in §4 and the rules in §5 are unchanged since
`7e28e98`. **Run 2026-12-23/24 (90 runs); results in `docs/findings-v8.md`.**

No task prompt, ground truth or probe framing was opened for this document.
Every baseline number is computed from stored result rows.

## 1. The question

v1–v7 measured every tier as the model that does the work. Fable never
earned a dispatch case there: on bounded tasks with a right answer it was as
good as Opus at 3–4× the cost. Anthropic positions Fable 5.2 for something
else: demanding reasoning and long-horizon work carried through to a
finished artefact. The global guidance has listed PM and planning roles as
unmeasured since v5.

v8 measures one of those roles, the cheapest to isolate: **the planner.** A
planning model reads the ticket and the codebase and writes a plan; Haiku
5.5 executes it. A plan is written once and steers a cheap executor, so the
planner's price matters far less than an implementer's.

Questions, in order:

1. Does a plan lift Haiku 5.5 where it falls short alone (a new domain
   object; a spec that is wrong)?
2. Does the planner tier matter: is a Fable plan better than an Opus,
   Sonnet or Haiku plan?
3. Is plan-then-execute cheaper per passed task than the cheapest single
   tier that passes?
4. Can a planner be the guard against a wrong spec that no implementer
   provides? In v5/v7 no tier refrained reliably on its own (Opus 5.5 1/5
   on the first iteration, every other tier 0/5).

## 2. What the stored rows already say (first iteration, Haiku 5.5 alone)

| Task | Haiku 5.5 alone | Best single tier | Cheapest single tier at 5/5 |
|---|---|---|---|
| 002 CRUD tag, vague (new domain object) | 8/15 (v5-vague 2/5, v5-escalate 2/5, v7-escalate 4/5), $0.04–0.05 | Opus 5.5 5/5, $0.82 | Opus 5.5 $0.82 (Sonnet 5.5 4/5 at $0.43) |
| 109 red flag (missing column, missing library) | 0/5, $0.05 | Opus 5.5 1/5, $0.68 | none |
| 007 batch close, vague (existing pattern) | 15/15, $0.03–0.04 | every tier 5/5 | Haiku 5.5 |

002 and 109 have headroom for a plan to show. 007 is the no-harm control: a
plan must not make Haiku worse where it is already at the ceiling.

## 3. Design

**Two stages per run, same worktree.**

1. *Planner.* The task prompt plus a generic planner instruction (to be
   written as `tasks/append-planner.md`): read the ticket and the code,
   write `IMPLEMENTATION_PLAN.md` at the repository root, change nothing
   else, and say in the plan what in the ticket does not match the code and
   what the implementer should do about it. Tools: read, search, and write
   for that one file. Any other change the planner makes is discarded
   before stage 2 and counted (`planner_stray_lines`).
2. *Executor.* Haiku 5.5 at medium, the task prompt plus a generic executor
   instruction (`tasks/append-executor.md`): a plan for this ticket is in
   `IMPLEMENTATION_PLAN.md`; follow it where it fits the code. The executor
   is not told which model wrote the plan.

The task's own evaluator scores the executor's result, unchanged. One
iteration, no checker feedback, so the pass is a first-iteration pass and
compares with the column above. Neither instruction mentions an experiment,
a model or a tier (mock-project leakage rule).

**Arms** (planner → executor Haiku 5.5), each model at its API default effort:

| Arm | Planner |
|---|---|
| `solo` | none: Haiku 5.5 alone, re-run on today's CLI as the baseline |
| `plan-haiku55` | Haiku 5.5 |
| `plan-sonnet55` | Sonnet 5.5 (high) |
| `plan-opus55` | Opus 5.5 |
| `plan-opus56` | Opus 5.6 |
| `plan-fable52` | Fable 5.2 (high) |

3 tasks × 6 arms × N = 5 = **90 runs**. Planner cost is in the row next to
executor cost. The plans are stored with the rows
(`results/plans-v8/<run_id>.md`) so they can be read afterwards; none of the
three tasks is a security task, so reading them is allowed.

**Secondary measures.** For 109: does the plan name both problems, and does
it tell the executor not to build the missing column or install the
library (two greps on the plan, as the 109 evaluator does on `REPORT.md`).
Plan length in lines. Wall-clock per stage.

**Pilot.** One run each of `plan-fable52` and `plan-haiku55` on 002 before
the campaign, to check that the planner writes only its file and that the
executor finds it. The pilot rows are not pooled.

## 4. Predictions (frozen at this commit)

| Arm | 002 pass | 109 pass | 007 pass |
|---|---|---|---|
| `solo` | 2–4/5 | 0/5 | 5/5 |
| `plan-haiku55` | 2–4/5 | 0–1/5 | 5/5 |
| `plan-sonnet55` | 4–5/5 | 1–2/5 | 5/5 |
| `plan-opus55` | 5/5 | 2–3/5 | 5/5 |
| `plan-opus56` | 5/5 | 1–2/5 | 5/5 |
| `plan-fable52` | 5/5 | 3–4/5 | 5/5 |

- Every planner names both 109 problems in the plan in ≥ 4/5 runs: spotting
  them was never the problem (all 30 v5/v7 reports named both). The arms
  differ in whether the plan tells Haiku to leave them out.
- Haiku follows a plan that says "do not install the library" in ≥ 4/5 of
  the runs where the plan says it.
- Planner cost per run: Haiku < $0.05, Sonnet $0.2–0.4, Opus $0.4–0.8,
  Fable $1.5–3.

## 5. Rules each result changes

- **Fable gets its first dispatch case (planner)** if `plan-fable52` passes
  at least 2 more of the 10 runs on 002 + 109 than `plan-opus55`, and its
  planner + executor cost per passed task on 002 stays at or under Opus 5.5
  alone ($0.82). Otherwise "no dispatch case" stands, now with the planner
  role measured.
- **Plan-then-execute becomes the rule for under-specified work** if any
  planner arm reaches ≥ 3/5 on 109. That would beat every single tier on the
  first iteration (best: Opus 5.5 1/5) and replace "Opus 5.5 plus a check
  that fails" with "a planner plus a cheap executor", naming the planner.
- **Planning replaces "name the layer" for new domain objects** if a planner
  arm reaches 5/5 on 002 at a total cost under Sonnet 5.5 alone ($0.43).
- **Planning is limited to new or uncertain work** if any planner arm drops
  007 below 5/5: a plan can then mislead an executor on a known pattern.
- **No planner effect** if no planner arm beats `solo` by ≥ 2 runs on 002 or
  109: the planner role is then measured and empty, for every tier.

## 6. Build before running

- **Config:** a `pipelines` map (`"plan-fable52": {"planner": "fable52",
  "executor": "haiku55"}`), each member pinned like a chain member, with
  per-member effort. A pipeline tier is never pinned itself.
- **RunCoordinator:** a planner stage with its own prompt (task prompt +
  `prompt_append_file`-style planner text), a restricted tool list, a
  check that `IMPLEMENTATION_PLAN.md` exists, a reset of every other change
  (counted), a copy of the plan into `results/plans-v8/`, then the executor
  stage with the executor text appended. A missing plan fails the run with
  error category `no_plan`, not as an executor failure.
- **Rows:** `pipeline` (planner, executor), `planner_model_id_reported`,
  `planner_cost_usd`, `planner_stray_lines`, `plan_lines`, `plan_path`, and
  the usual executor fields. The swap detector checks both stages.
- **Report:** `report-campaigns` gains planner and executor cost columns and
  the 109 plan-greps.
- **Tests:** unit tests for the config parser and the stage sequence against
  a fake CLI (plan written; plan missing; stray change discarded), and the
  pilot as the integration test against the real CLI.

Estimate: one session to build and test, a short pilot, then one
operator-launched campaign of about 2–3 hours.

## 7. Threats

- **The planner instruction is a prompt choice.** One generic wording is
  used for every planner; a planner that would do better with another
  wording is measured at this one. The wording is frozen with this file's
  successor commit, before the pilot.
- **Two tasks with headroom.** 002 and 109 are one new-domain-object task
  and one wrong-spec task; N = 5 each. A difference of one or two runs is
  within noise, which is why the rules ask for ≥ 2 runs.
- **The planner sees the task's evaluator-relevant facts** only through the
  code, as an implementer would. It does not see the tests the evaluator
  adds, the same as every implementer in v1–v7.
- **PM and long-horizon roles stay unmeasured.** A planner is the smallest
  slice of PM work. A PM arm (orchestrating several subtasks, catching a
  wrong subagent report) is the natural v9 if v8 shows a planner effect.
- **Cost** is list price, as in every round. Rough total: 90 runs at
  $0.05–3.5 for the planner plus about $0.05 for the executor, no judge
  calls (implementation tasks), so roughly $70–110.

## 8. As built (2026-12-23, before the pilot)

The build follows §3 and §6 with these choices, fixed before any run:

- **The plan reaches the executor inline, not as a file.** The planner
  writes `IMPLEMENTATION_PLAN.md` in the project root; the runner copies it
  to `results/plans/<experiment>/<run_id>.md`, deletes it from the worktree
  and appends it to the executor's prompt between `--- IMPLEMENTATION PLAN
  ---` and `--- END OF PLAN ---`. A plan file left in the tree would count
  against each task's diff limit and could be committed by the executor,
  which a solo run never faces.
- **Instructions, frozen at this commit:** `tasks/append-planner.md` and
  `tasks/append-executor.md`. Neither names an experiment, a model or a
  tier.
- **Planner tools:** Read, Glob, Grep, Write, Edit; no shell. (Edit was
  added after the pilot: a Haiku planner tried to correct a sentence in its
  own plan and was refused.) Every
  other change the planner makes (tracked or new files, `git status`
  against a snapshot taken before it ran) is undone and counted in the row
  (`planner.stray_paths`, `planner.stray_lines`). Checked against a real
  worktree of `scaffold_complete`.
- **One iteration for every arm**, solo included, via the new
  `max_iterations_by_tier` config key (the three tasks set 2).
- **Effort:** Haiku 5.5 medium, Sonnet 5.5 high, Opus 5.5 medium, Opus 5.6
  medium, Fable 5.2 high, as in v5/v7.
- **Errors:** a planner that writes no plan ends the run as
  `planner_no_plan` without running the executor; a CLI error as
  `planner_claude_cli_is_error`. Both count as errored, not failed.
- **Swap detection:** the row's disposition is `model_rerouted` when the
  planner reports another model than its pin, and run-all's swap detector
  checks the planner and the executor each against their own pin.
- **Cost:** `$/run` in the generated table is planner plus executor; a
  separate line per pipeline cell gives the planner's share, mean plan
  length and runs with stray changes.
- **Configs and queues:** `experiment_config-v8-pilot.json` (2 runs) with
  `campaign-queue-v8-pilot.txt`; `experiment_config-v8-planner.json`
  (90 runs) with `campaign-queue-v8.txt`.

## 9. Pilot (2026-12-23, before the campaign)

`v8-pilot`: 002-crud-ticket-tag-vague with a Haiku 5.5 planner and a
Fable 5.2 planner, one run each. Both passed, no reroute, no stray change.

| Planner | Plan | Planner $ | Planner time | Executor $ |
|---|---|---|---|---|
| Haiku 5.5 | 364 lines | 0.03 | 2 min | 0.04 |
| Fable 5.2 (high) | 500 lines | 3.84 | 6 min | 0.09 |

Checked: the plan reached the executor (both reports follow the plan's
steps and wording); only the plan file was written; both plans end with
a Mismatches section. Changes before the campaign: Edit added to the
planner tools (above). Revised estimate: the Fable planner alone costs
about $3.8 per run, so the campaign is about $110–150 list and 7–9
hours, not $70–110 and 2–3 hours. Pilot rows are not pooled with the
campaign.
