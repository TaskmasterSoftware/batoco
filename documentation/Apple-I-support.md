# Apple I BASIC output

Select Apple I with `-m APPLE1`, `-m APPLE I`, or `-m APPLE-1`. BATOCO always
creates two sibling files:

- `.bas`: the 2 KB raw BASIC workspace for `$0800–$0FFF`, with the compiled
  program stored at the high end of the workspace.
- `.wav`: Apple Cassette Interface audio containing the housekeeping range
  `$004A–$00FF` followed by the full BASIC workspace `$0800–$0FFF`.

Select the emitted BASIC layout with `-ap WOZ` on the command line or
`ap=WOZ` in web mode. `WOZ` is the only supported profile today and is also the
default when the option is omitted. Unknown profile names fail before either
output file is created.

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

## Profile evidence

`WOZ` emits the documented Woz BASIC workspace, pointer, line-record, token,
and ACI ranges described above. The supplied 4 KB Huston interpreter image was
used as a local reference for this one target; its display output uses `$D0F2`,
so emulator checks required a temporary display-port alias. This reference
does not identify the ROM revision installed in a user's Apple I, and the
profile makes no such claim. Additional profiles will be listed only when
separate trustworthy interpreter references establish their formats. No
interpreter ROM is bundled in the project. Supplied example programs use
AppleSoft BASIC and are not treated as Apple I compatibility fixtures.
