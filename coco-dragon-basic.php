<?php

// Tandy Color Computer and Dragon BASIC listings, cassette images, and audio.

define("COCODRAGON_BASIC_START", 0x1E00);
define("COCODRAGON_RAM_END", 0x8000);
define("COCODRAGON_CAS_LEADER_BYTES", 128);
define("COCODRAGON_CAS_BLOCK_BYTES", 255);

function isCocoDragonMachine($machineType)
{
    return in_array(strtoupper($machineType), array("COCO1", "COCO2", "DRAGON32", "DRAGON64"), true);
}

function cocoDragonProfile($machineType)
{
    $profiles = array(
        "COCO1" => array("family" => "CoCo", "label" => "Tandy Color Computer 1"),
        "COCO2" => array("family" => "CoCo", "label" => "Tandy Color Computer 2"),
        "DRAGON32" => array("family" => "Dragon", "label" => "Dragon 32"),
        "DRAGON64" => array("family" => "Dragon", "label" => "Dragon 64")
    );
    $machineType = strtoupper($machineType);
    if(!isset($profiles[$machineType]))
        Error("No Tandy Color Computer or Dragon profile is defined for ".$machineType.".");
    return $profiles[$machineType];
}

function cocoDragonCommandTokens($family)
{
    if($family === "CoCo")
    {
        return array(
            "FOR"=>0x80, "GO"=>0x81, "REM"=>0x82, "'"=>0x83, "ELSE"=>0x84, "IF"=>0x85,
            "DATA"=>0x86, "PRINT"=>0x87, "ON"=>0x88, "INPUT"=>0x89, "END"=>0x8A,
            "NEXT"=>0x8B, "DIM"=>0x8C, "READ"=>0x8D, "RUN"=>0x8E, "RESTORE"=>0x8F,
            "RETURN"=>0x90, "STOP"=>0x91, "POKE"=>0x92, "CONT"=>0x93, "LIST"=>0x94,
            "CLEAR"=>0x95, "NEW"=>0x96, "CLOAD"=>0x97, "CSAVE"=>0x98, "OPEN"=>0x99,
            "CLOSE"=>0x9A, "LLIST"=>0x9B, "SET"=>0x9C, "RESET"=>0x9D, "CLS"=>0x9E,
            "MOTOR"=>0x9F, "SOUND"=>0xA0, "AUDIO"=>0xA1, "EXEC"=>0xA2, "SKIPF"=>0xA3,
            "TAB("=>0xA4, "TO"=>0xA5, "SUB"=>0xA6, "THEN"=>0xA7, "NOT"=>0xA8,
            "STEP"=>0xA9, "OFF"=>0xAA, "+"=>0xAB, "-"=>0xAC, "*"=>0xAD, "/"=>0xAE,
            "^"=>0xAF, "AND"=>0xB0, "OR"=>0xB1, ">"=>0xB2, "="=>0xB3, "<"=>0xB4,
            "DEL"=>0xB5, "EDIT"=>0xB6, "TRON"=>0xB7, "TROFF"=>0xB8, "DEF"=>0xB9,
            "LET"=>0xBA, "LINE"=>0xBB, "PCLS"=>0xBC, "PSET"=>0xBD, "PRESET"=>0xBE,
            "SCREEN"=>0xBF, "PCLEAR"=>0xC0, "COLOR"=>0xC1, "CIRCLE"=>0xC2,
            "PAINT"=>0xC3, "GET"=>0xC4, "PUT"=>0xC5, "DRAW"=>0xC6, "PCOPY"=>0xC7,
            "PMODE"=>0xC8, "PLAY"=>0xC9, "DLOAD"=>0xCA, "RENUM"=>0xCB, "FN"=>0xCC,
            "USING"=>0xCD
        );
    }

    return array(
        "FOR"=>0x80, "GO"=>0x81, "REM"=>0x82, "'"=>0x83, "ELSE"=>0x84, "IF"=>0x85,
        "DATA"=>0x86, "PRINT"=>0x87, "ON"=>0x88, "INPUT"=>0x89, "END"=>0x8A,
        "NEXT"=>0x8B, "DIM"=>0x8C, "READ"=>0x8D, "LET"=>0x8E, "RUN"=>0x8F,
        "RESTORE"=>0x90, "RETURN"=>0x91, "STOP"=>0x92, "POKE"=>0x93, "CONT"=>0x94,
        "LIST"=>0x95, "CLEAR"=>0x96, "NEW"=>0x97, "DEF"=>0x98, "CLOAD"=>0x99,
        "CSAVE"=>0x9A, "OPEN"=>0x9B, "CLOSE"=>0x9C, "LLIST"=>0x9D, "SET"=>0x9E,
        "RESET"=>0x9F, "CLS"=>0xA0, "MOTOR"=>0xA1, "SOUND"=>0xA2, "AUDIO"=>0xA3,
        "EXEC"=>0xA4, "SKIPF"=>0xA5, "DEL"=>0xA6, "EDIT"=>0xA7, "TRON"=>0xA8,
        "TROFF"=>0xA9, "LINE"=>0xAA, "PCLS"=>0xAB, "PSET"=>0xAC, "PRESET"=>0xAD,
        "SCREEN"=>0xAE, "PCLEAR"=>0xAF, "COLOR"=>0xB0, "CIRCLE"=>0xB1, "PAINT"=>0xB2,
        "GET"=>0xB3, "PUT"=>0xB4, "DRAW"=>0xB5, "PCOPY"=>0xB6, "PMODE"=>0xB7,
        "PLAY"=>0xB8, "DLOAD"=>0xB9, "RENUM"=>0xBA, "TAB("=>0xBB, "TO"=>0xBC,
        "SUB"=>0xBD, "FN"=>0xBE, "THEN"=>0xBF, "NOT"=>0xC0, "STEP"=>0xC1,
        "OFF"=>0xC2, "+"=>0xC3, "-"=>0xC4, "*"=>0xC5, "/"=>0xC6, "^"=>0xC7,
        "AND"=>0xC8, "OR"=>0xC9, ">"=>0xCA, "="=>0xCB, "<"=>0xCC, "USING"=>0xCD
    );
}

