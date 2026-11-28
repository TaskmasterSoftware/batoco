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

## References

- [CPCWiki: Locomotive BASIC technical information and token table](https://oldwiki.cpcwiki.eu/index.php/Technical_information_about_Locomotive_BASIC)
- [CPCWiki: AMSDOS header fields](https://www.cpcwiki.eu/index.php/AMSDOS_Header)
- [CPC BASIC file format notes](https://cpcsdk.github.io/rust.cpclib/locomotive/format)
- [CPC program-file example and line-record walkthrough](https://github.com/issalig/cpc/blob/main/doc/cpcz80adventures.md#basic-internals)
