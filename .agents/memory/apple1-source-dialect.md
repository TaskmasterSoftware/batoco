---
name: Apple I source dialect
description: User-approved scope for which BASIC syntax the Apple I converter accepts.
---

Accept native Woz BASIC syntax only for Apple I; do not add source aliases from other BASIC dialects (for example, parenthesized `IF` followed by `THEN GOTO`) unless the user changes this scope.

**Why:** On 2026-11-29, the user chose to keep the converter strict to native Woz BASIC syntax.

**How to apply:** Reject unsupported dialect syntax explicitly and show its native Woz equivalent when helpful.
