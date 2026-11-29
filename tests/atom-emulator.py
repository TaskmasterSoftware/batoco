#!/usr/bin/env python3
"""Load and run a generated Atom UEF in the headless jsbeeb emulator."""

import hashlib
import json
import os
from pathlib import Path
import select
import signal
import subprocess
import sys
import time


ROOT = Path(__file__).resolve().parent.parent
WORK = ROOT / "generated-artifacts" / "atom-emulator"
MCP_VERSION = "4.7.0"
JSBEEB_VERSION = "2.28.1"
TAPE_NAME = "ATOM-DEMO"
EXPECTED_OUTPUT = "ATOM NEAR LIMIT PASS"
LOAD_ADDRESS = 0x2900
SCREEN_MEMORY_ADDRESS = 0x8000
MAX_PROGRAM_SIZE = SCREEN_MEMORY_ADDRESS - LOAD_ADDRESS
FILLER_LINE_COUNT = 200


def atom_basic_source(target_size):
    """Build an Atom BASIC program with an exact encoded memory-image size."""
    final_body = f'PRINT "{EXPECTED_OUTPUT}"'
    end_body = "END"
    filler_bytes = (
        target_size
        - 3 * (FILLER_LINE_COUNT + 2)
        - 2
        - len(final_body)
        - len(end_body)
    )
    if filler_bytes < FILLER_LINE_COUNT * len("REM "):
        raise ValueError("Target image is too small for the filler program.")

    base_length, extra_bytes = divmod(filler_bytes, FILLER_LINE_COUNT)
    source_lines = []
    encoded_program = bytearray()
    for index in range(FILLER_LINE_COUNT):
        line_number = (index + 1) * 10
        body_length = base_length + (index < extra_bytes)
        body = "REM " + "X" * (body_length - len("REM "))
        source_lines.append(f"{line_number} {body}")
        encoded_program.extend(b"\r" + line_number.to_bytes(2, "big") + body.encode("ascii"))

    final_line_number = (FILLER_LINE_COUNT + 1) * 10
    source_lines.append(f"{final_line_number} {final_body}")
    encoded_program.extend(b"\r" + final_line_number.to_bytes(2, "big") + final_body.encode("ascii"))
    end_line_number = (FILLER_LINE_COUNT + 2) * 10
    source_lines.append(f"{end_line_number} {end_body}")
    encoded_program.extend(b"\r" + end_line_number.to_bytes(2, "big") + end_body.encode("ascii"))
    encoded_program.extend(b"\r\xff")

    if len(encoded_program) != target_size:
        raise AssertionError(
            f"Generated {len(encoded_program)} encoded bytes instead of {target_size}."
        )
    return "\n".join(source_lines) + "\n", bytes(encoded_program)


