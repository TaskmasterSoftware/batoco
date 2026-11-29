<?php

// BBC BASIC I/II/IV tokenized programs and Acorn UEF cassette images.

function isBbcMachine($machineType)
{
    return in_array(strtoupper($machineType), array("BBCMODELA", "BBCMICRO", "BBCMASTER", "ELECTRON"), true);
}

function bbcMachineProfile($machineType)
{
    $profiles = array(
        "BBCMODELA" => array(
            "name" => "BBC Micro Model A",
            "basic" => "I",
            "machineHint" => 0x00,
            "loadAddress" => 0x0E00
        ),
        "BBCMICRO" => array(
            "name" => "BBC Micro (Model B)",
            "basic" => "II",
            "machineHint" => 0x20,
            "loadAddress" => 0x1900
        ),
        "BBCMASTER" => array(
            "name" => "BBC Master",
            "basic" => "IV",
            "machineHint" => 0x30,
            "loadAddress" => 0x1900
        ),
        "ELECTRON" => array(
            "name" => "Acorn Electron",
            "basic" => "II",
            "machineHint" => 0x10,
            "loadAddress" => 0x0E00
        )
    );
    $machineType = strtoupper($machineType);
    if(!isset($profiles[$machineType]))
        Error("No BBC BASIC profile is defined for ".$machineType.".");
    return $profiles[$machineType];
}

function bbcBasicTokens($basicVersion)
{
    static $baseTokens = null;
    if($baseTokens === null)
    {
        $baseTokens = array(
            "AND"=>0x80, "DIV"=>0x81, "EOR"=>0x82, "MOD"=>0x83, "OR"=>0x84,
            "ERROR"=>0x85, "LINE"=>0x86, "OFF"=>0x87, "STEP"=>0x88, "SPC"=>0x89,
            "TAB("=>0x8A, "ELSE"=>0x8B, "THEN"=>0x8C, "OPENIN"=>0x8E,
            "PTR"=>0x8F, "PAGE"=>0x90, "TIME"=>0x91, "LOMEM"=>0x92, "HIMEM"=>0x93,
            "ABS"=>0x94, "ACS"=>0x95, "ADVAL"=>0x96, "ASC"=>0x97, "ASN"=>0x98,
            "ATN"=>0x99, "BGET"=>0x9A, "COS"=>0x9B, "COUNT"=>0x9C, "DEG"=>0x9D,
            "ERL"=>0x9E, "ERR"=>0x9F, "EVAL"=>0xA0, "EXP"=>0xA1, "EXT"=>0xA2,
            "FALSE"=>0xA3, "FN"=>0xA4, "GET"=>0xA5, "INKEY"=>0xA6, "INSTR("=>0xA7,
            "INT"=>0xA8, "LEN"=>0xA9, "LN"=>0xAA, "LOG"=>0xAB, "NOT"=>0xAC,
            "OPENUP"=>0xAD, "OPENOUT"=>0xAE, "PI"=>0xAF, "POINT("=>0xB0, "POS"=>0xB1,
            "RAD"=>0xB2, "RND"=>0xB3, "SGN"=>0xB4, "SIN"=>0xB5, "SQR"=>0xB6,
            "TAN"=>0xB7, "TO"=>0xB8, "TRUE"=>0xB9, "USR"=>0xBA, "VAL"=>0xBB,
            "VPOS"=>0xBC, "CHR$"=>0xBD, "GET$"=>0xBE, "INKEY$"=>0xBF,
            "LEFT$("=>0xC0, "MID$("=>0xC1, "RIGHT$("=>0xC2, "STR$"=>0xC3,
            "STRING$("=>0xC4, "EOF"=>0xC5, "AUTO"=>0xC6, "DELETE"=>0xC7,
            "LOAD"=>0xC8, "LIST"=>0xC9, "NEW"=>0xCA, "OLD"=>0xCB, "RENUMBER"=>0xCC,
            "SAVE"=>0xCD, "SOUND"=>0xD4, "BPUT"=>0xD5, "CALL"=>0xD6, "CHAIN"=>0xD7,
            "CLEAR"=>0xD8, "CLOSE"=>0xD9, "CLG"=>0xDA, "CLS"=>0xDB, "DATA"=>0xDC,
            "DEF"=>0xDD, "DIM"=>0xDE, "DRAW"=>0xDF, "END"=>0xE0, "ENDPROC"=>0xE1,
            "ENVELOPE"=>0xE2, "FOR"=>0xE3, "GOSUB"=>0xE4, "GOTO"=>0xE5, "GCOL"=>0xE6,
            "IF"=>0xE7, "INPUT"=>0xE8, "LET"=>0xE9, "LOCAL"=>0xEA, "MODE"=>0xEB,
            "MOVE"=>0xEC, "NEXT"=>0xED, "ON"=>0xEE, "VDU"=>0xEF, "PLOT"=>0xF0,
            "PRINT"=>0xF1, "PROC"=>0xF2, "READ"=>0xF3, "REM"=>0xF4, "REPEAT"=>0xF5,
            "REPORT"=>0xF6, "RESTORE"=>0xF7, "RETURN"=>0xF8, "RUN"=>0xF9,
            "STOP"=>0xFA, "COLOUR"=>0xFB, "TRACE"=>0xFC, "UNTIL"=>0xFD,
            "WIDTH"=>0xFE, "OSCLI"=>0xFF
        );
    }
    $tokens = $baseTokens;
    if($basicVersion === "I")
    {
        // BASIC I used OPENIN for the update operation that BASIC II calls OPENUP.
        $tokens["OPENIN"] = 0xAD;
        unset($tokens["OPENUP"], $tokens["OSCLI"]);
    }
    if($basicVersion === "IV")
        $tokens["EDIT"] = 0xCE;
    return $tokens;
}

