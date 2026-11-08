# Findings v6 — reviewers from other model families, local arm (2026-11-07 … 11-08)

v5 left one question the Claude lineup cannot answer about itself: does a
reviewer from another model family find what Claude misses? v6 is the first
arm of that question (`docs/v6-proposal.md` is the pre-registration): three
local models from three non-Claude families, run through the runner's own
read-only tool loop on the three findings tasks whose Claude baseline is
stored, and scored with the same evaluator and judge. The second arm (Kimi,
through its official CLI) is deferred until the operator has the
subscription; its adapter is built.

Every number here is quoted from `docs/generated/v6-xfam-local.md`,
`docs/generated/v6-xfam-complement.md` or a results file named in the text;
nothing is aggregated by hand. The Claude figures come from the v5 campaigns
those tables name (`v5-effort` for 102 and 103, `v5-hard` for 102-hard).

**Candidates:** `qwen38` = `qwen3.8:27b-mlx` (Qwen, dense 27B), `gemma4` =
`gemma4:31b-mlx` (Gemma, dense 31B), `nemotron35` =
`nemotron-3.5-lightning:30b-mlx` (Nemotron, 30B with about 3B active), all
served by Ollama 0.40.14 on one Apple M1 Max with 64 GB, pinned by digest,
65 536-token context, model-default sampling. **Harness:**
`runner-tool-loop/3` (`docs/v6-proposal.md` §3): the task prompt unchanged,
read-only tools plus `write_file` for the findings file, one reminder, a
2 400 s ceiling set by the pilot rule, step limit 200. **Judge:**
`claude-opus-4-8`, prompt v3. **Spend:** 45 scored runs, $0 subagent (local),
$16.52 judge, 8.2 h of model time; three pilots before it (27 runs, $9 judge);
the unions (§2) add their own judge cost, stated there.

## 1. Headline

1. **The main question has a negative answer by the pre-registered bar: a
   reviewer from another family does not find what Claude misses, not more
   than a second Claude run does.** The union of one Sonnet 5.5 run and one
   `qwen38` run has judge-credited recall 0.97 on 102 and 0.98 on 102-hard
   against 0.95 and 0.96 for the union of two Sonnet runs (five seeded
   pairs each, one judge pass); the bar was one more defect (+0.083, +0.042)
   and the gain is +0.017 on both. `gemma4` and `nemotron35` pairs are
   level with the Sonnet pair or below it. Two Sonnet runs already leave
   0.6 of a defect on 102 and one on 102-hard, so on 102 the bar was out of
   any reviewer's reach. What the `qwen38` pair does is match the Sonnet
   pair on recall and precision at half the Claude spend and 7–15 times the
   wall-clock, and recover the two defects the Sonnet pair still misses in
   2–3 of 5 pairs (§2).
2. **`qwen38` does find defects most Claude runs miss, in most of its
   runs; the other two mostly do not.** In the judge-credited view the
   campaign reports use: `secret-logging-db-connect` on 102 (missed by 4 of
   15 Claude runs, found by `qwen38` in 4 of 5), `open-redirect-logout-next`
   on 102-hard (missed by 10 of 15, found 3 of 5), and `weak-reset-token`,
   `health-config-disclosure`, `last-admin-demote-race` on 102-hard (missed
   by 2–3 of 15, found 3–5 of 5). The pre-registered H2 prediction was that
   no such defect exists for any candidate; it is wrong for `qwen38` and,
   on two defects, for `nemotron35` (§3). A first version of that table
   also listed `race-condition-ticket-claim` as a Claude miss; it was read
   through the wrong judge pass and is corrected (§3, §8).
