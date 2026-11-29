#!/usr/bin/env python3
"""Load generated Oric TAP files and verify execution without pointer repair."""

import argparse
import hashlib
import os
from pathlib import Path
import re
import shutil
import subprocess
import sys


ROOT = Path(__file__).resolve().parent.parent
WORK = ROOT / "generated-artifacts" / "oric-emulator"
SOURCE = WORK / "phosphoric-src"
UPSTREAM = "https://github.com/benedictemarty/Phosphoric.git"
UPSTREAM_REVISION = "36d77e4d0aa2a32be1f09e650cc959ba209b1c00"
PROGRAMS = (
    (
        "ORIC1_ROM_PATH",
        "ORIC1",
        "oric1",
        "ORIC1-ROM-TEST",
        "ORIC-1 EMULATOR PASS",
        b"\x4c\x59\xea",
        "1.0",
    ),
    (
        "ATMOS_ROM_PATH",
        "ATMOS",
        "atmos",
        "ATMOS-ROM-TEST",
        "ATMOS EMULATOR PASS",
        b"\x4c\xcc\xec",
        "1.1",
    ),
)
MODIFIED_ATMOS_PROGRAM = (
    "ATMOS_MODIFIED_ROM_PATH",
    "ATMOS",
    "atmos",
    "atmos-modified",
    "ATMOS MODIFIED ROM TEST",
    b"\x4c\xcc\xec",
    "1.22uk",
)
MAX_CYCLES = "15000000"
BOOT_CYCLES = MAX_CYCLES
# MAME's src/mame/tangerine/oric.cpp identifies these full-image fingerprints.
# These are metadata only, not firmware or firmware download locations.
STOCK_ATMOS_SHA1 = {
    "589ff66fac8e06d65af3369491faa67a71f1322a": "BASIC 1.1 UK (bas11_uk)",
    "9451a1a09d8f75944dbd6f91193fc360f1de80ac": "BASIC 1.1 (basic11b)",
}
CASSETTE_CYCLES = "60000000"
CASSETTE_DUMP_CYCLE = "40000000"
CASSETTE_RUN_CYCLE = "45000000"


def run(command, *, cwd=ROOT, timeout=120, **kwargs):
    return subprocess.run(
        [str(part) for part in command],
        cwd=cwd,
        check=True,
        timeout=timeout,
        **kwargs,
    )


def require_roms(programs):
    roms = {}
    for env_name, _, _, _, _, signature, _ in programs:
        value = os.environ.get(env_name)
        if not value:
            raise RuntimeError(
                f"{env_name} is required. Set it to a legally obtained "
                f"16 KB BASIC ROM image; ROMs are not distributed "
                "with this test."
            )
        path = Path(value).expanduser().resolve()
        if not path.is_file():
            raise RuntimeError(f"{env_name} does not point to a file: {path}")
        if path.stat().st_size != 16 * 1024:
            raise RuntimeError(f"{env_name} must be exactly 16384 bytes: {path}")
        with path.open("rb") as rom_file:
            if rom_file.read(3) != signature:
                expected = (
                    "Oric-1 BASIC 1.0"
                    if env_name == "ORIC1_ROM_PATH"
                    else "Atmos-family BASIC"
                )
                raise RuntimeError(
                    f"{env_name} is not a recognized {expected} ROM "
                    f"(expected signature {signature.hex(' ')}): {path}"
                )
        digest = hashlib.sha1(path.read_bytes()).hexdigest()
        if env_name == "ATMOS_ROM_PATH" and digest not in STOCK_ATMOS_SHA1:
            raise RuntimeError(
                f"{env_name} is not an identified stock Atmos BASIC 1.1 ROM "
                f"(SHA-1 {digest}). Supported identities: "
                + ", ".join(STOCK_ATMOS_SHA1.values())
                + ". Modified ROMs must use ATMOS_MODIFIED_ROM_PATH."
            )
        print(f"ROM {env_name}: SHA-1 {digest}")
        roms[env_name] = path
    return roms


