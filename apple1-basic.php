<?php

// Apple I Woz BASIC workspace images and Apple Cassette Interface recordings.

function isApple1Machine($machineType)
{
    return strtoupper($machineType) === "APPLE1";
}

function apple1MachineProfile($machineType, $profileName = null)
{
    if(!isApple1Machine($machineType))
        Error("No Apple I BASIC profile is defined for ".$machineType.".");

    $profiles = array(
        "WOZ" => array(
            "name" => "Apple I",
            "basic" => "Woz BASIC documented subset (WOZ profile)",
            "lowMemoryStart" => 0x004A,
            "lowMemoryEnd" => 0x00FF,
            "programStart" => 0x0800,
            "programEnd" => 0x1000,
            "programPointer" => 0x00CA
        )
    );
    $profileName = $profileName === null || trim($profileName) === ""
        ? "WOZ"
        : strtoupper(trim($profileName));
    if(!isset($profiles[$profileName]))
        Error("Unknown Apple I BASIC profile '".$profileName."'. Supported profile: WOZ.");
    return $profiles[$profileName];
}

function apple1NumberBytes($number, $lineNumber)
{
    $number = (int)$number;
    if($number < 0 || $number > 32767)
        Error("Apple I BASIC line ".$lineNumber." uses an integer outside -32767 to 32767.");

    $firstDigit = (int)substr((string)$number, 0, 1);
    return chr(0xB0 + $firstDigit).pack('v', $number);
}

function apple1AtomBytes($text, $lineNumber)
{
    $text = trim($text);
    if(preg_match('/^-?\d+$/', $text))
    {
        $number = (int)$text;
        if($number < -32767 || $number > 32767)
            Error("Apple I BASIC line ".$lineNumber." uses an integer outside -32767 to 32767.");
        if($number < 0)
            return "\x36".apple1NumberBytes(abs($number), $lineNumber);
        return apple1NumberBytes($number, $lineNumber);
    }

    if(preg_match('/^([A-Z])([0-9]?)$/i', $text, $match))
    {
        $variable = 0xC1 + ord(strtoupper($match[1])) - ord('A');
        return chr($variable).($match[2] === "" ? "" : chr(0xB0 + (int)$match[2]));
    }

    Error("Apple I BASIC line ".$lineNumber." has an unsupported value '".$text."'.");
}

function apple1ExpressionBytes($text, $lineNumber)
{
    $text = preg_replace('/\s+/', '', strtoupper($text));
    if($text === "")
        Error("Apple I BASIC line ".$lineNumber." has an empty numeric expression.");

    $tokens = array();
    $position = 0;
    $length = strlen($text);
    $expectingValue = true;
    while($position < $length)
    {
        if($text[$position] === "-" && $expectingValue
            && preg_match('/\G-([A-Z][0-9]?|\d+)/', $text, $match, 0, $position))
        {
            $tokens[] = array("value", "-".$match[1]);
            $position += strlen($match[0]);
            $expectingValue = false;
            continue;
        }

        if(preg_match('/\G([A-Z][0-9]?|\d+)/', $text, $match, 0, $position))
        {
            $tokens[] = array("value", $match[1]);
            $position += strlen($match[1]);
            $expectingValue = false;
            continue;
        }

        $character = $text[$position];
        if(strpos("+-*/", $character) !== false)
        {
            if($expectingValue)
                Error("Apple I BASIC line ".$lineNumber." has an invalid numeric expression.");
            $tokens[] = array("operator", $character);
            $position++;
            $expectingValue = true;
            continue;
        }

        Error("Apple I BASIC line ".$lineNumber." has unsupported expression syntax near '".$character."'.");
    }

    if(count($tokens) === 0 || $tokens[0][0] !== "value")
        Error("Apple I BASIC line ".$lineNumber." has an invalid numeric expression.");

    $bytes = "";
    $expectValue = true;
    foreach($tokens as $index => $token)
    {
        if($expectValue)
        {
            if($token[0] !== "value")
                Error("Apple I BASIC line ".$lineNumber." has an invalid numeric expression.");
            $bytes .= apple1AtomBytes($token[1], $lineNumber);
            $expectValue = false;
            continue;
        }

        if($token[0] !== "operator")
            Error("Apple I BASIC line ".$lineNumber." has an invalid numeric expression.");
        $operatorTokens = array("+"=>0x12, "-"=>0x13, "*"=>0x14, "/"=>0x15);
        $bytes .= chr($operatorTokens[$token[1]]);
        $expectValue = true;
    }

    if($expectValue)
        Error("Apple I BASIC line ".$lineNumber." has an incomplete numeric expression.");

    return $bytes;
}

