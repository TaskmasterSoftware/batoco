/*
 * Headless integration test using floooh/chips (zlib licence) and original
 * Locomotive BASIC ROMs. Dependencies are fetched by cpc-emulator.py.
 * No BASIC interpreter or firmware file-loading routines are replaced.
 */
#include <stdio.h>
#include <stdlib.h>
#include <string.h>
#include <errno.h>
#include <stdbool.h>
static bool cassette_input(void);
#define CHIPS_IMPL
#include "chips/chips_common.h"
#include "chips/z80.h"
#include "chips/ay38910.h"
#include "chips/i8255.h"
#include "chips/mc6845.h"
#include "chips/am40010.h"
#include "chips/upd765.h"
#include "chips/mem.h"
#include "chips/kbd.h"
#include "chips/clk.h"
#include "chips/fdd.h"
#include "chips/fdd_cpc.h"
#include "systems/cpc.h"

static cpc_t cpc;
static bool stopped;
static bool output_fetch;
static char transcript[32768];
static size_t transcript_size;
static const char *expected_output;
static bool expect_error;
static bool tape_active;
static bool tape_level;
static unsigned char *tape_pulses;
static size_t tape_size, tape_pos;
static uint32_t tape_remaining;
static bool cassette_open, cassette_direct;
static bool cassette_fetch;
static const unsigned char *wav_samples;
static size_t wav_size, wav_pos, wav_edges;
static uint32_t wav_rate, wav_clock;
static bool damaged_tape;
static const char *execution_marker = "DAMAGED PROGRAM START";
static bool program_executed;
typedef struct {
    bool pending, failed, succeeded;
    uint16_t sp, ret;
} cassette_call_t;
static cassette_call_t open_call, direct_call;

/* Observe real firmware call/return boundaries, including carry (success).
 * A quiet transcript alone cannot distinguish a loader wait from a crash.
 */
static void observe_cassette_call(cassette_call_t *call, bool entered,
                                  uint16_t addr) {
    if (call->pending && addr == call->ret
            && cpc.cpu.sp == (uint16_t)(call->sp + 2)) {
        call->pending = false;
        if (cpc.cpu.f & Z80_CF) call->succeeded = true;
        else call->failed = true;
    }
    if (entered) {
        call->pending = true;
        call->sp = cpc.cpu.sp;
        call->ret = mem_rd(&cpc.mem, call->sp)
            | ((uint16_t)mem_rd(&cpc.mem, (uint16_t)(call->sp + 1)) << 8);
    }
}

static bool cassette_input(void) { return tape_active && tape_level; }

/* A pulse deck attached to PB7, stopped whenever the ROM turns off PC4.
 * Only the external cassette signal is provided; the original ROM measures
 * edges, checks CRCs and loads the complete program itself.
 */
static void tape_tick(void) {
    if (!tape_active || !(cpc.ppi.pins & I8255_PC4)) return;
    if (wav_samples) {
        /* One callback per 4 MHz CPU tick. Carry the fractional sample clock
         * across samples and motor stops; never round each pulse separately.
         * Threshold unsigned PCM at its midpoint, including quiet samples.
         */
        wav_clock += wav_rate;
        if (wav_clock >= 4000000) {
            wav_clock -= 4000000;
            if (wav_pos + 1 < wav_size) {
                bool level = wav_samples[++wav_pos] >= 128;
                if (level != tape_level) wav_edges++;
                tape_level = level;
            }
        }
        return;
    }
    if (tape_remaining && --tape_remaining) return;
    if (tape_pos >= tape_size) return;
    tape_level = !tape_level;
    tape_remaining = (uint32_t)tape_pulses[tape_pos]
        | ((uint32_t)tape_pulses[tape_pos + 1] << 8)
        | ((uint32_t)tape_pulses[tape_pos + 2] << 16)
        | ((uint32_t)tape_pulses[tape_pos + 3] << 24);
    tape_pos += 4;
}

/* Deck-only regression: no CPU ticks, ROMs, loader or WAV parser involved.
 * The independent oracle uses total motor-on time, not the deck accumulator.
 * Check every tick so a lost edge followed by an extra edge cannot cancel out.
 */