function cocoDragonFunctionTokens($family)
{
    if($family === "CoCo")
    {
        $functions = array(
            "SGN"=>0x80, "INT"=>0x81, "ABS"=>0x82, "USR"=>0x83, "RND"=>0x84,
            "SIN"=>0x85, "PEEK"=>0x86, "LEN"=>0x87, "STR$"=>0x88, "VAL"=>0x89,
            "ASC"=>0x8A, "CHR$"=>0x8B, "EOF"=>0x8C, "JOYSTK"=>0x8D, "LEFT$"=>0x8E,
            "RIGHT$"=>0x8F, "MID$"=>0x90, "POINT"=>0x91, "INKEY$"=>0x92, "MEM"=>0x93,
            "ATN"=>0x94, "COS"=>0x95, "TAN"=>0x96, "EXP"=>0x97, "FIX"=>0x98,
            "LOG"=>0x99, "POS"=>0x9A, "SQR"=>0x9B, "HEX$"=>0x9C, "VARPTR"=>0x9D,
            "INSTR"=>0x9E, "TIMER"=>0x9F, "PPOINT"=>0xA0, "STRING$"=>0xA1
        );
    }
    else
    {
        $functions = array(
            "SGN"=>0x80, "INT"=>0x81, "ABS"=>0x82, "POS"=>0x83, "RND"=>0x84,
            "SQR"=>0x85, "LOG"=>0x86, "EXP"=>0x87, "SIN"=>0x88, "COS"=>0x89,
            "TAN"=>0x8A, "ATN"=>0x8B, "PEEK"=>0x8C, "LEN"=>0x8D, "STR$"=>0x8E,
            "VAL"=>0x8F, "ASC"=>0x90, "CHR$"=>0x91, "EOF"=>0x92, "JOYSTK"=>0x93,
            "FIX"=>0x94, "HEX$"=>0x95, "LEFT$"=>0x96, "RIGHT$"=>0x97, "MID$"=>0x98,
            "POINT"=>0x99, "INKEY$"=>0x9A, "MEM"=>0x9B, "VARPTR"=>0x9C, "INSTR"=>0x9D,
            "TIMER"=>0x9E, "PPOINT"=>0x9F, "STRING$"=>0xA0, "USR"=>0xA1
        );
    }

    return $functions;
}

