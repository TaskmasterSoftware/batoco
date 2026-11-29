# Acorn Atom BASIC output

Select the Acorn Atom profile with `-m ACORNATOM` or `-m ATOM`. BATOCO creates
two files: a raw Atom BASIC memory image (`.bin`) and an Acorn UEF cassette
image (`.uef`). The output basename can use either extension; both sibling
files are written. Use `-n` to set the name stored in the cassette image.

## Source lines

Each non-empty source line must start with a strictly increasing line number
from 1 to 32767. The line body is preserved as printable 7-bit ASCII. Tabs are
converted to spaces. Atom BASIC stores numbered program lines as text, so this
output does not replace keywords with token bytes. The raw memory image stores
each line as carriage return, the line number high byte, the line number low
byte, and the source text; the program ends with `0D FF`.

The program loads at `$2900` and uses the Atom BASIC entry point `$C2B2` in its
cassette header. Output is limited to the address space below `$8000`; the
available RAM on an Atom depends on its installed memory.

## UEF cassette image

The UEF uses the Atom target hint, 300-baud 8N-1 framing with the Atom's extra
short wave, a 1201 Hz base frequency, and 180-degree phase shift. The program
is split into blocks of up to 256 bytes. Each block contains the four-byte
`2A` sync, a name of up to 13 characters, the Atom block header, the data, and
the Atom modulo-256 checksum. `-n` names must be 1–13 printable ASCII
characters; without `-n`, the output basename is sanitized and shortened to
fit.

The `.uef` is a digital cassette representation, not a WAV recording. Atom
MMC/TAP containers, audio generation, and non-default Atom ROMs are not
included.

## Emulator verification

Run the reproducible load-and-run check with:

```sh
python3 tests/atom-emulator.py
```

The check needs PHP, Python 3, Node.js 24.15 or newer, npm, and network access
the first time. It downloads the pinned `jsbeeb-mcp` 4.7.0 and `jsbeeb` 2.28.1
packages through `npx`; the emulator's ROM files are provided by jsbeeb and are
not added to this repository.

The test boots the `Atom-Tape` profile, enters `LOAD "ATOM-DEMO"`, inserts the
UEF only after the Atom displays `PLAY TAPE`, then runs the loaded program. It
loads the maximum 22,272-byte image at `$2900` through `$7FFF`, compares every
byte against the generated image, and confirms that `RUN` prints
`ATOM NEAR LIMIT PASS`. A 22,273-byte program must be rejected without `.bin`
or `.uef` output files. The generated program ends with `END` so the emulator
check verifies a clean return to BASIC. Load ordering is important because the
Atom tape starts playing as soon as it is inserted.
Generated files and the emulator transcript are kept under
`generated-artifacts/atom-emulator/`.

The tested memory range is the converter's full supported address space below
screen memory at `$8000`. Actual RAM fitted to a physical Atom can vary.
Verification with jsbeeb 2.28.1 confirmed the 87-block image matched all 22,272
bytes in Atom-Tape and printed the marker before returning to BASIC. The
22,273-byte case was rejected without either output file.
