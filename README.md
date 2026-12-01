# BATOCO

**Ba**sic **To** **Co**de is a PHP converter for classic BASIC computers. It is
inspired by `zmakebas` and supports multiple Sinclair-family formats, several
Commodore BASIC dialects, BBC BASIC I/II/IV, Acorn Atom BASIC, Apple I Woz
BASIC's documented subset, Apple II Integer BASIC and Applesoft BASIC, Amstrad CPC Locomotive BASIC,
MSX BASIC 1.0/2.0, Atari BASIC Revisions A, B, and C, Oric Extended BASIC
1.0/1.1, SAM Coupé BASIC, TRS-80 Model I Level II BASIC, Tandy Color Computer
1/2 BASIC, and Dragon 32/64 BASIC.

## Requirements

- PHP CLI. The project has been checked with PHP 8.2.

## Command-line use

```sh
php batoco.php input.bas [options]
```

The input file comes first. Use `-m` to select a machine:

`SPECTRUM`, `SPECTRUM16K`, `TIMEX`, `PLUS3`, `NEXT`, `SAM`, `TRS80`, `COCO1`, `COCO2`, `DRAGON32`, `DRAGON64`, `ZX80`, `ZX81`, `LAMBDA1`, `LAMBDA2`,
`NF300`, `C64`, `VIC20`, `PET`, `CBM`, `PLUS4`, `C128`, `BBCMODELA`, `BBCMICRO`,
`BBCMASTER`, `ELECTRON`, `CPC464`, `CPC664`, `CPC6128`, `MSX1`, `MSX2`,
`ATARIBASICA`, `ATARIBASICB`, `ATARIBASICC`, `ATARI400`, `ATARI800`,
`ATARI600XL`, `ATARI800XLB`, `ATARI800XLC`, `ATARI65XE`, `ATARI130XE`,
`ATARI800XE`, `ATARIXEGS`, `ACORNATOM`, `ORIC1`, `ATMOS`, `APPLE1`, `APPLE2`,
`APPLE2PLUS`, `APPLE2E`, `APPLE2C`, or `APPLE2GS`.
`MSX` selects MSX1. `VIC-20`,
`PLUS/4`, `BBC`, `BBC Model A`, `BBC Micro`, `BBC Master`, `Master 128`,
`Acorn Electron`, `Apple I`, `Apple-1`, `Apple II`, `Apple II Plus`, `TRS-80`,
`Apple IIe`, `Apple IIc`, `Apple IIgs`, `Acorn Atom`, `Atom`, `Oric-1`, `Oric`, and the CPC
model numbers `464`, `664`,
and `6128` are also accepted. `TRS-80 Model I` is accepted as a machine alias.
`CoCo` selects the Color Computer 2 profile; `Tandy Color Computer 1/2` and
`Dragon 32/64` are also accepted.

`SPECTRUM` keeps the existing 48K-compatible profile. `SPECTRUM16K` (also
accepted as `Spectrum 16K`) uses the same BASIC tokens and tape formats but
rejects a program and preloaded variables over 9,013 bytes. This limit does
not predict runtime variable or stack use.

`NEXT` creates native NextBASIC `.BAS` files for NextZXOS, with the standard
128-byte +3DOS header. The default output is `out.bas`; Next-specific keywords
use the dedicated Spectrum NEXT token table. Add `-t` (`t=on` in web mode) to
select a standard Spectrum `.TAP` cassette image instead; this writes the
tokenized BASIC program in standard Spectrum TAP header/data blocks and defaults
to `out.tap`. The `.BAS` output remains the default. NEXT WAV output is currently
rejected because compatibility of the existing Spectrum tape-audio path with
NextBASIC has not been verified.

