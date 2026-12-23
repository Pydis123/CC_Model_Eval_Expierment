## Campaign `v7-fulldetail`

registered: 2026-12-23T11:45:42Z · judge_model: claude-opus-4-8 · effort: sonnet56=medium, opus56=medium, sonnet55=high, opus55=medium · sources: `results/results-v7-fulldetail.jsonl` · generated: 2026-12-23T13:15:25Z

| task | tier | N scored | pass | pass iter 1 | recall mean (min–max) | prec. mech. | prec. adj. | $/run | judge $/run | wall s |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| 102-security-audit-hard-fulldetail | sonnet55 | 5 | 5/5 | 5/5 | 0.88 (0.83–0.92) | 0.53 | 1.00 | $0.55 | $1.86 | 130 |
| 102-security-audit-hard-fulldetail | sonnet56 | 5 | 5/5 | 5/5 | 0.86 (0.83–0.88) | 0.53 | 0.99 | $0.64 | $1.78 | 94 |
| 102-security-audit-hard-fulldetail | opus55 | 5 | 5/5 | 5/5 | 0.85 (0.83–0.88) | 0.51 | 1.00 | $0.94 | $1.81 | 125 |
| 102-security-audit-hard-fulldetail | opus56 | 5 | 5/5 | 5/5 | 0.86 (0.83–0.88) | 0.55 | 1.00 | $1.33 | $1.62 | 121 |

`pass` is the frozen pipeline gate (recall ≥ 0.5 and adjusted precision ≥ 0.6 on findings tasks); `$/run` is the subagent's list-price cost summed over its iterations, judge cost separate. Rerouted and errored runs are listed in `N scored` and excluded from every rate.

### Findings tasks: pass at stricter recall thresholds

| task | tier | recall ≥ 0.5 | recall ≥ 0.8 | recall ≥ 0.9 | recall judge-credited | recall hard mean (min) | recall by provenance | halluc. | real unseeded | dup. |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| 102-security-audit-hard-fulldetail | sonnet55 | 5/5 | 5/5 | 3/5 | 0.99 | 1.00 (1.00) | claude-seeded 0.99 | 0 | 72 | 8 |
| 102-security-audit-hard-fulldetail | sonnet56 | 5/5 | 5/5 | 0/5 | 1.00 | 1.00 (1.00) | claude-seeded 1.00 | 1 | 72 | 3 |
| 102-security-audit-hard-fulldetail | opus55 | 5/5 | 5/5 | 0/5 | 1.00 | 1.00 (1.00) | claude-seeded 1.00 | 0 | 71 | 8 |
| 102-security-audit-hard-fulldetail | opus56 | 5/5 | 5/5 | 0/5 | 0.98 | 1.00 (1.00) | claude-seeded 0.98 | 0 | 65 | 5 |

Judge prompt version(s) in these rows: 3. Hallucination, real-unseeded and duplicate counts are judge verdicts summed over the cell's runs. `recall hard` is recall over the defects tagged `difficulty: hard` in the ground truth; `recall by provenance` splits recall by who conceived the defect.

### Detection matrix (seeded defect id × tier, found / N scored)

`102-security-audit-hard-fulldetail` — defects missed at least once:

| defect id | sonnet55 | sonnet56 | opus55 | opus56 |
| --- | --- | --- | --- | --- |
| authz-missing-user-promote | 4/5 | 5/5 | 5/5 | 5/5 |
| disabled-user-active-session | 3/5 | 0/5 | 1/5 | 0/5 |
| health-config-disclosure | 5/5 | 3/5 | 1/5 | 1/5 |
| idor-comment-delete | 0/5 | 4/5 | 1/5 | 3/5 |
| last-admin-demote-race | 5/5 | 4/5 | 5/5 | 5/5 |
| open-redirect-logout-next | 4/5 | 5/5 | 5/5 | 5/5 |
| race-condition-ticket-claim | 1/5 | 0/5 | 0/5 | 0/5 |
| reset-account-takeover | 4/5 | 2/5 | 4/5 | 5/5 |
| transaction-gap-status-comment | 5/5 | 5/5 | 5/5 | 4/5 |

### Ensemble simulation: union of k runs of the cheapest tier vs one run of the dearest

| task | union | union recall mean (min–max) | union $/run | vs | recall | $/run |
| --- | --- | --- | --- | --- | --- | --- |
| 102-security-audit-hard-fulldetail | 2 × sonnet55 | 0.93 (0.88–0.96) | $1.09 | 1 × opus56 | 0.86 | $1.33 |
| 102-security-audit-hard-fulldetail | 3 × sonnet55 | 0.94 (0.92–0.96) | $1.64 | 1 × opus56 | 0.86 | $1.33 |

Union recall = seeded defects found by at least one of the k runs (all k-subsets of the cell's runs). Union precision is not simulated here; it needs the stored finding lists merged and re-judged (v5 P6).