function bbcUnsupportedKeywordTokens($basicVersion)
{
    $unsupported = array();
    if($basicVersion === "I")
        $unsupported = array("OPENUP" => 0xAD, "OSCLI" => 0xFF);
    if($basicVersion !== "IV")
        $unsupported["EDIT"] = 0xCE;
    return $unsupported;
}

function bbcKeywordFlags($keyword)
{
    static $conditional = array(
        "PTR", "PAGE", "TIME", "LOMEM", "HIMEM", "BGET", "COUNT", "ERL", "ERR", "EXT",
        "FALSE", "PI", "POS", "RND", "TRUE", "VPOS", "EOF", "NEW", "OLD", "END",
        "ENDPROC", "REPORT", "RETURN", "RUN", "STOP", "BPUT", "CLEAR", "CLOSE", "CLG", "CLS"
    );
    static $middle = array(
        "PTR", "PAGE", "TIME", "LOMEM", "HIMEM", "LOAD", "SAVE", "SOUND", "BPUT", "CALL",
        "CHAIN", "CLOSE", "DIM", "DRAW", "ENVELOPE", "FOR", "GOSUB", "GOTO", "GCOL", "IF",
        "INPUT", "LOCAL", "MODE", "MOVE", "NEXT", "ON", "VDU", "PLOT", "PRINT", "PROC",
        "READ", "REPEAT", "RESTORE", "COLOUR", "TRACE", "UNTIL", "WIDTH", "OSCLI"
    );
    static $lineNumbers = array(
        "ELSE", "THEN", "AUTO", "DELETE", "LIST", "RENUMBER", "GOSUB", "GOTO", "RESTORE", "TRACE"
    );
    static $commonAbbreviations = array("AND", "TIME", "ENDPROC", "PRINT", "PROC", "REPEAT");

    return array(
        "conditional" => in_array($keyword, $conditional, true),
        "middle" => in_array($keyword, $middle, true),
        "start" => in_array($keyword, array("ERROR", "ELSE", "THEN", "LET"), true),
        "literal" => in_array($keyword, array("REM", "DATA"), true),
        "lineNumber" => in_array($keyword, $lineNumbers, true),
        "functionOrProcedure" => in_array($keyword, array("FN", "PROC"), true),
        "pseudoVariable" => in_array($keyword, array("PTR", "PAGE", "TIME", "LOMEM", "HIMEM"), true),
        "commonAbbreviation" => in_array($keyword, $commonAbbreviations, true)
    );
}

