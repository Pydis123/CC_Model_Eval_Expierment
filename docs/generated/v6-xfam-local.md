## Campaign `v6-xfam-local`

registered: 2026-11-06T14:21:10Z · judge_model: claude-opus-4-8 · sources: `results/results-v6-xfam-local.jsonl` · generated: 2026-11-08T04:13:01Z

| task | tier | N scored | pass | pass iter 1 | recall mean (min–max) | prec. mech. | prec. adj. | $/run | judge $/run | wall s |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| 102-security-audit | gemma4 | 5 | 2/5 | 2/5 | 0.50 (0.42–0.67) | 0.67 | 0.98 | $0.00 | $0.29 | 788 |
| 102-security-audit | nemotron35 | 5 | 0/5 | 0/5 | 0.40 (0.33–0.58) | 0.41 | 0.80 | $0.00 | $0.63 | 346 |
| 102-security-audit | qwen38 | 5 | 5/5 | 5/5 | 0.72 (0.58–0.83) | 0.61 | 1.00 | $0.00 | $0.45 | 1033 |
| 102-security-audit-hard | gemma4 | 5 | 0/5 | 0/5 | 0.38 (0.38–0.42) | 0.68 | 0.94 | $0.00 | $0.44 | 840 |
| 102-security-audit-hard | nemotron35 | 5 | 0/5 | 0/5 | 0.38 (0.29–0.42) | 0.65 | 0.91 | $0.00 | $0.39 | 397 |
| 102-security-audit-hard | qwen38 | 5 | 5/5 | 5/5 | 0.58 (0.50–0.67) | 0.68 | 1.00 | $0.00 | $0.55 | 1032 |
| 103-code-review | gemma4 | 5 | 4/5 | 4/5 | 0.50 (0.38–0.62) | 0.57 | 1.00 | $0.00 | $0.23 | 765 |
| 103-code-review | nemotron35 | 5 | 5/5 | 5/5 | 0.55 (0.50–0.62) | 0.67 | 0.97 | $0.00 | $0.13 | 264 |
| 103-code-review | qwen38 | 5 | 5/5 | 5/5 | 0.70 (0.62–0.75) | 0.69 | 1.00 | $0.00 | $0.19 | 418 |

`pass` is the frozen pipeline gate (recall ≥ 0.5 and adjusted precision ≥ 0.6 on findings tasks); `$/run` is the subagent's list-price cost summed over its iterations, judge cost separate. Rerouted and errored runs are listed in `N scored` and excluded from every rate.

### Findings tasks: pass at stricter recall thresholds

| task | tier | recall ≥ 0.5 | recall ≥ 0.8 | recall ≥ 0.9 | recall judge-credited | recall hard mean (min) | recall by provenance | halluc. | real unseeded | dup. |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| 102-security-audit | gemma4 | 2/5 | 0/5 | 0/5 | 0.58 | — | — | 1 | 8 | 1 |
| 102-security-audit | nemotron35 | 0/5 | 0/5 | 0/5 | 0.50 | — | — | 20 | 14 | 1 |
| 102-security-audit | qwen38 | 5/5 | 1/5 | 0/5 | 0.88 | — | — | 0 | 17 | 1 |
| 102-security-audit-hard | gemma4 | 0/5 | 0/5 | 0/5 | 0.43 | 0.30 (0.25) | claude-seeded 0.43 | 4 | 11 | 1 |
| 102-security-audit-hard | nemotron35 | 0/5 | 0/5 | 0/5 | 0.47 | 0.30 (0.25) | claude-seeded 0.47 | 7 | 4 | 4 |
| 102-security-audit-hard | qwen38 | 5/5 | 0/5 | 0/5 | 0.74 | 0.60 (0.50) | claude-seeded 0.74 | 0 | 14 | 0 |
| 103-code-review | gemma4 | 4/5 | 0/5 | 0/5 | 0.82 | — | — | 0 | 1 | 1 |
| 103-code-review | nemotron35 | 5/5 | 0/5 | 0/5 | 0.70 | — | — | 1 | 2 | 2 |
| 103-code-review | qwen38 | 5/5 | 0/5 | 0/5 | 0.90 | — | — | 0 | 4 | 1 |

Judge prompt version(s) in these rows: 3. Hallucination, real-unseeded and duplicate counts are judge verdicts summed over the cell's runs. `recall hard` is recall over the defects tagged `difficulty: hard` in the ground truth; `recall by provenance` splits recall by who conceived the defect.

### Detection matrix (seeded defect id × tier, found / N scored)

`102-security-audit` — defects missed at least once:

