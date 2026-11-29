#!/usr/bin/env python3
"""Run generated CPC BASIC in the original ROMs, using a pinned chips core.

Requires Python 3, PHP and a C compiler. Network access is needed on the first
run only; third-party sources, ROMs and outputs stay in generated-artifacts/.
"""
import hashlib
import binascii
import io
import os
from pathlib import Path
import struct
import subprocess
import tarfile
import tempfile
import urllib.request
import sys
from cpc_core import cassette_core

ROOT = Path(__file__).resolve().parent.parent
WORK = ROOT / "generated-artifacts" / "cpc-emulator"
CHIPS = "7ef8776f637a6424ac615da64de6b968b06de791"
ROMS = "66e33887371ef7b2e4daa21e8e0902f676d0b72a"
CAPRICE = "5fb4644f79ab53b04b36d3492f5c766684d8ecef"
ROM664_HASH = "1fcb20cf169f170774bf94954db9372c95edd038a5cb8e5199774552b93f8747"
ROM_HASHES = {
    "cpc464_basic": "4b650a78149b1c679224621473594c0e15b97a0113bbe73c0c8d51ef14bfb77e",
    "cpc464_os": "edca8a0beddc281f2c72d74d783356fa670833cbdedda167c544264f1876c85d",
    "cpc664_os": "07f854d62530fe4348c20853d0fc045f2394297886414d5aa5c6ed8cd3cfa8a5",
    "cpc664_basic": "bc3828a25dd8c528d2b000d6b9b3625dc9a152797552c484dcca372d8d03bc7a",
    "cpc6128_amsdos": "ea65e0fb44ee93ede4b6c507509b7e5ddf497fb7155023bea91ef229469fa04d",
    "cpc6128_basic": "58503070d553d7152a2dbce40976418281a8bf1f4a5a7ede75269f2e39275977",
    "cpc6128_os": "ce133ea170940147f6c73d6c9f9e7a05be81fc8ff9aae8386011c47e593852bf",
}


def fetch(url):
    with urllib.request.urlopen(url, timeout=60) as response:
        return response.read()


def prepare():
    WORK.mkdir(parents=True, exist_ok=True)
    source = WORK / "chips"
    if not source.exists():
        archive = fetch(f"https://github.com/floooh/chips/archive/{CHIPS}.tar.gz")
        with tarfile.open(fileobj=io.BytesIO(archive), mode="r:gz") as tar:
            tar.extractall(WORK, filter="data")
        (WORK / f"chips-{CHIPS}").rename(source)
    roms = WORK / "roms"
    roms.mkdir(exist_ok=True)
    combined = roms / "cpc664.rom"
    if not combined.exists():
        combined.write_bytes(fetch(
            f"https://raw.githubusercontent.com/ColinPitrat/caprice32/{CAPRICE}/rom/cpc664.rom"))
    rom664 = combined.read_bytes()
    if len(rom664) != 32768 or hashlib.sha256(rom664).hexdigest() != ROM664_HASH:
        raise RuntimeError("CPC 664 combined ROM checksum/size mismatch")
    for name, data in (("os", rom664[:16384]), ("basic", rom664[16384:])):
        (roms / f"cpc664_{name}.bin").write_bytes(data)
    for name, expected in ROM_HASHES.items():
        path = roms / f"{name}.bin"
        if not path.exists():
            path.write_bytes(fetch(
                f"https://raw.githubusercontent.com/floooh/chips-test/{ROMS}"
                f"/examples/roms/{name}.bin"))
        if hashlib.sha256(path.read_bytes()).hexdigest() != expected:
            raise RuntimeError(f"ROM checksum mismatch: {path}")
    compiler = os.environ.get("CC", "cc")
    patched = WORK / "tape-core/systems"
    patched.mkdir(parents=True, exist_ok=True)
    (patched / "cpc.h").write_text(cassette_core((source / "systems/cpc.h").read_text()))
    subprocess.run([compiler, "-std=c11", "-O2", "-Wall", "-Wextra",
                    f"-I{WORK / 'tape-core'}", f"-I{source}", str(ROOT / "tests/cpc-emulator.c"),
                    "-lm", "-o", str(WORK / "cpc-emulator")], check=True, timeout=120)


def disk_image(file):
    """One-file, one-extent DATA-format disk fixture, not a production exporter."""
    if len(file) > 16384:
        raise ValueError("Test fixture must fit one CP/M extent")
    data = bytearray(b"\xe5" * (40 * 9 * 512))
    blocks = (len(file) + 1023) // 1024
    entry = bytearray(32)
    entry[1:12] = b"TEST    BAS"
    entry[15] = (len(file) + 127) // 128
    entry[16:16 + blocks] = bytes(range(2, 2 + blocks))
    data[:32] = entry
    data[2048:2048 + len(file)] = file
    header = bytearray(256)
    header[:34] = b"MV - CPCEMU Disk-File\r\nDisk-Info\r\n"
    header[34:48] = b"BATOCO TEST   "
    header[48:52] = struct.pack("<BBH", 40, 1, 256 + 9 * 512)
    image = header
    for track in range(40):
        info = bytearray(256)
        info[:12] = b"Track-Info\r\n"
        info[16:24] = bytes([track, 0, 0, 0, 2, 9, 0x4e, 0xe5])
        for sector in range(9):
            info[24 + sector * 8:32 + sector * 8] = bytes(
                [track, 0, 0xc1 + sector, 2, 0, 0, 0, 0])
        image += info + data[track * 4608:(track + 1) * 4608]
    return image


def convert(source, model, output, raw=False):
    command = ["php", str(ROOT / "batoco.php"), str(source),
               "-m", f"CPC{model}", "-o", str(output)]
    if raw:
        command.append("-r")
    return subprocess.run(command, capture_output=True, text=True, timeout=20)