function bbcKeywordEntries($basicVersion)
{
    static $cache = array();
    if(isset($cache[$basicVersion]))
        return $cache[$basicVersion];

    $entries = array();
    $unsupported = bbcUnsupportedKeywordTokens($basicVersion);
    $tokens = array_merge(bbcBasicTokens($basicVersion), $unsupported);
    foreach($tokens as $keyword => $token)
        $entries[] = array(
            "name" => $keyword,
            "token" => $token,
            "flags" => bbcKeywordFlags($keyword),
            "unsupported" => isset($unsupported[$keyword])
        );

    usort($entries, function($a, $b) {
        if($a["flags"]["commonAbbreviation"] !== $b["flags"]["commonAbbreviation"])
            return $a["flags"]["commonAbbreviation"] ? -1 : 1;
        if(strlen($a["name"]) !== strlen($b["name"]))
            return strlen($b["name"]) <=> strlen($a["name"]);
        return $a["token"] <=> $b["token"];
    });
    $cache[$basicVersion] = $entries;
    return $entries;
}

function bbcIsIdentifierChar($character)
{
    return preg_match('/^[A-Za-z0-9_`]$/', $character) === 1;
}

function bbcKeywordMatch($text, $position, $entries)
{
    $length = strlen($text);
    foreach($entries as $entry)
    {
        $keywordLength = strlen($entry["name"]);
        if($position + $keywordLength > $length)
            continue;
        if(strncasecmp(substr($text, $position, $keywordLength), $entry["name"], $keywordLength) !== 0)
            continue;
        $next = $position + $keywordLength;
        if($entry["flags"]["conditional"] && $next < $length && bbcIsIdentifierChar($text[$next]))
            continue;
        return array($entry, $keywordLength);
    }

    $end = $position;
    while($end < $length && preg_match('/^[A-Za-z]$/', $text[$end]))
        $end++;
    if($end === $position || $end >= $length || $text[$end] !== '.')
        return null;

    $prefix = strtoupper(substr($text, $position, $end - $position));
    $unsupportedMatch = null;
    foreach($entries as $entry)
    {
        if(preg_match('/^[A-Z]+$/', $entry["name"])
            && strlen($entry["name"]) > strlen($prefix)
            && strpos($entry["name"], $prefix) === 0)
        {
            if($entry["unsupported"])
            {
                if($unsupportedMatch === null)
                    $unsupportedMatch = array($entry, $end - $position + 1);
                continue;
            }
            return array($entry, $end - $position + 1);
        }
    }
    return $unsupportedMatch;
}

function bbcAppendSourceByte(&$output, $character, $lineNumber)
{
    $byte = ord($character);
    if($byte > 0x7F)
        Error("BBC BASIC line ".$lineNumber." contains a non-ASCII character. Use BBC-compatible 7-bit text.");
    $output .= chr($byte);
}

function bbcEncodeLineReference($lineNumber)
{
    $top = (((($lineNumber & 0x00C0) >> 2) | (($lineNumber & 0xC000) >> 12)) ^ 0x54);
    return chr(0x8D).chr($top).chr(($lineNumber & 0x3F) | 0x40).chr((($lineNumber >> 8) & 0x3F) | 0x40);
}

