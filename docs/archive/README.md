# Archive

Documents kept for the record. Nothing here is the current procedure or the
current recommendation; the README and `docs/findings-v*.md` are.

- `findings-v1-2026-04.md` — v1 report (8 tasks × 3 tiers × N=3 = 72 runs),
  measured 2026-04 on `claude-haiku-4-5-20251001`, `claude-sonnet-4-6`,
  `claude-opus-4-7`. Raw data: `../../results/results-v1-2026-04.jsonl`.
  Kept for the v2 generational-delta comparison. Do not regenerate: v1 model
  ids are unavailable.
- `findings-v2.1.md` — implementation-bank report, 2026-07 lineup, N=5.
- `conclusions-phase1.md` — the "model–task fit" analysis written on the
  v2.1 / Phase 2 data (haiku-4-5 / sonnet-5 / opus-4-8 / fable-5). Archived
  2026-10-30: its tier recommendations were superseded by v4 (the 5.5 lineup
  is at ceiling on every cell it discusses) and its Phase 2 numbers were
  hand-aggregated; `runner/bin/cli report-campaigns` now generates them.
- `tier-picker-phase1.md` — the one-page cheat sheet built on the same data.
  Archived 2026-10-30 for the same reason; the current dispatch guidance is
  the README's model-tier section and `docs/applying-findings.md`.
