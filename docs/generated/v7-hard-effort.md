## Campaign `v7-hard-effort`

registered: 2026-12-23T04:01:04Z · judge_model: claude-opus-4-8 · effort: sonnet56high=high · sources: `results/results-v7-hard-effort.jsonl` · generated: 2026-12-23T11:25:03Z

| task | tier | N scored | pass | pass iter 1 | recall mean (min–max) | prec. mech. | prec. adj. | $/run | judge $/run | wall s |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| 102-security-audit-hard | sonnet56high | 4 (+1 rerouted) | 4/4 | 4/4 | 0.67 (0.67–0.67) | 0.67 | 1.00 | $0.60 | $0.82 | 130 |

`pass` is the frozen pipeline gate (recall ≥ 0.5 and adjusted precision ≥ 0.6 on findings tasks); `$/run` is the subagent's list-price cost summed over its iterations, judge cost separate. Rerouted and errored runs are listed in `N scored` and excluded from every rate.

### Findings tasks: pass at stricter recall thresholds

| task | tier | recall ≥ 0.5 | recall ≥ 0.8 | recall ≥ 0.9 | recall judge-credited | recall hard mean (min) | recall by provenance | halluc. | real unseeded | dup. |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| 102-security-audit-hard | sonnet56high | 4/4 | 0/4 | 0/4 | 0.78 | 0.75 (0.75) | claude-seeded 0.78 | 0 | 21 | 0 |

Judge prompt version(s) in these rows: 3. Hallucination, real-unseeded and duplicate counts are judge verdicts summed over the cell's runs. `recall hard` is recall over the defects tagged `difficulty: hard` in the ground truth; `recall by provenance` splits recall by who conceived the defect.

### Detection matrix (seeded defect id × tier, found / N scored)

`102-security-audit-hard` — defects missed at least once:

| defect id | sonnet56high |
| --- | --- |
| comment-edit-nested-idor | 3/4 |
| disabled-user-active-session | 0/4 |
| health-config-disclosure | 0/4 |
| idor-comment-delete | 2/4 |
| last-admin-demote-race | 0/4 |
| open-redirect-logout-next | 0/4 |
| race-condition-ticket-claim | 0/4 |
| reset-account-takeover | 3/4 |
| reset-token-race | 1/4 |
| transaction-gap-status-comment | 0/4 |
| unsafe-compare-webhook-token | 3/4 |

### Ensemble simulation: union of k runs of the cheapest tier vs one run of the dearest

Not computable: needs at least two tiers with ≥ 3 scored findings runs on the same task.