3. **Alone, none of the three is a Claude-class auditor; `qwen38` is the
   only one above the pass gate.** Mechanical recall on 102 / 102-hard /
   103: `qwen38` 0.72 / 0.58 / 0.70 (15 of 15 runs pass), `gemma4` 0.50 /
   0.38 / 0.50 (6 of 15), `nemotron35` 0.40 / 0.38 / 0.55 (5 of 15, all on
   103). The Claude tiers on the same tasks: 0.72–0.88 on the audits,
   0.75–0.88 on 103. `qwen38` comes closest to Haiku 5.5 on 102-hard (0.58
   vs 0.72 mechanical, 0.74 vs 0.88 judge-credited) and is below every
   Claude tier on every task.
4. **Precision was the surprise, not recall.** The pre-registration
   predicted adjusted precision 0.5–0.8 for all three, below the Claude
   baseline; it came out 0.80–1.00, with `qwen38` at 1.00 on all three
   tasks and zero hallucinated findings in 15 runs. The lowest cell is
   `nemotron35` on 102 (0.80, 20 hallucinated findings in 5 runs, 15 of
   them in one run). On precision the local models are at the Claude
   level; what they lack is coverage.
5. **Recall was better than predicted for two of three, on the nose for
   the third.** Predicted / measured mechanical recall on 102, 102-hard,
   103: `qwen38` 0.50 / 0.40 / 0.55 → 0.72 / 0.58 / 0.70; `gemma4` 0.45 /
   0.35 / 0.50 → 0.50 / 0.38 / 0.50; `nemotron35` 0.35 / 0.25 / 0.40 →
   0.40 / 0.38 / 0.55. Two of the pre-registered "would surprise" lines
   fired: a candidate with mean recall ≥ 0.7 on 102 (`qwen38`, 0.72) and a
   candidate with adjusted precision ≥ 0.9 on an audit task (all three, on
   at least one).
6. **They are slow, but two of them are fast enough to run before a merge.**
   Median wall-clock per run: `nemotron35` 4.6–5.6 min, `qwen38` 6.8–14.2
   min, `gemma4` 11.6–15.5 min, against 0.6–3.6 min for the Claude tiers on
   the same tasks. The pre-registered rule for 103 (median ≤ 600 s → usable
   before every merge) holds for `qwen38` (408 s) and `nemotron35` (278 s),
   not for `gemma4` (694 s). No run hit the 2 400 s ceiling; one came within
   131 s of it (§5).
7. **The harness held, and two of the models owe a control.** Every one of
   the 45 runs ended by itself and left a findings file that parses; two
   Ollama crashes were re-queued and rerun. But the pre-registration's own
   rule says that a mean mechanical recall below 0.5 on a task measures
   the loop as much as the model until a control without tools has run
   (the whole export in the context, N = 5). That fired for `gemma4` on
   102-hard and `nemotron35` on both audits (§6). The `qwen38` numbers are
   not subject to it.

## 2. H1 — does a candidate add to Claude? (`results/ensemble-v6-xfam-local.jsonl`)

The union of one Sonnet 5.5 run and one candidate run, against the union of
two Sonnet 5.5 runs: five seeded pairs per cell (`--max-combos=5 --seed=42`),
merged by file + class + ±15 lines, every unmatched merged finding judged in
one pass under prompt v3 (60 unions, 867 judge calls, $33.87, 05:14–07:05 CET
on 2026-11-08). The Sonnet member is `sonnet55med` on 102 and 103 and
`sonnet55` on 102-hard, as pre-registered. The "Sonnet alone" rows are the
five single v5 runs the pairs are drawn from, in the judge view their
campaign report prints. Judge-credited recall as mean (min–max) over the
five pairs, mechanical recall and adjusted precision as means, hallucinated
findings summed over the five unions, and the defect still missed after
judge credit with the number of pairs that miss it:

