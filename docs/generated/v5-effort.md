## Campaign `v5-effort`

registered: 2026-10-29T15:07:51Z · judge_model: claude-opus-4-8 · effort: haiku55high=high, sonnet55med=medium, opus55high=high · sources: `results/results-v5-effort.jsonl`, `results/rejudge-v5-prompt2.jsonl (re-judge)` · generated: 2026-10-30T12:11:41Z

P4 matched-effort arm: 102 + 103 on the 5.5 lineup at pinned effort. Judge-dependent metrics from the prompt-v2 re-judge.

| task | tier | N scored | pass | pass iter 1 | recall mean (min–max) | prec. mech. | prec. adj. | $/run | judge $/run | wall s |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| 102-security-audit | haiku55high | 5 | 5/5 | 5/5 | 0.82 (0.67–0.92) | 0.43 | 0.96 | $0.20 | $1.02 | 318 |
| 102-security-audit | sonnet55med | 5 | 5/5 | 5/5 | 0.83 (0.75–0.92) | 0.38 | 0.98 | $0.22 | $1.33 | 51 |
| 102-security-audit | opus55high | 5 | 5/5 | 5/5 | 0.88 (0.75–1.00) | 0.48 | 0.99 | $0.78 | $0.94 | 99 |
| 103-code-review | haiku55high | 5 | 5/5 | 5/5 | 0.88 (0.88–0.88) | 0.59 | 0.91 | $0.03 | $0.41 | 116 |
| 103-code-review | sonnet55med | 5 | 5/5 | 5/5 | 0.75 (0.62–0.88) | 0.36 | 0.81 | $0.15 | $0.88 | 38 |
| 103-code-review | opus55high | 5 | 5/5 | 5/5 | 0.82 (0.75–0.88) | 0.52 | 0.97 | $0.42 | $0.48 | 59 |

`pass` is the frozen pipeline gate (recall ≥ 0.5 and adjusted precision ≥ 0.6 on findings tasks); `$/run` is the subagent's list-price cost summed over its iterations, judge cost separate. Rerouted and errored runs are listed in `N scored` and excluded from every rate.

### Findings tasks: pass at stricter recall thresholds

| task | tier | recall ≥ 0.5 | recall ≥ 0.8 | recall ≥ 0.9 | recall judge-credited | halluc. | real unseeded | dup. |
| --- | --- | --- | --- | --- | --- | --- | --- | --- |
| 102-security-audit | haiku55high | 5/5 | 3/5 | 2/5 | 0.97 | 4 | 45 | 6 |
| 102-security-audit | sonnet55med | 5/5 | 3/5 | 2/5 | 0.93 | 2 | 60 | 15 |
| 102-security-audit | opus55high | 5/5 | 4/5 | 3/5 | 0.98 | 1 | 42 | 9 |
| 103-code-review | haiku55high | 5/5 | 5/5 | 0/5 | 1.00 | 5 | 10 | 5 |
| 103-code-review | sonnet55med | 5/5 | 1/5 | 0/5 | 1.00 | 15 | 19 | 13 |
| 103-code-review | opus55high | 5/5 | 3/5 | 0/5 | 1.00 | 2 | 17 | 5 |

Judge prompt version(s) in these rows: 2. Hallucination, real-unseeded and duplicate counts are judge verdicts summed over the cell's runs.

### Detection matrix (seeded defect id × tier, found / N scored)

`102-security-audit` — defects missed at least once:

| defect id | haiku55high | sonnet55med | opus55high |
| --- | --- | --- | --- |
| authz-missing-user-promote | 4/5 | 5/5 | 5/5 |
| idor-comment-delete | 2/5 | 4/5 | 3/5 |
| race-condition-ticket-claim | 1/5 | 1/5 | 1/5 |
| secret-logging-db-connect | 5/5 | 1/5 | 5/5 |
| transaction-gap-status-comment | 2/5 | 4/5 | 4/5 |

`103-code-review` — defects missed at least once:

| defect id | haiku55high | sonnet55med | opus55high |
| --- | --- | --- | --- |
| api-contract-break-comment-activity-log | 0/5 | 0/5 | 0/5 |
| constraint-break-ticket-watch | 5/5 | 1/5 | 3/5 |
| race-condition-bulk-close-status | 5/5 | 4/5 | 5/5 |

### Ensemble simulation: union of k runs of the cheapest tier vs one run of the dearest

| task | union | union recall mean (min–max) | union $/run | vs | recall | $/run |
| --- | --- | --- | --- | --- | --- | --- |
| 102-security-audit | 2 × haiku55high | 0.90 (0.75–1.00) | $0.40 | 1 × opus55high | 0.88 | $0.78 |
| 102-security-audit | 3 × haiku55high | 0.95 (0.83–1.00) | $0.60 | 1 × opus55high | 0.88 | $0.78 |
| 103-code-review | 2 × haiku55high | 0.88 (0.88–0.88) | $0.06 | 1 × opus55high | 0.82 | $0.42 |
| 103-code-review | 3 × haiku55high | 0.88 (0.88–0.88) | $0.10 | 1 × opus55high | 0.82 | $0.42 |

Union recall = seeded defects found by at least one of the k runs (all k-subsets of the cell's runs). Union precision is not simulated here; it needs the stored finding lists merged and re-judged (v5 P6).

