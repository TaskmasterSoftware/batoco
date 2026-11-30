<?php

// TRS-80 Model I Level II BASIC listings, tokenized cassette images, and audio.

define("TRS80_BASIC_START", 0x4309);
define("TRS80_BASIC_RAM_END", 0x8000);
define("TRS80_CAS_LEADER_BYTES", 256);

function isTrs80Machine($machineType)
{
    return strtoupper($machineType) === "TRS80";
}

function trs80BasicTokens()
{
    return array(
        "END"=>128, "FOR"=>129, "RESET"=>130, "SET"=>131, "CLS"=>132, "CMD"=>133,
        "RANDOM"=>134, "NEXT"=>135, "DATA"=>136, "INPUT"=>137, "DIM"=>138, "READ"=>139,
        "LET"=>140, "GOTO"=>141, "RUN"=>142, "IF"=>143, "RESTORE"=>144, "GOSUB"=>145,
        "RETURN"=>146, "REM"=>147, "STOP"=>148, "ELSE"=>149, "TRON"=>150, "TROFF"=>151,
        "DEFSTR"=>152, "DEFINT"=>153, "DEFSNG"=>154, "DEFDBL"=>155, "LINE"=>156,
        "EDIT"=>157, "ERROR"=>158, "RESUME"=>159, "OUT"=>160, "ON"=>161, "OPEN"=>162,
        "FIELD"=>163, "GET"=>164, "PUT"=>165, "CLOSE"=>166, "LOAD"=>167, "MERGE"=>168,
        "NAME"=>169, "KILL"=>170, "LSET"=>171, "RSET"=>172, "SAVE"=>173, "SYSTEM"=>174,
        "LPRINT"=>175, "DEF"=>176, "POKE"=>177, "PRINT"=>178, "CONT"=>179, "LIST"=>180,
        "LLIST"=>181, "DELETE"=>182, "AUTO"=>183, "CLEAR"=>184, "CLOAD"=>185, "CSAVE"=>186,
        "NEW"=>187, "TAB"=>188, "TO"=>189, "FN"=>190, "USING"=>191, "VARPTR"=>192,
        "USR"=>193, "ERL"=>194, "ERR"=>195, "STRING"=>196, "INSTR"=>197, "POINT"=>198,
        "TIME$"=>199, "MEM"=>200, "INKEY$"=>201, "THEN"=>202, "NOT"=>203, "STEP"=>204,
        "+"=>205, "-"=>206, "*"=>207, "/"=>208, "^"=>209, "AND"=>210, "OR"=>211,
        ">"=>212, "="=>213, "<"=>214, "SGN"=>215, "INT"=>216, "ABS"=>217, "FRE"=>218,
        "INP"=>219, "POS"=>220, "SQR"=>221, "RND"=>222, "LOG"=>223, "EXP"=>224,
        "COS"=>225, "SIN"=>226, "TAN"=>227, "ATN"=>228, "PEEK"=>229, "CVI"=>230,
        "CVS"=>231, "CVD"=>232, "EOF"=>233, "LOC"=>234, "LOF"=>235, "MKI$"=>236,
        "MKS$"=>237, "MKD$"=>238, "CINT"=>239, "CSNG"=>240, "CDBL"=>241, "FIX"=>242,
        "LEN"=>243, "STR$"=>244, "VAL"=>245, "ASC"=>246, "CHR$"=>247, "LEFT$"=>248,
        "RIGHT$"=>249, "MID$"=>250
    );
}

function trs80SortedTokens()
{
    $tokens = trs80BasicTokens();
    uksort($tokens, function($left, $right) {
        return strlen($right) - strlen($left);
    });
    return $tokens;
}