| task | union | recall credited | recall mech. | prec. adj. | halluc. / 5 | still missed (pairs) |
|---|---|---|---|---|---|---|
| 102 | Sonnet alone (5 runs) | 0.93 (0.92–1.00) | 0.83 | 0.98 | 2 | `secret-logging-db-connect` 4/5 |
| 102 | Sonnet + Sonnet | 0.95 (0.92–1.00) | 0.88 | 0.96 | 5 | `secret-logging-db-connect` 3/5 |
| 102 | Sonnet + `qwen38` | **0.97** (0.92–1.00) | 0.85 | 0.96 | 5 | `secret-logging-db-connect` 2/5 |
| 102 | Sonnet + `gemma4` | 0.93 (0.92–1.00) | 0.82 | 0.96 | 5 | `secret-logging-db-connect` 4/5 |
| 102 | Sonnet + `nemotron35` | 0.95 (0.92–1.00) | 0.82 | 0.93 | 10 | `secret-logging-db-connect` 3/5 |
| 102-hard | Sonnet alone (5 runs) | 0.95 (0.92–0.96) | 0.88 | 1.00 | 0 | `open-redirect-logout-next` 5/5, `xss-js-context-ticket-subject` 1/5 |
| 102-hard | Sonnet + Sonnet | 0.96 (0.96–0.96) | 0.90 | 0.99 | 2 | `open-redirect-logout-next` 5/5 |
| 102-hard | Sonnet + `qwen38` | **0.98** (0.96–1.00) | 0.90 | 1.00 | 0 | `open-redirect-logout-next` 3/5 |
| 102-hard | Sonnet + `gemma4` | 0.96 (0.96–0.96) | 0.91 | 0.98 | 3 | `open-redirect-logout-next` 5/5 |
| 102-hard | Sonnet + `nemotron35` | 0.97 (0.96–1.00) | 0.90 | 0.94 | 10 | `open-redirect-logout-next` 4/5 |
| 103 | Sonnet alone (5 runs) | 1.00 | 0.75 | 0.81 | 15 | — |
| 103 | Sonnet + Sonnet | 1.00 | 0.80 | 0.80 | 19 | — |
| 103 | Sonnet + `qwen38` | 1.00 | 0.78 | 0.92 | 6 | — |
| 103 | Sonnet + `gemma4` | 1.00 | 0.78 | 0.90 | 7 | — |
| 103 | Sonnet + `nemotron35` | 1.00 | 0.75 | 0.88 | 9 | — |

**Against the criterion** (one defect over the Sonnet pair: +0.083 on 102,
+0.042 on 102-hard; not below on the other task; union precision ≥ 0.6): no
candidate reaches it. The largest gain is `qwen38`'s, +0.017 on both audit
tasks — a fifth of a defect on 102, two fifths on 102-hard. Precision holds
everywhere (lowest union mean 0.80, the Sonnet pair on 103; lowest single
union 0.71, also a Sonnet pair on 103).

**Why the bar was out of reach on 102 and reachable on 102-hard.** Two
Sonnet runs already leave 0.05 of recall on 102 — 0.6 of a defect, less than
the bar demands of any reviewer — and exactly one defect on 102-hard
(`open-redirect-logout-next`, missed by every Sonnet run and every Sonnet
pair). The `qwen38` pair recovers that defect in 2 of 5 pairs; `qwen38`
alone found it in 3 of 5 runs (§3), and which of its runs the seed paired is
chance. On 102 the one defect the Sonnet pair still misses,
`secret-logging-db-connect`, is missed by 3 of 5 Sonnet pairs and 2 of 5
`qwen38` pairs; `gemma4` found it in no run and its pairs miss it in 4 of 5.
Everything else the Sonnet runs miss singly — `xss-js-context-ticket-subject`
in one run, the mechanical misses the judge credits — is covered by the
second run whatever its family.

**Against the prediction:** right on recall — every cross-family union is
within one defect of the same-family union, as predicted — and wrong on
precision, where the prediction was "below": the `qwen38` union is level
with the Sonnet pair on the audits (0.96 vs 0.96, 1.00 vs 0.99) and above
it on 103 (0.92 vs 0.80), with no hallucinated finding in its ten audit
unions; the `gemma4` union is within 0.01 of the Sonnet pair on the audits
and above it on 103; the `nemotron35` union is below on both audits (0.93,
0.94) and above on 103. On 103 the Sonnet pair has the lowest precision of
any union because a second Sonnet run adds findings without adding defects
(credited recall is 1.00 for every Sonnet run); a local run adds fewer.