function bbcTokenizeLine($text, $basicVersion, $lineNumber)
{
    $entries = bbcKeywordEntries($basicVersion);
    $output = "";
    $position = 0;
    $length = strlen($text);
    $state = "start";
    $expectLineNumber = false;

    while($position < $length)
    {
        $character = $text[$position];
        if(ord($character) > 0x7F)
            Error("BBC BASIC line ".$lineNumber." contains a non-ASCII character. Use BBC-compatible 7-bit text.");

        if($state === "string" || $state === "literal")
        {
            bbcAppendSourceByte($output, $character, $lineNumber);
            $position++;
            if($state === "string" && $character === '"')
                $state = "middle";
            continue;
        }

        if($character === '"')
        {
            $output .= $character;
            $position++;
            $state = "string";
            continue;
        }
        if($character === '*' && $state === "start")
        {
            $output .= $character;
            $position++;
            $state = "literal";
            continue;
        }
        if($expectLineNumber && ctype_digit($character))
        {
            $start = $position;
            while($position < $length && ctype_digit($text[$position]))
                $position++;
            $target = (int)substr($text, $start, $position - $start);
            if($target > 32767)
                Error("BBC BASIC line ".$lineNumber." has a line reference above 32767.");
            $output .= bbcEncodeLineReference($target);
            $state = "middle";
            continue;
        }
        if($character === '&')
        {
            bbcAppendSourceByte($output, $character, $lineNumber);
            $position++;
            while($position < $length && ctype_xdigit($text[$position]))
            {
                bbcAppendSourceByte($output, $text[$position], $lineNumber);
                $position++;
            }
            $expectLineNumber = false;
            $state = "middle";
            continue;
        }

        if(ctype_alpha($character) || $character === '_' || $character === '`')
        {
            $match = bbcKeywordMatch($text, $position, $entries);
            if($match !== null)
            {
                list($entry, $consumed) = $match;
                if($entry["unsupported"])
                    Error("BBC BASIC ".$basicVersion." does not support ".$entry["name"].".");
                $token = $entry["token"];
                if($entry["flags"]["pseudoVariable"] && $state === "start")
                    $token += 0x40;
                $output .= chr($token);
                $position += $consumed;
                if($entry["flags"]["functionOrProcedure"])
                {
                    while($position < $length && bbcIsIdentifierChar($text[$position]))
                    {
                        bbcAppendSourceByte($output, $text[$position], $lineNumber);
                        $position++;
                    }
                }
                $expectLineNumber = $entry["flags"]["lineNumber"];
                if($entry["flags"]["literal"])
                    $state = "literal";
                elseif($entry["flags"]["start"])
                    $state = "start";
                elseif($entry["flags"]["middle"])
                    $state = "middle";
                continue;
            }
            while($position < $length && bbcIsIdentifierChar($text[$position]))
            {
                bbcAppendSourceByte($output, $text[$position], $lineNumber);
                $position++;
            }
            $expectLineNumber = false;
            $state = "middle";
            continue;
        }

        if($character === ':')
        {
            $output .= $character;
            $position++;
            $expectLineNumber = false;
            $state = "start";
            continue;
        }
        if(ctype_space($character) || $character === ',')
        {
            bbcAppendSourceByte($output, $character, $lineNumber);
            $position++;
            continue;
        }

        bbcAppendSourceByte($output, $character, $lineNumber);
        $position++;
        if(!ctype_digit($character))
            $expectLineNumber = false;
        $state = "middle";
    }

    return $output;
}

function bbcEncodeProgram($basicLines, $profile)
{
    $program = "";
    $lastLineNumber = -1;
    foreach($basicLines as $index => $line)
    {
        $line = rtrim($line, " \t\r\n");
        if(trim($line) === "")
            continue;
        if(!preg_match('/^\s*(\d+)\s*(.*)$/s', $line, $match))
            Error("BBC BASIC line ".($index + 1)." must start with a line number.");

        $lineNumber = (int)$match[1];
        if($lineNumber > 32767)
            Error("BBC BASIC line number ".$lineNumber." is above 32767.");
        if($lineNumber <= $lastLineNumber)
            Error("BBC BASIC line ".$lineNumber." must be greater than the previous line number.");
        $source = $match[2];
        if(trim($source) === "")
            continue;

        $content = bbcTokenizeLine($source, $profile["basic"], $lineNumber);
        $recordLength = 4 + strlen($content);
        if($recordLength > 255)
            Error("BBC BASIC line ".$lineNumber." is too long after tokenization (maximum 255 bytes).");
        $program .= chr(0x0D).chr(($lineNumber >> 8) & 0xFF).chr($lineNumber & 0xFF).chr($recordLength).$content;
        $lastLineNumber = $lineNumber;
    }
    return $program."\x0D\xFF";
}

function bbcCrc16($data)
{
    $crc = 0;
    $length = strlen($data);
    for($i = 0; $i < $length; $i++)
    {
        $crc ^= ord($data[$i]) << 8;
        for($bit = 0; $bit < 8; $bit++)
            $crc = ($crc & 0x8000) ? (($crc << 1) ^ 0x1021) & 0xFFFF : ($crc << 1) & 0xFFFF;
    }
    return $crc;
}

function bbcUefChunk($id, $data)
{
    return pack('vV', $id, strlen($data)).$data;
}

