---
description: Prepare a production release for this WordPress plugin.
argument-hint: [version number]
---

Prepare a production release.

Version:

$ARGUMENTS

## Requirements

Read and follow:

- CLAUDE.md
- PROJECT_SPEC.md (if present)

## Objectives

- Prepare a production-ready release.
- Preserve stability and backward compatibility.
- Do not publish automatically.

## Workflow

1. Verify all requested work is complete.
2. Perform a final production review.
3. Validate the release.
4. Update version information if required.
5. Update release documentation only when necessary.
6. Prepare release artifacts.
7. Stop before any Git action.

## Validation

Before finishing:

- Verify critical functionality.
- Check modified PHP/JS/CSS for obvious errors.
- Verify no production blockers remain.
- Verify backward compatibility.
- Verify no unrelated files were modified.
- Confirm no debug code, temporary code, or sensitive information remains.

## Release Package

Prepare a clean production package.

Exclude development-only files where appropriate.

## Git

Do not commit, push, merge, tag, or publish unless explicitly instructed.

## Response

Respond only with:

- Release status
- Version
- Files modified
- Documentation updated (if any)
- Production ready (Yes/No)
- Remaining blockers (if any)