# QA backlog by feature group

Mapped from `docs/qa/function-inventory.md` at the current QA head. This is a planning document, not a claim that every listed function needs a new test.

Only `not tested` entries are listed. Covered entries are excluded to avoid duplicate work. Entries marked **verify indirect coverage** are protected/private helpers inside a class whose public flow is already covered; confirm the helper is actually reached before writing a new test.

## Summary

| Group | Feature | Priority | Not tested | Critical | High | Medium | Low | Verify indirect |
|---|---|---|---:|---:|---:|---:|---:|---:|

Group 8 has no function-level rows: compatibility is a CI matrix task. Group 10 lists CLI helpers; the rest of release work is the manual checklist plus the stress workflow.

## Suggested order

1. Group 1, security and permissions.
2. Group 2, filesystem and paths.
3. Group 3, export engine.
4. Group 4, export state and recovery.
5. Group 5, deployment.
6. Groups 6 to 10, content, admin, compatibility, utilities and release.

## Acceptance criteria per group

- Normal operation and invalid input are asserted.
- The security boundary is asserted where the group owns one.
- The failure path returns an error, a safe empty value or a recorded status, never a false success.
- Existing tests still pass and the QA gate stays green.
- Any entry deliberately left untested is marked with a reason, not left ambiguous.