function bbcTapeBlock($filename, $data, $blockNumber, $loadAddress, $lastBlock)
{
    $blockLoadAddress = 0xFFFF0000 | (($loadAddress + $blockNumber * 256) & 0xFFFF);
    $execAddress = 0xFFFF0000 | ($loadAddress & 0xFFFF);
    $flag = $lastBlock ? 0x80 : 0x00;
    $header = $filename."\0".pack('V', $blockLoadAddress).pack('V', $execAddress)
        .pack('v2C', $blockNumber, strlen($data), $flag).pack('V', 0);
    $block = "\x2A".$header.pack('n', bbcCrc16($header)).$data;
    if($data !== "")
        $block .= pack('n', bbcCrc16($data));
    return $block;
}

function bbcTapeFilename($candidate)
{
    $name = strtoupper(preg_replace('/[^A-Za-z0-9 _-]/', '', $candidate));
    $name = substr(trim($name), 0, 10);
    return $name === "" ? "PROGRAM" : $name;
}

function bbcBuildUef($program, $profile, $tapeFilename)
{
    $uef = "UEF File!\0\x0A\x00";
    $uef .= bbcUefChunk(0x0000, "BATOCO PHP ".VERSION_NUMBER."\0");
    $uef .= bbcUefChunk(0x0005, chr($profile["machineHint"]));
    $chunks = array();
    $filename = bbcTapeFilename($tapeFilename);
    $blocks = str_split($program, 256);
    foreach($blocks as $index => $data)
    {
        $isLast = $index === count($blocks) - 1;
        $block = bbcTapeBlock($filename, $data, $index, $profile["loadAddress"], $isLast);
        // Five seconds of 2400 Hz carrier, including the Acorn dummy byte.
        $chunks[] = bbcUefChunk(0x0111, pack('v2', 4, 11996));
        $chunks[] = bbcUefChunk(0x0100, $block);
        // The trailer tone and inter-block pause are accepted by standard UEF readers.
        $chunks[] = bbcUefChunk(0x0110, pack('v', 12000));
        if(!$isLast)
            $chunks[] = bbcUefChunk(0x0116, pack('g', 0.25));
    }
    $chunks[] = bbcUefChunk(0x0116, pack('g', 1.0));
    return $uef.implode('', $chunks);
}

function writeBbcOutputs($basicLines, &$parseOptions)
{
    if(count($parseOptions->varSpecs) > 0)
        Error("#!basic-vars:, #!basic-dim: and #!basic-array: are not supported for BBC BASIC output.");
    if($parseOptions->outputRawFileMode || $parseOptions->outputPlus3DOSFileMode)
        Error("BBC BASIC output always creates both a tokenized .bbc file and a .uef tape image; -r and -3 are not available.");
    if($parseOptions->outputTZX || $parseOptions->outputWav || $parseOptions->outputD64)
        Error("BBC BASIC output creates UEF tape images; TZX, WAV, and D64 output are not available for BBC machines.");
    if($parseOptions->parseREM)
        Error("The -f option is not available for BBC BASIC output; REM text is preserved literally.");
    if($parseOptions->commodoreSwapCase)
        Error("The -cs option is only available for Commodore output.");
    if($parseOptions->diskName !== null)
        Error("The -dn option is only available for C64 disk images.");
    if($parseOptions->autostartLine != 0x8000)
        Error("Auto-start lines are not supported for BBC BASIC output.");

    $profile = bbcMachineProfile($parseOptions->machineType);
    if($parseOptions->verboseMode)
        echo "Using ".$profile["name"]." BASIC ".$profile["basic"].PHP_EOL;

    $program = bbcEncodeProgram($basicLines, $profile);
    $nativeFilename = changeExtension($parseOptions->outputFilename, "bbc");
    $uefFilename = changeExtension($parseOptions->outputFilename, "uef");
    $tapeFilename = $parseOptions->spectrumFilename !== WAV_TAPE_NAME_DEFAULT
        ? $parseOptions->spectrumFilename
        : pathinfo($nativeFilename, PATHINFO_FILENAME);
    $uef = bbcBuildUef($program, $profile, $tapeFilename);

    if(file_put_contents($nativeFilename, $program) === false)
        Error("Unable to write ".$nativeFilename);
    if(file_put_contents($uefFilename, $uef) === false)
        Error("Unable to write ".$uefFilename);

    $parseOptions->outputFilename = $nativeFilename;
    $parseOptions->outputFiles = array($nativeFilename, $uefFilename);
    echo "Done: wrote ".$nativeFilename." and ".$uefFilename.".".PHP_EOL;
}
