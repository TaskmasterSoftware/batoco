<?php
// Included by run.php. Build the expected samples independently from the
// exported CDT, using integer tick positions rather than the WAV writer.
(function () use ($check, $run, $writeFixture, $work, $cpcSample) {
    $inspect = function ($wav, $cdt, $rate, $inverted) use ($check) {
        $info = strlen($wav) >= 44 ? unpack('Vriff', substr($wav, 4, 4)) + unpack(
            'Vfmt/vformat/vchannels/Vrate/Vbytes/v_align/vbits',
            substr($wav, 16, 20)) + unpack('Vdata', substr($wav, 40, 4)) : array();
        $valid = substr($wav, 0, 4) === 'RIFF' && substr($wav, 8, 8) === 'WAVEfmt '
            && substr($wav, 36, 4) === 'data'
            && $info['fmt'] === 16 && $info['format'] === 1 && $info['channels'] === 1
            && $info['rate'] === $rate && $info['bytes'] === $rate
            && $info['_align'] === 1 && $info['bits'] === 8
            && $info['riff'] === strlen($wav) - 8
            && strlen($wav) === 44 + $info['data'] + $info['data'] % 2;
        $check($valid, 'CPC WAV has valid mono unsigned 8-bit PCM headers and RIFF padding at '.$rate.' Hz');
        if (!$valid) return;
        $ticks = 0;
        $samples = 0;
        $expected = '';
        $hold = function ($duration, $value) use (&$ticks, &$samples, &$expected, $rate) {
            $ticks += $duration;
            $end = intdiv($ticks * $rate + 1750000, 3500000);
            $expected .= str_repeat(chr($value), $end - $samples);
            $samples = $end;
        };
        $hold(7000000, 128);
        $position = 13;
        while ($position < strlen($cdt)) {
            $record = unpack('vpilot/vsync1/vsync2/vzero/vone/vcount/Cbits/vpause',
                substr($cdt, $position + 1, 15));
            $length = unpack('Vvalue', substr($cdt, $position + 16, 3)."\0")['value'];
            $bytes = substr($cdt, $position + 19, $length);
            $position += 19 + $length;
            $level = $inverted ? 0 : 255;
            $pulse = function ($duration) use (&$level, $hold) {
                $hold($duration, $level);
                $level = 255 - $level;
            };
            for ($i = 0; $i < $record['count']; $i++) $pulse($record['pilot']);
            $pulse($record['sync1']);
            $pulse($record['sync2']);
            foreach (unpack('C*', $bytes) as $byte) {
                for ($bit = 7; $bit >= 0; $bit--) {
                    $duration = $byte & (1 << $bit) ? $record['one'] : $record['zero'];
                    $pulse($duration);
                    $pulse($duration);
                }
            }
            $hold(3500, $level);
            $hold(($record['pause'] - 1) * 3500, 128);
        }
        $check(substr($wav, 44, $info['data']) === $expected && $info['data'] === $samples,
            'CPC WAV samples match every CDT pilot/sync/data/CRC/trailer edge and pause without timing drift');
        $check(substr($wav, 44 + $info['data']) === ($samples % 2 ? "\0" : ''),
            'CPC WAV keeps any alignment byte outside its audio data');
    };

    foreach (array('CPC464', 'CPC664', 'CPC6128') as $model) {
        $run(array($cpcSample, '-m', $model, '-cdt', '-o', 'audio.cdt'), $work);
        $cdt = file_get_contents($work.'/audio.cdt');
        foreach (array(8000, 22050, 44100, 48000, 192000) as $rate) {
            $result = $run(array($cpcSample, '-m', $model, '-w', '-wr', (string)$rate, '-o', 'audio.wav'), $work);
            $check($result['status'] === 0 && strpos($result['output'], 'Warning') === false,
                $model.' explicitly exports WAV at '.$rate.' Hz');
            $wav = file_get_contents($work.'/audio.wav');
            $inspect($wav, $cdt, $rate, false);
            if ($rate === 44100 && $model === 'CPC464') {
                $result = $run(array($cpcSample, '-m', $model, '-w', '-wi', '-o', 'audio.wav'), $work);
                $check($result['status'] === 0, 'CPC WAV inversion and default 44100 Hz succeed');
                $inspect(file_get_contents($work.'/audio.wav'), $cdt, 44100, true);
            }
        }
    }

    foreach (array(2, 256, 257, 2048, 2049, 49152) as $length) {
        $source = '';
        $remaining = $length - 2;
        $line = 1;
        while ($remaining > 0) {
            $record = min(247, $remaining);
            if ($remaining > $record && $remaining - $record < 7)
                $record -= 7 - ($remaining - $record);
            $source .= $line++.' REM '.str_repeat('X', $record - 7)."\n";
            $remaining -= $record;
        }
        $input = $writeFixture('wav-boundary.bas', $source);
        $run(array($input, '-m', '464', '-cdt', '-o', 'edge.cdt'), $work);
        $cdt = file_get_contents($work.'/edge.cdt');
        $run(array($input, '-m', '464', '-o', 'preserved.bas'), $work);
        $bas = file_get_contents($work.'/preserved.bas');
        $run(array($input, '-m', '464', '-r', '-o', 'edge.bas'), $work);
        $raw = file_get_contents($work.'/edge.bas');
        $run(array($input, '-m', '464', '-dsk', '-o', 'edge.dsk'), $work);
        $disk = file_get_contents($work.'/edge.dsk');
        $result = $run(array($input, '-m', '464', '-w', '-wr', '8000', '-o', 'edge.wav'), $work);
        $check($result['status'] === 0, 'CPC WAV exports program boundary '.$length);
        $inspect(file_get_contents($work.'/edge.wav'), $cdt, 8000, false);
        $check(file_get_contents($work.'/edge.bas') === $raw
            && file_get_contents($work.'/edge.dsk') === $disk && file_get_contents($work.'/edge.cdt') === $cdt,
            'CPC WAV leaves existing raw/BAS, DSK and CDT files untouched');
        $check(file_get_contents($work.'/preserved.bas') === $bas, 'CPC WAV leaves headered BAS files untouched');
    }
    foreach (array(array('-r'), array('-3'), array('-z'), array('-dsk'), array('-cdt'),
        array('-d'), array('-dn', 'NAME'), array('-f'), array('-cs'), array('-p'),
        array('-wr', '7999'), array('-wr', '192001'), array('-wr', 'oops')) as $options) {
        $result = $run(array_merge(array($cpcSample, '-m', '464', '-w', '-o', 'invalid-audio.wav'), $options), $work);
        $check($result['status'] === 2 && !file_exists($work.'/invalid-audio.wav')
            && !file_exists($work.'/invalid-audio.bas') && !file_exists($work.'/invalid-audio.cdt'),
            'CPC WAV rejects incompatible/invalid options before writing: '.implode(' ', $options));
    }
    $result = $run(array($cpcSample, '-m', '464', '-w'), $work);
    $check($result['status'] === 0 && is_file($work.'/out.wav'), 'CPC WAV defaults to out.wav');
    $result = $run(array($cpcSample, '-m', '464', '-w', '-o', 'extensionless'), $work);
    $check($result['status'] === 0 && is_file($work.'/extensionless.wav'), 'CPC WAV accepts extensionless output names');
    $result = $run(array($cpcSample, '-m', '464', '-o', 'not-audio.wav'), $work);
    $check($result['status'] === 0 && is_file($work.'/not-audio.bas') && !file_exists($work.'/not-audio.wav'),
        'A WAV extension alone does not select CPC audio');
})();
