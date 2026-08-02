---
description: Fix a bug in this WordPress plugin.
argument-hint: [bug description, error message, screenshot or logs]
---

Fix this bug:

$ARGUMENTS

## Requirements

Read and follow:

- CLAUDE.md
- PROJECT_SPEC.md (if present)

## Objectives

- Find and fix the root cause.
- Preserve existing functionality.
- Modify the minimum required code.
- Keep the fix production-safe.

## Workflow

1. Understand the reported issue.
2. Verify the root cause from the codebase.
3. Search only the relevant code.
4. Reuse the existing implementation.
5. Modify only the required files.
6. Avoid unrelated refactoring.
7. Preserve backward compatibility.
8. Perform a self-review before completion.

## Database

If fixing the bug requires a database schema change:

- Explain why.
- Preserve existing data.
- Request approval before destructive or significant schema changes.

## Validation

Before finishing:

- Verify the bug is resolved.
- Check related functionality for regressions.
- Check modified PHP/JS/CSS for obvious errors.
- Confirm no unrelated files were modified.

## Git

Do not commit, push, merge, or create releases unless explicitly instructed.

## Response

Respond only with:

- Root cause
- Files modified
- Changes made
- Remaining concerns (if any)