class Emulator:
    def __init__(self):
        WORK.mkdir(parents=True, exist_ok=True)
        self.stderr_path = WORK / "jsbeeb-stderr.log"
        self.stderr_file = self.stderr_path.open("w", encoding="utf-8")
        self.process = subprocess.Popen(
            [
                "npx",
                "--yes",
                f"--package=jsbeeb-mcp@{MCP_VERSION}",
                f"--package=jsbeeb@{JSBEEB_VERSION}",
                "jsbeeb-mcp",
            ],
            cwd=ROOT,
            stdin=subprocess.PIPE,
            stdout=subprocess.PIPE,
            stderr=self.stderr_file,
            text=True,
            bufsize=1,
            start_new_session=True,
        )
        self.request_id = 0

    def request(self, method, params=None, timeout=90, notification=False):
        message = {"jsonrpc": "2.0", "method": method}
        if not notification:
            self.request_id += 1
            message["id"] = self.request_id
        if params is not None:
            message["params"] = params

        self.process.stdin.write(json.dumps(message) + "\n")
        self.process.stdin.flush()
        if notification:
            return None

        deadline = time.monotonic() + timeout
        while time.monotonic() < deadline:
            ready, _, _ = select.select(
                [self.process.stdout], [], [], max(0, deadline - time.monotonic())
            )
            if not ready:
                raise TimeoutError(f"Timed out waiting for jsbeeb to answer {method}.")
            line = self.process.stdout.readline()
            if not line:
                raise RuntimeError(
                    f"jsbeeb exited while handling {method}:\n{self.stderr()}"
                )
            response = json.loads(line)
            if response.get("id") == self.request_id:
                if "error" in response:
                    raise RuntimeError(
                        f"jsbeeb {method} failed: {response['error']}"
                    )
                return response
        raise TimeoutError(f"Timed out waiting for jsbeeb to answer {method}.")

    def tool(self, name, arguments, timeout=90):
        response = self.request(
            "tools/call",
            {"name": name, "arguments": arguments},
            timeout=timeout,
        )["result"]
        content = response.get("content", [])
        text = next(
            (item["text"] for item in content if item.get("type") == "text"), ""
        )
        if response.get("isError"):
            raise RuntimeError(f"jsbeeb tool {name} failed: {text}")
        try:
            return json.loads(text)
        except json.JSONDecodeError:
            return text

    def start(self):
        self.request(
            "initialize",
            {
                "protocolVersion": "2024-11-05",
                "capabilities": {},
                "clientInfo": {"name": "batoco-atom-emulator-check", "version": "1"},
            },
        )
        self.request("notifications/initialized", {}, notification=True)

    def stderr(self):
        self.stderr_file.flush()
        try:
            return self.stderr_path.read_text(encoding="utf-8", errors="replace")[-4000:]
        except OSError:
            return ""

    def close(self):
        if self.process.poll() is None:
            try:
                self.process.stdin.close()
            except OSError:
                pass
            try:
                self.process.wait(timeout=15)
            except subprocess.TimeoutExpired:
                os.killpg(self.process.pid, signal.SIGTERM)
                try:
                    self.process.wait(timeout=5)
                except subprocess.TimeoutExpired:
                    os.killpg(self.process.pid, signal.SIGKILL)
                    self.process.wait()
        self.stderr_file.close()


def tool_text(value):
    if isinstance(value, dict):
        return value.get("screenText", json.dumps(value, sort_keys=True))
    return str(value)


