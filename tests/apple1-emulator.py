#!/usr/bin/env python3
"""Run a converted Woz BASIC workspace in the NTVAO Apple I emulator."""

from pathlib import Path
import shutil
import subprocess
import sys


ROOT = Path(__file__).resolve().parent.parent
WORK = ROOT / "generated-artifacts" / "apple1-emulator"
SOURCE = WORK / "ntvao-src"
UPSTREAM = "https://github.com/davidly/ntvao.git"
UPSTREAM_REVISION = "fa030307c2dd918db12ebc8e0b74958086e2ab7a"
EMULATOR = SOURCE / "ntvao"
WORKSPACE_START = 0x0800
WORKSPACE_END = 0x1000
LOW_MEMORY_START = 0x004A
LOW_MEMORY_END = 0x00FF
PROGRAM_POINTER = 0x00CA
BASIC_WARM_START = "E2B3"
SOURCE_LISTING = (
    "10 A=2\n"
    "20 B=A+4\n"
    "30 PRINT B\n"
    "40 IF B=6 THEN 70\n"
    '50 PRINT "IF FAIL"\n'
    "60 GOTO 80\n"
    '70 PRINT "IF PASS"\n'
    "75 GOTO 90\n"
    '80 PRINT "GOTO FAIL"\n'
    '90 PRINT "GOTO PASS"\n'
    "100 END\n"
)
EXPECTED_OUTPUT_LINES = ("6", "IF PASS", "GOTO PASS")
FORBIDDEN_OUTPUT = ("IF FAIL", "GOTO FAIL")


def run(command, *, cwd=ROOT, timeout=120, **kwargs):
    return subprocess.run(
        [str(part) for part in command],
        cwd=cwd,
        check=True,
        timeout=timeout,
        **kwargs,
    )


def ensure_emulator():
    WORK.mkdir(parents=True, exist_ok=True)
    git = shutil.which("git")
    if not git:
        raise RuntimeError("git is required to fetch the pinned NTVAO emulator.")
    if not shutil.which("make") or not shutil.which("g++"):
        raise RuntimeError("make and g++ are required to build the NTVAO emulator.")

    if SOURCE.exists() and (SOURCE / ".git").is_dir():
        revision = run(
            [git, "-C", SOURCE, "rev-parse", "HEAD"],
            timeout=10,
            capture_output=True,
            text=True,
        ).stdout.strip()
        if revision != UPSTREAM_REVISION:
            shutil.rmtree(SOURCE)
    elif SOURCE.exists():
        shutil.rmtree(SOURCE)

    if not SOURCE.exists():
        SOURCE.mkdir(parents=True)
        run([git, "init"], cwd=SOURCE, timeout=10, capture_output=True, text=True)
        run(
            [git, "remote", "add", "origin", UPSTREAM],
            cwd=SOURCE,
            timeout=10,
            capture_output=True,
            text=True,
        )
        run(
            [git, "fetch", "--depth=1", "origin", UPSTREAM_REVISION],
            cwd=SOURCE,
            timeout=180,
            capture_output=True,
            text=True,
        )
        run(
            [git, "checkout", "--detach", "FETCH_HEAD"],
            cwd=SOURCE,
            timeout=10,
            capture_output=True,
            text=True,
        )

    revision = run(
        [git, "-C", SOURCE, "rev-parse", "HEAD"],
        timeout=10,
        capture_output=True,
        text=True,
    ).stdout.strip()
    if revision != UPSTREAM_REVISION:
        raise RuntimeError(
            f"NTVAO source revision mismatch: expected {UPSTREAM_REVISION}, "
            f"found {revision}."
        )

    build_log = WORK / "build.log"
    build = subprocess.run(
        ["make", "-C", str(SOURCE), "-j2"],
        cwd=ROOT,
        capture_output=True,
        text=True,
        timeout=300,
    )
    build_log.write_text(build.stdout + build.stderr, encoding="utf-8")
    if build.returncode != 0 or not EMULATOR.is_file():
        raise RuntimeError(
            f"Could not build NTVAO at {UPSTREAM_REVISION}.\n"
            f"See {build_log} for the compiler output."
        )
    print(f"NTVAO source revision: {revision}")
    return EMULATOR


def write_apple1_hex(path, segments):
    with path.open("w", encoding="ascii", newline="\n") as image:
        for address, data in segments:
            for offset in range(0, len(data), 16):
                line = data[offset : offset + 16]
                byte_text = " ".join(f"{byte:02X}" for byte in line)
                image.write(f"{address + offset:04X}: {byte_text}\n")