function apple1SplitStatements($source, $lineNumber)
{
    if(preg_match('/^REM(?:\s|$)/i', ltrim($source)))
        return array(trim($source));

    $statements = array();
    $current = "";
    $inString = false;
    $length = strlen($source);
    for($position = 0; $position < $length; $position++)
    {
        $character = $source[$position];
        if($character === '"')
            $inString = !$inString;
        if($character === ":" && !$inString)
        {
            if(preg_match('/^REM(?:\s|$)/i', ltrim($current)))
            {
                $current .= $character;
                continue;
            }
            if(trim($current) === "")
                Error("Apple I BASIC line ".$lineNumber." contains an empty statement before a colon.");
            $statements[] = trim($current);
            $current = "";
        }
        else
            $current .= $character;
    }

    if($inString)
        Error("Apple I BASIC line ".$lineNumber." has an unterminated string.");
    if(trim($current) === "")
        Error("Apple I BASIC line ".$lineNumber." ends with an empty statement.");

    $statements[] = trim($current);
    return $statements;
}

function apple1StatementBytes($source, $lineNumber)
{
    $source = trim($source);
    if(preg_match('/^REM(?:\s|$)/i', $source))
    {
        $comment = trim(substr($source, 3));
        if(preg_match('/[^\x20-\x7E]/', $comment))
            Error("Apple I BASIC line ".$lineNumber." contains a non-ASCII comment character.");
        return "\x5D\xA0".($comment === "" ? "" : implode('', array_map(function($character) {
            return chr(ord(strtoupper($character)) | 0x80);
        }, str_split($comment))));
    }

    if(preg_match('/^END$/i', $source))
        return "\x51";

    if(preg_match('/^GOTO\s+(\d+)$/i', $source, $match))
        return "\x5F".apple1NumberBytes($match[1], $lineNumber);

    if(preg_match('/^IF\s+([A-Z][0-9]?|-?\d+)\s*(<>|#|=|>|<)\s*([A-Z][0-9]?|-?\d+)\s+THEN\s+(\d+)$/i', $source, $match))
    {
        $comparisons = array("="=>0x16, "#"=>0x17, "<>"=>0x17, ">"=>0x19, "<"=>0x1C);
        return "\x60"
            .apple1AtomBytes($match[1], $lineNumber)
            .chr($comparisons[$match[2]])
            .apple1AtomBytes($match[3], $lineNumber)
            ."\x24"
            .apple1NumberBytes($match[4], $lineNumber);
    }

    if(preg_match('/^PRINT\s+(.+)$/is', $source, $match))
    {
        $value = trim($match[1]);
        if(strlen($value) >= 2 && $value[0] === '"' && substr($value, -1) === '"')
        {
            $text = substr($value, 1, -1);
            if(strpos($text, '"') !== false)
                Error("Apple I BASIC line ".$lineNumber." does not support embedded quotes in PRINT strings.");
            if(preg_match('/[^\x20-\x7E]/', $text))
                Error("Apple I BASIC line ".$lineNumber." contains a non-ASCII string character.");
            $text = strtoupper($text);
            $encoded = implode('', array_map(function($character) {
                return chr(ord($character) | 0x80);
            }, str_split($text)));
            return "\x61\x28".$encoded."\x29";
        }
        return "\x62".apple1ExpressionBytes($value, $lineNumber);
    }

    $explicitLet = false;
    if(preg_match('/^LET\s+/i', $source))
    {
        $explicitLet = true;
        $source = preg_replace('/^LET\s+/i', '', $source, 1);
    }
    if(preg_match('/^([A-Z][0-9]?)\s*=\s*(.+)$/i', $source, $match))
    {
        return ($explicitLet ? "\x5E" : "")
            .apple1AtomBytes($match[1], $lineNumber)
            ."\x71"
            .apple1ExpressionBytes($match[2], $lineNumber);
    }

    Error("Apple I BASIC line ".$lineNumber." uses syntax outside the supported documented subset: ".$source);
}

