---
name: C64 emulator setup
description: Use the Replit VICE package for local C64 and 1541 integration checks.
---

The Replit Nix `vice` package in this workspace includes the C64 computer ROMs
and 1541 drive ROMs needed for headless D64 loading. Keep those system files in
the package store; do not copy or commit ROM images into the project.

**Why:** The user did not have a separate ROM set to provide, but the installed
VICE package supplied the machine and disk-drive firmware for the test.

**How to apply:** Prefer the installed VICE package for repeatable emulator
checks. Keep generated disks and logs in the ignored generated-artifacts area,
and fail clearly if VICE or its required firmware is unavailable.

Only use a fresh VICE log as evidence that the current emulator process finished
autostarting. Archive an old generated log before rerunning a harness that does
not clear it itself.

**Why:** A retained `AUTOSTART: Done.` from an earlier run can make the harness
connect to the new monitor before it opens, producing `Connection refused`
even though the emulator is installed correctly.

**How to apply:** Check the log timestamp when diagnosing immediate monitor
connection failures. Keep this generated-output cleanup separate from changes
to another platform's tests.
