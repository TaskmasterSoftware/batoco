# Spectrum NEXT NextZXOS execution check

## Tested versions

- Emulator: `zx_go` v1.13.3, headless mode
- Official system distribution: System/Next 26.11a
- NextZXOS: v2.10a
- Check date: 2026-11-30

The emulator used the official NextZXOS ROMs and SD-card contents from the
same distribution. The ROMs and distribution image are not included in this
repository.

## NextBASIC TAP runtime status

Two standard BASIC TAP fixtures were generated with the `NEXT` profile and
`-t`, including a program that uses `7 MOD 4`. The NextZXOS Browser listed the
TAP files, but selecting them returned to the main menu without an observable
NextBASIC result. The `.METADATA` command also reported
`Requires NextZXOS v2.09+, 0:1`; this emulator run therefore does not confirm
TAP execution.

`zx_go`'s GUI could not be opened in this environment because the available
X server has no GLX framebuffer configurations. The TAP runtime check remains
unverified and is deferred until a GUI-capable emulator or a Spectrum NEXT is
available.

## Procedure

1. Convert these two source files with the `NEXT` profile:

   ```basic
   10 PRINT "COMMON BASIC PASS"
   20 STOP
   ```

   ```basic
   10 PRINT "NEXT BASIC PASS";7 MOD 4
   20 STOP
   ```

   For example:

   ```sh
   php batoco.php common.bas -m NEXT -o COMMON.BAS
   php batoco.php next-specific.bas -m NEXT -o NEXTSPEC.BAS
   ```

2. Copy both generated `.BAS` files into a `0TESTS` directory on the
   NextZXOS SD card.
3. Boot the emulator into NextZXOS. At the first-boot video test screen,
   select a mode, then press Space at the welcome screen to open the main
   menu.
4. Open **Browser**, enter `0TESTS`, and press Enter on `COMMON.BAS`.
   NextZXOS loads it into NextBASIC.
5. Type `RUN` and press Enter. Repeat with `NEXTSPEC.BAS`.

The check used the emulator's headless keyboard-event schedule to perform the
same key sequence. The Browser-loaded BASIC listings were visible before
running them.

## Results

- The common Spectrum BASIC program printed `COMMON BASIC PASS` and stopped
  at line 20.
- The Next-specific program printed `NEXT BASIC PASS3` (`7 MOD 4` evaluated
  to `3`) and stopped at line 20.

This verifies execution in the specified emulator and NextZXOS distribution;
it is not a physical-hardware test.