def run_case(model, name, file, expected, image=None, expected_lines=None, filename=None):
    disk = WORK / f"{model}-{name}.dsk"
    disk.write_bytes(disk_image(file) if image is None else image)
    command = [str(WORK / "cpc-emulator"), str(model),
               str(WORK / "roms"), str(disk), expected]
    if filename is not None:
        command.extend(["--filename", filename])
    result = subprocess.run(command, capture_output=True, text=True, timeout=60)
    (WORK / f"{model}-{name}.txt").write_text(result.stdout + result.stderr)
    if result.returncode:
        raise RuntimeError(f"{model} {name} failed:\n{result.stdout}{result.stderr}")
    if expected_lines is not None:
        check_execution_output(result.stdout, expected_lines)
    if filename is not None and [line.strip() for line in result.stdout.splitlines()
                                 if line.strip()][-2:] != [expected, "Ready"]:
        raise RuntimeError(f"CPC {model} {name}: expected final {expected!r} then Ready:\n"
                           f"{result.stdout}")
    print(f"PASS: CPC {model} {name}: {expected}", flush=True)


def check_execution_output(transcript, expected_lines):
    """Compare ROM-printed values, never converter tokens or source literals."""
    # Ignore only PRINT's numeric padding and CR/LF convention, not line order,
    # missing/extra results, signs, decimal points or digits.
    lines = [" ".join(line.split()) for line in transcript.splitlines() if line.strip()]
    try:
        start = lines.index("RESULT BEGIN")
        end = lines.index("RESULT END", start + 1)
    except ValueError as error:
        raise RuntimeError(f"Missing execution delimiters:\n{transcript}") from error
    actual = lines[start + 1:end]
    if actual != expected_lines or lines[end + 1:] != ["Ready"]:
        raise RuntimeError(
            f"Execution output mismatch: expected {expected_lines!r} then Ready, "
            f"got {lines[start + 1:]!r}")


def run_execution_cases():
    # Hand-calculated answers are intentionally independent of cpc-basic.php.
    # Each small AMSDOS file uses disk_image(), NOT the production DSK exporter.
    cases = [
        ("numbers", [
            '20 PRINT "ZERO ";0',
            '30 PRINT "SMALL ";1;2;3;4;5',
            '35 PRINT "SMALL HIGH ";6;7;8;9;10;11',
            '40 PRINT "BYTE ";255;256',
            '50 PRINT "WORD ";32767;32768;65535',
            '60 PRINT "NEGATIVE ";-1;-256;-32768',
            '70 PRINT "FLOAT ";1.5;-2.25;0.125',
            '80 PRINT "EXPONENT ";1.25E2;1E-3*1000',
            '90 PRINT "BASES ";&FF;&X101010',
            '100 PRINT "ARITHMETIC ";2+3*4;(2+3)*4;7/2;2^5',
            '110 PRINT "SIGNED BASES ";&FFFF;&X1000000000000000',
        ], [
            "ZERO 0", "SMALL 1 2 3 4 5", "SMALL HIGH 6 7 8 9 10 11", "BYTE 255 256",
            "WORD 32767 32768 65535", "NEGATIVE -1 -256 -32768",
            "FLOAT 1.5 -2.25 0.125", "EXPONENT 125 1", "BASES 255 42",
            "ARITHMETIC 14 20 3.5 32",
            "SIGNED BASES -1 -32768",
        ]),
        ("assignment", [
            '20 LET total=12',
            '30 total=total*3+2',
            '40 count%=7:ratio!=1.5:label$="VALUE"',
            '50 PRINT label$;" ";total;count%;ratio!',
            '60 ratio!=ratio!/4:count%=count%-10',
            '70 PRINT "UPDATED ";total;count%;ratio!',
        ], ["VALUE 38 7 1.5", "UPDATED 38 -3 0.375"]),
        ("for-next", [
            '20 total=0',
            '30 FOR i=1 TO 5',
            '40 total=total+i',
            '50 NEXT i',
            '60 PRINT "SUM ";total',
            '70 FOR j=6 TO 0 STEP -2:total=total+j:NEXT j',
            '80 PRINT "DESCENDING ";total',
            '90 total=0',
            '100 FOR i=1 TO 3:FOR j=1 TO 2',
            '110 total=total+i*j',
            '120 NEXT j:NEXT i',
            '130 PRINT "NESTED ";total',
        ], ["SUM 15", "DESCENDING 27", "NESTED 18"]),
        ("branches", [
            '20 total=1:GOTO 50',
            '30 PRINT "WRONG GOTO":END',
            '50 GOSUB 200',
            '60 PRINT "RETURNED ";total',
            '70 total=total+1',
            '80 IF total<15 THEN 50',
            '90 GOTO 900',
            '200 total=total*2:GOSUB 300:RETURN',
            '300 total=total+3:RETURN',
        ], ["RETURNED 5", "RETURNED 15"]),
        ("data-read", [
            '20 DATA 12,-3,1.5,"GOTO"',
            '30 DATA 0.125,2.5E1',
            '40 READ a,b,c,label$,d,e',
            '50 PRINT label$;" ";a+b+c+d+e',
            '60 RESTORE:READ a:PRINT "RESTORED ";a',
            '70 RESTORE 30:READ d,e:PRINT "TARGET ";d;e',
        ], ["GOTO 35.625", "RESTORED 12", "TARGET 0.125 25"]),
    ]
    for model in (464, 6128):
        for name, body, expected in cases:
            source = WORK / f"execution-{name}.bas"
            source.write_text('\n'.join([
                '10 PRINT "RESULT BEGIN"', *body,
                '900 PRINT "RESULT END"', '910 END', '',
            ]))
            output = WORK / f"{model}-execution-{name}.bas"
            result = convert(source, model, output)
            if result.returncode:
                raise RuntimeError(result.stdout + result.stderr)
            run_case(model, f"execution-{name}", output.read_bytes(), "RESULT END",
                     expected_lines=expected)
    # A printed end marker alone must not hide incorrect/partial computation
    # or a failure to return to BASIC. Exercise the oracle against a real trace.
    transcript = (WORK / "6128-execution-data-read.txt").read_text()
    for bad in (
        transcript.replace("35.625", "35.5"),
        transcript.replace("RESTORED  12 ", ""),
        transcript.replace("RESULT END", "EXTRA RESULT\nRESULT END"),
        transcript.rsplit("Ready", 1)[0],
        transcript.replace("RESULT BEGIN", "MISSING BEGIN"),
        transcript.replace("RESULT END", "MISSING END"),
    ):
        try:
            check_execution_output(bad, cases[-1][2])
        except RuntimeError:
            continue
        raise RuntimeError("Execution oracle accepted incorrect or incomplete output")
    print("PASS: execution oracle rejects wrong, missing and extra results or missing Ready", flush=True)


