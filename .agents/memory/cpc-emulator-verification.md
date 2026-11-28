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

When adapting a shared CPC core for a missing model, distinguish original-ROM
compatibility from independently validated hardware accuracy. A ROM swap alone
is not enough: enforce the target model's memory and expansion-ROM constraints
and check them separately before making compatibility claims.

**Why:** The upstream model list can omit a CPC that shares most devices but
differs in available memory; treating the larger model as interchangeable
would overstate what an original-ROM loading test proves.

**How to apply:** Label local hardware variants explicitly, keep firmware and
CPU execution unchanged, and do not imply a cassette check also verifies disks
or real analogue playback.

Keep execution-result rows within the ROM's display width (40 columns at
startup), including BASIC's numeric padding.

**Why:** The firmware inserts screen-wrap line breaks into the observed text
trace. A long PRINT can therefore split a correct result across rows even
though the source has only one PRINT.

**How to apply:** Prefer several short labelled result rows. Preserve row-by-row
comparison so missing or extra computations cannot be hidden by flattening
all transcript whitespace.

Do not treat retained punctuation and punctuation replaced with underscores as
equivalent ROM-lookup coverage.

**Why:** An exploratory `A_B_C.BAS` load returned `Bad command` on both original
ROM sets, whereas `GO!-1.BAS` loaded successfully. The cause was not established;
converter acceptance alone does not prove ROM lookup or keyboard entry works.

**How to apply:** Keep these cases separate when extending filename tests.
Investigate the failing entry path before changing the exporter's naming rules
or claiming underscore-substituted names have passed ROM verification.