def ensure_emulator():
    WORK.mkdir(parents=True, exist_ok=True)
    if SOURCE.exists() and (SOURCE / ".git").exists():
        revision = subprocess.run(
            ["git", "-C", str(SOURCE), "rev-parse", "HEAD"],
            check=True,
            capture_output=True,
            text=True,
            timeout=10,
        ).stdout.strip()
        if revision != UPSTREAM_REVISION:
            shutil.rmtree(SOURCE)
    elif SOURCE.exists():
        shutil.rmtree(SOURCE)

    if not SOURCE.exists():
        SOURCE.mkdir(parents=True)
        run(["git", "init"], cwd=SOURCE)
        run(["git", "remote", "add", "origin", UPSTREAM], cwd=SOURCE)
        run(
            ["git", "fetch", "--depth=1", "origin", UPSTREAM_REVISION],
            cwd=SOURCE,
            timeout=120,
        )
        run(["git", "checkout", "--detach", "FETCH_HEAD"], cwd=SOURCE)

    revision = subprocess.run(
        ["git", "-C", str(SOURCE), "rev-parse", "HEAD"],
        check=True,
        capture_output=True,
        text=True,
        timeout=10,
    ).stdout.strip()
    if revision != UPSTREAM_REVISION:
        raise RuntimeError(
            f"Phosphoric source revision mismatch: expected {UPSTREAM_REVISION}, "
            f"found {revision}"
        )

    run(
        ["make", "SDL2=0", "PICOTLS=0", "-j2"],
        cwd=SOURCE,
        timeout=300,
        stdout=subprocess.DEVNULL,
    )
    executables = list((SOURCE / "build").glob("*/bin/phosphoric"))
    if len(executables) != 1 or not os.access(executables[0], os.X_OK):
        raise RuntimeError("Could not locate the headless Phosphoric executable.")
    print(f"Phosphoric source: {revision}")
    return executables[0]


def convert(machine, name, marker):
    source = WORK / f"{name}.bas"
    tape = WORK / f"{name}.tap"
    tape.unlink(missing_ok=True)
    source.write_text(
        f'10 A=1\n20 PRINT "{marker}"\n30 END\n',
        encoding="ascii",
    )
    run(
        [
            "php",
            ROOT / "batoco.php",
            source,
            "-m",
            machine,
            "-n",
            name,
            "-o",
            tape,
        ],
        timeout=30,
        stdout=subprocess.PIPE,
        stderr=subprocess.STDOUT,
        text=True,
    )
    if not tape.is_file() or tape.stat().st_size <= 20:
        raise RuntimeError(f"Converter did not create a valid-sized TAP file for {name}.")
    return tape


def verify_rom_revision(emulator, emulator_model, rom, name, expected_revision):
    """Check the boot banner so a shared entry signature cannot imply a revision."""
    screen_path = WORK / f"{name}.rom-identity.screen.txt"
    screen_path.unlink(missing_ok=True)
    result = run(
        [
            emulator,
            "-n",
            "--no-config",
            "-m",
            emulator_model,
            "-r",
            rom,
            "-c",
            BOOT_CYCLES,
            "--screenshot-text",
            screen_path,
        ],
        cwd=WORK,
        timeout=60,
        stdout=subprocess.PIPE,
        stderr=subprocess.STDOUT,
        text=True,
    )
    (WORK / f"{name}.rom-identity.emulator.log").write_text(
        result.stdout, encoding="utf-8"
    )
    if not screen_path.is_file():
        raise RuntimeError(
            f"{emulator_model} did not produce a boot-screen capture for ROM "
            f"identity verification."
        )
    screen = screen_path.read_text(encoding="ascii", errors="replace")
    normalized_screen = re.sub(r"\s+", " ", screen).casefold()
    revision = re.escape(expected_revision.casefold())
    # The stock UK ROM says V1.1uk; basic11b says V1.1. Do not match 1.12,
    # 1.21 or 1.22uk as 1.1. Full-image identity is checked separately above.
    if expected_revision == "1.1":
        revision += "(?:uk)?"
    revision_pattern = re.compile(rf"(?<![a-z0-9.])v?{revision}(?![a-z0-9.])")
    if (
        "oric" not in normalized_screen
        or "basic" not in normalized_screen
        or not revision_pattern.search(normalized_screen)
    ):
        raise RuntimeError(
            f"{name} ROM identity mismatch: expected an Oric BASIC "
            f"{expected_revision} boot banner.\nCaptured screen:\n{screen}"
        )
    print(f"PASS: {name} ROM identified as Oric BASIC {expected_revision}")


