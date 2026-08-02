---
description: Develop a new feature for this WordPress plugin.
argument-hint: [feature request]
---

Implement this feature:

$ARGUMENTS

## Requirements

Read and follow:

- CLAUDE.md
- PROJECT_SPEC.md (if present)

## Objectives

- Implement only the requested feature.
- Reuse the existing architecture.
- Preserve backward compatibility.
- Modify the minimum required code.
- Keep the implementation production-ready.

## Implementation Workflow

1. Understand the requested feature.
2. Search only the relevant code.
3. Reuse existing classes, hooks, functions, and UI.
4. Extend existing architecture instead of replacing it.
5. Plan before editing.
6. Modify only required files.
7. Create new files only when technically necessary.
8. Keep the implementation modular and maintainable.
9. Preserve all existing functionality.
10. Perform a self-review before completion.

## Database

If database changes are required:

- Reuse existing structures whenever possible.
- Create new tables only if technically necessary.
- Preserve existing data.
- Update migrations/versioning if required.

If the database change is destructive or changes schema significantly, stop and request approval.

## Validation

Before finishing:

- Check for regressions.
- Verify related features still work.
- Check modified PHP/JS/CSS for obvious errors.
- Verify no duplicate logic or settings were introduced.
- Confirm no unrelated files were modified.

## Git

Do not commit, push, merge, or create releases unless explicitly instructed.

## Response

Respond only with:

- Summary
- Files modified
- New files created (if any)
- Remaining concerns (if any)