function cocoDragonSortedTokens($family)
{
    $tokens = array();
    foreach(cocoDragonCommandTokens($family) as $keyword => $token)
        $tokens[$keyword] = chr($token);
    foreach(cocoDragonFunctionTokens($family) as $keyword => $token)
        $tokens[$keyword] = "\xFF".chr($token);
    uksort($tokens, function($left, $right) {
        return strlen($right) - strlen($left);
    });
    return $tokens;
}

function cocoDragonEncodeLineText($text, $lineNumber, $family)
{
    $tokens = cocoDragonSortedTokens($family);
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
            Error("BASIC line ".$lineNumber." contains an unsupported control character.");
        if($byte > 0x7E)
            Error("BASIC line ".$lineNumber." contains a non-ASCII character.");
        if($character === "\t")
            $character = " ";

        if($inRemark)
        {
            $encoded .= $character;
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
        foreach($tokens as $keyword => $tokenBytes)
        {
            $keywordLength = strlen($keyword);
            if($keywordLength === 0 || $position + $keywordLength > $length)
                continue;
            if(strncasecmp(substr($text, $position, $keywordLength), $keyword, $keywordLength) !== 0)
                continue;

            $encoded .= $tokenBytes;
            $position += $keywordLength;
            if($keyword === "DATA")
                $inData = true;
            elseif($keyword === "REM" || $keyword === "'")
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
        Error("BASIC line ".$lineNumber." contains an unterminated string.");
    if(strlen($encoded) > 255)
        Error("BASIC line ".$lineNumber." exceeds the 255-byte line limit.");
    return $encoded;
}

function cocoDragonParseBasicLines($basicLines, $family)
{
    $lines = array();
    $lastLineNumber = -1;
    foreach($basicLines as $index => $sourceLine)
    {
        $sourceLine = rtrim($sourceLine, "\r\n");
        if(trim($sourceLine) === "")
            continue;
        if(!preg_match('/^\s*(\d+)\s*(.*)$/', $sourceLine, $matches))
            Error("BASIC line ".($index + 1)." is missing a line number.");

        $lineNumber = (int)$matches[1];
        if($lineNumber < 0 || $lineNumber > 32767)
            Error("BASIC line numbers must be from 0 through 32767; found ".$lineNumber.".");
        if($lineNumber <= $lastLineNumber)
            Error("BASIC line numbers must be in increasing order; found ".$lineNumber.".");

        $text = trim($matches[2]);
        if($text === "")
            Error("BASIC line ".$lineNumber." has no statement.");

        $lines[] = array(
            "number" => $lineNumber,
            "text" => $text,
            "encoded" => cocoDragonEncodeLineText($text, $lineNumber, $family)
        );
        $lastLineNumber = $lineNumber;
    }

    if(count($lines) === 0)
        Error("The BASIC program has no numbered lines.");
    return $lines;
}

function cocoDragonTokenizedProgram($lines)
{
    $program = "";
    $address = COCODRAGON_BASIC_START;
    foreach($lines as $line)
    {
        $nextAddress = $address + 4 + strlen($line["encoded"]) + 1;
        if($nextAddress + 2 > COCODRAGON_RAM_END)
            Error("The BASIC program exceeds the default 32 KB memory area.");

        $program .= pack("n", $nextAddress);
        $program .= pack("n", $line["number"]);
        $program .= $line["encoded"]."\0";
        $address = $nextAddress;
    }
    return $program."\0\0";
}

function cocoDragonOutputBase($filename)
{
    $extension = pathinfo($filename, PATHINFO_EXTENSION);
    if($extension === "")
        return $filename;
    return substr($filename, 0, -(strlen($extension) + 1));
}

function cocoDragonTapeName($parseOptions, $base)
{
    $explicit = $parseOptions->spectrumFilename !== WAV_TAPE_NAME_DEFAULT;
    $name = $explicit ? $parseOptions->spectrumFilename : pathinfo($base, PATHINFO_FILENAME);
    if(!$explicit)
    {
        $name = preg_replace('/[^\x20-\x7E]/', "", $name);
        if(trim($name) === "")
            $name = "BATOCO";
        $name = substr(strtoupper($name), 0, 8);
    }
    else
        $name = strtoupper($name);
    if($name === "" || strlen($name) > 8 || !preg_match('/^[\x20-\x7E]+$/', $name))
        Error("CoCo and Dragon cassette names must be 1 to 8 printable ASCII characters.");
    return str_pad($name, 8, " ", STR_PAD_RIGHT);
}

function cocoDragonCasBlock($type, $data)
{
    $length = strlen($data);
    if($length > 255)
        Error("A CoCo/Dragon cassette block cannot exceed 255 data bytes.");
    $checksum = ($type + $length + array_sum(array_values(unpack("C*", $data) ?: array()))) & 0xFF;
    return "\x55\x3C".chr($type).chr($length).$data.chr($checksum)."\x55";
}

function cocoDragonCasImage($program, $name)
{
    $header = $name."\0\0\0".pack("n", 0).pack("n", 0);
    $cas = str_repeat("\x55", COCODRAGON_CAS_LEADER_BYTES)
        .cocoDragonCasBlock(0x00, $header)
        .str_repeat("\x55", COCODRAGON_CAS_LEADER_BYTES);

    $programLength = strlen($program);
    for($offset = 0; $offset < $programLength; $offset += COCODRAGON_CAS_BLOCK_BYTES)
        $cas .= cocoDragonCasBlock(0x01, substr($program, $offset, COCODRAGON_CAS_BLOCK_BYTES));
    return $cas.cocoDragonCasBlock(0xFF, "");
}

function cocoDragonWavTone(&$wave, $frequency)
{
    $startSample = $wave["samples"];
    $wave["time"] += 1.0 / $frequency;
    $endSample = (int)round($wave["time"] * $wave["rate"]);
    $invert = $wave["high"] === 0x00 ? -1 : 1;
    $samples = "";
    $count = $endSample - $startSample;

    for($sample = 0; $sample < $count; $sample++)
    {
        $phase = 2 * M_PI * $frequency * (($sample + 0.5) / $wave["rate"]);
        $value = (int)round(0x80 + $invert * 120 * sin($phase));
        $samples .= chr(max(0, min(255, $value)));
    }

    $wave["buffer"] .= $samples;
    $wave["samples"] = $endSample;
    if(strlen($wave["buffer"]) > 65536)
    {
        fwrite($wave["fh"], $wave["buffer"]);
        $wave["buffer"] = "";
    }
}

function cocoDragonWavBytes(&$wave, $bytes)
{
    for($byteIndex = 0, $byteCount = strlen($bytes); $byteIndex < $byteCount; $byteIndex++)
    {
        $byte = ord($bytes[$byteIndex]);
        for($bit = 0; $bit < 8; $bit++)
        {
            $frequency = ($byte & (1 << $bit)) !== 0 ? 2400 : 1200;
            cocoDragonWavTone($wave, $frequency);
        }
    }
}

function cocoDragonWriteCassetteWav($filename, $name, $program, $parseOptions)
{
    $wave = wavOpen($filename, $parseOptions->wavRate, $parseOptions->wavInvert);
    cocoDragonWavBytes(
        $wave,
        str_repeat("\x55", COCODRAGON_CAS_LEADER_BYTES)
            .cocoDragonCasBlock(0x00, $name."\0\0\0".pack("n", 0).pack("n", 0))
    );
    wavLevel($wave, 0.5, $wave["mid"]);
    cocoDragonWavBytes($wave, str_repeat("\x55", COCODRAGON_CAS_LEADER_BYTES));

    $programLength = strlen($program);
    for($offset = 0; $offset < $programLength; $offset += COCODRAGON_CAS_BLOCK_BYTES)
        cocoDragonWavBytes($wave, cocoDragonCasBlock(0x01, substr($program, $offset, COCODRAGON_CAS_BLOCK_BYTES)));
    cocoDragonWavBytes($wave, cocoDragonCasBlock(0xFF, ""));
    wavClose($wave, true);
}

function writeCocoDragonOutputs($basicLines, &$parseOptions)
{
    if($parseOptions->outputRawFileMode || $parseOptions->outputPlus3DOSFileMode
        || $parseOptions->outputTZX || $parseOptions->outputD64 || $parseOptions->outputDsk
        || $parseOptions->outputCdt || $parseOptions->outputNextTap)
        Error("CoCo and Dragon BASIC always create ASCII .BAS, .CAS, and .WAV outputs; raw, disk, TZX, CDT, and +3DOS options are unavailable.");
    if($parseOptions->parseREM || $parseOptions->autostartLine != 0x8000
        || $parseOptions->commodoreSwapCase || $parseOptions->diskName !== null
        || $parseOptions->apple1BasicProfile !== null || count($parseOptions->varSpecs) > 0
        || count($parseOptions->varAliases) > 0 || $parseOptions->useLabels)
        Error("CoCo and Dragon BASIC do not use -a, -f, -cs, -dn, -ap, preloaded variables, aliases, or label mode.");

    $extension = strtoupper(pathinfo($parseOptions->outputFilename, PATHINFO_EXTENSION));
    if(!in_array($extension, array("BAS", "CAS", "WAV"), true))
        Error("CoCo and Dragon output must use a .BAS, .CAS, or .WAV filename.");

    $profile = cocoDragonProfile($parseOptions->machineType);
    $lines = cocoDragonParseBasicLines($basicLines, $profile["family"]);
    $program = cocoDragonTokenizedProgram($lines);
    $base = cocoDragonOutputBase($parseOptions->outputFilename);
    $name = cocoDragonTapeName($parseOptions, $base);
    $files = array(
        "bas" => $base.".bas",
        "cas" => $base.".cas",
        "wav" => $base.".wav"
    );
    $listing = "";
    foreach($lines as $line)
        $listing .= $line["number"]." ".$line["text"]."\r\n";
    $cassette = cocoDragonCasImage($program, $name);

    if(@file_put_contents($files["bas"], $listing) === false)
        Error("Unable to write ASCII BASIC listing ".$files["bas"].".");
    if(@file_put_contents($files["cas"], $cassette) === false)
        Error("Unable to write cassette image ".$files["cas"].".");
    cocoDragonWriteCassetteWav($files["wav"], $name, $program, $parseOptions);

    $parseOptions->outputFilename = $files["cas"];
    $parseOptions->outputFiles = array_values($files);
    if($parseOptions->verboseMode)
    {
        echo $profile["label"]." BASIC: ".count($lines)." lines, ".strlen($program)
            ." tokenized bytes, program area starts at $1E00".PHP_EOL;
        echo "Cassette: 1200/2400 Hz FSK, ".strlen($cassette)." CAS bytes".PHP_EOL;
    }
}
