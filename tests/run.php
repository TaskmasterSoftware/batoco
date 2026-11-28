<?php

$root = dirname(__DIR__);
$converter = $root . DIRECTORY_SEPARATOR . 'batoco.php';
$work = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'batoco-tests-' . bin2hex(random_bytes(6));

if (!mkdir($work, 0700) && !is_dir($work)) {
    fwrite(STDERR, "Could not create a temporary test directory.\n");
    exit(1);
}

$failures = 0;
$checks = 0;
$webServer = null;

$check = function ($condition, $message) use (&$failures, &$checks) {
    $checks++;
    if (!$condition) {
        $failures++;
        fwrite(STDERR, "FAIL: " . $message . PHP_EOL);
        return;
    }
    echo "PASS: " . $message . PHP_EOL;
};

$run = function (array $arguments, $directory) use ($converter) {
    $command = array_merge(array(PHP_BINARY, $converter), $arguments);
    $pipes = array();
    $process = proc_open(
        $command,
        array(
            0 => array('pipe', 'r'),
            1 => array('pipe', 'w'),
            2 => array('pipe', 'w')
        ),
        $pipes,
        $directory
    );
    if (!is_resource($process)) {
        throw new RuntimeException('Could not start the converter process.');
    }
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    return array('status' => proc_close($process), 'output' => $stdout . $stderr);
};

$writeFixture = function ($name, $contents) use ($work) {
    $path = $work . DIRECTORY_SEPARATOR . $name;
    if (file_put_contents($path, $contents) === false) {
        throw new RuntimeException('Could not write fixture: ' . $name);
    }
    return $name;
};

$checkFileHash = function ($filename, $expectedHash) use ($work, $check) {
    $path = $work . DIRECTORY_SEPARATOR . $filename;
    $check(is_file($path), $filename . ' was created');
    if (!is_file($path)) {
        return '';
    }
    $contents = file_get_contents($path);
    $check(hash('sha256', $contents) === $expectedHash, $filename . ' matches the baseline bytes');
    return $contents;
};

