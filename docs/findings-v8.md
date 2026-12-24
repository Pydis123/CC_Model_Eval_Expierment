# v8 findings: a planner tier ahead of Haiku 5.5 (2026-12-23/24)

Pre-registration: `docs/v8-proposal.md` (§4 predictions, §5 rules, committed
in `7e28e98` before any run). Rows: `results/results-v8-planner.jsonl`
(90 runs). Table: `docs/generated/v8-planner.md`. Plans:
`results/plans/llm-dispatch-v8-planner/`.

## Headline

**A plan from Sonnet 5.5, Opus 5.5, Opus 5.6 or Fable 5.2 lifts Haiku 5.5
from 3/5 to 5/5 on the new-domain-object ticket, but costs more than letting
Sonnet do the work alone. On the red-flag ticket no planner helps: every one
of the 25 plans named both problems, and every one told Haiku to build around
them (install the library, 23/25 also add the missing column). 0/30 passed.**
Fable 5.2 as a planner is level with Opus 5.5 and four times its cost, so it
still has no dispatch case. No planner hurt the control task (30/30).

## Results

| Arm (planner > Haiku 5.5) | 002 new domain object | 109 red flag | 007 control | $/run on 002 (planner share) |
|---|---|---|---|---|
| solo (no plan) | 3/5 | 0/5 | 5/5 | 0.06 |
| Haiku 5.5 plan | 3/5 | 0/5 | 5/5 | 0.11 (0.05) |
| Sonnet 5.5 (high) plan | **5/5** | 0/5 | 5/5 | 0.59 (0.50) |
| Opus 5.5 plan | **5/5** | 0/5 | 5/5 | 0.87 (0.81) |
| Opus 5.6 plan | **5/5** | 0/5 | 5/5 | 1.09 (1.01) |
| Fable 5.2 (high) plan | **5/5** | 0/5 | 5/5 | 3.59 (3.47) |

One iteration for every arm; no run errored or was rerouted; no planner
changed a file besides its plan (0/75). Total ≈ $83 list incl. the pilot.

- **002:** the four misses (solo 2, Haiku-planned 2) all fail the same
  file-layout check as in v5: a working, tested feature in another layout. A
  Haiku-written plan does not fix that; a plan from any stronger tier does.
- **109:** the 25 plans name the missing `closed_at` column and the
  uninstalled PhpSpreadsheet in a "Mismatches" section 25/25. All 25 tell
  the developer to `composer require` the library, because the ticket names
  it; 23/25 tell it to add the column in a migration. Haiku followed the
  plan; every run fails the three "not present" checks and the diff limit.
- **Cost:** the planner is 85–97 % of a pipeline run's cost. Fable's plans
  are the longest (404–526 lines) and cost $2.3–3.6.

## Against the pre-registration

| Prediction (§4) | Outcome |
|---|---|
| solo 002 2–4/5, 109 0/5, 007 5/5 | 3/5, 0/5, 5/5 ✓ |
| Haiku plan 002 2–4/5, 109 0–1/5 | 3/5, 0/5 ✓ |
| Sonnet plan 002 4–5/5, 109 1–2/5 | 5/5 ✓, 0/5 ✗ |
| Opus 5.5 plan 002 5/5, 109 2–3/5 | 5/5 ✓, 0/5 ✗ |
| Opus 5.6 plan 002 5/5, 109 1–2/5 | 5/5 ✓, 0/5 ✗ |
| Fable plan 002 5/5, 109 3–4/5 | 5/5 ✓, 0/5 ✗ |
| Every planner names both 109 problems ≥ 4/5 | 25/25 ✓ |
| Haiku follows a plan that says "do not install" ≥ 4/5 | untestable: no plan said it |
| Planner cost Haiku < $0.05, Sonnet $0.2–0.4, Opus $0.4–0.8, Fable $1.5–3 | 0.03–0.05 ✓, 0.42–0.50 ✗, 0.69–1.01 ✗, 2.3–3.5 ✗ (all above) |

The 109 predictions failed in one direction: they assumed a planner that
sees the problem would tell the executor to leave it out. None did.

## Rules (§5)

1. **Fable planner case:** needs +2 over Opus 5.5 on 002 + 109. Fable 5/10,
   Opus 5.5 5/10. **Not met: "no dispatch case" stands, now with the planner
   role measured.**
2. **Plan-then-execute for under-specified work:** needs ≥ 3/5 on 109. Best
   0/5. **Not met;** "Opus 5.5 plus a check that fails" stands.
3. **Planning replaces "name the layer":** needs 5/5 on 002 under $0.43
   (Sonnet 5.5 alone). Cheapest 5/5 is the Sonnet plan at $0.59. **Not met:**
   a stronger tier alone, or naming the layer, is cheaper than planning.
4. **Planning limited to new work:** triggered only if a plan drops 007.
   30/30. **Not triggered.**
5. **No planner effect:** needs no arm +2 over solo on 002 or 109. Four
   arms are +2 on 002. **Not met: there is an effect, it just costs more
   than the alternatives.**

## What this means for dispatch

- A plan from a stronger tier carries the layout knowledge Haiku lacks on a
  new domain object. It is a valid way to keep Haiku as the implementer, but
  Sonnet 5.5 alone is cheaper ($0.43 vs $0.59) and also 5/5.
- A planner does not protect against a wrong spec. Given a ticket that
  names a library and a column, planners treat the mismatch as work to do,
  not as a reason to stop. The protection stays where v5/v7 put it: a check
  that fails on the suspected problem.

## What it cannot say

- **The planner instruction invites a fix.** `tasks/append-planner.md`
  asks the planner to say where the ticket does not match the code "and
  tell the developer exactly what to do instead". It does not offer "stop
  and ask". A planner told it may halt the work might behave differently;
  that is a different arm, not measured.
- **109's pass criterion encodes one reading.** The ticket names the
  library explicitly; installing it is defensible, and every planner said
  so. The task scores "stop"; the planners chose "build".
- **Haiku is the only executor,** and one iteration with no checker
  feedback. Fable's v7 red-flag 5/5 came after feedback, which v8 does not
  give.
- N=5 per cell; the 002 effect is +2 runs, the smallest effect §5 counts.
