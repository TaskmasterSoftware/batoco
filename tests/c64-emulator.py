#!/usr/bin/env python3
"""Load and run a generated D64 in VICE, then inspect the C64 screen."""

import os
from pathlib import Path
import re
import shutil
import socket
import subprocess
import time


ROOT = Path(__file__).resolve().parent.parent
WORK = ROOT / "generated-artifacts" / "c64-emulator"
PROGRAM_NAME = "longload"
EXPECTED_OUTPUT = "LONG C64 DISK LOAD OK"
MINIMUM_DATA_SECTORS = 16
PROGRESS_LINES = 120
MAX_CYCLES = "100000000"
CONTROL_FLOW_CASES = (
    {
        "name": "goto",
        "source": (
            '10 PRINT "GOTO TEST"\n'
            "20 GOTO 50\n"
            '30 PRINT "WRONG BRANCH"\n'
            "40 END\n"
            '50 PRINT "GOTO PASS"\n'
            "60 END\n"
        ),
        "expected": ("GOTO PASS",),
        "forbidden": ("WRONG BRANCH",),
    },
    {
        "name": "if",
        "source": (
            "10 A=1\n"
            "20 IF A=1 THEN 50\n"
            '30 PRINT "WRONG BRANCH"\n'
            "40 END\n"
            '50 PRINT "IF PASS"\n'
            "60 END\n"
        ),
        "expected": ("IF PASS",),
        "forbidden": ("WRONG BRANCH",),
    },
    {
        "name": "for-next",
        "source": (
            "10 S=0\n"
            "20 FOR I=1 TO 3\n"
            "30 S=S+I\n"
            "40 NEXT I\n"
            '50 PRINT "FOR LOOP";S\n'
            "60 END\n"
        ),
        "expected": ("FOR LOOP", "6"),
        "forbidden": (),
    },
)


def read_log(path):
    try:
        return path.read_text(errors="replace")
    except FileNotFoundError:
        return ""


def read_screen(port):
    with socket.create_connection(("127.0.0.1", port), timeout=3) as monitor:
        monitor.settimeout(0.25)
        try:
            monitor.recv(4096)
        except socket.timeout:
            pass

        monitor.sendall(b"screen\n")
        response = bytearray()
        deadline = time.monotonic() + 5
        while time.monotonic() < deadline:
            try:
                chunk = monitor.recv(4096)
            except socket.timeout:
                continue
            if not chunk:
                break
            response.extend(chunk)
            screen_start = response.find(b"Displaying 40x25 screen")
            if screen_start >= 0 and re.search(
                rb"\(C:\$[0-9a-fA-F]+\)\s*$", response[screen_start:]
            ):
                break

    text = response.decode("ascii", errors="replace")
    if "Displaying 40x25 screen" not in text:
        raise RuntimeError("VICE did not return the C64 screen through its monitor.")
    return text


def convert_to_disk(name, source_text, minimum_size=0):
    source = WORK / f"{name}.bas"
    prg = WORK / f"{name}.prg"
    disk = WORK / f"{name}.d64"
    source.write_text(source_text, encoding="ascii")
    prg.unlink(missing_ok=True)
    disk.unlink(missing_ok=True)
    conversion = subprocess.run(
        [
            "php",
            str(ROOT / "batoco.php"),
            str(source),
            "-m",
            "C64",
            "-n",
            name,
            "-o",
            str(prg),
        ],
        cwd=ROOT,
        capture_output=True,
        text=True,
        timeout=30,
    )
    if conversion.returncode != 0 or not prg.is_file():
        raise RuntimeError(
            "Could not generate the C64 program:\n"
            + conversion.stdout
            + conversion.stderr
        )
    prg_size = prg.stat().st_size
    if prg_size <= minimum_size:
        raise RuntimeError(
            f"Generated C64 program {name} is only {prg_size} bytes; "
            f"expected more than {minimum_size} bytes."
        )

    disk_conversion = subprocess.run(
        [
            "php",
            str(ROOT / "batoco.php"),
            str(source),
            "-m",
            "C64",
            "-d",
            "-n",
            name,
            "-dn",
            "BATOCO",
            "-o",
            str(prg),
        ],
        cwd=ROOT,
        capture_output=True,
        text=True,
        timeout=30,
    )
    if disk_conversion.returncode != 0 or not disk.is_file():
        raise RuntimeError(
            "Could not generate the C64 disk image:\n"
            + disk_conversion.stdout
            + disk_conversion.stderr
        )
    return disk, prg_size