def make_machine_image(workspace, output_path):
    if len(workspace) != WORKSPACE_END - WORKSPACE_START:
        raise RuntimeError(
            f"Converted workspace is {len(workspace)} bytes; "
            f"expected {WORKSPACE_END - WORKSPACE_START}."
        )

    first_program_byte = next(
        (offset for offset, value in enumerate(workspace) if value != 0), None
    )
    if first_program_byte is None:
        raise RuntimeError("Converted workspace contains no BASIC program bytes.")

    program_start = WORKSPACE_END - (len(workspace) - first_program_byte)
    low_memory = bytearray(LOW_MEMORY_END - LOW_MEMORY_START + 1)
    low_memory[0:2] = WORKSPACE_START.to_bytes(2, "little")
    low_memory[2:4] = WORKSPACE_END.to_bytes(2, "little")
    pointer_offset = PROGRAM_POINTER - LOW_MEMORY_START
    low_memory[pointer_offset : pointer_offset + 2] = program_start.to_bytes(
        2, "little"
    )

    write_apple1_hex(
        output_path,
        ((LOW_MEMORY_START, low_memory), (WORKSPACE_START, workspace)),
    )


def convert_fixture():
    fixture = WORK / "woz-control-flow-source.bas"
    output_base = WORK / "woz-control-flow-emulator"
    workspace_path = output_base.with_suffix(".bas")
    fixture.write_text(SOURCE_LISTING, encoding="ascii")
    workspace_path.unlink(missing_ok=True)

    conversion = subprocess.run(
        [
            "php",
            str(ROOT / "batoco.php"),
            str(fixture),
            "-m",
            "APPLE1",
            "-ap",
            "WOZ",
            "-o",
            str(output_base),
        ],
        cwd=ROOT,
        capture_output=True,
        text=True,
        timeout=30,
    )
    if conversion.returncode != 0 or not workspace_path.is_file():
        raise RuntimeError(
            "Could not convert the Apple I Woz BASIC fixture:\n"
            + conversion.stdout
            + conversion.stderr
        )
    return workspace_path, workspace_path.read_bytes()


def verify_execution(emulator, workspace):
    image_path = WORK / "woz-control-flow.hex"
    keyboard_path = WORK / "woz-control-flow.keyboard"
    transcript_path = WORK / "woz-control-flow.emulator.log"
    make_machine_image(workspace, image_path)
    keyboard_path.write_bytes(b"RUN\r\x11")
    transcript_path.unlink(missing_ok=True)

    result = subprocess.run(
        [
            str(emulator),
            "-x",
            f"-a:{BASIC_WARM_START}",
            f"-l:{keyboard_path}",
            str(image_path),
        ],
        cwd=WORK,
        capture_output=True,
        text=True,
        timeout=30,
    )
    transcript = result.stdout + result.stderr
    transcript_path.write_text(transcript, encoding="utf-8")
    if result.returncode != 0:
        raise RuntimeError(
            f"NTVAO exited with status {result.returncode}.\n{transcript}"
        )

    output_lines = [
        line.strip()
        for line in transcript.replace("\r\n", "\n").replace("\r", "\n").splitlines()
    ]
    positions = []
    for expected in EXPECTED_OUTPUT_LINES:
        if expected not in output_lines:
            raise RuntimeError(
                f"NTVAO output is missing expected BASIC output {expected!r}.\n"
                f"{transcript}"
            )
        positions.append(output_lines.index(expected))

    if positions != sorted(positions):
        raise RuntimeError(
            f"NTVAO output was not in the expected order "
            f"{EXPECTED_OUTPUT_LINES!r}.\n{transcript}"
        )
    for forbidden in FORBIDDEN_OUTPUT:
        if forbidden in transcript:
            raise RuntimeError(
                f"NTVAO took an incorrect BASIC branch ({forbidden!r}).\n"
                f"{transcript}"
            )

    print("Woz BASIC emulator output: 6, IF PASS, GOTO PASS")
    print("Incorrect IF and GOTO branches were not executed.")
    print(f"Transcript: {transcript_path.relative_to(ROOT)}")


def main():
    if not shutil.which("php"):
        raise RuntimeError("php is required to convert the Woz BASIC fixture.")
    emulator = ensure_emulator()
    workspace_path, workspace = convert_fixture()
    print(f"Converted workspace: {workspace_path.relative_to(ROOT)}")
    verify_execution(emulator, workspace)
    print("Apple I Woz BASIC emulator check passed.")


if __name__ == "__main__":
    try:
        main()
    except (OSError, subprocess.SubprocessError, RuntimeError) as error:
        print(f"Apple I emulator check failed: {error}", file=sys.stderr)
        sys.exit(1)
