# BATOCO

**Ba**sic **To** **Co**de is a PHP converter for classic BASIC computers. It is
inspired by `zmakebas` and supports multiple Sinclair-family formats as well as
Commodore 64 BASIC V2.

## Requirements

- PHP CLI. The project has been checked with PHP 8.2.

## Command-line use

```sh
php batoco.php input.bas [options]
```

The input file comes first. Use `-m` to select a machine:

`SPECTRUM`, `TIMEX`, `PLUS3`, `NEXT`, `ZX80`, `ZX81`, `LAMBDA1`, `LAMBDA2`,
`NF300`, or `C64`.

Examples:

```sh
# Create a Spectrum TAP file
php batoco.php input.bas -m SPECTRUM -n DEMO -o demo.tap

# Create a Commodore 64 PRG file
php batoco.php input.bas -m C64 -o demo.prg

# Put the C64 program in a D64 disk image (creates demo.d64)
php batoco.php input.bas -m C64 -d -o demo.prg
```

For C64 disk images, `-n` sets the program name and `-dn` sets the disk name.
Names are limited to 16 characters. `-cs` changes the C64 text case convention;
`-r` writes a raw program without the PRG load address. A D64 image requires a
PRG file and cannot be combined with `-r`.

Other common options include `-v` for verbose output, `-l` for labels, `-a` for
an autostart line, `-z` for Spectrum/Timex TZX output, and `-w` for WAV tape
output on supported Sinclair machines. Run `php batoco.php -h` for the complete
option list.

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
They cover representative Spectrum, ZX81, and ZX80 outputs; Spectrum WAV
output; C64 tokenized PRG and D64 output; invalid C64 inputs/options; and web
mode input/output filename restrictions.

## BASIC source notes

Labels and optional variable aliases use the converter's `#!` directives. The
Spectrum-family converter also supports hexadecimal values after `BIN`; for
example, `BIN 0xAA4E` is emitted as `BIN 1010101001001110`.
