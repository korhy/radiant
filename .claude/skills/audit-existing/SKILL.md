---
name: audit-existing
description: Audit the Radiant codebase against its own rules and produce a prioritized, evidence-based report — including rules and docs that no longer match the code. Read-only, proposes work without implementing it. Use when the user asks to audit the code, find what doesn't follow the standards, or "/audit-existing".
---

# /audit-existing — Standards audit

Compare the code with `CLAUDE.md` and `.claude/rules/**`, in both directions: code that breaks a
rule, and **rules that no longer describe the code**. Fix nothing.

## Method

1. Read the rules, the latest report in `docs/audit/`, and the known rough edges in
   [radiant.md](../../rules/business/radiant.md). Don't report a known point as new.
2. Run the tools before reading by hand: `make ci`, `make e2e`. Don't re-report what a gate enforces.
3. Go through the dimensions below. Each finding carries `file:line` evidence seen in this run.
4. Classify: `redo` / `keep` / `investigate`, effort S/M/L, impact (visitor, risk, cosmetic).

## Dimensions

| Dimension | Look for |
|---|---|
| Architecture | Logic or Doctrine in controllers, queries in templates, N+1 |
| Security | Exposure of every route outside `^/admin`, raw request parameters, `\|raw` without a sanitizer, secrets or JWT in logs |
| Project contracts | An `App` slug without icon or route, a Stimulus controller missing from `bootstrap.js` |
| Duplication and dead code | Repeated markup or logic, unused files, services, classes |
| Front end | Literal colours, `dark:` variants, hand-written versions of kit components |
| Accessibility | Public pages missing from the test lists, untested states — in depth: agent `a11y-auditor` |
| Tests | Risky paths without a test, tests that would pass on broken code |
| Dependencies | Delegate to the agent `dependency-updater` in check mode |
| Naming and language | French identifiers, comments that paraphrase the code |
| Documentation | Every path, command, version and claim in `CLAUDE.md`, `.claude/**`, `README.md`, `docs/**`; broken links |

## Output — `docs/audit/audit-<YYYY-MM-DD>.md`

- **Summary**: counts per dimension, top risks, quick wins.
- **Findings**: `# | dimension | file:line | issue | class | effort | next step` (`/feature`,
  `/new-app`, an agent, or by hand), most impactful first.
- **Suggested order**, with dependencies between items.
- **Keep**: deliberate oddities, so nobody "fixes" them — the Motus block outside `@layer`, the
  `getJsonX()` accessors.
- **Not checked**: what this run could not verify.

Finish with the main divergences and offer to start the first slice, only on request.