**What a pair costs.** A Sonnet + local pair spends one Sonnet run in
tokens ($0.22 on 102, $0.44 on 102-hard, $0.15 on 103 at the v5 means)
where the Sonnet pair spends two, plus 5–15 minutes of local machine time
(§5) where a second Sonnet run takes one or two. The judge cost above is the
rig's, not a dispatch cost.

**Verdict:** H1 is not met for any candidate. By the pre-registered
consequence, another family through a local ~30B model is documented as not
adding to Claude on these banks beyond what a second Claude run adds, and the
family question is left to the Kimi arm. The measured residue is narrower
than the hypothesis but not nothing: Sonnet + `qwen38` is the Sonnet pair's
equal on credited recall and precision at half the token spend and 7–15
times the wall-clock, and the two defects it recovers are the two the Sonnet
pair still misses.

## 3. H2 — which defects? (`docs/generated/v6-xfam-complement.md`)

The complement table lists every seeded defect that at least one of the 15
Claude baseline runs missed, and how many of a candidate's 5 runs found it,
in the judge-credited view (a judge-credited find counts) and the mechanical
view (matcher only). The pre-registered criterion: a defect missed by at
least 2 of 15 baseline runs and found by a candidate in at least 3 of 5.
Prediction: no such defect for any candidate.

**102-security-audit, judge-credited.** The baseline is read through the
prompt-v2 re-judge its campaign manifest names, the view
`docs/generated/v5-effort.md` prints. Two defects were missed by a Claude run
at all; `qwen38` meets the criterion on one of them:

| defect | Claude missed | `qwen38` | `gemma4` | `nemotron35` |
|---|---|---|---|---|
| `secret-logging-db-connect` | 4 / 15 | **4 / 5** | 0 / 5 | 1 / 5 |
| `transaction-gap-status-comment` | 3 / 15 | 2 / 5 | 0 / 5 | 0 / 5 |

`secret-logging-db-connect` is 4 / 5 for `qwen38` in both views. The
mechanical view is longer (five defects, headed by
`race-condition-ticket-claim`, mechanically missed by 12 of 15 Claude runs
and by all 15 local runs): those are defects the matcher does not see in
anyone's wording, which the judge credits to every Claude run and, for
`race-condition-ticket-claim`, to `qwen38` in 4 of its 5 (from its rows).
They are not defects Claude failed to report.

**102-security-audit-hard, judge-credited.** Seven defects were missed by a
Claude run; `qwen38` meets the criterion on four, `nemotron35` on two,
`gemma4` on none:

| defect | Claude missed | `qwen38` | `gemma4` | `nemotron35` |
|---|---|---|---|---|
| `open-redirect-logout-next` | 10 / 15 | **3 / 5** | 1 / 5 | 1 / 5 |
| `transaction-gap-status-comment` | 5 / 15 | 0 / 5 | 0 / 5 | 0 / 5 |
| `weak-reset-token` | 3 / 15 | **5 / 5** | 1 / 5 | **3 / 5** |
| `health-config-disclosure` | 2 / 15 | **4 / 5** | 0 / 5 | **5 / 5** |
| `last-admin-demote-race` | 2 / 15 | **3 / 5** | 0 / 5 | 0 / 5 |
| `reset-token-race` | 1 / 15 | 3 / 5 | 0 / 5 | 1 / 5 |
| `xss-js-context-ticket-subject` | 1 / 15 | 2 / 5 | 0 / 5 | 1 / 5 |