def main():
    WORK.mkdir(parents=True, exist_ok=True)
    source = WORK / "atom-near-limit.bas"
    output = WORK / "atom-near-limit.bin"
    tape = WORK / "atom-near-limit.uef"
    overflow_source = WORK / "atom-over-limit.bas"
    overflow_output = WORK / "atom-over-limit.bin"
    overflow_tape = WORK / "atom-over-limit.uef"
    transcript = WORK / "near-limit-emulator-transcript.txt"
    source_text, expected_program = atom_basic_source(MAX_PROGRAM_SIZE)
    source.write_text(source_text, encoding="ascii")
    output.unlink(missing_ok=True)
    tape.unlink(missing_ok=True)
    overflow_source.write_text(
        atom_basic_source(MAX_PROGRAM_SIZE + 1)[0], encoding="ascii"
    )
    overflow_output.unlink(missing_ok=True)
    overflow_tape.unlink(missing_ok=True)

    conversion = subprocess.run(
        [
            "php",
            str(ROOT / "batoco.php"),
            str(source),
            "-m",
            "ATOM",
            "-n",
            TAPE_NAME,
            "-o",
            str(output),
        ],
        cwd=ROOT,
        capture_output=True,
        text=True,
        timeout=30,
    )
    if conversion.returncode or not output.is_file() or not tape.is_file():
        raise RuntimeError(
            "Could not generate the maximum-size Atom test program:\n"
            + conversion.stdout
            + conversion.stderr
        )
    program = output.read_bytes()
    if program != expected_program or len(program) != MAX_PROGRAM_SIZE:
        raise RuntimeError(
            f"Expected the exact {MAX_PROGRAM_SIZE}-byte memory image; "
            f"converter wrote {len(program)} bytes."
        )
    block_count = (len(program) + 255) // 256
    overflow_conversion = subprocess.run(
        [
            "php",
            str(ROOT / "batoco.php"),
            str(overflow_source),
            "-m",
            "ATOM",
            "-n",
            TAPE_NAME,
            "-o",
            str(overflow_output),
        ],
        cwd=ROOT,
        capture_output=True,
        text=True,
        timeout=30,
    )
    overflow_message = overflow_conversion.stdout + overflow_conversion.stderr
    if (
        overflow_conversion.returncode != 2
        or "too large to fit below the screen memory at $8000" not in overflow_message
        or overflow_output.exists()
        or overflow_tape.exists()
    ):
        raise RuntimeError(
            "The one-byte-over-limit Atom program was not rejected cleanly:\n"
            + overflow_message
        )

    emulator = Emulator()
    session_id = None
    evidence = [
        f"jsbeeb-mcp {MCP_VERSION}; jsbeeb {JSBEEB_VERSION}",
        "Machine profile: Atom-Tape",
        f"Generated UEF: {tape.name}",
        f"Memory range: ${LOAD_ADDRESS:04X}-${LOAD_ADDRESS + MAX_PROGRAM_SIZE - 1:04X} "
        f"({MAX_PROGRAM_SIZE} bytes; screen memory begins at ${SCREEN_MEMORY_ADDRESS:04X})",
        f"Generated memory image: {len(program)} bytes across {block_count} cassette blocks",
        "Overflow check: a 22,273-byte image was rejected with no .bin or .uef outputs",
    ]
    try:
        emulator.start()
        machine = emulator.tool(
            "create_machine", {"model": "Atom-Tape", "boot_timeout_secs": 30}
        )
        session_id = machine["session_id"]
        boot_screen = machine["boot_output"]["screenText"]
        if "ACORN ATOM" not in boot_screen or ">" not in boot_screen:
            raise RuntimeError(f"Atom did not reach its BASIC prompt:\n{boot_screen}")
        evidence.append(f"Boot: {boot_screen}")

        emulator.tool(
            "type_input",
            {"session_id": session_id, "text": f'LOAD "{TAPE_NAME}"'},
        )
        load_prompt = emulator.tool(
            "run_until_prompt", {"session_id": session_id, "timeout_secs": 30}
        )
        load_prompt_text = tool_text(load_prompt)
        if "PLAY TAPE" not in load_prompt_text:
            raise RuntimeError(
                f'LOAD "{TAPE_NAME}" did not request the cassette:\n{load_prompt_text}'
            )
        evidence.append(f"LOAD prompt: {load_prompt_text}")

        # Atom starts reading the tape only after LOAD is waiting for it.
        emulator.tool("load_tape", {"session_id": session_id, "image_path": str(tape)})
        emulator.tool("type_input", {"session_id": session_id, "text": "A"})
        emulator.tool(
            "run_until_prompt",
            {"session_id": session_id, "timeout_secs": 1400},
            timeout=1430,
        )

        loaded_memory = bytearray()
        memory_dumps = []
        for offset in range(0, len(program), 256):
            memory_length = min(256, len(program) - offset)
            memory = emulator.tool(
                "read_memory",
                {
                    "session_id": session_id,
                    "address": LOAD_ADDRESS + offset,
                    "length": memory_length,
                },
            )
            loaded_memory.extend(memory["bytes"])
            memory_dumps.append(memory["hexDump"])
        if bytes(loaded_memory) != program:
            raise RuntimeError(
                f"The Atom ROM did not load the complete {len(program)}-byte "
                f"memory image at ${LOAD_ADDRESS:04X}:\n"
                + "\n".join(memory_dumps)
            )
        evidence.append(
            f"Complete image loaded at ${LOAD_ADDRESS:04X} in {len(memory_dumps)} "
            f"reads; SHA-256: {hashlib.sha256(loaded_memory).hexdigest()}"
        )

        emulator.tool("type_input", {"session_id": session_id, "text": "RUN"})
        run_output = emulator.tool(
            "run_until_prompt", {"session_id": session_id, "timeout_secs": 60}
        )
        run_text = tool_text(run_output)
        if EXPECTED_OUTPUT not in run_text or ">" not in run_text or "ERROR" in run_text:
            raise RuntimeError(
                f"RUN did not print {EXPECTED_OUTPUT!r} and return to BASIC:\n{run_text}"
            )
        evidence.append(f"RUN output: {run_text}")
    finally:
        if session_id is not None:
            try:
                emulator.tool("destroy_machine", {"session_id": session_id})
            except Exception as error:
                evidence.append(f"Cleanup note: {error}")
        emulator.close()

    transcript.write_text("\n\n".join(evidence) + "\n", encoding="utf-8")
    print(
        f"PASS: Atom-Tape loaded and ran all {MAX_PROGRAM_SIZE} bytes below "
        f"${SCREEN_MEMORY_ADDRESS:04X}; the 22,273-byte image was rejected."
    )
    print(f"Transcript: {transcript.relative_to(ROOT)}")


if __name__ == "__main__":
    try:
        main()
    except Exception as error:
        print(f"FAIL: {error}", file=sys.stderr)
        raise SystemExit(1)
