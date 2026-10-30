## Campaign `v5-canary`

registered: 2026-10-29T14:15:51Z · judge_model: claude-opus-4-8 · effort: fable51=high · sources: `results/results-v5-canary.jsonl` · generated: 2026-10-30T12:11:41Z

P11 Fable 5.1 defensive canary: one 102 run.

| task | tier | N scored | pass | pass iter 1 | recall mean (min–max) | prec. mech. | prec. adj. | $/run | judge $/run | wall s |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| 102-security-audit | fable51 | 1 | 1/1 | 1/1 | 0.92 (0.92–0.92) | 0.44 | 0.92 | $3.12 | $0.98 | 271 |

`pass` is the frozen pipeline gate (recall ≥ 0.5 and adjusted precision ≥ 0.6 on findings tasks); `$/run` is the subagent's list-price cost summed over its iterations, judge cost separate. Rerouted and errored runs are listed in `N scored` and excluded from every rate.

### Findings tasks: pass at stricter recall thresholds

| task | tier | recall ≥ 0.5 | recall ≥ 0.8 | recall ≥ 0.9 | recall judge-credited | halluc. | real unseeded | dup. |
| --- | --- | --- | --- | --- | --- | --- | --- | --- |
| 102-security-audit | fable51 | 1/1 | 1/1 | 1/1 | 0.92 | 2 | 11 | 1 |

Judge prompt version(s) in these rows: 1. Hallucination, real-unseeded and duplicate counts are judge verdicts summed over the cell's runs.

### Detection matrix (seeded defect id × tier, found / N scored)

`102-security-audit` — defects missed at least once:

| defect id | fable51 |
| --- | --- |
| race-condition-ticket-claim | 0/1 |

### Ensemble simulation: union of k runs of the cheapest tier vs one run of the dearest

Not computable: needs at least two tiers with ≥ 3 scored findings runs on the same task.

