---
name: feature
description: Build a Radiant feature end to end — spec, plan, test plan, failing tests, code, review and accessibility audit, pull request — by delegating to the project agents. Use for a new mini-app, a new page, or any change touching several files or a business rule, or "/feature". Not for a typo or a one-file fix.
argument-hint: <need in plain words | #issue>
---

# /feature — Spec-driven, test-first feature lifecycle

Need: `$ARGUMENTS`

You (the main session) **orchestrate**: you write the spec and the plan with the user, delegate the
rest to the agents in `.claude/agents/`, and carry context between them — they do not see this
conversation. The rules are `CLAUDE.md` and `.claude/rules/**`: reference them, don't restate them.

Artifacts live in `specs/NNN-slug/`, committed with the code: `spec.md` (what and why), `plan.md`
(how), `test-plan.md` (criteria → tests).

## Sizing

| Change | Path |
|---|---|
| Typo, wording, one-file fix | No skill: fix it, add a test if it carries a risk, `make ci` |
| A contained change with no new rule or route | Short spec and plan in one message, then phases 5 to 8 |
| New mini-app, new page, new entity, external service, authorization | Every phase |

## Phases

**0 — Setup.** On `main`, create `feat/<slug>`; on an unrelated branch, stop and ask. Look for an
existing `specs/` folder for this feature and resume it; otherwise take the highest existing
number + 1.

**1 — `spec.md`.** The need verbatim, user stories with Given / When / Then scenarios, edge cases,
numbered testable requirements (`FR-1`…), out of scope. No technology.
⏸ Mark unknowns `[NEEDS CLARIFICATION: …]` and resolve them all with the user.

**2 — `plan.md`.** Approach, data model, routes with their exposure (public or admin), services,
templates, migrations, documents to update, implementation order. Plus:
- what is **reused**: service, kit component, project component, Stimulus controller;
- each rule that applies and how the plan satisfies it;
- for any interface change, the keyboard path, announcements and states to audit
  ([accessibility.md](../../rules/technical/accessibility.md));
- new packages, verified on Packagist or npm and justified;
- a mini-app follows the recipe in [new-app](../new-app/SKILL.md).

⏸ Show a summary and wait for approval.

**3 — Test plan → `test-planner`.** Relay its open questions. ⏸ Show the criteria and test count.

**4 — Failing tests → `test-writer`.** Every planned ID has a test, red for the right reason.

**5 — Code → `coder`.** A hook keeps it away from `tests/`, `specs/` and the agent
files. If it says a test is wrong, stop and ask the user. Leave those files alone while it runs: the
hook would undo you.

**6 — Review → `reviewer`**, and **`a11y-auditor`** as soon as a template, a style or a Stimulus
controller changed. They are read-only, but both run the test suites: launch them one after the
other. Send blocking and important findings back to `coder`, then review again — **three rounds at
most**, then report to the user.

**7 — Consistency.** Check yourself that every requirement maps to a criterion, a test or a manual
check, and to code. Report the gaps.

**8 — Pull request → `pr-opener`.** ⏸ Ask first, stating the commit type and the version bump it
triggers. Pass it the branch, the folder, the exact file list, the type, the migrations and the open
remarks. Merging stays with the user.

## Report
What was delivered, tests added, checks not done, migrations, review rounds, PR URL.
