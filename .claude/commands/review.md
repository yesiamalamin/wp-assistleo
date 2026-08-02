---
description: Review pending changes in this WordPress plugin.
argument-hint: [optional: files, commit, branch or feature]
---

Review the pending changes:

$ARGUMENTS

## Requirements

Read and follow:

- CLAUDE.md
- PROJECT_SPEC.md (if present)

## Objectives

- Perform a production-level review.
- Do not modify any code.
- Review only the affected changes.
- Identify production risks, regressions, and improvement opportunities.

## Review Scope

Review only the changed files and verify:

- Architecture consistency
- Security
- Performance
- WordPress standards
- Backward compatibility
- Code quality
- Scope correctness

## Validation

Check for:

- Critical bugs
- Regressions
- Duplicate logic
- Dead code
- Unused code
- Missing validation
- Missing sanitization/escaping
- Performance issues
- Unnecessary file modifications
- Production blockers

Do not review unchanged code unless required to verify the affected changes.

## Git

Do not modify, commit, push, merge, or release.

Review only.

## Response

Respond only with:

- Critical issues
- High issues
- Medium issues
- Suggestions
- Files requiring attention
- Production ready (Yes/No)