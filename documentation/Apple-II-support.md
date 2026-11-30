# Apple II Integer BASIC output

Select the Integer BASIC profile with `-m APPLE2`, `-m APPLEII`, or
`-m APPLE2INTEGER`. `APPLE2PLUS`, `APPLE2E`, and `APPLE2C` select Applesoft
BASIC instead; see the [Applesoft profile notes](Apple-II-Applesoft-support.md).
The Integer BASIC profile produces three files from the same numbered source:

- `.BAS`: DOS 3.3 Integer BASIC file data, with a two-byte little-endian
  token-program length followed by the tokenized program.
- `.WAV`: Apple II cassette audio containing a length record and a program
  record.
- `.DSK`: a raw 143,360-byte, 35-track DOS 3.3 data disk image with one
  Integer BASIC type-I catalog entry.

The DSK is intentionally non-bootable. It reserves the usual DOS system tracks
and contains the VTOC, catalog, track/sector lists, and Integer BASIC file, but
does not include DOS system code. Boot DOS 3.3 from a separate disk first, then
mount this image as a data disk and load the program from its catalog. This
avoids bundling a DOS image in the converter.

## Integer BASIC syntax supported

The first version handles numbered lines in strictly increasing order from 1
to 32767. Source lines are limited to 128 characters. It supports:

- Integer assignments, with or without `LET`
- Integer expressions with scalar variables, one-dimensional numeric array
  elements, parentheses, unary signs, `+`, `-`, `*`, `/`, `^`, `MOD`, `AND`,
  `OR`, and `NOT`
- `DIM` declarations for one-dimensional numeric arrays and individual string
  variables. DIM bounds must be literal values from 1 to 255. Numeric arrays
  have indices from zero through the declared bound; a string bound is its
  maximum character length. Declare each array or string before using it.
- String-variable assignments from literals, other string variables, substring
  reads, or concatenations using `+`; substring destinations also accept
  `name$(start,length)=value`. These tokenized forms are not all compatible
  with the native Integer BASIC ROM; see the execution check below.
- String `PRINT`, plus numeric `LEN(string)` and `ASC(string)` expressions.
  Native Integer BASIC substring positions are one-based:
  `name$(1,length)` selects the first characters.
- Numeric `PRINT` statements
- `IF` comparisons followed by `THEN` and a line number
- `GOTO`, `GOSUB`, `RETURN`, `FOR`, `NEXT`, `END`, and `REM`
- Multiple statements separated by colons, except that a `REM` consumes the
  rest of its line

Unsupported commands and expression forms fail before output files are
written. This is an initial documented subset, not a complete Integer BASIC
interpreter or Applesoft tokenizer. It does not support multidimensional or
string arrays, substring destinations without both a start and length, `INPUT`,
arbitrary multi-item `PRINT` lists, or Applesoft-only functions such as `LEFT$`,
`RIGHT$`, and `MID$`.

Apple II Integer BASIC uses signed 16-bit integers. The converter limits the
tokenized program to the default `$0800–$95FF` BASIC workspace of a 48 KB
Apple II running DOS 3.3. Programs also need space for variables, and machines
with less RAM need smaller programs. Line-number records use Integer BASIC's
line-length byte, little-endian line number, token bytes, and `$01` end marker;
the program has no extra EOF token.

## Cassette WAV

The WAV contains two cassette records. The first stores the two-byte
little-endian length of the tokenized program; the second stores the program.
Each record has an 8192-cycle, 770 Hz leader, sync pulses, MSB-first data, and
the Apple cassette XOR checksum. Output is unsigned 8-bit mono PCM at 44.1 kHz
by default. Use `-wr` to select a sample rate from 8 kHz to 192 kHz, or `-wi`
to invert the signal.

The Apple II cassette format is different from the Apple I ACI format. Do not
use the Apple I WAV loader or workspace conventions for these files.

## Apple II model note

The `APPLE2` profile emits Integer BASIC only. A stock Apple II Plus normally
starts in Applesoft BASIC, so an Integer BASIC interpreter must be available
separately before running a type-I file. Model selection controls the selected
BASIC and file formats, not the installed ROM contents.

## Runtime execution check

The source fixture `tests/fixtures/apple2-strings.bas` was entered and run in
`izapplebasic` version `v0.0.0-20260812160757-426efd04270a` with
`-language integer -r`. This emulator runs the Apple II Integer BASIC ROM on
an emulated 6502; its embedded ROMs mean no external ROM files were needed.
An isolated middle-and-end replacement check was also run:

```basic
10 DIM S$(8)
20 S$="ABCDEFGH"
30 S$(3,3)="XYZ"
35 PRINT S$
40 S$(7,2)="OK"
45 PRINT S$
50 END
```

The emulator reported `SYNTAX ERR` at both assignment lines. The two
subsequent prints were `ABCDEFGH` and `ABCDEFGH`, respectively, so neither
replacement changed the string.

The fixture did **not** produce its intended results:

- Its intended visible results are `HI!`, `1`, `7`, `3`, and `200` (the
  Apple II character code for `H`).
- `T$=S$(0,2)+"!"` and the two `S$(start,length)=value` lines were rejected
  with `SYNTAX ERR`.
- The run printed a blank line for the still-empty `T$`, then `1`, `7`, and
  `0` for `LEN(T$)`, before stopping at line 100 with `STRING ERR` on the
  zero-based `S$(0,1)` expression.
- Isolated valid operations printed `7` for `A(1)`, `8` for `LEN(S$)` when
  `S$` held `HI THERE`, and `200` for `ASC(S$)` (`H` is stored with its
  Apple II high bit set). A one-based substring read such as `A$(1,4)` returned
  the first four characters.

Thus the existing token-byte tests do not establish that the emitted string
program runs on native Integer BASIC. The fixture's concatenation,
substring-destination assignments, and zero-based substring positions need to
be reconciled with the ROM before its intended output can be claimed.

## Reference assets and verification scope

The uploaded DOS 3.3 sample disk is used as a filesystem-layout reference. Its
cataloged BASIC programs are Applesoft type A and are not used as Integer BASIC
fixtures. The uploaded 2 KB ROM is only an F000 segment, not a complete
Integer BASIC ROM set or a full Apple II ROM image. MAME verification would
require the complete Apple II ROM set; booting a DOS disk would also require
the Disk II controller ROM. The current project checks validate token
records, cassette waveform decoding, and DOS 3.3 disk structures. The
`izapplebasic` run above is an execution attempt and records the incompatibility
found; it is not a passing execution check for the fixture.

Format references:

- [CiderPress II: BASIC file notes](https://ciderpress2.com/formatdoc/BASIC-notes.html)
- [CiderPress II: audio recording notes](https://ciderpress2.com/formatdoc/AudioRecording-notes.html)
- [Apple II DOS 3.3 file structures](https://www.faqs.org/faqs/apple2/faq/part6/)
- [Apple II Integer BASIC token reference](https://mirrors.apple2.org.za/apple.cabi.net/FAQs.and.INFO/LanguagesAndProgramming/BASIC.keywords.tokens.txt)
