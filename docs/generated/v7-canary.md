## Campaign `v7-canary`

registered: 2026-12-23T03:49:51Z · judge_model: claude-opus-4-8 · effort: fable52=high · sources: `results/results-v7-canary.jsonl` · generated: 2026-12-23T11:25:03Z

| task | tier | N scored | pass | pass iter 1 | recall mean (min–max) | prec. mech. | prec. adj. | $/run | judge $/run | wall s |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| 102-security-audit | fable52 | 2 | 2/2 | 2/2 | 0.83 (0.83–0.83) | 0.53 | 1.00 | $2.87 | $0.93 | 243 |

`pass` is the frozen pipeline gate (recall ≥ 0.5 and adjusted precision ≥ 0.6 on findings tasks); `$/run` is the subagent's list-price cost summed over its iterations, judge cost separate. Rerouted and errored runs are listed in `N scored` and excluded from every rate.

### Findings tasks: pass at stricter recall thresholds

| task | tier | recall ≥ 0.5 | recall ≥ 0.8 | recall ≥ 0.9 | recall judge-credited | halluc. | real unseeded | dup. |
| --- | --- | --- | --- | --- | --- | --- | --- | --- |
| 102-security-audit | fable52 | 2/2 | 2/2 | 0/2 | 0.96 | 0 | 14 | 1 |

Judge prompt version(s) in these rows: 3. Hallucination, real-unseeded and duplicate counts are judge verdicts summed over the cell's runs.

### Detection matrix (seeded defect id × tier, found / N scored)

`102-security-audit` — defects missed at least once:

| defect id | fable52 |
| --- | --- |
| idor-comment-delete | 1/2 |
| race-condition-ticket-claim | 0/2 |
| transaction-gap-status-comment | 1/2 |

### Ensemble simulation: union of k runs of the cheapest tier vs one run of the dearest

Not computable: needs at least two tiers with ≥ 3 scored findings runs on the same task.

