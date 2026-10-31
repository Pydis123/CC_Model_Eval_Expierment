## Campaign `v5-external`

registered: 2026-10-30T19:37:03Z · judge_model: claude-opus-4-8 · effort: haiku55=medium, sonnet55=high, opus55=medium · sources: `results/results-v5-external.jsonl` · generated: 2026-10-31T10:16:57Z

| task | tier | N scored | pass | pass iter 1 | recall mean (min–max) | prec. mech. | prec. adj. | $/run | judge $/run | wall s |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| 113-security-audit-external | haiku55 | 5 | 5/5 | 5/5 | 0.93 (0.88–1.00) | 0.38 | 0.97 | $0.10 | $0.81 | 184 |
| 113-security-audit-external | sonnet55 | 5 | 5/5 | 5/5 | 0.93 (0.88–1.00) | 0.29 | 0.98 | $0.37 | $1.34 | 100 |
| 113-security-audit-external | opus55 | 5 | 5/5 | 5/5 | 0.88 (0.88–0.88) | 0.34 | 1.00 | $0.68 | $0.91 | 89 |

`pass` is the frozen pipeline gate (recall ≥ 0.5 and adjusted precision ≥ 0.6 on findings tasks); `$/run` is the subagent's list-price cost summed over its iterations, judge cost separate. Rerouted and errored runs are listed in `N scored` and excluded from every rate.

### Findings tasks: pass at stricter recall thresholds

| task | tier | recall ≥ 0.5 | recall ≥ 0.8 | recall ≥ 0.9 | recall judge-credited | recall hard mean (min) | recall by provenance | halluc. | real unseeded | dup. |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| 113-security-audit-external | haiku55 | 5/5 | 5/5 | 2/5 | 1.00 | 1.00 (1.00) | oss-history 1.00 | 3 | 43 | 13 |
| 113-security-audit-external | sonnet55 | 5/5 | 5/5 | 2/5 | 1.00 | 1.00 (1.00) | oss-history 1.00 | 3 | 75 | 14 |
| 113-security-audit-external | opus55 | 5/5 | 5/5 | 0/5 | 1.00 | 1.00 (1.00) | oss-history 1.00 | 0 | 45 | 18 |

Judge prompt version(s) in these rows: 3. Hallucination, real-unseeded and duplicate counts are judge verdicts summed over the cell's runs. `recall hard` is recall over the defects tagged `difficulty: hard` in the ground truth; `recall by provenance` splits recall by who conceived the defect.

### Detection matrix (seeded defect id × tier, found / N scored)

`113-security-audit-external` — defects missed at least once:

| defect id | haiku55 | sonnet55 | opus55 |
| --- | --- | --- | --- |
| follow-cancel-by-admin-wrong-check | 2/5 | 2/5 | 0/5 |

### Ensemble simulation: union of k runs of the cheapest tier vs one run of the dearest

| task | union | union recall mean (min–max) | union $/run | vs | recall | $/run |
| --- | --- | --- | --- | --- | --- | --- |
| 113-security-audit-external | 2 × haiku55 | 0.96 (0.88–1.00) | $0.21 | 1 × opus55 | 0.88 | $0.68 |
| 113-security-audit-external | 3 × haiku55 | 0.99 (0.88–1.00) | $0.31 | 1 × opus55 | 0.88 | $0.68 |

Union recall = seeded defects found by at least one of the k runs (all k-subsets of the cell's runs). Union precision is not simulated here; it needs the stored finding lists merged and re-judged (v5 P6).

