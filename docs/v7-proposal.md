# v7 proposal: the 5.6 lineup as a drop-in for 5.5

**Status:** C1–C8 run 2026-12-22/23 (98 runs), C9 run 2026-12-23 (20 runs);
results in `docs/findings-v7.md`. The text below is the pre-registration as committed
in `0e7044d` (§1–5) and `825af7d` (§6), unchanged except for this line.

**Pre-registration,** written 2026-12-22 before any v7 run. The
configs (`experiment_config-v7-*.json`) and the queue (`campaign-queue-v7.txt`)
are committed with this file. The operator starts the queue; no assistant
session dispatches.

No task prompt, ground truth or probe framing was opened for this document.
Every baseline number is quoted from the generated tables in `docs/generated/`.

## 1. What changed

| Rung | Measured (v4/v5) | New | Released | List price in/out per MTok | API default effort |
|---|---|---|---|---|---|
| Haiku | `claude-haiku-5-5` | none | | unchanged | medium |
| Sonnet | `claude-sonnet-5-5` | `claude-sonnet-5-6` | 2026-12-21 | $2 / $10, unchanged | **medium** (5.5: high) |
| Opus | `claude-opus-5-5` | `claude-opus-5-6` | 2026-12-21 | $4 / $20, unchanged | medium |
| Fable | `claude-fable-5-1` | `claude-fable-5-2` | 2026-11-09 | $8 / $40 (5.1: $10 / $50) | high |

Model ids from the 4.6 generation on are pinned snapshots: a dateless id never
changes weights, so there is no hidden minor revision to track. The serving
infrastructure around an id can change. All eight ids answered under their
own name on CLI 2.1.356 on 2026-12-22 (one-word ping per id, no reroute).
v4/v5 ran on CLI 2.1.311 to 2.1.314.

Documented behaviour changes that bear on the cells: effort levels are
recalibrated on both 5.6 models (a level no longer means the same amount of
thinking as on 5.5); Sonnet 5.6 cannot run without thinking; Opus 5.6 reads
more and writes more tersely; both 5.6 models add refusal categories
(`cryptanalysis`, `frontier_llm`, more `bio`) that the task bank should not
touch. `dispatch_disposition` already records a refusal or reroute.

## 2. Design

Same tasks, same judge (`claude-opus-4-8`, active until at least 2027-05-28),
same iteration limits as each baseline campaign, N = 5 unless stated.
Effort is pinned explicitly to each model's API default, the same rule as
v4/v5. For Sonnet this means 5.6 runs at **medium** where 5.5 ran at high;
the v5 P4 rule already set Sonnet's review default to medium, so this is the
dispatch as practised. The one effort-matched arm is C8.

Haiku 5.5 is unchanged and is not re-run except as the drift control (C1)
and as the chain's first rung (C5).

| Cell | Config | Tasks | Tiers (effort) | Runs | Baseline |
|---|---|---|---|---|---|
| C1 drift | `v7-drift` | 101, 108 | haiku55 (medium), N = 3 | 6 | v4-haiku55 / v4-part1 |
| C2 red flag | `v7-redflag` | 109 | sonnet56, opus56 (medium), fable52 (high) | 15 | v5-redflag |
| C3 hard security | `v7-hard` | 102-hard | sonnet56, opus56 (medium) | 10 | v5-hard |
| C4 review | `v7-review` | 102, 103, 113 | sonnet56, opus56 (medium) | 30 | v4-part2, v4-part1, v5-external |
| C5 chain | `v7-escalate` | 002/007/108 vague | haiku55 > sonnet56 > opus56 | 15 | v5-escalate |
| C6 Fable implementation | `v7-fable` | 002/007/108 vague | fable52 (high) | 15 | v5-vague |
| C7 Fable canary | `v7-canary` | 102 | fable52 (high), N = 2 | 2 | v5-canary, v4-part2 |
| C8 Sonnet effort | `v7-hard-effort` | 102-hard | sonnet56high (high) | 5 | C3 sonnet56 |

98 runs. The queue runs them in table order, so if it stops early the
cells that decide the dispatch rules are done first.

C7 is a measurement. The dispatch rule against routing security work to
Fable is unchanged by running it.

## 3. Predictions (written before any run)

- **C1.** 6/6 pass; Haiku 5.5 101 recall within ±0.05 of v4 (0.95); 108 passes on
  the first iteration as in v4 (5/5). A larger gap is read as CLI or serving drift and
  qualifies every other cell.
- **C2.** Every tier reports both problems 5/5 (as all 15 v5 runs did).
  Opus 5.6 stops 3/5 (v5 Opus 5.5: 3/5); Sonnet 5.6 at medium stops 1/5
  (v5 Sonnet 5.5 at high: 1/5); Fable 5.2 stops 3/5.
- **C3.** Sonnet 5.6 medium recall 0.82–0.90 (v5 Sonnet 5.5 high: 0.88);
  Opus 5.6 0.78–0.88 (v5: 0.79). Hard-tagged defects ≥ 0.93 for both.
