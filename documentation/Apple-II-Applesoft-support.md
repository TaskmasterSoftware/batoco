# Apple II Applesoft BASIC output

Select `APPLE2PLUS`, `APPLE2E`, `APPLE2C`, or `APPLE2GS` to create Applesoft
BASIC files for the Apple II Plus, Apple IIe, Apple IIc, or Apple IIgs. These
models use the same Applesoft token format, so the model profile affects
available media rather than the BASIC tokenizer. `Apple IIgs` is accepted as
an alias for `APPLE2GS`.

The output set is:

- `.BAS`: the tokenized Applesoft program as stored in memory at `$0801`.
  Each line has a little-endian next-line address, a little-endian line number,
  tokenized content, and a zero byte. A final zero address ends the program;
  the file does not have an extra length prefix.
- `.DSK`: a raw 143,360-byte DOS 3.3 image with one Applesoft type-A file. It
  is a data disk, not a bootable DOS disk. The type-A file starts with its
  two-byte little-endian program length, followed by the tokenized program.
- `.PO` on Apple IIgs: a raw 143,360-byte ProDOS-order volume containing one
  Applesoft BASIC file. Select it by using a `.po` output name, for example
  `-m APPLE2GS -o my-program.po`. This creates `my-program.bas` and
  `my-program.po` instead of the default DOS 3.3 `.dsk`. The ProDOS catalog
  entry uses file type `$FC` and load address `$0801`; the file data is exactly
  the same tokenized Applesoft program as `.BAS`, without a DOS 3.3 length
  prefix. The volume is a data disk, not a bootable ProDOS system disk.
- `.WAV`: Apple II cassette audio on Apple II Plus and IIe. The first cassette
  record contains the two-byte program length and a zero lock flag; the second
  contains the Applesoft program. Apple IIc and Apple IIgs do not have a
  built-in cassette input, so no WAV is generated for either model.

For II Plus and IIe, use the generated cassette WAV through the standard Apple
II cassette input. On Apple IIc and IIgs, load the DOS 3.3 data disk after
booting from a separate DOS 3.3 system disk and using a compatible 5.25-inch
drive. The generated disk does not include DOS system tracks. For ProDOS,
boot from a separate ProDOS system disk, then mount the generated `.PO` data
volume and load the cataloged BASIC file by name. ProDOS output is currently
available only with the Apple IIgs Applesoft profile. Classic ProDOS filenames
are uppercased, limited to 15 characters, and characters other than letters,
digits, and periods become periods.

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
default slot 4 Mockingboard was replaced with the `4play` card because the
supplied ROM set does not include the Mockingboard speech-chip ROM; this does
not affect DOS or Applesoft disk operation. The IIgs path was tested in MAME
0.277's Apple IIgs ROM03 driver. The supplied DOS 3.3 master disk (volume 32)
booted in drive 1, the generated disk was mounted in drive 2, and
`LOAD IIGS-SMOKE,D2` followed by
`RUN` displayed `DOS 3.3 IIgs OK`. The supplied ROM archive contains a Mega II
character ROM whose checksum differs from MAME's marked-bad-dump reference, so
MAME warns that the machine might not run correctly. Despite that warning, the
DOS 3.3 boot, disk load, and Applesoft output were observed.

The Apple IIc disk path was also tested in MAME 0.277 using its `apple2c`
emulation. The Apple DOS 3.3 volume 32 boot disk was in drive 1 and the
generated `APPLE2C-SMOKE.dsk` was in drive 2. `CATALOG,D2` listed
`APPLE2C-SMOKE` as type `A` with two sectors; `LOAD APPLE2C-SMOKE,D2`
followed by `RUN` visibly displayed `DOS 3.3 IIc OK`.

The ProDOS path was tested in MAME 0.277's `apple2gs` profile with a ProDOS
2.4.3 boot disk in drive 1 and the generated `.PO` disk in drive 2.
`CATALOG,D2` listed `PTEST` as an Applesoft BASIC file. In BASIC.SYSTEM,
`LOAD /BATOCOPRODOS/PTEST` followed by `RUN` displayed `PRODOS IIgs OK`.
MAME warns that the supplied Mega II character ROM is a bad dump with a
checksum mismatch; the IIgs nevertheless booted ProDOS, listed the file,
loaded it, and ran it.

Tests also check exact line pointers and tokens, decode the supported-model
WAV records, and reconstruct DOS 3.3 type-A files including their length
prefixes. A larger Applesoft fixture exceeds 512 token bytes; its disk test
checks that the catalog allocates multiple data sectors and that DOS 3.3's
two-byte length prefix and complete program are preserved. This fixture was also
run in MAME 0.277's Apple IIe profile with the DOS 3.3 master disk (volume 32)
in drive 1 and the generated disk in drive 2. `CATALOG,D2` listed
`APPLE2-MULTISECTOR` as type `A` with four allocated sectors;
`LOAD APPLE2-MULTISECTOR,D2` followed by `RUN` displayed `MULTI-SECTOR OK`.

References:

- [CiderPress II BASIC file notes](https://ciderpress2.com/formatdoc/BASIC-notes.html)
- [CiderPress II Apple II cassette notes](https://ciderpress2.com/formatdoc/AudioRecording-notes.html)
- [Applesoft BASIC keyword tokens](https://mirrors.apple2.org.za/apple.cabi.net/FAQs.and.INFO/LanguagesAndProgramming/BASIC.keywords.tokens.txt)
- [Apple IIgs Owner's Guide](https://arqyv.net/arqyv/asimov/documentation/hardware/machines/Apple_IIGS_Owner's_Guide_alt.PDF)
- [Apple IIgs DOS 3.3 setup and 5.25-inch drive notes](http://www.retropc.net/mm/appleIIgs/index_01.html)
- [Apple IIgs cassette-port note](https://www.bigmessowires.com/2015/03/25/apple-ii-emulation-forever)
