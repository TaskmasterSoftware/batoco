---
name: Apple II MAME verification
description: MAME ROM requirements for booting DOS 3.3 from an Apple II floppy.
---

MAME's Apple II system ROM set does not include the separate Disk II controller firmware needed to boot a DOS disk. The Apple II ROMs provide Integer BASIC, but that alone is not enough to run the DOS catalog/load path. MAME may also require disabling default expansion cards with their own ROM dependencies when configuring a minimal test machine.

**Why:** A structurally valid DOS disk cannot be verified by loading it into the emulator unless the machine can boot its controller firmware and DOS system disk first.

**How to apply:** Check MAME's required ROM list for the exact Apple II and disk-controller configuration before starting the test. Keep user-provided ROM images outside Git, and do not report catalog/load/run verification until the DOS prompt and BASIC output are observed.