`SAM` targets stock SAM Coupé BASIC. It creates both a SAM-format `.TAP` tape
image and a SAMDOS/MGT `.DSK` data disk containing one BASIC program. The
default pair is `out.tap` and `out.dsk`; the output basename becomes the SAMDOS
filename unless `-n` is supplied (maximum 10 printable ASCII characters). The
disk is not bootable: start SAMDOS separately, then load the program from the
disk. `-a` stores an auto-run line in both file headers. Preloaded variables,
WAV, and raw program output are not supported in this first stage.

The token table and file structures follow the
[SAM Coupé technical manual](https://github.com/stefandrissen/sam-coupe-technical-manual)
and the [MGT filesystem reference](https://sinclair.wiki.zxnet.co.uk/wiki/MGT_filesystem).

`TRS80` (also `TRS-80 Model I`) targets Model I Level II BASIC. It always
creates an editable ASCII `.bas` listing, a tokenized `.cas` tape image, and a
500-baud `.wav` recording; `-n` sets the one-character cassette name (default
`A`). The WAV uses the Model I pulse encoding and includes a short sync-to-data
pause. The cassette program starts at the Level II text-memory address `$4309`.
The profile does not create disk images or emulate other TRS-80 models yet.
See [TRS-80 output and format notes](documentation/TRS-80-support.md).

`COCO1` and `COCO2` target Tandy Color BASIC; `DRAGON32` and `DRAGON64` target
the corresponding Dragon BASIC. Each profile creates an editable ASCII `.bas`
listing, a standard `.cas` cassette image, and a `.wav` recording. CoCo and
Dragon use different token tables, so the converter selects the machine's
tokens rather than treating them as interchangeable. `-n` sets the cassette
name (up to eight printable ASCII characters); otherwise the output basename
is used. The tape image contains 128-byte leaders, a BASIC namefile block,
data blocks of up to 255 bytes, and an end-of-file block. WAV output inserts
the half-second pause between the namefile and program data and uses the
1200/2400 Hz cassette tones. The default BASIC program area starts at `$1E00`
and is limited to the first 32 KB. CoCo 3, disk-only BASIC commands, and
machine-specific RAM-size profiles are not included in this first stage.
See [CoCo and Dragon output and format notes](documentation/CoCo-Dragon-support.md).

Examples:

```sh
# Create a Spectrum TAP file
php batoco.php input.bas -m SPECTRUM -n DEMO -o demo.tap

# Create a native Spectrum NEXT BASIC file
php batoco.php input.bas -m NEXT -o demo-next.bas

# Create a standard Spectrum TAP cassette image for Spectrum NEXT
php batoco.php input.bas -m NEXT -t -n DEMO -o demo-next.tap

# Create SAM Coupé tape and SAMDOS disk files
php batoco.php input.bas -m SAM -o demo.tap

# Create TRS-80 Model I Level II BASIC tape and audio
php batoco.php input.bas -m TRS80 -n D -o demo.cas

# Create Color Computer 2 cassette and audio files
php batoco.php input.bas -m COCO2 -n DEMO -o demo.cas

# Create Dragon 32 cassette and audio files
php batoco.php input.bas -m DRAGON32 -n DEMO -o demo.cas

# Create a Commodore 64 PRG file
php batoco.php input.bas -m C64 -o demo.prg

# Create files for other Commodore BASIC versions
php batoco.php input.bas -m VIC20 -o demo-vic20.prg
php batoco.php input.bas -m PET -o demo-pet.prg
php batoco.php input.bas -m CBM -o demo-cbm.prg
php batoco.php input.bas -m PLUS4 -o demo-plus4.prg
php batoco.php input.bas -m C128 -o demo-c128.prg

# Put the C64 program in a D64 disk image (creates demo.d64)
php batoco.php input.bas -m C64 -d -o demo.prg

# Create a tokenized BBC BASIC file and UEF tape image
php batoco.php input.bas -m BBCMICRO -o demo.bbc

# Create an Acorn Atom BASIC memory file and UEF cassette image
php batoco.php input.bas -m ACORNATOM -n DEMO -o demo.bin

# Create an Apple I BASIC workspace and ACI WAV recording
php batoco.php input.bas -m APPLE1 -o demo.bas

# Create Apple II Integer BASIC, cassette WAV, and DOS 3.3 data disk
php batoco.php input.bas -m APPLE2 -o demo.bas

# Create Applesoft BASIC files for Apple II Plus, IIe, or IIc
php batoco.php input.bas -m APPLE2E -o demo-applesoft.bas

# Create a tokenized CPC BASIC file with an AMSDOS header
php batoco.php input.bas -m CPC6128 -o demo-cpc.bas

# Create a ready-to-mount CPC disk containing DEMO.BAS
php batoco.php input.bas -m CPC6128 -dsk -o demo.dsk

# Create a cassette image for a stock CPC 464 (no AMSDOS required)
php batoco.php input.bas -m CPC464 -cdt -o demo.cdt

# Create tokenized MSX1 BASIC and a cassette image
php batoco.php input.bas -m MSX1 -o demo.bas

# Create MSX2 BASIC and use a six-character cassette filename
php batoco.php input.bas -m MSX2 -n DEMO -o demo-msx2.bas

# Create Atari BASIC Rev. A files for an Atari 400/800
php batoco.php input.bas -m ATARI400 -o demo-atari.bas

# Select a specific BASIC ROM revision
php batoco.php input.bas -m ATARIBASICC -o demo-atari-c.bas

# Create a native Oric Atmos cassette image
php batoco.php input.bas -m ATMOS -n DEMO -o demo-oric.tap

# Create audio for a real CPC cassette machine (no CDT conversion needed)
php batoco.php input.bas -m CPC464 -w -o demo.wav
```

BBC output always creates both `demo.bbc` (tokenized BASIC) and `demo.uef`
(Acorn cassette tape image). Use `-n` to set the filename stored inside the
UEF image; otherwise the output name is used.

Acorn Atom output creates both a plain-memory `.bin` program and an Atom-format
`.uef` cassette image. The program data starts at `$2900`; the UEF stores the
selected cassette name (up to 13 printable ASCII characters) and uses the
Atom's 300-baud cassette encoding. Atom BASIC lines are stored as source text,
not keyword-token bytes. See
[Acorn Atom output and format notes](documentation/Acorn-Atom-support.md).

CPC output creates one tokenized `.bas` file with an AMSDOS header. Use `-r`
for the headerless tokenized program data, or `-dsk` for a ready-to-mount
disk image instead. Mount `demo.dsk` in drive A and enter `RUN"DEMO.BAS"`.
Use `-cdt` for a native cassette image: mount `demo.cdt`, type `RUN""`,
start tape playback and press a key when prompted.

MSX output always creates both a tokenized `.bas` file and a decoded-byte
`.cas` cassette image. MSX1 uses BASIC 1.0 and MSX2 uses BASIC 2.0. The
cassette name defaults to the output basename and is limited to six characters;
`-n` overrides it. Mount the CAS image, enter `CLOAD"DEMO"` using its internal
name, then type `RUN`. The CAS file is an emulator cassette image, not a
waveform recording. See [MSX output and format notes](documentation/MSX-support.md).

Apple I output always creates both a raw 2 KB BASIC workspace `.bas` file and
an Apple Cassette Interface `.wav` recording. The WAV contains the low-memory
housekeeping range and the complete `$0800–$0FFF` BASIC workspace. After loading
both ACI ranges, enter `E2B3R` to warm-start BASIC, then type `RUN`. The initial
implementation supports a documented subset of Woz BASIC and rejects other
syntax rather than emitting an unverified tape. See
[Apple I output and format notes](documentation/Apple-I-support.md).

`APPLE2` writes Integer BASIC. `APPLE2PLUS`, `APPLE2E`, `APPLE2C`, and
`APPLE2GS` write Applesoft BASIC. Apple II Plus and IIe outputs include a
cassette `.wav`; IIc and IIgs do not have built-in cassette inputs, so their
default outputs are `.bas` and `.dsk`. Apple II `.dsk` files are non-bootable
DOS 3.3 data disks; boot DOS 3.3 from another disk first. For Apple IIgs, use
an output name ending in `.po` to create a ProDOS-order data disk instead
(for example `-m APPLE2GS -o program.po`); boot ProDOS from another disk first.
Each dialect currently supports a documented subset.
See the [Integer BASIC notes](documentation/Apple-II-support.md) and
[Applesoft notes](documentation/Apple-II-Applesoft-support.md).

## Oric profiles

| Machine option | Built-in BASIC | Default output |
| --- | --- | --- |
| `ORIC1` (or `ORIC`) | Extended BASIC 1.0 | Native Oric `.tap` cassette image |
| `ATMOS` | Extended BASIC 1.1 | Native Oric `.tap` cassette image |

Oric TAP files contain tokenized BASIC loaded at `$0501`, with an Oric tape
header and the selected cassette name (`-n`, up to 17 printable ASCII
characters; otherwise the output basename). The TAP header does not request
automatic execution; enter `RUN` after loading. Use `-r` for the headerless
tokenized program bytes. Atmos-only `STORE` and `RECALL` commands are rejected
for the Oric-1 profile. The model ROM versions and token differences follow the
[Oric Atmos Manual](https://www.defence-force.org/computing/oric/library/lib_manual_oric/files/manual_atmos.pdf)
and the OSDK [BASIC-to-TAP](https://osdk.org/index.php?page=documentation&subpage=bas2tap)
and [tape-header](https://osdk.org/index.php?page=documentation&subpage=header) references.

## Commodore profiles

| Machine option | BASIC dialect | Default PRG load address |
| --- | --- | --- |
| `C64` | BASIC 2.0 | `$0801` |
| `VIC20` | BASIC 2.0 | `$1001` (unexpanded VIC-20) |
| `PET` | PET BASIC 2.0 | `$0401` |
| `CBM` | PET/CBM BASIC 4.0 | `$0401` |
| `PLUS4` | BASIC 3.5 | `$1001` |
| `C128` | BASIC 7.0 | `$1C01` (standard text mode) |

The PET and CBM options make the ROM version explicit: `PET` targets BASIC 2.0
and `CBM` targets BASIC 4.0, as found on later PET/CBM 4000 and 8000 machines.
PET BASIC 1.0, CBM-II BASIC variants, and C128 bitmap-mode relocation are not
selected automatically. The VIC-20 address is for the unexpanded memory map;
expanded VIC-20 memory configurations are not configurable yet.

All profiles produce tokenized PRG files; `-r` omits only the two-byte load
address. `-cs` applies the PETSCII lowercase convention across Commodore
profiles. D64 creation (`-d`, `-dn`) remains C64-only.

The keyword tables follow VICE's PETCAT token reference:
[CBM BASIC token codes](http://ftp.zimmers.net/anonftp/pub/cbm/programming/cbm-basic-tokens.txt).
The default VIC-20 address varies with installed memory expansion; see
[VIC-20 BASIC line storage](https://techtinkering.com/articles/basic-line-storage-on-the-vic-20/).

For C64 disk images, `-n` sets the program name and `-dn` sets the disk name.
Names are limited to 16 characters. `-cs` changes the Commodore text case convention;
`-r` writes a raw program without the PRG load address. A D64 image requires a
PRG file and cannot be combined with `-r`.

Other common options include `-v` for verbose output, `-l` for labels, `-a` for
an autostart line, `-z` for Spectrum/Timex TZX output, and `-w` for WAV tape
output on supported Sinclair machines. `-t` is only for selecting Spectrum TAP
output from the NEXT profile; it cannot be combined with `-r` or `-3`.
NEXT tape output is standard `.TAP` only: `-z` and `-w` are rejected, and WAV
compatibility has not been verified. In web mode use `t=on` with `m=NEXT`.
Run `php batoco.php -h` for the complete option list.

## Web requests

The converter also accepts GET and POST requests. In web mode, the input must be
a plain file name with one of the supported text extensions (`txt`, `bas`,
`asc`, `lst`, or `zxb`) inside `WEB_INPUT_DIR`. Output names are restricted to a
plain file name inside `WEB_OUTPUT_DIR`. Both directories default to the
directory containing `batoco.php` and can be configured by defining the
constants before including the script.

## Regression checks

Run the self-contained regression checks with:

```sh
php tests/run.php
```

The checks generate files in a temporary directory and remove them afterward.
They cover representative Spectrum and Spectrum NEXT `.BAS` and `.TAP` outputs,
ZX81 and ZX80 outputs; Spectrum WAV output; tokenized PRG output for C64, VIC-20,
PET, CBM, Plus/4, and C128; SAM Coupé tape and SAMDOS disk images;
TRS-80 Model I Level II ASCII listings, tokenized CAS layout, and 500-baud WAV timing;
CoCo and Dragon BASIC token streams, CAS block checksums, and 1200/2400 Hz WAV timing;
MSX1/MSX2 tokenized BASIC and CAS headers, native number encodings, and
model-specific keyword checks;
representative BASIC 3.5 and BASIC 7.0 extension tokens; BBC BASIC II/IV
programs, UEF headers, CRCs, and multi-block files; C64 D64 output and invalid
options, including linked multi-sector files, track transitions, and oversized
PRG rejection; CPC model profiles, Locomotive BASIC versions, AMSDOS headers,
raw tokenized output, DSK layout, cassette headers, segment CRCs and block
boundaries; Oric-1/Atmos BASIC tokens, TAP headers, load addresses, raw output,
and profile-specific commands; and web mode input/output filename restrictions.

An optional original-ROM CPC integration check loads and runs generated files:

```sh
python3 tests/cpc-emulator.py
```

It requires a C compiler and downloads pinned emulator sources and ROMs on its
first run. See [CPC emulator checks](documentation/CPC-support.md#repeatable-emulator-check)
for requirements, model/import limitations, and expected results.

The C64 D64 integration check opens a generated multi-sector disk in VICE,
loads the named program through the C64's disk-loading path, runs it through
120 BASIC lines, and checks for a marker near the end. It also loads separate
small D64 fixtures to verify that `GOTO`, `IF...THEN`, and `FOR...NEXT` execute
and display the expected results:

```sh
python3 tests/c64-emulator.py
```

It requires VICE `x64sc` with the C64 and 1541 system ROMs available to VICE.
The Replit VICE package provides these; other systems may need a local VICE ROM
setup. ROMs are not copied into the repository. Generated disks and emulator
logs stay in the ignored `generated-artifacts/` directory.

The SAM Coupé emulator check boots SAMDOS in MAME, loads the generated data disk
from drive 2, runs the BASIC program, and checks a screen-color marker:

```sh
SAM_ROM_PATH=/path/to/rom31.z5 \
SAMDOS2_SBT_PATH=/path/to/samdos2.sbt \
python3 tests/sam-emulator.py
```

It requires MAME, PHP, the SAM ROM 3.1 image, and a SAMDOS 2.2 SBT boot file.
The ROM and DOS image are supplied locally and are not added to the repository.
The generated tape was also run in SimCoupe; its default fast tape trap needs a
workaround for SAM's 80-byte header. See
[the SAM emulator check](documentation/SAM-emulator-check.md) for results and
details.

Native Spectrum NEXT `.BAS` execution was checked in `zx_go` v1.13.3 with the
official System/Next 26.11a distribution (NextZXOS v2.10a). Both a common
Spectrum BASIC program and a Next-specific `MOD` program loaded through the
NextZXOS Browser, ran in NextBASIC, printed their expected output, and stopped
at line 20. See [the Spectrum NEXT execution check](documentation/Spectrum-NEXT-emulator-check.md)
for the tested samples and load/run procedure. This is emulator coverage, not
verification on physical hardware.

The Oric integration check builds a pinned, headless version of the
[Phosphoric emulator](https://github.com/benedictemarty/Phosphoric), creates TAP
files with `batoco.php` for both machine profiles, and checks the text screen
after BASIC runs them:

```sh
ORIC1_ROM_PATH=/path/to/basic10.rom \
ATMOS_ROM_PATH=/path/to/bas11_uk.rom \
python3 tests/oric-emulator.py
```

It requires Git, a C compiler, `make`, PHP, and legally obtained 16 KB Oric-1
BASIC 1.0 and stock Atmos BASIC 1.1 ROM images. Phosphoric source is fetched at
a pinned revision and built without SDL, so no display server is needed. ROMs
must be supplied locally and are never downloaded or copied into the
repository. The runner checks each ROM's boot banner in addition to its shared
entry signature, and checks the full stock Atmos ROM's SHA-1 against known
identities from [MAME's Oric ROM metadata](https://github.com/mamedev/mame/blob/master/src/mame/tangerine/oric.cpp).
An Atmos-family image does not count as BASIC 1.1 merely because it starts at
the expected address or contains a matching banner. Emulator sources, generated TAP
files, build outputs, and captured screens stay in the ignored
`generated-artifacts/oric-emulator/` directory.

Use `--model oric1` or `--model atmos` to run just one model with its
corresponding ROM variable. The default run requires both profiles. To keep the
modified-ROM result separate, optionally set `ATMOS_MODIFIED_ROM_PATH` to a
legally obtained modified Atmos image and run `--model atmos-modified`; when
that variable is set, the default run also checks it as an additional profile.
This profile requires the `Oric Ext.Basic 1.22uk` boot banner, while
`ATMOS_ROM_PATH` must identify stock BASIC 1.1 (`V1.1uk` or `V1.1`). The Oric-1 profile
requires `Oric Extended BASIC V1.0`. The entry signature identifies a ROM
family, not an exact revision; the boot-screen check requires both the Oric
and BASIC labels plus the exact version number. The test asserts the generated
program's output and return to `Ready` under each identified revision, and
saves the identity screen separately from the execution captures. The
previously supplied modified image identified itself as **Oric Ext.Basic
1.22uk**, displayed `ATMOS EMULATOR PASS`, and returned to `Ready`; that result
is modified-ROM coverage, not stock Atmos BASIC 1.1 coverage.

Exact revision coverage:

| ROM revision | Identity | Execution coverage |
| --- | --- | --- |
| Stock Atmos BASIC 1.1 UK | User-supplied `bas11_uk.rom`; SHA-1 `589ff66fac8e06d65af3369491faa67a71f1322a`, CRC32 `303370d1`; boot banner `ORIC EXTENDED BASIC V1.1uk` | Verified fast import and ROM signal-level `CLOAD""`; printed `ATMOS EMULATOR PASS` and returned to `Ready` without BASIC errors. Cassette-loaded bytes matched the generated TAP exactly; malformed-pointer negative control passed. |
| Stock Atmos BASIC 1.1 (`basic11b`) | Known SHA-1 `9451a1a09d8f75944dbd6f91193fc360f1de80ac` | Recognized identity only; this separate image has not been supplied or executed here. |
| Modified Atmos BASIC 1.22uk | Previously supplied image; boot banner `Oric Ext.Basic 1.22uk` | Historical execution result above retained separately; not rerun during the stock-ROM check because that image is not currently available. Separate optional profile uses `atmos-modified.*` output names. |
| Oric-1 BASIC 1.0 | Previously supplied image; boot banner `Oric Extended BASIC V1.0` | Historical `ORIC-1 EMULATOR PASS` and return to `Ready`; not rerun during the stock Atmos check. |

The stock UK image was supplied locally, not downloaded, and remains excluded
from Git. Only identification metadata is stored in the code and documentation.
Firmware-free tests for missing/invalid ROMs, spoofed stock identity, and
stock-versus-modified revision banners can be run with:

```sh
python3 -m unittest discover -s tests -p 'test_oric_rom_identity.py'
```

The check keeps the fast-import smoke test and adds an independent signal-level
cassette run. The latter types `CLOAD""` and `RUN`, uses the ROM's cassette
decoder rather than direct TAP injection, and compares the loaded BASIC bytes
against the TAP contents before running. It also loads a negative-control tape
whose first line pointer was deliberately zeroed; the test requires that the
pointer remain unchanged and that the marker on the following line is not
printed. This catches emulator-side pointer repairs as well as broken output
from the converter. The emulator log, RAM capture, and final screen for each
run are saved alongside the generated TAP files for inspection.
The cassette commands are scheduled in order after boot: mixing a pending
`--type-keys-when` command with a future `--type-keys` command delays the former
in this emulator revision. For stock Atmos, the runner also translates quotes
to the native auto-typer's shifted-2 key, which produces `"` on its UK keyboard.
These are input-harness adjustments, not ROM or BASIC-pointer patches.

## BBC profiles

| Machine option | BASIC ROM | UEF target | Default tape load/exec address |
| --- | --- | --- | --- |
| `BBCMODELA` | BASIC I | BBC Model A | `$0E00` |
| `BBCMICRO` | BASIC II (Model B profile) | BBC Model B | `$1900` |
| `BBCMASTER` | BASIC IV | BBC Master | `$1900` |
| `ELECTRON` | BASIC II | Electron | `$0E00` |

The `.bbc` output is the raw Acorn/Wilson tokenized program stream, not a DFS
disk image. The UEF contains a standard Acorn cassette file with 256-byte data
blocks, CRCs, and a target-machine hint. The Model A profile uses BASIC I,
including its original `OPENIN` update token, and rejects BASIC II-only
`OPENUP` and `OSCLI`. The Master-only `EDIT` token is also rejected on earlier
profiles. Other non-default ROM variants are not targeted. Source lines must
have increasing line numbers from 0 to 32767 and must fit the BBC BASIC
255-byte tokenized-line limit. Source text is 7-bit ASCII; use full BBC
keywords or their dot abbreviations.
See [detailed BBC output and format notes](documentation/BBC-support.md).

## MSX profiles

| Machine option | BASIC ROM | Outputs |
| --- | --- | --- |
| `MSX1` (or `MSX`) | BASIC 1.0 | Tokenized `.BAS` and cassette `.CAS` |
| `MSX2` | BASIC 2.0 | Tokenized `.BAS` and cassette `.CAS` |

MSX2-only commands such as `COPY`, `BASE`, and `PAD` are rejected for MSX1.
The tokenized `.BAS` file is suitable for a disk image; the `.CAS` image is
loaded with `CLOAD`. `-n` sets the cassette name, which is six characters.
MSX2+, MSX-DOS extensions, ASCII saves, and waveform audio are not included.
See [detailed MSX format notes](documentation/MSX-support.md).

## Atari BASIC profiles

Atari output always creates a tokenized `.bas` file and a standard SIO-record
`.cas` cassette image. `ATARI400` and `ATARI800` select Rev. A; `ATARI600XL`
selects Rev. B; and `ATARI65XE`, `ATARI130XE`, `ATARI800XE`, and `ATARIXEGS`
select Rev. C.
The 800XL shipped with either Rev. B or Rev. C, so select `ATARI800XLB` or
`ATARI800XLC` explicitly. Selecting `ATARI800XL` without a revision is rejected
instead of guessing. `ATARIBASICA`, `ATARIBASICB`, and `ATARIBASICC` select a
revision directly when the computer has a different BASIC cartridge installed.

Atari BASIC revisions use the same token and file layout; the selection records
the intended ROM profile. The `.cas` image contains standard cassette records,
not audio. Use `LOAD "C:"` to load it or `RUN "C:"` to load and run it. The
optional `-n` value is stored as the cassette description. See
[detailed Atari output and format notes](documentation/Atari-support.md).

After TRS-80, the 8-bit roadmap adds Tandy Color Computer and Dragon support,
then Japanese micros, Thomson MO5/TO7/TO9, and Enterprise 64/128.
Oric-1 and Atmos support is already available.

## Amstrad CPC profiles

| Machine option | Locomotive BASIC | Target |
| --- | --- | --- |
| `CPC464` | 1.0 | CPC 464 |
| `CPC664` | 1.1 | CPC 664 |
| `CPC6128` | 1.1 | CPC 6128 |

The default output is a standard tokenized CPC `.BAS` program wrapped in a
128-byte AMSDOS header, ready to add to a disk image. The headerless tokenized
program can be written with `-r`. Opt in to a single-file DATA-format `.dsk`
image with `-dsk` (`dsk=on` in web mode); no separate `.bas` file is written.
The image has 40 tracks, one side and nine 512-byte sectors per track.
The internal filename uses the output basename, uppercased, with unsupported
characters replaced by `_`, truncated to eight characters, plus `.BAS`;
`-n` does not change CPC filenames. The output extension is changed to `.dsk`
(default `out.dsk`). Do not combine `-dsk` with `-r`, `-d`, `-w`, `-z`, `-3`
or C64 disk labels (`-dn`). The CPC 464 needs a disk expansion with AMSDOS;
stock cassette-only machines can use `-cdt` or WAV audio (`-w`) instead.

`-cdt` (`cdt=on` in web mode) creates just one native `.cdt` cassette image,
defaulting to `out.cdt`. It works with all three CPC profiles and does not need
AMSDOS. The cassette name uses the output basename, uppercased, replacing
characters other than letters, digits, `_` and `-` with `_`, truncated to 16
characters without an extension; `-n` does not change it. Mount the image,
rewind, enter `RUN""`, start playback, and press a key at the PLAY prompt.
On disk-equipped models, enter `|TAPE` first. Do not combine `-cdt` with `-r`,
`-dsk`, `-d`, `-w`, `-z`, `-3`, or `-dn`. A `.cdt` extension alone does not
select cassette output. This is an emulator tape image, not a WAV audio file.

`-w` (`w=on` in web mode) explicitly selects CPC cassette WAV audio instead.
It writes only `out.wav` by default, with the same native records, internal
filename rules, timings and checksums as CDT. All three CPC profiles support
it. The WAV is unsigned 8-bit mono PCM at 44100 Hz, with signal levels 0/255
and silence at 128. Set `-wr 48000` (8000–192000 accepted) to change the
sample rate, or `-wi` to invert the signal. A `.wav` extension alone does not
enable audio. Do not combine `-w` with `-cdt`, `-r`, `-dsk`, `-d`, `-z`,
`-3`, or `-dn`.

For physical playback, use a suitable cassette adapter with a stock 464's
built-in deck, or a correctly wired CPC tape-input lead and compatible
recorder/input on other models. Connect the player's headphone/line output,
not a speaker-level output; a stock 464 has no Spectrum-style EAR socket.
Enter `|TAPE` first on disk-equipped CPCs, then `RUN""`. At the PLAY prompt,
start the deck/player from the beginning and press a key. Play at normal
speed with EQ, sound enhancement, volume normalization and notification
sounds disabled. Start at moderate volume and adjust if loading fails;
try `-wi` if needed. Keep the full two-second lead-in and all pauses.
See [CPC physical playback instructions](documentation/CPC-support.md#physical-wav-playback)
for recording to tape and troubleshooting. Automated digital checks do not
prove loading through a real machine's analogue cassette circuitry.
BASIC 1.1-only commands and functions are rejected for the
CPC 464 profile. See [detailed CPC format and token notes](documentation/CPC-support.md).

## BASIC source notes

Labels and optional variable aliases use the converter's `#!` directives. The
Spectrum-family converter also supports hexadecimal values after `BIN`; for
example, `BIN 0xAA4E` is emitted as `BIN 1010101001001110`.