def run_disk_in_vice(vice, name, disk, expected, forbidden=()):
    log_path = WORK / f"{name}.vice.log"
    stdout_path = WORK / f"{name}.vice.stdout.log"
    # Do not let a previous run's success message satisfy this run's checks.
    log_path.unlink(missing_ok=True)
    stdout_path.unlink(missing_ok=True)
    with socket.socket() as probe:
        probe.bind(("127.0.0.1", 0))
        monitor_port = probe.getsockname()[1]

    command = [
        vice,
        "-default",
        "-console",
        "-sounddev",
        "dummy",
        "-remotemonitor",
        "-remotemonitoraddress",
        f"ip4://127.0.0.1:{monitor_port}",
        "-autostartprgmode",
        "1",
        "-autostart",
        f"{disk}:{name}",
        "-limitcycles",
        MAX_CYCLES,
        "-logfile",
        str(log_path),
    ]

    process = None
    try:
        with stdout_path.open("w", encoding="utf-8") as output:
            process = subprocess.Popen(
                command,
                cwd=WORK,
                stdout=output,
                stderr=subprocess.STDOUT,
                env={**os.environ, "DISPLAY": ""},
            )

        deadline = time.monotonic() + 45
        while time.monotonic() < deadline:
            log = read_log(log_path)
            if "AUTOSTART: Error" in log:
                raise RuntimeError("VICE could not autostart the D64:\n" + log[-4000:])
            if "AUTOSTART: Done." in log:
                break
            if process.poll() is not None:
                raise RuntimeError(
                    "VICE exited before completing the disk load:\n" + log[-4000:]
                )
            time.sleep(0.1)
        else:
            raise RuntimeError(
                "VICE did not finish loading the D64 within 45 seconds:\n"
                + read_log(log_path)[-4000:]
            )

        # Poll until the expected output and READY prompt prove the program ended.
        screen = ""
        run_deadline = time.monotonic() + 30
        while time.monotonic() < run_deadline:
            screen = read_screen(monitor_port)
            normalized = screen.casefold()
            if (
                all(marker.casefold() in normalized for marker in expected)
                and "ready." in normalized
            ):
                break
            if process.poll() is not None:
                raise RuntimeError(
                    f"VICE exited before {name} reached its expected output:\n"
                    + read_log(log_path)[-4000:]
                    + "\nScreen:\n"
                    + screen
                )
            time.sleep(0.25)
        else:
            raise RuntimeError(
                f"C64 did not reach the expected output for {name} after loading the D64."
                f"\nExpected: {', '.join(expected)}\nScreen:\n{screen}"
            )

        normalized = screen.casefold()
        unexpected = [marker for marker in forbidden if marker.casefold() in normalized]
        if unexpected:
            raise RuntimeError(
                f"C64 displayed forbidden output for {name}: {', '.join(unexpected)}"
                f"\nScreen:\n{screen}"
            )
        return screen
    finally:
        if process is not None and process.poll() is None:
            process.terminate()
            try:
                process.wait(timeout=5)
            except subprocess.TimeoutExpired:
                process.kill()
                process.wait(timeout=5)


def main():
    vice = os.environ.get("C64_VICE_BIN") or shutil.which("x64sc")
    if not vice:
        raise RuntimeError(
            "VICE x64sc was not found. Install VICE with its C64 and 1541 ROMs."
        )

    WORK.mkdir(parents=True, exist_ok=True)
    source_lines = [
        f'{line_number} PRINT "LOADING C64 DISK BLOCK {line_number // 10:03d}"'
        for line_number in range(10, PROGRESS_LINES * 10 + 10, 10)
    ]
    marker_line = PROGRESS_LINES * 10 + 10
    source_lines.extend(
        [
            f'{marker_line} PRINT "{EXPECTED_OUTPUT}"',
            f"{marker_line + 10} END",
        ]
    )
    long_disk, prg_size = convert_to_disk(
        PROGRAM_NAME,
        "\n".join(source_lines) + "\n",
        MINIMUM_DATA_SECTORS * 254,
    )
    run_disk_in_vice(vice, PROGRAM_NAME, long_disk, (EXPECTED_OUTPUT,))

    for case in CONTROL_FLOW_CASES:
        disk, _ = convert_to_disk(case["name"], case["source"])
        run_disk_in_vice(
            vice,
            case["name"],
            disk,
            case["expected"],
            case["forbidden"],
        )
        print(
            f"PASS: C64 loaded {case['name']} D64 and displayed "
            f"{', '.join(case['expected'])}"
        )

    version = subprocess.run(
        [vice, "-version"],
        capture_output=True,
        text=True,
        timeout=10,
    )
    version_text = (version.stdout + version.stderr).strip().splitlines()
    print(f"VICE: {version_text[0] if version_text else 'version unknown'}")
    print(
        f"PASS: C64 loaded {PROGRAM_NAME} ({prg_size} bytes, "
        f"more than {MINIMUM_DATA_SECTORS} D64 data sectors) and displayed "
        f"{EXPECTED_OUTPUT}"
    )


if __name__ == "__main__":
    try:
        main()
    except (OSError, RuntimeError, subprocess.SubprocessError) as error:
        raise SystemExit(str(error))
