#!/usr/bin/env python3
"""Boot SAMDOS in MAME and load/run a generated SAMDOS disk file."""

import hashlib
import math
import os
from pathlib import Path
import shutil
import subprocess
import sys


ROOT = Path(__file__).resolve().parent.parent
WORK = ROOT / "generated-artifacts" / "sam-emulator"
ROM_SHA1 = "c86601633fb61a8c517f7657aad9af4e6870f2ee"
DISK_SIZE = 819200
SECTOR_SIZE = 512
SECTORS_PER_TRACK = 10
HEADS = 2
FIRST_DATA_TRACK = 4


def required_file(variable, description):
    value = os.environ.get(variable)
    if not value:
        raise RuntimeError(
            f"Set {variable} to a local {description}; the test does not fetch firmware."
        )
    path = Path(value).expanduser().resolve()
    if not path.is_file():
        raise RuntimeError(f"{variable} does not name a file: {path}")
    return path


def data_sector_address(index):
    if index < 760:
        return FIRST_DATA_TRACK + index // SECTORS_PER_TRACK, 0, index % SECTORS_PER_TRACK + 1
    side_index = index - 760
    return side_index // SECTORS_PER_TRACK, 1, side_index % SECTORS_PER_TRACK + 1


def make_samdos_boot_disk(sbt_path, output_path):
    content = sbt_path.read_bytes()
    if len(content) < 251 or content[247:251] != b"BOO\xd4":
        raise RuntimeError(
            "SAMDOS SBT is missing the SAM ROM's BOOT signature at byte offset 247."
        )

    first_capacity = SECTOR_SIZE - 9 - 2
    next_capacity = SECTOR_SIZE - 2
    sectors = 1 + max(
        0, math.ceil((len(content) - first_capacity) / next_capacity)
    )
    if sectors > 1560:
        raise RuntimeError("SAMDOS SBT does not fit on an 800K MGT disk.")

    page_size = 16384
    remainder = len(content) % page_size
    header = bytes(
        (
            19,
            remainder & 0xFF,
            (remainder >> 8) & 0xFF,
            0x09,
            0x80,
            0xFF,
            0xFF,
            len(content) // page_size,
            0x5F,
        )
    )

    image = bytearray(DISK_SIZE)
    cursor = 0
    for index in range(sectors):
        track, head, sector_number = data_sector_address(index)
        offset = (
            (track * HEADS + head) * SECTORS_PER_TRACK + sector_number - 1
        ) * SECTOR_SIZE
        sector = bytearray(SECTOR_SIZE)
        if index == 0:
            sector[: len(header)] = header
            start = len(header)
            capacity = first_capacity
        else:
            start = 0
            capacity = next_capacity

        count = min(capacity, len(content) - cursor)
        sector[start : start + count] = content[cursor : cursor + count]
        cursor += count

        if index + 1 < sectors:
            next_track, next_head, next_sector = data_sector_address(index + 1)
            sector[-2] = next_track | (0x80 if next_head else 0)
            sector[-1] = next_sector
        image[offset : offset + SECTOR_SIZE] = sector

    if cursor != len(content):
        raise RuntimeError("Could not place the complete SAMDOS boot file.")
    signature_offset = (FIRST_DATA_TRACK * HEADS * SECTORS_PER_TRACK) * SECTOR_SIZE + 0x100
    if image[signature_offset : signature_offset + 4] != b"BOO\xd4":
        raise RuntimeError("Generated SAMDOS boot disk has an invalid BOOT sector.")
    output_path.write_bytes(image)