static bool check_wav_deck_state(uint64_t active_ticks, const size_t *edges,
                                bool inverted, const char *stage) {
    uint64_t elapsed = active_ticks * wav_rate;
    size_t position = (size_t)(elapsed / 4000000);
    uint32_t phase = (uint32_t)(elapsed % 4000000);
    bool level = wav_samples[position] >= 128;
    if (wav_pos == position && wav_clock == phase
            && wav_edges == edges[position] && tape_level == level
            && cassette_input() == level) return true;
    fprintf(stderr, "WAV deck %s rate=%u inverted=%d active_ticks=%llu: "
            "position=%zu/%zu phase=%u/%u edges=%zu/%zu PB7=%d/%d\n",
            stage, wav_rate, inverted, (unsigned long long)active_ticks,
            wav_pos, position, wav_clock, phase, wav_edges, edges[position],
            cassette_input(), level);
    return false;
}

static int check_wav_motor_gate(void) {
    /* Include both threshold-adjacent values and repeated levels, so advancing
     * a sample is not synonymous with producing an edge. Inversion swaps high
     * and low exactly, including the 127/128 midpoint pair.
     */
    static const unsigned char normal[] = {
        0, 0, 127, 128, 255, 128, 127, 0,
        255, 0, 255, 0, 128, 127, 127, 128,
        128, 128, 0, 0, 0, 255, 255, 255,
        127, 128, 127, 128, 0, 255, 0, 255
    };
    static const uint32_t rates[] = {22050, 44100, 48000};
    static const unsigned pauses[] = {1, 7, 97, 1003};
    unsigned char samples[sizeof(normal)];
    size_t edges[sizeof(normal)];
    for (size_t r = 0; r < sizeof(rates) / sizeof(rates[0]); r++) {
        for (unsigned inverted = 0; inverted < 2; inverted++) {
            for (size_t i = 0; i < sizeof(samples); i++) {
                samples[i] = inverted ? 255 - normal[i] : normal[i];
                edges[i] = i ? edges[i - 1]
                    + ((samples[i] >= 128) != (samples[i - 1] >= 128)) : 0;
            }
            wav_samples = samples;
            wav_size = sizeof(samples);
            wav_rate = rates[r];
            wav_pos = wav_clock = wav_edges = 0;
            tape_active = true;
            tape_level = samples[0] >= 128;
            cpc.ppi.pins = I8255_PC4;
            /* Stop at the last real sample, leaving EOF semantics separate.
             * A stop before EVERY active tick includes fractional mid-sample,
             * immediately pre-edge and immediately post-edge motor changes.
             */
            uint64_t end = ((wav_size - 1) * 4000000ULL + wav_rate - 1) / wav_rate;
            size_t fractional_high = 0, fractional_low = 0, resumed_edges = 0;
            for (uint64_t ticks = 0; ticks < end; ticks++) {
                if (!check_wav_deck_state(ticks, edges, inverted, "before stop")) return 1;
                if (wav_clock) {
                    if (cassette_input()) fractional_high++;
                    else fractional_low++;
                }
                cpc.ppi.pins &= ~I8255_PC4;
                unsigned pause = pauses[ticks % (sizeof(pauses) / sizeof(pauses[0]))];
                for (unsigned off = 0; off < pause; off++) {
                    tape_tick();
                    if (!check_wav_deck_state(ticks, edges, inverted, "stopped")) return 1;
                }
                size_t previous_edges = wav_edges;
                cpc.ppi.pins |= I8255_PC4;
                /* Switching the gate itself must not move the sample clock. */
                if (!check_wav_deck_state(ticks, edges, inverted, "gate reopened")) return 1;
                tape_tick();
                if (!check_wav_deck_state(ticks + 1, edges, inverted, "resumed")) return 1;
                resumed_edges += wav_edges - previous_edges;
            }
            if (!fractional_high || !fractional_low || resumed_edges != edges[wav_size - 1]
                    || !resumed_edges) {
                fprintf(stderr, "WAV motor-gate fixture did not exercise fractional "
                        "high/low stops and resumed edges\n");
                return 1;
            }
            printf("PASS: WAV motor gate rate=%u %s: %llu pauses, %zu edges; "
                   "sample position, fractional phase and PB7 preserved\n",
                   wav_rate, inverted ? "inverted" : "normal",
                   (unsigned long long)end, resumed_edges);
        }
    }
    return 0;
}

