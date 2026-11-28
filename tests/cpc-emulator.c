/*
 * Headless integration test using floooh/chips (zlib licence) and original
 * Locomotive BASIC ROMs. Dependencies are fetched by cpc-emulator.py.
 * No BASIC interpreter or firmware file-loading routines are replaced.
 */
#include <stdio.h>
#include <stdlib.h>
#include <string.h>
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

static bool cassette_input(void) { return tape_active && tape_level; }

/* A pulse deck attached to PB7, stopped whenever the ROM turns off PC4.
 * Only the external cassette signal is provided; the original ROM measures
 * edges, checks CRCs and loads the complete program itself.
 */
static void tape_tick(void) {
    if (!tape_active || !(cpc.ppi.pins & I8255_PC4)) return;
    if (tape_remaining && --tape_remaining) return;
    if (tape_pos >= tape_size) return;
    tape_level = !tape_level;
    tape_remaining = (uint32_t)tape_pulses[tape_pos]
        | ((uint32_t)tape_pulses[tape_pos + 1] << 8)
        | ((uint32_t)tape_pulses[tape_pos + 2] << 16)
        | ((uint32_t)tape_pulses[tape_pos + 3] << 24);
    tape_pos += 4;
}

/* Observe the firmware TXT OUTPUT entry; do not alter CPU execution. */
static void trace(void *unused, uint64_t pins) {
    (void) unused;
    tape_tick();
    bool instruction = (pins & (Z80_M1 | Z80_MREQ | Z80_RD))
        == (Z80_M1 | Z80_MREQ | Z80_RD);
    uint16_t addr = Z80_GET_ADDR(pins);
    bool cas = instruction && (addr == 0xBC77 || addr == 0xBC83);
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
            if (matched && (expect_error || strstr(matched, "Ready"))) stopped = true;
        }
    }
    output_fetch = fetch;
}

static chips_range_t read_file(const char *path) {
    FILE *file = fopen(path, "rb");
    if (!file) { perror(path); exit(2); }
    if (fseek(file, 0, SEEK_END)) exit(2);
    long size = ftell(file);
    if (size <= 0 || size > 1024 * 1024 || fseek(file, 0, SEEK_SET)) exit(2);
    void *data = malloc((size_t) size);
    if (!data || fread(data, 1, (size_t) size, file) != (size_t) size) exit(2);
    fclose(file);
    return (chips_range_t){ .ptr = data, .size = (size_t) size };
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
    if ((argc != 5 && argc != 6) || (strcmp(argv[1], "464")
            && strcmp(argv[1], "664") && strcmp(argv[1], "6128"))) {
        fprintf(stderr, "Usage: cpc-emulator 464|664|6128 ROM-DIRECTORY IMAGE EXPECTED-OUTPUT [tape]\n");
        return 2;
    }
    bool cassette = argc == 6 && !strcmp(argv[5], "tape");
    if ((argc == 6 && !cassette) || (!cassette && !strcmp(argv[1], "664"))) return 2;
    bool disk_firmware = !cassette || strcmp(argv[1], "464");
    expected_output = argv[4];
    expect_error = !strcmp(expected_output, "Syntax error in 10");
    char path[1024];
    snprintf(path, sizeof(path), "%s/cpc%s_os.bin", argv[2], argv[1]);
    chips_range_t os = read_file(path);
    snprintf(path, sizeof(path), "%s/cpc%s_basic.bin", argv[2], argv[1]);
    chips_range_t basic = read_file(path);
    chips_range_t amsdos = {0};
    if (disk_firmware) {
        snprintf(path, sizeof(path), "%s/cpc6128_amsdos.bin", argv[2]);
        amsdos = read_file(path);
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
    chips_range_t disk = read_file(argv[3]);
    if (cassette) {
        if (disk.size % 4) return 2;
        tape_pulses = (unsigned char *)disk.ptr;
        tape_size = disk.size;
    } else if (!cpc_insert_disc(&cpc, disk)) {
        fprintf(stderr, "Could not insert test disk\n");
        return 2;
    }
    run_ms(3000);
    if (cassette) {
        if (disk_firmware) type("|TAPE\r");
        type("RUN\"\"\r");
        run_ms(500);
        tape_active = true;
        type(" ");
        run_ms(180000);
    } else {
        type("RUN\"TEST.BAS\"\r");
        /* Allow the ROM to read several CP/M extents before BASIC executes. */
        run_ms(30000);
    }
    printf("%s\n", transcript);
    const char *banner = !strcmp(argv[1], "464") ? "BASIC 1.0" : "BASIC 1.1";
    bool passed = stopped && strstr(transcript, banner);
    if (cassette) {
        fprintf(stderr, "Cassette ROM calls: CAS IN OPEN=%d CAS IN DIRECT=%d; pulse bytes=%zu/%zu\n",
                cassette_open, cassette_direct, tape_pos, tape_size);
        passed = passed && cassette_open && cassette_direct && tape_pos > 0;
    }
    if (!expect_error && (strstr(transcript, "error") || strstr(transcript, "Improper"))) {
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
