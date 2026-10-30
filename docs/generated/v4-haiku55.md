## Campaign `v4-haiku55`

date: 2026-10-27 · lineup: haiku-5-5 (medium + high) · kind: capacity · sources: `results/results-v4-haiku55-2026-10.jsonl` · generated: 2026-10-30T12:11:41Z

First v4 slice: Haiku 5.5 on 101/108 with pinned effort.

| task | tier | N scored | pass | pass iter 1 | recall mean (min–max) | prec. mech. | prec. adj. | $/run | judge $/run | wall s |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| 101-plan-review | haiku55 | 5 | 5/5 | 5/5 | 0.95 (0.88–1.00) | 0.34 | 0.91 | $0.07 | — | 162 |
| 101-plan-review | haiku55high | 5 | 5/5 | 5/5 | 0.93 (0.88–1.00) | 0.32 | 0.88 | $0.15 | — | 236 |
| 108-query-budget-perf | haiku55 | 5 | 5/5 | 5/5 | — | — | — | $0.04 | — | 179 |
| 108-query-budget-perf | haiku55high | 5 | 5/5 | 5/5 | — | — | — | $0.05 | — | 212 |

`pass` is the frozen pipeline gate (recall ≥ 0.5 and adjusted precision ≥ 0.6 on findings tasks); `$/run` is the subagent's list-price cost summed over its iterations, judge cost separate. Rerouted and errored runs are listed in `N scored` and excluded from every rate.

### Findings tasks: pass at stricter recall thresholds

| task | tier | recall ≥ 0.5 | recall ≥ 0.8 | recall ≥ 0.9 | recall judge-credited | halluc. | real unseeded | dup. |
| --- | --- | --- | --- | --- | --- | --- | --- | --- |
| 101-plan-review | haiku55 | 5/5 | 5/5 | 3/5 | — | 6 | 23 | 47 |
| 101-plan-review | haiku55high | 5/5 | 5/5 | 2/5 | — | 9 | 25 | 46 |

Judge prompt version(s) in these rows: 1. Hallucination, real-unseeded and duplicate counts are judge verdicts summed over the cell's runs.

### Detection matrix (seeded defect id × tier, found / N scored)

`101-plan-review` — defects missed at least once:

| defect id | haiku55 | haiku55high |
| --- | --- | --- |
| backfill-check-then-insert-race | 5/5 | 4/5 |
| backfill-column-name-mismatch | 3/5 | 3/5 |

### Ensemble simulation: union of k runs of the cheapest tier vs one run of the dearest

| task | union | union recall mean (min–max) | union $/run | vs | recall | $/run |
| --- | --- | --- | --- | --- | --- | --- |
| 101-plan-review | 2 × haiku55 | 0.99 (0.88–1.00) | $0.14 | 1 × haiku55high | 0.93 | $0.15 |
| 101-plan-review | 3 × haiku55 | 1.00 (1.00–1.00) | $0.21 | 1 × haiku55high | 0.93 | $0.15 |

Union recall = seeded defects found by at least one of the k runs (all k-subsets of the cell's runs). Union precision is not simulated here; it needs the stored finding lists merged and re-judged (v5 P6).

