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

$checkD64Bam = function ($disk, $label) use ($check) {
    $errors = array();
    $sectorsInTrack = function ($track) {
        if ($track <= 17) return 21;
        if ($track <= 24) return 19;
        if ($track <= 30) return 18;
        return 17;
    };
    $sectorOffset = function ($track, $sector) use ($sectorsInTrack) {
        $precedingSectors = 0;
        for ($currentTrack = 1; $currentTrack < $track; $currentTrack++) {
            $precedingSectors += $sectorsInTrack($currentTrack);
        }
        return ($precedingSectors + $sector) * 256;
    };
    $expectedSize = 174848;
    if (strlen($disk) !== $expectedSize) {
        $check(false, $label . ' BAM check requires a standard 35-track D64 image');
        return;
    }

    $bamOffset = $sectorOffset(18, 0);
    $directoryOffset = $sectorOffset(18, 1);
    if (ord($disk[$bamOffset]) !== 18 || ord($disk[$bamOffset + 1]) !== 1 || ord($disk[$bamOffset + 2]) !== 0x41) {
        $errors[] = 'invalid BAM header or DOS marker';
    }

    $allocated = array();
    $markAllocated = function ($track, $sector, $description) use (&$allocated, &$errors) {
        $key = $track . ':' . $sector;
        if (isset($allocated[$key])) {
            $errors[] = $description . ' overlaps another allocated sector';
        }
        $allocated[$key] = true;
    };
    $markAllocated(18, 0, 'BAM sector');
    $markAllocated(18, 1, 'directory sector');

    $fileCount = 0;
    for ($entryOffset = $directoryOffset; $entryOffset + 32 <= $directoryOffset + 256; $entryOffset += 32) {
        $entryType = ord($disk[$entryOffset + 2]);
        if ($entryType === 0) {
            continue;
        }
        if (($entryType & 0x07) !== 2) {
            $errors[] = 'directory contains a non-PRG entry';
            continue;
        }
        $fileCount++;
        $track = ord($disk[$entryOffset + 3]);
        $sector = ord($disk[$entryOffset + 4]);
        $seen = array();
        $chainLength = 0;
        while ($track !== 0) {
            if ($track < 1 || $track > 35 || $sector >= $sectorsInTrack($track)) {
                $errors[] = 'file chain points outside the disk';
                break;
            }
            $key = $track . ':' . $sector;
            if (isset($seen[$key])) {
                $errors[] = 'file chain contains a cycle';
                break;
            }
            $seen[$key] = true;
            $markAllocated($track, $sector, 'file chain');
            $chainLength++;
            $offset = $sectorOffset($track, $sector);
            $nextTrack = ord($disk[$offset]);
            $nextSector = ord($disk[$offset + 1]);
            if ($nextTrack !== 0 && ($nextTrack > 35 || $nextSector >= $sectorsInTrack($nextTrack))) {
                $errors[] = 'file chain link points outside the disk';
                break;
            }
            $track = $nextTrack;
            $sector = $nextSector;
            if ($chainLength > 683) {
                $errors[] = 'file chain exceeds the disk capacity';
                break;
            }
        }
        $recordedBlocks = unpack('vvalue', substr($disk, $entryOffset + 30, 2));
        if ($recordedBlocks['value'] !== $chainLength) {
            $errors[] = 'directory block count does not match the file chain';
        }
    }
    if ($fileCount !== 1) {
        $errors[] = 'expected exactly one PRG directory entry';
    }

    for ($track = 1; $track <= 35; $track++) {
        $sectors = $sectorsInTrack($track);
        $bamEntry = $bamOffset + 4 * $track;
        $recordedFree = ord($disk[$bamEntry]);
        $actualFree = 0;
        $expectedFree = 0;
        for ($sector = 0; $sector < 24; $sector++) {
            $byte = ord($disk[$bamEntry + 1 + intdiv($sector, 8)]);
            $isMarkedFree = (($byte >> ($sector % 8)) & 1) === 1;
            $shouldBeFree = $sector < $sectors && !isset($allocated[$track . ':' . $sector]);
            if ($sector < $sectors) {
                if ($shouldBeFree) {
                    $expectedFree++;
                }
                if ($isMarkedFree) {
                    $actualFree++;
                }
            }
            if ($isMarkedFree !== $shouldBeFree) {
                $errors[] = 'track ' . $track . ' sector ' . $sector . ' has an incorrect BAM bit';
                break;
            }
        }
        if ($recordedFree !== $expectedFree || $recordedFree !== $actualFree) {
            $errors[] = 'track ' . $track . ' free-sector count does not match its bitmap';
        }
    }

    $check(
        count($errors) === 0,
        $label . ' BAM marks every file, directory and BAM sector unavailable and matches all per-track free counts and bits'
            . (count($errors) === 0 ? '' : ' (' . implode('; ', array_slice(array_unique($errors), 0, 5)) . ')')
    );
};

$readUef = function ($filename) use ($work) {
    $path = $work . DIRECTORY_SEPARATOR . $filename;
    if (!is_file($path)) {
        return array('header' => '', 'chunks' => array());
    }
    $uef = file_get_contents($path);
    if (substr($uef, 0, 12) !== "UEF File!\0\x0A\x00") {
        return array('header' => substr($uef, 0, 12), 'chunks' => array());
    }
    $chunks = array();
    $position = 12;
    while ($position + 6 <= strlen($uef)) {
        $id = unpack('vvalue', substr($uef, $position, 2));
        $length = unpack('Vvalue', substr($uef, $position + 2, 4));
        $position += 6;
        if ($position + $length['value'] > strlen($uef)) {
            return array('header' => substr($uef, 0, 12), 'chunks' => array());
        }
        $chunks[] = array(
            'id' => $id['value'],
            'data' => substr($uef, $position, $length['value'])
        );
        $position += $length['value'];
    }
    return array('header' => substr($uef, 0, 12), 'chunks' => $chunks);
};

$crc16 = function ($data) {
    $crc = 0;
    for ($i = 0; $i < strlen($data); $i++) {
        $crc ^= ord($data[$i]) << 8;
        for ($bit = 0; $bit < 8; $bit++) {
            $crc = ($crc & 0x8000)
                ? (($crc << 1) ^ 0x1021) & 0xFFFF
                : ($crc << 1) & 0xFFFF;
        }
    }
    return $crc;
};

$inspectBbcBlock = function ($block) use ($crc16) {
    if (strlen($block) < 27 || $block[0] !== "\x2A") {
        return array('valid' => false);
    }
    $nameEnd = strpos($block, "\0", 1);
    if ($nameEnd === false) {
        return array('valid' => false);
    }
    $filename = substr($block, 1, $nameEnd - 1);
    $headerEnd = $nameEnd + 1 + 4 + 4 + 2 + 2 + 1 + 4;
    if ($headerEnd + 2 > strlen($block)) {
        return array('valid' => false);
    }
    $header = substr($block, 1, $headerEnd - 1);
    $headerCrc = unpack('nvalue', substr($block, $headerEnd, 2));
    $fields = unpack(
        'Vload/Vexec/vblock/vlength/Cflag',
        substr($block, $nameEnd + 1, 13)
    );
    $dataStart = $headerEnd + 2;
    $data = substr($block, $dataStart, $fields['length']);
    if (strlen($data) !== $fields['length']) {
        return array('valid' => false);
    }
    $dataCrc = null;
    if ($fields['length'] > 0) {
        if ($dataStart + $fields['length'] + 2 > strlen($block)) {
            return array('valid' => false);
        }
        $dataCrc = unpack('nvalue', substr($block, $dataStart + $fields['length'], 2));
        $dataCrc = $dataCrc['value'];
    }
    return array(
        'valid' => $headerCrc['value'] === $crc16($header)
            && ($fields['length'] === 0 || $dataCrc === $crc16($data)),
        'filename' => $filename,
        'load' => $fields['load'],
        'exec' => $fields['exec'],
        'block' => $fields['block'],
        'length' => $fields['length'],
        'flag' => $fields['flag'],
        'data' => $data
    );
};

$inspectAtomBlock = function ($headerChunk, $programChunk, $checksumChunk) {
    if(substr($headerChunk, 0, 3) !== "\x08N\xFF"
        || substr($programChunk, 0, 3) !== "\x08N\xFF"
        || substr($checksumChunk, 0, 3) !== "\x08N\xFF") {
        return array('valid' => false);
    }

    $header = substr($headerChunk, 3);
    $program = substr($programChunk, 3);
    $checksumData = substr($checksumChunk, 3);
    $nameEnd = strpos($header, "\x0D", 4);
    if($nameEnd === false || strlen($header) < $nameEnd + 9 || strlen($checksumData) !== 1)
        return array('valid' => false);

    $fields = unpack('Cflags/nblock/ClengthM1/nexec/nload', substr($header, $nameEnd + 1, 8));
    return array(
        'valid' => ord($checksumData[0]) === (array_sum(unpack('C*', $header.$program)) & 0xFF),
        'name' => substr($header, 4, $nameEnd - 4),
        'flags' => $fields['flags'],
        'block' => $fields['block'],
        'length' => $fields['lengthM1'] + 1,
        'exec' => $fields['exec'],
        'load' => $fields['load'],
        'data' => $program
    );
};

