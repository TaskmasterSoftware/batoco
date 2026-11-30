---
name: SAM emulator verification
description: SimCoupe fast tape-trap behavior for SAM BASIC TAP files
---

SimCoupe 1.2.17's default fast tape trap treats a type-0 block as a 17-byte Spectrum header. SAM BASIC files use an 80-byte header. Preserve the ROM's requested 80-byte read for SAM headers; only use the 17-byte shortcut when that is the requested header size.

**Why:** The fast-load shortcut can fail even though the generated SAM TAP header and checksums are valid; a temporary trap adjustment allowed the SAM ROM to load and run the test program.

**How to apply:** When a SAM TAP fails in SimCoupe, check the fast tape trap before changing the converter. Confirm results with an unmodified emulator separately, since a test-only emulator patch does not establish stock-emulator compatibility.