/* Observe the firmware TXT OUTPUT entry; do not alter CPU execution. */
static void trace(void *unused, uint64_t pins) {
    (void) unused;
    tape_tick();
    bool instruction = (pins & (Z80_M1 | Z80_MREQ | Z80_RD))
        == (Z80_M1 | Z80_MREQ | Z80_RD);
    uint16_t addr = Z80_GET_ADDR(pins);
    bool cas = instruction && (addr == 0xBC77 || addr == 0xBC83);
    if (damaged_tape && instruction) {
        observe_cassette_call(&open_call, cas && !cassette_fetch && addr == 0xBC77, addr);
        observe_cassette_call(&direct_call, cas && !cassette_fetch && addr == 0xBC83, addr);
    }
    if (cas && !cassette_fetch) {
        if (addr == 0xBC77) cassette_open = true;    /* CAS IN OPEN */
        if (addr == 0xBC83) cassette_direct = true;  /* CAS IN DIRECT */
    }
    cassette_fetch = cas;
    bool fetch = (pins & (Z80_M1 | Z80_MREQ | Z80_RD))
        == (Z80_M1 | Z80_MREQ | Z80_RD) && Z80_GET_ADDR(pins) == 0xBB5A;
    if (fetch && !output_fetch && transcript_size + 1 < sizeof(transcript)) {
        unsigned char ch = cpc.cpu.a;
        if (ch == 13 || ch == 10 || (ch >= 32 && ch < 127)) {
            transcript[transcript_size++] = (char) ch;
            transcript[transcript_size] = 0;
            char *matched = strstr(transcript, expected_output);
            if (damaged_tape) {
                program_executed = matched || strstr(transcript, execution_marker);
                if (program_executed) stopped = true;
            } else if (matched && (expect_error || strstr(matched, "Ready"))) stopped = true;
        }
    }
    output_fetch = fetch;
}

static chips_range_t read_file(const char *path, long limit) {
    FILE *file = fopen(path, "rb");
    if (!file) {
        fprintf(stderr, "Cannot open input '%s': %s\n", path, strerror(errno));
        exit(2);
    }
    if (fseek(file, 0, SEEK_END)) {
        fprintf(stderr, "Cannot seek to end of input '%s': %s\n",
                path, strerror(errno));
        fclose(file);
        exit(2);
    }
    long size = ftell(file);
    if (size < 0) {
        fprintf(stderr, "Cannot determine size of input '%s': %s\n",
                path, strerror(errno));
        fclose(file);
        exit(2);
    }
    if (size == 0) {
        fprintf(stderr, "Empty input: %s\n", path);
        fclose(file);
        exit(2);
    }
    if (size > limit) {
        fprintf(stderr, "Input too large: %s (%ld bytes; limit %ld bytes)\n",
                path, size, limit);
        fclose(file);
        exit(2);
    }
    if (fseek(file, 0, SEEK_SET)) {
        fprintf(stderr, "Cannot rewind input '%s': %s\n",
                path, strerror(errno));
        fclose(file);
        exit(2);
    }
    void *data = malloc((size_t) size);
    if (!data) {
        fprintf(stderr, "Cannot allocate %ld bytes for input '%s'\n", size, path);
        fclose(file);
        exit(2);
    }
    size_t bytes_read = fread(data, 1, (size_t) size, file);
    if (bytes_read != (size_t) size) {
        if (ferror(file)) {
            fprintf(stderr, "I/O error reading input '%s' after %zu of %ld bytes\n",
                    path, bytes_read, size);
        } else {
            fprintf(stderr, "Unexpected end of input '%s': read %zu of %ld bytes\n",
                    path, bytes_read, size);
        }
        free(data);
        fclose(file);
        exit(2);
    }
    fclose(file);
    return (chips_range_t){ .ptr = data, .size = (size_t) size };
}

static uint32_t little32(const unsigned char *p) {
    return (uint32_t)p[0] | ((uint32_t)p[1] << 8)
        | ((uint32_t)p[2] << 16) | ((uint32_t)p[3] << 24);
}

/* Parse RIFF chunks, not a presumed 44-byte header. The deck consumes only
 * actual data samples, never chunk headers or an odd-length RIFF pad byte.
 * No cassette records, checksums or BASIC bytes are decoded here.
 */
