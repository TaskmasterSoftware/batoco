---
name: Oric emulator verification
description: Distinguish original Oric BASIC ROMs from Atmos derivatives and fast-import checks from cassette fidelity.
---

Do not treat Atmos-compatible ROM signatures as proof of a stock BASIC 1.1 revision. The supplied BASIC 1.2/1.21/1.22 ROM collection consists of modified Atmos-family images; a separate BASIC 1.0 image was needed for Oric-1.

**Why:** File names and the shared Atmos entry signature are insufficient to establish the exact ROM revision. The verified Atmos image identifies itself as BASIC 1.22uk.

**How to apply:** State the actual ROM banner when reporting emulator results. Use the original BASIC 1.0 image for Oric-1, and require a stock 1.1 image before claiming original Atmos ROM coverage.

Phosphoric's fast loader repairs BASIC links and injects data, so successful execution is not evidence of cassette-signal fidelity or original link-pointer correctness.

**Why:** Supplying scheduled keystrokes suppresses the emulator's automatic CLOAD; custom Atmos keyboards also differ from its built-in character mapping. Fast import provides a repeatable execution smoke test without claiming the cassette path.

**How to apply:** Keep the fast-import limitation explicit. Test unmodified cassette loading separately, and do not remove byte-level linked-line assertions merely because the emulator run passes.
