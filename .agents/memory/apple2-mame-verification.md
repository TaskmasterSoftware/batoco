---
name: Apple II MAME verification
description: MAME ROM requirements for booting DOS 3.3 from an Apple II floppy.
---

MAME's Apple II system ROM set does not include the separate Disk II controller firmware needed to boot a DOS disk. The Apple II ROMs provide Integer BASIC, but that alone is not enough to run the DOS catalog/load path. MAME may also require disabling default expansion cards with their own ROM dependencies when configuring a minimal test machine.

MAME 0.277's Apple IIe defaults slot 4 to a Mockingboard that requires the optional `sc01a.bin` speech ROM. Selecting `-sl4 4play` avoids that unrelated dependency. MAME's natural keyboard mode is off by default; use `-natural` for keyboard automation, and wait until DOS has finished booting to its `]` prompt before sending commands.

MAME 0.277's `apple2c` driver also requires `sc01a.bin` for its `votrsc01a` device before startup. The Apple IIe workaround `-sl4 4play` is rejected for `apple2c`, so provide the speech ROM even when the test does not use speech.

MAME 0.277's Apple IIgs ROM03 driver expects a 16 KB `megaii.chr` image. A supplied `344s0047.bin` image triggered a bad-checksum warning against MAME's marked-bad-dump reference, but the IIgs still booted DOS 3.3 and ran a loaded Applesoft smoke test. Treat that warning as a reason to inspect the actual machine output, not as proof that the run failed.

**Why:** A structurally valid DOS disk cannot be verified by loading it into the emulator unless the machine can boot its controller firmware and DOS system disk first.

**How to apply:** Check MAME's required ROM list for the exact Apple II and disk-controller configuration before starting the test. For Apple IIe, use `-sl4 4play` when the optional Mockingboard speech ROM is unavailable; for Apple IIc, provide `sc01a.bin`. Enable `-natural` and delay injected commands until the DOS prompt appears. Keep user-provided ROM images outside Git, and do not report catalog/load/run verification until the DOS prompt and BASIC output are observed. For IIgs ROM03, inspect any Mega II checksum warnings and confirm the displayed output.
