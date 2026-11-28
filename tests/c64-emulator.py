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


def main():
    vice = os.environ.get("C64_VICE_BIN") or shutil.which("x64sc")
    if not vice:
        raise RuntimeError(
            "VICE x64sc was not found. Install VICE with its C64 and 1541 ROMs."
        )

    WORK.mkdir(parents=True, exist_ok=True)
    source = WORK / f"{PROGRAM_NAME}.bas"
    prg = WORK / f"{PROGRAM_NAME}.prg"
    disk = WORK / f"{PROGRAM_NAME}.d64"
    log_path = WORK / "vice.log"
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
    source.write_text("\n".join(source_lines) + "\n", encoding="ascii")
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
            PROGRAM_NAME,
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
    if prg_size <= MINIMUM_DATA_SECTORS * 254:
        raise RuntimeError(
            f"Generated C64 program is only {prg_size} bytes; "
            f"expected it to span more than {MINIMUM_DATA_SECTORS} D64 data sectors."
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
            PROGRAM_NAME,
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

    # Do not let a previous run's success message satisfy this run's checks.
    log_path.unlink(missing_ok=True)
    (WORK / "vice.stdout.log").unlink(missing_ok=True)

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
        f"{disk}:{PROGRAM_NAME}",
        "-limitcycles",
        MAX_CYCLES,
        "-logfile",
        str(log_path),
    ]

    process = None
    try:
        with (WORK / "vice.stdout.log").open("w", encoding="utf-8") as output:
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

        # Long BASIC programs keep running after autostart has loaded them.
        # Poll the monitor screen until the final marker and READY prompt appear.
        screen = ""
        run_deadline = time.monotonic() + 30
        while time.monotonic() < run_deadline:
            screen = read_screen(monitor_port)
            normalized = screen.casefold()
            if EXPECTED_OUTPUT.casefold() in normalized and "ready." in normalized:
                break
            if process.poll() is not None:
                raise RuntimeError(
                    "VICE exited before the long BASIC program reached its final marker:\n"
                    + read_log(log_path)[-4000:]
                    + "\nScreen:\n"
                    + screen
                )
            time.sleep(0.25)
        else:
            raise RuntimeError(
                "C64 did not reach the final marker after loading the named multi-sector "
                f"program.\nScreen:\n{screen}"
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
    finally:
        if process is not None and process.poll() is None:
            process.terminate()
            try:
                process.wait(timeout=5)
            except subprocess.TimeoutExpired:
                process.kill()
                process.wait(timeout=5)


if __name__ == "__main__":
    try:
        main()
    except (OSError, RuntimeError, subprocess.SubprocessError) as error:
        raise SystemExit(str(error))
