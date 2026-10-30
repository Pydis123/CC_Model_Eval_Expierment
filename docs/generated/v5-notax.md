## Campaign `v5-notax`

registered: 2026-10-29T15:07:52Z · judge_model: claude-opus-4-8 · effort: haiku55=medium, sonnet55=high, opus55=medium · sources: `results/results-v5-notax.jsonl`, `results/rejudge-v5-prompt2.jsonl (re-judge)`, `results/rejudge-v5-prompt3.jsonl (re-judge)` · generated: 2026-10-30T12:11:14Z

P3 taxonomy ablation: 101 and 103 without the defect-class list. Judge-dependent metrics from the re-judges: 103 rows prompt v2, 101 rows prompt v3 (highest version per run wins).

| task | tier | N scored | pass | pass iter 1 | recall mean (min–max) | prec. mech. | prec. adj. | $/run | judge $/run | wall s |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| 101-plan-review-notax | haiku55 | 5 | 5/5 | 5/5 | 0.97 (0.88–1.00) | 0.31 | 0.88 | $0.07 | $0.50 | 151 |
| 101-plan-review-notax | sonnet55 | 5 | 5/5 | 5/5 | 1.00 (1.00–1.00) | 0.29 | 0.87 | $0.37 | $0.75 | 89 |
| 101-plan-review-notax | opus55 | 5 | 5/5 | 4/5 | 1.00 (1.00–1.00) | 0.29 | 0.81 | $0.73 | $0.75 | 102 |
| 103-code-review-notax | haiku55 | 5 | 5/5 | 5/5 | 0.90 (0.88–1.00) | 0.66 | 0.98 | $0.02 | $0.16 | 66 |
| 103-code-review-notax | sonnet55 | 5 | 5/5 | 5/5 | 1.00 (1.00–1.00) | 0.44 | 0.86 | $0.22 | $0.54 | 49 |
| 103-code-review-notax | opus55 | 5 | 5/5 | 5/5 | 1.00 (1.00–1.00) | 0.72 | 1.00 | $0.36 | $0.12 | 47 |

`pass` is the frozen pipeline gate (recall ≥ 0.5 and adjusted precision ≥ 0.6 on findings tasks); `$/run` is the subagent's list-price cost summed over its iterations, judge cost separate. Rerouted and errored runs are listed in `N scored` and excluded from every rate.

### Findings tasks: pass at stricter recall thresholds

| task | tier | recall ≥ 0.5 | recall ≥ 0.8 | recall ≥ 0.9 | recall judge-credited | halluc. | real unseeded | dup. |
| --- | --- | --- | --- | --- | --- | --- | --- | --- |
| 101-plan-review-notax | haiku55 | 5/5 | 5/5 | 4/5 | 0.97 | 8 | 18 | 60 |
| 101-plan-review-notax | sonnet55 | 5/5 | 5/5 | 5/5 | 1.00 | 10 | 27 | 60 |
| 101-plan-review-notax | opus55 | 5/5 | 5/5 | 5/5 | 1.00 | 15 | 22 | 61 |
| 103-code-review-notax | haiku55 | 5/5 | 5/5 | 1/5 | 0.90 | 1 | 9 | 10 |
| 103-code-review-notax | sonnet55 | 5/5 | 5/5 | 5/5 | 1.00 | 9 | 17 | 27 |
| 103-code-review-notax | opus55 | 5/5 | 5/5 | 5/5 | 1.00 | 0 | 8 | 8 |

Judge prompt version(s) in these rows: 2, 3. Hallucination, real-unseeded and duplicate counts are judge verdicts summed over the cell's runs.

### Detection matrix (seeded defect id × tier, found / N scored)

`101-plan-review-notax` — defects missed at least once:

| defect id | haiku55 | sonnet55 | opus55 |
| --- | --- | --- | --- |
| backfill-check-then-insert-race | 4/5 | 5/5 | 5/5 |

`103-code-review-notax` — defects missed at least once:

| defect id | haiku55 | sonnet55 | opus55 |
| --- | --- | --- | --- |
| n-plus-one-activity-feed | 1/5 | 5/5 | 5/5 |

### Ensemble simulation: union of k runs of the cheapest tier vs one run of the dearest

| task | union | union recall mean (min–max) | union $/run | vs | recall | $/run |
| --- | --- | --- | --- | --- | --- | --- |
| 101-plan-review-notax | 2 × haiku55 | 1.00 (1.00–1.00) | $0.13 | 1 × opus55 | 1.00 | $0.73 |
| 101-plan-review-notax | 3 × haiku55 | 1.00 (1.00–1.00) | $0.20 | 1 × opus55 | 1.00 | $0.73 |
| 103-code-review-notax | 2 × haiku55 | 0.93 (0.88–1.00) | $0.04 | 1 × opus55 | 1.00 | $0.36 |
| 103-code-review-notax | 3 × haiku55 | 0.95 (0.88–1.00) | $0.06 | 1 × opus55 | 1.00 | $0.36 |

Union recall = seeded defects found by at least one of the k runs (all k-subsets of the cell's runs). Union precision is not simulated here; it needs the stored finding lists merged and re-judged (v5 P6).

