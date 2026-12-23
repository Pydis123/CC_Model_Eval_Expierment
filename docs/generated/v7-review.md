## Campaign `v7-review`

registered: 2026-12-23T00:45:53Z · judge_model: claude-opus-4-8 · effort: sonnet56=medium, opus56=medium · sources: `results/results-v7-review.jsonl` · generated: 2026-12-23T11:25:03Z

| task | tier | N scored | pass | pass iter 1 | recall mean (min–max) | prec. mech. | prec. adj. | $/run | judge $/run | wall s |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| 102-security-audit | sonnet56 | 5 | 5/5 | 5/5 | 0.82 (0.75–0.83) | 0.54 | 1.00 | $0.38 | $0.77 | 54 |
| 102-security-audit | opus56 | 5 | 5/5 | 5/5 | 0.83 (0.83–0.83) | 0.80 | 1.00 | $0.83 | $0.27 | 62 |
| 103-code-review | sonnet56 | 5 | 5/5 | 5/5 | 0.82 (0.75–0.88) | 0.53 | 0.94 | $0.32 | $0.59 | 51 |
| 103-code-review | opus56 | 5 | 5/5 | 5/5 | 0.88 (0.88–0.88) | 0.61 | 0.97 | $0.61 | $0.52 | 38 |
| 113-security-audit-external | sonnet56 | 5 | 5/5 | 5/5 | 0.88 (0.75–1.00) | 0.47 | 1.00 | $0.43 | $0.67 | 61 |
| 113-security-audit-external | opus56 | 5 | 5/5 | 5/5 | 0.88 (0.75–1.00) | 0.57 | 1.00 | $0.91 | $0.47 | 65 |

`pass` is the frozen pipeline gate (recall ≥ 0.5 and adjusted precision ≥ 0.6 on findings tasks); `$/run` is the subagent's list-price cost summed over its iterations, judge cost separate. Rerouted and errored runs are listed in `N scored` and excluded from every rate.

### Findings tasks: pass at stricter recall thresholds

| task | tier | recall ≥ 0.5 | recall ≥ 0.8 | recall ≥ 0.9 | recall judge-credited | recall hard mean (min) | recall by provenance | halluc. | real unseeded | dup. |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| 102-security-audit | sonnet56 | 5/5 | 4/5 | 0/5 | 0.92 | — | — | 0 | 34 | 2 |
| 102-security-audit | opus56 | 5/5 | 5/5 | 0/5 | 0.90 | — | — | 0 | 7 | 2 |
| 103-code-review | sonnet56 | 5/5 | 3/5 | 0/5 | 1.00 | — | — | 4 | 19 | 0 |
| 103-code-review | opus56 | 5/5 | 5/5 | 0/5 | 1.00 | — | — | 2 | 15 | 1 |
| 113-security-audit-external | sonnet56 | 5/5 | 4/5 | 1/5 | 1.00 | 1.00 (1.00) | oss-history 1.00 | 0 | 30 | 4 |
| 113-security-audit-external | opus56 | 5/5 | 4/5 | 1/5 | 1.00 | 1.00 (1.00) | oss-history 1.00 | 0 | 18 | 4 |

Judge prompt version(s) in these rows: 3. Hallucination, real-unseeded and duplicate counts are judge verdicts summed over the cell's runs. `recall hard` is recall over the defects tagged `difficulty: hard` in the ground truth; `recall by provenance` splits recall by who conceived the defect.

### Detection matrix (seeded defect id × tier, found / N scored)

`102-security-audit` — defects missed at least once:

| defect id | sonnet56 | opus56 |
| --- | --- | --- |
| idor-comment-delete | 4/5 | 5/5 |
| race-condition-ticket-claim | 0/5 | 0/5 |
| transaction-gap-status-comment | 0/5 | 0/5 |

`103-code-review` — defects missed at least once:

| defect id | sonnet56 | opus56 |
| --- | --- | --- |
| api-contract-break-comment-activity-log | 0/5 | 0/5 |
| constraint-break-ticket-watch | 3/5 | 5/5 |

`113-security-audit-external` — defects missed at least once:

| defect id | sonnet56 | opus56 |
| --- | --- | --- |
| attachment-strpos-false-traversal | 4/5 | 4/5 |
| follow-cancel-by-admin-wrong-check | 1/5 | 1/5 |

### Ensemble simulation: union of k runs of the cheapest tier vs one run of the dearest

| task | union | union recall mean (min–max) | union $/run | vs | recall | $/run |
| --- | --- | --- | --- | --- | --- | --- |
| 102-security-audit | 2 × sonnet56 | 0.83 (0.83–0.83) | $0.77 | 1 × opus56 | 0.83 | $0.83 |
| 102-security-audit | 3 × sonnet56 | 0.83 (0.83–0.83) | $1.15 | 1 × opus56 | 0.83 | $0.83 |
| 103-code-review | 2 × sonnet56 | 0.86 (0.75–0.88) | $0.64 | 1 × opus56 | 0.88 | $0.61 |
| 103-code-review | 3 × sonnet56 | 0.88 (0.88–0.88) | $0.97 | 1 × opus56 | 0.88 | $0.61 |
| 113-security-audit-external | 2 × sonnet56 | 0.93 (0.88–1.00) | $0.86 | 1 × opus56 | 0.88 | $0.91 |
| 113-security-audit-external | 3 × sonnet56 | 0.95 (0.88–1.00) | $1.28 | 1 × opus56 | 0.88 | $0.91 |

Union recall = seeded defects found by at least one of the k runs (all k-subsets of the cell's runs). Union precision is not simulated here; it needs the stored finding lists merged and re-judged (v5 P6).