def write_mame_script(path, screenshot_path):
    path.write_text(
        "\n".join(
            (
                "local keyboard = manager.machine.natkeyboard",
                "keyboard.in_use = true",
                "emu.wait(20)",
                "keyboard:post(' ')",
                "emu.wait(8)",
                "keyboard:post('BOOT')",
                "emu.wait(1)",
                "keyboard:post_coded('{ENTER}')",
                "emu.wait(20)",
                "keyboard:post('DEVICE D2')",
                "emu.wait(1)",
                "keyboard:post_coded('{ENTER}')",
                "emu.wait(3)",
                "keyboard:post('LOAD \"SAMTEST\"')",
                "emu.wait(1)",
                "keyboard:post_coded('{ENTER}')",
                "emu.wait(25)",
                "local screen = manager.machine.screens[':screen']",
                "if not screen then error('SAM screen is unavailable') end",
                "local pixel = screen:pixel(0, 0)",
                "local red = math.floor(pixel / 65536) % 256",
                "local green = math.floor(pixel / 256) % 256",
                "local blue = pixel % 256",
                "if red < 64 or green > 16 or blue > 16 then",
                "  error(string.format('BORDER 2 did not run (pixel %08x)', pixel))",
                "end",
                f"local snapshot_error = screen:snapshot({str(screenshot_path)!r})",
                "if snapshot_error then error(snapshot_error) end",
                "print('SAM_DISK_RUNTIME_PASS')",
                "",
            )
        ),
        encoding="utf-8",
    )


def main():
    WORK.mkdir(parents=True, exist_ok=True)
    mame = os.environ.get("MAME_BIN") or shutil.which("mame")
    if not mame:
        raise RuntimeError("MAME was not found; set MAME_BIN to its executable.")

    rom_path = required_file("SAM_ROM_PATH", "SAM ROM 3.1 image")
    if hashlib.sha1(rom_path.read_bytes()).hexdigest() != ROM_SHA1:
        raise RuntimeError("SAM_ROM_PATH must be the 32 KB ROM 3.1 image (ROM31).")
    sbt_path = required_file("SAMDOS2_SBT_PATH", "SAMDOS 2.2 boot SBT")

    rom_directory = WORK / "mame-roms" / "samcoupe"
    rom_directory.mkdir(parents=True, exist_ok=True)
    shutil.copyfile(rom_path, rom_directory / "rom31.z5")

    source_path = WORK / "sam-disk-test.bas"
    source_path.write_text(
        '10 BORDER 2\n20 PRINT "SAM EMULATOR PASS"\n30 STOP\n', encoding="ascii"
    )
    tape_path = WORK / "sam-disk-test.tap"
    conversion = subprocess.run(
        [
            "php",
            str(ROOT / "batoco.php"),
            str(source_path),
            "-m",
            "SAM",
            "-n",
            "SAMTEST",
            "-a",
            "10",
            "-o",
            str(tape_path),
        ],
        cwd=ROOT,
        capture_output=True,
        text=True,
        timeout=30,
    )
    disk_path = WORK / "sam-disk-test.dsk"
    if conversion.returncode != 0 or not disk_path.is_file():
        raise RuntimeError(
            "Could not generate the SAMDOS disk:\n"
            + conversion.stdout
            + conversion.stderr
        )

    boot_disk = WORK / "samdos2-boot.dsk"
    make_samdos_boot_disk(sbt_path, boot_disk)
    screenshot_path = WORK / "sam-disk-pass.png"
    script_path = WORK / "sam-disk-test.lua"
    write_mame_script(script_path, screenshot_path)

    command = [
        mame,
        "samcoupe",
        "-rompath",
        str(WORK / "mame-roms"),
        "-bios",
        "31",
        "-flop1",
        str(boot_disk),
        "-flop2",
        str(disk_path),
        "-autoboot_delay",
        "1",
        "-autoboot_script",
        str(script_path),
        "-seconds_to_run",
        "100",
        "-video",
        "none",
        "-sound",
        "none",
        "-skip_gameinfo",
    ]
    result = subprocess.run(
        command,
        cwd=WORK,
        capture_output=True,
        text=True,
        timeout=180,
    )
    output = result.stdout + result.stderr
    if result.returncode != 0 or "SAM_DISK_RUNTIME_PASS" not in output:
        raise RuntimeError(
            "MAME did not confirm the generated SAMDOS disk ran:\n" + output[-5000:]
        )
    if not screenshot_path.is_file():
        raise RuntimeError("MAME did not save the SAM runtime screenshot.")
    print("SAM MAME disk load/run passed; screenshot: " + str(screenshot_path))


if __name__ == "__main__":
    try:
        main()
    except (OSError, RuntimeError, subprocess.TimeoutExpired) as error:
        print(f"SAM emulator check failed: {error}", file=sys.stderr)
        sys.exit(1)