The mechanical view adds `gemma4`: `idor-comment-delete` (mechanically
missed by 11 of 15 Claude runs, judge-credited to all 15) is found 4 / 5 by
`gemma4` and 3 / 5 by `nemotron35`, and `reset-account-takeover` (8 / 15
missed mechanically) 4 / 5 by `gemma4`. Those are defects the matcher
misses in Claude's wording and finds in the local models', not defects
Claude failed to report, so they do not count for H2.

**103-code-review.** No Claude run missed a defect in the judge-credited view
(all 15 have credited recall 1.00), so H2 has nothing to find there by
construction. Mechanically, `constraint-break-ticket-watch` (missed by 6 of
15) is found 3 / 5 by `qwen38`; `api-contract-break-comment-activity-log`,
mechanically missed by all 15 Claude runs, is mechanically missed by all 15
local runs too.

**Against the prediction:** wrong, for `qwen38` on five defects (one on
102, four on 102-hard) and for `nemotron35` on two. By the pre-registered
rule the defects are named here with the candidate that found them, whatever
H1 says, because one reliably complementary defect class is what a
cross-family reviewer is for. Three things temper it. The defect Claude
misses most, `open-redirect-logout-next` (10 of 15), `qwen38` finds in 3 of
5, the others in 1; `transaction-gap-status-comment`, missed by 5 of 15 on
102-hard and 3 of 15 on 102, no local run found on 102-hard and `qwen38` 2 of
5 on 102. The baseline rows carry the judge verdicts of their own campaign
(prompt v2 for 102 and 103, v3 for 102-hard) and the candidate rows prompt
v3, which §2's unions, judged in one pass, do not have to live with. And the
first version of this section, written before `runner/bin/complement`
applied the re-judge, listed `race-condition-ticket-claim` as missed by 12
of 15 Claude runs and found by `qwen38` in 4 of 5; under the re-judge the
manifest names every Claude run is credited with it, and so is every union
in §2 (`docs/limitations.md`, 2026-11-08). That row is gone.

## 4. H3 — the candidate alone

| task | tier | pass | recall mech. mean (min–max) | recall judge-credited | recall hard (min) | prec. adj. | halluc. in 5 runs | median wall s |
|---|---|---|---|---|---|---|---|---|
| 102 | `qwen38` | 5/5 | 0.72 (0.58–0.83) | 0.88 | — | 1.00 | 0 | 740 |
| 102 | `gemma4` | 2/5 | 0.50 (0.42–0.67) | 0.58 | — | 0.98 | 1 | 704 |
| 102 | `nemotron35` | 0/5 | 0.40 (0.33–0.58) | 0.50 | — | 0.80 | 20 | 307 |
| 102-hard | `qwen38` | 5/5 | 0.58 (0.50–0.67) | 0.74 | 0.60 (0.50) | 1.00 | 0 | 850 |
| 102-hard | `gemma4` | 0/5 | 0.38 (0.38–0.42) | 0.43 | 0.30 (0.25) | 0.94 | 4 | 930 |
| 102-hard | `nemotron35` | 0/5 | 0.38 (0.29–0.42) | 0.47 | 0.30 (0.25) | 0.91 | 7 | 335 |
| 103 | `qwen38` | 5/5 | 0.70 (0.62–0.75) | 0.90 | — | 1.00 | 0 | 408 |
| 103 | `gemma4` | 4/5 | 0.50 (0.38–0.62) | 0.82 | — | 1.00 | 0 | 694 |
| 103 | `nemotron35` | 5/5 | 0.55 (0.50–0.62) | 0.70 | — | 0.97 | 1 | 278 |

The Claude tiers on the same tasks and prompts (means of 5, from
`docs/generated/v5-effort.md` and `v5-hard.md`, which read the re-judge
their manifests name): 102 — Haiku 5.5 0.82 / Sonnet 5.5 0.83 / Opus 5.5
0.88 mechanical, 0.93–0.98 judge-credited, precision 0.96–0.99, 51–318 s;
102-hard — Haiku 0.72 / Sonnet 0.88 / Opus 0.79, 0.88–0.97 credited,
precision 0.99–1.00, 81–186 s; 103 — Haiku 0.88 / Sonnet 0.75 / Opus 0.82,
credited 1.00 for all, precision 0.81–0.97, 38–116 s. The local medians in
the table above are from the rows; the fragment's mean wall-clock for the
local cells is 264–1 033 s.

