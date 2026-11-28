# BBC BASIC output

`-m BBCMICRO`, `-m BBCMASTER`, and `-m ELECTRON` select BBC BASIC profiles.
The default profiles are BASIC II for BBC Micro Model B and Electron, and
BASIC IV for BBC Master. Early BASIC I and other ROM variants are not targeted.

Every BBC conversion writes two files. The `.bbc` file is a raw tokenized
Acorn/Wilson program stream; it is not a DFS disk image. The `.uef` file wraps
that program in an Acorn cassette-file format with 256-byte blocks, XMODEM CRCs,
standard 1200-baud 8N1 data chunks, and a UEF target-machine hint.

The cassette filenames default to the requested output basename, truncated to
ten characters. `-n` can set a different cassette filename. The default load
and execution addresses are `$1900` for BBC Micro Model B and Master, and
`$0E00` for Electron. The BBC Micro profile explicitly represents the common
Model B / BASIC II target, not the 16K Model A.

Source must use increasing numbered lines from 0 to 32767. Each tokenized line
must fit the BBC 255-byte record limit. ASCII keywords are matched
case-insensitively; quoted strings, `REM`, and `DATA` text are preserved as
literal bytes. BBC BASIC II/IV keyword tokens, pseudo-variables, dot
abbreviations, and packed line-number references are supported. Non-ASCII
source characters are rejected because BBC text is 7-bit.

Later planned platform families are Amstrad CPC, MSX, Atari 8-bit, Acorn, and
Apple, in that order.

## References

- [BBC BASIC tokenization notes](https://github.com/acscpt/beebtools/blob/main/docs/tokenizer.md)
- [Acorn cassette block format](https://beebwiki.mdfs.net/Acorn_cassette_format)
- [UEF format specification, version 0.10](http://electrem.emuunlim.com/UEFSpecs.htm)
