# Apple I BASIC output

Select Apple I with `-m APPLE1`, `-m APPLE I`, or `-m APPLE-1`. BATOCO always
creates two sibling files:

- `.bas`: the 2 KB raw BASIC workspace for `$0800–$0FFF`, with the compiled
  program stored at the high end of the workspace.
- `.wav`: Apple Cassette Interface audio containing the housekeeping range
  `$004A–$00FF` followed by the full BASIC workspace `$0800–$0FFF`.

The ACI recording has a 10-second 1 kHz leader before each data range, followed
by the ACI start marker and MSB-first data. WAV audio is 8-bit mono PCM; `-wr`
sets the sample rate and `-wi` inverts the signal. ACI tapes have no embedded
filename, so `-n` is not available.

## Loading the tape

On an Apple I with the ACI fitted, start the ACI software with `C100R`. Enter
the matching read ranges `4A.00FFR 0800.0FFFR`, start tape playback at the
beginning of the first leader, then press Return. When the ACI returns to the
Woz Monitor, enter `E2B3R` to warm-start BASIC and type `RUN`.

The `.bas` file is a raw memory workspace, not a text listing or a standalone
ACI tape. The `.wav` carries both ranges required to restore the BASIC pointers
and program memory.

## Supported Woz BASIC subset

Source lines must have ascending line numbers from 0 to 32767. Input follows
native Woz BASIC syntax; alternate-dialect shorthand such as
`IF (X>M) THEN GOTO 100` is rejected. Write that condition as
`IF X>M THEN 100`. Text is ASCII;
letters and string contents are converted to uppercase, matching the Apple I
keyboard/display. The supported statements are:

- `PRINT` one quoted string, integer expression, or numeric variable.
- Implicit assignment (`A=1`) and explicit `LET A=1`.
- Integer expressions using `+`, `-`, `*`, and `/`, with integer literals and
  variables named with one letter or one letter plus a digit.
- `GOTO line`, and `IF atom [=|#|<>|<|>] atom THEN line`.
- `END`, `REM`, and colon-separated statements.

Integers are limited to -32767 through 32767. Programs are limited to the
default 2 KB workspace. Other statements and expression forms fail explicitly;
arrays, strings as variables, `INPUT`, and alternate memory sizes are not
implemented in this first stage.

This implementation targets the documented Woz BASIC workspace and line
encoding. The uploaded BASIC image was used only as a local reference; no
interpreter image is bundled in the project. The supplied example programs use
AppleSoft BASIC and are not treated as Apple I compatibility fixtures.
