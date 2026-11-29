# BBC BASIC output

`-m BBCMODELA`, `-m BBCMICRO`, `-m BBCMASTER`, and `-m ELECTRON` select BBC BASIC profiles.
The Model A profile targets BASIC I; BBC Micro Model B and Electron use BASIC II,
and BBC Master uses BASIC IV. Other ROM variants are not targeted.

Every BBC conversion writes two files. The `.bbc` file is a raw tokenized
Acorn/Wilson program stream; it is not a DFS disk image. The `.uef` file wraps
that program in an Acorn cassette-file format with 256-byte blocks, XMODEM CRCs,
standard 1200-baud 8N1 data chunks, and a UEF target-machine hint.

The cassette filenames default to the requested output basename, truncated to
ten characters. `-n` can set a different cassette filename. Names are stored in
uppercase; letters, digits, spaces, underscores, and hyphens are retained,
other characters are removed, and names longer than ten characters are
truncated. If filtering leaves the name empty, it defaults to `PROGRAM`. When
loading a truncated name, use the ten-character name stored on tape. The
default load and execution addresses are `$0E00` for BBC Model A and Electron,
and `$1900` for BBC Micro Model B and Master. The UEF target hint is set to the
selected machine model.

Source must use increasing numbered lines from 0 to 32767. Each tokenized line
must fit the BBC 255-byte record limit. ASCII keywords are matched
case-insensitively; quoted strings, `REM`, and `DATA` text are preserved as
literal bytes. BASIC I/II/IV keyword tokens, pseudo-variables, dot
abbreviations, and packed line-number references are supported. Model A uses
BASIC I's `OPENIN` update token; BASIC II-only `OPENUP` and `OSCLI` are rejected
there. Master-only `EDIT` is rejected on BASIC I and II. Non-ASCII source
characters are rejected because BBC text is 7-bit.

## Emulator smoke test

The regression suite checks the UEF chunk order, carrier and data chunks, block
fields, and CRCs. Save this sample program as `smoke.bas`, then convert it once
for each profile:

```basic
10 PRINT "BBC UEF OK"
20 END
```

```sh
php batoco.php smoke.bas -m BBCMODELA -o model-a.bbc
php batoco.php smoke.bas -m BBCMICRO -o micro.bbc
php batoco.php smoke.bas -m BBCMASTER -o master.bbc
php batoco.php smoke.bas -m ELECTRON -o electron.bbc
```

Each command writes both a `.bbc` program and a `.uef` tape. Attach or open the
corresponding `.uef` in a UEF-capable emulator, then enter:

```basic
*TAPE
CHAIN ""
```

For the Model A and Electron profiles, the load/execute address is `$0E00`. If
the emulator does not set that `PAGE` address by default, enter `PAGE=&E00`
before `CHAIN ""`.

### Smoke-test results

The existing profiles were emulator-tested as follows. Model A has byte-level
regression coverage but has not yet been run in an emulator:

- **BBC Micro / BASIC II:** loaded the BBC Micro UEF on the BBC B model at
  `$1900` in [jsbeeb](https://bbc.xania.org/).
- **BBC Master / BASIC IV:** loaded the BBC Master UEF on the Master 128 model
  at `$1900` in [jsbeeb](https://bbc.xania.org/).
- **Electron / BASIC II:** loaded the Electron UEF on the Acorn Electron model
  at `$0E00` in [Electroniq](https://0xC0DE6502.github.io/electroniq/).

For jsbeeb, select the matching model, open the media window, and attach the
`.uef` file to the cassette. For Electroniq, use **File > Insert** to attach
`electron.uef`; its standard Electron BASIC starts with `PAGE` at `$0E00`.
In each emulator, type the commands above and confirm `BBC UEF OK` appears.
jsbeeb logs that it skips chunk `0005` (the target-machine hint), but it still
loads and runs the BBC Micro and Master tapes.

### Named cassette load check

To give the same test program a custom tape filename, pass `-n`. For example,
these commands create four tapes whose stored name is `NAMETEST01`:

```sh
php batoco.php smoke.bas -m BBCMODELA -n NAMETEST01 -o model-a-named.bbc
php batoco.php smoke.bas -m BBCMICRO -n NAMETEST01 -o micro-named.bbc
php batoco.php smoke.bas -m BBCMASTER -n NAMETEST01 -o master-named.bbc
php batoco.php smoke.bas -m ELECTRON -n NAMETEST01 -o electron-named.bbc
```

Attach each `.uef` to the cassette and enter:

```basic
*TAPE
CHAIN "NAMETEST01"
```

The ten-character limit is applied to the stored cassette name. For example,
`-n BBCNAMESLONG` stores `BBCNAMESLO`; select that exact name with
`CHAIN "BBCNAMESLO"`. The same check can be generated for all four profiles:

```sh
php batoco.php smoke.bas -m BBCMODELA -n BBCNAMESLONG -o model-a-truncated.bbc
php batoco.php smoke.bas -m BBCMICRO -n BBCNAMESLONG -o micro-truncated.bbc
php batoco.php smoke.bas -m BBCMASTER -n BBCNAMESLONG -o master-truncated.bbc
php batoco.php smoke.bas -m ELECTRON -n BBCNAMESLONG -o electron-truncated.bbc
```

Both `NAMETEST01` and the truncated `BBCNAMESLO` name loaded and ran the sample
program on BBC Micro Model B and BBC Master 128 in jsbeeb, and on Acorn Electron
in Electroniq. Each run printed `BBC UEF OK` and returned to the BASIC prompt.

The planned platform sequence after BBC support is Amstrad CPC, MSX, Atari
8-bit, Acorn, Apple, then Oric-1 and Atmos.

## References

- [BBC BASIC tokenization notes](https://github.com/acscpt/beebtools/blob/main/docs/tokenizer.md)
- [BASIC ROM User Guide](https://wiki.retrotechcollection.com/images/d/d8/BBC_Micro_BASIC_ROM_User_Guide.pdf)
- [BBC Microcomputer System User Guide](http://bbc.nvg.org/doc/BBCUserGuide-1.00.pdf)
- [OPENIN and OPENUP in BBC BASIC](https://beebwiki.mdfs.net/OPENIN)
- [Acorn cassette block format](https://beebwiki.mdfs.net/Acorn_cassette_format)
- [UEF format specification, version 0.10](http://electrem.emuunlim.com/UEFSpecs.htm)
