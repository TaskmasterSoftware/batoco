# Amstrad CPC BASIC output

`-m CPC464`, `-m CPC664`, and `-m CPC6128` select classic CPC profiles.
The CPC 464 profile uses Locomotive BASIC 1.0; the CPC 664 and 6128 profiles
use BASIC 1.1. CPC+ models are not separate targets in this release.

BATOCO writes one tokenized `.BAS` program per conversion. By default, the
tokenized program is preceded by a 128-byte AMSDOS header with the BASIC file
type, output filename, program length, standard BASIC load address (`&0170`),
and header checksum. The resulting file can be added to a CPC disk image.
`-r` writes only the headerless tokenized program data; that form is not a
complete AMSDOS disk file. Use `-cdt` for a native cassette image or `-w` for
playable native cassette WAV audio instead.

## Stock CPC 464 cassette output

```sh
php batoco.php input.bas -m CPC464 -cdt -o demo.cdt
```

This writes **one** CDT cassette image, with no separate BAS or DSK file.
It loads using the cassette routines in the original OS/BASIC ROMs; a stock
cassette-only 464 needs neither AMSDOS nor a disk expansion. Existing BAS,
raw (`-r`) and DSK output remain unchanged. All three CPC profiles support
`-cdt`; the selected profile still controls the BASIC dialect.

Insert the CDT into an emulator's cassette deck, rewind, then enter:

```basic
RUN""
```

Start playback and press a key at `Press PLAY then any key:`. Alternatively,
`LOAD""` loads without running; type `RUN` afterward. To request this example
by name use `RUN"DEMO"`. On a CPC 664/6128 or disk-expanded 464 enter `|TAPE`
first so the ROM uses cassette rather than disk. For real hardware, use the
WAV mode described below rather than playing the CDT file in an audio player.

The output extension is replaced with `.cdt`, defaulting to `out.cdt`.
The internal cassette filename is the output basename uppercased, with
characters other than `A`–`Z`, `0`–`9`, `_` and `-` replaced by `_`, truncated
to 16 characters and null-padded. There is no `.BAS` suffix in the cassette
name. This differs from AMSDOS's eight-character basename plus extension.
`-n` does not override CPC names. Merely naming an output `.cdt` does not
enable this mode.

For web conversion, use `input=input.bas&m=CPC464&cdt=on&o=demo.cdt`.
`-cdt` is CPC-only and cannot be combined with `-r`, `-dsk`, `-d`, `-w`,
`-z`, `-3`, or C64 disk names (`-dn`). The existing CPC restrictions on
REM parsing (`-f`), Commodore case swapping (`-cs`) and variable directives
also apply. Incompatible combinations fail before writing output.

### Physical WAV playback

```sh
php batoco.php input.bas -m CPC464 -w -o demo.wav
# Optional: choose a rate and reverse signal polarity
php batoco.php input.bas -m CPC464 -w -wr 48000 -wi -o demo.wav
```

All three CPC profiles support `-w`. Web conversion uses
`input=input.bas&m=CPC464&w=on&wr=44100&o=demo.wav`; add `wi=on` for inversion.
This produces **only one WAV**, not BAS, DSK or CDT sidecars. The output
extension is replaced with `.wav` (default `out.wav`); the internal tape name
follows the same 16-character basename rules as CDT. An extension alone
does not select audio, and `-n` does not override the name.

The file is standard uncompressed **unsigned 8-bit mono PCM**, default
**44100 samples/second**. `-wr` accepts integers from 8000 to 192000; 44100 or
48000 is recommended for playback. Low/high levels are 0/255, silence is 128;
`-wi` swaps only low and high. These digital sample levels do not specify an
electrical output voltage: the player, volume setting and interface determine
that. The same native cassette records, CRCs and timings feed both CDT and
WAV. Integer cumulative 3.5 MHz tick positions are rounded to the nearest
sample, avoiding timing drift across long files. There are two seconds of
initial silence. Each record's pause begins with 1 ms at the level opposite
the last pulse, then midpoint silence for the rest of the native pause
(1000 ms for headers, 2500 ms for data, including the final record).

