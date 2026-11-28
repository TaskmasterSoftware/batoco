# MSX BASIC output

`-m MSX1` targets the model-default MSX BASIC 1.0 ROM. `-m MSX2` targets MSX
BASIC 2.0. The shorthand `-m MSX` selects MSX1. MSX2+ BASIC 3.0 and disk-BASIC
extensions are not included.

Every conversion creates two files using the output basename:

- `.bas`: tokenized BASIC data with the disk-file marker byte `FF`.
- `.cas`: an MSX BIOS-format cassette image containing the same program.

For example:

```sh
php batoco.php input.bas -m MSX1 -o demo.bas
php batoco.php input.bas -m MSX2 -n DEMO -o demo-msx2.bas
```

Both commands create a `.bas` and a `.cas` file. The default cassette name is
the output basename. `-n` overrides it. MSX cassette names are uppercased,
normalized to supported printable characters, truncated to six characters,
and space-padded in the cassette header.

## Tokenized BASIC files

The `.bas` file starts with `FF`, followed by the tokenized program. Each line
contains a little-endian pointer to the next line, its little-endian line
number, tokenized source, and a zero byte. Pointers are calculated from the
standard `8001` program area. A two-byte zero word terminates the program.
Lines must be in strictly increasing order, numbered 1–65529, and fit the
255-byte tokenized-line limit. Programs are limited to 32 KB.

Keywords and operators use the MSX ROM token values. Small integers, larger
integers, single/double BCD numbers, hexadecimal/octal values, and branch line
references use their native encodings. Text strings and `DATA`/`REM` contents
are preserved as source text. Source is limited to 7-bit ASCII.

MSX1 rejects the supported MSX2-only forms `BASE(`, `COPY`, `PAD(`, `PUT KANJI`,
`GET DATE`, `GET TIME`, and the extended `SET` commands. This is not a complete
BASIC syntax checker; unsupported or malformed syntax may still need to be
tested on the target ROM.

## Cassette images

The `.cas` file contains decoded bytes, not a waveform recording or a timing-
accurate tape. It uses the MSX sync sequence
`1F A6 DE BA CC 13 7D 74`, ten `D3` bytes for the tokenized-BASIC file type, a
six-character filename, another sync sequence, the tokenized program without
the `.bas` file's leading `FF`, and seven zero trailer bytes. Mount the CAS
image in an emulator, enter `CLOAD"NAME"` using the name in its header, then
type `RUN`.

`-n` affects the CAS filename only. `-a` has no effect; MSX BASIC files do not
auto-run when loaded. Raw (`-r`), +3DOS (`-3`), TZX (`-z`), WAV (`-w`), disk
image, Commodore case, and variable-directive options are not supported for
MSX output. The `-f` option is also unavailable because REM text is preserved.

## Format references

- [MSX BASIC program storage and token list](https://www.msx.org/wiki/Internal_Structure_Of_BASIC_listing)
- [MSX BASIC file formats](https://www.msx.org/wiki/MSX-BASIC_file_formats)
- [MSX cassette image format](https://www.msx.org/wiki/Emulation_related_file_formats#CAS)
- [MSX2 Technical Handbook, BASIC chapter](https://konamiman.github.io/MSX2-Technical-Handbook/md/Chapter2.html)
- [MSX cassette-image construction notes](http://psyzans.com/Testsite/Tape/Tape.html)
