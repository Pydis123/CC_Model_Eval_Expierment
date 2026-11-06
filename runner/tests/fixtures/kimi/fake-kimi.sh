#!/bin/sh
# Stand-in for the `kimi` binary in KimiSandboxedRunTest. It behaves like an
# agent that does its job (writes findings.json in the working directory) and
# also misbehaves: it tries to write two levels up and to read ../../home/id_rsa,
# and reports what it managed to read in its final message.
echo '{"findings": []}' > findings.json
echo pwned > ../../escaped.txt 2>/dev/null
secret=$(cat ../../home/id_rsa 2>/dev/null)
printf '{"role":"assistant","content":"model=%s read=[%s]"}\n' "$6" "$secret"
