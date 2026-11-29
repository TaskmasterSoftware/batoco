<?php
// Included by run.php: decode the actual export independently of the writer.
(function () use ($check, $run, $writeFixture, $work, $cpcSample, $cpcExpected) {
$inspectCpcTape = function ($image, $program, $name) use ($check) {
    $check(substr($image, 0, 13) === "ZXTape!\x1A\x01\x14\x20\xD0\x07", 'CDT signature, version and initial two-second pause');
    $position = 13;
    $recovered = '';
    $valid = true;
    $crcValid = true;
    $blocks = (int)ceil(strlen($program) / 2048);
    for ($block = 1; $block <= $blocks; $block++) {
        foreach (array(0x2C, 0x16) as $sync) {
            if (substr($image, $position, 1) !== "\x11" || $position + 19 > strlen($image)) {
                $valid = false;
                break 2;
            }
            $info = unpack('vpilot/vsync1/vsync2/vzero/vone/vcount/Cbits/vpause', substr($image, $position + 1, 15));
            $size = unpack('Vvalue', substr($image, $position + 16, 3)."\0")['value'];
            $data = substr($image, $position + 19, $size);
            $position += 19 + $size;
            $length = $sync === 0x2C ? 64 : min(2048, strlen($program) - strlen($recovered));
            $segments = (int)ceil($length / 256);
            $valid = $valid && $info === array('pilot' => 2333, 'sync1' => 1166, 'sync2' => 1166,
                'zero' => 1166, 'one' => 2333, 'count' => 4096, 'bits' => 8,
                'pause' => $sync === 0x2C ? 1000 : 2500)
                && $size === 1 + $segments * 258 + 4 && strlen($data) === $size
                && substr($data, 0, 1) === chr($sync) && substr($data, -4) === "\xFF\xFF\xFF\xFF";
            $payload = '';
            for ($segment = 0; $segment < $segments; $segment++) {
                $bytes = substr($data, 1 + $segment * 258, 256);
                // Bit-by-bit polynomial division, deliberately not the writer's algorithm.
                $crc = 65535;
                foreach (unpack('C*', $bytes) as $byte) {
                    for ($bit = 7; $bit >= 0; $bit--) {
                        $feedback = (($crc >> 15) ^ ($byte >> $bit)) & 1;
                        $crc = (($crc * 2) & 65535) ^ ($feedback ? 4129 : 0);
                    }
                }
                $crcValid = $crcValid && substr($data, 257 + $segment * 258, 2) === pack('n', 65535 - $crc);
                $payload .= $bytes;
            }
            $valid = $valid && substr($payload, $length) === str_repeat("\0", $segments * 256 - $length);
            if ($sync === 0x2C) {
                $header = str_pad($name, 16, "\0").chr($block).($block === $blocks ? "\xFF" : "\0")."\0"
                    .pack('vvCvv', min(2048, strlen($program) - strlen($recovered)), 0x0170 + strlen($recovered),
                        $block === 1 ? 255 : 0, strlen($program), 0);
                $valid = $valid && substr($payload, 0, 64) === str_pad($header, 64, "\0");
            } else {
                $recovered .= substr($payload, 0, $length);
            }
        }
    }
    $check($valid && $position === strlen($image), 'CDT records have native headers, timing, flags, padding and no extra blocks');
    $check($crcValid, 'CDT header and data segments carry complemented big-endian CCITT CRCs');
    $check($recovered === $program, 'CDT reassembles the exact raw BASIC program without an AMSDOS header');
};

foreach (array('CPC464', 'CPC664', 'CPC6128') as $model) {
    $result = $run(array($cpcSample, '-m', $model, '-cdt', '-o', 'cassette.bas'), $work);
    $check($result['status'] === 0 && strpos($result['output'], 'Warning') === false, $model.' exports opt-in CDT without warnings');
    $inspectCpcTape(file_get_contents($work.'/cassette.cdt'), $cpcExpected, 'CASSETTE');
}
foreach (array(256, 257, 2048, 2049, 4096, 49152) as $length) {
    $remaining = $length - 2;
    $source = '';
    $line = 1;
    while ($remaining > 0) {
        $record = min(247, $remaining);
        if ($remaining > $record && $remaining - $record < 7) {
            $record -= 7 - ($remaining - $record);
        }
        $source .= $line++.' REM '.str_repeat('X', $record - 7)."\n";
        $remaining -= $record;
    }
    $input = $writeFixture('tape-boundary.bas', $source);
    $run(array($input, '-m', '464', '-r', '-o', 'cassette.bas'), $work);
    $raw = file_get_contents($work.'/cassette.bas');
    $run(array($input, '-m', '464', '-dsk', '-o', 'cassette.dsk'), $work);
    $disk = file_get_contents($work.'/cassette.dsk');
    $result = $run(array($input, '-m', '464', '-cdt', '-o', 'cassette.any'), $work);
    $check($result['status'] === 0 && strlen($raw) === $length, 'CDT boundary fixture '.$length.' converts');
    $inspectCpcTape(file_get_contents($work.'/cassette.cdt'), $raw, 'CASSETTE');
    $check(file_get_contents($work.'/cassette.bas') === $raw && file_get_contents($work.'/cassette.dsk') === $disk,
        'CDT does not modify existing raw/BAS or DSK files');
}
foreach (array(array('-m', 'C64'), array('-m', 'SPECTRUM'), array('-m', 'BBCMICRO'),
    array('-m', '464', '-r'), array('-m', '464', '-dsk'), array('-m', '464', '-d'),
    array('-m', '464', '-w'), array('-m', '464', '-z'), array('-m', '464', '-3'),
    array('-m', '464', '-dn', 'LABEL'), array('-m', '464', '-f'), array('-m', '464', '-cs'),
    array('-r', '-m', '464')) as $options) {
    $result = $run(array_merge(array($cpcSample, '-cdt', '-o', 'invalid-cassette.bas'), $options), $work);
    $check($result['status'] === 2 && !file_exists($work.'/invalid-cassette.cdt')
        && !file_exists($work.'/invalid-cassette.bas'), 'CDT rejects incompatible options without output: '.implode(' ', $options));
}
$result = $run(array($cpcSample, '-m', '464', '-cdt'), $work);
$check($result['status'] === 0 && is_file($work.'/out.cdt'), 'CDT defaults to out.cdt');
$result = $run(array($cpcSample, '-m', '464', '-cdt', '-n', 'IGNORED', '-o', 'my long tape name!more'), $work);
$check($result['status'] === 0, 'CDT accepts an extensionless basename');
$inspectCpcTape(file_get_contents($work.'/my long tape name!more.cdt'), $cpcExpected, 'MY_LONG_TAPE_NAM');
$result = $run(array($cpcSample, '-m', '464', '-o', 'extension-only.cdt'), $work);
$check($result['status'] === 0 && is_file($work.'/extension-only.bas')
    && !file_exists($work.'/extension-only.cdt'), 'CDT extension alone does not opt in to cassette output');
})();