try {
    $check($crc16('123456789') === 0x31C3, 'BBC cassette CRC matches the XMODEM check value');
    $input = $writeFixture('sample.bas', "10 PRINT \"HI\"\n20 GOTO 10\n");

    $msxInput = $writeFixture('msx-sample.bas', "10 PRINT \"HI\"\n20 GOTO 10\n");
    $msxExpected = "\xFF"
        . pack('v', 0x800C) . pack('v', 10) . "\x91 \x22HI\x22\x00"
        . pack('v', 0x8016) . pack('v', 20) . "\x89 \x0E\x0A\x00\x00"
        . "\x00\x00";
    foreach (array('MSX1' => '1.0', 'MSX2' => '2.0') as $machine => $version) {
        $base = strtolower($machine) . '-sample';
        $result = $run(array($msxInput, '-m', $machine, '-o', $base . '.bas'), $work);
        $check($result['status'] === 0, $machine . ' BASIC ' . $version . ' creates both MSX outputs');
        $basPath = $work . DIRECTORY_SEPARATOR . $base . '.bas';
        $casPath = $work . DIRECTORY_SEPARATOR . $base . '.cas';
        $bas = is_file($basPath) ? file_get_contents($basPath) : '';
        $cas = is_file($casPath) ? file_get_contents($casPath) : '';
        $check($bas === $msxExpected, $machine . ' writes linked tokenized BASIC lines and an end marker');
        $sync = "\x1F\xA6\xDE\xBA\xCC\x13\x7D\x74";
        $casName = strtoupper(substr($machine . '-sample', 0, 6));
        $casHeader = $sync . str_repeat("\xD3", 10) . $casName;
        $casHeader = str_pad($casHeader, 24, " ");
        $check(
            $cas !== ''
                && substr($cas, 0, 32) === substr($casHeader, 0, 24) . $sync
                && substr($cas, 32) === substr($msxExpected, 1) . str_repeat("\0", 7),
            $machine . ' CAS has a BASIC file header, token stream, and seven-byte trailer'
        );
    }

    $msxNumbers = $writeFixture(
        'msx-numbers.bas',
        "10 PRINT 9,10,255,256,1.5,&H2A,&O17\n20 IF A=1 THEN 30 ELSE 40\n"
    );
    $result = $run(array($msxNumbers, '-m', 'MSX1', '-o', 'msx-numbers.bas'), $work);
    $msxNumberProgram = is_file($work . DIRECTORY_SEPARATOR . 'msx-numbers.bas')
        ? file_get_contents($work . DIRECTORY_SEPARATOR . 'msx-numbers.bas')
        : '';
    $check($result['status'] === 0, 'MSX BASIC tokenizes numeric constants and branch targets');
    $check(
        strpos($msxNumberProgram, "\x91 \x1A,\x0F\x0A,\x0F\xFF,\x1C\x00\x01,\x1D\x41\x15\x00\x00,\x0C\x2A\x00,\x0B\x0F\x00") !== false,
        'MSX BASIC uses native small, integer, BCD, hexadecimal, and octal encodings'
    );
    $check(
        strpos($msxNumberProgram, "\x8B A\xEF\x12 \xDA\x20\x0E\x1E\x00\x20\x3A\xA1\x20\x0E\x28\x00") !== false,
        'MSX BASIC encodes THEN and ELSE line references'
    );

    $msx2Feature = $writeFixture('msx2-feature.bas', "10 COPY SCREEN\n");
    $result = $run(array($msx2Feature, '-m', 'MSX2', '-o', 'msx2-feature-output.bas'), $work);
    $check($result['status'] === 0, 'MSX2 BASIC accepts its COPY command');
    $result = $run(array($msx2Feature, '-m', 'MSX1', '-o', 'msx1-invalid.bas'), $work);
    $check($result['status'] === 2, 'MSX1 BASIC rejects MSX2-only commands');
    $check(
        strpos($result['output'], 'MSX2-only') !== false,
        'MSX1 rejection explains that the BASIC feature needs MSX2'
    );
    $check(
        !file_exists($work . DIRECTORY_SEPARATOR . 'msx1-invalid.bas')
            && !file_exists($work . DIRECTORY_SEPARATOR . 'msx1-invalid.cas'),
        'MSX1 rejection writes neither output file'
    );

    $result = $run(array($msxInput, '-m', 'MSX', '-n', 'LONGNAME', '-o', 'msx-custom.cas'), $work);
    $customMsxCas = is_file($work . DIRECTORY_SEPARATOR . 'msx-custom.cas')
        ? file_get_contents($work . DIRECTORY_SEPARATOR . 'msx-custom.cas')
        : '';
    $check($result['status'] === 0, 'MSX shorthand and custom tape names are accepted');
    $check(
        $customMsxCas !== ''
            && substr($customMsxCas, 18, 6) === 'LONGNA'
            && is_file($work . DIRECTORY_SEPARATOR . 'msx-custom.bas'),
        'MSX tape names are limited to six characters and both files share a basename'
    );

    foreach (array(array('-r'), array('-3'), array('-z'), array('-w'), array('-f')) as $options) {
        $result = $run(array_merge(array($msxInput, '-m', 'MSX1', '-o', 'invalid-msx.bas'), $options), $work);
        $check(
            $result['status'] === 2
                && !file_exists($work . DIRECTORY_SEPARATOR . 'invalid-msx.bas')
                && !file_exists($work . DIRECTORY_SEPARATOR . 'invalid-msx.cas'),
            'Unsupported MSX output options fail without writing files: ' . implode(' ', $options)
        );
    }

    $atariInput = $writeFixture(
        'atari-basic-sample.bas',
        "10 A=10:PRINT \"HI\";A\n20 GOTO 10\n30 END\n"
    );
    $atariOutputs = array();
    foreach (array(
        'ATARIBASICA' => 'A',
        'ATARIBASICB' => 'B',
        'ATARIBASICC' => 'C'
    ) as $machine => $revision) {
        $base = 'atari-rev-' . strtolower($revision);
        $result = $run(array($atariInput, '-m', $machine, '-v', '-o', $base . '.bas'), $work);
        $basPath = $work . DIRECTORY_SEPARATOR . $base . '.bas';
        $casPath = $work . DIRECTORY_SEPARATOR . $base . '.cas';
        $bas = is_file($basPath) ? file_get_contents($basPath) : '';
        $cas = is_file($casPath) ? file_get_contents($casPath) : '';
        $check($result['status'] === 0, 'Atari BASIC Revision ' . $revision . ' conversion succeeds');
        $check(strpos($result['output'], 'Atari BASIC Rev. ' . $revision) !== false,
            'Atari BASIC Revision ' . $revision . ' profile is selected');
        $check($bas !== '' && $cas !== '', 'Atari Revision ' . $revision . ' creates .BAS and .CAS files');
        $atariOutputs[$revision] = array('bas' => $bas, 'cas' => $cas);
    }

    $atariBas = $atariOutputs['A']['bas'];
    $atariHeader = strlen($atariBas) >= 14 ? unpack('v7', substr($atariBas, 0, 14)) : array();
    $atariVntLength = isset($atariHeader[3], $atariHeader[2]) ? $atariHeader[3] - $atariHeader[2] + 1 : 0;
    $atariVnt = $atariVntLength > 0 ? substr($atariBas, 14, $atariVntLength) : '';
    $atariVvtOffset = 14 + $atariVntLength;
    $atariProgramOffset = $atariVvtOffset + 8;
    $atariProgram = $atariProgramOffset <= strlen($atariBas) ? substr($atariBas, $atariProgramOffset) : '';
    $check(
        isset($atariHeader[1], $atariHeader[2], $atariHeader[3], $atariHeader[4], $atariHeader[5], $atariHeader[6], $atariHeader[7])
            && $atariHeader[1] === 0 && $atariHeader[2] === 0x100
            && $atariHeader[4] === $atariHeader[2] + $atariVntLength
            && $atariHeader[5] === $atariHeader[4] + 8
            && $atariHeader[6] < $atariHeader[7]
            && substr($atariBas, -10) === "\x00\x80\x0A\x0A\x19\x0F"."C:\x9B\x16",
        'Atari .BAS contains consistent memory pointers and a variable table'
    );
    $check($atariVnt === "\xC1\0", 'Atari .BAS stores the variable name table in native form');
    $check(
        substr($atariBas, $atariVvtOffset, 8) === "\0\0".str_repeat("\0", 6),
        'Atari .BAS stores an initialized scalar variable entry'
    );
    $check(
        strpos($atariProgram, "\x36\x80\x2D\x0E\x40\x10\x00\x00\x00\x00\x14") !== false
            && strpos($atariProgram, "\x20\x0FHI\x9B\x15\x80\x16") !== false
            && strpos($atariProgram, "\x0A\x17\x0A\x00") !== false,
        'Atari .BAS encodes implied LET, PRINT, strings, and line references'
    );
    $check(
        $atariOutputs['A']['bas'] === $atariOutputs['B']['bas']
            && $atariOutputs['B']['bas'] === $atariOutputs['C']['bas'],
        'Atari BASIC revisions share the documented token and file layout'
    );

    $parseAtariCas = function ($cas) {
        $chunks = array();
        $offset = 0;
        while($offset + 8 <= strlen($cas))
        {
            $type = substr($cas, $offset, 4);
            $header = unpack('vlength/vaux', substr($cas, $offset + 4, 4));
            $length = $header['length'];
            if($offset + 8 + $length > strlen($cas))
                return array();
            $chunks[] = array(
                'type' => $type,
                'aux' => $header['aux'],
                'data' => substr($cas, $offset + 8, $length)
            );
            $offset += 8 + $length;
        }
        return $offset === strlen($cas) ? $chunks : array();
    };
    $atariCasChunks = $parseAtariCas($atariOutputs['A']['cas']);
    $atariCasRecords = array_values(array_filter($atariCasChunks, function ($chunk) {
        return $chunk['type'] === 'data';
    }));
    $atariRestored = '';
    $atariChecksumsValid = true;
    foreach ($atariCasRecords as $recordChunk) {
        $record = $recordChunk['data'];
        if (strlen($record) !== 132 || substr($record, 0, 2) !== "\x55\x55") {
            $atariChecksumsValid = false;
            continue;
        }
        $checksum = 0;
        for ($index = 0; $index < 131; $index++)
            $checksum += ord($record[$index]);
        while ($checksum > 0xFF)
            $checksum = ($checksum & 0xFF) + ($checksum >> 8);
        $atariChecksumsValid = $atariChecksumsValid && ord($record[131]) === $checksum;
        if ($record[2] === "\xFA")
            $atariRestored .= substr($record, 3, ord($record[130]));
        elseif ($record[2] === "\xFC")
            $atariRestored .= substr($record, 3, 128);
    }
    $check(
        count($atariCasChunks) >= 4
            && $atariCasChunks[0]['type'] === 'FUJI'
            && $atariCasChunks[1]['type'] === 'baud'
            && $atariCasChunks[1]['aux'] === 600
            && $atariCasRecords[0]['aux'] === 20000,
        'Atari .CAS uses a tape description, 600-baud setting, and cassette lead-in'
    );
    $check(
        count($atariCasRecords) >= 2
            && $atariCasRecords[count($atariCasRecords) - 1]['data'][2] === "\xFE"
            && $atariChecksumsValid,
        'Atari .CAS contains valid checksummed data and EOF records'
    );
    $check($atariRestored === $atariOutputs['A']['bas'],
        'Atari .CAS records reconstruct the complete tokenized .BAS file');

    $largeAtariInput = $writeFixture(
        'atari-large-cassette.bas',
        "10 REM " . str_repeat('A', 120) . "\n20 REM " . str_repeat('B', 120) . "\n"
    );
    $result = $run(array($largeAtariInput, '-m', 'ATARIBASICC', '-o', 'atari-large-cassette.bas'), $work);
    $largeAtariBas = is_file($work . DIRECTORY_SEPARATOR . 'atari-large-cassette.bas')
        ? file_get_contents($work . DIRECTORY_SEPARATOR . 'atari-large-cassette.bas') : '';
    $largeAtariCas = is_file($work . DIRECTORY_SEPARATOR . 'atari-large-cassette.cas')
        ? file_get_contents($work . DIRECTORY_SEPARATOR . 'atari-large-cassette.cas') : '';
    $largeAtariChunks = $parseAtariCas($largeAtariCas);
    $largeAtariRecords = array_values(array_filter($largeAtariChunks, function ($chunk) {
        return $chunk['type'] === 'data';
    }));
    $largeAtariFlags = array_map(function ($chunk) {
        return ord($chunk['data'][2]);
    }, $largeAtariRecords);
    $check($result['status'] === 0 && strlen($largeAtariBas) > 256,
        'Atari BASIC creates a multi-record cassette for a larger program');
    $check(
        in_array(0xFC, $largeAtariFlags, true)
            && in_array(0xFA, $largeAtariFlags, true)
            && end($largeAtariFlags) === 0xFE,
        'Atari .CAS marks full, partial, and EOF records correctly'
    );

    $atariArrayInput = $writeFixture('atari-array.bas', "10 DIM A(5),B$(3)\n20 A(1)=2:B$(1)=\"X\"\n");
    $result = $run(array($atariArrayInput, '-m', 'ATARIBASICB', '-o', 'atari-array.bas'), $work);
    $atariArrayBas = is_file($work . DIRECTORY_SEPARATOR . 'atari-array.bas')
        ? file_get_contents($work . DIRECTORY_SEPARATOR . 'atari-array.bas') : '';
    $atariArrayHeader = strlen($atariArrayBas) >= 14 ? unpack('v7', substr($atariArrayBas, 0, 14)) : array();
    $atariArrayVntLength = isset($atariArrayHeader[3], $atariArrayHeader[2])
        ? $atariArrayHeader[3] - $atariArrayHeader[2] + 1 : 0;
    $atariArrayVnt = $atariArrayVntLength > 0 ? substr($atariArrayBas, 14, $atariArrayVntLength) : '';
    $atariArrayVvtOffset = 14 + $atariArrayVntLength;
    $check(
        $result['status'] === 0 && $atariArrayVnt === "\x41\xA8\x42\x24\xA8\0"
            && substr($atariArrayBas, $atariArrayVvtOffset, 16)
                === "\x40\0".str_repeat("\0", 6)."\x80\x01".str_repeat("\0", 6),
        'Atari BASIC DIM statements create native numeric and string-array entries'
    );

    foreach (array(
        'ATARI400' => 'Rev. A',
        'ATARI800' => 'Rev. A',
        'ATARI600XL' => 'Rev. B',
        'ATARI800XLB' => 'Rev. B',
        'ATARI800XLC' => 'Rev. C',
        'ATARI65XE' => 'Rev. C',
        'ATARI130XE' => 'Rev. C',
        'ATARI800XE' => 'Rev. C',
        'ATARIXEGS' => 'Rev. C'
    ) as $machine => $version) {
        $result = $run(array($atariInput, '-m', $machine, '-v', '-o', 'atari-machine-alias.bas'), $work);
        $check($result['status'] === 0 && strpos($result['output'], $version) !== false,
            $machine . ' selects its model-default Atari BASIC revision');
    }

    $atariCompactInput = $writeFixture(
        'atari-compact-statements.bas',
        "10 TOTAL=99.9999999999:GOTO20\n20 PRINT TOTAL\n"
    );
    $result = $run(array($atariCompactInput, '-m', 'ATARIBASICA', '-o', 'atari-compact-statements.bas'), $work);
    $compactBas = is_file($work . DIRECTORY_SEPARATOR . 'atari-compact-statements.bas')
        ? file_get_contents($work . DIRECTORY_SEPARATOR . 'atari-compact-statements.bas') : '';
    $compactHeader = strlen($compactBas) >= 14 ? unpack('v7', substr($compactBas, 0, 14)) : array();
    $compactVntLength = isset($compactHeader[3], $compactHeader[2])
        ? $compactHeader[3] - $compactHeader[2] + 1 : 0;
    $compactProgramOffset = 14 + $compactVntLength + 8;
    $compactProgram = substr($compactBas, $compactProgramOffset);
    $check(
        $result['status'] === 0
            && substr($compactBas, 14, $compactVntLength) === "TOTA\xCC\0"
            && strpos($compactProgram, "\x0E\x41\x01\0\0\0\0") !== false
            && strpos($compactProgram, "\x0A\x17\x14\0") !== false,
        'Atari tokenization handles compact GOTO, keyword-like names, and rounded BCD numbers'
    );

    $result = $run(
        array($atariInput, '-m', 'ATARIBASICA', '-n', 'CUSTOM TAPE', '-o', 'atari-custom-name.bas'),
        $work
    );
    $customAtariCas = is_file($work . DIRECTORY_SEPARATOR . 'atari-custom-name.cas')
        ? file_get_contents($work . DIRECTORY_SEPARATOR . 'atari-custom-name.cas') : '';
    $customAtariChunks = $parseAtariCas($customAtariCas);
    $check(
        $result['status'] === 0 && isset($customAtariChunks[0])
            && $customAtariChunks[0]['type'] === 'FUJI'
            && $customAtariChunks[0]['data'] === 'CUSTOM TAPE',
        'Atari -n sets the cassette description in the CAS file'
    );

    $unsupportedAtariInput = $writeFixture('atari-unsupported-character.bas', "10 PRINT @\n");
    $result = $run(
        array($unsupportedAtariInput, '-m', 'ATARIBASICA', '-o', 'unsupported-char-output.bas'),
        $work
    );
    $check(
        $result['status'] === 2
            && strpos($result['output'], 'unsupported character') !== false
            && !file_exists($work . DIRECTORY_SEPARATOR . 'unsupported-char-output.bas')
            && !file_exists($work . DIRECTORY_SEPARATOR . 'unsupported-char-output.cas'),
        'Atari BASIC rejects unsupported syntax instead of writing invalid token bytes'
    );

    $result = $run(array($atariInput, '-m', 'ATARI800XL', '-o', 'ambiguous-atari.bas'), $work);
    $check($result['status'] === 2
        && strpos($result['output'], 'choose ATARI800XLB or ATARI800XLC') !== false
        && !file_exists($work . DIRECTORY_SEPARATOR . 'ambiguous-atari.bas')
        && !file_exists($work . DIRECTORY_SEPARATOR . 'ambiguous-atari.cas'),
        'Ambiguous Atari 800XL revisions are rejected before output is written');

    $result = $run(array($input, '-m', 'SPECTRUM', '-o', 'spectrum.tap'), $work);
    $check($result['status'] === 0, 'Spectrum conversion succeeds');
    $checkFileHash('spectrum.tap', 'f720f19b0606faa72bad693b5862f228458d89f7637c2b2da06bfb86616eae0d');

    $nextBasicInput = $writeFixture('next-basic.bas', "10 PRINT \"HI\"\n20 GOTO 10\n");
    $nextBasResult = $run(array($nextBasicInput, '-m', 'NEXT', '-o', 'next-basic-output.bas'), $work);
    $nextBasPath = $work . DIRECTORY_SEPARATOR . 'next-basic-output.bas';
    $nextBas = is_file($nextBasPath) ? file_get_contents($nextBasPath) : '';
    $check(
        $nextBasResult['status'] === 0
            && strpos($nextBasResult['output'], 'Warning:') === false
            && substr($nextBas, 0, 8) === 'PLUS3DOS',
        'Spectrum NEXT writes native .BAS files without extension warnings'
    );
    $nextTapResult = $run(
        array($nextBasicInput, '-m', 'NEXT', '-t', '-n', 'NEXT-TAPE', '-o', 'next-tape-output.bas'),
        $work
    );
    $nextTapPath = $work . DIRECTORY_SEPARATOR . 'next-tape-output.tap';
    $nextTap = is_file($nextTapPath) ? file_get_contents($nextTapPath) : '';
    $nextTapHeaderLength = strlen($nextTap) >= 2 ? unpack('vlength', substr($nextTap, 0, 2))['length'] : 0;
    $nextTapHeader = $nextTapHeaderLength > 0
        ? substr($nextTap, 2, $nextTapHeaderLength)
        : '';
    $nextTapDataOffset = 2 + $nextTapHeaderLength;
    $nextTapDataLength = strlen($nextTap) >= $nextTapDataOffset + 2
        ? unpack('vlength', substr($nextTap, $nextTapDataOffset, 2))['length']
        : 0;
    $nextTapData = $nextTapDataLength > 0
        ? substr($nextTap, $nextTapDataOffset + 2, $nextTapDataLength)
        : '';
    $nextTapHeaderChecksum = 0;
    for ($index = 2; $index < 18 && $index < strlen($nextTapHeader); $index++) {
        $nextTapHeaderChecksum ^= ord($nextTapHeader[$index]);
    }
    $nextTapDataChecksum = 0;
    for ($index = 0; $index < strlen($nextTapData) - 1; $index++) {
        $nextTapDataChecksum ^= ord($nextTapData[$index]);
    }
    $check(
        $nextTapResult['status'] === 0
            && is_file($nextTapPath)
            && !is_file($work . DIRECTORY_SEPARATOR . 'next-tape-output.bas')
            && strpos($nextTapResult['output'], 'Warning:') === false,
        'Spectrum NEXT -t selects a .TAP output and replaces the requested extension'
    );
    $check(
        strlen($nextTapHeader) === 19
            && ord($nextTapHeader[0]) === 0
            && substr($nextTapHeader, 2, 9) === 'NEXT-TAPE'
            && ord($nextTapHeader[18]) === $nextTapHeaderChecksum
            && $nextTapDataLength === strlen($nextTapData)
            && $nextTapData !== ''
            && ord($nextTapData[0]) === 0xFF
            && substr($nextTapData, 1, -1) === substr($nextBas, 128)
            && ord($nextTapData[strlen($nextTapData) - 1]) === $nextTapDataChecksum,
        'Spectrum NEXT TAP has valid standard Spectrum header/data blocks and preserves NEXT tokens'
    );
    @unlink($work . DIRECTORY_SEPARATOR . 'out.tap');
    $nextTapDefaultResult = $run(array($nextBasicInput, '-m', 'NEXT', '-t'), $work);
    $check(
        $nextTapDefaultResult['status'] === 0
            && is_file($work . DIRECTORY_SEPARATOR . 'out.tap'),
        'Spectrum NEXT -t defaults to out.tap without changing the native out.bas default'
    );
    foreach (array(
        array('-r'),
        array('-3'),
        array('-z'),
        array('-w'),
    ) as $incompatibleNextOption) {
        $invalidNextName = 'invalid-next-' . strtolower(substr(implode('', $incompatibleNextOption), 1)) . '.tap';
        $invalidNextResult = $run(
            array_merge(array($nextBasicInput, '-m', 'NEXT', '-t', '-o', $invalidNextName), $incompatibleNextOption),
            $work
        );
        $check(
            $invalidNextResult['status'] === 2
                && !file_exists($work . DIRECTORY_SEPARATOR . $invalidNextName),
            'Spectrum NEXT rejects incompatible cassette options before writing output: '
                . implode(' ', $incompatibleNextOption)
        );
    }
    $nextWavResult = $run(
        array($nextBasicInput, '-m', 'NEXT', '-w', '-o', 'unverified-next.wav'),
        $work
    );
    $check(
        $nextWavResult['status'] === 2
            && strpos($nextWavResult['output'], 'compatibility has not been verified') !== false
            && !file_exists($work . DIRECTORY_SEPARATOR . 'unverified-next.wav'),
        'Spectrum NEXT WAV remains unavailable until cassette compatibility is verified'
    );
    $wrongMachineNextTap = $run(array($nextBasicInput, '-m', 'SPECTRUM', '-t', '-o', 'invalid-spectrum.tap'), $work);
    $check(
        $wrongMachineNextTap['status'] === 2
            && strpos($wrongMachineNextTap['output'], 'only available with -m NEXT') !== false
            && !file_exists($work . DIRECTORY_SEPARATOR . 'invalid-spectrum.tap'),
        'The NEXT-only TAP selector is rejected for other machine profiles'
    );
    $nextTotalLength = strlen($nextBas) >= 128 ? unpack('Vsize', substr($nextBas, 11, 4))['size'] : 0;
    $nextDataLength = strlen($nextBas) >= 128 ? unpack('vsize', substr($nextBas, 16, 2))['size'] : 0;
    $nextProgramLength = strlen($nextBas) >= 128 ? unpack('vsize', substr($nextBas, 20, 2))['size'] : 0;
    $nextHeaderChecksum = strlen($nextBas) >= 128
        && (array_sum(unpack('C*', substr($nextBas, 0, 127))) & 0xFF) === ord($nextBas[127]);
    $check(
        strlen($nextBas) >= 128
            && $nextTotalLength === strlen($nextBas)
            && $nextDataLength === strlen($nextBas) - 128
            && $nextProgramLength === $nextDataLength
            && $nextHeaderChecksum,
        'Spectrum NEXT .BAS has consistent +3DOS lengths and checksum'
    );
    $nextProgram = substr($nextBas, 128);
    $check(
        strpos($nextProgram, chr(245)) !== false && strpos($nextProgram, chr(236)) !== false,
        'Spectrum NEXT retains standard Spectrum PRINT and GOTO tokens'
    );

    $nextFeaturesInput = $writeFixture(
        'next-features.bas',
        "10 A=DPEEK(1000) MOD 4\n20 SPRITE 0\n"
    );
    $nextFeaturesResult = $run(
        array($nextFeaturesInput, '-m', 'NEXT', '-o', 'next-features.bas'),
        $work
    );
    $nextFeaturesPath = $work . DIRECTORY_SEPARATOR . 'next-features.bas';
    $nextFeaturesFile = is_file($nextFeaturesPath) ? file_get_contents($nextFeaturesPath) : '';
    $nextFeaturesProgram = substr($nextFeaturesFile, 128);
    $check(
        $nextFeaturesResult['status'] === 0
            && strpos($nextFeaturesProgram, chr(138)) !== false
            && strpos($nextFeaturesProgram, chr(139)) !== false
            && strpos($nextFeaturesProgram, chr(158)) !== false,
        'Spectrum NEXT uses its DPEEK, MOD, and SPRITE token values'
    );

    $nextOnErrorInput = $writeFixture(
        'next-on-error.bas',
        "10 ON ERROR GOTO 100\n20 PRINT \"OK\"\n100 PRINT \"HANDLED\"\n"
    );
    $nextOnErrorResult = $run(
        array($nextOnErrorInput, '-m', 'NEXT', '-o', 'next-on-error.bas'),
        $work
    );
    $nextOnErrorPath = $work . DIRECTORY_SEPARATOR . 'next-on-error.bas';
    $nextOnErrorFile = is_file($nextOnErrorPath) ? file_get_contents($nextOnErrorPath) : '';
    $check(
        $nextOnErrorResult['status'] === 0
            && strpos(substr($nextOnErrorFile, 128), "\x90\x8F\xEC") !== false,
        'Spectrum NEXT writes ON and ERROR as separate BASIC tokens'
    );

    $nextVariablesInput = $writeFixture(
        'next-variables.bas',
        "#!basic-vars:A=1¦C$=\"OK\"\n10 PRINT A;C$\n"
    );
    $nextVariablesResult = $run(
        array($nextVariablesInput, '-m', 'NEXT', '-o', 'next-variables.bas'),
        $work
    );
    $nextVariablesPath = $work . DIRECTORY_SEPARATOR . 'next-variables.bas';
    $nextVariablesFile = is_file($nextVariablesPath) ? file_get_contents($nextVariablesPath) : '';
    $nextVariablesDataLength = strlen($nextVariablesFile) >= 128
        ? unpack('vsize', substr($nextVariablesFile, 16, 2))['size']
        : 0;
    $nextVariablesProgramLength = strlen($nextVariablesFile) >= 128
        ? unpack('vsize', substr($nextVariablesFile, 20, 2))['size']
        : 0;
    $nextExpectedVars = "\x61\x00\x00\x01\x00\x00\x43\x02\x00OK";
    $check(
        $nextVariablesResult['status'] === 0
            && strpos($nextVariablesResult['output'], 'unfinished') === false
            && $nextVariablesDataLength > $nextVariablesProgramLength
            && substr($nextVariablesFile, -strlen($nextExpectedVars)) === $nextExpectedVars,
        'Spectrum NEXT preloaded variables use the Spectrum variable layout and NEXT characters'
    );

    @unlink($work . DIRECTORY_SEPARATOR . 'out.bas');
    $nextDefaultResult = $run(array($nextBasicInput, '-m', 'NEXT'), $work);
    $check(
        $nextDefaultResult['status'] === 0
            && is_file($work . DIRECTORY_SEPARATOR . 'out.bas'),
        'Spectrum NEXT defaults to out.bas'
    );
    $nextExtensionlessResult = $run(
        array($nextBasicInput, '-m', 'NEXT', '-o', 'next-extensionless'),
        $work
    );
    $check(
        $nextExtensionlessResult['status'] === 0
            && is_file($work . DIRECTORY_SEPARATOR . 'next-extensionless.BAS'),
        'Spectrum NEXT adds .BAS to extensionless output names'
    );

    $samInput = $writeFixture('sam-sample.bas', "10 PRINT \"HI\"\n20 GOTO 10\n");
    $samResult = $run(
        array($samInput, '-m', 'SAM', '-n', 'SAMTEST', '-o', 'sam-output.tap'),
        $work
    );
    $samTapPath = $work . DIRECTORY_SEPARATOR . 'sam-output.tap';
    $samDiskPath = $work . DIRECTORY_SEPARATOR . 'sam-output.dsk';
    $samTap = is_file($samTapPath) ? file_get_contents($samTapPath) : '';
    $samDisk = is_file($samDiskPath) ? file_get_contents($samDiskPath) : '';
    $samHeader = strlen($samTap) >= 84 ? substr($samTap, 3, 80) : '';
    $samProgramLength = strlen($samHeader) === 80
        ? ord($samHeader[16]) | (ord($samHeader[17]) << 8) | (ord($samHeader[18]) << 16)
        : 0;
    $samProgram = strlen($samTap) >= 86 + $samProgramLength
        ? substr($samTap, 87, $samProgramLength)
        : '';
    $check(
        $samResult['status'] === 0
            && is_file($samTapPath)
            && is_file($samDiskPath)
            && strpos($samResult['output'], 'Warning:') === false,
        'SAM Coupé creates both native tape and disk outputs without extension warnings'
    );
    $check(
        substr($samTap, 0, 2) === pack('v', 82)
            && ord($samTap[2]) === 0
            && ord($samTap[3]) === 16
            && substr($samHeader, 1, 10) === 'SAMTEST   '
            && strlen($samProgram) === $samProgramLength
            && substr($samProgram, -1) === "\xFF",
        'SAM TAP uses its 80-byte BASIC header and terminated program block'
    );
    $samHeaderChecksum = 0;
    for($i = 2; $i < 84; $i++)
        $samHeaderChecksum ^= ord($samTap[$i]);
    $samDataBlockLength = strlen($samTap) >= 86
        ? unpack('vlength', substr($samTap, 84, 2))['length']
        : 0;
    $samDataChecksum = 0;
    for($i = 86; $i < 86 + $samDataBlockLength; $i++)
        $samDataChecksum ^= ord($samTap[$i]);
    $check(
        $samHeaderChecksum === 0
            && $samDataBlockLength === $samProgramLength + 2
            && $samDataChecksum === 0
            && substr($samProgram, 4, 1) === chr(0xBB)
            && strpos($samProgram, chr(0xB4)) !== false,
        'SAM tape blocks have valid XOR checksums and SAM PRINT/GOTO tokens'
    );
    $samDirectoryEntry = strlen($samDisk) >= 256 ? substr($samDisk, 0, 256) : '';
    $samDiskProgramOffset = 40960 + 9; // MGT side 0, track 4, sector 1, after the SAMDOS header
    $samFileSectorCount = strlen($samDirectoryEntry) === 256
        ? unpack('ncount', substr($samDirectoryEntry, 11, 2))['count']
        : 0;
    $check(
        strlen($samDisk) === 819200
            && ord($samDirectoryEntry[0]) === 16
            && substr($samDirectoryEntry, 1, 10) === 'SAMTEST   '
            && $samFileSectorCount === 1
            && ord($samDirectoryEntry[13]) === 4
            && ord($samDirectoryEntry[14]) === 1
            && (ord($samDirectoryEntry[15]) & 1) === 1
            && ord($samDisk[40960]) === 16
            && substr($samDisk, $samDiskProgramOffset, $samProgramLength) === $samProgram,
        'SAMDOS disk has a valid MGT directory entry and matching BASIC program'
    );
    $check(
        substr($samDisk, 40960 + 510, 2) === "\0\0",
        'SAMDOS file sector chain ends with a zero track and sector'
    );

    $samLongInput = $writeFixture(
        'sam-multi-sector.bas',
        "10 REM ".str_repeat('X', 1300)."\n"
    );
    $samLongResult = $run(
        array($samLongInput, '-m', 'SAM', '-n', 'SAMTEST', '-o', 'sam-multi.tap'),
        $work
    );
    $samLongTap = file_get_contents($work . DIRECTORY_SEPARATOR . 'sam-multi.tap');
    $samLongDisk = file_get_contents($work . DIRECTORY_SEPARATOR . 'sam-multi.dsk');
    $samLongHeader = substr($samLongTap, 3, 80);
    $samLongProgramLength = ord($samLongHeader[16])
        | (ord($samLongHeader[17]) << 8)
        | (ord($samLongHeader[18]) << 16);
    $samLongProgram = substr($samLongTap, 87, $samLongProgramLength);
    $samLongDirectoryEntry = substr($samLongDisk, 0, 256);
    $samExpectedSectors = (int)ceil((9 + $samLongProgramLength) / 510);
    $samTrackByte = ord($samLongDirectoryEntry[13]);
    $samSector = ord($samLongDirectoryEntry[14]);
    $samSeenSectors = array();
    $samRecoveredFile = '';
    $samChainTerminated = false;
    for($i = 0; $i < $samExpectedSectors && $i < 1560; $i++)
    {
        $samSide = ($samTrackByte & 0x80) ? 1 : 0;
        $samTrack = $samTrackByte & 0x7F;
        $samSectorKey = $samSide.':'.$samTrack.':'.$samSector;
        if(isset($samSeenSectors[$samSectorKey]) || $samSector < 1 || $samSector > 10)
            break;
        $samSeenSectors[$samSectorKey] = true;
        $samSectorOffset = (($samTrack * 2 + $samSide) * 10 + ($samSector - 1)) * 512;
        $samRecoveredFile .= substr($samLongDisk, $samSectorOffset, 510);
        $nextTrackByte = ord($samLongDisk[$samSectorOffset + 510]);
        $nextSector = ord($samLongDisk[$samSectorOffset + 511]);
        if($nextTrackByte === 0 && $nextSector === 0)
        {
            $samChainTerminated = true;
            break;
        }
        $samTrackByte = $nextTrackByte;
        $samSector = $nextSector;
    }
    $check(
        $samLongResult['status'] === 0
            && $samExpectedSectors > 1
            && $samExpectedSectors === unpack('ncount', substr($samLongDirectoryEntry, 11, 2))['count']
            && count($samSeenSectors) === $samExpectedSectors
            && $samChainTerminated
            && substr($samRecoveredFile, 9, $samLongProgramLength) === $samLongProgram,
        'SAMDOS multi-sector links reconstruct the complete tape program'
    );

    $samMaximumProgramSize = 512 * 1024;
    $samMaximumLineCount = 1024;
    $samMaximumFillBytes = $samMaximumProgramSize - 1 - ($samMaximumLineCount * 7);
    $samMaximumBaseFill = intdiv($samMaximumFillBytes, $samMaximumLineCount);
    $samMaximumExtraFill = $samMaximumFillBytes % $samMaximumLineCount;
    $samMaximumLines = array();
    for($lineIndex = 0; $lineIndex < $samMaximumLineCount; $lineIndex++)
    {
        $fillLength = $samMaximumBaseFill + ($lineIndex < $samMaximumExtraFill ? 1 : 0);
        $samMaximumLines[] = (10 + $lineIndex)." REM ".str_repeat('X', $fillLength);
    }
    $samMaximumInput = $writeFixture(
        'sam-maximum-disk.bas',
        implode("\n", $samMaximumLines)."\n"
    );
    $samMaximumResult = $run(
        array($samMaximumInput, '-m', 'SAM', '-n', 'SAMTEST', '-o', 'sam-maximum-disk.tap'),
        $work
    );
    $samMaximumTapPath = $work . DIRECTORY_SEPARATOR . 'sam-maximum-disk.tap';
    $samMaximumDiskPath = $work . DIRECTORY_SEPARATOR . 'sam-maximum-disk.dsk';
    $samMaximumTap = is_file($samMaximumTapPath) ? file_get_contents($samMaximumTapPath) : '';
    $samMaximumDisk = is_file($samMaximumDiskPath) ? file_get_contents($samMaximumDiskPath) : '';
    $samMaximumHeader = strlen($samMaximumTap) >= 84 ? substr($samMaximumTap, 3, 80) : '';
    $samMaximumProgramLength = strlen($samMaximumHeader) === 80
        ? ord($samMaximumHeader[16])
            | (ord($samMaximumHeader[17]) << 8)
            | (ord($samMaximumHeader[18]) << 16)
        : 0;
    $samMaximumProgram = strlen($samMaximumTap) >= 87 + $samMaximumProgramLength
        ? substr($samMaximumTap, 87, $samMaximumProgramLength)
        : '';
    $samMaximumDirectoryEntry = strlen($samMaximumDisk) >= 256
        ? substr($samMaximumDisk, 0, 256)
        : '';
    $samMaximumExpectedSectors = (int)ceil((9 + $samMaximumProgramSize) / 510);
    $samMaximumDirectorySectors = strlen($samMaximumDirectoryEntry) === 256
        ? unpack('ncount', substr($samMaximumDirectoryEntry, 11, 2))['count']
        : 0;
    $samMaximumTrackByte = strlen($samMaximumDirectoryEntry) === 256
        ? ord($samMaximumDirectoryEntry[13])
        : 0;
    $samMaximumSector = strlen($samMaximumDirectoryEntry) === 256
        ? ord($samMaximumDirectoryEntry[14])
        : 0;
    $samMaximumSeen = array();
    $samMaximumRecoveredFile = '';
    $samMaximumChainValid = true;
    $samMaximumChainTerminated = false;
    $samMaximumReachedSideOne = false;
    $samMaximumPreviousSide = 0;
    for($sectorIndex = 0;
        $sectorIndex < $samMaximumExpectedSectors && $sectorIndex < 1560;
        $sectorIndex++)
    {
        $side = ($samMaximumTrackByte & 0x80) ? 1 : 0;
        $track = $samMaximumTrackByte & 0x7F;
        $sectorKey = $side.':'.$track.':'.$samMaximumSector;
        if($track > 79 || $samMaximumSector < 1 || $samMaximumSector > 10
            || isset($samMaximumSeen[$sectorKey]))
        {
            $samMaximumChainValid = false;
            break;
        }
        $samMaximumSeen[$sectorKey] = true;
        $samMaximumReachedSideOne = $samMaximumReachedSideOne || $side === 1;
        if($side === 1 && $samMaximumPreviousSide === 0)
            $samMaximumReachedSideOne = true;
        $samMaximumPreviousSide = $side;
        $sectorOffset = (($track * 2 + $side) * 10 + ($samMaximumSector - 1)) * 512;
        $samMaximumRecoveredFile .= substr($samMaximumDisk, $sectorOffset, 510);
        $nextTrackByte = ord($samMaximumDisk[$sectorOffset + 510]);
        $nextSector = ord($samMaximumDisk[$sectorOffset + 511]);
        if($nextTrackByte === 0 && $nextSector === 0)
        {
            $samMaximumChainTerminated = true;
            if($sectorIndex + 1 !== $samMaximumExpectedSectors)
                $samMaximumChainValid = false;
            break;
        }
        if($nextSector < 1 || $nextSector > 10 || ($nextTrackByte & 0x7F) > 79)
        {
            $samMaximumChainValid = false;
            break;
        }
        $samMaximumTrackByte = $nextTrackByte;
        $samMaximumSector = $nextSector;
    }
    $samMaximumAllocationMapValid = strlen($samMaximumDirectoryEntry) === 256;
    if($samMaximumAllocationMapValid)
    {
        for($sectorIndex = 0; $sectorIndex < 1560; $sectorIndex++)
        {
            $mapByte = ord($samMaximumDirectoryEntry[15 + intdiv($sectorIndex, 8)]);
            $isAllocated = (($mapByte >> ($sectorIndex % 8)) & 1) === 1;
            if($isAllocated !== ($sectorIndex < $samMaximumExpectedSectors))
                $samMaximumAllocationMapValid = false;
        }
    }
    $samMaximumFileData = chr(16)
        .pack('v', $samMaximumProgramLength % 16384)
        .pack('v', 0x8000)
        ."\0\0"
        .chr(intdiv($samMaximumProgramLength, 16384))
        .chr(0)
        .$samMaximumProgram;
    $check(
        $samMaximumResult['status'] === 0
            && $samMaximumProgramLength === $samMaximumProgramSize
            && strlen($samMaximumProgram) === $samMaximumProgramSize
            && $samMaximumDirectorySectors === $samMaximumExpectedSectors
            && count($samMaximumSeen) === $samMaximumExpectedSectors
            && $samMaximumChainValid
            && $samMaximumChainTerminated
            && $samMaximumReachedSideOne
            && substr($samMaximumRecoveredFile, 0, strlen($samMaximumFileData)) === $samMaximumFileData
            && $samMaximumAllocationMapValid,
        'SAMDOS reconstructs an exact 512 KiB program across both sides with a matching directory allocation map'
    );
    $samOverLimitLines = $samMaximumLines;
    $samOverLimitLines[0] .= 'X';
    $samOverLimitInput = $writeFixture(
        'sam-over-limit-disk.bas',
        implode("\n", $samOverLimitLines)."\n"
    );
    $samOverLimitResult = $run(
        array($samOverLimitInput, '-m', 'SAM', '-n', 'SAMTEST', '-o', 'sam-over-limit-disk.tap'),
        $work
    );
    $check(
        $samOverLimitResult['status'] === 2
            && strpos($samOverLimitResult['output'], 'exceeds the 512 KB supported file size') !== false
            && !file_exists($work . DIRECTORY_SEPARATOR . 'sam-over-limit-disk.tap')
            && !file_exists($work . DIRECTORY_SEPARATOR . 'sam-over-limit-disk.dsk'),
        'SAMDOS rejects the first byte over the supported program size without leaving outputs'
    );

    $samShortIfInput = $writeFixture(
        'sam-short-if.bas',
        "10 IF A=1 THEN PRINT \"YES\": ELSE PRINT \"NO\"\n"
    );
    $samShortIf = $run(
        array($samShortIfInput, '-m', 'SAM', '-n', 'SAMTEST', '-o', 'sam-short-if.tap'),
        $work
    );
    $samShortIfTap = file_get_contents($work . DIRECTORY_SEPARATOR . 'sam-short-if.tap');
    $samShortIfProgramLength = ord($samShortIfTap[19])
        | (ord($samShortIfTap[20]) << 8)
        | (ord($samShortIfTap[21]) << 16);
    $samShortIfProgram = substr($samShortIfTap, 87, $samShortIfProgramLength);
    $check(
        $samShortIf['status'] === 0
            && strpos($samShortIfProgram, "\xD8") !== false
            && strpos($samShortIfProgram, "\x8D") !== false
            && strpos($samShortIfProgram, "\xDA") !== false,
        'SAM BASIC short IF uses its short IF, THEN, and short ELSE tokens'
    );

    $samLongIfInput = $writeFixture(
        'sam-long-if.bas',
        "10 IF A=1\n20 PRINT \"YES\"\n30 ELSE\n40 PRINT \"NO\"\n50 END IF\n"
    );
    $samLongIf = $run(
        array($samLongIfInput, '-m', 'SAM', '-n', 'SAMTEST', '-o', 'sam-long-if.tap'),
        $work
    );
    $samLongIfTap = file_get_contents($work . DIRECTORY_SEPARATOR . 'sam-long-if.tap');
    $samLongIfProgramLength = ord($samLongIfTap[19])
        | (ord($samLongIfTap[20]) << 8)
        | (ord($samLongIfTap[21]) << 16);
    $samLongIfProgram = substr($samLongIfTap, 87, $samLongIfProgramLength);
    $check(
        $samLongIf['status'] === 0
            && strpos($samLongIfProgram, "\xD7") !== false
            && strpos($samLongIfProgram, "\xD9") !== false
            && strpos($samLongIfProgram, "\xDB") !== false,
        'SAM BASIC multi-line IF uses the long IF, ELSE, and END IF tokens'
    );

    $samFeatureInput = $writeFixture(
        'sam-features.bas',
        "10 ON ERROR GOTO 100\n20 A=DPEEK(1000) MOD 4\n30 B=BIN 1010\n40 C=&FF\n100 STOP\n"
    );
    $samFeature = $run(
        array($samFeatureInput, '-m', 'SAM', '-n', 'SAMTEST', '-o', 'sam-features.tap'),
        $work
    );
    $samFeatureTap = file_get_contents($work . DIRECTORY_SEPARATOR . 'sam-features.tap');
    $samFeatureProgramLength = ord($samFeatureTap[19])
        | (ord($samFeatureTap[20]) << 8)
        | (ord($samFeatureTap[21]) << 16);
    $samFeatureProgram = substr($samFeatureTap, 87, $samFeatureProgramLength);
    $check(
        $samFeature['status'] === 0
            && strpos($samFeatureProgram, "\xDD") !== false
            && strpos($samFeatureProgram, "\xFF\x62") !== false
            && strpos($samFeatureProgram, "\xFF\x7A") !== false
            && strpos($samFeatureProgram, "\xFF\x43 1010\x0E\x00\x00\x0A\x00\x00") !== false
            && strpos($samFeatureProgram, "&FF\x0E\x00\x00\xFF\x00\x00") !== false,
        'SAM BASIC encodes ON ERROR, functions, binary and hexadecimal literals'
    );

    $samAutorun = $run(
        array($samInput, '-m', 'SAM', '-n', 'SAMTEST', '-a', '20', '-o', 'sam-autorun.tap'),
        $work
    );
    $samAutorunTap = file_get_contents($work . DIRECTORY_SEPARATOR . 'sam-autorun.tap');
    $samAutorunDisk = file_get_contents($work . DIRECTORY_SEPARATOR . 'sam-autorun.dsk');
    $check(
        $samAutorun['status'] === 0
            && ord($samAutorunTap[40]) === 0
            && substr($samAutorunTap, 41, 2) === pack('v', 20)
            && ord($samAutorunDisk[242]) === 0
            && substr($samAutorunDisk, 243, 2) === pack('v', 20),
        'SAM auto-start line is stored in both output headers'
    );

    $samDiskPrimary = $run(
        array($samInput, '-m', 'SAM', '-n', 'SAMTEST', '-o', 'sam-disk-primary.dsk'),
        $work
    );
    $check(
        $samDiskPrimary['status'] === 0
            && is_file($work . DIRECTORY_SEPARATOR . 'sam-disk-primary.dsk')
            && is_file($work . DIRECTORY_SEPARATOR . 'sam-disk-primary.tap'),
        'SAM creates the companion tape image when the requested output is .DSK'
    );

    $samAlias = $run(
        array($samInput, '-m', 'SAM Coupé', '-n', 'SAMTEST', '-o', 'sam-alias.tap'),
        $work
    );
    $check(
        $samAlias['status'] === 0
            && is_file($work . DIRECTORY_SEPARATOR . 'sam-alias.tap')
            && is_file($work . DIRECTORY_SEPARATOR . 'sam-alias.dsk'),
        'SAM Coupé display-name alias selects the SAM BASIC profile'
    );

    $samTooLongName = $run(
        array($samInput, '-m', 'SAM', '-n', 'SAM-NAME-TOO-LONG', '-o', 'sam-bad-name.tap'),
        $work
    );
    $check(
        $samTooLongName['status'] === 2
            && strpos($samTooLongName['output'], '1 to 10 printable ASCII characters') !== false
            && !file_exists($work . DIRECTORY_SEPARATOR . 'sam-bad-name.tap')
            && !file_exists($work . DIRECTORY_SEPARATOR . 'sam-bad-name.dsk'),
        'SAM rejects overlong internal filenames before creating either output'
    );

    foreach(array(
        array("10 IF A=1\n20 PRINT \"YES\"\n", "unclosed-sam-if.bas"),
        array("10 END\n", "sam-end.bas")
    ) as $invalidSam)
    {
        $invalidSamInput = $writeFixture($invalidSam[1], $invalidSam[0]);
        $invalidSamResult = $run(
            array($invalidSamInput, '-m', 'SAM', '-n', 'SAMTEST', '-o', $invalidSam[1].'.tap'),
            $work
        );
        $check(
            $invalidSamResult['status'] === 2
                && !file_exists($work . DIRECTORY_SEPARATOR . $invalidSam[1].'.tap')
                && !file_exists($work . DIRECTORY_SEPARATOR . $invalidSam[1].'.dsk'),
            'SAM rejects invalid IF blocks and non-SAM END syntax before writing files'
        );
    }

    $samUnsupported = $run(
        array($samInput, '-m', 'SAM', '-w', '-o', 'sam-no-wav.tap'),
        $work
    );
    $check(
        $samUnsupported['status'] === 2
            && strpos($samUnsupported['output'], 'SAM BASIC WAV output is not available yet') !== false
            && !file_exists($work . DIRECTORY_SEPARATOR . 'sam-no-wav.tap')
            && !file_exists($work . DIRECTORY_SEPARATOR . 'sam-no-wav.dsk'),
        'SAM clearly rejects unsupported WAV output before creating files'
    );

    $trs80Input = $writeFixture(
        'trs80-sample.bas',
        "10 PRINT \"HI\": GOTO 20\n20 DATA \"PRINT: IF\",2: REM PRINT \"QUOTE\"\n30 A=A+1\n"
    );
    $trs80Result = $run(
        array($trs80Input, '-m', 'TRS80', '-n', 'Z', '-w', '-wr', '22050', '-o', 'trs80-output.cas'),
        $work
    );
    $trs80BasPath = $work . DIRECTORY_SEPARATOR . 'trs80-output.bas';
    $trs80CasPath = $work . DIRECTORY_SEPARATOR . 'trs80-output.cas';
    $trs80WavPath = $work . DIRECTORY_SEPARATOR . 'trs80-output.wav';
    $trs80Bas = is_file($trs80BasPath) ? file_get_contents($trs80BasPath) : '';
    $trs80Cas = is_file($trs80CasPath) ? file_get_contents($trs80CasPath) : '';
    $trs80Wav = is_file($trs80WavPath) ? file_get_contents($trs80WavPath) : '';
    $check(
        $trs80Result['status'] === 0 && $trs80Bas !== '' && $trs80Cas !== '' && $trs80Wav !== ''
            && strpos($trs80Result['output'], 'Warning:') === false,
        'TRS-80 Model I creates ASCII BAS, CAS, and WAV outputs'
    );
    $check(
        $trs80Bas === "10 PRINT \"HI\": GOTO 20\r\n20 DATA \"PRINT: IF\",2: REM PRINT \"QUOTE\"\r\n30 A=A+1\r\n",
        'TRS-80 BAS preserves an editable ASCII listing with CRLF lines'
    );
    $trs80ProgramOffset = 261;
    $trs80FirstText = chr(178).' "HI": '.chr(141).' 20';
    $trs80FirstRecordLength = 4 + strlen($trs80FirstText) + 1;
    $trs80FirstPointer = strlen($trs80Cas) >= $trs80ProgramOffset + 4
        ? unpack('vaddress', substr($trs80Cas, $trs80ProgramOffset, 2))['address']
        : 0;
    $trs80SecondOffset = $trs80ProgramOffset + $trs80FirstRecordLength;
    $trs80SecondText = chr(136).' "PRINT: IF",2: '.chr(147).' PRINT '.chr(251).'QUOTE'.chr(251);
    $trs80SecondRecordLength = 4 + strlen($trs80SecondText) + 1;
    $trs80ThirdOffset = $trs80SecondOffset + $trs80SecondRecordLength;
    $trs80ThirdText = 'A'.chr(213).'A'.chr(205).'1';
    $trs80EndOffset = $trs80ThirdOffset + 4 + strlen($trs80ThirdText) + 1;
    $trs80EndAddress = 0x4309 + ($trs80EndOffset - $trs80ProgramOffset);
    $check(
        substr($trs80Cas, 0, 256) === str_repeat("\0", 256)
            && substr($trs80Cas, 256, 5) === "\xA5\xD3\xD3\xD3Z"
            && $trs80FirstPointer === 0x4309 + $trs80FirstRecordLength
            && substr($trs80Cas, $trs80ProgramOffset + 2, 2) === pack('v', 10)
            && substr($trs80Cas, $trs80ProgramOffset + 4, strlen($trs80FirstText) + 1) === $trs80FirstText."\0"
            && substr($trs80Cas, $trs80SecondOffset + 2, 2) === pack('v', 20)
            && substr($trs80Cas, $trs80SecondOffset + 4, strlen($trs80SecondText) + 1) === $trs80SecondText."\0"
            && substr($trs80Cas, $trs80ThirdOffset, 2) === pack('v', $trs80EndAddress)
            && substr($trs80Cas, $trs80ThirdOffset + 4, strlen($trs80ThirdText) + 1) === $trs80ThirdText."\0"
            && substr($trs80Cas, $trs80EndOffset, 2) === "\0\0",
        'TRS-80 CAS has the leader, sync, name, linked token lines, and EOF marker'
    );
    $trs80WavDataLength = strlen($trs80Wav) >= 44
        ? unpack('Vlength', substr($trs80Wav, 40, 4))['length']
        : 0;
    $trs80ExpectedSamples = (int)round(
        (2000000 + strlen($trs80Cas) * 8 * 2000 + 1000) * 22050 / 1000000
    );
    $trs80FirstAudioSample = 44 + 22050;
    $check(
        substr($trs80Wav, 0, 4) === 'RIFF' && substr($trs80Wav, 8, 8) === "WAVEfmt "
            && unpack('Vrate', substr($trs80Wav, 24, 4))['rate'] === 22050
            && $trs80WavDataLength === $trs80ExpectedSamples
            && ord($trs80Wav[$trs80FirstAudioSample]) === 0xFF
            && ord($trs80Wav[$trs80FirstAudioSample + 3]) === 0x00
            && ord($trs80Wav[$trs80FirstAudioSample + 6]) === 0x80,
        'TRS-80 WAV uses 500-baud pulses, correct PCM timing, and the requested rate'
    );

    $trs80Alias = $run(
        array($trs80Input, '-m', 'TRS-80 Model I', '-o', 'trs80-alias'),
        $work
    );
    $check(
        $trs80Alias['status'] === 0
            && is_file($work . DIRECTORY_SEPARATOR . 'trs80-alias.bas')
            && is_file($work . DIRECTORY_SEPARATOR . 'trs80-alias.cas')
            && is_file($work . DIRECTORY_SEPARATOR . 'trs80-alias.wav'),
        'TRS-80 Model I alias and extensionless output create all formats'
    );

    $trs80BadName = $run(
        array($trs80Input, '-m', 'TRS80', '-n', 'LONG', '-o', 'trs80-bad-name.cas'),
        $work
    );
    $check(
        $trs80BadName['status'] === 2
            && strpos($trs80BadName['output'], 'one printable ASCII character') !== false
            && !file_exists($work . DIRECTORY_SEPARATOR . 'trs80-bad-name.bas')
            && !file_exists($work . DIRECTORY_SEPARATOR . 'trs80-bad-name.cas')
            && !file_exists($work . DIRECTORY_SEPARATOR . 'trs80-bad-name.wav'),
        'TRS-80 rejects cassette names longer than one character before writing'
    );

    $trs80LargeLines = array();
    for($lineIndex = 1; $lineIndex <= 70; $lineIndex++)
        $trs80LargeLines[] = ($lineIndex * 10).' REM '.str_repeat('X', 240);
    $trs80LargeInput = $writeFixture(
        'trs80-too-large-source.bas',
        implode("\n", $trs80LargeLines)."\n"
    );
    $trs80TooLarge = $run(
        array($trs80LargeInput, '-m', 'TRS80', '-o', 'trs80-too-large.cas'),
        $work
    );
    $check(
        $trs80TooLarge['status'] === 2
            && strpos($trs80TooLarge['output'], 'exceeds the Model I Level II 16 KB memory area') !== false
            && !file_exists($work . DIRECTORY_SEPARATOR . 'trs80-too-large.bas')
            && !file_exists($work . DIRECTORY_SEPARATOR . 'trs80-too-large.cas')
            && !file_exists($work . DIRECTORY_SEPARATOR . 'trs80-too-large.wav'),
        'TRS-80 rejects programs beyond the Model I BASIC memory area'
    );

    $trs80ZeroLineInput = $writeFixture('trs80-zero-line-source.bas', "0 END\n");
    $trs80ZeroLine = $run(
        array($trs80ZeroLineInput, '-m', 'TRS80', '-o', 'trs80-zero-line.cas'),
        $work
    );
    $trs80ZeroLineCas = is_file($work . DIRECTORY_SEPARATOR . 'trs80-zero-line.cas')
        ? file_get_contents($work . DIRECTORY_SEPARATOR . 'trs80-zero-line.cas')
        : '';
    $check(
        $trs80ZeroLine['status'] === 0
            && substr($trs80ZeroLineCas, 263, 2) === pack('v', 0),
        'TRS-80 accepts valid BASIC line number zero'
    );

    $cocoDragonInput = $writeFixture(
        'coco-dragon-sample.bas',
        "10 PRINT \"HI\": GOTO 20\n20 IF A=1 THEN END\n"
    );
    $cocoDragonProfiles = array(
        'COCO1' => array("CoCo", "\x81\xA5", "\xB3", "\xA7"),
        'COCO2' => array("CoCo", "\x81\xA5", "\xB3", "\xA7"),
        'DRAGON32' => array("Dragon", "\x81\xBC", "\xCB", "\xBF"),
        'DRAGON64' => array("Dragon", "\x81\xBC", "\xCB", "\xBF")
    );
    foreach ($cocoDragonProfiles as $machine => $profile) {
        list($family, $goToTokens, $equalsToken, $thenToken) = $profile;
        $base = strtolower($machine).'-output';
        $result = $run(
            array($cocoDragonInput, '-m', $machine, '-n', 'DEMO', '-wr', '22050', '-wi', '-o', $base.'.cas'),
            $work
        );
        $basPath = $work.DIRECTORY_SEPARATOR.$base.'.bas';
        $casPath = $work.DIRECTORY_SEPARATOR.$base.'.cas';
        $wavPath = $work.DIRECTORY_SEPARATOR.$base.'.wav';
        $bas = is_file($basPath) ? file_get_contents($basPath) : '';
        $cas = is_file($casPath) ? file_get_contents($casPath) : '';
        $wav = is_file($wavPath) ? file_get_contents($wavPath) : '';
        $check(
            $result['status'] === 0 && $bas !== '' && $cas !== '' && $wav !== ''
                && strpos($result['output'], 'Warning:') === false,
            $machine.' creates editable BAS, CAS, and WAV outputs'
        );
        $check(
            $bas === "10 PRINT \"HI\": GOTO 20\r\n20 IF A=1 THEN END\r\n",
            $machine.' BAS preserves the editable ASCII listing'
        );

        $firstText = "\x87 \"HI\": ".$goToTokens." 20";
        $secondText = "\x85 A".$equalsToken."1 ".$thenToken." \x8A";
        $firstLineAddress = 0x1E00;
        $secondLineAddress = $firstLineAddress + 4 + strlen($firstText) + 1;
        $endAddress = $secondLineAddress + 4 + strlen($secondText) + 1;
        $program = pack('n', $secondLineAddress).pack('n', 10).$firstText."\0"
            .pack('n', $endAddress).pack('n', 20).$secondText."\0\0\0";
        $headerData = 'DEMO    '."\0\0\0".pack('n', 0).pack('n', 0);
        $headerBlock = "\x55\x3C\x00\x0F".$headerData
            .chr((0x00 + 15 + array_sum(array_values(unpack('C*', $headerData)))) & 0xFF)."\x55";
        $dataBlock = "\x55\x3C\x01".chr(strlen($program)).$program
            .chr((0x01 + strlen($program) + array_sum(array_values(unpack('C*', $program)))) & 0xFF)."\x55";
        $eofBlock = "\x55\x3C\xFF\x00\xFF\x55";
        $expectedCas = str_repeat("\x55", 128).$headerBlock.str_repeat("\x55", 128).$dataBlock.$eofBlock;
        $check(
            $cas === $expectedCas,
            $machine.' CAS has the padded BASIC header, linked tokenized lines, and valid block checksums'
        );

        $bitUnits = 0;
        for ($byteIndex = 0; $byteIndex < strlen($cas); $byteIndex++) {
            $byte = ord($cas[$byteIndex]);
            for ($bit = 7; $bit >= 0; $bit--)
                $bitUnits += ($byte & (1 << $bit)) !== 0 ? 1 : 2;
        }
        $expectedWavSamples = (int)round(($bitUnits / 2400 + 0.5) * 22050);
        $wavDataLength = strlen($wav) >= 44 ? unpack('Vlength', substr($wav, 40, 4))['length'] : 0;
        $check(
            substr($wav, 0, 4) === 'RIFF' && substr($wav, 8, 8) === "WAVEfmt "
                && unpack('Vrate', substr($wav, 24, 4))['rate'] === 22050
                && $wavDataLength === $expectedWavSamples
                && ord($wav[44]) > 0 && ord($wav[44]) < 0x80,
            $machine.' WAV uses 1200/2400 Hz FSK, half-second inter-block silence, and signal inversion'
        );
    }

    foreach (array('Tandy Color Computer 1', 'Tandy Color Computer 2', 'Dragon 32', 'Dragon 64') as $alias) {
        $aliasBase = 'coco-dragon-alias-'.str_replace(' ', '-', strtolower($alias));
        $aliasResult = $run(
            array($cocoDragonInput, '-m', $alias, '-o', $aliasBase.'.cas'),
            $work
        );
        $check(
            $aliasResult['status'] === 0
                && is_file($work.DIRECTORY_SEPARATOR.$aliasBase.'.bas')
                && is_file($work.DIRECTORY_SEPARATOR.$aliasBase.'.cas')
                && is_file($work.DIRECTORY_SEPARATOR.$aliasBase.'.wav'),
            $alias.' machine name selects its BASIC profile'
        );
    }

    $cocoDragonBadLineInput = $writeFixture('coco-dragon-bad-line-input.bas', "32768 END\n");
    $cocoDragonBadLine = $run(
        array($cocoDragonBadLineInput, '-m', 'DRAGON32', '-o', 'coco-dragon-bad-line.cas'),
        $work
    );
    $check(
        $cocoDragonBadLine['status'] === 2
            && strpos($cocoDragonBadLine['output'], '0 through 32767') !== false
            && !file_exists($work.DIRECTORY_SEPARATOR.'coco-dragon-bad-line.bas')
            && !file_exists($work.DIRECTORY_SEPARATOR.'coco-dragon-bad-line.cas')
            && !file_exists($work.DIRECTORY_SEPARATOR.'coco-dragon-bad-line.wav'),
        'CoCo and Dragon reject unsafe line numbers before writing outputs'
    );

    $timexOnErrInput = $writeFixture(
        'timex-on-err.bas',
        "10 ON ERR GOTO 100\n20 PRINT \"OK\"\n100 PRINT \"HANDLED\"\n"
    );
    $timexOnErr = $run(
        array($timexOnErrInput, '-m', 'TIMEX', '-r', '-o', 'timex-on-err.tap'),
        $work
    );
    $check($timexOnErr['status'] === 0, 'Timex ON ERR conversion succeeds');
    $timexOnErrBytes = file_get_contents($work . DIRECTORY_SEPARATOR . 'timex-on-err.tap');
    $check(
        strpos($timexOnErrBytes, "\x7B\xEC") !== false
            && strpos($timexOnErrBytes, 'ONERR') === false,
        'Timex ON ERR is written as its keyword token before GOTO'
    );

    $result = $run(array($input, '-m', 'Spectrum 16K', '-o', 'spectrum-16k.tap'), $work);
    $check($result['status'] === 0, 'Spectrum 16K accepts programs within its RAM limit');
    $checkFileHash('spectrum-16k.tap', 'f720f19b0606faa72bad693b5862f228458d89f7637c2b2da06bfb86616eae0d');

    $spectrum16kLongLines = array();
    for ($lineIndex = 1; $lineIndex <= 45; $lineIndex++) {
        $spectrum16kLongLines[] = ($lineIndex * 10) . ' REM ' . str_repeat('A', 210);
    }
    $spectrum16kLongInput = $writeFixture(
        'spectrum-16k-too-large.bas',
        implode("\n", $spectrum16kLongLines) . "\n"
    );
    $spectrum16kTooLarge = $run(
        array($spectrum16kLongInput, '-m', 'SPECTRUM16K', '-o', 'spectrum-16k-too-large.tap'),
        $work
    );
    $check(
        $spectrum16kTooLarge['status'] === 2
            && strpos($spectrum16kTooLarge['output'], 'approximate 9,013-byte BASIC area') !== false
            && !file_exists($work . DIRECTORY_SEPARATOR . 'spectrum-16k-too-large.tap'),
        'Spectrum 16K rejects stored programs beyond its approximate BASIC area'
    );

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
    $check(hash('sha256', $wav) === '153f624acf36d93ead93e71bb130dcb3d420fbe34b11a600ca809826900eebf5',
        'Spectrum WAV remains byte-identical to its pre-CPC-audio baseline');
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

    $c64ControlFlowInput = $writeFixture(
        'c64-control-flow.bas',
        "10 A=1\n20 IF A=1 THEN 50\n30 GOTO 60\n40 FOR I=1 TO 3\n50 NEXT I\n60 END\n"
    );
    $result = $run(array($c64ControlFlowInput, '-m', 'C64', '-o', 'c64-control-flow.prg'), $work);
    $check($result['status'] === 0, 'C64 control-flow fixture converts to a PRG');
    $controlFlowPrgPath = $work . DIRECTORY_SEPARATOR . 'c64-control-flow.prg';
    $controlFlowPrg = is_file($controlFlowPrgPath) ? file_get_contents($controlFlowPrgPath) : '';
    $check($controlFlowPrg !== '', 'C64 control-flow fixture was created');
    if ($controlFlowPrg !== '') {
        $check(strpos($controlFlowPrg, "\x89") !== false, 'C64 control-flow fixture includes the GOTO token');
        $check(strpos($controlFlowPrg, "\x8B") !== false, 'C64 control-flow fixture includes the IF token');
        $check(strpos($controlFlowPrg, "\xA7") !== false, 'C64 control-flow fixture includes the THEN token');
        $check(strpos($controlFlowPrg, "\x81") !== false, 'C64 control-flow fixture includes the FOR token');
        $check(strpos($controlFlowPrg, "\x82") !== false, 'C64 control-flow fixture includes the NEXT token');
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

    $cpcSample = $writeFixture(
        'cpc-sample.bas',
        "10 REM Hello\n20 PRINT \"Hello World!\"\n"
    );
    $cpcExpected = "\x0C\x00\x0A\x00\xC5 Hello\x00"
        . "\x15\x00\x14\x00\xBF \"Hello World!\"\x00\x00\x00";
    foreach (array(
        'CPC 464' => 'CPC464',
        'CPC 664' => 'CPC664',
        'CPC 6128' => 'CPC6128'
    ) as $label => $machine) {
        $output = strtolower(str_replace(' ', '-', $label)) . '.bas';
        $result = $run(array($cpcSample, '-m', $machine, '-o', $output), $work);
        $check($result['status'] === 0, $label . ' BASIC conversion succeeds');
        $filePath = $work . DIRECTORY_SEPARATOR . $output;
        $file = is_file($filePath) ? file_get_contents($filePath) : '';
        $check(strlen($file) === 128 + strlen($cpcExpected), $label . ' writes an AMSDOS header and tokenized BASIC program');
        if ($file !== '') {
            $header = substr($file, 0, 128);
            $payload = substr($file, 128);
            $check($payload === $cpcExpected, $label . ' emits CPC line records and keyword tokens');
            $check(
                substr($header, 1, 8) === str_pad(strtoupper(str_replace('.bas', '', $output)), 8, ' '),
                $label . ' AMSDOS header uses an uppercase, padded filename'
            );
            $check(substr($header, 9, 3) === 'BAS', $label . ' AMSDOS header marks a BASIC file');
            $check($header[18] === "\0", $label . ' AMSDOS header uses BASIC file type zero');
            $check(substr($header, 21, 2) === pack('v', 0x0170), $label . ' AMSDOS header records the standard BASIC load address');
            $headerSum = 0;
            for ($i = 0; $i < 67; $i++) {
                $headerSum = ($headerSum + ord($header[$i])) & 0xFFFF;
            }
            $check(substr($header, 67, 2) === pack('v', $headerSum), $label . ' AMSDOS header checksum is valid');
        }
    }

    // Inspect the on-disk structures independently of the exporter.
    $inspectCpcDisk = function ($disk, $expectedFile, $name) use ($check) {
        $check(strlen($disk) === 194816, 'CPC DSK has standard 40-track single-sided size');
        $check(substr($disk, 0, 34) === str_pad("MV - CPCEMU Disk-File\r\nDisk-Info\r\n", 34, "\0"), 'CPC DSK has the standard disk signature');
        $check(substr($disk, 48, 4) === pack('CCv', 40, 1, 4864), 'CPC DSK declares its geometry and track size');
        $data = '';
        $tracksValid = true;
        for ($track = 0; $track < 40; $track++) {
            $start = 256 + $track * 4864;
            $info = substr($disk, $start, 256);
            $tracksValid = $tracksValid
                && substr($info, 0, 12) === "Track-Info\r\n"
                && substr($info, 16, 8) === pack('C8', $track, 0, 0, 0, 2, 9, 0x4E, 0xE5);
            for ($sector = 0; $sector < 9; $sector++) {
                $tracksValid = $tracksValid
                    && substr($info, 24 + $sector * 8, 8) === pack('C8', $track, 0, 0xC1 + $sector, 2, 0, 0, 0, 0);
            }
            $data .= substr($disk, $start + 256, 4608);
        }
        $check($tracksValid, 'CPC DSK describes every track and DATA-format sector correctly');
        $recovered = '';
        $allocated = array();
        $extents = (int)ceil(strlen($expectedFile) / 16384);
        $entriesValid = true;
        for ($extent = 0; $extent < $extents; $extent++) {
            $entry = substr($data, $extent * 32, 32);
            $length = min(16384, strlen($expectedFile) - $extent * 16384);
            $entriesValid = $entriesValid
                && substr($entry, 0, 12) === "\0".$name.'BAS'
                && substr($entry, 12, 4) === pack('C4', $extent, 0, 0, (int)ceil($length / 128));
            $extentData = '';
            for ($slot = 0; $slot < 16; $slot++) {
                $block = ord($entry[16 + $slot]);
                if ($slot < (int)ceil($length / 1024)) {
                    $entriesValid = $entriesValid && $block >= 2 && $block < 180 && !isset($allocated[$block]);
                    $allocated[$block] = true;
                    $extentData .= substr($data, $block * 1024, 1024);
                } else {
                    $entriesValid = $entriesValid && $block === 0;
                }
            }
            $recovered .= substr($extentData, 0, $length);
        }
        $check($entriesValid, 'CPC DSK directory has valid names, extents, record counts and unique allocation blocks');
        $check(substr($data, $extents * 32, 2048 - $extents * 32) === str_repeat("\xE5", 2048 - $extents * 32), 'CPC DSK leaves unused directory entries marked deleted');
        $check($recovered === $expectedFile, 'CPC DSK file exactly matches ordinary AMSDOS output including its header');
        $check(substr($recovered, 1, 11) === $name.'BAS', 'CPC DSK directory filename matches its AMSDOS header');
    };
    foreach (array('CPC464', 'CPC664', 'CPC6128') as $machine) {
        $stem = 'disk-'.$machine;
        $result = $run(array($cpcSample, '-m', $machine, '-o', $stem.'.bas'), $work);
        $ordinary = file_get_contents($work.DIRECTORY_SEPARATOR.$stem.'.bas');
        $result = $run(array($cpcSample, '-m', $machine, '-dsk', '-o', $stem.'.dsk'), $work);
        $check($result['status'] === 0, $machine.' supports opt-in DSK output');
        $disk = file_get_contents($work.DIRECTORY_SEPARATOR.$stem.'.dsk');
        $inspectCpcDisk($disk, $ordinary, 'DISK-CPC');
        $check(file_get_contents($work.DIRECTORY_SEPARATOR.$stem.'.bas') === $ordinary, 'CPC DSK conversion does not modify existing BAS files');
    }
    foreach (array(1024, 1025, 16384, 16385, 32768, 32769, 49152, 49280) as $fileLength) {
        $source = '';
        $remaining = $fileLength - 128 - 2; // AMSDOS header and program end marker.
        $line = 1;
        while ($remaining > 0) {
            $record = min(247, $remaining);
            if ($remaining > $record && $remaining - $record < 7) {
                $record -= 7 - ($remaining - $record);
            }
            $source .= $line++.' REM '.str_repeat('X', $record - 7)."\n";
            $remaining -= $record;
        }
        $boundaryInput = $writeFixture('cpc-boundary.bas', $source);
        $result = $run(array($boundaryInput, '-m', 'CPC6128', '-o', 'boundary.bas'), $work);
        $ordinary = file_get_contents($work.DIRECTORY_SEPARATOR.'boundary.bas');
        $check($result['status'] === 0 && strlen($ordinary) === $fileLength, 'CPC boundary fixture has the requested AMSDOS length '.$fileLength);
        $result = $run(array($boundaryInput, '-m', 'CPC6128', '-dsk', '-o', 'boundary.bas'), $work);
        $check($result['status'] === 0, 'CPC DSK supports allocation/extent boundary '.$fileLength);
        $inspectCpcDisk(file_get_contents($work.DIRECTORY_SEPARATOR.'boundary.dsk'), $ordinary, 'BOUNDARY');
    }
    foreach (array(array('-m', 'C64'), array('-m', 'SPECTRUM'), array('-m', 'BBCMICRO'),
        array('-m', 'CPC6128', '-r'), array('-m', 'CPC6128', '-d'),
        array('-m', 'CPC6128', '-z'), array('-m', 'CPC6128', '-w'),
        array('-m', 'CPC6128', '-3'), array('-m', 'CPC6128', '-dn', 'NAME')) as $options) {
        $result = $run(array_merge(array($cpcSample, '-dsk', '-o', 'invalid-dsk.dsk'), $options), $work);
        $check($result['status'] === 2 && !file_exists($work.DIRECTORY_SEPARATOR.'invalid-dsk.dsk'), 'Invalid DSK combination fails without creating a disk: '.implode(' ', $options));
    }
    $result = $run(array($cpcSample, '-m', 'CPC6128', '-dsk'), $work);
    $check($result['status'] === 0 && is_file($work.DIRECTORY_SEPARATOR.'out.dsk'), 'CPC DSK uses the default output basename');
    $result = $run(array($cpcSample, '-m', 'CPC6128', '-dsk', '-o', 'my long name!'), $work);
    $check($result['status'] === 0, 'CPC DSK accepts an output basename without an extension');
    $namedDisk = file_get_contents($work.DIRECTORY_SEPARATOR.'my long name!.dsk');
    $check(substr($namedDisk, 513, 11) === 'MY_LONG_BAS', 'CPC DSK normalizes and truncates its internal BAS name to eight characters');

    require __DIR__.'/cpc-cassette.php';
    require __DIR__.'/cpc-wav.php';

    $cpcNumericInput = $writeFixture('cpc-numbers.bas', "10 PRINT 1,255,256,1.5\n20 GOTO 10\n");
    $result = $run(array($cpcNumericInput, '-m', 'CPC464', '-r', '-o', 'cpc-raw.bas'), $work);
    $check($result['status'] === 0, 'CPC raw tokenized output succeeds');
    $cpcRaw = is_file($work . DIRECTORY_SEPARATOR . 'cpc-raw.bas')
        ? file_get_contents($work . DIRECTORY_SEPARATOR . 'cpc-raw.bas')
        : '';
    $cpcNumbersExpected = "\x16\x00\x0A\x00\xBF \x0F,\x19\xFF,\x1A\x00\x01,\x1F\x00\x00\x00\x40\x81\x00"
        . "\x0A\x00\x14\x00\xA0 \x1E\x0A\x00\x00\x00\x00";
    $check($cpcRaw === $cpcNumbersExpected, 'CPC raw output exactly matches native numeric and line-reference encodings');
    $check(strpos($cpcRaw, "\xBF \x0F,\x19\xFF,\x1A\x00\x01,\x1F") !== false, 'CPC numeric constants use native compact encodings');
    $check(strpos($cpcRaw, "\xA0 \x1E\x0A\x00") !== false, 'CPC GOTO references use native line-number tokens');

    $cpcBoundaryInput = $writeFixture('cpc-numeric-boundaries.bas', "10 PRINT 9,10,11,32767,32768,65535,-32768\n");
    foreach (array('CPC464', 'CPC6128') as $machine) {
        $result = $run(array($cpcBoundaryInput, '-m', $machine, '-r', '-o', 'cpc-boundaries.bas'), $work);
        $boundaryRaw = is_file($work.DIRECTORY_SEPARATOR.'cpc-boundaries.bas')
            ? file_get_contents($work.DIRECTORY_SEPARATOR.'cpc-boundaries.bas') : '';
        $boundaryBody = "\xBF \x17,\x19\x0A,\x19\x0B,\x1A\xFF\x7F,"
            . "\x1F\x00\x00\x00\x00\x90,\x1F\x00\x00\xFF\x7F\x90,"
            . "\xF5\x1F\x00\x00\x00\x00\x90";
        $check($result['status'] === 0
            && $boundaryRaw === pack('vv', strlen($boundaryBody) + 5, 10).$boundaryBody."\0\0\0",
            $machine.' encodes 10 as a byte and positive signed-word overflow as native real constants');
    }

    $cpcVariables = $writeFixture('cpc-variables.bas',
        "10 LET total=10:count%=1:ratio!=1.5:label$=\"GOTO\"\n20 PRINT total,count%,ratio!,label$\n");
    foreach (array('CPC464', 'CPC6128') as $machine) {
        $result = $run(array($cpcVariables, '-m', $machine, '-r', '-o', 'cpc-variables-output.bas'), $work);
        $variablesRaw = is_file($work.DIRECTORY_SEPARATOR.'cpc-variables-output.bas')
            ? file_get_contents($work.DIRECTORY_SEPARATOR.'cpc-variables-output.bas') : '';
        $check($result['status'] === 0
            && substr_count($variablesRaw, "\x0D\0\0tota\xEC") === 2
            && substr_count($variablesRaw, "\x02\0\0coun\xF4") === 2
            && substr_count($variablesRaw, "\x04\0\0rati\xEF") === 2
            && substr_count($variablesRaw, "\x03\0\0labe\xEC") === 2
            && strpos($variablesRaw, '"GOTO"') !== false,
            $machine.' encodes untyped, integer, real and string variable definitions and references');
    }

    $cpcDecInput = $writeFixture('cpc-basic10-dec.bas', "10 PRINT DEC$((1))\n");
    $result = $run(array($cpcDecInput, '-m', 'CPC464', '-r', '-o', 'cpc-basic10-dec-output.bas'), $work);
    $cpcDec = is_file($work . DIRECTORY_SEPARATOR . 'cpc-basic10-dec-output.bas')
        ? file_get_contents($work . DIRECTORY_SEPARATOR . 'cpc-basic10-dec-output.bas')
        : '';
    $check($result['status'] === 0 && strpos($cpcDec, "\xFF\x72") !== false, 'CPC 464 retains its BASIC 1.0 DEC$ token');

    $cpc11Input = $writeFixture('cpc-basic11.bas', "10 FILL 1:PRINT COPYCHR$(#)\n");
    $result = $run(array($cpc11Input, '-m', 'CPC664', '-o', 'cpc-basic11-output.bas'), $work);
    $check($result['status'] === 0, 'CPC 664 accepts BASIC 1.1 keywords');
    $cpc11 = is_file($work . DIRECTORY_SEPARATOR . 'cpc-basic11-output.bas')
        ? file_get_contents($work . DIRECTORY_SEPARATOR . 'cpc-basic11-output.bas')
        : '';
    $check(strpos($cpc11, "\xDD \x0F") !== false, 'BASIC 1.1 FILL uses its model token');
    $check(strpos($cpc11, "\xFF\x7E") !== false, 'BASIC 1.1 COPYCHR$ uses its extended token');
    $result = $run(array($cpc11Input, '-m', 'CPC464', '-o', 'cpc-basic10-invalid.bas'), $work);
    $check($result['status'] === 2, 'CPC 464 rejects BASIC 1.1-only keywords');
    $check(strpos($result['output'], 'does not support FILL') !== false, 'BASIC version mismatch identifies the unsupported command');

    $cpcCommentsInput = $writeFixture('cpc-comments.bas', "10 ' first:PRINT 1\n20 ON ERROR GO TO 10\n");
    $result = $run(array($cpcCommentsInput, '-m', 'CPC6128', '-r', '-o', 'cpc-comments-output.bas'), $work);
    $cpcComments = is_file($work . DIRECTORY_SEPARATOR . 'cpc-comments-output.bas')
        ? file_get_contents($work . DIRECTORY_SEPARATOR . 'cpc-comments-output.bas')
        : '';
    $check($result['status'] === 0, 'CPC apostrophe comments and ON ERROR syntax convert');
    $check(strpos($cpcComments, "\xC0 first\x01\xBF") !== false, 'CPC apostrophe comments use the REM token and colon separator');
    $check(strpos($cpcComments, "\xB4\x1E\x0A\x00") !== false, 'CPC ON ERROR GO TO uses its combined token');

    $cpcAlias = $run(array($cpcSample, '-m', '464', '-o', 'cpc-alias.bas'), $work);
    $check($cpcAlias['status'] === 0, 'CPC model number is accepted as a machine alias');

    $bbcExpected = "\x0D\x00\x0A\x0A\xF1\x20\x22HI\x22"
        . "\x0D\x00\x14\x0A\xE5\x20\x8D\x54\x4A\x40\x0D\xFF";
    foreach (array(
        'BBC Micro Model A' => array('BBCMODELA', 0x00, 0xFFFF0E00),
        'BBC Micro' => array('BBCMICRO', 0x20, 0xFFFF1900),
        'BBC Master' => array('BBCMASTER', 0x30, 0xFFFF1900),
        'Electron' => array('ELECTRON', 0x10, 0xFFFF0E00)
    ) as $label => $profile) {
        list($machine, $targetHint, $address) = $profile;
        $base = strtolower(str_replace(' ', '-', $label));
        $result = $run(array($input, '-m', $machine, '-o', $base . '.bbc'), $work);
        $check($result['status'] === 0, $label . ' creates both BBC output formats');
        $nativePath = $work . DIRECTORY_SEPARATOR . $base . '.bbc';
        $native = is_file($nativePath) ? file_get_contents($nativePath) : '';
        $check($native === $bbcExpected, $label . ' emits BBC token records and packed GOTO references');
        $uef = $readUef($base . '.uef');
        $machineChunks = array_values(array_filter($uef['chunks'], function ($chunk) {
            return $chunk['id'] === 0x0005;
        }));
        $chunkIds = array_map(function ($chunk) {
            return $chunk['id'];
        }, $uef['chunks']);
        $carrierChunks = array_values(array_filter($uef['chunks'], function ($chunk) {
            return $chunk['id'] === 0x0111;
        }));
        $trailerChunks = array_values(array_filter($uef['chunks'], function ($chunk) {
            return $chunk['id'] === 0x0110;
        }));
        $dataChunks = array_values(array_filter($uef['chunks'], function ($chunk) {
            return $chunk['id'] === 0x0100;
        }));
        $check($uef['header'] === "UEF File!\0\x0A\x00", $label . ' UEF has the standard header');
        $check(
            $chunkIds === array(0x0000, 0x0005, 0x0111, 0x0100, 0x0110, 0x0116),
            $label . ' UEF orders origin, model hint, carrier, data, trailer, and pause chunks'
        );
        $check(
            count($carrierChunks) === 1 && $carrierChunks[0]['data'] === pack('v2', 4, 11996),
            $label . ' UEF has the standard carrier and dummy-byte chunk'
        );
        $check(
            count($trailerChunks) === 1 && $trailerChunks[0]['data'] === pack('v', 12000),
            $label . ' UEF has a trailing carrier tone'
        );
        $check(
            count($machineChunks) === 1 && $machineChunks[0]['data'] === chr($targetHint),
            $label . ' UEF identifies the correct target machine'
        );
        $check(count($dataChunks) === 1, $label . ' UEF contains one tape data block');
        if (count($dataChunks) === 1) {
            $block = $inspectBbcBlock($dataChunks[0]['data']);
            $check($block['valid'], $label . ' tape block header and data CRCs are valid');
            $check($block['data'] === $bbcExpected, $label . ' tape block contains the tokenized program');
            $check(
                $block['filename'] === substr(strtoupper($base), 0, 10),
                $label . ' uses the output basename as its tape filename'
            );
            $check($block['load'] === $address && $block['exec'] === $address, $label . ' tape block uses its model load/exec address');
            $check($block['flag'] === 0x80, $label . ' marks the final tape block');
        }

        foreach (array(
            array('custom', 'NAMETEST01', 'NAMETEST01'),
            array('truncated', 'BBCNAMESLONG', 'BBCNAMESLO')
        ) as $nameCase) {
            list($caseName, $requestedName, $expectedName) = $nameCase;
            $namedBase = $base . '-' . $caseName . '-name';
            $result = $run(
                array($input, '-m', $machine, '-n', $requestedName, '-o', $namedBase . '.bbc'),
                $work
            );
            $check($result['status'] === 0, $label . ' accepts the ' . $caseName . ' cassette filename');
            $namedUef = $readUef($namedBase . '.uef');
            $namedDataChunks = array_values(array_filter($namedUef['chunks'], function ($chunk) {
                return $chunk['id'] === 0x0100;
            }));
            $check(count($namedDataChunks) === 1, $label . ' named cassette has one data block');
            if (count($namedDataChunks) === 1) {
                $namedBlock = $inspectBbcBlock($namedDataChunks[0]['data']);
                $check($namedBlock['valid'], $label . ' ' . $caseName . ' cassette block CRCs are valid');
                if (!$namedBlock['valid']) {
                    continue;
                }
                $check(
                    $namedBlock['filename'] === $expectedName,
                    $label . ' stores the ' . $caseName . ' cassette name as ' . $expectedName
                );
                $check($namedBlock['data'] === $bbcExpected, $label . ' ' . $caseName . ' cassette contains the program');
                $check(
                    $namedBlock['load'] === $address && $namedBlock['exec'] === $address,
                    $label . ' ' . $caseName . ' cassette keeps its model load/exec address'
                );
            }
        }
    }

    $masterAlias = $run(array($input, '-m', 'BBC Master', '-o', 'bbc-master-alias.uef'), $work);
    $check($masterAlias['status'] === 0, 'BBC Master display name is accepted as a machine alias');
    $modelAAlias = $run(array($input, '-m', 'BBC Model A', '-o', 'bbc-model-a-alias.uef'), $work);
    $check($modelAAlias['status'] === 0, 'BBC Model A display name is accepted as a machine alias');
    $bbcAlias = $run(array($input, '-m', 'BBC', '-o', 'bbc-alias'), $work);
    $check($bbcAlias['status'] === 0, 'BBC shorthand selects the BBC Micro profile');
    $electronAlias = $run(array($input, '-m', 'Acorn Electron', '-o', 'electron-alias.bbc'), $work);
    $check($electronAlias['status'] === 0, 'Acorn Electron display name is accepted as a machine alias');

    $modelABasicInput = $writeFixture('bbc-model-a-basic-i.bas', "10 D%=OPENIN(\"FILE\")\n20 END\n");
    $modelABasic = $run(array($modelABasicInput, '-m', 'BBCMODELA', '-o', 'bbc-model-a-basic-i.bbc'), $work);
    $modelABasicPath = $work . DIRECTORY_SEPARATOR . 'bbc-model-a-basic-i.bbc';
    $modelABasicProgram = is_file($modelABasicPath) ? file_get_contents($modelABasicPath) : '';
    $modelABasicExpected = "\x0D\x00\x0A\x10D%=\xAD(\"FILE\")"
        . "\x0D\x00\x14\x05\xE0\x0D\xFF";
    $check($modelABasic['status'] === 0, 'BBC Model A accepts BASIC I OPENIN syntax');
    $check($modelABasicProgram === $modelABasicExpected, 'BBC BASIC I uses its OPENIN update token');
    $modelAOpenAbbreviationInput = $writeFixture(
        'bbc-model-a-open-abbreviation.bas',
        "10 D%=OPENI.(\"FILE\")\n"
    );
    $modelAOpenAbbreviation = $run(
        array($modelAOpenAbbreviationInput, '-m', 'BBCMODELA', '-o', 'bbc-model-a-open-abbreviation.bbc'),
        $work
    );
    $modelAOpenAbbreviationPath = $work . DIRECTORY_SEPARATOR . 'bbc-model-a-open-abbreviation.bbc';
    $modelAOpenAbbreviationProgram = is_file($modelAOpenAbbreviationPath)
        ? file_get_contents($modelAOpenAbbreviationPath)
        : '';
    $check(
        $modelAOpenAbbreviation['status'] === 0
            && $modelAOpenAbbreviationProgram === "\x0D\x00\x0A\x10D%=\xAD(\"FILE\")\x0D\xFF",
        'BBC BASIC I OPENI abbreviation resolves to OPENIN'
    );
    foreach (array(
        'openup' => "10 D%=OPENUP(\"FILE\")\n",
        'oscli' => "10 OSCLI \"CAT\"\n",
        'edit' => "10 EDIT\n"
    ) as $unsupportedName => $unsupportedSource) {
        $unsupportedInput = $writeFixture('bbc-model-a-' . $unsupportedName . '.bas', $unsupportedSource);
        $unsupportedResult = $run(
            array($unsupportedInput, '-m', 'BBCMODELA', '-o', 'bbc-model-a-' . $unsupportedName . '.bbc'),
            $work
        );
        $check(
            $unsupportedResult['status'] !== 0
                && strpos($unsupportedResult['output'], 'BBC BASIC I does not support') !== false,
            'BBC Model A rejects unsupported ' . strtoupper($unsupportedName)
        );
    }
    $editBasicTwoInput = $writeFixture('bbc-basic-ii-edit.bas', "10 EDIT\n");
    $editBasicTwo = $run(
        array($editBasicTwoInput, '-m', 'BBCMICRO', '-o', 'bbc-basic-ii-edit.bbc'),
        $work
    );
    $check(
        $editBasicTwo['status'] !== 0
            && strpos($editBasicTwo['output'], 'BBC BASIC II does not support EDIT') !== false,
        'BBC BASIC II rejects the Master-only EDIT keyword'
    );

    $atomExpected = "\x0D\x00\x0A".'PRINT "HI"'
        . "\x0D\x00\x14".'GOTO 10'."\x0D\xFF";
    $atomResult = $run(array($input, '-m', 'ACORNATOM', '-n', 'ATOM-DEMO', '-o', 'atom-sample.bin'), $work);
    $check($atomResult['status'] === 0, 'Acorn Atom BASIC creates a memory file and UEF cassette');
    $atomProgramPath = $work . DIRECTORY_SEPARATOR . 'atom-sample.bin';
    $atomProgram = is_file($atomProgramPath) ? file_get_contents($atomProgramPath) : '';
    $check($atomProgram === $atomExpected, 'Atom memory output stores text lines with big-endian line numbers');
    $atomUef = $readUef('atom-sample.uef');
    $atomChunkIds = array_map(function ($chunk) {
        return $chunk['id'];
    }, $atomUef['chunks']);
    $check($atomUef['header'] === "UEF File!\0\x0A\x00", 'Atom UEF has the standard Acorn UEF header');
    $check(
        $atomChunkIds === array(0x0000, 0x0005, 0x0117, 0x0115, 0x0113, 0x0110, 0x0104, 0x0110, 0x0104, 0x0104, 0x0116),
        'Atom UEF includes target, baud, timing, header, data, checksum, and gap chunks'
    );
    $atomTargetChunks = array_values(array_filter($atomUef['chunks'], function ($chunk) {
        return $chunk['id'] === 0x0005;
    }));
    $atomBaudChunks = array_values(array_filter($atomUef['chunks'], function ($chunk) {
        return $chunk['id'] === 0x0117;
    }));
    $atomTimingChunks = array_values(array_filter($atomUef['chunks'], function ($chunk) {
        return $chunk['id'] === 0x0113;
    }));
    $atomDataChunks = array_values(array_filter($atomUef['chunks'], function ($chunk) {
        return $chunk['id'] === 0x0104;
    }));
    $check(
        count($atomTargetChunks) === 1 && $atomTargetChunks[0]['data'] === "\x04"
            && count($atomBaudChunks) === 1 && $atomBaudChunks[0]['data'] === pack('v', 300)
            && count($atomTimingChunks) === 1 && $atomTimingChunks[0]['data'] === pack('g', 1201.0),
        'Atom UEF identifies the Atom target and its cassette timing'
    );
    $check(count($atomDataChunks) === 3, 'Atom UEF stores its header, data, and checksum as defined-format chunks');
    if(count($atomDataChunks) === 3) {
        $atomBlock = $inspectAtomBlock($atomDataChunks[0]['data'], $atomDataChunks[1]['data'], $atomDataChunks[2]['data']);
        $check($atomBlock['valid'], 'Atom cassette block checksum matches its header and program data');
        $check(
            $atomBlock['name'] === 'ATOM-DEMO' && $atomBlock['block'] === 0
                && $atomBlock['length'] === strlen($atomExpected) && $atomBlock['flags'] === 0x40
                && $atomBlock['exec'] === 0xC2B2 && $atomBlock['load'] === 0x2900
                && $atomBlock['data'] === $atomExpected,
            'Atom cassette block contains the selected name, addresses, flags, and memory program'
        );
    }

    $atomAlias = $run(array($input, '-m', 'Acorn Atom', '-o', 'atom-alias.bin'), $work);
    $check($atomAlias['status'] === 0, 'Acorn Atom display name is accepted as a machine alias');
    $atomTooLongName = $run(array($input, '-m', 'ATOM', '-n', 'ATOM-CASSETTE-NAME', '-o', 'atom-bad-name.bin'), $work);
    $check(
        $atomTooLongName['status'] === 2
            && strpos($atomTooLongName['output'], '1 to 13 printable ASCII characters') !== false
            && !file_exists($work . DIRECTORY_SEPARATOR . 'atom-bad-name.bin')
            && !file_exists($work . DIRECTORY_SEPARATOR . 'atom-bad-name.uef'),
        'Atom rejects overlong explicit cassette names before writing either output'
    );
    $atomOutOfOrder = $writeFixture('atom-out-of-order.bas', "20 PRINT \"HI\"\n10 END\n");
    $atomOutOfOrderResult = $run(array($atomOutOfOrder, '-m', 'ATOM', '-o', 'atom-out-of-order.bin'), $work);
    $check($atomOutOfOrderResult['status'] === 2, 'Atom rejects non-increasing program line numbers');
    $atomUnicode = $writeFixture('atom-unicode.bas', "10 PRINT \"café\"\n");
    $atomUnicodeResult = $run(array($atomUnicode, '-m', 'ATOM', '-o', 'atom-unicode.bin'), $work);
    $check($atomUnicodeResult['status'] === 2, 'Atom rejects source outside printable 7-bit ASCII');

    $atomLongSource = '';
    for($atomLine = 1; $atomLine <= 30; $atomLine++)
        $atomLongSource .= ($atomLine * 10).' PRINT "0123456789"'."\n";
    $atomLongInput = $writeFixture('atom-multi-block.bas', $atomLongSource);
    $atomLongResult = $run(array($atomLongInput, '-m', 'ATOM', '-o', 'atom-multi-block.bin'), $work);
    $atomLongProgram = is_file($work . DIRECTORY_SEPARATOR . 'atom-multi-block.bin')
        ? file_get_contents($work . DIRECTORY_SEPARATOR . 'atom-multi-block.bin')
        : '';
    $atomLongUef = $readUef('atom-multi-block.uef');
    $atomLongChunks = array_values(array_filter($atomLongUef['chunks'], function ($chunk) {
        return $chunk['id'] === 0x0104;
    }));
    $atomLongBlocksValid = $atomLongResult['status'] === 0 && strlen($atomLongProgram) > 256
        && count($atomLongChunks) >= 6 && count($atomLongChunks) % 3 === 0;
    $atomLongRestored = '';
    if($atomLongBlocksValid) {
        $atomBlockCount = count($atomLongChunks) / 3;
        for($atomChunk = 0, $atomBlockIndex = 0; $atomChunk < count($atomLongChunks); $atomChunk += 3, $atomBlockIndex++) {
            $block = $inspectAtomBlock(
                $atomLongChunks[$atomChunk]['data'],
                $atomLongChunks[$atomChunk + 1]['data'],
                $atomLongChunks[$atomChunk + 2]['data']
            );
            $expectedFlags = 0x40
                | ($atomBlockIndex < $atomBlockCount - 1 ? 0x80 : 0)
                | ($atomBlockIndex === 0 ? 0 : 0x20);
            $atomLongBlocksValid = $atomLongBlocksValid && $block['valid']
                && $block['block'] === $atomBlockIndex
                && $block['load'] === 0x2900 + $atomBlockIndex * 256
                && $block['flags'] === $expectedFlags;
            $atomLongRestored .= $block['data'];
        }
    }
    $check(
        $atomLongBlocksValid && $atomLongRestored === $atomLongProgram,
        'Atom UEF splits long programs into numbered 256-byte blocks with valid checksums'
    );

    foreach(array(255, 256, 257) as $atomBoundaryLength) {
        $atomBoundaryExtra = $atomBoundaryLength - (20 * 12 + 2);
        $atomBoundarySource = '';
        $atomBoundaryExpected = '';
        for($atomBoundaryLine = 1; $atomBoundaryLine <= 20; $atomBoundaryLine++) {
            $lineNumber = $atomBoundaryLine * 10;
            $text = str_repeat('X', 1 + ($atomBoundaryLine === 1 ? $atomBoundaryExtra : 0));
            $statement = 'PRINT "'.$text.'"';
            $atomBoundarySource .= $lineNumber.' '.$statement."\n";
            $atomBoundaryExpected .= "\x0D".pack('n', $lineNumber).$statement;
        }
        $atomBoundaryExpected .= "\x0D\xFF";
        $atomBoundaryInput = $writeFixture(
            'atom-boundary-'.$atomBoundaryLength.'.bas',
            $atomBoundarySource
        );
        $atomBoundaryBase = 'atom-'.$atomBoundaryLength;
        $atomBoundaryResult = $run(
            array($atomBoundaryInput, '-m', 'ATOM', '-n', 'ATOM-BOUNDARY', '-o', $atomBoundaryBase.'.bin'),
            $work
        );
        $atomBoundaryProgramPath = $work . DIRECTORY_SEPARATOR . $atomBoundaryBase.'.bin';
        $atomBoundaryProgram = is_file($atomBoundaryProgramPath)
            ? file_get_contents($atomBoundaryProgramPath)
            : '';
        $atomBoundaryUef = $readUef($atomBoundaryBase.'.uef');
        $atomBoundaryChunks = array_values(array_filter($atomBoundaryUef['chunks'], function ($chunk) {
            return $chunk['id'] === 0x0104;
        }));
        $atomBoundaryBlockLengths = $atomBoundaryLength <= 256
            ? array($atomBoundaryLength)
            : array(256, 1);
        $atomBoundaryBlockCount = count($atomBoundaryBlockLengths);
        $atomBoundaryValid = $atomBoundaryResult['status'] === 0
            && $atomBoundaryProgram === $atomBoundaryExpected
            && strlen($atomBoundaryProgram) === $atomBoundaryLength
            && count($atomBoundaryChunks) === $atomBoundaryBlockCount * 3;
        $atomBoundaryRestored = '';

        if($atomBoundaryValid) {
            foreach($atomBoundaryBlockLengths as $blockIndex => $expectedBlockLength) {
                $chunkIndex = $blockIndex * 3;
                $block = $inspectAtomBlock(
                    $atomBoundaryChunks[$chunkIndex]['data'],
                    $atomBoundaryChunks[$chunkIndex + 1]['data'],
                    $atomBoundaryChunks[$chunkIndex + 2]['data']
                );
                $expectedFlags = 0x40
                    | ($blockIndex < $atomBoundaryBlockCount - 1 ? 0x80 : 0)
                    | ($blockIndex === 0 ? 0 : 0x20);
                $expectedBlockData = substr($atomBoundaryExpected, $blockIndex * 256, $expectedBlockLength);
                $atomBoundaryValid = $atomBoundaryValid && $block['valid']
                    && $block['name'] === 'ATOM-BOUNDARY'
                    && $block['block'] === $blockIndex
                    && $block['length'] === $expectedBlockLength
                    && $block['exec'] === 0xC2B2
                    && $block['load'] === 0x2900 + $blockIndex * 256
                    && $block['flags'] === $expectedFlags
                    && $block['data'] === $expectedBlockData;
                $atomBoundaryRestored .= $block['data'];
            }
        }

        $check(
            $atomBoundaryValid && $atomBoundaryRestored === $atomBoundaryExpected,
            'Atom cassette round-trips exactly '.$atomBoundaryLength.' encoded bytes across '
                .$atomBoundaryBlockCount.' block(s), including length-minus-one and block transitions'
        );
    }

    $atomLimitSize = 0x8000 - 0x2900;
    $atomLimitFillerCount = 200;
    $atomLimitFinalBody = 'PRINT "ATOM NEAR LIMIT PASS"';
    $atomLimitEndBody = 'END';
    $atomLimitFillerBytes = $atomLimitSize - 3 * ($atomLimitFillerCount + 2) - 2
        - strlen($atomLimitFinalBody) - strlen($atomLimitEndBody);
    $atomLimitBaseBodyLength = intdiv($atomLimitFillerBytes, $atomLimitFillerCount);
    $atomLimitExtraBodyBytes = $atomLimitFillerBytes % $atomLimitFillerCount;
    $atomLimitSource = '';
    $atomLimitExpected = '';
    for($atomLimitIndex = 0; $atomLimitIndex < $atomLimitFillerCount; $atomLimitIndex++) {
        $lineNumber = ($atomLimitIndex + 1) * 10;
        $bodyLength = $atomLimitBaseBodyLength
            + ($atomLimitIndex < $atomLimitExtraBodyBytes ? 1 : 0);
        $body = 'REM '.str_repeat('X', $bodyLength - 4);
        $atomLimitSource .= $lineNumber.' '.$body."\n";
        $atomLimitExpected .= "\x0D".pack('n', $lineNumber).$body;
    }
    $atomLimitFinalLine = ($atomLimitFillerCount + 1) * 10;
    $atomLimitSource .= $atomLimitFinalLine.' '.$atomLimitFinalBody."\n";
    $atomLimitExpected .= "\x0D".pack('n', $atomLimitFinalLine).$atomLimitFinalBody;
    $atomLimitEndLine = ($atomLimitFillerCount + 2) * 10;
    $atomLimitSource .= $atomLimitEndLine.' '.$atomLimitEndBody."\n";
    $atomLimitExpected .= "\x0D".pack('n', $atomLimitEndLine).$atomLimitEndBody."\x0D\xFF";
    $atomLimitInput = $writeFixture('atom-memory-limit.bas', $atomLimitSource);
    $atomLimitResult = $run(
        array($atomLimitInput, '-m', 'ATOM', '-n', 'ATOM-LIMIT', '-o', 'atom-memory-limit.bin'),
        $work
    );
    $atomLimitPath = $work . DIRECTORY_SEPARATOR . 'atom-memory-limit.bin';
    $atomLimitProgram = is_file($atomLimitPath) ? file_get_contents($atomLimitPath) : '';
    $check(
        $atomLimitResult['status'] === 0
            && strlen($atomLimitProgram) === $atomLimitSize
            && $atomLimitProgram === $atomLimitExpected
            && is_file($work . DIRECTORY_SEPARATOR . 'atom-memory-limit.uef'),
        'Atom accepts an exact 22,272-byte image ending at $7FFF'
    );

    $firstAtomLimitNewline = strpos($atomLimitSource, "\n");
    $atomOverLimitSource = substr_replace($atomLimitSource, 'X', $firstAtomLimitNewline, 0);
    $atomOverLimitInput = $writeFixture('atom-over-memory-limit.bas', $atomOverLimitSource);
    $atomOverLimitResult = $run(
        array($atomOverLimitInput, '-m', 'ATOM', '-n', 'ATOM-LIMIT', '-o', 'atom-over-memory-limit.bin'),
        $work
    );
    $check(
        $atomOverLimitResult['status'] === 2
            && strpos($atomOverLimitResult['output'], 'too large to fit below the screen memory at $8000') !== false
            && !file_exists($work . DIRECTORY_SEPARATOR . 'atom-over-memory-limit.bin')
            && !file_exists($work . DIRECTORY_SEPARATOR . 'atom-over-memory-limit.uef'),
        'Atom rejects a 22,273-byte image without creating misleading outputs'
    );

    $apple1Input = $writeFixture('apple1-source.txt', "10 PRINT \"HI\"\n20 END\n");
    $apple1Result = $run(
        array($apple1Input, '-m', 'APPLE1', '-ap', 'WOZ', '-o', 'apple1-sample-output.bas'),
        $work
    );
    $apple1Program = "\x09\x0A\x00\x61\x28\xC8\xC9\x29\x01"
        ."\x05\x14\x00\x51\x01";
    $apple1ExpectedWorkspace = str_repeat("\0", 2048 - strlen($apple1Program)).$apple1Program;
    $apple1WorkspacePath = $work . DIRECTORY_SEPARATOR . 'apple1-sample-output.bas';
    $apple1Workspace = is_file($apple1WorkspacePath) ? file_get_contents($apple1WorkspacePath) : '';
    $apple1WavPath = $work . DIRECTORY_SEPARATOR . 'apple1-sample-output.wav';
    $apple1Wav = is_file($apple1WavPath) ? file_get_contents($apple1WavPath) : '';
    $check(
        $apple1Result['status'] === 0
            && $apple1Workspace === $apple1ExpectedWorkspace
            && strlen($apple1Workspace) === 2048,
        'Apple I creates a 2 KB workspace with Woz BASIC statement bytes'
    );

    $apple1LowMemory = str_repeat("\0", 0x00FF - 0x004A + 1);
    $apple1LowMemory = substr_replace($apple1LowMemory, pack('v2', 0x0800, 0x1000), 0, 4);
    $apple1ProgramStart = 0x1000 - strlen($apple1Program);
    $apple1LowMemory = substr_replace(
        $apple1LowMemory,
        pack('v', $apple1ProgramStart),
        0x00CA - 0x004A,
        2
    );
    $apple1ExpectedTicks = 1000000 + 2 * (10000000 + 840) + 1000000;
    foreach (array($apple1LowMemory, $apple1ExpectedWorkspace) as $apple1TapeRange) {
        for ($byteIndex = 0; $byteIndex < strlen($apple1TapeRange); $byteIndex++) {
            $byte = ord($apple1TapeRange[$byteIndex]);
            for ($bit = 7; $bit >= 0; $bit--) {
                $apple1ExpectedTicks += (($byte >> $bit) & 1) ? 1000 : 500;
            }
        }
    }
    $apple1ExpectedSamples = (int)round($apple1ExpectedTicks * 44100 / 1000000);
    $apple1WavValid = strlen($apple1Wav) >= 44
        && substr($apple1Wav, 0, 4) === 'RIFF'
        && substr($apple1Wav, 8, 4) === 'WAVE'
        && unpack('v', substr($apple1Wav, 22, 2))[1] === 1
        && unpack('V', substr($apple1Wav, 24, 4))[1] === 44100
        && unpack('v', substr($apple1Wav, 34, 2))[1] === 8
        && unpack('V', substr($apple1Wav, 40, 4))[1] === $apple1ExpectedSamples
        && strlen($apple1Wav) === 44 + $apple1ExpectedSamples + ($apple1ExpectedSamples % 2);
    $check($apple1WavValid, 'Apple I WAV stores both ACI ranges with valid PCM timing and headers');

    $apple1UnknownProfile = $run(
        array($apple1Input, '-m', 'APPLE1', '-ap', 'UNKNOWN', '-o', 'apple1-unknown-profile.bas'),
        $work
    );
    $check(
        $apple1UnknownProfile['status'] === 2
            && strpos($apple1UnknownProfile['output'], "Unknown Apple I BASIC profile 'UNKNOWN'. Supported profile: WOZ.") !== false
            && !file_exists($work . DIRECTORY_SEPARATOR . 'apple1-unknown-profile.bas')
            && !file_exists($work . DIRECTORY_SEPARATOR . 'apple1-unknown-profile.wav'),
        'Apple I rejects unknown BASIC profiles before creating outputs'
    );

    $apple1Alias = $run(
        array($apple1Input, '-m', 'Apple I', '-o', 'apple1-alias.bas'),
        $work
    );
    $check(
        $apple1Alias['status'] === 0
            && is_file($work . DIRECTORY_SEPARATOR . 'apple1-alias.bas')
            && is_file($work . DIRECTORY_SEPARATOR . 'apple1-alias.wav'),
        'Apple I display-name alias creates both output files'
    );

    $apple1RemarkInput = $writeFixture(
        'apple1-rem-source.txt',
        "10 A=1:REM X:Y\n20 END\n"
    );
    $apple1Remark = $run(
        array($apple1RemarkInput, '-m', 'APPLE1', '-o', 'apple1-rem-out.bas'),
        $work
    );
    $apple1RemarkWorkspace = is_file($work . DIRECTORY_SEPARATOR . 'apple1-rem-out.bas')
        ? file_get_contents($work . DIRECTORY_SEPARATOR . 'apple1-rem-out.bas')
        : '';
    $apple1RemarkBytes = "\x0F\x0A\x00\xC1\x71\xB1\x01\x00\x03\x5D\xA0\xD8\xBA\xD9\x01"
        ."\x05\x14\x00\x51\x01";
    $check(
        $apple1Remark['status'] === 0
            && substr($apple1RemarkWorkspace, -strlen($apple1RemarkBytes)) === $apple1RemarkBytes,
        'Apple I keeps colons inside REM text when statements share a line'
    );

    $apple1UnsupportedInput = $writeFixture('apple1-unsupported.bas', "10 DATA 1\n");
    $apple1Unsupported = $run(
        array($apple1UnsupportedInput, '-m', 'APPLE1', '-o', 'apple1-unsupported-out.bas'),
        $work
    );
    $check(
        $apple1Unsupported['status'] === 2
            && strpos($apple1Unsupported['output'], 'outside the supported documented subset') !== false
            && !file_exists($work . DIRECTORY_SEPARATOR . 'apple1-unsupported-out.bas')
            && !file_exists($work . DIRECTORY_SEPARATOR . 'apple1-unsupported-out.wav'),
        'Apple I rejects syntax outside the documented subset before creating outputs'
    );

    $apple1FibonacciListing = "05 REM Fibonacci numbers\n"
        ."10 LET M = 5000\n"
        ."20 LET X = 1 : LET Y = 1\n"
        ."30 IF (X>M) THEN GOTO 100\n"
        ."40 PRINT X\n"
        ."50 X = X + Y\n"
        ."60 IF (Y>M) THEN GOTO 100\n"
        ."70 PRINT Y\n"
        ."80 Y = X + Y\n"
        ."90 GOTO 30\n"
        ."100 END\n";
    $apple1FibonacciInput = $writeFixture('apple1-fibonacci.txt', $apple1FibonacciListing);
    $apple1Fibonacci = $run(
        array($apple1FibonacciInput, '-m', 'APPLE1', '-o', 'apple1-fibonacci-out.bas'),
        $work
    );
    $check(
        $apple1Fibonacci['status'] === 2
            && strpos($apple1Fibonacci['output'], 'line 30 uses syntax outside the supported documented subset') !== false
            && !file_exists($work . DIRECTORY_SEPARATOR . 'apple1-fibonacci-out.bas')
            && !file_exists($work . DIRECTORY_SEPARATOR . 'apple1-fibonacci-out.wav'),
        'Apple I rejects the alternate-dialect Fibonacci IF syntax'
    );

    $apple1FibonacciNative = str_replace(
        array('IF (X>M) THEN GOTO 100', 'IF (Y>M) THEN GOTO 100'),
        array('IF X>M THEN 100', 'IF Y>M THEN 100'),
        $apple1FibonacciListing
    );
    $apple1FibonacciNativeInput = $writeFixture('apple1-fibonacci-native.txt', $apple1FibonacciNative);
    $apple1FibonacciNativeResult = $run(
        array($apple1FibonacciNativeInput, '-m', 'APPLE1', '-o', 'apple1-fibonacci-native-out.bas'),
        $work
    );
    $check(
        $apple1FibonacciNativeResult['status'] === 0
            && filesize($work . DIRECTORY_SEPARATOR . 'apple1-fibonacci-native-out.bas') === 2048
            && is_file($work . DIRECTORY_SEPARATOR . 'apple1-fibonacci-native-out.wav'),
        'Apple I accepts the Fibonacci listing in native Woz BASIC syntax'
    );

    $apple1OutOfOrderInput = $writeFixture('apple1-out-of-order.bas', "20 END\n10 END\n");
    $apple1OutOfOrder = $run(
        array($apple1OutOfOrderInput, '-m', 'APPLE1', '-o', 'apple1-out-of-order.bas'),
        $work
    );
    $check($apple1OutOfOrder['status'] === 2, 'Apple I rejects non-increasing line numbers');

    $apple1OversizeLines = array();
    for ($lineIndex = 1; $lineIndex <= 11; $lineIndex++) {
        $apple1OversizeLines[] = ($lineIndex * 10) . ' REM ' . str_repeat('A', 190);
    }
    $apple1OversizeInput = $writeFixture(
        'apple1-oversize.bas',
        implode("\n", $apple1OversizeLines) . "\n"
    );
    $apple1Oversize = $run(
        array($apple1OversizeInput, '-m', 'APPLE1', '-o', 'apple1-oversize-out.bas'),
        $work
    );
    $check(
        $apple1Oversize['status'] === 2
            && strpos($apple1Oversize['output'], 'exceeds the default 2 KB program workspace') !== false
            && !file_exists($work . DIRECTORY_SEPARATOR . 'apple1-oversize-out.bas')
            && !file_exists($work . DIRECTORY_SEPARATOR . 'apple1-oversize-out.wav'),
        'Apple I rejects programs exceeding its default workspace'
    );

    $apple2Input = $writeFixture(
        'apple2-integer-source.bas',
        "10 A=1\n20 PRINT A\n30 END\n"
    );
    $apple2Result = $run(
        array($apple2Input, '-m', 'APPLE2', '-o', 'apple2-native.bas'),
        $work
    );
    $apple2BasPath = $work . DIRECTORY_SEPARATOR . 'apple2-native.bas';
    $apple2WavPath = $work . DIRECTORY_SEPARATOR . 'apple2-native.wav';
    $apple2DskPath = $work . DIRECTORY_SEPARATOR . 'apple2-native.dsk';
    $apple2Bas = is_file($apple2BasPath) ? file_get_contents($apple2BasPath) : '';
    $apple2Program = "\x09\x0A\x00\xC1\x71\xB1\x01\x00\x01"
        ."\x06\x14\x00\x62\xC1\x01"
        ."\x05\x1E\x00\x51\x01";
    $check(
        $apple2Result['status'] === 0
            && $apple2Bas === pack('v', strlen($apple2Program)).$apple2Program
            && is_file($apple2WavPath)
            && is_file($apple2DskPath),
        'Apple II Integer BASIC creates its length-prefixed file and both media outputs'
    );

    $apple2Wav = is_file($apple2WavPath) ? file_get_contents($apple2WavPath) : '';
    $apple2WavSamples = strlen($apple2Wav) >= 44 ? unpack('V', substr($apple2Wav, 40, 4))[1] : 0;
    $apple2ExpectedTicks = 1000000;
    $apple2WavPayloads = array(pack('v', strlen($apple2Program)), $apple2Program);
    $apple2ChecksummedPayloads = array();
    foreach ($apple2WavPayloads as $payload) {
        $checksum = 0xFF;
        for ($byteIndex = 0; $byteIndex < strlen($payload); $byteIndex++) {
            $checksum ^= ord($payload[$byteIndex]);
        }
        $record = $payload . chr($checksum);
        $apple2ChecksummedPayloads[] = $record;
        $apple2ExpectedTicks += 8192 * 1300 + 200 + 250;
        for ($byteIndex = 0; $byteIndex < strlen($record); $byteIndex++) {
            $byte = ord($record[$byteIndex]);
            for ($bit = 7; $bit >= 0; $bit--) {
                $apple2ExpectedTicks += (($byte >> $bit) & 1) ? 1000 : 500;
            }
        }
    }
    $apple2ExpectedSamples = (int) round($apple2ExpectedTicks * 44100 / 1000000);
    $apple2WavValid = strlen($apple2Wav) >= 44
        && substr($apple2Wav, 0, 4) === 'RIFF'
        && substr($apple2Wav, 8, 4) === 'WAVE'
        && unpack('v', substr($apple2Wav, 22, 2))[1] === 1
        && unpack('V', substr($apple2Wav, 24, 4))[1] === 44100
        && unpack('v', substr($apple2Wav, 34, 2))[1] === 8
        && $apple2WavSamples === $apple2ExpectedSamples
        && strlen($apple2Wav) === 44 + $apple2ExpectedSamples + ($apple2ExpectedSamples % 2);
    $check($apple2WavValid, 'Apple II WAV has two correctly timed cassette records and a valid PCM header');

    $apple2Runs = array();
    if($apple2WavValid) {
        $samples = substr($apple2Wav, 44, $apple2WavSamples);
        $position = 0;
        while ($position < strlen($samples) && ord($samples[$position]) === 0x80) {
            $position++;
        }
        if ($position < strlen($samples)) {
            $runValue = $samples[$position];
            $runLength = 0;
            for (; $position < strlen($samples); $position++) {
                if ($samples[$position] !== $runValue) {
                    $apple2Runs[] = $runLength;
                    $runValue = $samples[$position];
                    $runLength = 0;
                }
                $runLength++;
            }
            if ($runLength > 0) {
                $apple2Runs[] = $runLength;
            }
        }
    }
    $apple2RunIndex = 0;
    $apple2DecodeRecord = function ($payloadLength) use (&$apple2Runs, &$apple2RunIndex) {
        for ($pulse = 0; $pulse < 16384; $pulse++) {
            if (!isset($apple2Runs[$apple2RunIndex]) || $apple2Runs[$apple2RunIndex] < 27 || $apple2Runs[$apple2RunIndex] > 30) {
                return false;
            }
            $apple2RunIndex++;
        }
        if (!isset($apple2Runs[$apple2RunIndex + 1])
            || $apple2Runs[$apple2RunIndex] < 8 || $apple2Runs[$apple2RunIndex] > 9
            || $apple2Runs[$apple2RunIndex + 1] < 10 || $apple2Runs[$apple2RunIndex + 1] > 12) {
            return false;
        }
        $apple2RunIndex += 2;
        $decoded = '';
        for ($byteIndex = 0; $byteIndex < $payloadLength + 1; $byteIndex++) {
            $byte = 0;
            for ($bitIndex = 0; $bitIndex < 8; $bitIndex++) {
                if (!isset($apple2Runs[$apple2RunIndex + 1])) {
                    return false;
                }
                $firstPulse = $apple2Runs[$apple2RunIndex++];
                $secondPulse = $apple2Runs[$apple2RunIndex++];
                $firstBit = $firstPulse > 16;
                $secondBit = $secondPulse > 16;
                if ($firstBit !== $secondBit
                    || ($firstBit && ($firstPulse < 21 || $firstPulse > 23 || $secondPulse < 21 || $secondPulse > 23))
                    || (!$firstBit && ($firstPulse < 10 || $firstPulse > 12 || $secondPulse < 10 || $secondPulse > 12))) {
                    return false;
                }
                $byte = ($byte << 1) | ($firstBit ? 1 : 0);
            }
            $decoded .= chr($byte);
        }
        $payload = substr($decoded, 0, $payloadLength);
        $checksum = 0xFF;
        for ($index = 0; $index < strlen($payload); $index++) {
            $checksum ^= ord($payload[$index]);
        }
        if (ord($decoded[$payloadLength]) !== $checksum) {
            return false;
        }
        return $payload;
    };
    $apple2FirstRecord = $apple2DecodeRecord(2);
    $apple2SecondRecord = $apple2DecodeRecord(strlen($apple2Program));
    $check(
        $apple2FirstRecord === pack('v', strlen($apple2Program))
            && $apple2SecondRecord === $apple2Program,
        'Apple II WAV decodes to the length record and exact Integer BASIC bytes'
    );

    $apple2ReadDiskFile = function ($disk) {
        if (strlen($disk) !== 35 * 16 * 256) {
            return false;
        }
        $readSector = function ($track, $sector) use ($disk) {
            if ($track < 0 || $track >= 35 || $sector < 0 || $sector >= 16) {
                return false;
            }
            return substr($disk, ($track * 16 + $sector) * 256, 256);
        };
        $vtoc = $readSector(17, 0);
        $catalog = $readSector(ord($vtoc[1]), ord($vtoc[2]));
        $entry = substr($catalog, 11, 35);
        $track = ord($entry[0]);
        $sector = ord($entry[1]);
        $type = ord($entry[2]);
        $fileSectors = unpack('v', substr($entry, 33, 2))[1];
        $name = '';
        for ($index = 3; $index < 33; $index++) {
            $name .= chr(ord($entry[$index]) & 0x7F);
        }
        $name = trim($name);
        $data = '';
        $listCount = 0;
        while ($track !== 0) {
            $list = $readSector($track, $sector);
            if ($list === false || ++$listCount > 8) {
                return false;
            }
            for ($pairOffset = 12; $pairOffset < 256; $pairOffset += 2) {
                $dataTrack = ord($list[$pairOffset]);
                $dataSector = ord($list[$pairOffset + 1]);
                if ($dataTrack === 0 && $dataSector === 0) {
                    break;
                }
                $data .= $readSector($dataTrack, $dataSector);
            }
            $track = ord($list[1]);
            $sector = ord($list[2]);
        }
        return array(
            'type' => $type,
            'name' => $name,
            'fileSectors' => $fileSectors,
            'listCount' => $listCount,
            'data' => $data,
            'vtoc' => $vtoc
        );
    };
    $apple2Disk = is_file($apple2DskPath) ? file_get_contents($apple2DskPath) : '';
    $apple2DiskFile = $apple2ReadDiskFile($apple2Disk);
    $apple2DskValid = is_array($apple2DiskFile)
        && $apple2DiskFile['type'] === 0x01
        && $apple2DiskFile['name'] === 'APPLE2-NATIVE'
        && $apple2DiskFile['fileSectors'] === 2
        && $apple2DiskFile['listCount'] === 1
        && substr($apple2DiskFile['data'], 0, strlen($apple2Bas)) === $apple2Bas
        && ord($apple2DiskFile['vtoc'][0x34]) === 35
        && ord($apple2DiskFile['vtoc'][0x35]) === 16
        && substr($apple2Disk, 0, 3 * 16 * 256) === str_repeat("\0", 3 * 16 * 256);
    $check($apple2DskValid, 'Apple II DSK catalog, allocation list, and type-I file reconstruct correctly');

    $apple2FlowInput = $writeFixture(
        'apple2-flow.bas',
        "10 FOR I=1 TO 3:PRINT \"HI\":NEXT I\n20 IF I>=3 THEN 40\n30 GOTO 20\n40 RETURN\n"
    );
    $apple2FlowResult = $run(
        array($apple2FlowInput, '-m', 'APPLE2', '-o', 'apple2-flow.bas'),
        $work
    );
    $apple2FlowBasPath = $work . DIRECTORY_SEPARATOR . 'apple2-flow.bas';
    $apple2FlowBas = is_file($apple2FlowBasPath) ? file_get_contents($apple2FlowBasPath) : '';
    $apple2ForTokens = "\x55\xC9\x56\xB1\x01\x00\x57\xB3\x03\x00"
        ."\x03\x61\x28\xC8\xC9\x29\x03\x59\xC9\x01";
    $check(
        $apple2FlowResult['status'] === 0
            && strpos($apple2FlowBas, $apple2ForTokens) !== false
            && strpos($apple2FlowBas, "\x60\xC9\x18\xB3\x03\x00\x25\xB4\x28\x00") !== false,
        'Apple II tokenizes FOR/NEXT, literal PRINT, IF comparisons, and line targets'
    );

    $apple2StringFixture = $root . DIRECTORY_SEPARATOR . 'tests' . DIRECTORY_SEPARATOR
        . 'fixtures' . DIRECTORY_SEPARATOR . 'apple2-strings.bas';
    $apple2StringInput = $writeFixture(
        'apple2-strings.bas',
        file_get_contents($apple2StringFixture)
    );
    $apple2StringResult = $run(
        array($apple2StringInput, '-m', 'APPLE2', '-o', 'apple2-strings-out.bas'),
        $work
    );
    $apple2StringLine = function ($number, $tokens) {
        return chr(4 + strlen($tokens)).pack('v', $number).$tokens."\x01";
    };
    $apple2StringProgram =
        $apple2StringLine(10, "\x4F\xC1\x2A\xB3\x03\x00\x72\x23"
            ."\xD3\x40\x2A\xB8\x08\x00\x72\x23"
            ."\xD4\x40\x2A\xB8\x08\x00\x72")
        .$apple2StringLine(20, "\xC1\x2A\xB1\x01\x00\x72\x71\xB7\x07\x00")
        .$apple2StringLine(30, "\xD3\x40\x71\x28\xC8\xC9\xA0\xD4\xC8\xC5\xD2\xC5\x29")
        .$apple2StringLine(40, "\xD4\x40\x71\xD3\x40\x2D\xB1\x01\x00\x3E\xB2\x02\x00\x72")
        .$apple2StringLine(50, "\xD3\x40\x2D\xB2\x02\x00\x3E\xB3\x03\x00\x72\x71"
            ."\x28\xD8\xD9\xDA\x29")
        .$apple2StringLine(60, "\xD3\x40\x2D\xB6\x06\x00\x3E\xB2\x02\x00\x72\x71"
            ."\x28\xCF\xCB\x29")
        .$apple2StringLine(65, "\xD3\x40\x2D\xB1\x01\x00\x12\xB1\x01\x00"
            ."\x3E\xB1\x01\x00\x12\xB1\x01\x00\x72\x71\x28\xCF\xCB\x29")
        .$apple2StringLine(70, "\x63\xD4\x40")
        .$apple2StringLine(75, "\x62\x22\xB1\x01\x00\x72")
        .$apple2StringLine(80, "\x62\xC1\x2A\xB1\x01\x00\x72")
        .$apple2StringLine(90, "\x62\x3B\xD4\x40\x72")
        .$apple2StringLine(100, "\x62\x3C\xD3\x40\x2D\xB0\x00\x00\x3E\xB1\x01\x00\x72\x72")
        .$apple2StringLine(110, "\x51");
    $apple2StringBasPath = $work . DIRECTORY_SEPARATOR . 'apple2-strings-out.bas';
    $apple2StringBas = is_file($apple2StringBasPath)
        ? file_get_contents($apple2StringBasPath)
        : '';
    $check(
        $apple2StringResult['status'] === 0
            && $apple2StringBas === pack('v', strlen($apple2StringProgram)).$apple2StringProgram,
        'Apple II DIM, arrays, computed substring bounds, LEN, and ASC match exact token bytes'
    );

    require_once $root . DIRECTORY_SEPARATOR . 'apple2-dos33.php';
    require_once $root . DIRECTORY_SEPARATOR . 'apple2-prodos.php';
    $apple2ChainFile = str_repeat('C', 122 * 256 + 1);
    $apple2ChainDisk = apple2Dos33BuildDisk($apple2ChainFile, 'CHAIN.BAS');
    $apple2ChainFileInfo = $apple2ReadDiskFile($apple2ChainDisk);
    $check(
        is_array($apple2ChainFileInfo)
            && $apple2ChainFileInfo['type'] === 0x01
            && $apple2ChainFileInfo['listCount'] === 2
            && substr($apple2ChainFileInfo['data'], 0, strlen($apple2ChainFile)) === $apple2ChainFile,
        'Apple II DOS 3.3 disk chains data files across multiple track-sector lists'
    );

    $apple2UnsupportedInput = $writeFixture('apple2-unsupported.bas', "10 INPUT A\n");
    $apple2Unsupported = $run(
        array($apple2UnsupportedInput, '-m', 'APPLE2', '-o', 'apple2-unsupported-out.bas'),
        $work
    );
    $check(
        $apple2Unsupported['status'] === 2
            && strpos($apple2Unsupported['output'], 'outside the supported subset') !== false
            && !file_exists($work . DIRECTORY_SEPARATOR . 'apple2-unsupported-out.bas')
            && !file_exists($work . DIRECTORY_SEPARATOR . 'apple2-unsupported-out.wav')
            && !file_exists($work . DIRECTORY_SEPARATOR . 'apple2-unsupported-out.dsk'),
        'Apple II rejects unsupported statements before creating any output'
    );

    $apple2UnsupportedDimInput = $writeFixture(
        'apple2-unsupported-dim.bas',
        "10 DIM A$(8,2)\n"
    );
    $apple2UnsupportedDim = $run(
        array($apple2UnsupportedDimInput, '-m', 'APPLE2', '-o', 'apple2-unsupported-dim-out.bas'),
        $work
    );
    $apple2UnsupportedStringInput = $writeFixture(
        'apple2-unsupported-string.bas',
        "10 DIM A$(8)\n20 A$=LEFT$(A$,1)\n"
    );
    $apple2UnsupportedString = $run(
        array($apple2UnsupportedStringInput, '-m', 'APPLE2', '-o', 'apple2-unsupported-string-out.bas'),
        $work
    );
    $apple2UnsupportedSubstringInput = $writeFixture(
        'apple2-unsupported-substring.bas',
        "10 DIM A$(8)\n20 A$(1)=\"X\"\n"
    );
    $apple2UnsupportedSubstring = $run(
        array($apple2UnsupportedSubstringInput, '-m', 'APPLE2', '-o', 'apple2-unsupported-substring-out.bas'),
        $work
    );
    $apple2MalformedSubstringInput = $writeFixture(
        'apple2-malformed-substring.bas',
        "10 DIM A$(8)\n20 A$(1+,2)=\"X\"\n"
    );
    $apple2MalformedSubstring = $run(
        array($apple2MalformedSubstringInput, '-m', 'APPLE2', '-o', 'apple2-malformed-substring-out.bas'),
        $work
    );
    $check(
        $apple2UnsupportedDim['status'] === 2
            && !file_exists($work . DIRECTORY_SEPARATOR . 'apple2-unsupported-dim-out.bas')
            && !file_exists($work . DIRECTORY_SEPARATOR . 'apple2-unsupported-dim-out.wav')
            && !file_exists($work . DIRECTORY_SEPARATOR . 'apple2-unsupported-dim-out.dsk')
            && $apple2UnsupportedString['status'] === 2
            && !file_exists($work . DIRECTORY_SEPARATOR . 'apple2-unsupported-string-out.bas')
            && !file_exists($work . DIRECTORY_SEPARATOR . 'apple2-unsupported-string-out.wav')
            && !file_exists($work . DIRECTORY_SEPARATOR . 'apple2-unsupported-string-out.dsk')
            && $apple2UnsupportedSubstring['status'] === 2
            && strpos($apple2UnsupportedSubstring['output'], 'string substrings need a start and length') !== false
            && !file_exists($work . DIRECTORY_SEPARATOR . 'apple2-unsupported-substring-out.bas')
            && !file_exists($work . DIRECTORY_SEPARATOR . 'apple2-unsupported-substring-out.wav')
            && !file_exists($work . DIRECTORY_SEPARATOR . 'apple2-unsupported-substring-out.dsk')
            && $apple2MalformedSubstring['status'] === 2
            && strpos($apple2MalformedSubstring['output'], 'incomplete numeric expression') !== false
            && !file_exists($work . DIRECTORY_SEPARATOR . 'apple2-malformed-substring-out.bas')
            && !file_exists($work . DIRECTORY_SEPARATOR . 'apple2-malformed-substring-out.wav')
            && !file_exists($work . DIRECTORY_SEPARATOR . 'apple2-malformed-substring-out.dsk'),
        'Apple II rejects unsupported array and string syntax before creating outputs'
    );

    $apple2ConcatenationInput = $writeFixture(
        'apple2-string-concatenation.bas',
        "10 DIM A$(8)\n20 A$=\"HI\"+\"!\"\n"
    );
    $apple2Concatenation = $run(
        array(
            $apple2ConcatenationInput,
            '-m',
            'APPLE2',
            '-o',
            'apple2-string-concatenation-out.bas'
        ),
        $work
    );
    $check(
        $apple2Concatenation['status'] === 2
            && strpos($apple2Concatenation['output'], "does not support string concatenation with '+'") !== false
            && !file_exists($work . DIRECTORY_SEPARATOR . 'apple2-string-concatenation-out.bas')
            && !file_exists($work . DIRECTORY_SEPARATOR . 'apple2-string-concatenation-out.wav')
            && !file_exists($work . DIRECTORY_SEPARATOR . 'apple2-string-concatenation-out.dsk'),
        'Apple II rejects string concatenation before creating any output'
    );

    $apple2OversizeLines = array();
    for ($lineIndex = 1; $lineIndex <= 320; $lineIndex++) {
        $apple2OversizeLines[] = $lineIndex . ' REM ' . str_repeat('A', 115);
    }
    $apple2OversizeInput = $writeFixture(
        'apple2-oversize.bas',
        implode("\n", $apple2OversizeLines) . "\n"
    );
    $apple2Oversize = $run(
        array($apple2OversizeInput, '-m', 'APPLE2', '-o', 'apple2-oversize-out.bas'),
        $work
    );
    $check(
        $apple2Oversize['status'] === 2
            && strpos($apple2Oversize['output'], 'exceeds the default 48 KB DOS 3.3 workspace') !== false
            && !file_exists($work . DIRECTORY_SEPARATOR . 'apple2-oversize-out.bas')
            && !file_exists($work . DIRECTORY_SEPARATOR . 'apple2-oversize-out.wav')
            && !file_exists($work . DIRECTORY_SEPARATOR . 'apple2-oversize-out.dsk'),
        'Apple II rejects programs that exceed the default DOS 3.3 memory range'
    );
    $apple2WrongOptions = $run(
        array($apple2Input, '-m', 'APPLE2', '-n', 'DEMO', '-o', 'apple2-wrong-option.bas'),
        $work
    );
    $check(
        $apple2WrongOptions['status'] === 2
            && strpos($apple2WrongOptions['output'], 'does not use -a, -f, -n') !== false
            && !file_exists($work . DIRECTORY_SEPARATOR . 'apple2-wrong-option.bas')
            && !file_exists($work . DIRECTORY_SEPARATOR . 'apple2-wrong-option.wav')
            && !file_exists($work . DIRECTORY_SEPARATOR . 'apple2-wrong-option.dsk'),
        'Apple II rejects cassette and model options that do not apply'
    );

    $apple2ApplesoftInput = $writeFixture(
        'apple2-applesoft.bas',
        "10 PRINT \"Hi; there\"\n20 A=3\n25 DIM A$(5),N(3)\n26 INPUT A$\n"
            ."27 GET B$\n30 IF A<=2 THEN 50\n40 GOTO 10\n"
            ."50 ? \"MiXeD\":REM Keep:case\n55 DATA 2,PRINT\n60 END\n"
    );
    $apple2ApplesoftAddress = 0x0801;
    $apple2ApplesoftLine = function ($number, $tokens) use (&$apple2ApplesoftAddress) {
        $body = pack('v', $number) . $tokens . "\0";
        $nextAddress = $apple2ApplesoftAddress + 2 + strlen($body);
        $line = pack('v', $nextAddress) . $body;
        $apple2ApplesoftAddress = $nextAddress;
        return $line;
    };
    $apple2ApplesoftProgram =
        $apple2ApplesoftLine(10, "\xBA\"Hi; there\"")
        . $apple2ApplesoftLine(20, "A\xD0" . '3')
        . $apple2ApplesoftLine(25, "\x86" . 'A$(5),N(3)')
        . $apple2ApplesoftLine(26, "\x84" . 'A$')
        . $apple2ApplesoftLine(27, "\xBE" . 'B$')
        . $apple2ApplesoftLine(30, "\xADA\xD1\xD0" . '2' . "\xC4" . '50')
        . $apple2ApplesoftLine(40, "\xAB" . '10')
        . $apple2ApplesoftLine(50, "\xBA\"MiXeD\":\xB2 Keep:case")
        . $apple2ApplesoftLine(55, "\x83 2,PRINT")
        . $apple2ApplesoftLine(60, "\x80")
        . "\0\0";
    $apple2ApplesoftPlus = $run(
        array($apple2ApplesoftInput, '-m', 'Apple II Plus', '-o', 'apple2-applesoft-plus.bas'),
        $work
    );
    $apple2ApplesoftBasPath = $work . DIRECTORY_SEPARATOR . 'apple2-applesoft-plus.bas';
    $apple2ApplesoftWavPath = $work . DIRECTORY_SEPARATOR . 'apple2-applesoft-plus.wav';
    $apple2ApplesoftDskPath = $work . DIRECTORY_SEPARATOR . 'apple2-applesoft-plus.dsk';
    $apple2ApplesoftBas = is_file($apple2ApplesoftBasPath)
        ? file_get_contents($apple2ApplesoftBasPath)
        : '';
    $check(
        $apple2ApplesoftPlus['status'] === 0
            && $apple2ApplesoftBas === $apple2ApplesoftProgram
            && is_file($apple2ApplesoftWavPath)
            && is_file($apple2ApplesoftDskPath),
        'Apple II Plus creates the Applesoft memory image, cassette WAV, and DOS 3.3 disk'
    );

    $apple2ApplesoftDisk = is_file($apple2ApplesoftDskPath)
        ? file_get_contents($apple2ApplesoftDskPath)
        : '';
    $apple2ApplesoftDiskFile = $apple2ReadDiskFile($apple2ApplesoftDisk);
    $apple2ApplesoftDiskPayload = pack('v', strlen($apple2ApplesoftProgram)).$apple2ApplesoftProgram;
    $check(
        is_array($apple2ApplesoftDiskFile)
            && $apple2ApplesoftDiskFile['type'] === 0x02
            && $apple2ApplesoftDiskFile['name'] === 'APPLE2-APPLESOFT-PLUS'
            && substr($apple2ApplesoftDiskFile['data'], 0, strlen($apple2ApplesoftDiskPayload))
                === $apple2ApplesoftDiskPayload,
        'Apple II Applesoft disk stores the DOS 3.3 length prefix and tokenized program'
    );

    $apple2MultiSectorSource = "10 PRINT \"MULTI-SECTOR OK\"\n"
        ."20 REM ".str_repeat('A', 120)."\n"
        ."30 REM ".str_repeat('B', 120)."\n"
        ."40 REM ".str_repeat('C', 120)."\n"
        ."50 REM ".str_repeat('D', 120)."\n"
        ."60 END\n";
    $apple2MultiSectorInput = $writeFixture('apple2-multisector.bas', $apple2MultiSectorSource);
    $apple2MultiSectorResult = $run(
        array($apple2MultiSectorInput, '-m', 'APPLE2E', '-o', 'apple2-multisector.bas'),
        $work
    );
    $apple2MultiSectorBasPath = $work . DIRECTORY_SEPARATOR . 'apple2-multisector.bas';
    $apple2MultiSectorDskPath = $work . DIRECTORY_SEPARATOR . 'apple2-multisector.dsk';
    $apple2MultiSectorProgram = is_file($apple2MultiSectorBasPath)
        ? file_get_contents($apple2MultiSectorBasPath)
        : '';
    $apple2MultiSectorDisk = is_file($apple2MultiSectorDskPath)
        ? file_get_contents($apple2MultiSectorDskPath)
        : '';
    $apple2MultiSectorFile = $apple2ReadDiskFile($apple2MultiSectorDisk);
    $apple2MultiSectorPayload = pack('v', strlen($apple2MultiSectorProgram))
        .$apple2MultiSectorProgram;
    $apple2MultiSectorDataSectors = (int)ceil(strlen($apple2MultiSectorPayload) / 256);
    $check(
        $apple2MultiSectorResult['status'] === 0
            && strlen($apple2MultiSectorProgram) > 512
            && is_array($apple2MultiSectorFile)
            && $apple2MultiSectorFile['type'] === 0x02
            && $apple2MultiSectorFile['name'] === 'APPLE2-MULTISECTOR'
            && $apple2MultiSectorFile['listCount'] === 1
            && $apple2MultiSectorFile['fileSectors'] === $apple2MultiSectorDataSectors + 1
            && $apple2MultiSectorDataSectors >= 3
            && substr($apple2MultiSectorFile['data'], 0, strlen($apple2MultiSectorPayload))
                === $apple2MultiSectorPayload,
        'Apple II multi-sector Applesoft file preserves its length prefix and complete program'
    );

    $apple2ApplesoftWav = is_file($apple2ApplesoftWavPath)
        ? file_get_contents($apple2ApplesoftWavPath)
        : '';
    $apple2ApplesoftWavSamples = strlen($apple2ApplesoftWav) >= 44
        ? unpack('V', substr($apple2ApplesoftWav, 40, 4))[1]
        : 0;
    $apple2ApplesoftTicks = 1000000;
    $apple2ApplesoftPayloads = array(pack('v', strlen($apple2ApplesoftProgram)) . "\0", $apple2ApplesoftProgram);
    foreach ($apple2ApplesoftPayloads as $payload) {
        $checksum = 0xFF;
        for ($byteIndex = 0; $byteIndex < strlen($payload); $byteIndex++) {
            $checksum ^= ord($payload[$byteIndex]);
        }
        $record = $payload . chr($checksum);
        $apple2ApplesoftTicks += 8192 * 1300 + 200 + 250;
        for ($byteIndex = 0; $byteIndex < strlen($record); $byteIndex++) {
            $byte = ord($record[$byteIndex]);
            for ($bitIndex = 7; $bitIndex >= 0; $bitIndex--) {
                $apple2ApplesoftTicks += (($byte >> $bitIndex) & 1) ? 1000 : 500;
            }
        }
    }
    $apple2ApplesoftExpectedSamples = (int) round($apple2ApplesoftTicks * 44100 / 1000000);
    $check(
        strlen($apple2ApplesoftWav) >= 44
            && substr($apple2ApplesoftWav, 0, 4) === 'RIFF'
            && unpack('V', substr($apple2ApplesoftWav, 24, 4))[1] === 44100
            && $apple2ApplesoftWavSamples === $apple2ApplesoftExpectedSamples,
        'Apple II Applesoft WAV accounts for its three-byte cassette header'
    );

    $apple2ApplesoftRuns = array();
    $apple2ApplesoftSamples = substr($apple2ApplesoftWav, 44, $apple2ApplesoftWavSamples);
    $apple2ApplesoftPosition = 0;
    while ($apple2ApplesoftPosition < strlen($apple2ApplesoftSamples)
        && ord($apple2ApplesoftSamples[$apple2ApplesoftPosition]) === 0x80) {
        $apple2ApplesoftPosition++;
    }
    if ($apple2ApplesoftPosition < strlen($apple2ApplesoftSamples)) {
        $runValue = $apple2ApplesoftSamples[$apple2ApplesoftPosition];
        $runLength = 0;
        for (; $apple2ApplesoftPosition < strlen($apple2ApplesoftSamples); $apple2ApplesoftPosition++) {
            if ($apple2ApplesoftSamples[$apple2ApplesoftPosition] !== $runValue) {
                $apple2ApplesoftRuns[] = $runLength;
                $runValue = $apple2ApplesoftSamples[$apple2ApplesoftPosition];
                $runLength = 0;
            }
            $runLength++;
        }
        if ($runLength > 0) {
            $apple2ApplesoftRuns[] = $runLength;
        }
    }
    $apple2Runs = $apple2ApplesoftRuns;
    $apple2RunIndex = 0;
    $apple2ApplesoftHeader = $apple2DecodeRecord(3);
    $apple2ApplesoftDecodedProgram = $apple2DecodeRecord(strlen($apple2ApplesoftProgram));
    $check(
        $apple2ApplesoftHeader === pack('v', strlen($apple2ApplesoftProgram)) . "\0"
            && $apple2ApplesoftDecodedProgram === $apple2ApplesoftProgram,
        'Apple II Applesoft WAV decodes to its length/lock header and exact program bytes'
    );

    $apple2ApplesoftIIe = $run(
        array($apple2ApplesoftInput, '-m', 'Apple IIe', '-o', 'apple2-applesoft-iie.bas'),
        $work
    );
    $check(
        $apple2ApplesoftIIe['status'] === 0
            && is_file($work . DIRECTORY_SEPARATOR . 'apple2-applesoft-iie.bas')
            && is_file($work . DIRECTORY_SEPARATOR . 'apple2-applesoft-iie.wav')
            && is_file($work . DIRECTORY_SEPARATOR . 'apple2-applesoft-iie.dsk'),
        'Apple IIe alias creates all Applesoft output formats'
    );

    $apple2ApplesoftIIc = $run(
        array($apple2ApplesoftInput, '-m', 'Apple IIc', '-o', 'apple2-applesoft-iic.bas'),
        $work
    );
    $check(
        $apple2ApplesoftIIc['status'] === 0
            && is_file($work . DIRECTORY_SEPARATOR . 'apple2-applesoft-iic.bas')
            && is_file($work . DIRECTORY_SEPARATOR . 'apple2-applesoft-iic.dsk')
            && !file_exists($work . DIRECTORY_SEPARATOR . 'apple2-applesoft-iic.wav'),
        'Apple IIc alias omits cassette WAV but creates BASIC and disk files'
    );
    $apple2ApplesoftIIcWav = $run(
        array($apple2ApplesoftInput, '-m', 'APPLE2C', '-w', '-o', 'apple2-applesoft-iic-wav.bas'),
        $work
    );
    $check(
        $apple2ApplesoftIIcWav['status'] === 2
            && strpos($apple2ApplesoftIIcWav['output'], 'no built-in cassette port') !== false
            && !file_exists($work . DIRECTORY_SEPARATOR . 'apple2-applesoft-iic-wav.bas')
            && !file_exists($work . DIRECTORY_SEPARATOR . 'apple2-applesoft-iic-wav.dsk'),
        'Apple IIc rejects an explicit cassette WAV request before writing output'
    );
    $apple2ApplesoftIIgs = $run(
        array($apple2ApplesoftInput, '-m', 'Apple IIgs', '-o', 'apple2-applesoft-iigs.bas'),
        $work
    );
    $apple2ApplesoftIIgsBasPath = $work . DIRECTORY_SEPARATOR . 'apple2-applesoft-iigs.bas';
    $apple2ApplesoftIIgsDskPath = $work . DIRECTORY_SEPARATOR . 'apple2-applesoft-iigs.dsk';
    $apple2ApplesoftIIgsBas = is_file($apple2ApplesoftIIgsBasPath)
        ? file_get_contents($apple2ApplesoftIIgsBasPath)
        : '';
    $apple2ApplesoftIIgsDisk = is_file($apple2ApplesoftIIgsDskPath)
        ? file_get_contents($apple2ApplesoftIIgsDskPath)
        : '';
    $apple2ApplesoftIIgsDiskFile = $apple2ReadDiskFile($apple2ApplesoftIIgsDisk);
    $check(
        $apple2ApplesoftIIgs['status'] === 0
            && $apple2ApplesoftIIgsBas === $apple2ApplesoftProgram
            && is_array($apple2ApplesoftIIgsDiskFile)
            && $apple2ApplesoftIIgsDiskFile['type'] === 0x02
            && substr(
                $apple2ApplesoftIIgsDiskFile['data'],
                0,
                strlen($apple2ApplesoftDiskPayload)
            ) === $apple2ApplesoftDiskPayload
            && !file_exists($work . DIRECTORY_SEPARATOR . 'apple2-applesoft-iigs.wav'),
        'Apple IIgs creates the shared Applesoft memory file and DOS 3.3 disk without cassette WAV'
    );
    $apple2ProDosInput = $writeFixture(
        'apple2-prodos-smoke.bas',
        "10 PRINT \"PRODOS OK\"\n20 END\n"
    );
    $apple2ProDosResult = $run(
        array($apple2ProDosInput, '-m', 'APPLE2GS', '-o', 'apple2-prodos-smoke.po'),
        $work
    );
    $apple2ProDosBasPath = $work . DIRECTORY_SEPARATOR . 'apple2-prodos-smoke.bas';
    $apple2ProDosPath = $work . DIRECTORY_SEPARATOR . 'apple2-prodos-smoke.po';
    $apple2ProDosProgram = is_file($apple2ProDosBasPath)
        ? file_get_contents($apple2ProDosBasPath)
        : '';
    $apple2ProDosDisk = is_file($apple2ProDosPath)
        ? file_get_contents($apple2ProDosPath)
        : '';
    $apple2ReadProDosFile = function ($disk) {
        if (strlen($disk) !== 280 * 512) {
            return false;
        }
        $readBlock = function ($number) use ($disk) {
            if ($number < 0 || $number >= 280) {
                return false;
            }
            return substr($disk, $number * 512, 512);
        };
        $volume = $readBlock(2);
        $header = substr($volume, 4, 39);
        if ((ord($header[0]) >> 4) !== 0x0F
            || ord($header[31]) !== 0x27
            || ord($header[32]) !== 13
            || unpack('v', substr($header, 33, 2))[1] !== 1
            || unpack('v', substr($header, 35, 2))[1] !== 6
            || unpack('v', substr($header, 37, 2))[1] !== 280) {
            return false;
        }
        $entry = substr($volume, 4 + 39, 39);
        $storageType = ord($entry[0]) >> 4;
        $nameLength = ord($entry[0]) & 0x0F;
        $name = substr($entry, 1, $nameLength);
        $keyBlock = unpack('v', substr($entry, 17, 2))[1];
        $blocksUsed = unpack('v', substr($entry, 19, 2))[1];
        $eofBytes = substr($entry, 21, 3);
        $eof = ord($eofBytes[0]) | (ord($eofBytes[1]) << 8) | (ord($eofBytes[2]) << 16);
        $data = '';
        if ($storageType === 1) {
            $data = substr($readBlock($keyBlock), 0, $eof);
        } elseif ($storageType === 2) {
            $index = $readBlock($keyBlock);
            for ($dataIndex = 0; $dataIndex < (int)ceil($eof / 512); $dataIndex++) {
                $dataBlock = ord($index[$dataIndex]) | (ord($index[256 + $dataIndex]) << 8);
                $data .= $readBlock($dataBlock);
            }
            $data = substr($data, 0, $eof);
        } else {
            return false;
        }
        return array(
            'name' => $name,
            'storageType' => $storageType,
            'fileType' => ord($entry[16]),
            'keyBlock' => $keyBlock,
            'blocksUsed' => $blocksUsed,
            'eof' => $eof,
            'auxType' => unpack('v', substr($entry, 31, 2))[1],
            'data' => $data,
            'bitmap' => $readBlock(6)
        );
    };
    $apple2ProDosFile = $apple2ReadProDosFile($apple2ProDosDisk);
    $apple2ProDosFreeBitmap = is_array($apple2ProDosFile)
        ? $apple2ProDosFile['bitmap']
        : '';
    $check(
        $apple2ProDosResult['status'] === 0
            && is_array($apple2ProDosFile)
            && $apple2ProDosFile['name'] === 'APPLE2.PRODOS.S'
            && $apple2ProDosFile['storageType'] === 1
            && $apple2ProDosFile['fileType'] === 0xFC
            && $apple2ProDosFile['auxType'] === 0x0801
            && $apple2ProDosFile['eof'] === strlen($apple2ProDosProgram)
            && $apple2ProDosFile['blocksUsed'] === 1
            && $apple2ProDosFile['data'] === $apple2ProDosProgram
            && $apple2ProDosFreeBitmap !== ''
            && (ord($apple2ProDosFreeBitmap[0]) & 0xFF) === 0
            && strlen($apple2ProDosDisk) === 280 * 512
            && !file_exists($work . DIRECTORY_SEPARATOR . 'apple2-prodos-smoke.dsk'),
        'Apple IIgs ProDOS output has a valid catalog and exact shared Applesoft token bytes'
    );
    $apple2ProDosMultiInput = $writeFixture(
        'apple2-prodos-multiblock.bas',
        "10 PRINT \"PRODOS MULTI OK\"\n"
            ."20 REM ".str_repeat('A', 120)."\n"
            ."30 REM ".str_repeat('B', 120)."\n"
            ."40 REM ".str_repeat('C', 120)."\n"
            ."50 REM ".str_repeat('D', 120)."\n"
            ."60 END\n"
    );
    $apple2ProDosMultiResult = $run(
        array($apple2ProDosMultiInput, '-m', 'APPLE2GS', '-o', 'apple2-prodos-multiblock.po'),
        $work
    );
    $apple2ProDosMultiBasPath = $work . DIRECTORY_SEPARATOR . 'apple2-prodos-multiblock.bas';
    $apple2ProDosMultiDiskPath = $work . DIRECTORY_SEPARATOR . 'apple2-prodos-multiblock.po';
    $apple2ProDosMultiProgram = is_file($apple2ProDosMultiBasPath)
        ? file_get_contents($apple2ProDosMultiBasPath)
        : '';
    $apple2ProDosMultiDisk = is_file($apple2ProDosMultiDiskPath)
        ? file_get_contents($apple2ProDosMultiDiskPath)
        : '';
    $apple2ProDosMultiFile = $apple2ReadProDosFile($apple2ProDosMultiDisk);
    $check(
        $apple2ProDosMultiResult['status'] === 0
            && strlen($apple2ProDosMultiProgram) > 512
            && is_array($apple2ProDosMultiFile)
            && $apple2ProDosMultiFile['name'] === 'APPLE2.PRODOS.M'
            && $apple2ProDosMultiFile['storageType'] === 2
            && $apple2ProDosMultiFile['blocksUsed'] === (int)ceil(strlen($apple2ProDosMultiProgram) / 512) + 1
            && $apple2ProDosMultiFile['eof'] === strlen($apple2ProDosMultiProgram)
            && $apple2ProDosMultiFile['data'] === $apple2ProDosMultiProgram,
        'Apple IIgs ProDOS sapling files reconstruct across multiple blocks'
    );
    $apple2ProDosUnsupported = $run(
        array($apple2ApplesoftInput, '-m', 'APPLE2E', '-o', 'apple2-prodos-unsupported.po'),
        $work
    );
    $check(
        $apple2ProDosUnsupported['status'] === 2
            && strpos($apple2ProDosUnsupported['output'], 'available only for the Apple IIgs') !== false
            && !file_exists($work . DIRECTORY_SEPARATOR . 'apple2-prodos-unsupported.bas')
            && !file_exists($work . DIRECTORY_SEPARATOR . 'apple2-prodos-unsupported.po'),
        'ProDOS disk selection is limited to the Apple IIgs profile'
    );
    $apple2ApplesoftIIgsCanonical = $run(
        array($apple2ApplesoftInput, '-m', 'APPLE2GS', '-o', 'apple2-applesoft-iigs-canonical.bas'),
        $work
    );
    $check(
        $apple2ApplesoftIIgsCanonical['status'] === 0
            && is_file($work . DIRECTORY_SEPARATOR . 'apple2-applesoft-iigs-canonical.dsk'),
        'Apple IIgs canonical machine name is accepted'
    );
    $apple2ApplesoftIIgsWav = $run(
        array($apple2ApplesoftInput, '-m', 'APPLE2GS', '-w', '-o', 'apple2-applesoft-iigs-wav.bas'),
        $work
    );
    $check(
        $apple2ApplesoftIIgsWav['status'] === 2
            && strpos($apple2ApplesoftIIgsWav['output'], 'no built-in cassette port') !== false
            && !file_exists($work . DIRECTORY_SEPARATOR . 'apple2-applesoft-iigs-wav.bas')
            && !file_exists($work . DIRECTORY_SEPARATOR . 'apple2-applesoft-iigs-wav.dsk'),
        'Apple IIgs rejects an explicit cassette WAV request before writing output'
    );

    $oricInput = $writeFixture('oric-sample.bas', "10 PRINT \"Hello\"\n20 GOTO 10\n");
    foreach (array(
        'Oric-1' => array('ORIC1', '1.0'),
        'Atmos' => array('ATMOS', '1.1')
    ) as $label => $profile) {
        list($machine, $basicVersion) = $profile;
        $base = strtolower(str_replace('-', '', $label)) . '-sample';
        $result = $run(array($oricInput, '-m', $machine, '-v', '-n', 'ORIC-DEMO', '-o', $base . '.tap'), $work);
        $check($result['status'] === 0, $label . ' Extended BASIC ' . $basicVersion . ' creates a TAP image');
        $tap = is_file($work . DIRECTORY_SEPARATOR . $base . '.tap')
            ? file_get_contents($work . DIRECTORY_SEPARATOR . $base . '.tap')
            : '';
        $firstNext = 0x0501 + 14;
        $terminator = $firstNext + 9;
        $oricProgram = pack('v2', $firstNext, 10) . chr(186) . ' "Hello"' . "\0"
            . pack('v2', $terminator, 20) . chr(151) . ' 10' . "\0" . "\0\0";
        $oricHeader = str_repeat("\0", 9);
        $oricHeader[2] = "\0";
        $oricHeader[4] = chr(((0x0501 + strlen($oricProgram) - 1) >> 8) & 0xFF);
        $oricHeader[5] = chr((0x0501 + strlen($oricProgram) - 1) & 0xFF);
        $oricHeader[6] = "\x05";
        $oricHeader[7] = "\x01";
        $oricExpected = str_repeat("\x16", 3) . "\x24" . $oricHeader . "ORIC-DEMO\0" . $oricProgram;
        $check($tap === $oricExpected, $label . ' writes the expected tokenized BASIC and Oric TAP header');
        $profileName = $label === 'Oric-1' ? 'Oric-1' : 'Oric Atmos';
        $check(strpos($result['output'], 'Using ' . $profileName . ' Extended BASIC ' . $basicVersion) !== false,
            $label . ' selects the documented Extended BASIC profile');
    }
    $oricChainInput = $writeFixture(
        'oric-pointer-chain.bas',
        "10 A=1\n20 PRINT \"CHAIN\"\n30 END\n"
    );
    $oricChainResult = $run(
        array($oricChainInput, '-m', 'ORIC1', '-n', 'ORIC-CHAIN', '-o', 'oric-pointer-chain.tap'),
        $work
    );
    $oricChainTap = is_file($work . DIRECTORY_SEPARATOR . 'oric-pointer-chain.tap')
        ? file_get_contents($work . DIRECTORY_SEPARATOR . 'oric-pointer-chain.tap')
        : '';
    $oricChainFirstNext = 0x0501 + 8;
    $oricChainSecondNext = $oricChainFirstNext + 14;
    $oricChainTerminator = $oricChainSecondNext + 6;
    $oricChainExpectedProgram = pack('v2', $oricChainFirstNext, 10) . 'A' . chr(212) . "1\0"
        . pack('v2', $oricChainSecondNext, 20) . chr(186) . ' "CHAIN"' . "\0"
        . pack('v2', $oricChainTerminator, 30) . chr(128) . "\0" . "\0\0";
    $oricChainDataStart = 14 + strlen('ORIC-CHAIN');
    $check(
        $oricChainResult['status'] === 0
            && substr($oricChainTap, $oricChainDataStart) === $oricChainExpectedProgram,
        'Oric writes a three-line BASIC chain with exact absolute next-line pointers'
    );
    $oricBoundaryLines = array();
    for ($lineIndex = 0; $lineIndex < 251; $lineIndex++) {
        $oricBoundaryLines[] = (10 * ($lineIndex + 1)) . " '" . str_repeat('A', 249);
    }
    $oricBoundaryLines[] = '2520 ' . "'" . str_repeat('A', 242);
    $oricBoundaryInput = $writeFixture(
        'oric-address-boundary.bas',
        implode("\n", $oricBoundaryLines) . "\n"
    );
    $oricBoundaryResult = $run(
        array($oricBoundaryInput, '-m', 'ATMOS', '-n', 'BOUNDARY', '-o', 'oric-address-boundary.tap'),
        $work
    );
    $oricBoundaryTapPath = $work . DIRECTORY_SEPARATOR . 'oric-address-boundary.tap';
    $oricBoundaryTap = is_file($oricBoundaryTapPath) ? file_get_contents($oricBoundaryTapPath) : '';
    $oricBoundaryProgramOffset = 14 + strlen('BOUNDARY');
    $oricBoundaryLastRecordOffset = 251 * 255;
    $oricBoundaryProgram = substr($oricBoundaryTap, $oricBoundaryProgramOffset);
    $check(
        $oricBoundaryResult['status'] === 0
            && strlen($oricBoundaryProgram) === 0xFFFF - 0x0501 + 1
            && substr($oricBoundaryTap, 8, 2) === pack('n', 0xFFFF)
            && substr($oricBoundaryTap, 10, 2) === pack('n', 0x0501)
            && unpack('v', substr($oricBoundaryProgram, $oricBoundaryLastRecordOffset, 2))[1] === 0xFFFE
            && substr($oricBoundaryProgram, -2) === "\0\0",
        'Oric accepts a program ending at $FFFF with correct TAP and BASIC addresses'
    );
    $oricOverflowLines = $oricBoundaryLines;
    $oricOverflowLines[count($oricOverflowLines) - 1] .= 'A';
    $oricOverflowInput = $writeFixture(
        'oric-address-overflow.bas',
        implode("\n", $oricOverflowLines) . "\n"
    );
    $oricOverflowResult = $run(
        array($oricOverflowInput, '-m', 'ATMOS', '-n', 'OVERFLOW', '-o', 'oric-address-overflow.tap'),
        $work
    );
    $check(
        $oricOverflowResult['status'] === 2
            && strpos($oricOverflowResult['output'], 'too large for the address space') !== false
            && !file_exists($work . DIRECTORY_SEPARATOR . 'oric-address-overflow.tap'),
        'Oric rejects a program one byte beyond $FFFF before creating output'
    );
    $oricRawBoundaryResult = $run(
        array($oricBoundaryInput, '-m', 'ATMOS', '-r', '-o', 'oric-raw-address-boundary.bin'),
        $work
    );
    $oricRawBoundaryPath = $work . DIRECTORY_SEPARATOR . 'oric-raw-address-boundary.bin';
    $oricRawBoundary = is_file($oricRawBoundaryPath) ? file_get_contents($oricRawBoundaryPath) : '';
    $check(
        $oricRawBoundaryResult['status'] === 0
            && strlen($oricRawBoundary) === 0xFFFF - 0x0501 + 1
            && $oricRawBoundary === $oricBoundaryProgram,
        'Oric raw output accepts a program ending at $FFFF'
    );
    $oricRawOverflowResult = $run(
        array($oricOverflowInput, '-m', 'ATMOS', '-r', '-o', 'oric-raw-address-overflow.bin'),
        $work
    );
    $check(
        $oricRawOverflowResult['status'] === 2
            && strpos($oricRawOverflowResult['output'], 'too large for the address space') !== false
            && !file_exists($work . DIRECTORY_SEPARATOR . 'oric-raw-address-overflow.bin'),
        'Oric raw output rejects a program one byte beyond $FFFF before creating output'
    );
    $oricMaxName = 'ORIC-NAME-1234567';
    $oricMaxNameResult = $run(
        array($oricInput, '-m', 'ATMOS', '-n', $oricMaxName, '-o', 'oric-max-name.tap'),
        $work
    );
    $oricMaxNameTap = is_file($work . DIRECTORY_SEPARATOR . 'oric-max-name.tap')
        ? file_get_contents($work . DIRECTORY_SEPARATOR . 'oric-max-name.tap')
        : '';
    $check(
        $oricMaxNameResult['status'] === 0
            && strlen($oricMaxName) === 17
            && substr($oricMaxNameTap, 13, 18) === $oricMaxName . "\0",
        'Oric accepts and preserves a 17-character name in the TAP header'
    );
    foreach (array(
        array('ORIC-NAME-12345678', 'oric-too-long-name.tap', '18-character'),
        array("ORIC-NAME-\x01", 'oric-control-name.tap', 'non-printable')
    ) as $invalidOricName) {
        list($name, $filename, $description) = $invalidOricName;
        $result = $run(array($oricInput, '-m', 'ATMOS', '-n', $name, '-o', $filename), $work);
        $check(
            $result['status'] === 2 && !file_exists($work . DIRECTORY_SEPARATOR . $filename),
            'Oric rejects a ' . $description . ' name before creating output'
        );
    }
    $oricAlias = $run(array($oricInput, '-m', 'Oric', '-o', 'oric-alias.tap'), $work);
    $check($oricAlias['status'] === 0, 'Oric shorthand selects the Oric-1 BASIC profile');
    $oricRaw = $run(array($oricInput, '-m', 'ATMOS', '-r', '-o', 'oric-raw.bin'), $work);
    $check($oricRaw['status'] === 0, 'Oric Atmos supports raw tokenized program output');
    $oricRawBytes = is_file($work . DIRECTORY_SEPARATOR . 'oric-raw.bin')
        ? file_get_contents($work . DIRECTORY_SEPARATOR . 'oric-raw.bin')
        : '';
    $check($oricRawBytes === $oricProgram, 'raw Oric output contains the complete headerless tokenized program');
    $oricAtmosCommands = $writeFixture('oric-atmos-commands.bas', "10 STORE A,\"DATA\"\n20 RECALL A,\"DATA\"\n");
    $result = $run(array($oricAtmosCommands, '-m', 'ATMOS', '-r', '-o', 'atmos-commands.bin'), $work);
    $check($result['status'] === 0, 'Atmos BASIC accepts its STORE and RECALL commands');
    $atmosCommands = is_file($work . DIRECTORY_SEPARATOR . 'atmos-commands.bin')
        ? file_get_contents($work . DIRECTORY_SEPARATOR . 'atmos-commands.bin')
        : '';
    $check(strpos($atmosCommands, "\x82 A,\"DATA\"") !== false
        && strpos($atmosCommands, "\x83 A,\"DATA\"") !== false,
        'Atmos emits the model-specific STORE and RECALL tokens');
    $result = $run(array($oricAtmosCommands, '-m', 'ORIC1', '-o', 'oric1-atmos-only.tap'), $work);
    $check($result['status'] === 2, 'Oric-1 rejects Atmos-only STORE and RECALL commands');
    $check(strpos($result['output'], 'does not support STORE') !== false,
        'Oric-1 reports the BASIC version needed by Atmos-only commands');
    foreach (array(
        array('-p'),
        array('-z'),
        array('-3'),
        array('-a', '10')
    ) as $oricConflict) {
        $result = $run(array_merge(array($oricInput, '-m', 'ATMOS', '-o', 'oric-invalid-option.tap'), $oricConflict), $work);
        $check($result['status'] === 2
            && !file_exists($work . DIRECTORY_SEPARATOR . 'oric-invalid-option.tap'),
            'Oric rejects incompatible output option ' . implode(' ', $oricConflict));
    }

    $lineListInput = $writeFixture('bbc-line-list.bas', "10 ON X GOTO 100,200\n");
    $result = $run(array($lineListInput, '-m', 'BBCMICRO', '-o', 'bbc-line-list.bbc'), $work);
    $check($result['status'] === 0, 'BBC BASIC converts comma-separated GOTO targets');
    $lineListProgram = is_file($work . DIRECTORY_SEPARATOR . 'bbc-line-list.bbc')
        ? file_get_contents($work . DIRECTORY_SEPARATOR . 'bbc-line-list.bbc')
        : '';
    $check(
        strpos($lineListProgram, "\xEE X \xE5 \x8D\x44\x64\x40,\x8D\x64\x48\x40") !== false,
        'BBC BASIC packs every target in an ON GOTO list'
    );

    $pseudoInput = $writeFixture('bbc-pseudo-vars.bas', "10 TIME=0:PRINT TIME\n");
    $result = $run(array($pseudoInput, '-m', 'BBCMICRO', '-o', 'bbc-pseudo-vars.bbc'), $work);
    $check($result['status'] === 0, 'BBC BASIC converts statement and function pseudo-variables');
    $pseudoProgram = is_file($work . DIRECTORY_SEPARATOR . 'bbc-pseudo-vars.bbc')
        ? file_get_contents($work . DIRECTORY_SEPARATOR . 'bbc-pseudo-vars.bbc')
        : '';
    $check(strpos($pseudoProgram, "\xD1=0:\xF1 \x91") !== false, 'BBC TIME uses statement and expression tokens correctly');

    $editInput = $writeFixture('bbc-edit.bas', "10 EDIT\n");
    $result = $run(array($editInput, '-m', 'BBCMASTER', '-o', 'master-edit.bbc'), $work);
    $check($result['status'] === 0, 'BBC BASIC IV accepts its EDIT keyword');
    $masterEdit = is_file($work . DIRECTORY_SEPARATOR . 'master-edit.bbc')
        ? file_get_contents($work . DIRECTORY_SEPARATOR . 'master-edit.bbc')
        : '';
    $check($masterEdit === "\x0D\x00\x0A\x05\xCE\x0D\xFF", 'BBC Master emits the BASIC IV EDIT token');

    $abbreviationInput = $writeFixture('bbc-abbreviation.bas', "10 p. \"hi\"\n");
    $result = $run(array($abbreviationInput, '-m', 'BBCMICRO', '-o', 'bbc-abbreviation'), $work);
    $check($result['status'] === 0, 'BBC BASIC accepts a dot-abbreviated keyword');
    $abbreviation = is_file($work . DIRECTORY_SEPARATOR . 'bbc-abbreviation.bbc')
        ? file_get_contents($work . DIRECTORY_SEPARATOR . 'bbc-abbreviation.bbc')
        : '';
    $check(strpos($abbreviation, "\xF1") !== false, 'BBC P. abbreviation resolves to PRINT');

    $largeSource = '';
    for ($lineNumber = 10; $lineNumber <= 60; $lineNumber += 10)
        $largeSource .= $lineNumber . ' REM ' . str_repeat('X', 45) . "\n";
    $largeInput = $writeFixture('bbc-multiblock.bas', $largeSource);
    $result = $run(array($largeInput, '-m', 'ELECTRON', '-o', 'bbc-multiblock.bbc'), $work);
    $check($result['status'] === 0, 'BBC tape output splits long programs into blocks');
    $multiUef = $readUef('bbc-multiblock.uef');
    $multiBlocks = array_values(array_filter($multiUef['chunks'], function ($chunk) {
        return $chunk['id'] === 0x0100;
    }));
    $check(count($multiBlocks) === 2, 'large BBC program is split into two cassette blocks');
    if (count($multiBlocks) === 2) {
        $firstBlock = $inspectBbcBlock($multiBlocks[0]['data']);
        $secondBlock = $inspectBbcBlock($multiBlocks[1]['data']);
        $check($firstBlock['valid'] && $secondBlock['valid'], 'multi-block cassette CRCs are valid');
        $check($firstBlock['block'] === 0 && $secondBlock['block'] === 1, 'cassette blocks are numbered in order');
        $check($firstBlock['length'] === 256 && $secondBlock['length'] <= 256, 'cassette data blocks respect the 256-byte limit');
        $check($firstBlock['load'] === 0xFFFF0E00 && $secondBlock['load'] === 0xFFFF0F00, 'each cassette block advances its load address');
        $check($firstBlock['flag'] === 0 && $secondBlock['flag'] === 0x80, 'only the final cassette block has the last-block flag');
    }

    $tooLongBbcInput = $writeFixture('bbc-long-line.bas', "10 REM " . str_repeat('X', 250) . "\n");
    $result = $run(array($tooLongBbcInput, '-m', 'BBCMICRO', '-o', 'bbc-long-line.bbc'), $work);
    $check($result['status'] === 2, 'BBC BASIC rejects lines beyond the 255-byte record limit');
    $check(strpos($result['output'], 'maximum 255 bytes') !== false, 'overlong BBC line reports the record limit');

    $unicodeBbcInput = $writeFixture('bbc-unicode.bas', "10 PRINT \"café\"\n");
    $result = $run(array($unicodeBbcInput, '-m', 'BBCMICRO', '-o', 'bbc-unicode.bbc'), $work);
    $check($result['status'] === 2, 'BBC BASIC rejects non-ASCII source characters');

    $result = $run(array($input, '-m', 'C64', '-d', '-o', 'disk.prg'), $work);
    $check($result['status'] === 0, 'C64 D64 conversion succeeds');
    $disk = $checkFileHash('disk.d64', '0a4392033034e70ed7748b1f75cb64525232bd46e58d5e794d2f1b5af64ef0bb');
    if ($disk !== '') {
        $checkD64Bam($disk, 'D64');
        $bamOffset = 91392;
        $directoryOffset = 91648;
        $programOffset = 86016;
        $check(strlen($disk) === 174848, 'D64 image has the standard 35-track size');
        $check(substr($disk, $bamOffset + 2, 1) === "\x41", 'D64 contains a valid BAM sector marker');
        $check(substr($disk, $directoryOffset + 2, 1) === "\x82", 'D64 directory contains a PRG entry');
        $check(substr($disk, $directoryOffset + 5, 4) === 'DISK', 'D64 directory uses the output file name');
        $check(substr($disk, $programOffset + 2, strlen($prg)) === $prg, 'D64 file data contains the generated PRG');
    }

    $multiSectorSource = '';
    for ($lineNumber = 10; $lineNumber <= 270; $lineNumber += 10) {
        $multiSectorSource .= $lineNumber . ' REM ' . str_repeat('X', 230) . "\n";
    }
    $multiSectorInput = $writeFixture('c64-multi-sector.bas', $multiSectorSource);
    $result = $run(array($multiSectorInput, '-m', 'C64', '-o', 'multi-sector.prg'), $work);
    $check($result['status'] === 0, 'large C64 source converts to a PRG for D64 verification');
    $multiSectorPrgPath = $work . DIRECTORY_SEPARATOR . 'multi-sector.prg';
    $multiSectorPrg = is_file($multiSectorPrgPath) ? file_get_contents($multiSectorPrgPath) : '';
    $check(strlen($multiSectorPrg) > 21 * 254, 'generated C64 PRG needs more than 21 D64 data sectors');
    $result = $run(array($multiSectorInput, '-m', 'C64', '-d', '-o', 'multi-sector.prg'), $work);
    $check($result['status'] === 0, 'large C64 program converts to a multi-sector D64 image');
    $multiSectorDiskPath = $work . DIRECTORY_SEPARATOR . 'multi-sector.d64';
    $multiSectorDisk = is_file($multiSectorDiskPath) ? file_get_contents($multiSectorDiskPath) : '';
    $check(strlen($multiSectorDisk) === 174848, 'multi-sector D64 has the standard 35-track size');
    $checkD64Bam($multiSectorDisk, 'Multi-sector D64');
    if ($multiSectorDisk !== '' && $multiSectorPrg !== '') {
        $d64SectorsInTrack = function ($track) {
            if ($track <= 17) return 21;
            if ($track <= 24) return 19;
            if ($track <= 30) return 18;
            return 17;
        };
        $d64SectorOffset = function ($track, $sector) use ($d64SectorsInTrack) {
            $precedingSectors = 0;
            for ($currentTrack = 1; $currentTrack < $track; $currentTrack++) {
                $precedingSectors += $d64SectorsInTrack($currentTrack);
            }
            return ($precedingSectors + $sector) * 256;
        };
        $directoryEntry = substr($multiSectorDisk, $d64SectorOffset(18, 1) + 2, 30);
        $expectedBlocks = (int)ceil(strlen($multiSectorPrg) / 254);
        $directoryBlocks = unpack('vvalue', substr($directoryEntry, 28, 2));
        $check(
            ord($directoryEntry[0]) === 0x82
                && ord($directoryEntry[1]) === 17
                && $directoryBlocks['value'] === $expectedBlocks,
            'D64 directory entry identifies the linked PRG and records its sector count'
        );
        $track = ord($directoryEntry[1]);
        $sector = ord($directoryEntry[2]);
        $seenSectors = array();
        $recoveredPrg = '';
        $chainValid = true;
        $trackTransition = false;
        $previousTrack = null;
        while ($track !== 0 && count($seenSectors) <= $expectedBlocks) {
            $sectorCount = $d64SectorsInTrack($track);
            $chainValid = $chainValid && $track >= 1 && $track <= 35 && $sector < $sectorCount;
            $key = $track . ':' . $sector;
            $chainValid = $chainValid && !isset($seenSectors[$key]);
            if (isset($seenSectors[$key]) || $track < 1 || $track > 35 || $sector >= $sectorCount) {
                break;
            }
            $seenSectors[$key] = true;
            if ($previousTrack !== null && $track !== $previousTrack) {
                $trackTransition = $trackTransition || ($previousTrack === 17 && $track === 16);
            }
            $previousTrack = $track;
            $offset = $d64SectorOffset($track, $sector);
            $nextTrack = ord($multiSectorDisk[$offset]);
            $nextSector = ord($multiSectorDisk[$offset + 1]);
            if ($nextTrack === 0) {
                $lastByteIndex = $nextSector;
                $chainValid = $chainValid && $lastByteIndex >= 1 && $lastByteIndex <= 255;
                $recoveredPrg .= substr($multiSectorDisk, $offset + 2, max(0, $lastByteIndex - 1));
            } else {
                $chainValid = $chainValid && $nextSector < $d64SectorsInTrack($nextTrack);
                $recoveredPrg .= substr($multiSectorDisk, $offset + 2, 254);
            }
            $track = $nextTrack;
            $sector = $nextSector;
        }
        $check(
            $chainValid && count($seenSectors) === $expectedBlocks,
            'D64 sector links form a valid, unique chain with the directory block count'
        );
        $check($trackTransition, 'D64 file chain crosses from track 17 to track 16');
        $check($recoveredPrg === $multiSectorPrg, 'D64 sector data reconstructs the complete generated PRG');
    }

    $oversizedC64Source = '';
    for ($lineNumber = 10; $lineNumber <= 3000; $lineNumber += 10) {
        $oversizedC64Source .= $lineNumber . ' REM ' . str_repeat('X', 245) . "\n";
    }
    $oversizedC64Input = $writeFixture('c64-too-large.bas', $oversizedC64Source);
    $result = $run(array($oversizedC64Input, '-m', 'C64', '-d', '-o', 'too-large.prg'), $work);
    $check($result['status'] === 2, 'C64 D64 conversion rejects a program beyond the addressable PRG size');
    $check(strpos($result['output'], 'program is too big for the C64') !== false,
        'oversized C64 program failure explains the address-space limit');
    $check(!file_exists($work . DIRECTORY_SEPARATOR . 'too-large.d64'),
        'oversized C64 program does not leave a misleading D64 image');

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

    if (!copy($converter, $work . DIRECTORY_SEPARATOR . 'batoco.php')
        || !copy($root . DIRECTORY_SEPARATOR . 'bbc-basic.php', $work . DIRECTORY_SEPARATOR . 'bbc-basic.php')
        || !copy($root . DIRECTORY_SEPARATOR . 'cpc-basic.php', $work . DIRECTORY_SEPARATOR . 'cpc-basic.php')
        || !copy($root . DIRECTORY_SEPARATOR . 'msx-basic.php', $work . DIRECTORY_SEPARATOR . 'msx-basic.php')
        || !copy($root . DIRECTORY_SEPARATOR . 'atari-basic.php', $work . DIRECTORY_SEPARATOR . 'atari-basic.php')
        || !copy($root . DIRECTORY_SEPARATOR . 'oric-basic.php', $work . DIRECTORY_SEPARATOR . 'oric-basic.php')
        || !copy($root . DIRECTORY_SEPARATOR . 'acorn-atom-basic.php', $work . DIRECTORY_SEPARATOR . 'acorn-atom-basic.php')
        || !copy($root . DIRECTORY_SEPARATOR . 'apple1-basic.php', $work . DIRECTORY_SEPARATOR . 'apple1-basic.php')
        || !copy($root . DIRECTORY_SEPARATOR . 'apple2-basic.php', $work . DIRECTORY_SEPARATOR . 'apple2-basic.php')
        || !copy($root . DIRECTORY_SEPARATOR . 'apple2-dos33.php', $work . DIRECTORY_SEPARATOR . 'apple2-dos33.php')
        || !copy($root . DIRECTORY_SEPARATOR . 'apple2-prodos.php', $work . DIRECTORY_SEPARATOR . 'apple2-prodos.php')
        || !copy($root . DIRECTORY_SEPARATOR . 'apple2-applesoft.php', $work . DIRECTORY_SEPARATOR . 'apple2-applesoft.php')
        || !copy($root . DIRECTORY_SEPARATOR . 'sam-basic.php', $work . DIRECTORY_SEPARATOR . 'sam-basic.php')
        || !copy($root . DIRECTORY_SEPARATOR . 'trs80-basic.php', $work . DIRECTORY_SEPARATOR . 'trs80-basic.php')
        || !copy($root . DIRECTORY_SEPARATOR . 'coco-dragon-basic.php', $work . DIRECTORY_SEPARATOR . 'coco-dragon-basic.php')) {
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

    $response = $httpGet('input=sample.bas&m=NEXT&t=on&o=web-next.bas');
    $check(
        $response['status'] === 200
            && strpos($response['body'], 'OK: wrote web-next.tap') !== false
            && is_file($work . DIRECTORY_SEPARATOR . 'web-next.tap')
            && !is_file($work . DIRECTORY_SEPARATOR . 'web-next.bas'),
        'web mode selects NEXT TAP output and changes the requested extension'
    );
    $response = $httpGet('input=sample.bas&m=NEXT&w=on&o=web-next-wav.wav');
    $check(
        $response['status'] === 400
            && strpos($response['body'], 'compatibility has not been verified') !== false
            && !is_file($work . DIRECTORY_SEPARATOR . 'web-next-wav.wav'),
        'web mode rejects unverified NEXT WAV output without creating a file'
    );

    $response = $httpGet('input=sample.bas&m=APPLE1&ap=WOZ&o=web-apple.bas');
    $check(
        $response['status'] === 200
            && strpos($response['body'], 'OK: wrote web-apple.bas') !== false
            && strpos($response['body'], 'OK: wrote web-apple.wav') !== false,
        'web mode reports both Apple I output files'
    );
    $webAppleWorkspace = is_file($work . DIRECTORY_SEPARATOR . 'web-apple.bas')
        ? file_get_contents($work . DIRECTORY_SEPARATOR . 'web-apple.bas')
        : '';
    $check(
        strlen($webAppleWorkspace) === 2048
            && is_file($work . DIRECTORY_SEPARATOR . 'web-apple.wav'),
        'web mode writes the selected WOZ workspace and ACI WAV'
    );
    $response = $httpGet('input=sample.bas&m=APPLE2PLUS&o=web-apple2.bas');
    $check(
        $response['status'] === 200
            && strpos($response['body'], 'OK: wrote web-apple2.bas') !== false
            && strpos($response['body'], 'OK: wrote web-apple2.wav') !== false
            && strpos($response['body'], 'OK: wrote web-apple2.dsk') !== false,
        'web mode reports Apple II Plus Applesoft output files'
    );
    $check(
        is_file($work . DIRECTORY_SEPARATOR . 'web-apple2.bas')
            && is_file($work . DIRECTORY_SEPARATOR . 'web-apple2.wav')
            && filesize($work . DIRECTORY_SEPARATOR . 'web-apple2.dsk') === 35 * 16 * 256,
        'web mode writes Apple II Applesoft, WAV, and DOS 3.3 disk outputs'
    );
    $response = $httpGet('input=sample.bas&m=APPLE2C&o=web-apple2c.bas');
    $check(
        $response['status'] === 200
            && strpos($response['body'], 'OK: wrote web-apple2c.bas') !== false
            && strpos($response['body'], 'OK: wrote web-apple2c.dsk') !== false
            && strpos($response['body'], 'OK: wrote web-apple2c.wav') === false,
        'web mode omits unavailable Apple IIc cassette output'
    );
    $check(
        is_file($work . DIRECTORY_SEPARATOR . 'web-apple2c.bas')
            && !is_file($work . DIRECTORY_SEPARATOR . 'web-apple2c.wav')
            && filesize($work . DIRECTORY_SEPARATOR . 'web-apple2c.dsk') === 35 * 16 * 256,
        'web mode writes Apple IIc Applesoft and DOS 3.3 disk outputs only'
    );
    $response = $httpGet('input=sample.bas&m=APPLE2GS&o=web-apple2gs.bas');
    $check(
        $response['status'] === 200
            && strpos($response['body'], 'OK: wrote web-apple2gs.bas') !== false
            && strpos($response['body'], 'OK: wrote web-apple2gs.dsk') !== false
            && strpos($response['body'], 'OK: wrote web-apple2gs.wav') === false,
        'web mode reports Apple IIgs Applesoft and DOS 3.3 outputs without cassette WAV'
    );
    $check(
        is_file($work . DIRECTORY_SEPARATOR . 'web-apple2gs.bas')
            && !is_file($work . DIRECTORY_SEPARATOR . 'web-apple2gs.wav')
            && filesize($work . DIRECTORY_SEPARATOR . 'web-apple2gs.dsk') === 35 * 16 * 256,
        'web mode writes Apple IIgs Applesoft and DOS 3.3 disk outputs only'
    );
    $response = $httpGet('input=sample.bas&m=APPLE2GS&o=web-apple2gs.po');
    $check(
        $response['status'] === 200
            && strpos($response['body'], 'OK: wrote web-apple2gs.bas') !== false
            && strpos($response['body'], 'OK: wrote web-apple2gs.po') !== false
            && strpos($response['body'], 'OK: wrote web-apple2gs.dsk') === false
            && filesize($work . DIRECTORY_SEPARATOR . 'web-apple2gs.po') === 280 * 512,
        'web mode selects ProDOS output for Apple IIgs from the .po extension'
    );
    $response = $httpGet('input=sample.bas&m=APPLE1&ap=UNKNOWN&o=web-apple-unknown.bas');
    $check(
        $response['status'] === 400
            && strpos($response['body'], "Unknown Apple I BASIC profile 'UNKNOWN'. Supported profile: WOZ.") !== false
            && !file_exists($work . DIRECTORY_SEPARATOR . 'web-apple-unknown.bas')
            && !file_exists($work . DIRECTORY_SEPARATOR . 'web-apple-unknown.wav'),
        'web mode rejects unknown Apple I profiles before creating outputs'
    );

    $response = $httpGet('input=sample.bas&m=PLUS4&o=web-plus4.prg');
    $check($response['status'] === 200, 'web mode accepts a Plus/4 machine profile');
    $check(strpos($response['body'], 'OK: wrote web-plus4.prg') !== false, 'web mode reports its Plus/4 output');
    $webPlus4Path = $work . DIRECTORY_SEPARATOR . 'web-plus4.prg';
    $webPlus4 = is_file($webPlus4Path) ? file_get_contents($webPlus4Path) : '';
    $check(substr($webPlus4, 0, 2) === "\x01\x10", 'web mode writes the Plus/4 BASIC load address');

    $response = $httpGet('input=sample.bas&m=BBCMODELA&o=web-bbc-model-a.bbc');
    $check($response['status'] === 200, 'web mode accepts BBC Model A with BASIC I');
    $check(
        strpos($response['body'], 'OK: wrote web-bbc-model-a.bbc') !== false
            && strpos($response['body'], 'OK: wrote web-bbc-model-a.uef') !== false,
        'web mode reports both BBC Model A output files'
    );
    $check(
        is_file($work . DIRECTORY_SEPARATOR . 'web-bbc-model-a.bbc')
            && is_file($work . DIRECTORY_SEPARATOR . 'web-bbc-model-a.uef'),
        'web mode writes both BBC Model A output formats'
    );

    $response = $httpGet('input=sample.bas&m=BBCMASTER&o=web-bbc.bbc');
    $check($response['status'] === 200, 'web mode accepts the BBC Master profile');
    $check(
        strpos($response['body'], 'OK: wrote web-bbc.bbc') !== false
            && strpos($response['body'], 'OK: wrote web-bbc.uef') !== false,
        'web mode reports both BBC output files'
    );
    $check(is_file($work . DIRECTORY_SEPARATOR . 'web-bbc.bbc') && is_file($work . DIRECTORY_SEPARATOR . 'web-bbc.uef'), 'web mode writes both BBC output formats');

    $response = $httpGet('input=sample.bas&m=MSX2&o=web-msx.cas');
    $check(
        $response['status'] === 200
            && strpos($response['body'], 'OK: wrote web-msx.bas') !== false
            && strpos($response['body'], 'OK: wrote web-msx.cas') !== false,
        'web mode accepts MSX2 and reports both generated files'
    );
    $check(
        is_file($work . DIRECTORY_SEPARATOR . 'web-msx.bas')
            && is_file($work . DIRECTORY_SEPARATOR . 'web-msx.cas'),
        'web mode writes both MSX output formats'
    );

    $response = $httpGet('input=sample.bas&m=ATARIBASICB&o=web-atari.cas');
    $check(
        $response['status'] === 200
            && strpos($response['body'], 'OK: wrote web-atari.bas') !== false
            && strpos($response['body'], 'OK: wrote web-atari.cas') !== false,
        'web mode accepts Atari BASIC and reports both generated files'
    );
    $check(
        is_file($work . DIRECTORY_SEPARATOR . 'web-atari.bas')
            && is_file($work . DIRECTORY_SEPARATOR . 'web-atari.cas'),
        'web mode writes both Atari output formats'
    );
    $response = $httpGet('input=sample.bas&m=ATMOS&o=web-oric.tap');
    $check(
        $response['status'] === 200 && strpos($response['body'], 'OK: wrote web-oric.tap') !== false,
        'web mode accepts and reports the Oric Atmos TAP output'
    );
    $check(
        is_file($work . DIRECTORY_SEPARATOR . 'web-oric.tap')
            && substr(file_get_contents($work . DIRECTORY_SEPARATOR . 'web-oric.tap'), 0, 4) === "\x16\x16\x16\x24",
        'web mode writes an Oric TAP file with its native leader and sync marker'
    );
    $response = $httpGet('input=sample.bas&m=ACORNATOM&n=ATOM-WEB-LONG&o=web-atom.bin');
    $check(
        $response['status'] === 200
            && strpos($response['body'], 'OK: wrote web-atom.bin') !== false
            && strpos($response['body'], 'OK: wrote web-atom.uef') !== false,
        'web mode accepts Atom and reports both output files'
    );
    $webAtomUef = $readUef('web-atom.uef');
    $webAtomChunks = array_values(array_filter($webAtomUef['chunks'], function ($chunk) {
        return $chunk['id'] === 0x0104;
    }));
    $webAtomHeader = isset($webAtomChunks[0]) ? substr($webAtomChunks[0]['data'], 3) : '';
    $webAtomNameEnd = $webAtomHeader === '' ? false : strpos($webAtomHeader, "\x0D", 4);
    $webAtomName = $webAtomNameEnd === false
        ? ''
        : substr($webAtomHeader, 4, $webAtomNameEnd - 4);
    $check(
        is_file($work . DIRECTORY_SEPARATOR . 'web-atom.bin')
            && is_file($work . DIRECTORY_SEPARATOR . 'web-atom.uef')
            && $webAtomName === 'ATOM-WEB-LONG',
        'web mode writes both Atom formats and keeps the full 13-character tape name'
    );
    $response = $httpGet('input=sample.bas&m=SAM&n=WEBTEST&o=web-sam.tap');
    $check(
        $response['status'] === 200
            && strpos($response['body'], 'OK: wrote web-sam.tap') !== false
            && strpos($response['body'], 'OK: wrote web-sam.dsk') !== false,
        'web mode reports both SAM Coupé output files'
    );
    $check(
        is_file($work . DIRECTORY_SEPARATOR . 'web-sam.tap')
            && filesize($work . DIRECTORY_SEPARATOR . 'web-sam.dsk') === 819200,
        'web mode writes SAM cassette and SAMDOS data disk images'
    );
    $response = $httpGet('input=sample.bas&m=TRS80&n=Z&o=web-trs80.cas');
    $check(
        $response['status'] === 200
            && strpos($response['body'], 'OK: wrote web-trs80.bas') !== false
            && strpos($response['body'], 'OK: wrote web-trs80.cas') !== false
            && strpos($response['body'], 'OK: wrote web-trs80.wav') !== false,
        'web mode reports all three TRS-80 output files'
    );
    $check(
        is_file($work . DIRECTORY_SEPARATOR . 'web-trs80.bas')
            && is_file($work . DIRECTORY_SEPARATOR . 'web-trs80.cas')
            && is_file($work . DIRECTORY_SEPARATOR . 'web-trs80.wav'),
        'web mode writes editable, tokenized, and audio TRS-80 outputs'
    );
    foreach (array('COCO2', 'DRAGON64') as $machine) {
        $base = 'web-'.strtolower($machine);
        $response = $httpGet('input=sample.bas&m='.$machine.'&o='.$base.'.cas');
        $check(
            $response['status'] === 200
                && strpos($response['body'], 'OK: wrote '.$base.'.bas') !== false
                && strpos($response['body'], 'OK: wrote '.$base.'.cas') !== false
                && strpos($response['body'], 'OK: wrote '.$base.'.wav') !== false,
            'web mode reports all three '.$machine.' output files'
        );
        $check(
            is_file($work.'/'.$base.'.bas')
                && substr(file_get_contents($work.'/'.$base.'.cas'), 0, 4) === "\x55\x55\x55\x55"
                && substr(file_get_contents($work.'/'.$base.'.wav'), 0, 4) === 'RIFF',
            'web mode creates all '.$machine.' output formats'
        );
    }
    $response = $httpGet('input=sample.bas&m=ATARI800XL&o=bad-atari.bas');
    $check(
        $response['status'] === 400
            && strpos($response['body'], 'choose ATARI800XLB or ATARI800XLC') !== false
            && !file_exists($work . DIRECTORY_SEPARATOR . 'bad-atari.bas')
            && !file_exists($work . DIRECTORY_SEPARATOR . 'bad-atari.cas'),
        'web mode rejects ambiguous Atari 800XL revisions before writing files'
    );

    $response = $httpGet('input=sample.bas&m=CPC6128&o=web-cpc.bas');
    $check($response['status'] === 200, 'web mode accepts a CPC 6128 profile');
    $check(strpos($response['body'], 'OK: wrote web-cpc.bas') !== false, 'web mode reports its CPC BASIC output');
    $webCpc = is_file($work . DIRECTORY_SEPARATOR . 'web-cpc.bas')
        ? file_get_contents($work . DIRECTORY_SEPARATOR . 'web-cpc.bas')
        : '';
    $check(substr($webCpc, 0, 9) === "\0WEB-CPC ", 'web mode writes a CPC file with its AMSDOS filename');
    $response = $httpGet('input=sample.bas&m=CPC6128&dsk=on&o=web-disk.dsk');
    $check($response['status'] === 200 && strpos($response['body'], 'OK: wrote web-disk.dsk') !== false, 'web mode supports and reports opt-in CPC DSK output');
    $webDisk = file_get_contents($work.DIRECTORY_SEPARATOR.'web-disk.dsk');
    $check(strlen($webDisk) === 194816 && substr($webDisk, 513, 11) === 'WEB-DISKBAS', 'web mode writes a CPC disk with its internal BASIC filename');
    $response = $httpGet('input=sample.bas&m=CPC6128&dsk=on&r=on&o=bad-web.dsk');
    $check($response['status'] === 400 && !file_exists($work.DIRECTORY_SEPARATOR.'bad-web.dsk'), 'web mode rejects DSK/raw combinations without output');
    $response = $httpGet('input=sample.bas&m=CPC464&cdt=on&o=web-tape.bas');
    $check($response['status'] === 200 && strpos($response['body'], 'OK: wrote web-tape.cdt') !== false,
        'web mode accepts and reports CPC cassette output');
    $check(substr(file_get_contents($work.'/web-tape.cdt'), 0, 10) === "ZXTape!\x1A\x01\x14", 'web mode writes a CDT image');
    foreach (array('r=on', 'dsk=on', 'd=on', 'z=on', 'w=on', '3=on', 'dn=LABEL') as $conflict) {
        $response = $httpGet('input=sample.bas&m=CPC464&cdt=on&'.$conflict.'&o=bad-tape.cdt');
        $check($response['status'] === 400 && !file_exists($work.'/bad-tape.cdt'), 'web mode rejects CDT conflict '.$conflict);
    }
    $response = $httpGet('input=sample.bas&m=C64&cdt=on&o=bad-tape.cdt');
    $check($response['status'] === 400 && !file_exists($work.'/bad-tape.cdt'), 'web mode rejects non-CPC cassette output');

    $response = $httpGet('input=sample.bas&m=CPC464&w=on&wr=48000&wi=on&o=web-audio.bas');
    $check($response['status'] === 200 && strpos($response['body'], 'OK: wrote web-audio.wav') !== false,
        'web mode accepts and reports CPC WAV output with rate and inversion');
    $webAudio = file_get_contents($work.'/web-audio.wav');
    $check(substr($webAudio, 0, 4) === 'RIFF' && unpack('Vrate', substr($webAudio, 24, 4))['rate'] === 48000
        && ord($webAudio[44 + 96000]) === 0 && !file_exists($work.'/web-audio.bas'),
        'web mode creates only the requested inverted 48000 Hz CPC WAV');
    foreach (array('r=on', '3=on', 'z=on', 'cdt=on', 'dsk=on', 'd=on', 'dn=LABEL', 'wr=7999', 'wr=192001') as $conflict) {
        $response = $httpGet('input=sample.bas&m=CPC464&w=on&'.$conflict.'&o=bad-audio.wav');
        $check($response['status'] === 400 && !file_exists($work.'/bad-audio.wav'),
            'web mode rejects CPC WAV conflict '.$conflict);
    }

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