static bool open_wav(chips_range_t file) {
    const unsigned char *p = file.ptr;
    if (file.size < 12 || memcmp(p, "RIFF", 4) || memcmp(p + 8, "WAVE", 4)
            || (uint64_t)little32(p + 4) + 8 != file.size) return false;
    bool format = false, data = false;
    for (size_t pos = 12; pos < file.size;) {
        if (file.size - pos < 8) return false;
        const unsigned char *chunk = p + pos;
        size_t size = little32(chunk + 4);
        pos += 8;
        if (size > file.size - pos) return false;
        if (!memcmp(chunk, "fmt ", 4)) {
            if (format || size < 16 || p[pos] != 1 || p[pos + 1] != 0
                    || p[pos + 2] != 1 || p[pos + 3] != 0
                    || p[pos + 12] != 1 || p[pos + 13] != 0
                    || p[pos + 14] != 8 || p[pos + 15] != 0) return false;
            wav_rate = little32(p + pos + 4);
            if (wav_rate < 8000 || wav_rate > 192000
                    || little32(p + pos + 8) != wav_rate) return false;
            format = true;
        } else if (!memcmp(chunk, "data", 4)) {
            if (data || !size) return false;
            wav_samples = p + pos;
            wav_size = size;
            data = true;
        }
        pos += size;
        if (size & 1) {
            if (pos == file.size) return false;
            pos++;
        }
    }
    if (!format || !data) return false;
    tape_level = wav_samples[0] >= 128;
    return true;
}

static bool validate_wav(chips_range_t file) {
    if (open_wav(file)) return true;
    fprintf(stderr, "Invalid WAV: expected mono unsigned 8-bit PCM at 8000..192000 Hz\n");
    return false;
}

/* Container-only probe: use the real parser and sample deck, without booting
 * firmware or interpreting cassette records. Python checks every sample byte
 * and thresholded level against an independently constructed fixture.
 */
static int check_wav_container(const char *path) {
    chips_range_t file = read_file(path, 64 * 1024 * 1024);
    if (!validate_wav(file)) {
        free((void *)file.ptr);
        return 2;
    }
    printf("WAV rate=%u samples=%zu\n", wav_rate, wav_size);
    for (size_t i = 0; i < wav_size; i++) printf("%02x", wav_samples[i]);
    putchar('\n');
    tape_active = true;
    cpc.ppi.pins = I8255_PC4;
    for (size_t i = 0; i < wav_size; i++) {
        while (wav_pos < i) tape_tick();
        putchar(cassette_input() ? '1' : '0');
    }
    putchar('\n');
    free((void *)file.ptr);
    return 0;
}

static void run_ms(unsigned ms) {
    for (unsigned i = 0; i < ms && !stopped; i += 10) cpc_exec(&cpc, 10000);
}

static void type(const char *text) {
    for (; *text; text++) {
        cpc_key_down(&cpc, *text);
        run_ms(80);
        cpc_key_up(&cpc, *text);
        run_ms(80);
    }
}

/* Guard the local 664 configuration: bank-select writes must never expose
 * the extra 64 KB of the shared core's storage; ROM 7 must still be AMSDOS.
 * Inspect mappings only, then restore the gate array's actual boot mapping.
 */
static bool check_664_mapping(void) {
    bool valid = true;
    for (unsigned config = 0; config < 8; config++) {
        _cpc_bankswitch(config, AM40010_CONFIG_LROMEN | AM40010_CONFIG_HROMEN, 0, &cpc);
        for (unsigned bank = 0; bank < 4; bank++) {
            if (mem_readptr(&cpc.mem, bank * 16384) != cpc.ram[bank]) valid = false;
        }
    }
    _cpc_bankswitch(0, 0, 7, &cpc);
    if (mem_readptr(&cpc.mem, 0) != cpc.rom_os
            || mem_readptr(&cpc.mem, 0xC000) != cpc.rom_amsdos) valid = false;
    _cpc_bankswitch(0, 0, 0, &cpc);
    if (mem_readptr(&cpc.mem, 0xC000) != cpc.rom_basic) valid = false;
    _cpc_bankswitch(cpc.ga.ram_config, cpc.ga.regs.config, cpc.ga.rom_select, &cpc);
    return valid;
}

