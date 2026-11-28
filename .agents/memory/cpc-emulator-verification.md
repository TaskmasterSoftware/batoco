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
user-facing compatibility claims. Use a stock 464 emulator/tape implementation
for any separate cassette or hardware-accuracy claim.
