---
name: DOS 3.3 Applesoft file header
description: Distinguishes type-A disk file data from the in-memory Applesoft program.
---

For a DOS 3.3 Applesoft type-A file, prepend the tokenized program with its two-byte little-endian byte count. Keep the standalone in-memory `.BAS` representation unprefixed.

**Why:** A generated disk can have a structurally valid catalog and track-sector list yet fail to load if this file header is missing. A DOS 3.3 reference disk and MAME runtime check confirmed the prefix is required.

**How to apply:** When creating a DOS 3.3 type-A disk file, add the length prefix to the disk payload only. Keep the `.BAS` memory image and the second Apple II cassette record as raw tokenized program bytes.
