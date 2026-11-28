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
cassette checks also load generated WAV samples directly on the stock CPC 464,
using single- and two-block programs at 8000, 22050, 44100 and 48000 Hz with
both normal and inverted audio. CDT checks remain separate. Neither proves
analogue playback on physical hardware; no real-machine WAV verification is
claimed. WAV loading through 664/6128 ROMs is not covered by this check.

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
OS, BASIC and AMSDOS ROM images from
[chips-test](https://github.com/floooh/chips-test/tree/66e33887371ef7b2e4daa21e8e0902f676d0b72a/examples/roms).
The original 664 OS/BASIC come from the combined `rom/cpc664.rom` in
[Caprice32](https://github.com/ColinPitrat/caprice32/tree/5fb4644f79ab53b04b36d3492f5c766684d8ecef/rom)
at commit `5fb4644f79ab53b04b36d3492f5c766684d8ecef`, split at 16 KB into
OS and BASIC. Caprice32 supplies ROMs here, **not** the emulator core.
The runner checks each ROM's SHA-256 before use. It observes characters sent
to firmware `TXT OUTPUT`; it does not replace BASIC, the disk-loading
firmware, or CPU instructions.

- **CPC 6128 disk and cassette:** original 6128 OS and Locomotive BASIC 1.1,
  with AMSDOS and the chips 128 KB 6128 hardware core. Cassette checks retain
  AMSDOS, insert no disk, and select `|TAPE` before loading.
- **CPC 664 cassette:** original 664 OS and Locomotive BASIC 1.1, with AMSDOS,
  using a **test-only 664 hardware variant** of the pinned chips core.
  Upstream chips has no 664 model. `tests/cpc_core.py` adds a distinct model,
  ROM descriptor and initialization, with the shared Z80/PPI/PSG/CRTC/gate
  array/FDC devices, fixed 64 KB RAM mapping and AMSDOS at upper ROM 7.
  All eight RAM-select configurations are checked to map only the first
  four 16 KB banks; OS/BASIC/AMSDOS mappings are checked before boot.
  The shared core still allocates 128 KB of storage internally, but the extra
  banks cannot be selected by the 664 CPU. No disk is inserted; the runner
  selects `|TAPE`. This is a 664-ROM digital cassette compatibility check,
  not independently certified cycle-accurate 664 hardware or a 664 disk test.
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
  The WAV deck instead reads the exported RIFF file's unsigned 8-bit mono
  PCM data directly. It advances samples using a fractional clock at the
  header's sample rate, thresholds samples at 128 and supplies the resulting
  transitions to PB7. It preserves the sample clock when the motor stops,
  skips RIFF metadata/padding, and never derives timings from CDT.
  This verifies ROM-driven digital cassette loading, not physical analogue
  tape circuitry, cassette motor timing accuracy, or a real recorder.

The same PB7 pulse-deck connection and PC4 motor gating are used for all
three cassette models. ROMs, CPU execution and cassette-manager instructions
are unchanged. The 664 uses the same AMSDOS image as the 6128; it is
byte-identical to `rom/amsdos.rom` in the pinned Caprice32 source.
ROM SHA-256 values (also pinned in the runner):

| ROM | SHA-256 |
| --- | --- |
| 664 combined OS/BASIC | `1fcb20cf169f170774bf94954db9372c95edd038a5cb8e5199774552b93f8747` |
| 664 OS, first 16 KB | `07f854d62530fe4348c20853d0fc045f2394297886414d5aa5c6ed8cd3cfa8a5` |
| 664 BASIC, second 16 KB | `bc3828a25dd8c528d2b000d6b9b3625dc9a152797552c484dcca372d8d03bc7a` |
| 6128 OS | `ce133ea170940147f6c73d6c9f9e7a05be81fc8ff9aae8386011c47e593852bf` |
| 6128 BASIC | `58503070d553d7152a2dbce40976418281a8bf1f4a5a7ede75269f2e39275977` |
| AMSDOS (664/6128) | `ea65e0fb44ee93ede4b6c507509b7e5ddf497fb7155023bea91ef229469fa04d` |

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
For cassette checks it types `|TAPE` on the 664/6128, then `RUN""`,
acknowledges the PLAY prompt, and
plays the actual exported CDT waveform (or exported WAV samples for the
464 audio cases). It observes the program's success
message followed by `Ready`, just as in the disk checks. It additionally
requires execution of the original firmware's `CAS IN OPEN` (`&BC77`) and
`CAS IN DIRECT` (`&BC83`) entries and consumption of cassette pulse data or
WAV samples with detected transitions.

### WAV container checks

Run just the RIFF/PCM container regressions (also included in the full command):

```sh
python3 tests/cpc-emulator.py --wav-containers
```

The C runner's `--check-wav-container FILE` mode uses the same WAV parser as
original-ROM playback, without booting firmware or decoding cassette records.
Generated fixtures check truncated headers and chunk payloads, inconsistent
RIFF/chunk lengths, missing or duplicate `fmt `/`data` chunks, unsupported
PCM fields, sample-rate limits, and missing odd-length padding. Invalid inputs
must return exit status 2 with a diagnostic and no playback output; signals,
timeouts, and silent acceptance fail the test.

Valid cases compare every extracted PCM byte and every thresholded sample
played through the sample deck. They include single-sample audio, even/odd
data lengths, padded format extensions, and metadata before and after audio,
so metadata and pad bytes cannot silently become samples. Generated fixtures
stay in `generated-artifacts/cpc-emulator/wav-container-*.wav`.
These checks do not exercise damaged cassette records, CRC rejection, or
completion of a BASIC program.

### Damaged cassette checks

Run just the negative cassette checks (also included in the full command):

```sh
python3 tests/cpc-emulator.py --damaged-tapes
```

These are separate from valid single-/multi-block loads and WAV playback.
For each original 464, 664 and 6128 ROM set, a two-block control must first
execute an early `DAMAGED PROGRAM START` line and a final
`DAMAGED PROGRAM END` line beyond 2 KB. The negative cases then flip just
one CRC bit in the first header, first data record, or second data record,
or interrupt the CDT-derived pulse deck mid-header, mid-first-data, or
mid-second-data. Truncated decks stop halfway through a pulse; their retained
CDT is the intact source, not an invalid container rejected by the host parser.
CRC variants retain the mutated CDT as well as the played pulses.

Neither executable marker may appear. The runner observes the unmodified
firmware's cassette call/return boundaries and carry flag: it requires either
a failed call or an outstanding loader call with the motor on after all
pulses have ended. A successful `CAS IN DIRECT` return is a failure, even
without the final sentinel. Each run has a pulse-duration-based emulation
budget plus 15 seconds for retries, capped at 180 seconds, and a separate
60-second host timeout. Negative mode is also fed the intact control and
must reject it on its first executable marker.

Evidence stays in `generated-artifacts/cpc-emulator/` as
`<model>-cassette-damaged-<case>.txt`, `.cdt` and `.pulses`, with separate
`damage-control` and `damaged-oracle-control` transcripts. Diagnostics record
the budget, final CPU address, cassette-call outcomes and pulse consumption;
partial output is retained on host timeout. A quiet transcript alone cannot
pass. These digital tests do not verify analogue tape playback or recovery
after supplying a replacement tape.

### Named cassette selection

The full emulator check also plays two differently named, actual `-cdt` exports
on each original-ROM model (464, 664 and 6128). It types `RUN"name"` to skip
the first program and execute the second, using `|TAPE` first when AMSDOS is
present. Cases cover an uppercased output basename and a truncated 16-character
name whose decoy differs only at character 16. The exported headers are checked
before conversion to pulses; the ROM itself performs filename selection.

Each case also selects the decoy explicitly and through `RUN""` on the same
deck. These controls must execute only the first program. All runs require the
selected program's runtime-built marker followed by `Ready`, reject the other
program's marker, and check that the same transcript cannot pass for the other
program. Run only these checks with:

```sh
python3 tests/cpc-emulator.py --cassette-names
```

Exported images, combined decks, pulses and transcripts remain under
`generated-artifacts/cpc-emulator/<model>-cassette-name-<case>/`.
These are digital pulse tests, not physical cassette playback checks.

### Programs and observed results

Five execution cases also run under both the original 464 BASIC 1.0 and
6128 BASIC 1.1 ROMs, using only the independent single-file fixture transport:

- Decimal constants across compact, byte and signed-word boundaries, negative
  values, hexadecimal/binary constants, floating point and exponent notation,
  plus arithmetic precedence.
- Implicit and `LET` assignments, reassignment, and integer/real/string suffixes.
- Ascending, descending `STEP` and nested `FOR`/`NEXT` loops.
- Forward/backward `GOTO`, conditional branches and nested `GOSUB`/`RETURN`.
- Numeric/string `DATA` and `READ`, sequential reads, and plain/targeted `RESTORE`.

The runner compares every printed result, in order, to hand-calculated answers,
then requires `Ready` after the final result. Only numeric padding and line-ending
conventions are ignored. Missing, extra or incorrect results fail even if the
program prints its final marker. These checks do not use the DSK exporter.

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
| Stock CPC 464 single-block WAV, 8000/22050/44100/48000 Hz, normal/inverted | Printed `WAV AUDIO OK`, returned to `Ready` |
| Stock CPC 464 two-block WAV, same rates and polarities | Printed `WAV END OK` from the second block, returned to `Ready` |
| CPC 664 single-block CDT | Printed `CASSETTE OK`, returned to `Ready` |
| CPC 664 multi-block CDT | Printed `TAPE END OK` from the second block, returned to `Ready` |
| CPC 6128 single-block CDT | Printed `CASSETTE OK`, returned to `Ready` |
| CPC 6128 multi-block CDT | Printed `TAPE END OK` from the second block, returned to `Ready` |
| CPC 664 BASIC 1.1 single-/multi-block CDT | Executed `FRAME`, printed `TAPE BASIC 1.1 OK` / `TAPE BASIC 1.1 END OK`, returned to `Ready` |
| CPC 6128 BASIC 1.1 single-/multi-block CDT | Executed `FRAME`, printed `TAPE BASIC 1.1 OK` / `TAPE BASIC 1.1 END OK`, returned to `Ready` |
| CPC 464 exported DSK | Printed `CPC EMULATOR OK`, returned to `Ready` |
| CPC 6128 exported DSK | Printed `CPC EMULATOR OK`, returned to `Ready` |
| CPC 464 with disk expansion / CPC 6128, lowercase, punctuation and long DSK basenames | Loaded normalized AMSDOS names, printed final `DISK NAME OK`, returned to `Ready` |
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
The cassette transcripts are `<model>-cassette-smoke.txt` and
`<model>-cassette-multi-block.txt` for 464, 664 and 6128, plus
`<model>-cassette-basic11.txt` and `<model>-cassette-multi-block-basic11.txt`
for 664 and 6128. Matching CDT images and pulse streams are retained.
The WAV transcripts and original audio are
`464-cassette-wav-<smoke|multi-block>-wav-<rate>-<normal|inverted>.txt`
and `.wav`. Each WAV transcript records the parsed sample rate, samples
consumed and detected edge count in addition to the ROM-call observations.
Each source is converted separately using its matching CPC profile.
Single-block fixtures must fit 2 KB; two-block fixtures use 15 numbered
200-character `REM` lines with the executable sentinel beyond the first
2 KB. The BASIC 1.1 large fixture executes `FRAME` in the second block.
The runner checks the actual raw payload length and sentinel position, rather
than inferring the block count from source size.
Cassette runs allow up to 180 emulated seconds
and retain the 60-second wall-clock timeout per invocation.

To inspect the same fixtures in a graphical emulator with AMSDOS support,
select the corresponding ROM/model (enable a disk expansion for a 464),
insert one of the generated `.dsk` files in drive A, and enter:

```basic
RUN"TEST.BAS"
```

For the filename fixtures, use `HELLO.BAS` (`hello.dsk`),
`GO!-1.BAS` (`go!-1.dsk`), or
`LONGFILE.BAS` (`longfilename.dsk`) instead. These names are fixed expectations
for the existing uppercase, allowed punctuation and eight-character
truncation rules; the original ROM performs the file lookup and execution.

Expect the same messages as in the table. CPC 664 disk loading, independently
validated cycle-accurate 664 hardware, physical cassette playback, near-limit programs in ROM, and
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
