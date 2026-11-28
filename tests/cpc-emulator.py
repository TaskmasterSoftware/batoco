#!/usr/bin/env python3
"""Run generated CPC BASIC in the original ROMs, using a pinned chips core.

Requires Python 3, PHP and a C compiler. Network access is needed on the first
run only; third-party sources, ROMs and outputs stay in generated-artifacts/.
"""
import hashlib
import io
import os
from pathlib import Path
import struct
import subprocess
import tarfile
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


def run_case(model, name, file, expected, image=None):
    disk = WORK / f"{model}-{name}.dsk"
    disk.write_bytes(disk_image(file) if image is None else image)
    result = subprocess.run([str(WORK / "cpc-emulator"), str(model),
                             str(WORK / "roms"), str(disk), expected],
                            capture_output=True, text=True, timeout=60)
    (WORK / f"{model}-{name}.txt").write_text(result.stdout + result.stderr)
    if result.returncode:
        raise RuntimeError(f"{model} {name} failed:\n{result.stdout}{result.stderr}")
    print(f"PASS: CPC {model} {name}: {expected}", flush=True)


def run_exported_disk(source, model, name, expected, extents=1):
    # Keep TEST.BAS as the internal name expected by the ROM runner. Mount the
    # converter's actual image, never the independent single-extent fixture.
    exported = WORK / "test.dsk"
    result = subprocess.run(
        ["php", str(ROOT / "batoco.php"), str(source), "-m", f"CPC{model}",
         "-dsk", "-o", str(exported)],
        capture_output=True, text=True, timeout=20)
    if result.returncode:
        raise RuntimeError(result.stdout + result.stderr)
    image = exported.read_bytes()
    # DATA directory starts after the disk and first track headers.
    directory = image[512:512 + 2048]
    entries = [directory[pos:pos + 32] for pos in range(0, 2048, 32)
               if directory[pos] == 0 and directory[pos + 1:pos + 12] == b"TEST    BAS"]
    if len(entries) != extents or [entry[12] for entry in entries] != list(range(extents)):
        raise RuntimeError(f"CPC {model} {name}: expected {extents} CP/M extents")
    run_case(model, name, b"", expected, image=image)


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


def main():
    prepare()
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
