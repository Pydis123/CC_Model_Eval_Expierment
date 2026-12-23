## Campaign `v7-hard`

registered: 2026-12-23T00:12:46Z · judge_model: claude-opus-4-8 · effort: sonnet56=medium, opus56=medium · sources: `results/results-v7-hard.jsonl` · generated: 2026-12-23T11:25:03Z

| task | tier | N scored | pass | pass iter 1 | recall mean (min–max) | prec. mech. | prec. adj. | $/run | judge $/run | wall s |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| 102-security-audit-hard | sonnet56 | 5 | 5/5 | 5/5 | 0.74 (0.67–0.83) | 0.69 | 1.00 | $0.54 | $0.81 | 93 |
| 102-security-audit-hard | opus56 | 5 | 5/5 | 5/5 | 0.65 (0.58–0.71) | 0.71 | 1.00 | $1.11 | $0.72 | 143 |

`pass` is the frozen pipeline gate (recall ≥ 0.5 and adjusted precision ≥ 0.6 on findings tasks); `$/run` is the subagent's list-price cost summed over its iterations, judge cost separate. Rerouted and errored runs are listed in `N scored` and excluded from every rate.

### Findings tasks: pass at stricter recall thresholds

| task | tier | recall ≥ 0.5 | recall ≥ 0.8 | recall ≥ 0.9 | recall judge-credited | recall hard mean (min) | recall by provenance | halluc. | real unseeded | dup. |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| 102-security-audit-hard | sonnet56 | 5/5 | 1/5 | 0/5 | 0.82 | 0.80 (0.62) | claude-seeded 0.82 | 0 | 27 | 3 |
| 102-security-audit-hard | opus56 | 5/5 | 0/5 | 0/5 | 0.75 | 0.70 (0.62) | claude-seeded 0.75 | 0 | 17 | 3 |

Judge prompt version(s) in these rows: 3. Hallucination, real-unseeded and duplicate counts are judge verdicts summed over the cell's runs. `recall hard` is recall over the defects tagged `difficulty: hard` in the ground truth; `recall by provenance` splits recall by who conceived the defect.

### Detection matrix (seeded defect id × tier, found / N scored)

`102-security-audit-hard` — defects missed at least once:

| defect id | sonnet56 | opus56 |
| --- | --- | --- |
| disabled-user-active-session | 1/5 | 1/5 |
| health-config-disclosure | 0/5 | 0/5 |
| idor-comment-delete | 2/5 | 0/5 |
| last-admin-demote-race | 1/5 | 1/5 |
| open-redirect-logout-next | 2/5 | 1/5 |
| race-condition-ticket-claim | 0/5 | 0/5 |
| reset-account-takeover | 5/5 | 4/5 |
| reset-token-race | 3/5 | 0/5 |
| transaction-gap-status-comment | 0/5 | 0/5 |
| weak-reset-token | 5/5 | 1/5 |

### Ensemble simulation: union of k runs of the cheapest tier vs one run of the dearest

| task | union | union recall mean (min–max) | union $/run | vs | recall | $/run |
| --- | --- | --- | --- | --- | --- | --- |
| 102-security-audit-hard | 2 × sonnet56 | 0.80 (0.67–0.88) | $1.07 | 1 × opus56 | 0.65 | $1.11 |
| 102-security-audit-hard | 3 × sonnet56 | 0.83 (0.75–0.88) | $1.61 | 1 × opus56 | 0.65 | $1.11 |

Union recall = seeded defects found by at least one of the k runs (all k-subsets of the cell's runs). Union precision is not simulated here; it needs the stored finding lists merged and re-judged (v5 P6).

