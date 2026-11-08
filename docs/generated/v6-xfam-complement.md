# v6 cross-family: defects a Claude baseline run missed, and how often each local model found them

Written by `runner/bin/complement` from `results/results-v5-effort.jsonl` read through its re-judge `results/rejudge-v5-prompt2.jsonl` (102, 103; prompt v2, as `results/campaigns.json` names it), `results/results-v5-hard.jsonl` (102-hard; prompt v3) and `results/results-v6-xfam-local.jsonl` (prompt v3); no model call. Judge-credited view first, mechanical view second. Regenerate with the commands in `docs/runbook.md`, "Cross-family campaigns", step 5. Do not edit.

### 102-security-audit: defects a baseline run missed (judge-credited finds count as found)

Baseline: 15 runs (opus55high, sonnet55med, haiku55high).

| Defect | Baseline missed | nemotron35 found | gemma4 found | qwen38 found |
|---|---|---|---|---|
| secret-logging-db-connect | 4 / 15 | 1 / 5 | 0 / 5 | 4 / 5 |
| transaction-gap-status-comment | 3 / 15 | 0 / 5 | 0 / 5 | 2 / 5 |

### 102-security-audit-hard: defects a baseline run missed (judge-credited finds count as found)

Baseline: 15 runs (haiku55, sonnet55, opus55).

| Defect | Baseline missed | qwen38 found | gemma4 found | nemotron35 found |
|---|---|---|---|---|
| open-redirect-logout-next | 10 / 15 | 3 / 5 | 1 / 5 | 1 / 5 |
| transaction-gap-status-comment | 5 / 15 | 0 / 5 | 0 / 5 | 0 / 5 |
| weak-reset-token | 3 / 15 | 5 / 5 | 1 / 5 | 3 / 5 |
| health-config-disclosure | 2 / 15 | 4 / 5 | 0 / 5 | 5 / 5 |
| last-admin-demote-race | 2 / 15 | 3 / 5 | 0 / 5 | 0 / 5 |
| reset-token-race | 1 / 15 | 3 / 5 | 0 / 5 | 1 / 5 |
| xss-js-context-ticket-subject | 1 / 15 | 2 / 5 | 0 / 5 | 1 / 5 |

### 103-code-review: defects a baseline run missed (judge-credited finds count as found)

Baseline: 15 runs (opus55high, haiku55high, sonnet55med).

| Defect | Baseline missed | nemotron35 found | qwen38 found | gemma4 found |
|---|---|---|---|---|

### 102-security-audit: defects a baseline run missed (mechanical match only)

Baseline: 15 runs (opus55high, sonnet55med, haiku55high).

| Defect | Baseline missed | nemotron35 found | gemma4 found | qwen38 found |
|---|---|---|---|---|
| race-condition-ticket-claim | 12 / 15 | 0 / 5 | 0 / 5 | 0 / 5 |
| idor-comment-delete | 6 / 15 | 2 / 5 | 3 / 5 | 1 / 5 |
| transaction-gap-status-comment | 5 / 15 | 0 / 5 | 0 / 5 | 2 / 5 |
| secret-logging-db-connect | 4 / 15 | 0 / 5 | 0 / 5 | 4 / 5 |
| authz-missing-user-promote | 1 / 15 | 0 / 5 | 3 / 5 | 4 / 5 |

### 102-security-audit-hard: defects a baseline run missed (mechanical match only)

Baseline: 15 runs (haiku55, sonnet55, opus55).

| Defect | Baseline missed | qwen38 found | gemma4 found | nemotron35 found |
|---|---|---|---|---|
| race-condition-ticket-claim | 14 / 15 | 0 / 5 | 0 / 5 | 0 / 5 |
| idor-comment-delete | 11 / 15 | 2 / 5 | 4 / 5 | 3 / 5 |
| open-redirect-logout-next | 10 / 15 | 2 / 5 | 1 / 5 | 0 / 5 |
| disabled-user-active-session | 9 / 15 | 0 / 5 | 0 / 5 | 0 / 5 |
| reset-account-takeover | 8 / 15 | 3 / 5 | 4 / 5 | 1 / 5 |
| health-config-disclosure | 7 / 15 | 2 / 5 | 0 / 5 | 5 / 5 |
| transaction-gap-status-comment | 7 / 15 | 0 / 5 | 0 / 5 | 0 / 5 |
| weak-reset-token | 3 / 15 | 5 / 5 | 0 / 5 | 3 / 5 |
| last-admin-demote-race | 2 / 15 | 3 / 5 | 0 / 5 | 0 / 5 |
| authz-missing-user-promote | 1 / 15 | 2 / 5 | 3 / 5 | 0 / 5 |
| reset-token-race | 1 / 15 | 2 / 5 | 0 / 5 | 1 / 5 |
| xss-js-context-ticket-subject | 1 / 15 | 2 / 5 | 0 / 5 | 1 / 5 |

### 103-code-review: defects a baseline run missed (mechanical match only)

Baseline: 15 runs (opus55high, haiku55high, sonnet55med).

| Defect | Baseline missed | nemotron35 found | qwen38 found | gemma4 found |
|---|---|---|---|---|
| api-contract-break-comment-activity-log | 15 / 15 | 0 / 5 | 0 / 5 | 0 / 5 |
| constraint-break-ticket-watch | 6 / 15 | 0 / 5 | 3 / 5 | 2 / 5 |
| race-condition-bulk-close-status | 1 / 15 | 0 / 5 | 0 / 5 | 0 / 5 |

