## Campaign `v5-hard`

registered: 2026-10-30T18:35:21Z · judge_model: claude-opus-4-8 · effort: haiku55=medium, sonnet55=high, opus55=medium · sources: `results/results-v5-hard.jsonl` · generated: 2026-10-31T10:16:57Z

| task | tier | N scored | pass | pass iter 1 | recall mean (min–max) | prec. mech. | prec. adj. | $/run | judge $/run | wall s |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| 102-security-audit-hard | haiku55 | 5 | 5/5 | 5/5 | 0.72 (0.58–0.83) | 0.61 | 0.99 | $0.13 | $1.01 | 186 |
| 102-security-audit-hard | sonnet55 | 5 | 5/5 | 5/5 | 0.88 (0.83–0.92) | 0.67 | 1.00 | $0.44 | $1.04 | 123 |
| 102-security-audit-hard | opus55 | 5 | 5/5 | 5/5 | 0.79 (0.75–0.83) | 0.62 | 0.99 | $0.70 | $1.00 | 81 |

`pass` is the frozen pipeline gate (recall ≥ 0.5 and adjusted precision ≥ 0.6 on findings tasks); `$/run` is the subagent's list-price cost summed over its iterations, judge cost separate. Rerouted and errored runs are listed in `N scored` and excluded from every rate.

### Findings tasks: pass at stricter recall thresholds

| task | tier | recall ≥ 0.5 | recall ≥ 0.8 | recall ≥ 0.9 | recall judge-credited | recall hard mean (min) | recall by provenance | halluc. | real unseeded | dup. |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| 102-security-audit-hard | haiku55 | 5/5 | 1/5 | 0/5 | 0.88 | 0.93 (0.75) | claude-seeded 0.88 | 2 | 32 | 2 |
| 102-security-audit-hard | sonnet55 | 5/5 | 5/5 | 2/5 | 0.95 | 1.00 (1.00) | claude-seeded 0.95 | 0 | 35 | 8 |
| 102-security-audit-hard | opus55 | 5/5 | 1/5 | 0/5 | 0.97 | 1.00 (1.00) | claude-seeded 0.97 | 2 | 31 | 3 |

Judge prompt version(s) in these rows: 3. Hallucination, real-unseeded and duplicate counts are judge verdicts summed over the cell's runs. `recall hard` is recall over the defects tagged `difficulty: hard` in the ground truth; `recall by provenance` splits recall by who conceived the defect.

### Detection matrix (seeded defect id × tier, found / N scored)

`102-security-audit-hard` — defects missed at least once:

| defect id | haiku55 | sonnet55 | opus55 |
| --- | --- | --- | --- |
| authz-missing-user-promote | 5/5 | 5/5 | 4/5 |
| disabled-user-active-session | 1/5 | 5/5 | 0/5 |
| health-config-disclosure | 2/5 | 5/5 | 1/5 |
| idor-comment-delete | 0/5 | 2/5 | 2/5 |
| last-admin-demote-race | 3/5 | 5/5 | 5/5 |
| open-redirect-logout-next | 0/5 | 0/5 | 5/5 |
| race-condition-ticket-claim | 1/5 | 0/5 | 0/5 |
| reset-account-takeover | 1/5 | 4/5 | 2/5 |
| reset-token-race | 4/5 | 5/5 | 5/5 |
| transaction-gap-status-comment | 2/5 | 5/5 | 1/5 |
| weak-reset-token | 2/5 | 5/5 | 5/5 |
| xss-js-context-ticket-subject | 5/5 | 4/5 | 5/5 |

### Ensemble simulation: union of k runs of the cheapest tier vs one run of the dearest

| task | union | union recall mean (min–max) | union $/run | vs | recall | $/run |
| --- | --- | --- | --- | --- | --- | --- |
| 102-security-audit-hard | 2 × haiku55 | 0.80 (0.71–0.88) | $0.26 | 1 × opus55 | 0.79 | $0.70 |
| 102-security-audit-hard | 3 × haiku55 | 0.85 (0.75–0.92) | $0.39 | 1 × opus55 | 0.79 | $0.70 |

Union recall = seeded defects found by at least one of the k runs (all k-subsets of the cell's runs). Union precision is not simulated here; it needs the stored finding lists merged and re-judged (v5 P6).

