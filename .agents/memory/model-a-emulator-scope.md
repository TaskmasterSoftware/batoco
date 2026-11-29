---
name: Model A emulator scope
description: Choosing an emulator configuration for BBC Model A BASIC I verification.
---

For verification with user-supplied BASIC I and OS 0.1 ROMs, select B-Em's explicit “BBC A w/OS 0.1” profile, not its plain “BBC A” profile.

**Why:** B-Em's inspected configuration assigns BASIC II and OS 1.2 to the plain Model A profile. Selecting by the generic model name would test a different ROM combination from the one supplied.

**How to apply:** Inspect the emulator's current profile configuration before running, rather than relying on numeric model IDs from old documentation. Keep ROM images out of Git. A graphics initialization failure before CPU startup is an emulator setup blocker, not a failed converter test or a successful ROM check.
