<?php

// Applesoft BASIC files and cassette recordings for Apple II-compatible models.

function isApple2ApplesoftMachine($machineType)
{
    return in_array(strtoupper($machineType), array("APPLE2PLUS", "APPLE2E", "APPLE2C", "APPLE2GS"), true);
}

function isApple2CassetteMachine($machineType)
{
    return in_array(strtoupper($machineType), array("APPLE2PLUS", "APPLE2E"), true);
}

function apple2ApplesoftTokenMap()
{
    return array(
        "END"=>"\x80", "FOR"=>"\x81", "NEXT"=>"\x82", "DATA"=>"\x83",
        "INPUT"=>"\x84", "DIM"=>"\x86", "READ"=>"\x87", "GR"=>"\x88", "TEXT"=>"\x89",
        "CALL"=>"\x8C", "PLOT"=>"\x8D", "HLIN"=>"\x8E", "VLIN"=>"\x8F",
        "HGR2"=>"\x90", "HGR"=>"\x91", "HPLOT"=>"\x93", "HTAB"=>"\x96",
        "HOME"=>"\x97", "INVERSE"=>"\x9E", "NORMAL"=>"\x9D", "FLASH"=>"\x9F",
        "COLOR="=>"\xA0", "POP"=>"\xA1", "VTAB"=>"\xA2", "LET"=>"\xAA",
        "GOTO"=>"\xAB", "IF"=>"\xAD", "RESTORE"=>"\xAE", "GOSUB"=>"\xB0",
        "RETURN"=>"\xB1", "REM"=>"\xB2", "STOP"=>"\xB3", "ON"=>"\xB4",
        "WAIT"=>"\xB5", "POKE"=>"\xB9", "PRINT"=>"\xBA", "GET"=>"\xBE",
        "TO"=>"\xC1", "THEN"=>"\xC4", "NOT"=>"\xC6", "STEP"=>"\xC7",
        "AND"=>"\xCD", "OR"=>"\xCE", "SGN"=>"\xD2", "INT"=>"\xD3",
        "ABS"=>"\xD4", "USR"=>"\xD5", "FRE"=>"\xD6", "PDL"=>"\xD8",
        "POS"=>"\xD9", "SQR"=>"\xDA", "RND"=>"\xDB", "LOG"=>"\xDC",
        "EXP"=>"\xDD", "COS"=>"\xDE", "SIN"=>"\xDF", "TAN"=>"\xE0",
        "ATN"=>"\xE1", "PEEK"=>"\xE2", "LEN"=>"\xE3", "STR$"=>"\xE4",
        "VAL"=>"\xE5", "ASC"=>"\xE6", "CHR$"=>"\xE7", "LEFT$"=>"\xE8",
        "RIGHT$"=>"\xE9", "MID$"=>"\xEA"
    );
}

function apple2ApplesoftStatementAllowed($source, $lineNumber)
{
    $source = trim($source);
    if($source === "")
        Error("Apple II Applesoft line ".$lineNumber." contains an empty statement.");

    if(preg_match('/^REM(?:\s|$)/i', $source))
        return;
    if(preg_match('/^(?:END|STOP|RETURN|RESTORE)$/i', $source))
        return;
    if(preg_match('/^(?:PRINT(?:\s|$)|\?)/i', $source))
        return;
    if(preg_match('/^COLOR=/i', $source))
        return;
    if(preg_match('/^IF(?:\s|$)/i', $source))
    {
        if(!preg_match('/\bTHEN\b/i', $source))
            Error("Apple II Applesoft line ".$lineNumber." needs THEN in an IF statement.");
        return;
    }
    if(preg_match('/^FOR(?:\s|$)/i', $source))
    {
        if(!preg_match('/\bTO\b/i', $source))
            Error("Apple II Applesoft line ".$lineNumber." needs TO in a FOR statement.");
        return;
    }
    if(preg_match('/^(?:GOTO|GOSUB|NEXT|LET|DIM|INPUT|GET|DATA|READ|ON|WAIT|POKE|CALL|TEXT|GR|HGR|HGR2|HOME|HTAB|VTAB|COLOR=|PLOT|HPLOT|HLIN|VLIN|NORMAL|INVERSE|FLASH|POP)(?:\s|$)/i', $source))
        return;
    if(preg_match('/^[A-Z][A-Z0-9]*\$?\s*=/i', $source))
        return;

    Error("Apple II Applesoft line ".$lineNumber." uses syntax outside the supported subset: ".$source);
}