function trs80EncodeLineText($text, $lineNumber)
{
    $tokens = trs80SortedTokens();
    $encoded = "";
    $inString = false;
    $inData = false;
    $inRemark = false;
    $length = strlen($text);

    for($position = 0; $position < $length; )
    {
        $character = $text[$position];
        $byte = ord($character);
        if($byte < 0x20 && $character !== "\t")
            Error("TRS-80 BASIC line ".$lineNumber." contains an unsupported control character.");
        if($byte > 0x7E)
            Error("TRS-80 BASIC line ".$lineNumber." contains a non-ASCII character.");
        if($character === "\t")
            $character = " ";

        if($inRemark)
        {
            $encoded .= $character === '"' ? chr(251) : $character;
            $position++;
            continue;
        }

        if($character === '"')
        {
            $encoded .= '"';
            if($inString && $position + 1 < $length && $text[$position + 1] === '"')
            {
                $encoded .= '"';
                $position += 2;
                continue;
            }
            $inString = !$inString;
            $position++;
            continue;
        }

        if($inString || $inData)
        {
            $encoded .= $character;
            if(!$inString && $character === ':')
                $inData = false;
            $position++;
            continue;
        }

        $matched = false;
        foreach($tokens as $keyword => $token)
        {
            $keywordLength = strlen($keyword);
            if($keywordLength === 0 || $position + $keywordLength > $length)
                continue;
            if(strncasecmp(substr($text, $position, $keywordLength), $keyword, $keywordLength) !== 0)
                continue;

            $encoded .= chr($token);
            $position += $keywordLength;
            if($keyword === "DATA")
                $inData = true;
            elseif($keyword === "REM")
                $inRemark = true;
            $matched = true;
            break;
        }

        if(!$matched)
        {
            $encoded .= $character;
            if($character === ':')
                $inData = false;
            $position++;
        }
    }

    if($inString)
        Error("TRS-80 BASIC line ".$lineNumber." contains an unterminated string.");
    if(strlen($encoded) > 255)
        Error("TRS-80 BASIC line ".$lineNumber." exceeds the 255-byte Level II line limit.");
    return $encoded;
}

function trs80ParseBasicLines($basicLines)
{
    $lines = array();
    $lastLineNumber = -1;
    foreach($basicLines as $index => $sourceLine)
    {
        $sourceLine = rtrim($sourceLine, "\r\n");
        if(trim($sourceLine) === "")
            continue;
        if(!preg_match('/^\s*(\d+)\s*(.*)$/', $sourceLine, $matches))
            Error("TRS-80 BASIC line ".($index + 1)." is missing a line number.");

        $lineNumber = (int)$matches[1];
        if($lineNumber < 0 || $lineNumber > 65529)
            Error("TRS-80 BASIC line number must be from 0 through 65529; found ".$lineNumber.".");
        if($lineNumber <= $lastLineNumber)
            Error("TRS-80 BASIC line numbers must be in increasing order; found ".$lineNumber.".");

        $text = trim($matches[2]);
        if($text === "")
            Error("TRS-80 BASIC line ".$lineNumber." has no statement.");

        $lines[] = array(
            "number" => $lineNumber,
            "text" => $text,
            "encoded" => trs80EncodeLineText($text, $lineNumber)
        );
        $lastLineNumber = $lineNumber;
    }

    if(count($lines) === 0)
        Error("The TRS-80 BASIC program has no numbered lines.");
    return $lines;
}

function trs80TokenizedProgram($lines)
{
    $program = "";
    $address = TRS80_BASIC_START;
    foreach($lines as $line)
    {
        $recordLength = 4 + strlen($line["encoded"]) + 1;
        $nextAddress = $address + $recordLength;
        if($nextAddress + 2 > TRS80_BASIC_RAM_END)
            Error("The TRS-80 BASIC program exceeds the Model I Level II 16 KB memory area.");

        $program .= pack("v", $nextAddress);
        $program .= pack("v", $line["number"]);
        $program .= $line["encoded"]."\0";
        $address = $nextAddress;
    }
    return array("bytes" => $program."\0\0", "endAddress" => $address);
}

function trs80OutputBase($filename)
{
    $extension = pathinfo($filename, PATHINFO_EXTENSION);
    if($extension === "")
        return $filename;
    return substr($filename, 0, -(strlen($extension) + 1));
}

function trs80TapeName($parseOptions)
{
    $name = $parseOptions->spectrumFilename !== WAV_TAPE_NAME_DEFAULT
        ? $parseOptions->spectrumFilename
        : "A";
    if(strlen($name) !== 1 || ord($name[0]) < 0x20 || ord($name[0]) > 0x7E || $name === '"')
        Error("TRS-80 Model I cassette names must be one printable ASCII character other than a quote.");
    return $name;
}

function trs80CassetteImage($program, $name)
{
    return str_repeat("\0", TRS80_CAS_LEADER_BYTES)
        ."\xA5\xD3\xD3\xD3".$name.$program;
}