def run_exported_disk(source, model, name, expected, extents=1,
                      output_basename="test.dsk", filename="TEST.BAS"):
    # Mount the converter's actual image, never the independent fixture.
    # Filename expectations are explicit test data, not exporter-derived names.
    exported = WORK / output_basename
    result = subprocess.run(
        ["php", str(ROOT / "batoco.php"), str(source), "-m", f"CPC{model}",
         "-dsk", "-o", str(exported)],
        capture_output=True, text=True, timeout=20)
    if result.returncode:
        raise RuntimeError(result.stdout + result.stderr)
    image = exported.read_bytes()
    # DATA directory starts after the disk and first track headers.
    directory = image[512:512 + 2048]
    stem, extension = filename.split(".")
    directory_name = (stem.ljust(8) + extension.ljust(3)).encode("ascii")
    entries = [directory[pos:pos + 32] for pos in range(0, 2048, 32)
               if directory[pos] == 0 and directory[pos + 1:pos + 12] == directory_name]
    if len(entries) != extents or [entry[12] for entry in entries] != list(range(extents)):
        raise RuntimeError(f"CPC {model} {name}: expected {extents} CP/M extents")
    run_case(model, name, b"", expected, image=image, filename=filename)


def run_disk_filename_cases():
    source = WORK / "disk-filenames.bas"
    # Compute the final message at runtime, after earlier statements execute.
    source.write_text('10 MODE 1\n20 a$="DISK NAME"\n30 a$=a$+" OK"\n'
                      '40 PRINT a$\n50 END\n')
    cases = [
        ("lowercase", "hello.dsk", "HELLO.BAS"),
        ("punctuation", "go!-1.dsk", "GO!-1.BAS"),
        ("truncated", "longfilename.dsk", "LONGFILE.BAS"),
    ]
    for model in (464, 6128):
        for name, basename, filename in cases:
            run_exported_disk(source, model, f"disk-filename-{name}",
                              "DISK NAME OK", output_basename=basename, filename=filename)


def cassette_pulses(image):
    """Independent CDT player: timing -> edges, never decode BASIC or CRCs."""
    if image[:10] != b"ZXTape!\x1a\x01\x14":
        raise RuntimeError("Unexpected CDT signature/version")
    pulses = []
    pos = 10
    while pos < len(image):
        kind = image[pos]
        pos += 1
        if kind == 0x20:
            pause, = struct.unpack_from("<H", image, pos)
            pos += 2
        elif kind == 0x11:
            pilot, sync1, sync2, zero, one, count, bits, pause = struct.unpack_from("<6HBH", image, pos)
            size = int.from_bytes(image[pos + 15:pos + 18], "little")
            pos += 18
            data = image[pos:pos + size]
            if len(data) != size or bits != 8:
                raise RuntimeError("Truncated or non-byte-aligned CDT record")
            pos += size
            # CDT durations are Spectrum 3.5 MHz ticks; CPC runs at 4 MHz.
            ticks = lambda value: (value * 8 + 3) // 7
            pulses.extend([ticks(pilot)] * count)
            pulses.extend([ticks(sync1), ticks(sync2)])
            for byte in data:
                for bit in range(7, -1, -1):
                    pulses.extend([ticks(one if byte & (1 << bit) else zero)] * 2)
        else:
            raise RuntimeError(f"Unsupported CDT block {kind:02x}")
        if pause:
            # Two edges preserve phase and leave a quiet gap before the pilot.
            pulses.extend([4000, max(1, pause - 1) * 4000])
    return b"".join(struct.pack("<I", pulse) for pulse in pulses)


def cdt_cpc_block_counts(image):
    """Count CDT records and CPC payload blocks in a generated container."""
    if image[:10] != b"ZXTape!\x1a\x01\x14":
        raise RuntimeError("Unexpected CDT signature/version")
    records = data_blocks = 0
    pos = 10
    while pos < len(image):
        kind = image[pos]
        pos += 1
        if kind == 0x20:
            pos += 2
        elif kind == 0x11:
            if pos + 18 > len(image):
                raise RuntimeError("Truncated CDT turbo block header")
            size = int.from_bytes(image[pos + 15:pos + 18], "little")
            data = image[pos + 18:pos + 18 + size]
            if len(data) != size:
                raise RuntimeError("Truncated CDT turbo block data")
            if data[:1] == b"\x16":
                data_blocks += 1
            pos += 18 + size
            records += 1
        else:
            raise RuntimeError(f"Unsupported CDT block {kind:02x}")
        if pos > len(image):
            raise RuntimeError("Truncated CDT block")
    return records, data_blocks


def run_cassette(model, name, source_text, expected, blocks, wav_rate=None, inverted=False):
    source = WORK / f"{model}-tape-{name}.bas"
    source.write_text(source_text)
    transport = f"wav-{wav_rate}-{'inverted' if inverted else 'normal'}" if wav_rate else "cdt"
    case = f"{model}-cassette-{name}" + (f"-{transport}" if wav_rate else "")
    output = WORK / f"{case}.{'wav' if wav_rate else 'cdt'}"
    options = ["-w", "-wr", str(wav_rate)] if wav_rate else ["-cdt"]
    if inverted:
        options.append("-wi")
    result = subprocess.run(
        ["php", str(ROOT / "batoco.php"), str(source), "-m", f"CPC{model}",
         *options, "-o", str(output)], capture_output=True, text=True, timeout=20)
    if result.returncode:
        raise RuntimeError(result.stdout + result.stderr)
    raw = WORK / f"{model}-tape-{name}-raw.bas"
    result = convert(source, model, raw, raw=True)
    if result.returncode:
        raise RuntimeError(result.stdout + result.stderr)
    payload = raw.read_bytes()
    if ((len(payload) + 2047) // 2048 != blocks
            or (blocks > 1 and payload.rfind(expected.encode()) < (blocks - 1) * 2048)):
        raise RuntimeError(f"CPC {model} cassette {name}: unsuitable block count/sentinel")
    # WAV goes straight to the deck: no CDT, reconstructed ideal pulse timings,
    # decoded cassette records or tokenized program is supplied to the emulator.
    image = output
    if not wav_rate:
        image = WORK / f"{model}-tape-{name}.pulses"
        image.write_bytes(cassette_pulses(output.read_bytes()))
    result = subprocess.run([str(WORK / "cpc-emulator"), str(model), str(WORK / "roms"),
                             str(image), expected, "wav" if wav_rate else "tape"],
                            capture_output=True, text=True, timeout=60)
    (WORK / f"{case}.txt").write_text(result.stdout + result.stderr)
    if result.returncode:
        raise RuntimeError(f"CPC {case} failed:\n{result.stdout}{result.stderr}")
    if wav_rate and f"WAV rate={wav_rate} " not in result.stderr:
        raise RuntimeError(f"CPC {case}: WAV deck did not confirm the requested sample rate")
    print(f"PASS: CPC {model} cassette {name} {transport} ({blocks} blocks): {expected}", flush=True)