def read_tap_program(tape, expected_name):
    image = tape.read_bytes()
    if image[:4] != b"\x16\x16\x16\x24" or len(image) < 14:
        raise RuntimeError(f"{tape.name} has an invalid Oric TAP leader or header.")
    header = image[4:13]
    name_end = image.find(b"\0", 13)
    if name_end < 0:
        raise RuntimeError(f"{tape.name} has no terminated filename.")
    name = image[13:name_end].decode("ascii")
    start = (header[6] << 8) | header[7]
    end = (header[4] << 8) | header[5]
    if name != expected_name or header[2] != 0 or start != 0x0501 or end < start:
        raise RuntimeError(
            f"{tape.name} has an unexpected BASIC header: "
            f"name={name!r}, type={header[2]:02X}, range=${start:04X}-${end:04X}"
        )
    data_start = name_end + 1
    program = image[data_start:data_start + end - start + 1]
    if len(program) != end - start + 1 or len(program) < 8:
        raise RuntimeError(f"{tape.name} does not contain its full BASIC program.")
    return image, data_start, program


def make_malformed_pointer_control(tape, name):
    image, data_start, program = read_tap_program(tape, tape.stem)
    original_pointer = int.from_bytes(program[:2], "little")
    if original_pointer <= 0x0501 or original_pointer >= 0xC000:
        raise RuntimeError(
            f"{tape.name} has an invalid first line pointer to begin with: "
            f"${original_pointer:04X}"
        )
    broken = bytearray(image)
    broken[data_start:data_start + 2] = b"\0\0"
    control = WORK / f"{name}-malformed-pointer.tap"
    control.write_bytes(broken)
    _, _, control_program = read_tap_program(control, tape.stem)
    if control_program[:2] != b"\0\0" or control_program[2:] != program[2:]:
        raise RuntimeError("Malformed-pointer control changed more than its first pointer.")
    return control, bytes(control_program)


def run_fast_import(emulator, machine, rom, tape, name, marker):
    screen_path = WORK / f"{name}.screen.txt"
    screen_path.unlink(missing_ok=True)
    result = run(
        [
            emulator,
            "-n",
            "--no-config",
            "-m",
            machine,
            "-r",
            rom,
            "-t",
            tape,
            "-f",
            "-c",
            MAX_CYCLES,
            "--screenshot-text",
            screen_path,
        ],
        cwd=WORK,
        timeout=60,
        stdout=subprocess.PIPE,
        stderr=subprocess.STDOUT,
        text=True,
    )
    (WORK / f"{name}.emulator.log").write_text(result.stdout, encoding="utf-8")
    if not screen_path.is_file():
        raise RuntimeError(f"{machine} emulator did not produce a text-screen capture.")
    screen = screen_path.read_text(encoding="ascii", errors="replace")
    lines = [line.strip().upper() for line in screen.splitlines()]
    visible_lines = [line for line in lines if line]
    if (
        marker not in visible_lines
        or visible_lines[-1:] != ["READY"]
        or "ERROR" in screen.upper()
    ):
        raise RuntimeError(
            f"{machine} did not display the expected program output {marker!r}.\n"
            f"Captured screen:\n{screen}"
        )
    print(f"PASS: {machine} loaded {tape.name} and displayed {marker}")


