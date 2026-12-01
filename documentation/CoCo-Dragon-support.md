# Tandy Color Computer and Dragon BASIC support

The first stage supports Tandy Color Computer 1 and 2, plus Dragon 32 and 64.
Each profile creates three files from a numbered listing:

- `.bas`: editable ASCII source with CRLF line endings
- `.cas`: standard Dragon/CoCo cassette data blocks
- `.wav`: 8-bit mono PCM audio at the selected WAV sample rate

The CoCo and Dragon use different BASIC token values. The converter keeps
separate command and function tables for each family. CoCo 3 Super Extended
BASIC and disk-system-only keywords are outside this stage.

Tokenized BASIC lines are stored as a big-endian pointer to the next line, a
big-endian line number, tokenized text, and a zero terminator. The program ends
with two zero bytes. The profiles use the standard cassette BASIC program area
starting at `$1E00` and reject programs that exceed the first 32 KB.

The CAS file has a 128-byte `$55` leader, a namefile block, another 128-byte
leader, one or more data blocks of at most 255 bytes, and an end-of-file block.
Each block has the `$55 $3C` marker, type, length, data, checksum, and `$55`
trailer. The namefile uses the BASIC file type and tokenized/binary flags.
`-n` sets the tape name to one through eight printable ASCII characters;
without it, the uppercase output basename (truncated to eight characters) is
used.

The WAV follows the same byte stream, with one FSK tone cycle per bit: 1200 Hz
for zero and 2400 Hz for one. Bits are sent least-significant first. It inserts
the half-second pause after the namefile block; the CAS format itself cannot
represent that silence. `-wr` selects the sample rate and `-wi` inverts the
audio signal.

## Format references

- [Dragon BASIC token table](http://dragon32.info/info/bastoken.txt)
- [CoCo Extended Color BASIC token table](http://dragon32.info/info/cocotokn.html)
- [Dragon BASIC in-memory storage format](http://dragon32.info/info/basicfmt.html)
- [Dragon Archive cassette and CAS format notes](https://worldofdragon.org/index.php?title=Tape%5CDisk_Preservation)
- [XRoar emulator manual](https://www.6809.org.uk/xroar/doc/xroar.shtml)
- [CoCo Color BASIC token reference](https://www.cocopedia.com/wiki/BASIC:Color_BASIC)

Automated tests verify the two token tables, line links, CAS block checksums,
WAV headers, sample counts, and signal inversion. They do not replace loading
the outputs in XRoar or on a real cassette input; neither emulator nor hardware
verification has been run for this first-stage profile.