try {
    $input = $writeFixture('sample.bas', "10 PRINT \"HI\"\n20 GOTO 10\n");

    $result = $run(array($input, '-m', 'SPECTRUM', '-o', 'spectrum.tap'), $work);
    $check($result['status'] === 0, 'Spectrum conversion succeeds');
    $checkFileHash('spectrum.tap', 'f720f19b0606faa72bad693b5862f228458d89f7637c2b2da06bfb86616eae0d');

    $result = $run(array($input, '-m', 'ZX81', '-o', 'zx81.p'), $work);
    $check($result['status'] === 0, 'ZX81 conversion succeeds');
    $checkFileHash('zx81.p', 'eb22edc2ce555644ef9d7335b0d805df59a6f9356efc9693ea0fb2ce46d5ef14');

    $result = $run(array($input, '-m', 'ZX80', '-o', 'zx80.o'), $work);
    $check($result['status'] === 0, 'ZX80 conversion succeeds');
    $checkFileHash('zx80.o', 'd099db6fe7b7b5f723fb15726731584963237950b86ce1b0544a4b6427e12fbe');

    $result = $run(array($input, '-m', 'SPECTRUM', '-w', '-wr', '22050', '-o', 'spectrum.wav'), $work);
    $check($result['status'] === 0, 'Spectrum WAV conversion succeeds');
    $wavPath = $work . DIRECTORY_SEPARATOR . 'spectrum.wav';
    $wav = is_file($wavPath) ? file_get_contents($wavPath) : '';
    $check($wav !== '', 'Spectrum WAV file was created');
    if ($wav !== '') {
        $check(substr($wav, 0, 4) === 'RIFF' && substr($wav, 8, 8) === "WAVEfmt ", 'WAV has a RIFF/WAVE header');
        $check(substr($wav, 36, 4) === 'data', 'WAV contains a data chunk');
        $rate = unpack('Vrate', substr($wav, 24, 4));
        $check($rate['rate'] === 22050, 'WAV uses the requested sample rate');
    }

    $result = $run(array($input, '-m', 'C64', '-o', 'c64.prg'), $work);
    $check($result['status'] === 0, 'C64 PRG conversion succeeds');
    $prg = $checkFileHash('c64.prg', 'c3dea050ed45d4b2347a4b408ff0cb375a1dbd1b8d3166c51bbb0f3e4cf6531d');
    if ($prg !== '') {
        $check(substr($prg, 0, 2) === "\x01\x08", 'C64 PRG has the $0801 load address');
        $check(substr($prg, 2, 4) === pack('v2', 0x080c, 10), 'first C64 line has the correct link and line number');
        $check(strpos($prg, "\x99\x20\x22HI\x22\x00") !== false, 'PRINT is tokenized in the first C64 line');
        $check(strpos($prg, "\x89\x20\x31\x30\x00") !== false, 'GOTO is tokenized in the second C64 line');
        $check(substr($prg, -2) === "\x00\x00", 'C64 PRG has its end-of-program marker');
    }

    $commodoreLoads = array(
        'VIC-20' => array('VIC-20', 0x1001),
        'PET BASIC 2' => array('PET', 0x0401),
        'PET/CBM BASIC 4' => array('CBM', 0x0401),
        'Plus/4' => array('PLUS4', 0x1001),
        'Commodore 128' => array('C128', 0x1C01)
    );
    foreach ($commodoreLoads as $label => $profile) {
        list($machine, $address) = $profile;
        $output = strtolower(str_replace(array('/', ' '), '-', $label)) . '.prg';
        $result = $run(array($input, '-m', $machine, '-o', $output), $work);
        $check($result['status'] === 0, $label . ' PRG conversion succeeds');
        $modelPrgPath = $work . DIRECTORY_SEPARATOR . $output;
        $modelPrg = is_file($modelPrgPath) ? file_get_contents($modelPrgPath) : '';
        $check($modelPrg !== '', $label . ' PRG was created');
        if ($modelPrg !== '') {
            $check(substr($modelPrg, 0, 2) === pack('v', $address), $label . ' PRG has the correct default load address');
            $check(substr($modelPrg, 2, 4) === pack('v2', $address + 11, 10), $label . ' first BASIC line has a correct link pointer');
            $check(strpos($modelPrg, "\x99\x20\x22HI\x22\x00") !== false, $label . ' uses the common BASIC PRINT token');
            $check(substr($modelPrg, -2) === "\x00\x00", $label . ' PRG has its end-of-program marker');
        }
    }

    $result = $run(array($input, '-m', 'PET/CBM', '-o', 'ambiguous-pet.prg'), $work);
    $check($result['status'] === 2, 'ambiguous PET/CBM selection is rejected');
    $check(strpos($result['output'], 'Choose -m PET for BASIC 2.0 or -m CBM for BASIC 4.0') !== false, 'ambiguous PET/CBM selection explains the dialect choices');

    $sharedInput = $writeFixture(
        'commodore-shared.bas',
        "10 rem This is a REM test file\n20 print \"Hello World\"\n30 goto 20\n"
    );
    foreach ($commodoreLoads as $label => $profile) {
        $machine = $profile[0];
        $output = strtolower(str_replace(array('/', ' '), '-', $label)) . '-shared.prg';
        $result = $run(array($sharedInput, '-m', $machine, '-o', $output), $work);
        $check($result['status'] === 0, $label . ' accepts the shared lowercase BASIC sample');
        $modelPrgPath = $work . DIRECTORY_SEPARATOR . $output;
        $modelPrg = is_file($modelPrgPath) ? file_get_contents($modelPrgPath) : '';
        $check(
            strpos($modelPrg, "\x8F") !== false
                && strpos($modelPrg, "\x99\x20\x22") !== false
                && strpos($modelPrg, "\x89\x20\x32\x30") !== false,
            $label . ' tokenizes REM, PRINT, and GOTO from the shared sample'
        );
    }

    $lowercaseInput = $writeFixture('commodore-lowercase.bas', "10 print \"hello world\"\n");
    $result = $run(array($lowercaseInput, '-m', 'VIC20', '-cs', '-o', 'vic20-lowercase.prg'), $work);
    $check($result['status'] === 0, 'VIC-20 accepts petcat-style lowercase text');
    $lowercasePrg = is_file($work . DIRECTORY_SEPARATOR . 'vic20-lowercase.prg')
        ? file_get_contents($work . DIRECTORY_SEPARATOR . 'vic20-lowercase.prg')
        : '';
    $check(strpos($lowercasePrg, "\x99\x20\x22HELLO WORLD\x22") !== false, 'VIC-20 -cs maps lowercase text to unshifted letters');

    $cbmInput = $writeFixture('cbm-basic4.bas', "10 DLOAD \"FILE\"\n");
    $result = $run(array($cbmInput, '-m', 'CBM', '-o', 'cbm-basic4.prg'), $work);
    $check($result['status'] === 0, 'CBM BASIC 4.0 disk command conversion succeeds');
    $cbmPrg = is_file($work . DIRECTORY_SEPARATOR . 'cbm-basic4.prg') ? file_get_contents($work . DIRECTORY_SEPARATOR . 'cbm-basic4.prg') : '';
    $check(strpos($cbmPrg, "\xD6\x20\x22FILE\x22") !== false, 'CBM BASIC 4.0 uses the DLOAD token');

    $plus4Input = $writeFixture('plus4-basic35.bas', "10 GRAPHIC 1\n");
    $result = $run(array($plus4Input, '-m', 'PLUS/4', '-o', 'plus4-basic35.prg'), $work);
    $check($result['status'] === 0, 'Plus/4 BASIC 3.5 graphics command conversion succeeds');
    $plus4Prg = is_file($work . DIRECTORY_SEPARATOR . 'plus4-basic35.prg') ? file_get_contents($work . DIRECTORY_SEPARATOR . 'plus4-basic35.prg') : '';
    $check(strpos($plus4Prg, "\xDE\x20\x31") !== false, 'Plus/4 BASIC 3.5 uses the GRAPHIC token');

    $result = $run(array($input, '-m', 'PLUS4', '-r', '-o', 'plus4.raw'), $work);
    $check($result['status'] === 0, 'Plus/4 raw output conversion succeeds');
    $plus4Raw = is_file($work . DIRECTORY_SEPARATOR . 'plus4.raw') ? file_get_contents($work . DIRECTORY_SEPARATOR . 'plus4.raw') : '';
    $check(substr($plus4Raw, 0, 4) === pack('v2', 0x100C, 10), 'Plus/4 raw output omits the PRG load address');

    $c128Input = $writeFixture('c128-basic70.bas', "10 BANK 0,1:GRAPHIC 2\n20 PRINT POT(1)\n");
    $result = $run(array($c128Input, '-m', 'C128', '-o', 'c128-basic70.prg'), $work);
    $check($result['status'] === 0, 'C128 BASIC 7.0 extended command conversion succeeds');
    $c128Prg = is_file($work . DIRECTORY_SEPARATOR . 'c128-basic70.prg') ? file_get_contents($work . DIRECTORY_SEPARATOR . 'c128-basic70.prg') : '';
    $check(strpos($c128Prg, "\xFE\x02\x20\x30\x2C\x31") !== false, 'C128 BASIC 7.0 BANK uses a two-byte token');
    $check(strpos($c128Prg, "\xDE\x20\x32") !== false, 'C128 BASIC 7.0 GRAPHIC uses its single-byte token');
    $check(strpos($c128Prg, "\xCE\x02\x28\x31\x29") !== false, 'C128 BASIC 7.0 POT uses a two-byte function token');

    $result = $run(array($input, '-m', 'C64', '-d', '-o', 'disk.prg'), $work);
    $check($result['status'] === 0, 'C64 D64 conversion succeeds');
    $disk = $checkFileHash('disk.d64', '0a4392033034e70ed7748b1f75cb64525232bd46e58d5e794d2f1b5af64ef0bb');
    if ($disk !== '') {
        $bamOffset = 91392;
        $directoryOffset = 91648;
        $programOffset = 86016;
        $check(strlen($disk) === 174848, 'D64 image has the standard 35-track size');
        $check(substr($disk, $bamOffset + 2, 1) === "\x41", 'D64 contains a valid BAM sector marker');
        $check(substr($disk, $directoryOffset + 2, 1) === "\x82", 'D64 directory contains a PRG entry');
        $check(substr($disk, $directoryOffset + 5, 4) === 'DISK', 'D64 directory uses the output file name');
        $check(substr($disk, $programOffset + 2, strlen($prg)) === $prg, 'D64 file data contains the generated PRG');
    }

    $invalidInput = $writeFixture('invalid-order.bas', "20 PRINT \"HI\"\n10 PRINT \"LOW\"\n");
    $result = $run(array($invalidInput, '-m', 'C64', '-o', 'invalid.prg'), $work);
    $check($result['status'] === 2, 'out-of-order C64 line numbers are rejected');
    $check(strpos($result['output'], "doesn't come after") !== false, 'line-order failure explains the C64 restriction');

    $result = $run(array($input, '-m', 'C64', '-d', '-r', '-o', 'raw.prg'), $work);
    $check($result['status'] === 2, 'D64 output cannot be combined with raw output');
    $check(strpos($result['output'], "can't be used with -r") !== false, 'invalid D64/raw combination reports the reason');

    $badControl = $writeFixture('invalid-control.bas', "10 PRINT \"{not-a-code}\"\n");
    $result = $run(array($badControl, '-m', 'C64', '-o', 'invalid-control.prg'), $work);
    $check($result['status'] === 2, 'unknown C64 control codes are rejected');
    $check(strpos($result['output'], 'Unknown control code') !== false, 'unknown C64 control code reports a useful error');

    if (!copy($converter, $work . DIRECTORY_SEPARATOR . 'batoco.php')) {
        throw new RuntimeException('Could not prepare the web-mode test copy.');
    }
    $socket = stream_socket_server('tcp://127.0.0.1:0', $socketError, $socketMessage);
    if ($socket === false) {
        throw new RuntimeException('Could not reserve a local test port: ' . $socketMessage);
    }
    $address = stream_socket_get_name($socket, false);
    fclose($socket);
    $port = (int) substr(strrchr($address, ':'), 1);
    $serverLog = $work . DIRECTORY_SEPARATOR . 'web-server.log';
    $webServer = proc_open(
        array(PHP_BINARY, '-S', '127.0.0.1:' . $port, 'batoco.php'),
        array(
            0 => array('file', '/dev/null', 'r'),
            1 => array('file', $serverLog, 'a'),
            2 => array('file', $serverLog, 'a')
        ),
        $serverPipes,
        $work
    );
    if (!is_resource($webServer)) {
        throw new RuntimeException('Could not start the local web-mode test server.');
    }
    $ready = false;
    for ($attempt = 0; $attempt < 40; $attempt++) {
        $connection = @fsockopen('127.0.0.1', $port, $connectError, $connectMessage, 0.1);
        if (is_resource($connection)) {
            fclose($connection);
            $ready = true;
            break;
        }
        usleep(50000);
    }
    if (!$ready) {
        throw new RuntimeException('The local web-mode test server did not start.');
    }
    $httpGet = function ($query) use ($port) {
        $context = stream_context_create(array('http' => array('ignore_errors' => true, 'timeout' => 5)));
        $body = @file_get_contents('http://127.0.0.1:' . $port . '/batoco.php?' . $query, false, $context);
        $status = 0;
        foreach (($http_response_header ?? array()) as $header) {
            if (preg_match('/^HTTP\/\S+\s+(\d+)/', $header, $match)) {
                $status = (int) $match[1];
            }
        }
        return array('status' => $status, 'body' => $body === false ? '' : $body);
    };
    $response = $httpGet('input=sample.bas&m=C64&o=web.prg');
    $check($response['status'] === 200, 'web mode accepts a supported input file');
    $check(strpos($response['body'], 'OK: wrote web.prg') !== false, 'web mode reports its generated output');
    $checkFileHash('web.prg', 'c3dea050ed45d4b2347a4b408ff0cb375a1dbd1b8d3166c51bbb0f3e4cf6531d');

    $response = $httpGet('input=sample.bas&m=PLUS4&o=web-plus4.prg');
    $check($response['status'] === 200, 'web mode accepts a Plus/4 machine profile');
    $check(strpos($response['body'], 'OK: wrote web-plus4.prg') !== false, 'web mode reports its Plus/4 output');
    $webPlus4Path = $work . DIRECTORY_SEPARATOR . 'web-plus4.prg';
    $webPlus4 = is_file($webPlus4Path) ? file_get_contents($webPlus4Path) : '';
    $check(substr($webPlus4, 0, 2) === "\x01\x10", 'web mode writes the Plus/4 BASIC load address');

    $response = $httpGet('input=..%2Fetc%2Fpasswd&m=C64&o=blocked.prg');
    $check($response['status'] === 400, 'web mode rejects path traversal in input names');
    $check(strpos($response['body'], 'Invalid input file name') !== false, 'web input rejection explains the invalid name');

    $response = $httpGet('input=sample.bas&m=C64&o=..%2Fescape.prg');
    $check($response['status'] === 400, 'web mode rejects output paths');
    $check(strpos($response['body'], 'Output file name may only contain') !== false, 'web output rejection explains the allowed name format');
} catch (Throwable $error) {
    $failures++;
    fwrite(STDERR, "FAIL: " . $error->getMessage() . PHP_EOL);
} finally {
    if (is_resource($webServer)) {
        proc_terminate($webServer);
        proc_close($webServer);
    }
    foreach (glob($work . DIRECTORY_SEPARATOR . '*') as $path) {
        if (is_file($path)) {
            unlink($path);
        }
    }
    rmdir($work);
}

if ($failures > 0) {
    fwrite(STDERR, $failures . ' of ' . $checks . " checks failed.\n");
    exit(1);
}

echo $checks . " checks passed.\n";
