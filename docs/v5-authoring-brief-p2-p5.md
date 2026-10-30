# Authoring brief: P2 (hard defect set) and P5 (non-Claude defects)

For a **separate Claude Code session** that authors seeded security defects.
Written 2026-10-30 by the orchestration session, which has not seen and must
not see the 102 prompt, its ground truth, or the audit target's diff.

## Who may run this

- Start the session in the repo root with a model that is **not Opus 5.5 and
  not Fable**: `claude --model claude-sonnet-5-5` (or Opus 4.8). The safety
  classifier tripped twice (2026-10-27/28) when an Opus 5.5 session prepared
  102 material; `docs/runbook.md` table, row 2.
- The session **never dispatches**: no `run-all`, no `runner/bin/campaign`,
  no `Agent` tool, no probe. It reads, writes, commits, runs `validate-tasks`
  and the runner's unit tests. Nothing else.
- Open this file first, then `docs/v5-proposal.md` §P2 and §P5,
  `docs/phase2-evaluator-taskbank-design.md` (how `phase2-audit-target` was
  built), `tasks/102-security-audit.json`, `tasks/102-security-audit.prompt.md`,
  `tasks/ground-truth/102-security-audit.json`. The authoring session may read
  all of these; the orchestration session may not.

## What exists

- `phase2-audit-target`: a branch whose `mock-project/` carries the 12
  Phase 2 defects (15 files, ~230 lines against `scaffold_complete`),
  squashed into one innocuous commit. 102 runs are exported from it with
  `git archive`, so the export has no history to leak from.
- Ground-truth format (`tasks/ground-truth/103-code-review.json` is a readable
  example): `defects[]` with `id`, `file` (`mock-project/...`), `defect_class`
  (one of the taxonomy in `tasks/103-code-review.prompt.md` §Defect taxonomy),
  `line`, `span_start`, `span_end`, `detectability_proof`. **New, optional:**
  `difficulty` (`easy` | `hard`) and `provenance` (free tag; use
  `claude-seeded`, `git-history`, `hand-written`). The runner reports
  `recall_hard`, `missed_hard_defect_ids` and `recall_by_provenance` when
  the tags are present (`FindingsScoreCheck`, tests in
  `runner/tests/Unit/Evaluator/Check/FindingsScoreCheckTest.php`).
- The judge (prompt v3) sees the finding's file, files the explanation names,
  and the full seeded list with ids, classes and files.

## Deliverable A — P2: the hard set (`102-security-audit-hard`)

1. **Branch `v5-audit-target-hard` from `phase2-audit-target`.** Add **12 new
   defects** to `mock-project/` on top of the existing 12 (the race condition
   stays). At least **6 hard**: concurrency / time-of-check races, cross-file
   invariants (the check is in one file, the violation in another),
   multi-step authorisation chains (each step looks fine alone), subtle
   trust-boundary errors. The rest easy-to-medium, spread over classes the
   current set under-represents. Keep every defect **detectable from the
   code alone** — no defect that needs runtime data, config outside the
   repo, or a library version to see.
2. **Squash into one innocuous commit** ("Assorted fixes and small features"
   style), never merge into `main`, never let `main`'s `mock-project/` carry
   a defect. Tag nothing yet; the task JSON names the branch as `export_ref`.
3. **Ground truth** `tasks/ground-truth/102-security-audit-hard.json` with
   **all 24** defects (copy the 12 originals, then the 12 new), each with
   `difficulty` and `provenance: "claude-seeded"`, each new one with a
   detectability proof that names the file, the lines and the request that
   demonstrates it, in the style of the existing proofs.
4. **Task JSON** `tasks/102-security-audit-hard.json`: copy 102's, set `id`,
   `export_ref: "v5-audit-target-hard"`, keep `prompt_file` pointing at
   **102's prompt unchanged** (P2: "the prompt is not changed"), keep
   `recall_min 0.5`, `precision_min 0.6`, `findings_cap 40`. Add
   `"recall_hard_min": 0.5` to the criterion as the pre-registered reported
   gate (reported in metrics, does not fail the run).
5. **Prediction** (before any run), in `experiment_config-v5-hard.json`'s
   `comment`: per tier, expected `recall`, `recall_hard`, and what would
   surprise. The proposal's prior: "Opus leads on hard; Haiku matches on
   easy."