function apple2ApplesoftTokenizeStatement($source, $lineNumber)
{
    $source = trim($source);
    apple2ApplesoftStatementAllowed($source, $lineNumber);

    if(preg_match('/^REM(?:\s|$)/i', $source))
        return "\xB2".substr($source, 3);

    $tokenMap = apple2ApplesoftTokenMap();
    $wordTokens = $tokenMap;
    unset($wordTokens["COLOR="]);
    uksort($wordTokens, function($left, $right) {
        return strlen($right) - strlen($left);
    });
    $singleCharacterTokens = array(
        "+"=>"\xC8", "-"=>"\xC9", "*"=>"\xCA", "/"=>"\xCB",
        ";"=>"\xCC", ">"=>"\xCF", "="=>"\xD0", "<"=>"\xD1"
    );

    $bytes = "";
    $length = strlen($source);
    $inString = false;
    $inData = false;
    $specialTokens = array("COLOR="=>"\xA0", "TAB("=>"\xC0", "SPC("=>"\xC3", "SCRN("=>"\xD7");
    for($position = 0; $position < $length;)
    {
        $character = $source[$position];
        if($character === '"')
        {
            $inString = !$inString;
            $bytes .= $character;
            $position++;
            continue;
        }
        if($inString || $inData)
        {
            $bytes .= $character;
            $position++;
            continue;
        }
        if(ctype_space($character))
        {
            $position++;
            continue;
        }

        $matchedSpecial = false;
        foreach($specialTokens as $keyword => $token)
        {
            if(strncasecmp(substr($source, $position), $keyword, strlen($keyword)) === 0)
            {
                $bytes .= $token;
                $position += strlen($keyword);
                $matchedSpecial = true;
                break;
            }
        }
        if($matchedSpecial)
            continue;
        if($character === "?")
        {
            $bytes .= "\xBA";
            $position++;
            continue;
        }

        if(preg_match('/\G[A-Z][A-Z0-9]*\$?/i', $source, $match, 0, $position))
        {
            $word = strtoupper($match[0]);
            $matchedToken = null;
            foreach($wordTokens as $keyword => $token)
            {
                if(strncasecmp(substr($source, $position), $keyword, strlen($keyword)) === 0)
                {
                    $following = $source[$position + strlen($keyword)] ?? "";
                    if($following === "" || !preg_match('/[A-Z0-9$]/i', $following))
                    {
                        $matchedToken = array($keyword, $token);
                        break;
                    }
                }
            }

            if($matchedToken !== null)
            {
                $bytes .= $matchedToken[1];
                $position += strlen($matchedToken[0]);
                if($matchedToken[0] === "DATA")
                    $inData = true;
                elseif($matchedToken[0] === "REM")
                {
                    $bytes .= substr($source, $position);
                    return $bytes;
                }
                continue;
            }

            $bytes .= $word;
            $position += strlen($match[0]);
            continue;
        }

        if(isset($singleCharacterTokens[$character]))
            $bytes .= $singleCharacterTokens[$character];
        elseif(ord($character) < 0x20 || ord($character) > 0x7E)
            Error("Apple II Applesoft line ".$lineNumber." contains a non-ASCII source character.");
        else
            $bytes .= $character;
        $position++;
    }

    if($inString)
        Error("Apple II Applesoft line ".$lineNumber." has an unterminated string.");
    return $bytes;
}

function apple2ApplesoftSplitStatements($source, $lineNumber)
{
    $statements = array();
    $current = "";
    $inString = false;
    for($position = 0; $position < strlen($source); $position++)
    {
        $character = $source[$position];
        if(preg_match('/^REM(?:\s|$)/i', ltrim($current)))
        {
            $current .= $character;
            continue;
        }
        if($character === '"')
            $inString = !$inString;

        if($character === ":" && !$inString)
        {
            if(trim($current) === "")
                Error("Apple II Applesoft line ".$lineNumber." contains an empty statement before a colon.");
            $statements[] = trim($current);
            $current = "";
        }
        else
            $current .= $character;
    }

    if($inString)
        Error("Apple II Applesoft line ".$lineNumber." has an unterminated string.");
    if(trim($current) === "")
        Error("Apple II Applesoft line ".$lineNumber." ends with an empty statement.");
    $statements[] = trim($current);
    return $statements;
}