function trs80WavHold(&$wave, &$timeMicroseconds, $durationMicroseconds, $value)
{
    $timeMicroseconds += $durationMicroseconds;
    $endSample = (int)round($timeMicroseconds * $wave["rate"] / 1000000);
    wavHoldSamples($wave, $endSample, $value);
}

function trs80WavPulse(&$wave, &$timeMicroseconds)
{
    trs80WavHold($wave, $timeMicroseconds, 125, $wave["high"]);
    trs80WavHold($wave, $timeMicroseconds, 125, $wave["low"]);
    trs80WavHold($wave, $timeMicroseconds, 750, $wave["mid"]);
}

function trs80WriteCassetteWav($filename, $cassette, $parseOptions)
{
    $wave = wavOpen($filename, $parseOptions->wavRate, $parseOptions->wavInvert);
    $timeMicroseconds = 0;
    trs80WavHold($wave, $timeMicroseconds, 1000000, $wave["mid"]);
    $byteCount = strlen($cassette);

    for($byteIndex = 0; $byteIndex < $byteCount; $byteIndex++)
    {
        if($byteIndex === TRS80_CAS_LEADER_BYTES + 1)
            trs80WavHold($wave, $timeMicroseconds, 1000, $wave["mid"]);

        $byte = ord($cassette[$byteIndex]);
        for($bit = 7; $bit >= 0; $bit--)
        {
            trs80WavPulse($wave, $timeMicroseconds);
            if(($byte & (1 << $bit)) !== 0)
                trs80WavPulse($wave, $timeMicroseconds);
            else
                trs80WavHold($wave, $timeMicroseconds, 1000, $wave["mid"]);
        }
    }

    trs80WavHold($wave, $timeMicroseconds, 1000000, $wave["mid"]);
    wavClose($wave, true);
}

function writeTrs80Outputs($basicLines, &$parseOptions)
{
    if($parseOptions->outputRawFileMode || $parseOptions->outputPlus3DOSFileMode
        || $parseOptions->outputTZX || $parseOptions->outputD64 || $parseOptions->outputDsk
        || $parseOptions->outputCdt || $parseOptions->outputNextTap)
        Error("TRS-80 Model I Level II always creates ASCII .BAS, tokenized .CAS, and 500-baud .WAV outputs; raw, disk, TZX, CDT, and +3DOS options are unavailable.");
    if($parseOptions->parseREM || $parseOptions->autostartLine != 0x8000
        || $parseOptions->commodoreSwapCase || $parseOptions->diskName !== null
        || $parseOptions->apple1BasicProfile !== null || count($parseOptions->varSpecs) > 0
        || count($parseOptions->varAliases) > 0 || $parseOptions->useLabels)
        Error("TRS-80 Model I BASIC does not use -a, -f, -cs, -dn, -ap, preloaded variables, aliases, or label mode.");

    $extension = strtoupper(pathinfo($parseOptions->outputFilename, PATHINFO_EXTENSION));
    if(!in_array($extension, array("BAS", "CAS", "WAV"), true))
        Error("TRS-80 output must use a .BAS, .CAS, or .WAV filename.");

    $lines = trs80ParseBasicLines($basicLines);
    $encoded = trs80TokenizedProgram($lines);
    $name = trs80TapeName($parseOptions);
    $base = trs80OutputBase($parseOptions->outputFilename);
    $files = array(
        "bas" => $base.".bas",
        "cas" => $base.".cas",
        "wav" => $base.".wav"
    );
    $listing = "";
    foreach($lines as $line)
        $listing .= $line["number"]." ".$line["text"]."\r\n";
    $cassette = trs80CassetteImage($encoded["bytes"], $name);

    if(@file_put_contents($files["bas"], $listing) === false)
        Error("Unable to write TRS-80 ASCII BASIC listing ".$files["bas"].".");
    if(@file_put_contents($files["cas"], $cassette) === false)
        Error("Unable to write TRS-80 cassette image ".$files["cas"].".");
    trs80WriteCassetteWav($files["wav"], $cassette, $parseOptions);

    $parseOptions->outputFilename = $files["cas"];
    $parseOptions->outputFiles = array_values($files);
    if($parseOptions->verboseMode)
    {
        echo "TRS-80 Model I Level II BASIC: ".count($lines)." lines, "
            .strlen($encoded["bytes"])." tokenized bytes, load area starts at $4309".PHP_EOL;
        echo "TRS-80 cassette: 500-baud pulse encoding, tape name ".$name.PHP_EOL;
    }
}