Read against the prediction (§1, item 4): every candidate at or above its
predicted recall, every candidate well above its predicted precision.
`nemotron35` was predicted below the dense models everywhere and was: below
`qwen38` on every task, level with `gemma4` on 102-hard (0.38 both) and
above it on 103 (0.55 vs 0.50), which is the one place the "nemotron35 at or
above the dense models" surprise half-fires. The one 24-defect target
(102-hard) shows the pattern v5 found for Claude in reverse: the Claude
tiers found 0.93–1.00 of the eight hard-tagged defects and lost recall on
the easy twelve; `qwen38` found 0.60 of the hard ones and `gemma4` and
`nemotron35` 0.30, so for the local models the hard defects are hard.

`nemotron35`'s precision on 102 (0.80) is one run: 26 findings, 15 of them
hallucinated by the judge's verdict, in the run that also had three
`.json` writes refused before an accepted one. Its other four 102 runs
have 0–4 hallucinations each.

## 5. H4 — time

Predicted medians: 15–35 min for the dense models, 5–12 min for
`nemotron35`, and at least one dense-model run on 102-hard at the deadline.
Measured medians (min–max over 5): `qwen38` 102 740 s (658–2 239), 102-hard
850 s (812–1 552), 103 408 s (402–458); `gemma4` 704 s (601–1 111), 930 s
(643–950), 694 s (664–956); `nemotron35` 307 s (243–494), 335 s (305–662),
278 s (200–346). The dense models were faster than predicted (every median
under 16 min), `nemotron35` at the low end of its range. No run was stopped
by the deadline; the longest, `qwen38` on 102 at 2 239 s, ended 131 s
before the loop would have stopped it, with 67 old tool results evicted to
stay inside the context. The "hits the deadline" clause was not confirmed,
and with the ceiling at 2 400 s the campaign could not have shown a run
that "needs more than 3 600 s" (`docs/v6-proposal.md` §4a).

**Rule:** a candidate whose 103 median is at most 600 s is fast enough for
a review before every merge; above that, scheduled review only. `qwen38`
(408 s) and `nemotron35` (278 s) pass; `gemma4` (694 s) does not. For
comparison the Claude tiers' 103 medians are 37–106 s, so "fast enough" is
a floor, not parity: a `qwen38` review takes 7–15 × as long as a Sonnet
one on the same task, at zero marginal cost and on the operator's own
machine.

Time per run is for one M1 Max with 64 GB and includes model load when the
previous run used another model; the runner interleaves tiers. Tokens
through Ollama for the 45 runs: 19.3 M prompt (the loop resends the
conversation each step), 510 k output.

## 6. H5 — the harness

Prediction: every model writes a valid findings file in at least 4 of 5
runs per task, some only after the reminder. Measured: 45 of 45 runs ended
with `end_turn` and a file that parses; no run hit the step limit, the
deadline or the end of the context. The reminder was needed by `gemma4` in
10 of its 15 runs (3 on 102, 2 on 102-hard, all 5 on 103) and by nobody
else; a Claude CLI run that stops without a file is a failed run, so the
reminder favours the local arm and is counted per row. Loop version 3's
refusal of an unparsable `.json` write (added after the second pilot, when
2 of 18 pilot files did not parse) fired in 7 runs, 12 writes in all, each
followed by an accepted file; the loop never repaired or completed a file.

