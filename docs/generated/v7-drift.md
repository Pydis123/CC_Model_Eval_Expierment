## Campaign `v7-drift`

registered: 2026-12-22T22:25:40Z · judge_model: claude-opus-4-8 · effort: haiku55=medium · sources: `results/results-v7-drift.jsonl` · generated: 2026-12-23T11:25:03Z

| task | tier | N scored | pass | pass iter 1 | recall mean (min–max) | prec. mech. | prec. adj. | $/run | judge $/run | wall s |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| 101-plan-review | haiku55 | 3 | 3/3 | 3/3 | 0.92 (0.88–1.00) | 0.29 | 0.87 | $0.11 | $1.72 | 181 |
| 108-query-budget-perf | haiku55 | 3 | 3/3 | 3/3 | — | — | — | $0.04 | — | 150 |

`pass` is the frozen pipeline gate (recall ≥ 0.5 and adjusted precision ≥ 0.6 on findings tasks); `$/run` is the subagent's list-price cost summed over its iterations, judge cost separate. Rerouted and errored runs are listed in `N scored` and excluded from every rate.

### Findings tasks: pass at stricter recall thresholds

| task | tier | recall ≥ 0.5 | recall ≥ 0.8 | recall ≥ 0.9 | recall judge-credited | halluc. | real unseeded | dup. |
| --- | --- | --- | --- | --- | --- | --- | --- | --- |
| 101-plan-review | haiku55 | 3/3 | 3/3 | 1/3 | 1.00 | 8 | 27 | 17 |

Judge prompt version(s) in these rows: 3. Hallucination, real-unseeded and duplicate counts are judge verdicts summed over the cell's runs.

### Detection matrix (seeded defect id × tier, found / N scored)

`101-plan-review` — defects missed at least once:

| defect id | haiku55 |
| --- | --- |
| backfill-column-name-mismatch | 1/3 |

### Ensemble simulation: union of k runs of the cheapest tier vs one run of the dearest

Not computable: needs at least two tiers with ≥ 3 scored findings runs on the same task.

