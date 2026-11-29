<?php

// Oric-1 BASIC 1.0 and Atmos BASIC 1.1 tokenized programs and TAP files.

function isOricMachine($machineType)
{
    return in_array(strtoupper($machineType), array("ORIC1", "ATMOS"), true);
}

function oricMachineProfile($machineType)
{
    $profiles = array(
        "ORIC1" => array("name" => "Oric-1", "basic" => "Extended BASIC 1.0"),
        "ATMOS" => array("name" => "Oric Atmos", "basic" => "Extended BASIC 1.1")
    );
    $machineType = strtoupper($machineType);
    if(!isset($profiles[$machineType]))
        Error("No Oric BASIC profile is defined for ".$machineType.".");
    return $profiles[$machineType];
}

function oricBasicTokens($machineType)
{
    $tokens = array(
        "END"=>128, "EDIT"=>129, "TROFF"=>132, "TRON"=>133, "POP"=>134, "PLOT"=>135,
        "PULL"=>136, "LORES"=>137, "DOKE"=>138, "REPEAT"=>139, "UNTIL"=>140, "FOR"=>141,
        "LLIST"=>142, "LPRINT"=>143, "NEXT"=>144, "DATA"=>145, "INPUT"=>146, "DIM"=>147,
        "CLS"=>148, "READ"=>149, "LET"=>150, "GOTO"=>151, "RUN"=>152, "IF"=>153,
        "RESTORE"=>154, "GOSUB"=>155, "RETURN"=>156, "REM"=>157, "HIMEM"=>158,
        "GRAB"=>159, "RELEASE"=>160, "TEXT"=>161, "HIRES"=>162, "SHOOT"=>163,
        "EXPLODE"=>164, "ZAP"=>165, "PING"=>166, "SOUND"=>167, "MUSIC"=>168,
        "PLAY"=>169, "CURSET"=>170, "CURMOV"=>171, "DRAW"=>172, "CIRCLE"=>173,
        "PATTERN"=>174, "FILL"=>175, "CHAR"=>176, "PAPER"=>177, "INK"=>178,
        "STOP"=>179, "ON"=>180, "WAIT"=>181, "CLOAD"=>182, "CSAVE"=>183, "DEF"=>184,
        "POKE"=>185, "PRINT"=>186, "CONT"=>187, "LIST"=>188, "CLEAR"=>189, "GET"=>190,
        "CALL"=>191, "NEW"=>193, "TAB("=>194, "TO"=>195, "FN"=>196, "SPC("=>197,
        "AUTO"=>199, "ELSE"=>200, "THEN"=>201, "NOT"=>202, "STEP"=>203, "+"=>204,
        "-"=>205, "*"=>206, "/"=>207, "^"=>208, "AND"=>209, "OR"=>210, ">"=>211,
        "="=>212, "<"=>213, "SGN"=>214, "INT"=>215, "ABS"=>216, "USR"=>217, "FRE"=>218,
        "POS"=>219, "HEX$"=>220, "SQR"=>222, "RND"=>223, "LN"=>224, "EXP"=>225,
        "COS"=>226, "SIN"=>227, "TAN"=>228, "ATN"=>229, "PEEK"=>230, "DEEK"=>231,
        "LOG"=>232, "LEN"=>233, "STR$"=>234, "VAL"=>235, "ASC"=>236, "CHR$"=>237,
        "PI"=>238, "TRUE"=>239, "FALSE"=>240, "KEY$"=>241, "SCRN"=>242, "POINT"=>243,
        "LEFT$"=>244, "RIGHT$"=>245, "MID$"=>246, "GO"=>247
    );
    if(strtoupper($machineType) === "ATMOS")
    {
        $tokens["STORE"] = 130;
        $tokens["RECALL"] = 131;
    }

    return $tokens;
}

function oricTokenizeLine($text, $machineType, $lineNumber)
{
    $tokens = oricBasicTokens($machineType);
    uksort($tokens, function($a, $b) {
        if(strlen($a) !== strlen($b))
            return strlen($b) <=> strlen($a);
        return strcmp($a, $b);
    });

    $output = "";
    $position = 0;
    $length = strlen($text);
    $inString = false;
    $inLiteral = false;
    while($position < $length)
    {
        $character = $text[$position];
        if(ord($character) > 0x7F)
            Error("Oric BASIC line ".$lineNumber." contains a non-ASCII character. Use 7-bit Oric text.");

        if($inString || $inLiteral)
        {
            $output .= $character;
            $position++;
            if($inString && $character === '"')
                $inString = false;
            elseif($inLiteral && $character === ':')
                $inLiteral = false;
            continue;
        }

        if($character === '"')
        {
            $output .= $character;
            $position++;
            $inString = true;
            continue;
        }

        if($character === "'" || strncasecmp(substr($text, $position, 3), "REM", 3) === 0)
        {
            $isRemWord = strncasecmp(substr($text, $position, 3), "REM", 3) === 0;
            if($character === "'" || $isRemWord)
            {
                $output .= chr(157);
                $position += $character === "'" ? 1 : 3;
                $inLiteral = true;
                continue;
            }
        }

        if($machineType === "ORIC1")
        {
            foreach(array("STORE", "RECALL") as $unsupported)
            {
                $size = strlen($unsupported);
                if(strncasecmp(substr($text, $position, $size), $unsupported, $size) === 0
                    && ($position + $size >= $length
                    || !preg_match('/^[A-Z0-9_$]$/i', $text[$position + $size])))
                    Error("Oric-1 BASIC 1.0 does not support ".$unsupported."; use -m ATMOS for BASIC 1.1.");
            }
        }
        if(preg_match('/^(INVERSE|NORMAL)(?:$|[^A-Z0-9_$])/i', substr($text, $position)))
            Error("INVERSE and NORMAL are not valid program commands on the supported Oric ROM profiles.");

        $matched = false;
        foreach($tokens as $keyword => $token)
        {
            $keywordLength = strlen($keyword);
            if($position + $keywordLength > $length
                || strncasecmp(substr($text, $position, $keywordLength), $keyword, $keywordLength) !== 0)
                continue;

            $output .= chr($token);
            $position += $keywordLength;
            if($keyword === "PRINT")
            {
                // Oric BASIC accepts ? as the PRINT abbreviation.
            }
            if($keyword === "FN")
            {
                while($position < $length && preg_match('/^[A-Z0-9_$]$/i', $text[$position]))
                {
                    $output .= $text[$position];
                    $position++;
                }
            }
            if($keyword === "REM")
                $inLiteral = true;
            $matched = true;
            break;
        }
        if($matched)
            continue;

        if($character === '?')
            $output .= chr(186);
        else
            $output .= $character;
        $position++;
        if($character === ':')
            $inLiteral = false;
    }

    return $output;
}

