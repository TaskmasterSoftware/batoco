# Atari 8-bit BASIC output

The Atari 8-bit stage supports standard Atari BASIC Revisions A, B, and C.
All three revisions use the same token table and native save-file layout, so
the selected profile identifies the intended ROM rather than changing the
generated program bytes.

## Select a machine or ROM revision

| `-m` option | Selected BASIC | Notes |
| --- | --- | --- |
| `ATARI400`, `ATARI800` | Rev. A | Original 400/800 model-default profile |
| `ATARI600XL` | Rev. B | 600XL built-in BASIC |
| `ATARI800XLB` | Rev. B | Early 800XL BASIC ROM |
| `ATARI800XLC` | Rev. C | Late 800XL BASIC ROM |
| `ATARI65XE`, `ATARI130XE`, `ATARI800XE`, `ATARIXEGS` | Rev. C | XE model-default BASIC |
| `ATARIBASICA`, `ATARIBASICB`, `ATARIBASICC` | A, B, or C | Select a specific installed BASIC ROM |

The 800XL was sold with both Rev. B and Rev. C. The unsuffixed `ATARI800XL`
option is rejected; select `ATARI800XLB` or `ATARI800XLC` after checking the
machine's BASIC ROM. Rev. A and Rev. C cartridges can also be selected directly
with the `ATARIBASIC*` options when installed in another compatible model.

Examples:

```sh
php batoco.php input.bas -m ATARI400 -o demo.bas
php batoco.php input.bas -m ATARI800XLC -o demo-xl.bas
php batoco.php input.bas -m ATARIBASICB -n "Sample tape" -o demo-b.bas
```

Each command creates both `.bas` and `.cas` files using the output basename.
`-n` changes the human-readable CAS tape description; Atari BASIC cassette
records do not have an internal filename.

## Tokenized `.bas` file

The `.bas` file is Atari BASIC's native tokenized memory image, not a plain
text listing. It contains the seven-word memory-pointer header, variable-name
and variable-value tables, tokenized line records, and the standard immediate
`SAVE "C:"` line. The converter collects scalar, string, and array variables from
the source and emits their native table entries. Numeric constants use Atari
six-byte BCD values; strings, line references, statement tokens, and expression
tokens use Atari BASIC encodings.

Source lines must be numbered from 0 through 32767 and in increasing order.
The tokenized line limit is 255 bytes. Source text is restricted to 7-bit
ASCII, and the generated program and tables must fit the supported Atari BASIC
memory area. `#!basic-vars:`, `#!basic-dim:`, and `#!basic-array:` directives
are not supported; declare arrays with normal BASIC `DIM` statements. This
converter does not provide a complete BASIC syntax checker, so test more
complex statements on the target ROM.

## Cassette `.cas` image

The `.cas` file wraps the exact `.bas` bytes in standard Atari SIO cassette
records. It begins with a CAS `FUJI` description and 600-baud setting. Each
data block has the two `55` sync bytes, a standard full/partial-record flag,
128 data bytes, and an Atari end-around-carry checksum. An EOF record follows
the program. The image uses a 20-second lead-in and standard inter-record gaps.

This is an emulator cassette image, not a WAV recording. Mount it as a tape in
an Atari emulator and use `LOAD "C:"` to load the program, or `RUN "C:"` to
load and run it. These commands correspond to Atari BASIC's tokenized `SAVE
"C:"` format; `CLOAD` is for the distinct `CSAVE` tape format.

Raw (`-r`), +3DOS (`-3`), TZX (`-z`), WAV (`-w`), CPC/C64 disk, and Commodore
case options are not available for Atari output. Auto-start has no effect;
enter `RUN` after loading.

## Format references

- [Atarimania: Atari BASIC revisions and model history](https://www.atarimania.com/machines/atari-400-800-xl-xe/faq/80)
- [Atari BASIC tokenized `.BAS` layout](http://www.atarimax.com/jindroush.atari.org/afmtbas.html)
- [A8CAS: Atari cassette CAS chunks](https://a8cas.sourceforge.net/format-cas.html)
- [A8CAS: conversion of raw Atari BASIC files to cassette records](https://a8cas.sourceforge.net/format-raw.html)
- [Antic: Atari cassette records and checksums](https://www.atarimagazines.com/v2n8/tapetopics.php)
