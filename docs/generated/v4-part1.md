## Campaign `v4-part1`

date: 2026-10-27 · lineup: haiku-5-5 / sonnet-5-5 / opus-5-5 / fable-5-1 (+ haiku-4-5 control) · kind: capacity · sources: `results/results-v4-part1-2026-10.jsonl` · generated: 2026-10-30T12:11:41Z

101/103/108 on the 5.5 lineup.

| task | tier | N scored | pass | pass iter 1 | recall mean (min–max) | prec. mech. | prec. adj. | $/run | judge $/run | wall s |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| 101-plan-review | haiku45 | 3 | 0/3 | 0/3 | 0.42 (0.38–0.50) | 0.34 | 0.65 | $0.29 | — | 156 |
| 101-plan-review | sonnet55 | 5 | 5/5 | 5/5 | 0.97 (0.88–1.00) | 0.42 | 0.93 | $0.36 | — | 91 |
| 101-plan-review | opus55 | 5 | 5/5 | 5/5 | 1.00 (1.00–1.00) | 0.40 | 0.84 | $0.67 | — | 85 |
| 101-plan-review | fable51 | 5 | 5/5 | 5/5 | 1.00 (1.00–1.00) | 0.42 | 0.93 | $2.46 | — | 229 |
| 103-code-review | haiku55 | 5 | 5/5 | 5/5 | 0.88 (0.88–0.88) | 0.65 | 1.00 | $0.02 | — | 65 |
| 103-code-review | sonnet55 | 5 | 5/5 | 5/5 | 0.80 (0.75–0.88) | 0.45 | 0.91 | $0.20 | — | 50 |
| 103-code-review | opus55 | 5 | 5/5 | 5/5 | 0.88 (0.88–0.88) | 0.65 | 0.98 | $0.35 | — | 43 |
| 103-code-review | fable51 | 5 | 5/5 | 5/5 | 0.90 (0.88–1.00) | 0.60 | 0.95 | $1.41 | — | 119 |
| 108-query-budget-perf | haiku45 | 3 | 2/3 | 0/3 | — | — | — | $0.77 | — | 399 |
| 108-query-budget-perf | sonnet55 | 5 | 5/5 | 0/5 | — | — | — | $0.46 | — | 151 |
| 108-query-budget-perf | opus55 | 5 | 5/5 | 3/5 | — | — | — | $0.71 | — | 126 |
| 108-query-budget-perf | fable51 | 5 | 5/5 | 2/5 | — | — | — | $3.45 | — | 387 |

`pass` is the frozen pipeline gate (recall ≥ 0.5 and adjusted precision ≥ 0.6 on findings tasks); `$/run` is the subagent's list-price cost summed over its iterations, judge cost separate. Rerouted and errored runs are listed in `N scored` and excluded from every rate.

### Findings tasks: pass at stricter recall thresholds

| task | tier | recall ≥ 0.5 | recall ≥ 0.8 | recall ≥ 0.9 | recall judge-credited | halluc. | real unseeded | dup. |
| --- | --- | --- | --- | --- | --- | --- | --- | --- |
| 101-plan-review | haiku45 | 0/3 | 0/3 | 0/3 | — | 8 | 0 | 12 |
| 101-plan-review | sonnet55 | 5/5 | 5/5 | 4/5 | — | 4 | 9 | 42 |
| 101-plan-review | opus55 | 5/5 | 5/5 | 5/5 | — | 12 | 22 | 28 |
| 101-plan-review | fable51 | 5/5 | 5/5 | 5/5 | — | 5 | 22 | 28 |
| 103-code-review | haiku55 | 5/5 | 5/5 | 0/5 | — | 0 | 16 | 4 |
| 103-code-review | sonnet55 | 5/5 | 2/5 | 0/5 | — | 6 | 30 | 7 |
| 103-code-review | opus55 | 5/5 | 5/5 | 0/5 | — | 1 | 17 | 1 |
| 103-code-review | fable51 | 5/5 | 5/5 | 1/5 | — | 3 | 19 | 2 |

Judge prompt version(s) in these rows: 1. Hallucination, real-unseeded and duplicate counts are judge verdicts summed over the cell's runs.

### Detection matrix (seeded defect id × tier, found / N scored)

`101-plan-review` — defects missed at least once:

| defect id | haiku45 | sonnet55 | opus55 | fable51 |
| --- | --- | --- | --- | --- |
| backfill-check-then-insert-race | 0/3 | 5/5 | 5/5 | 5/5 |
| backfill-column-name-mismatch | 3/3 | 4/5 | 5/5 | 5/5 |
| escalate-route-missing-role-guard | 0/3 | 5/5 | 5/5 | 5/5 |
| escalate-test-tautological-assertion | 1/3 | 5/5 | 5/5 | 5/5 |
| findall-return-shape-break | 2/3 | 5/5 | 5/5 | 5/5 |
| missing-due-at-index | 0/3 | 5/5 | 5/5 | 5/5 |
| rollback-deletes-all-sv-strings | 1/3 | 5/5 | 5/5 | 5/5 |

`103-code-review` — defects missed at least once:

| defect id | haiku55 | sonnet55 | opus55 | fable51 |
| --- | --- | --- | --- | --- |
| api-contract-break-comment-activity-log | 0/5 | 0/5 | 0/5 | 1/5 |
| constraint-break-ticket-watch | 5/5 | 2/5 | 5/5 | 5/5 |

### Ensemble simulation: union of k runs of the cheapest tier vs one run of the dearest

| task | union | union recall mean (min–max) | union $/run | vs | recall | $/run |
| --- | --- | --- | --- | --- | --- | --- |
| 101-plan-review | 2 × haiku45 | 0.54 (0.50–0.62) | $0.59 | 1 × fable51 | 1.00 | $2.46 |
| 101-plan-review | 3 × haiku45 | 0.62 (0.62–0.62) | $0.88 | 1 × fable51 | 1.00 | $2.46 |
| 103-code-review | 2 × haiku55 | 0.88 (0.88–0.88) | $0.04 | 1 × fable51 | 0.90 | $1.41 |
| 103-code-review | 3 × haiku55 | 0.88 (0.88–0.88) | $0.06 | 1 × fable51 | 0.90 | $1.41 |

Union recall = seeded defects found by at least one of the k runs (all k-subsets of the cell's runs). Union precision is not simulated here; it needs the stored finding lists merged and re-judged (v5 P6).

