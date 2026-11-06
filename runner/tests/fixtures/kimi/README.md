# Kimi stream-json fixtures

**These files were written by hand, not captured from the CLI.** No Kimi
subscription existed when the adapter was built (2026-11-06).

What they are built from:

- The Kimi Code CLI command reference, read 2026-11-06
  (<https://moonshotai.github.io/kimi-code/en/reference/kimi-command>): with
  `--output-format stream-json` every stdout line is one JSON object; an
  assistant message with `tool_calls` comes first, then the matching tool
  message, then later assistant messages; thinking is not written to the
  stream. The reference gives no field list and no example line.
- The line shape (`role`, `content`, `tool_calls`, `tool_call_id`) follows the
  OpenAI-style messages the predecessor `kimi-cli` documented for its print
  mode. `model` and `usage` are not documented for either CLI; one fixture
  carries them so the parser's handling is tested, another omits them.

**Before the first Kimi campaign:** capture one real `kimi -p … --output-format
stream-json` transcript on a throwaway directory, add it here as
`captured-<cli version>.jsonl`, and make `KimiStreamParserTest` pass on it.
Until then every Kimi number depends on an unverified format.
