<?php

// Acorn Atom BASIC memory files and 300-baud UEF cassette images.

function isAcornAtomMachine($machineType)
{
    return strtoupper($machineType) === "ACORNATOM";
}

function acornAtomMachineProfile($machineType)
{
    if(!isAcornAtomMachine($machineType))
        Error("No Acorn Atom BASIC profile is defined for ".$machineType.".");

    return array(
        "name" => "Acorn Atom",
        "basic" => "Atom BASIC",
        "machineHint" => 0x04,
        "loadAddress" => 0x2900,
        "execAddress" => 0xC2B2,
        "memoryLimit" => 0x8000
    );
}

function acornAtomEncodeProgram($basicLines, $profile)
{
    $program = "";
    $lastLineNumber = 0;

    foreach($basicLines as $index => $line)
    {
        $line = rtrim($line, " \t\r\n");
        if(trim($line) === "")
            continue;
        if(!preg_match('/^\s*(\d+)\s*(.*)$/s', $line, $match))
            Error("Acorn Atom BASIC line ".($index + 1)." must start with a line number.");

        $lineNumber = (int)$match[1];
        if($lineNumber < 1 || $lineNumber > 32767)
            Error("Acorn Atom BASIC line numbers must be in the range 1 to 32767.");
        if($lineNumber <= $lastLineNumber)
            Error("Acorn Atom BASIC line ".$lineNumber." must be greater than the previous line number.");

        $source = str_replace("\t", " ", $match[2]);
        if(trim($source) === "")
            continue;
        if(preg_match('/[^\x20-\x7E]/', $source))
            Error("Acorn Atom BASIC line ".$lineNumber." contains a non-ASCII character. Use printable 7-bit ASCII text.");
        if(strpos($source, "\x0D") !== false)
            Error("Acorn Atom BASIC line ".$lineNumber." cannot contain a carriage return.");

        // Atom stores numbered lines as CR, a big-endian line number, and plain
        // ASCII source. BASIC keywords are not represented by token bytes.
        $program .= "\x0D".chr(($lineNumber >> 8) & 0xFF).chr($lineNumber & 0xFF).$source;
        $lastLineNumber = $lineNumber;
    }

    if($program === "")
        Error("Acorn Atom BASIC needs at least one numbered program line.");

    $program .= "\x0D\xFF";
    if(strlen($program) > $profile["memoryLimit"] - $profile["loadAddress"])
        Error("Acorn Atom BASIC output is too large to fit below the screen memory at $8000.");

    return $program;
}

function acornAtomTapeName($candidate, $explicit)
{
    if(!$explicit)
    {
        $candidate = preg_replace('/[^A-Za-z0-9 _-]/', '', $candidate);
        $candidate = substr(trim($candidate), 0, 13);
        return $candidate === "" ? "PROGRAM" : $candidate;
    }

    if($candidate === "" || strlen($candidate) > 13 || preg_match('/[^\x20-\x7E]/', $candidate))
        Error("Acorn Atom cassette names must contain 1 to 13 printable ASCII characters.");

    return $candidate;
}

function acornAtomUefChunk($id, $data)
{
    return pack('vV', $id, strlen($data)).$data;
}

function acornAtomUefCarrier($seconds)
{
    // UEF carrier durations are counted in cycles of 1/(2 * base frequency).
    $cycles = (int)round($seconds * 1201 * 2);
    return acornAtomUefChunk(0x0110, pack('v', $cycles));
}

function acornAtomUefData($data)
{
    // Atom cassette bytes use 8 data bits, no parity, one stop bit, plus
    // the format's extra short wave after each byte.
    return acornAtomUefChunk(0x0104, "\x08N\xFF".$data);
}