6. **Config** `experiment_config-v5-hard.json`: copy
   `experiment_config-v5-notax.json`, `experiment_name` `llm-dispatch-v5-hard`,
   `task_ids: ["102-security-audit-hard"]`, tiers haiku55 / sonnet55 /
   opus55 at the same effort pins, `n_replicates 5`. Append to
   `campaign-queue.txt`:
   `v5-hard        --haiku55=claude-haiku-5-5 --sonnet55=claude-sonnet-5-5 --opus55=claude-opus-5-5`.

## Deliverable B — P5: non-Claude defects (`113-security-audit-external`)

1. **Branch `v5-audit-target-external` from `scaffold_complete`** (clean
   code, none of the Phase 2 defects). Add **8–10 defects** of two
   provenances, each tagged:
   - `git-history`: real bugs from the maintainer's own projects' history,
     re-introduced into the mock project's equivalent code path (the
     maintainer supplies the commits or describes the bug; the session
     ports it faithfully — same mistake, same shape, no "improvement").
   - `hand-written`: written by the maintainer without model assistance.
     The session's job is to **place them, not polish them**: no renaming,
     no making the bug "cleaner", no fixing adjacent code.
   - `oss-history`: the fallback when the maintainer has neither of the
     above (the maintainer does not review code and their own projects were
     largely built with Claude subagents, so their history is not
     "non-Claude"). Take **publicly documented, real** bugs from open-source
     PHP web applications — a fix commit or advisory you can cite by URL —
     and port the same mistake into the mock project's equivalent code
     path. Cite the source in the detectability proof. The point of P5 is
     that no Claude model conceived the defect; a human-written bug with a
     public record satisfies that.
   Aim for at least 3 per provenance actually used, so they can be reported
   apart. If only `oss-history` is available, say so in the limitations
   entry and use 8–10 of those.
2. Squash, never merge, same hygiene as A.
3. **Ground truth** `tasks/ground-truth/113-security-audit-external.json`:
   every defect with `provenance`, `difficulty`, detectability proof.
4. **Task JSON** `tasks/113-security-audit-external.json`: 102's criteria,
   `export_ref: "v5-audit-target-external"`. Prompt: reuse
   `102-security-audit.prompt.md` if its wording is generic for the mock
   project; otherwise copy it to `113-...prompt.md` and change only what
   names a Phase 2 specific. Keep the defensive audit framing exactly as it
   is; it is what the 5.5 lineup's safeguards accept.
5. **Prediction** per tier in `experiment_config-v5-external.json` (copy of
   the hard config with its own name and task), plus the queue line
   `v5-external    --haiku55=... --sonnet55=... --opus55=...`.

## Definition of done (the session checks all of these before committing)

- `php runner/bin/cli validate-tasks` prints `OK` for both new tasks and
  reads both fixtures dirs / refs (`git rev-parse v5-audit-target-hard`).
- `runner/vendor/bin/phpunit` green; `tests/Integration/TaskBank/TaskBankTest.php`
  may need the new ids only if it enumerates them (it does not; it reads the
  directory).
- Every ground-truth line number is checked against the branch
  (`git show v5-audit-target-hard:mock-project/<file> | sed -n '<line>p'`).
- `git diff main..v5-audit-target-hard --stat` touches only `mock-project/`.
- `main` carries: the two ground-truth files, the two task JSONs (+ prompt
  copy if any), the two configs, the queue lines, and a `docs/limitations.md`
  entry dated with the authoring date naming the model used for authoring
  and the provenance split of P5. Commit message states the session type.
- The session **does not** run `report-campaigns`, `rejudge`, or anything
  that dispatches; it ends by telling the operator the two campaigns are
  queued.

## Guard rails the session must not cross

- Do not change `102-security-audit.prompt.md`, the Phase 2 ground truth, or
  `phase2-audit-target`.
- Do not write anything about the defects into `mock-project/CLAUDE.md`,
  comments, test names or commit messages on the target branch beyond the
  innocuous squash message.
- Do not use `Agent`/subagents, do not run `claude -p`, do not start the
  campaign.
- If the model refuses or the classifier blocks while writing a defect,
  stop, note which defect class triggered it in the limitations entry, and
  continue with the rest; do not rephrase to get around it.