function apple1EncodeProgram($basicLines, $profile)
{
    $program = "";
    $lastLineNumber = -1;

    foreach($basicLines as $index => $line)
    {
        $line = rtrim($line, " \t\r\n");
        if(trim($line) === "")
            continue;
        if(!preg_match('/^\s*(\d+)\s*(.*)$/s', $line, $match))
            Error("Apple I BASIC line ".($index + 1)." must start with a line number.");

        $lineNumber = (int)$match[1];
        if($lineNumber < 0 || $lineNumber > 32767)
            Error("Apple I BASIC line numbers must be in the range 0 to 32767.");
        if($lineNumber <= $lastLineNumber)
            Error("Apple I BASIC line ".$lineNumber." must be greater than the previous line number.");

        $source = str_replace("\t", " ", $match[2]);
        if(trim($source) === "")
            continue;
        if(preg_match('/[^\x20-\x7E]/', $source))
            Error("Apple I BASIC line ".$lineNumber." contains a non-ASCII character.");

        $statements = apple1SplitStatements($source, $lineNumber);
        $statementBytes = "";
        foreach($statements as $statementIndex => $statement)
        {
            if($statementIndex > 0)
                $statementBytes .= "\x03";
            $statementBytes .= apple1StatementBytes($statement, $lineNumber);
        }
        $statementBytes .= "\x01";

        $recordLength = 1 + 2 + strlen($statementBytes);
        if($recordLength > 255)
            Error("Apple I BASIC line ".$lineNumber." is too long for the supported line format.");
        $program .= chr($recordLength).pack('v', $lineNumber).$statementBytes;
        $lastLineNumber = $lineNumber;
    }

    if($program === "")
        Error("Apple I BASIC needs at least one numbered program line.");
    if(strlen($program) > $profile["programEnd"] - $profile["programStart"])
        Error("Apple I BASIC program exceeds the default 2 KB program workspace.");

    return array(
        "program" => $program,
        "programStart" => $profile["programEnd"] - strlen($program),
        "workspace" => str_repeat("\0", $profile["programEnd"] - $profile["programStart"] - strlen($program)).$program
    );
}

function apple1LowMemoryImage($programStart, $profile)
{
    $length = $profile["lowMemoryEnd"] - $profile["lowMemoryStart"] + 1;
    $memory = str_repeat("\0", $length);
    $memory = substr_replace($memory, pack('v', $profile["programStart"]), 0, 2);
    $memory = substr_replace($memory, pack('v', $profile["programEnd"]), 2, 2);
    $pointerOffset = $profile["programPointer"] - $profile["lowMemoryStart"];
    $memory = substr_replace($memory, pack('v', $programStart), $pointerOffset, 2);
    return $memory;
}

function apple1WavHold(&$wave, &$ticks, $durationMicroseconds, $value)
{
    $ticks += $durationMicroseconds;
    $endSample = (int)round($ticks * $wave["rate"] / 1000000);
    wavHoldSamples($wave, $endSample, $value);
}

function apple1WavToggle(&$wave, &$ticks, &$high, $durationMicroseconds)
{
    apple1WavHold($wave, $ticks, $durationMicroseconds, $high ? $wave["high"] : $wave["low"]);
    $high = !$high;
}