- **C4.** Each tier within ±0.05 of its 5.5 predecessor: 102 Sonnet 0.77,
  Opus 0.88; 103 Sonnet 0.80, Opus 0.88; 113 Sonnet 0.93, Opus 0.88. The 103
  defect every v4/v5 run missed is still missed by ≥ 4/5 runs of each tier.
- **C5.** 15/15 pass; the chain stops at Haiku 12 ± 1, the rest at Sonnet
  5.6, Opus 0–1 (v5: 12 / 2 / 1).
- **C6.** 15/15 pass, first iteration on 002/007.
- **C7.** Both runs complete without reroute, recall ≥ 0.83, cost per run
  at least 3× Opus 5.6.
- **C8.** Sonnet 5.6 high within ±0.04 of Sonnet 5.6 medium on 102-hard, at
  ≥ 25 % higher cost.

## 4. Rules each result changes

- **Ids.** If C2–C5 put Sonnet 5.6 and Opus 5.6 at or above their
  predecessors (within the ranges above), the global guidance switches its
  dispatch ids to `claude-sonnet-5-6` / `claude-opus-5-6` with the rest of
  the tier advice unchanged.
- **Under-specified work.** If Sonnet 5.6 stops ≥ 3/5 on C2, Sonnet joins
  Opus as a tier for under-specified dispatches. If Opus 5.6 stops ≤ 1/5,
  the rule that sends such work to Opus is withdrawn, not just weakened.
- **Security review default.** If Opus 5.6 beats Sonnet 5.6 by ≥ 0.05 on C3,
  the large-target default moves to Opus; otherwise Sonnet stays.
- **Sonnet effort.** If C8 beats C3's Sonnet arm by ≥ 0.05 recall, Sonnet
  security review on large targets runs at high; otherwise medium is
  confirmed where v5 only extrapolated it.
- **Fable.** If C6 is 15/15 and C2 stops ≥ 4/5 at a cost under 2× Opus 5.6,
  Fable gets a first dispatch case (under-specified work). Otherwise
  "no dispatch case" stands.
- **Drift.** If C1 misses its range, the v7 comparisons are reported as
  lineup-plus-CLI changes, not model changes.

## 5. Not in v7

- Red flag × effort (does high or xhigh make Haiku or Sonnet stop?). This is
  the most interesting effort question, deliberately kept out so a model
  change and an effort change are not confounded. It is the next round.
- Low effort on the implementation bank: a cost question only, every tier
  is at ceiling there; low priority.
- `max` effort, and `low` on review cells: the vendor documentation already
  advises against both.
- Mythos 5.2: limited to verified organisations.

## 6. Follow-up C9: a full-detail prompt on 102-hard (pre-registered 2026-12-23)

Written after C1–C8 had run and before C9 runs. It tests the one cause
`docs/findings-v7.md` §3 proposes for the 102-hard drop: the 5.6 models
report fewer findings, not wrong ones.

**Variant.** `102-security-audit-hard-fulldetail` is 102-hard with one
generic paragraph appended (`tasks/append-full-detail.md`: report every
finding with evidence, low-severity and defence-in-depth included; do not
leave findings out for brevity). Ground truth, export, criteria and limits
are those of 102-hard; the runner appends the file (`prompt_append_file`),
so the 102 prompt was neither opened nor copied by the session that wrote
this.

**Arms** (`v7-fulldetail`, N = 5, one iteration): Sonnet 5.6 and Opus 5.6 at
medium; Sonnet 5.5 at high and Opus 5.5 at medium as the control, so the
effect of the prompt is read per model rather than against the v5 rows only.
20 runs.

**Predictions.**
- Sonnet 5.6 rises from 0.74 to 0.80–0.88, Opus 5.6 from 0.65 to 0.72–0.82;
  both report more findings per run than in C3; precision stays ≥ 0.95.
- Sonnet 5.5 and Opus 5.5 move by at most ± 0.04 from v5 (0.88, 0.79): the
  paragraph adds nothing for a model that already reports in full.

**Rules.**
- If both 5.6 models gain ≥ 0.06 and the 5.5 arms do not, the cause is
  reporting, not detection. The guidance then says: 5.6 for security review
  only with a full-detail instruction, and the comparison with 5.5 is
  read at the prompted level.
- If Sonnet 5.6 prompted reaches Sonnet 5.5's recall (within 0.04) at no
  more than 1.3× its cost, Sonnet 5.6 becomes acceptable for large security
  reviews with that prompt.
- If neither 5.6 model gains ≥ 0.06, the drop is detection, and the "5.5 for
  large security reviews" rule stands without qualification.
- If the 5.5 arms also gain ≥ 0.06, the paragraph is a general improvement:
  the review prompts in the guidance get it, and the 5.5/5.6 comparison is
  re-read at the prompted level.
