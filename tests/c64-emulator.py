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
PROGRAM_NAME = "d64test"
EXPECTED_OUTPUT = "D64 RUN OK"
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
    source = WORK / "smoke.bas"
    prg = WORK / f"{PROGRAM_NAME}.prg"
    disk = WORK / f"{PROGRAM_NAME}.d64"
    log_path = WORK / "vice.log"
    source.write_text(
        f'10 PRINT "{EXPECTED_OUTPUT}"\n'
        "20 END\n",
        encoding="ascii",
    )

    conversion = subprocess.run(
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
    if conversion.returncode != 0 or not disk.is_file():
        raise RuntimeError(
            "Could not generate the C64 disk image:\n"
            + conversion.stdout
            + conversion.stderr
        )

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

        # Let the BASIC RUN keystroke complete before pausing the CPU to read
        # the screen through VICE's loopback-only monitor.
        time.sleep(0.5)
        screen = read_screen(monitor_port)
        normalized = screen.casefold()
        required = (
            f'load"{PROGRAM_NAME}",8',
            f"searching for {PROGRAM_NAME}",
            "loading",
            EXPECTED_OUTPUT.casefold(),
            "ready.",
        )
        missing = [item for item in required if item not in normalized]
        if missing:
            raise RuntimeError(
                "C64 did not show the expected disk load and BASIC output. "
                f"Missing: {', '.join(missing)}\nScreen:\n{screen}"
            )

        version = subprocess.run(
            [vice, "-version"],
            capture_output=True,
            text=True,
            timeout=10,
        )
        version_text = (version.stdout + version.stderr).strip().splitlines()
        print(f"VICE: {version_text[0] if version_text else 'version unknown'}")
        print(f"PASS: C64 loaded {PROGRAM_NAME} from D64 and displayed {EXPECTED_OUTPUT}")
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