function oricEncodeProgram($basicLines)
{
    $startAddress = 0x0501;
    $records = array();
    $lastLineNumber = -1;
    foreach($basicLines as $index => $line)
    {
        $line = rtrim($line, " \t\r\n");
        if(trim($line) === "")
            continue;
        if(!preg_match('/^\s*(\d+)\s*(.*)$/s', $line, $match))
            Error("Oric BASIC line ".($index + 1)." must start with a line number.");

        $lineNumber = (int)$match[1];
        if($lineNumber > 63999)
            Error("Oric BASIC line number ".$lineNumber." is above 63999.");
        if($lineNumber <= $lastLineNumber)
            Error("Oric BASIC line ".$lineNumber." must be greater than the previous line number.");
        if(trim($match[2]) === "")
            continue;
        $lastLineNumber = $lineNumber;

        $source = oricTokenizeLine($match[2], $GLOBALS['parseOptions']->machineType, $lineNumber);
        if(strlen($source) > 250)
            Error("Oric BASIC line ".$lineNumber." is too long after tokenization.");
        $records[] = array("number" => $lineNumber, "source" => $source);
    }

    $program = "";
    $position = $startAddress;
    foreach($records as $index => $record)
    {
        $recordLength = 4 + strlen($record["source"]) + 1;
        $nextAddress = $position + $recordLength;
        if($nextAddress > 0xFFFF)
            Error("Oric BASIC program is too large for the address space.");
        $program .= pack('v2', $nextAddress, $record["number"]).$record["source"]."\0";
        $position = $nextAddress;
    }
    $program .= "\0\0";
    if($program === "\0\0")
        Error("Oric BASIC program has no numbered lines.");
    if($startAddress + strlen($program) - 1 > 0xFFFF)
        Error("Oric BASIC program is too large for the address space.");
    return $program;
}

function oricTapeName($parseOptions)
{
    $given = $parseOptions->spectrumFilename !== WAV_TAPE_NAME_DEFAULT
        ? $parseOptions->spectrumFilename
        : null;
    $name = $given !== null && $given !== "" ? $given : pathinfo($parseOptions->outputFilename, PATHINFO_FILENAME);
    if($name === "")
        $name = "PROGRAM";
    if(strlen($name) > 17 || preg_match('/[^\x20-\x7E]/', $name))
        Error("Oric tape filenames must contain 1 to 17 printable ASCII characters.");
    return $name;
}

function writeOricOutputs($basicLines, &$parseOptions)
{
    if(count($parseOptions->varSpecs) > 0)
        Error("#!basic-vars:, #!basic-dim: and #!basic-array: are not supported for Oric BASIC output.");
    if($parseOptions->outputTZX || $parseOptions->outputWav || $parseOptions->outputD64
        || $parseOptions->outputDsk || $parseOptions->outputCdt || $parseOptions->outputPlus3DOSFileMode)
        Error("Oric BASIC output supports native TAP files or raw tokenized program data; cassette audio and disk formats are not available.");
    if($parseOptions->parseREM)
        Error("The -f option is not available for Oric BASIC output; REM text is preserved literally.");
    if($parseOptions->commodoreSwapCase || $parseOptions->diskName !== null)
        Error("The -cs and -dn options are only available for Commodore output.");
    if($parseOptions->autostartLine != 0x8000)
        Error("Auto-start line numbers are not supported for Oric BASIC output.");
    if($parseOptions->outputFormat !== "ORIC" && $parseOptions->outputFormat !== "RAW")
        Error("Oric BASIC output supports native TAP files or raw tokenized program data.");

    $profile = oricMachineProfile($parseOptions->machineType);
    if($parseOptions->verboseMode)
        echo "Using ".$profile["name"]." ".$profile["basic"].PHP_EOL;

    $program = oricEncodeProgram($basicLines);
    $output = $program;
    if($parseOptions->outputFormat === "ORIC")
    {
        $name = oricTapeName($parseOptions);
        $endAddress = 0x0501 + strlen($program) - 1;
        $header = str_repeat("\0", 9);
        $header[2] = "\0"; // BASIC file
        $header[4] = chr(($endAddress >> 8) & 0xFF);
        $header[5] = chr($endAddress & 0xFF);
        $header[6] = "\x05";
        $header[7] = "\x01";
        $output = str_repeat("\x16", 3)."\x24".$header.$name."\0".$program;
    }
    if(file_put_contents($parseOptions->outputFilename, $output) === false)
        Error("Unable to write ".$parseOptions->outputFilename);
    echo "Done.".PHP_EOL;
}