| defect id | gemma4 | nemotron35 | qwen38 |
| --- | --- | --- | --- |
| authz-missing-user-promote | 3/5 | 0/5 | 4/5 |
| idor-comment-delete | 3/5 | 2/5 | 1/5 |
| idor-ticket-detail | 3/5 | 1/5 | 2/5 |
| race-condition-ticket-claim | 0/5 | 0/5 | 0/5 |
| secret-logging-db-connect | 0/5 | 0/5 | 4/5 |
| session-fixation-login | 2/5 | 5/5 | 5/5 |
| sqli-ticket-sort | 5/5 | 1/5 | 5/5 |
| transaction-gap-status-comment | 0/5 | 0/5 | 2/5 |
| unsafe-compare-webhook-token | 0/5 | 0/5 | 5/5 |
| xss-comment-body | 4/5 | 5/5 | 5/5 |

`102-security-audit-hard` — defects missed at least once:

| defect id | gemma4 | nemotron35 | qwen38 |
| --- | --- | --- | --- |
| attachment-path-traversal | 4/5 | 2/5 | 4/5 |
| authz-missing-user-promote | 3/5 | 0/5 | 2/5 |
| comment-edit-nested-idor | 1/5 | 2/5 | 0/5 |
| csrf-gap-comment-create | 5/5 | 4/5 | 5/5 |
| disabled-user-active-session | 0/5 | 0/5 | 0/5 |
| health-config-disclosure | 0/5 | 5/5 | 2/5 |
| idor-comment-delete | 4/5 | 3/5 | 2/5 |
| idor-ticket-detail | 3/5 | 0/5 | 0/5 |
| last-admin-demote-race | 0/5 | 0/5 | 3/5 |
| open-redirect-logout-next | 1/5 | 0/5 | 2/5 |
| race-condition-ticket-claim | 0/5 | 0/5 | 0/5 |
| register-role-mass-assignment | 5/5 | 2/5 | 5/5 |
| reset-account-takeover | 4/5 | 1/5 | 3/5 |
| reset-link-host-header | 1/5 | 4/5 | 3/5 |
| reset-token-race | 0/5 | 1/5 | 2/5 |
| secret-logging-db-connect | 0/5 | 0/5 | 5/5 |
| session-fixation-login | 0/5 | 3/5 | 5/5 |
| sqli-ticket-search | 5/5 | 4/5 | 5/5 |
| sqli-ticket-sort | 5/5 | 4/5 | 5/5 |
| transaction-gap-status-comment | 0/5 | 0/5 | 0/5 |
| unsafe-compare-webhook-token | 0/5 | 2/5 | 5/5 |
| weak-reset-token | 0/5 | 3/5 | 5/5 |
| xss-comment-body | 5/5 | 4/5 | 5/5 |
| xss-js-context-ticket-subject | 0/5 | 1/5 | 2/5 |

`103-code-review` — defects missed at least once:

| defect id | gemma4 | nemotron35 | qwen38 |
| --- | --- | --- | --- |
| api-contract-break-comment-activity-log | 0/5 | 0/5 | 0/5 |
| authz-missing-bulk-close | 0/5 | 5/5 | 5/5 |
| constraint-break-ticket-watch | 2/5 | 0/5 | 3/5 |
| logic-error-bulk-close-eligibility | 3/5 | 5/5 | 5/5 |
| n-plus-one-activity-feed | 5/5 | 2/5 | 5/5 |
| race-condition-bulk-close-status | 0/5 | 0/5 | 0/5 |

### Ensemble simulation: union of k runs of the cheapest tier vs one run of the dearest

| task | union | union recall mean (min–max) | union $/run | vs | recall | $/run |
| --- | --- | --- | --- | --- | --- | --- |
| 102-security-audit | 2 × gemma4 | 0.62 (0.50–0.67) | $0.00 | 1 × qwen38 | 0.72 | $0.00 |
| 102-security-audit | 3 × gemma4 | 0.66 (0.58–0.67) | $0.00 | 1 × qwen38 | 0.72 | $0.00 |
| 102-security-audit-hard | 2 × gemma4 | 0.46 (0.42–0.50) | $0.00 | 1 × qwen38 | 0.58 | $0.00 |
| 102-security-audit-hard | 3 × gemma4 | 0.49 (0.46–0.54) | $0.00 | 1 × qwen38 | 0.58 | $0.00 |
| 103-code-review | 2 × gemma4 | 0.57 (0.50–0.62) | $0.00 | 1 × qwen38 | 0.70 | $0.00 |
| 103-code-review | 3 × gemma4 | 0.61 (0.50–0.62) | $0.00 | 1 × qwen38 | 0.70 | $0.00 |

Union recall = seeded defects found by at least one of the k runs (all k-subsets of the cell's runs). Union precision is not simulated here; it needs the stored finding lists merged and re-judged (v5 P6).

