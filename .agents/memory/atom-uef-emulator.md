---
name: Atom UEF emulator order
description: Loading cassette images into the Acorn Atom in jsbeeb.
---

For jsbeeb's `Atom-Tape` profile, enter `LOAD "name"` and wait for the `PLAY TAPE` prompt before inserting the UEF. The Atom's tape starts playing as soon as it is inserted, so loading the image before the BASIC loader is waiting can consume it without loading the program.

**Why:** The Atom's cassette transport starts immediately on insertion; the ROM cannot receive bytes until its LOAD command is listening.

**How to apply:** In headless checks and manual emulator use, start LOAD first, insert the UEF at `PLAY TAPE`, then confirm the tape read and run the program.

The jsbeeb MCP `read_memory` tool accepts at most 256 bytes per request. Read longer loaded images in sequential 256-byte ranges and compare their concatenation against the generated binary.

**Why:** The tool validates request size before reading memory, so one oversized read fails even when the Atom tape loaded successfully.

**How to apply:** For full-image verification, iterate offsets from the load address and request `min(256, remaining_length)` bytes each time.
