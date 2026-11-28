# Amstrad CPC BASIC output

`-m CPC464`, `-m CPC664`, and `-m CPC6128` select classic CPC profiles.
The CPC 464 profile uses Locomotive BASIC 1.0; the CPC 664 and 6128 profiles
use BASIC 1.1. CPC+ models are not separate targets in this release.

BATOCO writes one tokenized `.BAS` program per conversion. By default, the
tokenized program is preceded by a 128-byte AMSDOS header with the BASIC file
type, output filename, program length, standard BASIC load address (`&0170`),
and header checksum. The resulting file can be added to a CPC disk image.
`-r` writes only the headerless tokenized program data; that form is not a
complete AMSDOS disk file. DSK disk images and cassette/CDT images are not
created.

The program body uses CPC BASIC line records: a little-endian record length,
little-endian line number, tokenized line contents, a zero line terminator,
and a final zero-length record. BASIC keywords use the CPC token table;
extended functions use the `&FF` prefix. Integer and floating-point constants
and line-number references use the native CPC representations. Text strings,
`DATA`, and `REM` content stay literal. Lines must have strictly increasing
numbers from 1 to 65535 and are limited to 255 source characters. Input text is
restricted to 7-bit ASCII, and the generated program is limited to 48 KB.

The CPC 464 profile rejects BASIC 1.1-only keywords and functions (`FILL`,
`GRAPHICS`, `MASK`, `FRAME`, `CURSOR`, `DERR`, and `COPYCHR$`). `DEC$` is
tokenized for both versions; BASIC 1.0 has a ROM bug in that function.

## Repeatable emulator check

Run from the project root:

```sh
php tests/run.php
python3 tests/cpc-emulator.py
```

The second command requires PHP, Python 3.12 or newer, and a C11 compiler
(`cc`, or set `CC`). Its first run downloads the emulator source and original
CPC ROMs; subsequent runs use the local cache. Downloads have time limits,
compilation is limited to 120 seconds, and each emulator invocation is limited
to 60 seconds. All downloaded files, compiled binaries, temporary disk images,
generated BASIC files, and captured output are kept out of Git in
`generated-artifacts/cpc-emulator/`. A failing check exits nonzero.

### Emulator and models

The check uses the Z80/hardware emulator
[floooh/chips](https://github.com/floooh/chips) at commit
`7ef8776f637a6424ac615da64de6b968b06de791`, with the unmodified original
OS, BASIC and AMSDOS ROM images from
[chips-test](https://github.com/floooh/chips-test/tree/66e33887371ef7b2e4daa21e8e0902f676d0b72a/examples/roms).
The runner checks each ROM's SHA-256 before use. It observes characters sent
to firmware `TXT OUTPUT`; it does not replace BASIC, the disk-loading
firmware, or CPU instructions.

- **CPC 6128:** original 6128 OS and Locomotive BASIC 1.1, with AMSDOS.
- **CPC 464 with a disk expansion:** original 464 OS and Locomotive BASIC 1.0,
  with AMSDOS. The chips 6128 hardware core supplies the disk controller and
  expansion-ROM selection, which its bare 464 core does not provide. This is
  a 464-ROM/disk-expansion compatibility check, not a cycle-accurate validation
  of a stock cassette-only 464 or a physical DDI-1.

The runner makes a small, single-file DATA-format DSK **test fixture** around
each generated file, mounts it, types `RUN"TEST.BAS"`, and lets the emulated
Z80 and original ROMs load and execute it. This fixture builder is not a
user-facing DSK export feature.

### Programs and observed results

The main program is generated separately with `-m CPC464` and `-m CPC6128`,
both with and without `-r`:

```basic
10 MODE 1
20 PRINT "CPC EMULATOR OK"
30 END
```

Headerless `-r` output is **not directly loadable as an AMSDOS BASIC file**.
For that case only, the runner prefixes the matching headered conversion's
128-byte header to the actual raw output, without changing any raw bytes.
It also checks that those bytes exactly match the headered file's payload.
This verifies that the headerless program runs when imported with a suitable
file-type/length header; it does not claim `LOAD` accepts a naked token stream.

The version-specific program is:

```basic
10 FRAME
20 PRINT "BASIC 1.1 OK"
30 END
```

Verified in the headless emulator:

| Check | Result |
| --- | --- |
| CPC 464 headered file | Printed `CPC EMULATOR OK`, returned to `Ready` |
| CPC 464 headerless import | Printed `CPC EMULATOR OK`, returned to `Ready` |
| CPC 6128 headered file | Printed `CPC EMULATOR OK`, returned to `Ready` |
| CPC 6128 headerless import | Printed `CPC EMULATOR OK`, returned to `Ready` |
| CPC 6128 `FRAME` | Printed `BASIC 1.1 OK`, returned to `Ready` |
| CPC 464 conversion of `FRAME` | Rejected with exit status 2; no output file |
| CPC 464 ROM running the 6128 `FRAME` file | Reported `Syntax error in 10`; did not print the success message |

Each emulator run also checks the boot banner for the expected BASIC version.
Successful cases must reach `Ready` **after** the success message; conversion
alone, a matching binary payload, or a boot prompt cannot pass the test.
The unsupported-token run stops when the expected syntax error appears.
Individual transcripts are saved as `464-amsdos.txt`,
`464-headerless-import.txt`, `6128-amsdos.txt`, `6128-headerless-import.txt`,
`6128-basic11.txt`, and `464-basic11-rejected.txt` in the generated directory.

To inspect the same fixtures in a graphical emulator with AMSDOS support,
select the corresponding ROM/model (enable a disk expansion for a 464),
insert one of the generated `.dsk` files in drive A, and enter:

```basic
RUN"TEST.BAS"
```

Expect the same messages as in the table. Cassette transport, CPC 664 hardware,
large programs, and the full BASIC command set are outside this smoke test.

## References

- [CPCWiki: Locomotive BASIC technical information and token table](https://oldwiki.cpcwiki.eu/index.php/Technical_information_about_Locomotive_BASIC)
- [CPCWiki: AMSDOS header fields](https://www.cpcwiki.eu/index.php/AMSDOS_Header)
- [CPC BASIC file format notes](https://cpcsdk.github.io/rust.cpclib/locomotive/format)
- [CPC program-file example and line-record walkthrough](https://github.com/issalig/cpc/blob/main/doc/cpcz80adventures.md#basic-internals)
