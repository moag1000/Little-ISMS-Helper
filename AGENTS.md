# AGENTS.md

Instructions for coding agents other than Claude Code (e.g. Codex).

**The rules for this repository live in [`CLAUDE.md`](CLAUDE.md) — read it in full before working.**
It is the single source: stack, tiered PR duties (`scripts/quality/run_gates.py --tier N`), the five
questions per PR, security checklist, lifecycle/workflow/module rules, release process. This file
deliberately repeats none of it, so the two cannot drift apart.

Domain skills (ISMS, BSI, DPO, BCM, risk, UX, personas, …) live in `.claude/skills/`;
`.agents/skills` is a link to the same directory.
