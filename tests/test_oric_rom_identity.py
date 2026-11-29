#!/usr/bin/env python3
"""Firmware-free regression tests for Oric ROM identity checks."""

import contextlib
import importlib.util
import io
import os
from pathlib import Path
import subprocess
import tempfile
import unittest
from unittest.mock import patch


SPEC = importlib.util.spec_from_file_location(
    "oric_emulator", Path(__file__).with_name("oric-emulator.py")
)
ORIC = importlib.util.module_from_spec(SPEC)
SPEC.loader.exec_module(ORIC)


class RomIdentityTests(unittest.TestCase):
    def setUp(self):
        self.directory = tempfile.TemporaryDirectory()
        self.addCleanup(self.directory.cleanup)
        self.work = Path(self.directory.name)
        work_patch = patch.object(ORIC, "WORK", self.work)
        work_patch.start()
        self.addCleanup(work_patch.stop)

    def verify_banner(self, screen, revision):
        def emulate(command, **kwargs):
            Path(command[-1]).write_text(screen, encoding="ascii")
            return subprocess.CompletedProcess(command, 0, stdout="test boot log")

        with patch.object(ORIC, "run", side_effect=emulate):
            with contextlib.redirect_stdout(io.StringIO()):
                ORIC.verify_rom_revision(
                    "emulator", "atmos", self.work / "unused.rom", "test", revision
                )

    def test_stock_banners(self):
        for banner in (
            "ORIC EXTENDED BASIC V1.1uk",
            "ORIC EXTENDED BASIC V1.1",
        ):
            with self.subTest(banner=banner):
                self.verify_banner(banner + "\nReady\n", "1.1")

    def test_wrong_revisions_and_blank_boot_are_rejected(self):
        for banner in (
            "",
            "ORIC EXTENDED BASIC V1.0",
            "ORIC EXTENDED BASIC V1.12",
            "ORIC EXTENDED BASIC V1.21",
            "Oric Ext.Basic 1.22uk",
            "BASIC V1.1",
            "Oric V1.1",
        ):
            with self.subTest(banner=banner):
                with self.assertRaisesRegex(RuntimeError, "ROM identity mismatch"):
                    self.verify_banner(banner, "1.1")

    def test_modified_revision_is_separate(self):
        self.verify_banner("Oric Ext.Basic 1.22uk\nReady\n", "1.22uk")
        with self.assertRaisesRegex(RuntimeError, "ROM identity mismatch"):
            self.verify_banner("ORIC EXTENDED BASIC V1.1uk", "1.22uk")

    def test_shared_signature_and_spoofed_banner_do_not_prove_stock_identity(self):
        # Construct fake bytes, never a copy or modification of firmware.
        fake = bytearray(16384)
        fake[:3] = b"\x4c\xcc\xec"
        banner = b"ORIC EXTENDED BASIC V1.1uk"
        fake[32:32 + len(banner)] = banner
        rom = self.work / "fake.rom"
        rom.write_bytes(fake)
        with patch.dict(os.environ, {"ATMOS_ROM_PATH": str(rom)}, clear=True):
            with self.assertRaisesRegex(RuntimeError, "not an identified stock"):
                ORIC.require_roms([ORIC.PROGRAMS[1]])

    def test_missing_rom_fails_explicitly(self):
        with patch.dict(os.environ, {}, clear=True):
            with self.assertRaisesRegex(RuntimeError, "ATMOS_ROM_PATH is required"):
                ORIC.require_roms([ORIC.PROGRAMS[1]])

    def test_invalid_size_and_entry_signature_fail(self):
        rom = self.work / "invalid.rom"
        with patch.dict(os.environ, {"ATMOS_ROM_PATH": str(rom)}, clear=True):
            for data, message in (
                (b"too short", "must be exactly 16384"),
                (bytes(16384), "expected signature"),
            ):
                with self.subTest(message=message):
                    rom.write_bytes(data)
                    with self.assertRaisesRegex(RuntimeError, message):
                        ORIC.require_roms([ORIC.PROGRAMS[1]])


if __name__ == "__main__":
    unittest.main()