def check_cassette_selection(result, expected, forbidden):
    """Require runtime output and final prompt; a typed RUN is not execution."""
    lines = [line.strip() for line in result.stdout.splitlines() if line.strip()]
    if (result.returncode or lines[-2:] != [expected, "Ready"]
            or lines.count(expected) != 1 or forbidden in result.stdout):
        raise RuntimeError(f"Wrong cassette selected or execution incomplete:\n"
                           f"{result.stdout}{result.stderr}")


def run_cassette_filename_cases():
    # Both programs are actual -cdt exports. Only their container headers are
    # removed when joining the deck; firmware sees pulses, not decoded names.
    cases = [
        ("normalized", "other.cdt", "OTHER", "wanted.cdt", "WANTED", "TARGET RAN"),
        # Differ only at character 16: a prefix-only comparison must fail.
        ("sixteen", "abcdefghijklmnoq.cdt", "ABCDEFGHIJKLMNOQ",
         "abcdefghijklmnop-extra.cdt", "ABCDEFGHIJKLMNOP", "TARGET RAN"),
        # The selected program spans two real cassette data blocks; the
        # unrelated one-block program is first on the same pulse deck.
        ("multi-block", "unrelated.cdt", "UNRELATED",
         "requested.cdt", "REQUESTED", "TARGET MULTI BLOCK OK"),
    ]
    for model in (464, 664, 6128):
        for name, wrong_basename, wrong_name, basename, filename, expected in cases:
            directory = WORK / f"{model}-cassette-name-{name}"
            directory.mkdir(exist_ok=True)
            exports = []
            for output_name, stored_name, role in (
                    (wrong_basename, wrong_name, "DECOY"),
                    (basename, filename, "TARGET")):
                source = directory / f"{role.lower()}.bas"
                if name == "multi-block" and role == "TARGET":
                    source.write_text(
                        '10 MODE 1\n'
                        + "".join(f'{line} REM {"X" * 200}\n'
                                  for line in range(20, 140, 10))
                        + f'140 PRINT "{expected}"\n150 END\n')
                else:
                    # Assemble the marker at runtime, rather than simply finding
                    # a source literal or echo of the requested cassette name.
                    source.write_text(f'10 MODE 1\n20 a$="{role}"\n'
                                      '30 a$=a$+" RAN"\n40 PRINT a$\n50 END\n')
                output = directory / output_name
                result = subprocess.run(
                    ["php", str(ROOT / "batoco.php"), str(source), "-m", f"CPC{model}",
                     "-cdt", "-o", str(output)], capture_output=True, text=True, timeout=20)
                if result.returncode:
                    raise RuntimeError(result.stdout + result.stderr)
                image = output.read_bytes()
                if name == "multi-block" and role == "TARGET":
                    raw = directory / "target-raw.bas"
                    result = convert(source, model, raw, raw=True)
                    if result.returncode:
                        raise RuntimeError(result.stdout + result.stderr)
                    payload = raw.read_bytes()
                    marker_at = payload.rfind(expected.encode())
                    raw_blocks = (len(payload) + 2047) // 2048
                    cdt_records, cdt_blocks = cdt_cpc_block_counts(image)
                    if (raw_blocks != 2 or marker_at <= 2048
                            or cdt_blocks != raw_blocks
                            or cdt_records != raw_blocks * 2):
                        raise RuntimeError(
                            f"CPC {model} named target is not a two-block tape "
                            f"with its completion marker beyond 2 KB "
                            f"(raw={len(payload)}, marker={marker_at}, "
                            f"CDT records={cdt_records}, data blocks={cdt_blocks})")
                # Initial pause (3), turbo record header (19), sync byte (1).
                # Assert the actual export's name, not a hand-built replacement.
                if (image[:13] != b"ZXTape!\x1a\x01\x14\x20\xd0\x07"
                        or image[13] != 0x11 or image[32] != 0x2C
                        or image[33:49] != stored_name.encode().ljust(16, b"\0")):
                    raise RuntimeError(f"Unexpected exported cassette name: {output}")
                exports.append(image)
            combined = exports[0] + exports[1][10:]
            (directory / "combined.cdt").write_bytes(combined)
            deck = directory / "combined.pulses"
            deck.write_bytes(cassette_pulses(combined))
            for selection, requested, selected_expected, forbidden in (
                    ("target", filename, expected, "DECOY RAN"),
                    ("decoy", wrong_name, "DECOY RAN", expected),
                    ("wildcard", None, "DECOY RAN", expected)):
                command = [str(WORK / "cpc-emulator"), str(model), str(WORK / "roms"),
                           str(deck), selected_expected]
                command += ["--tape-filename", requested] if requested else ["tape"]
                result = subprocess.run(command, capture_output=True, text=True, timeout=60)
                (directory / f"{selection}.txt").write_text(result.stdout + result.stderr)
                check_cassette_selection(result, selected_expected, forbidden)
                if requested and (f'Cassette selection: RUN"{requested}"; '
                                  f'|TAPE={int(model != 464)}') not in result.stderr:
                    raise RuntimeError("Named cassette command/transport was not confirmed")
                # The same real trace must not be accepted for the other
                # program. This guards the selection oracle's negative path.
                try:
                    check_cassette_selection(result, forbidden, selected_expected)
                except RuntimeError:
                    pass
                else:
                    raise RuntimeError("Cassette selection oracle accepted the wrong program")
                print(f"PASS: CPC {model} cassette name {name} {selection}: "
                      f"{selected_expected}, Ready", flush=True)

    run_duplicate_cassette_name_case()


