---
name: Apple I emulator verification
description: How the supplied Apple I BASIC interpreter image differs from the emulator's built-in monitor assumptions.
---

The supplied Huston BASIC image is a 4 KB interpreter ROM, not an Apple I program memory dump. It writes display output through `$D0F2`, while the NTVAO test emulator's built-in Woz BASIC path uses `$D012`; testing the supplied image therefore required a temporary display-port alias in the test harness.

**Why:** Treating the ROM as an output sample or assuming it uses the emulator's built-in I/O mapping can produce misleading tests.

**How to apply:** Use the image only as a local interpreter reference. Test generated program workspaces and ACI audio separately, and do not bundle the ROM in the project.