function apple2ApplesoftEncodeProgram($basicLines)
{
    $program = "";
    $address = 0x0801;
    $lastLineNumber = -1;
    foreach($basicLines as $index => $line)
    {
        $line = rtrim($line, " \t\r\n");
        if(trim($line) === "")
            continue;
        if(!preg_match('/^\s*(\d+)\s*(.*)$/s', $line, $match))
            Error("Apple II Applesoft line ".($index + 1)." must start with a line number.");

        $lineNumber = (int)$match[1];
        if($lineNumber < 0 || $lineNumber > 63999)
            Error("Apple II Applesoft line numbers must be in the range 0 to 63999.");
        if($lineNumber <= $lastLineNumber)
            Error("Apple II Applesoft line ".$lineNumber." must be greater than the previous line number.");

        $source = $match[2];
        if(strlen($source) > 239)
            Error("Apple II Applesoft line ".$lineNumber." exceeds the 239-character source-line limit.");
        if(preg_match('/[^\x20-\x7E\t]/', $source))
            Error("Apple II Applesoft line ".$lineNumber." contains a non-ASCII source character.");
        $source = str_replace("\t", " ", $source);
        if(trim($source) === "")
            continue;

        $statements = apple2ApplesoftSplitStatements($source, $lineNumber);
        $statementBytes = "";
        foreach($statements as $statementIndex => $statement)
        {
            if($statementIndex > 0)
                $statementBytes .= ":";
            $statementBytes .= apple2ApplesoftTokenizeStatement($statement, $lineNumber);
        }

        $lineBody = pack('v', $lineNumber).$statementBytes."\0";
        $nextAddress = $address + 2 + strlen($lineBody);
        if(strlen($lineBody) + 2 > 255)
            Error("Apple II Applesoft line ".$lineNumber." exceeds the 255-byte tokenized line limit.");
        if($nextAddress > 0xFFFF)
            Error("Apple II Applesoft program exceeds the 64 KB address space.");
        $program .= pack('v', $nextAddress).$lineBody;
        $address = $nextAddress;
        $lastLineNumber = $lineNumber;
    }

    if($program === "")
        Error("Apple II Applesoft BASIC needs at least one numbered program line.");
    if($address > 0xFFFE)
        Error("Apple II Applesoft program leaves no room for its end-of-program pointer.");
    $program .= "\0\0";
    return array("program"=>$program, "file"=>$program);
}

function apple2ApplesoftWriteCassetteWav($filename, $program, $parseOptions)
{
    $wave = wavOpen($filename, $parseOptions->wavRate, $parseOptions->wavInvert);
    $ticks = 0;
    $high = false;
    apple2WavHold($wave, $ticks, 1000000, $wave["mid"]);
    apple2WavRecord($wave, $ticks, $high, pack('v', strlen($program))."\0");
    apple2WavRecord($wave, $ticks, $high, $program);
    wavClose($wave, true);
}

function writeApple2ApplesoftOutputs($basicLines, $parseOptions, $proDosOutput = false)
{
    $encoded = apple2ApplesoftEncodeProgram($basicLines);
    $base = apple2OutputBase($parseOptions->outputFilename);
    $files = array("bas"=>$base.".bas");
    if(isApple2CassetteMachine($parseOptions->machineType))
        $files["wav"] = $base.".wav";
    $files[$proDosOutput ? "po" : "dsk"] = $base.($proDosOutput ? ".po" : ".dsk");
    if($proDosOutput)
        $disk = apple2ProDosBuildDisk($encoded["program"], $files["bas"]);
    else
    {
        $diskFile = pack('v', strlen($encoded["file"])).$encoded["file"];
        $disk = apple2Dos33BuildDisk($diskFile, $files["bas"], 0x02);
    }

    if(@file_put_contents($files["bas"], $encoded["file"]) === false)
        Error("Unable to write Apple II Applesoft BASIC file ".$files["bas"].".");
    if(isset($files["wav"]))
        apple2ApplesoftWriteCassetteWav($files["wav"], $encoded["program"], $parseOptions);
    $diskPath = $files[$proDosOutput ? "po" : "dsk"];
    if(@file_put_contents($diskPath, $disk) === false)
        Error("Unable to write Apple II ".($proDosOutput ? "ProDOS" : "DOS 3.3")." disk image ".$diskPath.".");

    $parseOptions->outputFilename = $files["bas"];
    $parseOptions->outputFiles = array_values($files);
    if($parseOptions->verboseMode)
    {
        echo "Apple II Applesoft BASIC program: ".strlen($encoded["program"])." token bytes".PHP_EOL;
        if(isset($files["wav"]))
            echo "Apple II cassette WAV: ".$parseOptions->wavRate." Hz, three-byte Applesoft header".PHP_EOL;
        else
        echo "Apple IIc/IIgs cassette WAV omitted: no built-in cassette port".PHP_EOL;
        if($proDosOutput)
            echo "Apple IIgs PO: non-bootable ProDOS data disk with one Applesoft BASIC file".PHP_EOL;
        else
            echo "Apple II DSK: non-bootable DOS 3.3 data disk with one Applesoft type-A file".PHP_EOL;
    }
}
