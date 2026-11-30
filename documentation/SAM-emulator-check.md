# SAM Coupé emulator check

## Disk test

The repeatable disk check uses MAME's `samcoupe` machine with SAM ROM 3.1 and
SAMDOS 2.2. It boots SAMDOS from a temporary MGT boot disk on drive 1, mounts
the generated data disk on drive 2, selects `DEVICE D2`, and loads the named
BASIC program. The test checks that `BORDER 2` changed the emulated screen and
saves a PNG under `generated-artifacts/sam-emulator/`.

Provide local firmware paths; the script does not download or add ROM/DOS files
to the repository:

```sh
SAM_ROM_PATH=/path/to/rom31.z5 \
SAMDOS2_SBT_PATH=/path/to/samdos2.sbt \
python3 tests/sam-emulator.py
```

`SAM_ROM_PATH` must be the 32 KB SAM ROM 3.1 image with SHA-1
`c86601633fb61a8c517f7657aad9af4e6870f2ee`. `SAMDOS2_SBT_PATH` must be a raw
SAMDOS 2.2 SBT file with the SAM `BOOT` signature at byte offset 247. MAME and
PHP must be installed. Generated disks, scripts, and screenshots stay in the
ignored `generated-artifacts/` directory.

This check passed with MAME 0.277. SAMDOS booted from drive 1, loaded the
generated `SAMTEST` file from drive 2, printed `SAM EMULATOR PASS`, and stopped
at line 30. The same BASIC source generated both the tape and disk files. This
is emulator coverage, not a physical-machine test.

## Tape test and compatibility note

The generated tape image from that same source also ran in SimCoupe 1.2.17 with
the SAM 3.1 ROM. The program printed `SAM EMULATOR PASS` and stopped at line 30.

SimCoupe 1.2.17's default fast tape trap treats a type-0 block as the
17-byte header used by Spectrum TAP files. A SAM BASIC tape has an 80-byte
header, so this shortcut does not pass the complete SAM header to the ROM. For
the runtime check, the temporary SimCoupe build was adjusted to preserve the
ROM's 80-byte request for SAM headers and only apply the 17-byte shortcut when
the requested header length is 17. This was a test-only emulator change; no
emulator source or firmware is included in this project.

The tape image's 80-byte SAM header and both checksummed tape blocks matched the
SAM technical manual. No converter change was needed. The compatibility issue
is in SimCoupe's fast-loading shortcut, not in the generated file structure.