`-w` cannot be combined with `-cdt`, raw (`-r`), DSK (`-dsk`), D64 (`-d`),
TZX (`-z`), +3DOS (`-3`), or C64 disk labels (`-dn`). CPC restrictions on
`-f`, `-cs` and variable directives still apply. Spectrum and other Sinclair
WAV output are unchanged.

1. Use a player with a headphone/line output and a suitable CPC interface.
   A stock CPC 464's built-in deck needs a compatible cassette adapter or
   an actual recorded cassette; it has no Spectrum-style EAR socket. The
   CPC 664/6128 needs an external recorder or a correctly wired compatible
   tape-input lead/interface. Follow its wiring instructions, including
   signal ground and any motor/remote-control requirements. Do not connect
   an amplified speaker output or wire directly into the machine internally.
2. For real tape, record the WAV at normal speed onto a good cassette using
   a suitable recorder. Disable noise reduction, automatic level adjustment
   where possible, and audio enhancement. Rewind the recording completely.
3. Disable player EQ, spatial audio, normalization, crossfades and system
   notification sounds. Use normal playback speed and moderate volume to
   start. Avoid Bluetooth audio and lossy conversion; use the original WAV
   over a wired connection. Digital full-scale pulses do not mean the
   player's volume must be at maximum.
4. On disk-equipped machines enter `|TAPE`, then enter `RUN""` (or `LOAD""`
   and later `RUN`). At `Press PLAY then any key:`, start the deck/player
   from the beginning and press a key. Keep the lead-in and all block pauses.
   An external player may not obey the CPC's motor signal; do not let it run
   past the opening pilot while the computer is still waiting for a key.
5. If loading fails, rewind and retry with a different volume. Check the
   cable/adapter and correct input, disable processing, and try `-wi`.
   Do not trim pauses or accelerate the audio. Test a short program first
   before recording a long one.

The sample/edge tests check WAV against the native CDT waveform, including
segment and block boundaries and the maximum program size. Original-ROM
cassette checks currently play CDT pulses, not WAV samples. Neither proves
analogue playback on physical hardware; no real-machine WAV verification is
claimed.

### Cassette encoding

CDT uses the TZX container signature `ZXTape!` followed by `1A`, version 1.20,
an initial two-second pause (block `20`), and turbo-speed data records (block
`11`). Durations are expressed in **3.5 MHz TZX ticks**, not CPC CPU cycles.
The approximately 1000-baud waveform uses 4096 pilot pulses of 2333 ticks,
two 1166-tick sync pulses, and two pulses per data bit: 1166 ticks for zero,
2333 for one. Bytes are most-significant-bit first, with eight valid bits in
the last byte. Pauses are 1000 ms after headers and 2500 ms after data.

The raw tokenized BASIC program, **without an AMSDOS header**, is split into
blocks of at most 2048 bytes. Each block has:

- A header record starting with sync byte `2C`, followed by the 64-byte
  firmware cassette header padded to 256 bytes, its CRC, and four `FF`
  trailer bytes.
- A data record starting with sync byte `16`, followed by 256-byte segments.
  The final segment is zero-padded; each segment has its own CRC. Four `FF`
  trailer bytes supply the required final 32 one bits.

Each CRC uses polynomial `1021`, seed `FFFF`, and a final complement. The
two CRC bytes are stored high byte first and cover all 256 bytes including
padding, but not the sync byte, other segments or trailer.

Header bytes 0–15 hold the filename, byte 16 the one-based block number,
byte 17 the last-block flag (`FF` only on the final block), and byte 18 the
unprotected BASIC file type (`00`). Little-endian words at 19–20 and 21–22
give the actual block length and load address (`0170` plus program offset).
Byte 23 is the first-block flag (`FF` only on block one); 24–25 give the
complete program length, and 26–27 the unused execution address (zero).
Remaining header bytes are zero. No empty extra block is emitted for exact
2048-byte multiples. The existing 48 KB tokenized program limit applies.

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
generated BASIC files, cassette images, pulse streams, and captured output are kept out of Git in
`generated-artifacts/cpc-emulator/`. A failing check exits nonzero.

### Emulator and models

