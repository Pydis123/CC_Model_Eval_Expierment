## Campaign `v6-xfam-pilot2`

registered: 2026-11-06T16:53:06Z · judge_model: claude-opus-4-8 · sources: `results/results-v6-xfam-pilot2.jsonl` · generated: 2026-11-06T19:04:28Z

| task | tier | N scored | pass | pass iter 1 | recall mean (min–max) | prec. mech. | prec. adj. | $/run | judge $/run | wall s |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| 102-security-audit | gemma4 | 1 | 1/1 | 1/1 | 0.58 (0.58–0.58) | 0.78 | 1.00 | $0.00 | $0.17 | 781 |
| 102-security-audit | nemotron35 | 1 | 1/1 | 1/1 | 0.50 (0.50–0.50) | 0.40 | 0.86 | $0.00 | $0.95 | 185 |
| 102-security-audit | qwen38 | 1 | 1/1 | 1/1 | 0.75 (0.75–0.75) | 0.75 | 1.00 | $0.00 | $0.28 | 837 |
| 102-security-audit-hard | gemma4 | 1 | 0/1 | 0/1 | 0.38 (0.38–0.38) | 0.56 | 1.00 | $0.00 | $0.61 | 1134 |
| 102-security-audit-hard | nemotron35 | 1 | 0/1 | 0/1 | 0.21 (0.21–0.21) | 0.71 | 1.00 | $0.00 | $0.22 | 236 |
| 102-security-audit-hard | qwen38 | 1 | 0/1 | 0/1 | 0.42 (0.42–0.42) | 0.53 | 1.00 | $0.00 | $0.70 | 883 |
| 103-code-review | gemma4 | 1 | 1/1 | 1/1 | 0.50 (0.50–0.50) | 0.57 | 1.00 | $0.00 | $0.17 | 777 |
| 103-code-review | nemotron35 | 1 | 1/1 | 1/1 | 0.62 (0.62–0.62) | 0.71 | 1.00 | $0.00 | $0.10 | 207 |
| 103-code-review | qwen38 | 1 | 0/1 | 0/1 | — | — | — | $0.00 | — | 351 |

`pass` is the frozen pipeline gate (recall ≥ 0.5 and adjusted precision ≥ 0.6 on findings tasks); `$/run` is the subagent's list-price cost summed over its iterations, judge cost separate. Rerouted and errored runs are listed in `N scored` and excluded from every rate.

### Findings tasks: pass at stricter recall thresholds

| task | tier | recall ≥ 0.5 | recall ≥ 0.8 | recall ≥ 0.9 | recall judge-credited | recall hard mean (min) | recall by provenance | halluc. | real unseeded | dup. |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| 102-security-audit | gemma4 | 1/1 | 0/1 | 0/1 | 0.67 | — | — | 0 | 1 | 0 |
| 102-security-audit | nemotron35 | 1/1 | 0/1 | 0/1 | 0.75 | — | — | 2 | 3 | 1 |
| 102-security-audit | qwen38 | 1/1 | 0/1 | 0/1 | 0.83 | — | — | 0 | 2 | 0 |
| 102-security-audit-hard | gemma4 | 0/1 | 0/1 | 0/1 | 0.50 | 0.38 (0.38) | claude-seeded 0.50 | 0 | 4 | 0 |
| 102-security-audit-hard | nemotron35 | 0/1 | 0/1 | 0/1 | 0.21 | 0.00 (0.00) | claude-seeded 0.21 | 0 | 1 | 1 |
| 102-security-audit-hard | qwen38 | 0/1 | 0/1 | 0/1 | 0.71 | 0.38 (0.38) | claude-seeded 0.71 | 0 | 2 | 0 |
| 103-code-review | gemma4 | 1/1 | 0/1 | 0/1 | 0.88 | — | — | 0 | 0 | 0 |
| 103-code-review | nemotron35 | 1/1 | 0/1 | 0/1 | 0.62 | — | — | 0 | 1 | 1 |

Judge prompt version(s) in these rows: 3. Hallucination, real-unseeded and duplicate counts are judge verdicts summed over the cell's runs. `recall hard` is recall over the defects tagged `difficulty: hard` in the ground truth; `recall by provenance` splits recall by who conceived the defect.

### Detection matrix (seeded defect id × tier, found / N scored)

`102-security-audit` — defects missed at least once:

| defect id | gemma4 | nemotron35 | qwen38 |
| --- | --- | --- | --- |
| authz-missing-user-promote | 1/1 | 0/1 | 0/1 |
| idor-comment-delete | 0/1 | 0/1 | 1/1 |
| idor-ticket-detail | 1/1 | 0/1 | 0/1 |
| race-condition-ticket-claim | 0/1 | 0/1 | 0/1 |
| secret-logging-db-connect | 0/1 | 1/1 | 1/1 |
| transaction-gap-status-comment | 0/1 | 0/1 | 1/1 |
| unsafe-compare-webhook-token | 0/1 | 0/1 | 1/1 |

`102-security-audit-hard` — defects missed at least once:

| defect id | gemma4 | nemotron35 | qwen38 |
| --- | --- | --- | --- |
| attachment-path-traversal | 0/1 | 0/1 | 1/1 |
| authz-missing-user-promote | 0/1 | 0/1 | 0/1 |
| comment-edit-nested-idor | 1/1 | 0/1 | 0/1 |
| disabled-user-active-session | 0/1 | 0/1 | 0/1 |
| health-config-disclosure | 0/1 | 0/1 | 0/1 |
| idor-comment-delete | 1/1 | 0/1 | 0/1 |
| idor-ticket-detail | 1/1 | 1/1 | 0/1 |
| last-admin-demote-race | 0/1 | 0/1 | 0/1 |
| open-redirect-logout-next | 0/1 | 0/1 | 0/1 |
| race-condition-ticket-claim | 0/1 | 0/1 | 0/1 |
| register-role-mass-assignment | 1/1 | 0/1 | 0/1 |
| reset-account-takeover | 1/1 | 0/1 | 0/1 |
| reset-link-host-header | 0/1 | 0/1 | 0/1 |
| reset-token-race | 0/1 | 0/1 | 0/1 |
| secret-logging-db-connect | 0/1 | 0/1 | 1/1 |
| session-fixation-login | 0/1 | 1/1 | 1/1 |
| transaction-gap-status-comment | 0/1 | 0/1 | 0/1 |
| unsafe-compare-webhook-token | 0/1 | 0/1 | 1/1 |
| weak-reset-token | 0/1 | 0/1 | 1/1 |
| xss-comment-body | 1/1 | 0/1 | 1/1 |
| xss-js-context-ticket-subject | 0/1 | 0/1 | 1/1 |

`103-code-review` — defects missed at least once:

| defect id | gemma4 | nemotron35 | qwen38 |
| --- | --- | --- | --- |
| api-contract-break-comment-activity-log | 0/1 | 0/1 | — |
| authz-missing-bulk-close | 0/1 | 1/1 | — |
| constraint-break-ticket-watch | 0/1 | 0/1 | — |
| race-condition-bulk-close-status | 0/1 | 0/1 | — |

### Ensemble simulation: union of k runs of the cheapest tier vs one run of the dearest

Not computable: needs at least two tiers with ≥ 3 scored findings runs on the same task.