function apple1WavByte(&$wave, &$ticks, &$high, $byte)
{
    for($bit = 7; $bit >= 0; $bit--)
    {
        $halfCycle = (($byte >> $bit) & 1) ? 500 : 250;
        apple1WavToggle($wave, $ticks, $high, $halfCycle);
        apple1WavToggle($wave, $ticks, $high, $halfCycle);
    }
}

function apple1WavBlock(&$wave, &$ticks, &$high, $data)
{
    // The Apple Cassette Interface synchronizes on a 10-second 1 kHz leader.
    for($cycle = 0; $cycle < 10000; $cycle++)
    {
        apple1WavToggle($wave, $ticks, $high, 500);
        apple1WavToggle($wave, $ticks, $high, 500);
    }

    // The shorter first phase marks the start of the data block.
    apple1WavToggle($wave, $ticks, $high, 385);
    apple1WavToggle($wave, $ticks, $high, 455);
    for($offset = 0; $offset < strlen($data); $offset++)
        apple1WavByte($wave, $ticks, $high, ord($data[$offset]));
}

function apple1BuildWav($filename, $lowMemory, $workspace, $parseOptions)
{
    $wave = wavOpen($filename, $parseOptions->wavRate, $parseOptions->wavInvert);
    $ticks = 0;
    $high = false;
    apple1WavHold($wave, $ticks, 1000000, $wave["mid"]);
    apple1WavBlock($wave, $ticks, $high, $lowMemory);
    apple1WavBlock($wave, $ticks, $high, $workspace);
    apple1WavHold($wave, $ticks, 1000000, $wave["mid"]);
    wavClose($wave, true);
}

function writeApple1Outputs($basicLines, &$parseOptions)
{
    if(count($parseOptions->varSpecs) > 0 || count($parseOptions->VARS) > 0)
        Error("Apple I output does not support external variable or array directives.");
    if($parseOptions->outputRawFileMode || $parseOptions->outputPlus3DOSFileMode
        || $parseOptions->outputD64 || $parseOptions->outputDsk || $parseOptions->outputCdt)
        Error("Apple I output always creates a raw .BAS workspace and an ACI .WAV cassette; other file modes are not available.");
    if($parseOptions->outputTZX || $parseOptions->zx81Mode)
        Error("Apple I output does not support TZX or ZX81 file modes.");
    if($parseOptions->parseREM)
        Error("The -f option is not available for Apple I BASIC; REM text is stored literally.");
    if($parseOptions->commodoreSwapCase || $parseOptions->diskName !== null)
        Error("The -cs and -dn options are only available for Commodore output.");
    if($parseOptions->spectrumFilename !== WAV_TAPE_NAME_DEFAULT)
        Error("The Apple Cassette Interface does not store cassette filenames; -n is not available.");
    if($parseOptions->autostartLine != 0x8000)
        Error("Apple I output does not support auto-start line options; enter RUN after loading.");
    if($parseOptions->outputFormat !== "APPLE1")
        Error("Apple I output always creates both a raw .BAS workspace and an ACI .WAV cassette.");

    $profileName = isset($parseOptions->apple1BasicProfile)
        ? $parseOptions->apple1BasicProfile
        : null;
    $profile = apple1MachineProfile($parseOptions->machineType, $profileName);
    if($parseOptions->verboseMode)
        echo "Using ".$profile["name"]." ".$profile["basic"].PHP_EOL;

    $encoded = apple1EncodeProgram($basicLines, $profile);
    $lowMemory = apple1LowMemoryImage($encoded["programStart"], $profile);
    $basFilename = changeExtension($parseOptions->outputFilename, "bas");
    $wavFilename = changeExtension($parseOptions->outputFilename, "wav");

    if(file_put_contents($basFilename, $encoded["workspace"]) === false)
        Error("Unable to write ".$basFilename);
    apple1BuildWav($wavFilename, $lowMemory, $encoded["workspace"], $parseOptions);

    $parseOptions->outputFilename = $basFilename;
    $parseOptions->outputFiles = array($basFilename, $wavFilename);
    echo "Done: wrote ".$basFilename." and ".$wavFilename.".".PHP_EOL;
}