def run_duplicate_cassette_name_case():
    """An explicit RUN of a duplicated name must execute its first tape match."""
    cassette_name = "DUPLICATE"
    first_marker = "FIRST DUPLICATE"
    later_marker = "LATER DUPLICATE"
    for model in (464, 664, 6128):
        directory = WORK / f"{model}-cassette-name-duplicate"
        exports = []
        for role in ("first", "later"):
            output_dir = directory / role
            output_dir.mkdir(parents=True, exist_ok=True)
            source = output_dir / "program.bas"
            source.write_text('10 MODE 1\n'
                              f'20 a$="{role.upper()}"\n'
                              '30 a$=a$+" DUPLICATE"\n'
                              '40 PRINT a$\n50 END\n')
            output = output_dir / f"{cassette_name}.cdt"
            result = subprocess.run(
                ["php", str(ROOT / "batoco.php"), str(source), "-m", f"CPC{model}",
                 "-cdt", "-o", str(output)],
                capture_output=True, text=True, timeout=20)
            if result.returncode:
                raise RuntimeError(result.stdout + result.stderr)
            image = output.read_bytes()
            if (image[:13] != b"ZXTape!\x1a\x01\x14\x20\xd0\x07"
                    or image[13] != 0x11 or image[32] != 0x2C
                    or image[33:49] != cassette_name.encode().ljust(16, b"\0")):
                raise RuntimeError(f"Unexpected duplicate-name cassette export: {output}")
            exports.append(image)

        # Keep both actual -cdt exports on one pulse-only deck. The emulator
        # receives no CDT headers or decoded cassette names.
        combined = exports[0] + exports[1][10:]
        deck = directory / "combined.pulses"
        deck.write_bytes(cassette_pulses(combined))
        result = subprocess.run(
            [str(WORK / "cpc-emulator"), str(model), str(WORK / "roms"),
             str(deck), first_marker, "--first-match-tape-filename", cassette_name],
            capture_output=True, text=True, timeout=60)
        (directory / "first-match.txt").write_text(result.stdout + result.stderr)
        check_cassette_selection(result, first_marker, later_marker)
        if (f'Cassette selection: first-match RUN"{cassette_name}"; '
                f'|TAPE={int(model != 464)}') not in result.stderr:
            raise RuntimeError(
                f"CPC {model} duplicate-name case did not confirm explicit first-match RUN")
        print(f"PASS: CPC {model} duplicate cassette name {cassette_name}: "
              f"{first_marker}, not {later_marker}; Ready", flush=True)