int main(int argc, char **argv) {
    if (argc == 2 && !strcmp(argv[1], "--check-wav-motor")) return check_wav_motor_gate();
    if (argc == 3 && !strcmp(argv[1], "--check-wav-container")) return check_wav_container(argv[2]);
    if ((argc != 5 && argc != 6 && argc != 7) || (strcmp(argv[1], "464")
            && strcmp(argv[1], "664") && strcmp(argv[1], "6128"))) {
        fprintf(stderr, "Usage: cpc-emulator 464|664|6128 ROM-DIRECTORY IMAGE EXPECTED-OUTPUT [tape|damaged-tape|wav|--filename AMSDOS-FILENAME|--tape-filename CASSETTE-NAME|--first-match-tape-filename CASSETTE-NAME]\n");
        return 2;
    }
    bool wav = argc == 6 && !strcmp(argv[5], "wav");
    damaged_tape = argc == 6 && !strcmp(argv[5], "damaged-tape");
    bool first_match_tape = argc == 7
        && !strcmp(argv[5], "--first-match-tape-filename");
    bool named_tape = argc == 7
        && (!strcmp(argv[5], "--tape-filename") || first_match_tape);
    bool cassette = wav || damaged_tape || named_tape
        || (argc == 6 && !strcmp(argv[5], "tape"));
    bool named_disk = argc == 7 && !strcmp(argv[5], "--filename");
    if ((argc == 6 && !cassette) || (argc == 7 && !named_disk && !named_tape)
            || (!cassette && !strcmp(argv[1], "664"))) return 2;
    const char *filename = named_disk ? argv[6] : "TEST.BAS";
    const char *tape_filename = named_tape ? argv[6] : "";
    /* Exported cassette names are at most 16 normalized characters. Never
     * allow quotes or control characters to inject another BASIC command.
     */
    if (named_tape && (!strlen(tape_filename) || strlen(tape_filename) > 16
            || strspn(tape_filename, "ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789_-")
                != strlen(tape_filename))) {
        fprintf(stderr, "Expected a normalized cassette name of 1..16 characters\n");
        return 2;
    }
    /* Keep a supplied disk name inside one quoted RUN command. */
    if (!cassette && (!strlen(filename) || strlen(filename) > 12
            || strspn(filename, "ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789_!#$%&'()@^{}~-.")
                != strlen(filename))) {
        fprintf(stderr, "Expected a normalized AMSDOS filename\n");
        return 2;
    }
    /* WAV transport coverage deliberately targets the stock cassette 464. */
    if (wav && strcmp(argv[1], "464")) return 2;
    bool disk_firmware = !cassette || strcmp(argv[1], "464");
    expected_output = argv[4];
    expect_error = !strcmp(expected_output, "Syntax error in 10");
    char path[1024];
    snprintf(path, sizeof(path), "%s/cpc%s_os.bin", argv[2], argv[1]);
    chips_range_t os = read_file(path, 16384);
    snprintf(path, sizeof(path), "%s/cpc%s_basic.bin", argv[2], argv[1]);
    chips_range_t basic = read_file(path, 16384);
    chips_range_t amsdos = {0};
    if (disk_firmware) {
        snprintf(path, sizeof(path), "%s/cpc6128_amsdos.bin", argv[2]);
        amsdos = read_file(path, 16384);
    }
    if (os.size != 16384 || basic.size != 16384 || (disk_firmware && amsdos.size != 16384)) return 2;
    /*
     * The 6128 hardware core provides the FDC and expansion-ROM selection.
     * With the original 464 OS/BASIC this is a 464 + disk expansion check:
     * BASIC 1.0 runs unchanged, not the 6128 BASIC ROM.
     */
    cpc_desc_t desc = {
        .type = !strcmp(argv[1], "664") ? CPC_TYPE_664
            : (cassette && !strcmp(argv[1], "464") ? CPC_TYPE_464 : CPC_TYPE_6128),
        .debug = { .callback = { .func = trace }, .stopped = &stopped },
        .roms.cpc464 = { .os = os, .basic = basic },
        .roms.cpc664 = { .os = os, .basic = basic, .amsdos = amsdos },
        .roms.cpc6128 = { .os = os, .basic = basic, .amsdos = amsdos }
    };
    cpc_init(&cpc, &desc);
    if (cpc.type == CPC_TYPE_664 && !check_664_mapping()) {
        fprintf(stderr, "CPC 664 64 KB/AMSDOS mapping check failed\n");
        return 2;
    }
    chips_range_t disk = read_file(argv[3], wav ? 64 * 1024 * 1024 : 1024 * 1024);
    unsigned cassette_budget = 180000;
    if (wav) {
        if (!validate_wav(disk)) {
            return 2;
        }
    } else if (cassette) {
        if (disk.size % 4) return 2;
        tape_pulses = (unsigned char *)disk.ptr;
        tape_size = disk.size;
        if (damaged_tape) {
            uint64_t ticks = 0;
            for (size_t pos = 0; pos < tape_size; pos += 4) {
                uint32_t duration = little32(tape_pulses + pos);
                if (!duration) return 2;
                ticks += duration;
            }
            /* Entire tape plus 15 seconds for ROM retries/timeouts. */
            uint64_t budget = (ticks + 3999) / 4000 + 15000;
            if (budget > 180000) return 2;
            cassette_budget = (unsigned)budget;
        }
    } else if (!cpc_insert_disc(&cpc, disk)) {
        fprintf(stderr, "Could not insert test disk\n");
        return 2;
    }
    run_ms(3000);
    if (cassette) {
        if (disk_firmware) type("|TAPE\r");
        char command[32];
        snprintf(command, sizeof(command), "RUN\"%s\"\r", tape_filename);
        type(command);
        run_ms(500);
        tape_active = true;
        type(" ");
        run_ms(cassette_budget);
    } else {
        char command[32];
        snprintf(command, sizeof(command), "RUN\"%s\"\r", filename);
        type(command);
        /* Allow the ROM to read several CP/M extents before BASIC executes. */
        run_ms(30000);
    }
    printf("%s\n", transcript);
    const char *banner = !strcmp(argv[1], "464") ? "BASIC 1.0" : "BASIC 1.1";
    bool passed = stopped && strstr(transcript, banner);
    if (cassette) {
        if (named_tape) {
            fprintf(stderr, "Cassette selection: %sRUN\"%s\"; |TAPE=%d\n",
                    first_match_tape ? "first-match " : "",
                    tape_filename, disk_firmware);
        }
        fprintf(stderr, "Cassette ROM calls: CAS IN OPEN=%d CAS IN DIRECT=%d; ",
                cassette_open, cassette_direct);
        if (wav) {
            fprintf(stderr, "WAV rate=%u samples=%zu/%zu edges=%zu\n",
                    wav_rate, wav_pos + 1, wav_size, wav_edges);
        } else {
            fprintf(stderr, "pulse bytes=%zu/%zu\n", tape_pos, tape_size);
        }
        passed = passed && cassette_open && cassette_direct
            && (wav ? wav_pos > 0 && wav_edges > 0 : tape_pos > 0);
    }
    if (damaged_tape) {
        bool waiting = (open_call.pending || direct_call.pending)
            && tape_pos == tape_size && !tape_remaining
            && (cpc.ppi.pins & I8255_PC4);
        bool reported = open_call.failed || direct_call.failed;
        passed = strstr(transcript, banner) && cassette_open && tape_pos > 0
            && !program_executed && !direct_call.succeeded && !stopped
            && (waiting || reported);
        fprintf(stderr, "Damaged tape: status=%s budget_ms=%u PC=%04X "
                "open_pending=%d open_failed=%d direct_pending=%d direct_failed=%d "
                "direct_success=%d executed=%d remaining_ticks=%u\n",
                passed ? (waiting ? "waiting" : "reported-error") : "unsafe",
                cassette_budget, cpc.cpu.pc, open_call.pending, open_call.failed,
                direct_call.pending, direct_call.failed, direct_call.succeeded,
                program_executed, tape_remaining);
    } else if (!expect_error && (strstr(transcript, "error") || strstr(transcript, "Improper"))) {
        passed = false;
    }
    if (expect_error && strstr(transcript, "BASIC 1.1 OK")) passed = false;
    cpc_discard(&cpc);
    free((void *) os.ptr);
    free((void *) basic.ptr);
    free((void *) amsdos.ptr);
    free((void *) disk.ptr);
    return passed ? 0 : 1;
}
