# Amstrad CPC BASIC output

`-m CPC464`, `-m CPC664`, and `-m CPC6128` select classic CPC profiles.
The CPC 464 profile uses Locomotive BASIC 1.0; the CPC 664 and 6128 profiles
use BASIC 1.1. CPC+ models are not separate targets in this release.

BATOCO writes one tokenized `.BAS` program per conversion. By default, the
tokenized program is preceded by a 128-byte AMSDOS header with the BASIC file
type, output filename, program length, standard BASIC load address (`&0170`),
and header checksum. The resulting file can be added to a CPC disk image.
`-r` writes only the headerless tokenized program data; that form is not a
complete AMSDOS disk file. Cassette/CDT images are not created.

## Ready-to-mount disk output

```sh
php batoco.php input.bas -m CPC6128 -dsk -o demo.dsk
```

`-dsk` opts in to one standard DATA-format DSK image containing `DEMO.BAS`
with the same AMSDOS header and tokenized bytes as ordinary `.BAS` output.
It does not write a separate `.bas` file or modify an existing one. Ordinary
conversion without `-dsk`, including `-r`, is unchanged.
All three CPC profiles support this mode; a CPC 464 needs a disk expansion
and AMSDOS, rather than its stock cassette-only hardware.

Mount the image in drive A, then type:

```basic
CAT
RUN"DEMO.BAS"
```

The image uses 40 tracks, one side, nine 512-byte sectors (`&C1`–`&C9`) per
track, 1 KB allocation blocks and a 2 KB directory. Files spanning 16 KB
CP/M extents use multiple directory entries. The existing 48 KB tokenized
program limit still applies. There is no boot sector or automatic execution.

The output extension is replaced with `.dsk`; omitting `-o` produces
`out.dsk`. The internal name follows the existing AMSDOS filename rule:
uppercase the output basename, replace unsupported characters with `_`,
truncate to eight characters, and append `.BAS`. Directory and AMSDOS
header names match. `-n` does not set CPC filenames, and `-dn` remains C64-only.
For web conversion, use `input=input.bas&m=CPC6128&dsk=on&o=demo.dsk`.
`-dsk` is CPC-only and cannot be combined with `-r`, `-d`, `-w`, `-z`, or `-3`.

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

The runner mounts the converter's actual `-dsk` output for both models,
types `RUN"TEST.BAS"`, and lets the emulated Z80 and original ROMs load and
execute it. The separate AMSDOS and headerless-import checks retain an
independent, small single-file DATA-format DSK fixture builder.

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
| CPC 464 exported DSK | Printed `CPC EMULATOR OK`, returned to `Ready` |
| CPC 6128 exported DSK | Printed `CPC EMULATOR OK`, returned to `Ready` |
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
`6128-basic11.txt`, `464-basic11-rejected.txt`, `464-exported-dsk.txt`, and
`6128-exported-dsk.txt` in the generated directory.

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
