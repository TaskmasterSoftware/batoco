---
name: Cassette sample rounding
description: Why CPC audio needs deterministic integer tick-to-sample conversion.
---

Use cumulative integer cassette tick positions when deriving CPC audio sample
boundaries, rounding half samples upward. Do not accumulate floating-point
seconds or round each individual pulse independently.

**Why:** Independent sample comparisons exposed exact half-sample edges that
floating-point cumulative seconds rounded inconsistently at supported sample
rates. Per-pulse rounding also accumulates drift over long recordings.

**How to apply:** Keep the original timing domain through the complete waveform,
including pauses, and convert cumulative positions to sample indices only at
each edge. Preserve historical Sinclair output bytes rather than silently
applying CPC rounding or RIFF-padding changes to existing audio formats.