function acornAtomBuildUef($program, $profile, $filename)
{
    $uef = "UEF File!\0\x0A\x00";
    $uef .= acornAtomUefChunk(0x0000, "BATOCO PHP ".VERSION_NUMBER."\0");
    $uef .= acornAtomUefChunk(0x0005, chr($profile["machineHint"]));
    $uef .= acornAtomUefChunk(0x0117, pack('v', 300));
    $uef .= acornAtomUefChunk(0x0115, pack('v', 180));
    $uef .= acornAtomUefChunk(0x0113, pack('g', 1201.0));

    $blocks = str_split($program, 256);
    $blockCount = count($blocks);
    foreach($blocks as $index => $data)
    {
        $isLast = $index === $blockCount - 1;
        $flags = 0x40 | ($isLast ? 0 : 0x80) | ($index === 0 ? 0 : 0x20);
        $loadAddress = $profile["loadAddress"] + $index * 256;
        $header = str_repeat("\x2A", 4).$filename."\x0D".chr($flags)
            .pack('n', $index).chr(strlen($data) - 1)
            .pack('n2', $profile["execAddress"], $loadAddress);

        $uef .= acornAtomUefCarrier($index === 0 ? 4.0 : 2.0);
        $uef .= acornAtomUefData($header);
        $uef .= acornAtomUefCarrier(0.5);
        $uef .= acornAtomUefData($data);
        $checksum = array_sum(unpack('C*', $header.$data)) & 0xFF;
        $uef .= acornAtomUefData(chr($checksum));
        $uef .= acornAtomUefChunk(0x0116, pack('g', 2.0));
    }

    return $uef;
}

function writeAcornAtomOutputs($basicLines, &$parseOptions)
{
    if(count($parseOptions->varSpecs) > 0)
        Error("#!basic-vars:, #!basic-dim: and #!basic-array: are not supported for Acorn Atom BASIC output.");
    if($parseOptions->outputRawFileMode || $parseOptions->outputPlus3DOSFileMode)
        Error("Acorn Atom output always creates both a raw BASIC .bin file and a UEF cassette image; -r and -3 are not available.");
    if($parseOptions->outputTZX || $parseOptions->outputWav || $parseOptions->outputD64
        || $parseOptions->outputDsk || $parseOptions->outputCdt)
        Error("Acorn Atom output creates UEF cassette images; TZX, WAV, and disk formats are not available.");
    if($parseOptions->parseREM)
        Error("The -f option is not available for Acorn Atom BASIC output; REM text is preserved literally.");
    if($parseOptions->commodoreSwapCase || $parseOptions->diskName !== null)
        Error("The -cs and -dn options are only available for Commodore output.");
    if($parseOptions->autostartLine != 0x8000)
        Error("Auto-start lines are not supported for Acorn Atom BASIC output.");
    if($parseOptions->outputFormat !== "ATOM")
        Error("Acorn Atom BASIC output supports a raw .bin file and a UEF cassette image.");

    $profile = acornAtomMachineProfile($parseOptions->machineType);
    if($parseOptions->verboseMode)
        echo "Using ".$profile["name"]." ".$profile["basic"].PHP_EOL;

    $program = acornAtomEncodeProgram($basicLines, $profile);
    $nativeFilename = changeExtension($parseOptions->outputFilename, "bin");
    $uefFilename = changeExtension($parseOptions->outputFilename, "uef");
    $nameWasProvided = $parseOptions->spectrumFilename !== WAV_TAPE_NAME_DEFAULT;
    $tapeName = $nameWasProvided
        ? acornAtomTapeName($parseOptions->spectrumFilename, true)
        : acornAtomTapeName(pathinfo($nativeFilename, PATHINFO_FILENAME), false);
    $uef = acornAtomBuildUef($program, $profile, $tapeName);

    if(file_put_contents($nativeFilename, $program) === false)
        Error("Unable to write ".$nativeFilename);
    if(file_put_contents($uefFilename, $uef) === false)
        Error("Unable to write ".$uefFilename);

    $parseOptions->outputFilename = $nativeFilename;
    $parseOptions->outputFiles = array($nativeFilename, $uefFilename);
    echo "Done: wrote ".$nativeFilename." and ".$uefFilename.".".PHP_EOL;
}
