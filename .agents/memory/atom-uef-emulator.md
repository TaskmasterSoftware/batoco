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

Long cassette runs need a timeout based on emulated tape time, not wall-clock time. A 300-baud, 87-block Atom UEF exceeded 900 emulated seconds before reaching the BASIC prompt; allow at least 1400 emulated seconds and a longer outer MCP request timeout.

**Why:** The emulator advances through every cassette byte and inter-block pause, so a maximum-size tape consumes substantially more emulated time than a small sample.

**How to apply:** Estimate tape time from its baud rate, data size, and carrier/gap chunks, then set both the tool timeout and its caller timeout with margin.

For Atom-Tape RUN checks, include an explicit final `END` line in generated BASIC source. A complete byte-for-byte cassette load without it printed the expected final marker but then showed `ERROR 94` on that last line.

**Why:** The emulator's BASIC execution check expects a normal program termination, not just a valid memory image and marker output.

**How to apply:** Keep `END` in large generated fixtures and verify both the marker and a clean return to the BASIC prompt.