The check uses the Z80/hardware emulator
[floooh/chips](https://github.com/floooh/chips) at commit
`7ef8776f637a6424ac615da64de6b968b06de791`, with the unmodified original
OS, BASIC and (for disk checks only) AMSDOS ROM images from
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
- **Stock CPC 464 cassette:** the actual 464 hardware core with only original
  464 OS and BASIC 1.0 ROMs. No AMSDOS ROM is supplied and no disk is inserted.
  The pinned core leaves cassette input unconnected, so the runner generates
  a test-only copy connecting PPI input PB7 to a pulse deck. The deck pauses
  when the ROM switches off the motor through PC4. The independent CDT player
  converts the export's 3.5 MHz pulse timings to 4 MHz CPC ticks; it does not
  decode BASIC or bypass loading, CRC checks, or firmware instructions.
  This verifies ROM-driven digital cassette loading, not physical analogue
  tape circuitry, cassette motor timing accuracy, or a real recorder.

The runner mounts the converter's actual `-dsk` output for both models,
types `RUN"TEST.BAS"`, and lets the emulated Z80 and original ROMs load and
execute it. The separate AMSDOS and headerless-import checks retain an
independent, small single-file DATA-format DSK fixture builder.
The multi-extent disk case exports 170 numbered `REM` lines containing 200
`X` characters each, followed by `1710 PRINT "DISK END OK"` and `1720 END`.
For each model, the runner checks that the tokenized payload exceeds 32 KB
but stays below 36 KB (leaving BASIC runtime workspace), that the sentinel
lies beyond 32 KB, and that the actual exported disk has three sequential
CP/M extents. The ROM must load and execute through the final extent and
return to `Ready`; the large image is not rebuilt by the fixture builder.
For cassette checks it types `RUN""`, acknowledges the PLAY prompt, and
plays the actual exported CDT waveform. It observes the program's success
message followed by `Ready`, just as in the disk checks.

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
| Stock CPC 464 single-block CDT | Printed `CASSETTE OK`, returned to `Ready` |
| Stock CPC 464 multi-block CDT | Loaded more than 2 KB, printed `TAPE END OK` from the final block, returned to `Ready` |
| CPC 464 exported DSK | Printed `CPC EMULATOR OK`, returned to `Ready` |
| CPC 6128 exported DSK | Printed `CPC EMULATOR OK`, returned to `Ready` |
| CPC 464 with disk expansion, three-extent exported DSK | Printed `DISK END OK` from the final extent, returned to `Ready` |
| CPC 6128 three-extent exported DSK | Printed `DISK END OK` from the final extent, returned to `Ready` |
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
The large-disk transcripts are `464-exported-dsk-multi-extent.txt` and
`6128-exported-dsk-multi-extent.txt`, with corresponding `.dsk` images.
Disk runs allow up to 30 emulated seconds for loading and execution.
The cassette transcripts are `464-cassette-smoke.txt` and
`464-cassette-multi-block.txt`. Cassette runs allow up to 180 emulated seconds
and retain the 60-second wall-clock timeout per invocation.

To inspect the same fixtures in a graphical emulator with AMSDOS support,
select the corresponding ROM/model (enable a disk expansion for a 464),
insert one of the generated `.dsk` files in drive A, and enter:

```basic
RUN"TEST.BAS"
```

Expect the same messages as in the table. CPC 664 hardware, cassette loading
on the 664/6128, physical cassette playback, near-limit programs in ROM, and
the full BASIC command set are outside this smoke test. Converter-only tests
independently inspect CDT structure, names, every segment CRC, flags, load
addresses, exact raw payload recovery, and 256/257/2048/2049/4096/49152-byte
boundaries for all relevant record shapes.

## References

- [CPCWiki: Locomotive BASIC technical information and token table](https://oldwiki.cpcwiki.eu/index.php/Technical_information_about_Locomotive_BASIC)
- [CPCWiki: AMSDOS header fields](https://www.cpcwiki.eu/index.php/AMSDOS_Header)
- [Original firmware manual: cassette records, CRCs and headers](https://github.com/Bread80/Soft968-Amstrad-Firmware-Manual/blob/main/md/8-The-Cassette-Manager.md)
- [CPC BASIC file format notes](https://cpcsdk.github.io/rust.cpclib/locomotive/format)
- [CPC program-file example and line-record walkthrough](https://github.com/issalig/cpc/blob/main/doc/cpcz80adventures.md#basic-internals)