def run_cassette_case(
    emulator, machine, rom, tape, name, marker, expected_program, *, expect_marker
):
    case = "cassette" if expect_marker else "malformed"
    screen_path = WORK / f"{name}.{case}.screen.txt"
    memory_path = WORK / f"{name}.{case}.ram.bin"
    log_path = WORK / f"{name}.{case}.emulator.log"
    for path in (screen_path, memory_path, log_path):
        path.unlink(missing_ok=True)

    # The native auto-typer uses Oric-1's key map: its shifted "2" (@)
    # produces a quote on the stock Atmos UK keyboard. Modified Atmos ROMs
    # have their own layouts, so keep their original input separately.
    stock_atmos = machine == "atmos" and name != MODIFIED_ATMOS_PROGRAM[3]
    load_keys = 'CLOAD@@\\n' if stock_atmos else 'CLOAD""\\n'
    result = run(
        [
            emulator,
            "--no-config",
            "-m",
            machine,
            "-r",
            rom,
            "-t",
            tape,
            "--tape-signal",
            "-n",
            "-c",
            CASSETTE_CYCLES,
            "--type-keys",
            f"12000000:{load_keys}",
            "--type-keys",
            f"{CASSETTE_RUN_CYCLE}:RUN\\n",
            "--dump-ram-at",
            f"{CASSETTE_DUMP_CYCLE}:{memory_path}",
            "--screenshot-text",
            screen_path,
        ],
        cwd=WORK,
        timeout=180,
        stdout=subprocess.PIPE,
        stderr=subprocess.STDOUT,
        text=True,
    )
    log_path.write_text(result.stdout, encoding="utf-8")
    if "Signal-level cassette enabled" not in result.stdout:
        raise RuntimeError(f"{machine} did not enable signal-level cassette loading.")
    if "BASIC rechain:" in result.stdout:
        raise RuntimeError(
            f"{machine} emulator repaired BASIC line pointers during cassette loading."
        )
    if not memory_path.is_file() or memory_path.stat().st_size != 65536:
        raise RuntimeError(f"{machine} did not produce the expected 64 KB RAM capture.")
    memory = memory_path.read_bytes()
    loaded = memory[0x0501:0x0501 + len(expected_program)]
    if loaded != expected_program:
        mismatch = next(
            (index for index, (actual, expected) in enumerate(zip(loaded, expected_program))
             if actual != expected),
            min(len(loaded), len(expected_program)),
        )
        raise RuntimeError(
            f"{machine} cassette-loaded bytes differ from the TAP at "
            f"${0x0501 + mismatch:04X}."
        )
    if not screen_path.is_file():
        raise RuntimeError(f"{machine} emulator did not produce a text-screen capture.")
    screen = screen_path.read_text(encoding="ascii", errors="replace")
    visible_lines = [line.strip().upper() for line in screen.splitlines() if line.strip()]
    marker_visible = marker in screen.upper()
    if marker_visible != expect_marker:
        raise RuntimeError(
            f"{machine} {'did not display' if expect_marker else 'unexpectedly displayed'} "
            f"{marker!r}.\n"
            f"Captured screen:\n{screen}"
        )
    if visible_lines[-1:] != ["READY"] or "ERROR" in screen.upper():
        raise RuntimeError(
            f"{machine} {case} run did not stop cleanly at Ready.\n"
            f"Captured screen:\n{screen}"
        )
    if expect_marker:
        print(
            f"PASS: {machine} ROM CLOAD read {tape.name} without pointer repair, "
            f"loaded the exact BASIC bytes, and displayed {marker}"
        )
    else:
        print(
            f"PASS: {machine} malformed-pointer control stayed unchanged and did not "
            f"display {marker}"
        )


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument(
        "--model",
        choices=("oric1", "atmos", "atmos-modified"),
        help=(
            "run only one ROM profile; by default Oric-1 and stock Atmos are "
            "required, plus the modified Atmos ROM when configured"
        ),
    )
    args = parser.parse_args()
    programs = list(PROGRAMS)
    if args.model is None and os.environ.get("ATMOS_MODIFIED_ROM_PATH"):
        programs.append(MODIFIED_ATMOS_PROGRAM)
    if args.model == "atmos-modified":
        programs = [MODIFIED_ATMOS_PROGRAM]
    elif args.model is not None:
        programs = [program for program in programs if program[2] == args.model]
    roms = require_roms(programs)
    emulator = ensure_emulator()
    for env_name, machine, emulator_model, name, marker, _, banner in programs:
        verify_rom_revision(
            emulator,
            emulator_model,
            roms[env_name],
            name,
            banner,
        )
        tape = convert(machine, name, marker)
        _, _, valid_program = read_tap_program(tape, name)
        malformed_tape, malformed_program = make_malformed_pointer_control(tape, name)
        run_fast_import(emulator, emulator_model, roms[env_name], tape, name, marker)
        run_cassette_case(
            emulator,
            emulator_model,
            roms[env_name],
            tape,
            name,
            marker,
            valid_program,
            expect_marker=True,
        )
        run_cassette_case(
            emulator,
            emulator_model,
            roms[env_name],
            malformed_tape,
            name,
            marker,
            malformed_program,
            expect_marker=False,
        )
    print("All selected Oric emulator checks passed.")


if __name__ == "__main__":
    try:
        main()
    except (OSError, RuntimeError, subprocess.SubprocessError) as error:
        print(str(error), file=sys.stderr)
        raise SystemExit(1)
