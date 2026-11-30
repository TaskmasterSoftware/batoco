# Apple II Applesoft BASIC output

Select `APPLE2PLUS`, `APPLE2E`, or `APPLE2C` to create Applesoft BASIC files
for the Apple II Plus, Apple IIe, or Apple IIc. The three models use the same
Applesoft token format, so the model profile affects available media rather
than the BASIC tokenizer.

The output set is:

- `.BAS`: the tokenized Applesoft program as stored in memory at `$0801`.
  Each line has a little-endian next-line address, a little-endian line number,
  tokenized content, and a zero byte. A final zero address ends the program;
  the file does not have an extra length prefix.
- `.DSK`: a raw 143,360-byte DOS 3.3 image with one Applesoft type-A file. It
  is a data disk, not a bootable DOS disk. The type-A file starts with its
  two-byte little-endian program length, followed by the tokenized program.
- `.WAV`: Apple II cassette audio on Apple II Plus and IIe. The first cassette
  record contains the two-byte program length and a zero lock flag; the second
  contains the Applesoft program. Apple IIc does not have a built-in cassette
  port, so no WAV is generated for that model.

For II Plus and IIe, use the generated cassette WAV through the standard Apple
II cassette input. For IIc, load the DOS 3.3 data disk after booting from a
separate system disk. The data disk does not include DOS system tracks.

## Supported source

Source lines must be numbered, in increasing order, from 0 to 63999. Each line
is limited to 239 source characters and each tokenized record must fit in one
byte of length. The initial subset accepts assignments with or without `LET`,
`PRINT` and `?`, `IF ... THEN`, `GOTO`, `GOSUB`, `RETURN`, `FOR`, `NEXT`,
`END`, `STOP`, `REM`, `DATA`, `READ`, `DIM`, `INPUT`, `GET`, and selected
screen, graphics, and memory commands. It tokenizes common arithmetic and
comparison operators, numeric and string variables, string literals, and
common numeric and string functions. Whitespace is removed outside strings,
`DATA`, and `REM`.

This is not a complete Applesoft interpreter or tokenizer. Unsupported
statement forms fail before output files are written. Applesoft numbers remain
text in the tokenized program; unlike Integer BASIC, they are not encoded as
16-bit integer constants.

## Runtime verification

The generated disk was tested in MAME 0.277 using its Apple IIe emulation and
an Apple DOS 3.3 boot disk (volume 32) in drive 1. The generated Applesoft data
disk was mounted in drive 2. `CATALOG,D2` listed the file as type `A`,
`LOAD APPLE2-SMOKE,D2` loaded it, and `RUN` displayed `DOS 3.3 OK`. MAME's
optional slot 4 Mockingboard was set to `4play` because the supplied ROM set
does not include the Mockingboard speech-chip ROM; this does not affect DOS or
Applesoft disk operation.

Tests also check exact line pointers and tokens, decode the WAV records, and
reconstruct the DOS 3.3 type-A file including its length prefix.

References:

- [CiderPress II BASIC file notes](https://ciderpress2.com/formatdoc/BASIC-notes.html)
- [CiderPress II Apple II cassette notes](https://ciderpress2.com/formatdoc/AudioRecording-notes.html)
- [Applesoft BASIC keyword tokens](https://mirrors.apple2.org.za/apple.cabi.net/FAQs.and.INFO/LanguagesAndProgramming/BASIC.keywords.tokens.txt)
