# TRS-80 Model I Level II BASIC support

The `TRS80` profile targets the Model I with Level II BASIC. It creates three
files from one numbered BASIC listing:

- `.bas`: editable ASCII source with CRLF line endings
- `.cas`: compact cassette bitstream for emulator use
- `.wav`: 8-bit mono PCM audio at the selected WAV sample rate

The CAS image contains a 256-byte zero leader, the `A5` sync byte, the `D3 D3
D3` Level II BASIC marker, a one-character tape name, and linked BASIC line
records. Each record stores a little-endian pointer to the next record, a
little-endian line number, tokenized source text, and a zero line terminator.
The program ends with two zero bytes. Line pointers are based at `$4309`, the
Model I Level II BASIC text-memory start. The output is limited to the
Model I's 16 KB RAM address range.

The WAV encodes each bit most-significant first in a 2 ms cell. The first 1 ms
is always a clock pulse; the second 1 ms contains a pulse for a one bit or
silence for a zero bit. Each pulse has a 125 μs positive section, a 125 μs
negative section, and a 750 μs neutral section. The recording has one second
of lead-in and tail silence and a 1 ms pause after the sync byte. `-wr` selects
the sample rate and `-wi` reverses the signal polarity.

`-n` accepts one printable ASCII character other than a double quote as the
name passed to `CSAVE`; the default name is `A`. This stage does not create disk images or target
Model III/4, Level I, disk BASIC, or high-speed cassette formats.

## Format references

- [TRS-80 Model I Level II BASIC tape format and token table](https://www.trs-80.com/sub-tips-file-formats.htm)
- [TRS-80 Model I Level II BASIC language reference](https://www.trs-80.com/sub-reference-level-2-basic.htm)
- [TRS-80 Level II ROM Reference Manual, BASIC program format](https://www.classic-computers.org.nz/system-80/manuals_Level%20II%20ROM%20Reference%20Manual.pdf)
- [TRS-80 low-speed cassette pulse timing](https://www.npmjs.com/package/trs80-cassette?activeTab=readme#low-speed-250-baud-500-baud-and-1000-baud)
- [xtrs cassette image format notes](https://manpages.ubuntu.com/manpages/resolute/man1/cassette.1.html)

Automated tests verify the output structure and WAV timing. They do not replace
loading the files in a TRS-80 emulator or through a real cassette input; neither
check has been run for this first-stage profile.