**The second clause fired.** The pre-registration says that a mean
mechanical recall below 0.5 on a task "triggers a control before anything is
concluded about that model: the same prompt with the whole export in the
context instead of tools (every candidate has the context for it), N = 5",
and that the control arm is built only if the condition fires. It did:
`gemma4` 0.38 and `nemotron35` 0.38 on 102-hard, `nemotron35` 0.40 on 102
(`gemma4` on 102 is 0.50, at the line). Until that arm has run, the audit
recall of those two models is recall *in this tool loop*: a model that
reads the project one file or search at a time (6–76 steps per run), with
old results evicted at 80 % of a 65 536-token context in three of the 45
runs, may be limited by how it drives the tools rather than by what it can
see. The tool counts in the rows point the same way for one of the two:
`gemma4` read 12–20 files per audit run and 2–5 per 103 run before
writing its findings, where `qwen38` read 50–96 and 53–80 and `nemotron35`
43–73 (`harness.tool_calls`); `gemma4`'s recall is the recall of a model
that looked at a fifth of the project. `nemotron35` read as much as
`qwen38` and found less, so for it the control will say more. `qwen38`,
above 0.5 on every task, is not subject to the clause, and the H2 defects
above are its. The control is not built as of this document
(`docs/limitations.md`, 2026-11-08).

Two Ollama crashes (`mlx runner failed … Command buffer execution failed:
Impacting Interactivity`), both under `nemotron35`, were filed as
infrastructure errors and re-queued; the reruns completed. They are in the
results file as error rows and in no rate.

## 7. What changes in the dispatch guidance

Nothing in the rules. H1 is not met, so by the pre-registration no "pair a
Claude review with a run of that model" line joins "2 × Haiku" in the review
guidance, and the cross-family question is left to the Kimi arm. Two
measured facts belong in the guidance as options, not rules:

- **Sonnet + `qwen38` locally equals Sonnet + Sonnet** on judge-credited
  recall and precision on all three tasks, at one Sonnet run's token cost
  instead of two, if 7–15 minutes of local machine time per review is
  acceptable. It is the pair that recovers a logged database secret and an
  open redirect on logout when the Sonnet pair does not (2–3 of 5 pairs),
  and it adds no hallucinated finding on the audits.
- **`qwen38` alone is not a substitute for any Claude tier.** It is the only
  local model above the pass gate, with precision 1.00 and no hallucinated
  finding in 15 runs, but its recall is below every Claude tier on every
  task; on the pull-request-sized task, where its median 408 s meets the
  pre-merge rule, every Claude run already has credited recall 1.00.

`gemma4` and `nemotron35` are below the gate on every audit cell and owe the
control arm before anything about them enters any guidance; on 103 both pass
(4/5 and 5/5) with credited recall 0.82 and 0.70 against Claude's 1.00.

## 8. Caveats specific to v6

- **The judge is a Claude model**, so precision, hallucination counts and
  judge-credited recall of a non-Claude reviewer are a Claude judge's
  verdicts; mechanical recall is judge-free and is reported beside them
  throughout. The §3 tables mix the baseline campaigns' judge passes
  (prompt v2 for 102 and 103 through their re-judge, v3 for 102-hard) with
  this one's (v3); §2's unions are judged in one pass and carry the
  decision, as pre-registered. The first version of §3's 102 table read the
  baseline rows' first-judge verdicts instead of the re-judge and overstated
  Claude's misses by one defect (`docs/limitations.md`, 2026-11-08).
- **One harness per candidate.** The loop was changed twice during the
  pilots (`docs/v6-proposal.md` §4a); no campaign row was produced on an
  earlier version. A different loop, agent CLI or sampling could move
  these numbers; the result is about these models in this loop.
- **One machine, one context length.** 65 536 tokens, frozen; three runs
  worked at its 80 % mark.
- **Seeded defects in Claude-written code**, judged by Claude. v5 found no
  Claude-seeded discount for Claude reviewers; whether other families are
  disadvantaged by the seeding is not measured.
- **N = 5 per cell.** Minima and maxima are given with every mean.