def damaged_tape_variants(image):
    """Mutate transport CRC bytes only, or stop the deck mid-record.

    CDT containers remain parseable: truncation is of the *played pulse
    stream*, not a malformed container rejected before reaching the ROM.
    """
    records = []
    pos = 10
    while pos < len(image):
        start = pos
        kind = image[pos]
        if kind == 0x20:
            pos += 3
            continue
        if kind != 0x11:
            raise RuntimeError("Unexpected damaged-tape fixture record")
        size = int.from_bytes(image[pos + 16:pos + 19], "little")
        data = pos + 19
        pos = data + size
        records.append((start, data, pos))
    if len(records) != 4 or pos != len(image):
        raise RuntimeError("Damaged-tape fixture must contain two header/data pairs")
    for index, (_, data, end) in enumerate(records):
        record = image[data:end]
        if (record[0] != (0x2C if index % 2 == 0 else 0x16)
                or record[-4:] != b"\xff" * 4 or (len(record) - 5) % 258):
            raise RuntimeError("Unexpected cassette record layout")
        for segment in range(data + 1, end - 4, 258):
            crc = binascii.crc_hqx(image[segment:segment + 256], 0xFFFF) ^ 0xFFFF
            if image[segment + 256:segment + 258] != crc.to_bytes(2, "big"):
                raise RuntimeError("Control fixture has an invalid CRC")

    # Check both the initial load and failure after a complete first block.
    for name, index in (("header-crc", 0), ("data-crc", 1), ("later-data-crc", 3)):
        _, data, end = records[index]
        crc_pos = end - 6  # Last segment's CRC, before the four-byte trailer.
        broken = bytearray(image)
        broken[crc_pos] ^= 1
        if [i for i, (a, b) in enumerate(zip(image, broken)) if a != b] != [crc_pos]:
            raise RuntimeError("CRC mutation changed more than its chosen CRC byte")
        yield name, bytes(broken), cassette_pulses(broken)

    for name, index in (("truncated-header", 0), ("truncated-data", 1),
                        ("truncated-later-data", 3)):
        start, _, end = records[index]
        prefix = len(cassette_pulses(image[:start]))
        pilot_count, = struct.unpack_from("<H", image, start + 11)
        # After sync and 128 bytes, stop halfway through a bit pulse.
        cut = prefix + (pilot_count + 2 + 128 * 16 + 7) * 4
        complete = cassette_pulses(image)
        if not prefix < cut < len(cassette_pulses(image[:end])):
            raise RuntimeError("Truncation did not fall inside the chosen record")
        pulses = bytearray(complete[:cut])
        last, = struct.unpack_from("<I", pulses, len(pulses) - 4)
        struct.pack_into("<I", pulses, len(pulses) - 4, max(1, last // 2))
        yield name, image, bytes(pulses)


def run_damaged_cassette_cases():
    """Negative ROM checks, intentionally separate from valid loads and WAV."""
    marker, sentinel = "DAMAGED PROGRAM START", "DAMAGED PROGRAM END"
    source = (f'10 PRINT "{marker}"\n'
              + "".join(f"{line} REM {'X' * 200}\n" for line in range(20, 170, 10))
              + f'170 PRINT "{sentinel}"\n180 END\n')
    for model in (464, 664, 6128):
        # The exact same program must run when intact, with an executable first
        # line in block one and the final sentinel beyond its 2048-byte boundary.
        run_cassette(model, "damage-control", source, sentinel, blocks=2)
        control = (WORK / f"{model}-cassette-damage-control.txt").read_text()
        if marker not in control:
            raise RuntimeError("Damage control did not execute its first line")
        image = (WORK / f"{model}-cassette-damage-control.cdt").read_bytes()
        for name, cdt, pulses in damaged_tape_variants(image):
            case = f"{model}-cassette-damaged-{name}"
            (WORK / f"{case}.cdt").write_bytes(cdt)
            deck = WORK / f"{case}.pulses"
            deck.write_bytes(pulses)
            command = [str(WORK / "cpc-emulator"), str(model), str(WORK / "roms"),
                       str(deck), sentinel, "damaged-tape"]
            try:
                result = subprocess.run(command, capture_output=True, text=True, timeout=60)
                transcript = result.stdout + result.stderr
            except subprocess.TimeoutExpired as error:
                # Keep partial evidence even if the host/emulator hangs.
                transcript = ((error.stdout or b"").decode(errors="replace")
                              + (error.stderr or b"").decode(errors="replace"))
                (WORK / f"{case}.txt").write_text(transcript + "\nHOST TIMEOUT\n")
                raise RuntimeError(f"CPC {case}: host timeout; transcript retained") from error
            (WORK / f"{case}.txt").write_text(transcript)
            safe_status = ("Damaged tape: status=waiting" in result.stderr
                           or "Damaged tape: status=reported-error" in result.stderr)
            reached_later_block = ("later" not in name
                                   or "CAS IN DIRECT=1" in result.stderr)
            if (result.returncode or marker in result.stdout or sentinel in result.stdout
                    or not safe_status or not reached_later_block):
                raise RuntimeError(f"CPC {case} failed:\n{transcript}")
            print(f"PASS: CPC {model} damaged cassette {name}: no program execution", flush=True)
        # Prove negative mode cannot simply pass any tape lacking error text.
        # Feeding the intact tape must be rejected on its very first PRINT.
        case = f"{model}-cassette-damaged-oracle-control"
        deck = WORK / f"{case}.pulses"
        deck.write_bytes(cassette_pulses(image))
        result = subprocess.run(
            [str(WORK / "cpc-emulator"), str(model), str(WORK / "roms"),
             str(deck), sentinel, "damaged-tape"],
            capture_output=True, text=True, timeout=60)
        (WORK / f"{case}.txt").write_text(result.stdout + result.stderr)
        if (result.returncode != 1 or marker not in result.stdout
                or "executed=1" not in result.stderr):
            raise RuntimeError(f"CPC {model}: damaged-tape oracle accepted intact program")
        print(f"PASS: CPC {model} damaged-tape oracle rejects program execution", flush=True)


def run_wav_container_cases():
    """RIFF/PCM boundaries only: no cassette records, CRCs or BASIC execution."""
    def chunk(tag, payload, pad=b"\0"):
        return tag + struct.pack("<I", len(payload)) + payload + (pad if len(payload) & 1 else b"")

    def riff(*chunks):
        body = b"WAVE" + b"".join(chunks)
        return b"RIFF" + struct.pack("<I", len(body)) + body

    def pcm(encoding=1, channels=1, rate=44100, byte_rate=None, align=1, bits=8):
        return struct.pack("<HHIIHH", encoding, channels, rate,
                           rate if byte_rate is None else byte_rate, align, bits)

    # Values straddle the unsigned midpoint; odd data size exposes padding leaks.
    samples = bytes([0, 255, 127, 128, 64, 192, 1])
    fmt = chunk(b"fmt ", pcm())
    data = chunk(b"data", samples)
    valid = riff(fmt, data)
    metadata = chunk(b"JUNK", b"\xff\0\xff") + chunk(b"LIST", b"INFOtest")
    positive = {
        "canonical-odd-data": (valid, 44100, samples),
        "single-low-sample": (riff(fmt, chunk(b"data", b"\x7f")), 44100, b"\x7f"),
        "single-high-sample": (riff(fmt, chunk(b"data", b"\x80")), 44100, b"\x80"),
        "even-data": (riff(fmt, chunk(b"data", samples[:-1])), 44100, samples[:-1]),
        "metadata-around-audio": (riff(metadata, fmt, metadata, data, metadata), 44100, samples),
        "odd-format-extension": (riff(chunk(b"fmt ", pcm() + b"\xff"), data), 44100, samples),
        "data-before-format": (riff(data, fmt), 44100, samples),
        "empty-metadata": (riff(chunk(b"JUNK", b""), fmt, data), 44100, samples),
        "minimum-rate": (riff(chunk(b"fmt ", pcm(rate=8000)), data), 8000, samples),
        "maximum-rate": (riff(chunk(b"fmt ", pcm(rate=192000)), data), 192000, samples),
    }
    negative = {
        "wrong-riff-tag": b"RIFX" + valid[4:],
        "wrong-wave-tag": valid[:8] + b"AVI " + valid[12:],
        "riff-length-too-short": valid[:4] + struct.pack("<I", len(valid) - 9) + valid[8:],
        "riff-length-too-long": valid[:4] + struct.pack("<I", len(valid) - 7) + valid[8:],
        "riff-length-overflow": valid[:4] + b"\xff" * 4 + valid[8:],
        "unaccounted-trailing-bytes": valid + b"\0\0",
        "no-chunks": riff(),
        "missing-format": riff(data),
        "missing-data": riff(fmt),
        "duplicate-format": riff(fmt, fmt, data),
        "duplicate-data": riff(fmt, data, data),
        # Duplicates after a complete valid pair must not be silently ignored.
        "late-format": riff(fmt, data, fmt),
        "empty-data": riff(fmt, chunk(b"data", b"")),
        "missing-data-pad": riff(fmt, chunk(b"data", samples, pad=b"")),
        "missing-metadata-pad": riff(fmt, data, chunk(b"JUNK", b"x", pad=b"")),
        "missing-interior-pad": riff(chunk(b"JUNK", b"x", pad=b""), fmt, data),
    }
    # Truncations with both stale and corrected RIFF lengths test the outer
    # length guard and inner chunk bounds separately, including partial headers.
    for length in range(12):
        negative[f"short-riff-header-{length}"] = valid[:length]
    for tag, payload in ((b"fmt ", pcm()), (b"data", samples), (b"JUNK", b"metadata")):
        prefix = b"" if tag == b"fmt " else fmt
        if tag == b"JUNK":
            prefix += data
        for length in range(1, 8):
            negative[f"{tag.hex()}-short-header-{length}"] = riff(prefix, chunk(tag, payload)[:length])
        for length in (0, len(payload) - 1):
            truncated = tag + struct.pack("<I", len(payload)) + payload[:length]
            negative[f"{tag.hex()}-short-payload-{length}"] = riff(prefix, truncated)
        negative[f"{tag.hex()}-oversized"] = riff(prefix, tag + b"\xff" * 4)
    for length in range(16):
        negative[f"short-format-{length}"] = riff(chunk(b"fmt ", pcm()[:length]), data)
    for label, fields in {
        "float": {"encoding": 3}, "extensible": {"encoding": 0xfffe},
        "encoding-high-byte": {"encoding": 257},
        "no-channels": {"channels": 0}, "stereo": {"channels": 2},
        "channels-high-byte": {"channels": 257},
        "16-bit": {"bits": 16}, "bits-high-byte": {"bits": 264},
        "zero-alignment": {"align": 0}, "wrong-alignment": {"align": 2},
        "alignment-high-byte": {"align": 257},
        "zero-rate": {"rate": 0}, "rate-below-minimum": {"rate": 7999},
        "rate-above-maximum": {"rate": 192001}, "rate-overflow": {"rate": 0xffffffff},
        "zero-byte-rate": {"byte_rate": 0}, "wrong-byte-rate": {"byte_rate": 44101},
    }.items():
        negative[label] = riff(chunk(b"fmt ", pcm(**fields)), data)
    negative["physical-truncation"] = valid[:-2]

    for name, (container, rate, expected_samples) in positive.items():
        path = WORK / f"wav-container-{name}.wav"
        path.write_bytes(container)
        result = subprocess.run([str(WORK / "cpc-emulator"), "--check-wav-container", str(path)],
                                capture_output=True, text=True, timeout=10)
        expected = (f"WAV rate={rate} samples={len(expected_samples)}\n"
                    + expected_samples.hex() + "\n"
                    + "".join("1" if value >= 128 else "0" for value in expected_samples) + "\n")
        if result.returncode != 0 or result.stdout != expected or result.stderr:
            raise RuntimeError(f"WAV container {name}: incorrect samples/playback:\n{result}")
        print(f"PASS: WAV container {name}: exact PCM bytes and playback levels", flush=True)
    for name, container in negative.items():
        path = WORK / f"wav-container-{name}.wav"
        path.write_bytes(container)
        result = subprocess.run([str(WORK / "cpc-emulator"), "--check-wav-container", str(path)],
                                capture_output=True, text=True, timeout=10)
        # Exact exit status excludes signals, loader failures and false passes.
        diagnostic = ("Invalid WAV: expected mono unsigned 8-bit PCM at 8000..192000 Hz\n"
                      if container else f"Empty input: {path}\n")
        if (result.returncode != 2 or result.stdout
                or result.stderr != diagnostic):
            raise RuntimeError(f"WAV container {name}: not a clean parser rejection:\n{result}")
        print(f"PASS: WAV container {name}: rejected clearly (exit 2)", flush=True)
    print(f"PASS: WAV containers: {len(positive)} valid, {len(negative)} invalid", flush=True)


def run_file_read_error_cases():
    """File-system failures in read_file, separate from WAV parsing failures."""
    executable = WORK / "cpc-emulator"
    with tempfile.TemporaryDirectory(prefix="file-read-errors-", dir=WORK) as directory:
        case_dir = Path(directory)
        missing = case_dir / "wav-input-does-not-exist.wav"
        result = subprocess.run(
            [str(executable), "--check-wav-container", str(missing)],
            capture_output=True, text=True, timeout=10)
        if (result.returncode != 2 or result.stdout
                or not result.stderr.startswith(f"Cannot open input '{missing}': ")):
            raise RuntimeError(f"Missing WAV input was not rejected clearly:\n{result}")
        print("PASS: missing WAV input reports an open error (exit 2)", flush=True)

        unreadable = case_dir / "wav-input-unreadable.wav"
        unreadable.write_bytes(b"unreadable input fixture")
        unreadable.chmod(0)
        run_as = {}
        can_test_unreadable = True
        if hasattr(os, "geteuid") and os.geteuid() == 0:
            try:
                import pwd
                unprivileged_uid = pwd.getpwnam("nobody").pw_uid
            except (ImportError, KeyError):
                print("SKIP: unreadable-file case needs an unprivileged account", flush=True)
                can_test_unreadable = False
            else:
                case_dir.chmod(0o755)

                def drop_privileges():
                    os.setuid(unprivileged_uid)

                run_as["preexec_fn"] = drop_privileges
        else:
            case_dir.chmod(0o755)
        if can_test_unreadable:
            result = subprocess.run(
                [str(executable), "--check-wav-container", str(unreadable)],
                capture_output=True, text=True, timeout=10, **run_as)
            if (result.returncode != 2 or result.stdout
                    or not result.stderr.startswith(
                        f"Cannot open input '{unreadable}': Permission denied")):
                raise RuntimeError(f"Unreadable WAV input was not rejected clearly:\n{result}")
            print("PASS: unreadable WAV input reports a permission error (exit 2)", flush=True)

        oversized = case_dir / "wav-input-over-limit.wav"
        with oversized.open("wb") as file:
            file.truncate(64 * 1024 * 1024 + 1)
        result = subprocess.run(
            [str(executable), "--check-wav-container", str(oversized)],
            capture_output=True, text=True, timeout=10)
        expected = (f"Input too large: {oversized} (67108865 bytes; "
                    "limit 67108864 bytes)\n")
        if result.returncode != 2 or result.stdout or result.stderr != expected:
            raise RuntimeError(f"Oversized WAV input was not rejected clearly:\n{result}")
        print("PASS: WAV input above 64 MiB reports its size limit (exit 2)", flush=True)

        if not hasattr(os, "mkfifo"):
            print("SKIP: FIFO seek-error case is unavailable on this platform", flush=True)
            return
        fifo = case_dir / "wav-input-nonseekable.fifo"
        os.mkfifo(fifo)
        process = subprocess.Popen(
            [str(executable), "--check-wav-container", str(fifo)],
            stdout=subprocess.PIPE, stderr=subprocess.PIPE, text=True)
        try:
            # Opening the writer releases the child's blocking fopen; closing it
            # leaves a valid non-seekable input on which SEEK_END must fail.
            with fifo.open("wb"):
                pass
            stdout, stderr = process.communicate(timeout=10)
        except Exception:
            process.kill()
            process.communicate()
            raise
        if (process.returncode != 2 or stdout
                or not stderr.startswith(f"Cannot seek to end of input '{fifo}': ")):
            raise RuntimeError(f"Non-seekable WAV input was not rejected clearly:\n"
                               f"exit={process.returncode}\nstdout={stdout}\nstderr={stderr}")
        print("PASS: non-seekable WAV input reports a seek error (exit 2)", flush=True)


def main():
    prepare()
    if sys.argv[1:] == ["--file-errors"]:
        run_file_read_error_cases()
        return
    if sys.argv[1:] == ["--wav-containers"]:
        run_wav_container_cases()
        return
    if sys.argv[1:] == ["--wav-motor"]:
        subprocess.run([str(WORK / "cpc-emulator"), "--check-wav-motor"],
                       check=True, timeout=30)
        return
    if sys.argv[1:] == ["--damaged-tapes"]:
        run_damaged_cassette_cases()
        return
    if sys.argv[1:] == ["--cassette-names"]:
        run_cassette_filename_cases()
        return
    if sys.argv[1:]:
        raise RuntimeError("Usage: cpc-emulator.py [--damaged-tapes|--cassette-names|--wav-motor|--wav-containers|--file-errors]")
    run_file_read_error_cases()
    run_wav_container_cases()
    subprocess.run([str(WORK / "cpc-emulator"), "--check-wav-motor"],
                   check=True, timeout=30)
    run_cassette_filename_cases()
    run_damaged_cassette_cases()
    run_disk_filename_cases()
    run_execution_cases()
    large = "".join(f"{line} REM {'X' * 200}\n" for line in range(10, 160, 10))
    # Stock 464, original OS/BASIC, no AMSDOS: exercise sample quantization
    # at the minimum supported rate, common playback rates and both polarities.
    for rate in (8000, 22050, 44100, 48000):
        for inverted in (False, True):
            run_cassette(464, "wav-smoke", '10 MODE 1\n20 PRINT "WAV AUDIO OK"\n30 END\n',
                         "WAV AUDIO OK", blocks=1, wav_rate=rate, inverted=inverted)
            run_cassette(464, "wav-multi-block",
                         large + '160 PRINT "WAV END OK"\n170 END\n',
                         "WAV END OK", blocks=2, wav_rate=rate, inverted=inverted)
    for model in (464, 664, 6128):
        run_cassette(model, "smoke", '10 MODE 1\n20 PRINT "CASSETTE OK"\n30 END\n',
                     "CASSETTE OK", blocks=1)
        run_cassette(model, "multi-block",
                     large + '160 PRINT "TAPE END OK"\n170 END\n', "TAPE END OK", blocks=2)
        if model != 464:
            run_cassette(model, "basic11", '10 FRAME\n20 PRINT "TAPE BASIC 1.1 OK"\n30 END\n',
                         "TAPE BASIC 1.1 OK", blocks=1)
            run_cassette(model, "multi-block-basic11",
                         large + '160 FRAME\n170 PRINT "TAPE BASIC 1.1 END OK"\n180 END\n',
                         "TAPE BASIC 1.1 END OK", blocks=2)
    source = WORK / "smoke.bas"
    source.write_text('10 MODE 1\n20 PRINT "CPC EMULATOR OK"\n30 END\n')
    large_source = WORK / "multi-extent.bas"
    large_source.write_text(
        "".join(f"{line} REM {'X' * 200}\n" for line in range(10, 1710, 10))
        + '1710 PRINT "DISK END OK"\n1720 END\n')
    for model in (464, 6128):
        run_exported_disk(source, model, "exported-dsk", "CPC EMULATOR OK")
        large_raw = WORK / f"{model}-multi-extent-raw.bas"
        result = convert(large_source, model, large_raw, raw=True)
        if result.returncode:
            raise RuntimeError(result.stdout + result.stderr)
        payload = large_raw.read_bytes()
        # Leave runtime workspace in both BASIC versions, while putting the
        # final executable lines beyond two complete 16 KB extents (header
        # excluded, conservatively). Source length alone cannot prove this.
        if not (32768 < len(payload) < 36 * 1024
                and payload.rfind(b"DISK END OK") > 32768):
            raise RuntimeError(f"CPC {model} multi-extent fixture has unsuitable size or sentinel")
        run_exported_disk(large_source, model, "exported-dsk-multi-extent",
                          "DISK END OK", extents=3)
        headered = WORK / f"{model}.bas"
        result = convert(source, model, headered)
        if result.returncode:
            raise RuntimeError(result.stdout + result.stderr)
        run_case(model, "amsdos", headered.read_bytes(), "CPC EMULATOR OK")
        raw = WORK / f"{model}-raw.bas"
        result = convert(source, model, raw, raw=True)
        if result.returncode:
            raise RuntimeError(result.stdout + result.stderr)
        # Headerless tokenized data is not an AMSDOS file. Add only a transport
        # header; use the actual -r bytes unchanged as the BASIC payload.
        header = headered.read_bytes()[:128]
        if headered.read_bytes()[128:] != raw.read_bytes():
            raise RuntimeError("Raw output differs from AMSDOS BASIC payload")
        run_case(model, "headerless-import", header + raw.read_bytes(),
                 "CPC EMULATOR OK")
    source11 = WORK / "basic11.bas"
    source11.write_text('10 FRAME\n20 PRINT "BASIC 1.1 OK"\n30 END\n')
    output11 = WORK / "basic11-output.bas"
    result = convert(source11, 6128, output11)
    if result.returncode:
        raise RuntimeError(result.stdout + result.stderr)
    run_case(6128, "basic11", output11.read_bytes(), "BASIC 1.1 OK")
    rejected = WORK / "basic10-rejected.bas"
    rejected.unlink(missing_ok=True)
    result = convert(source11, 464, rejected)
    if result.returncode != 2 or rejected.exists() or "FRAME" not in result.stdout + result.stderr:
        raise RuntimeError("CPC464 did not reject FRAME cleanly")
    print("PASS: CPC 464 converter rejected BASIC 1.1 FRAME", flush=True)
    run_case(464, "basic11-rejected", output11.read_bytes(), "Syntax error in 10")
    print("All CPC emulator checks passed.", flush=True)


if __name__ == "__main__":
    try:
        main()
    except (OSError, RuntimeError, subprocess.SubprocessError, tarfile.TarError) as error:
        print(f"FAIL: {error}", file=sys.stderr)
        sys.exit(1)
