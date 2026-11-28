---
name: CPC emulator verification scope
description: Honest model and transport boundaries for CPC ROM-based checks.
---

Keep the CPC emulator check explicit about ROMs, hardware configuration, and
headerless imports. A 464 running its original OS/BASIC with disk-controller
support is a disk-expanded 464 compatibility check, not proof of stock
cassette-only hardware behaviour. Headerless tokenized output needs an import
header to be loaded through AMSDOS; do not claim naked raw streams are disk files.

**Why:** The available headless emulator exposes disk-controller/expansion-ROM
support through its 6128 hardware core, and AMSDOS needs file metadata that raw
output deliberately omits. The original BASIC ROMs still execute the programs;
the check must not overstate which hardware or transport paths were verified.

**How to apply:** Preserve these distinctions in future test extensions and
user-facing compatibility claims. Stock 464 cassette verification may connect
the missing external cassette signal in the pinned core, but must leave ROM
loaders and CPU execution intact and distinguish digital pulse tests from
physical analogue tape or motor accuracy.

Firmware cassette messages can use internal OS text routines rather than the
public text-output jumpblock observed by the runner; absence from that trace
does not show that a PLAY prompt or loading message was absent.

**Why:** A real ROM cassette load succeeded even though the jumpblock trace
showed only BASIC's banner, program output and final prompt.
