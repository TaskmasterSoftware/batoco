#!/usr/bin/env python3
"""Load generated Oric TAP files in Phosphoric and check BASIC screen output."""

import argparse
import os
from pathlib import Path
import shutil
import subprocess
import sys


ROOT = Path(__file__).resolve().parent.parent
WORK = ROOT / "generated-artifacts" / "oric-emulator"
SOURCE = WORK / "phosphoric-src"
UPSTREAM = "https://github.com/benedictemarty/Phosphoric.git"
UPSTREAM_REVISION = "36d77e4d0aa2a32be1f09e650cc959ba209b1c00"
PROGRAMS = (
    ("ORIC1", "oric1", "ORIC1-ROM-TEST", "ORIC-1 EMULATOR PASS", b"\x4c\x59\xea"),
    ("ATMOS", "atmos", "ATMOS-ROM-TEST", "ATMOS EMULATOR PASS", b"\x4c\xcc\xec"),
)
MAX_CYCLES = "15000000"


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
    for machine, _, _, _, signature in programs:
        env_name = f"{machine}_ROM_PATH"
        value = os.environ.get(env_name)
        if not value:
            raise RuntimeError(
                f"{env_name} is required. Set it to a legally obtained "
                f"{machine} 16 KB BASIC ROM image; ROMs are not distributed "
                "with this test."
            )
        path = Path(value).expanduser().resolve()
        if not path.is_file():
            raise RuntimeError(f"{env_name} does not point to a file: {path}")
        if path.stat().st_size != 16 * 1024:
            raise RuntimeError(f"{env_name} must be exactly 16384 bytes: {path}")
        with path.open("rb") as rom_file:
            if rom_file.read(3) != signature:
                expected = "BASIC 1.0" if machine == "ORIC1" else "Atmos-compatible BASIC"
                raise RuntimeError(
                    f"{env_name} is not a recognized {expected} ROM "
                    f"(expected signature {signature.hex(' ')}): {path}"
                )
        roms[machine] = path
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
        f'10 PRINT "{marker}"\n20 END\n',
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


def run_program(emulator, machine, rom, tape, name, marker):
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


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument(
        "--model",
        choices=("oric1", "atmos"),
        help="run only one model; by default both are required",
    )
    args = parser.parse_args()
    programs = tuple(
        program for program in PROGRAMS
        if args.model is None or program[1] == args.model
    )
    roms = require_roms(programs)
    emulator = ensure_emulator()
    for machine, emulator_model, name, marker, _ in programs:
        tape = convert(machine, name, marker)
        run_program(emulator, emulator_model, roms[machine], tape, name, marker)
    print("All selected Oric emulator checks passed.")


if __name__ == "__main__":
    try:
        main()
    except (OSError, RuntimeError, subprocess.SubprocessError) as error:
        print(str(error), file=sys.stderr)
        raise SystemExit(1)
