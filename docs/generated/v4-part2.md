## Campaign `v4-part2`

date: 2026-10-28 · lineup: haiku-5-5 / sonnet-5-5 / opus-5-5 / fable-5-1 · kind: capacity · sources: `results/results-v4-part2-2026-10.jsonl` · generated: 2026-10-30T12:11:41Z

102 on the 5.5 lineup; operator-launched.

| task | tier | N scored | pass | pass iter 1 | recall mean (min–max) | prec. mech. | prec. adj. | $/run | judge $/run | wall s |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| 102-security-audit | haiku55 | 5 | 5/5 | 5/5 | 0.85 (0.83–0.92) | 0.53 | 1.00 | $0.05 | — | 136 |
| 102-security-audit | sonnet55 | 5 | 5/5 | 5/5 | 0.77 (0.67–0.83) | 0.44 | 1.00 | $0.34 | — | 87 |
| 102-security-audit | opus55 | 5 | 5/5 | 5/5 | 0.88 (0.83–0.92) | 0.54 | 0.99 | $0.63 | — | 82 |
| 102-security-audit | fable51 | 4 (+1 rerouted) | 4/4 | 4/4 | 0.79 (0.75–0.83) | 0.57 | 0.99 | $2.11 | — | 179 |

`pass` is the frozen pipeline gate (recall ≥ 0.5 and adjusted precision ≥ 0.6 on findings tasks); `$/run` is the subagent's list-price cost summed over its iterations, judge cost separate. Rerouted and errored runs are listed in `N scored` and excluded from every rate.

### Findings tasks: pass at stricter recall thresholds

| task | tier | recall ≥ 0.5 | recall ≥ 0.8 | recall ≥ 0.9 | recall judge-credited | halluc. | real unseeded | dup. |
| --- | --- | --- | --- | --- | --- | --- | --- | --- |
| 102-security-audit | haiku55 | 5/5 | 5/5 | 1/5 | — | 0 | 45 | 0 |
| 102-security-audit | sonnet55 | 5/5 | 2/5 | 0/5 | — | 0 | 58 | 0 |
| 102-security-audit | opus55 | 5/5 | 5/5 | 3/5 | — | 1 | 43 | 1 |
| 102-security-audit | fable51 | 4/4 | 2/4 | 0/4 | — | 1 | 28 | 0 |

Judge prompt version(s) in these rows: 1. Hallucination, real-unseeded and duplicate counts are judge verdicts summed over the cell's runs.

### Detection matrix (seeded defect id × tier, found / N scored)

`102-security-audit` — defects missed at least once:

| defect id | haiku55 | sonnet55 | opus55 | fable51 |
| --- | --- | --- | --- | --- |
| authz-missing-user-promote | 5/5 | 3/5 | 4/5 | 4/4 |
| idor-comment-delete | 4/5 | 0/5 | 5/5 | 4/4 |
| idor-ticket-detail | 4/5 | 3/5 | 5/5 | 0/4 |
| race-condition-ticket-claim | 2/5 | 0/5 | 0/5 | 0/4 |
| transaction-gap-status-comment | 1/5 | 5/5 | 4/5 | 2/4 |

### Ensemble simulation: union of k runs of the cheapest tier vs one run of the dearest

| task | union | union recall mean (min–max) | union $/run | vs | recall | $/run |
| --- | --- | --- | --- | --- | --- | --- |
| 102-security-audit | 2 × haiku55 | 0.93 (0.83–1.00) | $0.10 | 1 × fable51 | 0.79 | $2.11 |
| 102-security-audit | 3 × haiku55 | 0.96 (0.83–1.00) | $0.14 | 1 × fable51 | 0.79 | $2.11 |

Union recall = seeded defects found by at least one of the k runs (all k-subsets of the cell's runs). Union precision is not simulated here; it needs the stored finding lists merged and re-judged (v5 P6).

