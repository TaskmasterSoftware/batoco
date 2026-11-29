---
name: Oric emulator verification
description: Distinguish original Oric BASIC ROMs from Atmos derivatives and fast-import checks from cassette fidelity.
---

Do not treat Atmos-compatible ROM signatures or version text alone as proof of a stock BASIC 1.1 revision. Require an independently catalogued whole-image identity as well as the live boot banner.

**Why:** File names and the shared Atmos entry signature previously led to a modified BASIC 1.22uk image being mistaken for stock Atmos coverage. A locally supplied UK stock image resolved the distinction; identifying one regional revision does not establish coverage of all other 1.1 images.

**How to apply:** Report the exact regional revision actually executed, distinguish historical modified-ROM results from new stock-ROM checks, and do not infer that a recognized but unexecuted image has passed.

Phosphoric's fast loader repairs BASIC links and injects data, so successful execution is not evidence of cassette-signal fidelity or original link-pointer correctness.

**Why:** Supplying scheduled keystrokes suppresses the emulator's automatic CLOAD; custom Atmos keyboards also differ from its built-in character mapping. Fast import provides a repeatable execution smoke test without claiming the cassette path.

**How to apply:** Keep the fast-import limitation explicit. Test unmodified cassette loading separately, and do not remove byte-level linked-line assertions merely because the emulator run passes.
