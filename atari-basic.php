<?php

// Atari BASIC Revision A/B/C tokenized programs and standard CAS cassette images.

function isAtariMachine($machineType)
{
    return in_array(strtoupper($machineType), array(
        "ATARIBASICA", "ATARIBASICB", "ATARIBASICC",
        "ATARI400", "ATARI800", "ATARI600XL",
        "ATARI800XL", "ATARI800XLB", "ATARI800XLC", "ATARI65XE", "ATARI130XE", "ATARI800XE", "ATARIXEGS"
    ), true);
}

function atariMachineProfile($machineType)
{
    $profiles = array(
        "ATARIBASICA" => array("name" => "Atari BASIC", "basic" => "A"),
        "ATARIBASICB" => array("name" => "Atari BASIC", "basic" => "B"),
        "ATARIBASICC" => array("name" => "Atari BASIC", "basic" => "C"),
        "ATARI400" => array("name" => "Atari 400", "basic" => "A"),
        "ATARI800" => array("name" => "Atari 800", "basic" => "A"),
        "ATARI600XL" => array("name" => "Atari 600XL", "basic" => "B"),
        "ATARI800XLB" => array("name" => "Atari 800XL (Rev. B)", "basic" => "B"),
        "ATARI800XLC" => array("name" => "Atari 800XL (Rev. C)", "basic" => "C"),
        "ATARI65XE" => array("name" => "Atari 65XE", "basic" => "C"),
        "ATARI130XE" => array("name" => "Atari 130XE", "basic" => "C"),
        "ATARI800XE" => array("name" => "Atari 800XE", "basic" => "C"),
        "ATARIXEGS" => array("name" => "Atari XEGS", "basic" => "C")
    );
    $machineType = strtoupper($machineType);
    if($machineType === "ATARI800XL")
        Error("The Atari 800XL shipped with BASIC Rev. B and Rev. C; choose ATARI800XLB or ATARI800XLC.");
    if(!isset($profiles[$machineType]))
        Error("No Atari BASIC profile is defined for ".$machineType.".");
    return $profiles[$machineType];
}

function atariStatementTokens()
{
    return array(
        "REM"=>0x00, "END"=>0x15, "FOR"=>0x08, "NEXT"=>0x09, "DATA"=>0x01, "INPUT"=>0x02,
        "COLOR"=>0x03, "LIST"=>0x04, "ENTER"=>0x05, "LET"=>0x06, "IF"=>0x07,
        "GOTO"=>0x0A, "GO TO"=>0x0B, "GOSUB"=>0x0C, "TRAP"=>0x0D, "BYE"=>0x0E,
        "CONT"=>0x0F, "COM"=>0x10, "CLOSE"=>0x11, "CLR"=>0x12, "DEG"=>0x13,
        "DIM"=>0x14, "NEW"=>0x16, "OPEN"=>0x17, "LOAD"=>0x18, "SAVE"=>0x19,
        "STATUS"=>0x1A, "NOTE"=>0x1B, "POINT"=>0x1C, "XIO"=>0x1D, "ON"=>0x1E,
        "POKE"=>0x1F, "PRINT"=>0x20, "RAD"=>0x21, "READ"=>0x22, "RESTORE"=>0x23,
        "RETURN"=>0x24, "RUN"=>0x25, "STOP"=>0x26, "POP"=>0x27, "?"=>0x28,
        "GET"=>0x29, "PUT"=>0x2A, "GRAPHICS"=>0x2B, "PLOT"=>0x2C,
        "POSITION"=>0x2D, "DOS"=>0x2E, "DRAWTO"=>0x2F, "SETCOLOR"=>0x30,
        "LOCATE"=>0x31, "SOUND"=>0x32, "LPRINT"=>0x33, "CSAVE"=>0x34,
        "CLOAD"=>0x35, "ERROR"=>0x37
    );
}

function atariOperandTokens()
{
    return array(
        "STR$"=>0x3D, "CHR$"=>0x3E, "USR"=>0x3F, "ASC"=>0x40, "VAL"=>0x41,
        "LEN"=>0x42, "ADR"=>0x43, "ATN"=>0x44, "COS"=>0x45, "PEEK"=>0x46,
        "SIN"=>0x47, "RND"=>0x48, "FRE"=>0x49, "EXP"=>0x4A, "LOG"=>0x4B,
        "CLOG"=>0x4C, "SQR"=>0x4D, "SGN"=>0x4E, "ABS"=>0x4F, "INT"=>0x50,
        "PADDLE"=>0x51, "STICK"=>0x52, "PTRIG"=>0x53, "STRIG"=>0x54,
        "NOT"=>0x28, "OR"=>0x29, "AND"=>0x2A, "TO"=>0x19, "STEP"=>0x1A,
        "THEN"=>0x1B, "GOTO"=>0x17, "GOSUB"=>0x18,
        "<="=>0x1D, "<>"=>0x1E, ">="=>0x1F, "<"=>0x20, ">"=>0x21, "="=>0x22,
        "^"=>0x23, "*"=>0x24, "+"=>0x25, "-"=>0x26, "/"=>0x27,
        ","=>0x12, ":"=>0x14, ";"=>0x15, "#"=>0x1C, "("=>0x2B, ")"=>0x2C,
        "?"=>0x28
    );
}

function atariBcdNumber($text, $lineNumber)
{
    $number = (float)$text;
    if(!is_finite($number))
        Error("Atari BASIC line ".$lineNumber." contains a number outside the supported range.");
    if($number == 0.0)
        return str_repeat("\0", 6);

    $negative = $number < 0;
    $absolute = abs($number);
    if($absolute < 1.0e-99)
        return ($negative ? "\x80" : "\0").str_repeat("\0", 5);
    if($absolute >= 1.0e98)
        Error("Atari BASIC line ".$lineNumber." contains a number outside the supported BCD range.");

    for($index = 0; $index < 99; $index++)
    {
        $power = pow(10, 2 * ($index - 49));
        if($absolute < $power)
        {
            $mantissa = (int)floor(($absolute * 1.0e10 / $power) + 0.5);
            if($mantissa >= 10000000000)
            {
                $index++;
                if($index >= 99)
                    Error("Atari BASIC line ".$lineNumber." contains a number outside the supported BCD range.");
                $power = pow(10, 2 * ($index - 49));
                $mantissa = (int)floor(($absolute * 1.0e10 / $power) + 0.5);
            }
            $digits = str_pad((string)$mantissa, 10, "0", STR_PAD_LEFT);
            $packed = "";
            for($digit = 0; $digit < 10; $digit += 2)
                $packed .= chr(((int)$digits[$digit] << 4) | (int)$digits[$digit + 1]);
            return chr(0x0E + $index + ($negative ? 0x80 : 0)).$packed;
        }
    }
    Error("Atari BASIC line ".$lineNumber." contains a number outside the supported BCD range.");
}

function atariVariableIndex(&$variables, $name, $forceArray, $lineNumber)
{
    $name = strtoupper($name);
    if(strlen($name) > 120)
        Error("Atari BASIC line ".$lineNumber." has a variable name longer than 120 characters.");
    if(!isset($variables[$name]))
    {
        if(count($variables) >= 128)
            Error("Atari BASIC line ".$lineNumber." uses more than 128 variables.");
        $isString = substr($name, -1) === "$";
        $type = $forceArray ? ($isString ? "stringArray" : "array") : ($isString ? "string" : "scalar");
        $variables[$name] = array("index" => count($variables), "type" => $type);
    }
    elseif($forceArray)
    {
        $variables[$name]["type"] = substr($name, -1) === "$" ? "stringArray" : "array";
    }
    return $variables[$name]["index"];
}

function atariTokenizeExpression($source, $lineNumber, &$variables, $forceArray = false, $lineReference = null, $assignmentEquals = false)
{
    $operators = atariOperandTokens();
    $keywords = array_keys($operators);
    usort($keywords, function($left, $right) {
        return strlen($right) <=> strlen($left);
    });
    $statementTokens = atariStatementTokens();
    $statementKeywords = array_keys($statementTokens);
    usort($statementKeywords, function($left, $right) {
        return strlen($right) <=> strlen($left);
    });

    $output = "";
    $length = strlen($source);
    $position = 0;
    while($position < $length)
    {
        $character = $source[$position];
        if(ord($character) > 0x7F || ord($character) < 0x20 && $character !== "\t")
            Error("Atari BASIC line ".$lineNumber." contains a non-ASCII character.");

        if($character === '"')
        {
            $position++;
            $literal = "";
            $closed = false;
            while($position < $length)
            {
                $part = $source[$position++];
                if($part === '"')
                {
                    if($position < $length && $source[$position] === '"')
                    {
                        $literal .= '"';
                        $position++;
                        continue;
                    }
                    $closed = true;
                    break;
                }
                if(ord($part) > 0x7F || ord($part) < 0x20)
                    Error("Atari BASIC line ".$lineNumber." contains a non-ASCII string character.");
                $literal .= $part;
            }
            if(!$closed)
                Error("Atari BASIC line ".$lineNumber." contains an unterminated string.");
            $output .= "\x0F".$literal."\x9B";
            $lineReference = null;
            continue;
        }

        $remaining = substr($source, $position);
        if(preg_match('/^GO\s+TO(?![A-Za-z0-9$])/i', $remaining, $goToMatch))
        {
            $output .= "\x17";
            $position += strlen($goToMatch[0]);
            $lineReference = 0x17;
            continue;
        }
        if(preg_match('/^(?:\d+(?:\.\d*)?|\.\d+)(?:[Ee][+-]?\d+)?/', $remaining, $numberMatch))
        {
            if($lineReference !== null)
            {
                $target = (float)$numberMatch[0];
                if(!preg_match('/^\d+$/', $numberMatch[0]) || $target > 32767)
                    Error("Atari BASIC line ".$lineNumber." has an invalid line-number reference.");
                $output .= chr($lineReference).pack("v", (int)$target);
            }
            else
            {
                $output .= "\x0E".atariBcdNumber($numberMatch[0], $lineNumber);
            }
            $position += strlen($numberMatch[0]);
            continue;
        }

        if(preg_match('/^[A-Za-z][A-Za-z0-9]*\$?/', $remaining, $identifierMatch))
        {
            $identifier = strtoupper($identifierMatch[0]);
            $matched = null;
            foreach($keywords as $keyword)
            {
                if(strlen($keyword) > strlen($identifier))
                    continue;
                if(strncasecmp(substr($remaining, 0, strlen($keyword)), $keyword, strlen($keyword)) !== 0)
                    continue;
                $next = substr($remaining, strlen($keyword), 1);
                if(preg_match('/^[A-Za-z$]/', $next))
                    continue;
                $matched = $keyword;
                break;
            }
            if($matched !== null)
            {
                $token = $operators[$matched];
                $output .= chr($token);
                $position += strlen($matched);
                if(in_array($matched, array("GOTO", "GOSUB", "THEN"), true))
                    $lineReference = $matched === "GOSUB" ? 0x18 : 0x17;
                elseif($matched !== ",")
                    $lineReference = null;
                continue;
            }
            foreach($statementKeywords as $keyword)
            {
                if(strlen($keyword) > strlen($identifier))
                    continue;
                if(strncasecmp(substr($remaining, 0, strlen($keyword)), $keyword, strlen($keyword)) !== 0)
                    continue;
                $next = substr($remaining, strlen($keyword), 1);
                if(preg_match('/^[A-Za-z$]/', $next))
                    continue;
                $matched = $keyword;
                break;
            }
            if($matched !== null)
            {
                $output .= chr($statementTokens[$matched]);
                $position += strlen($matched);
                $lineReference = null;
                continue;
            }

            $identifierLength = strlen($identifierMatch[0]);
            $afterIdentifier = ltrim(substr($remaining, $identifierLength));
            $isArray = ($afterIdentifier !== "" && $afterIdentifier[0] === "(");
            $index = atariVariableIndex($variables, $identifier, $forceArray || $isArray, $lineNumber);
            $output .= chr(0x80 | $index);
            $position += $identifierLength;
            $forceArray = false;
            $lineReference = null;
            continue;
        }

        $matched = null;
        foreach($keywords as $keyword)
        {
            if(strncasecmp(substr($source, $position, strlen($keyword)), $keyword, strlen($keyword)) !== 0)
                continue;
            if(preg_match('/^[A-Za-z]/', $keyword))
            {
                if(strlen($keyword) <= 1)
                    continue;
                $previous = $position > 0 ? $source[$position - 1] : "";
                $next = substr($source, $position + strlen($keyword), 1);
                if(preg_match('/^[A-Za-z$]/', $previous) || preg_match('/^[A-Za-z$]/', $next))
                    continue;
            }
            $matched = $keyword;
            break;
        }
        if($matched !== null)
        {
            $token = $operators[$matched];
            if($matched === "=" && $assignmentEquals)
            {
                $token = 0x2D;
                $assignmentEquals = false;
            }
            $output .= chr($token);
            $position += strlen($matched);
            if(in_array($matched, array("GOTO", "GOSUB", "THEN"), true))
                $lineReference = $matched === "GOSUB" ? 0x18 : 0x17;
            elseif($matched !== ",")
                $lineReference = null;
            continue;
        }

        if($character === "?")
        {
            $output .= "\x28";
            $position++;
            $lineReference = null;
            continue;
        }

        if(ctype_space($character))
        {
            $output .= $character;
            $position++;
            continue;
        }
        Error("Atari BASIC line ".$lineNumber." contains an unsupported character: ".$character.".");
    }
    return $output;
}

function atariSplitStatements($source)
{
    $parts = array();
    $current = "";
    $quoted = false;
    $length = strlen($source);
    for($position = 0; $position < $length; $position++)
    {
        $character = $source[$position];
        if($character === '"')
        {
            if($quoted && $position + 1 < $length && $source[$position + 1] === '"')
            {
                $current .= '""';
                $position++;
                continue;
            }
            $quoted = !$quoted;
        }
        if($character === ":" && !$quoted)
        {
            if(preg_match('/^\s*REM\b/i', $current))
            {
                $current .= $character;
                continue;
            }
            $parts[] = trim($current);
            $current = "";
            continue;
        }
        $current .= $character;
    }
    $parts[] = trim($current);
    return $parts;
}

function atariTokenizeStatement($source, $lineNumber, &$variables)
{
    $source = ltrim($source);
    if($source === "")
        return "";
    $statementTokens = atariStatementTokens();
    $keywords = array_keys($statementTokens);
    usort($keywords, function($left, $right) {
        return strlen($right) <=> strlen($left);
    });
    $command = null;
    $remainder = $source;
    foreach($keywords as $keyword)
    {
        if(strncasecmp(substr($source, 0, strlen($keyword)), $keyword, strlen($keyword)) !== 0)
            continue;
        $next = substr($source, strlen($keyword), 1);
        if(preg_match('/^[A-Za-z$]/', $next))
            continue;
        $command = $keyword;
        $remainder = ltrim(substr($source, strlen($keyword)));
        break;
    }

    if($command === null)
    {
        $commandToken = 0x36; // Implied LET.
        $body = atariTokenizeExpression($source, $lineNumber, $variables, false, null, true);
    }
    else
    {
        $commandToken = $statementTokens[$command];
        if($command === "REM")
        {
            $body = substr($source, strlen($command));
            if(preg_match('/[^\x20-\x7E]/', $body))
                Error("Atari BASIC line ".$lineNumber." REM text must use printable ASCII.");
            $body .= "\x9B";
        }
        elseif($command === "DATA")
        {
            $body = $remainder;
            if(preg_match('/[^\x20-\x7E]/', $body))
                Error("Atari BASIC line ".$lineNumber." DATA text must use printable ASCII.");
            $body .= "\x9B";
        }
        else
        {
            $forceArray = $command === "DIM";
            $lineReference = in_array($command, array("GOTO", "GO TO"), true) ? 0x17
                : ($command === "GOSUB" ? 0x18 : (in_array($command, array("RESTORE", "RUN", "LIST", "ENTER"), true) ? 0x17 : null));
            $assignmentEquals = in_array($command, array("LET", "FOR"), true);
            $body = atariTokenizeExpression($remainder, $lineNumber, $variables, $forceArray, $lineReference, $assignmentEquals);
        }
    }

    return chr($commandToken).$body;
}

function atariEncodeProgramLines($basicLines, &$variables)
{
    $output = "";
    $previousLine = -1;
    foreach($basicLines as $index => $line)
    {
        if(trim($line) === "")
            continue;
        if(!preg_match('/^\s*(\d+)\s*(.*)$/s', $line, $match))
            Error("Atari BASIC source line ".($index + 1)." must start with a line number.");
        $lineNumber = (int)$match[1];
        if($lineNumber < 0 || $lineNumber > 32767)
            Error("Atari BASIC line numbers must be from 0 to 32767.");
        if($lineNumber <= $previousLine)
            Error("Atari BASIC line ".$lineNumber." must be greater than the previous line number.");

        $segments = array_values(array_filter(atariSplitStatements($match[2]), function($segment) {
            return $segment !== "";
        }));
        $lineCode = "";
        foreach($segments as $segmentIndex => $segment)
        {
            $statement = atariTokenizeStatement($segment, $lineNumber, $variables);
            $group = $statement.($segmentIndex === count($segments) - 1 ? "\x16" : "\x14");
            $lineCode .= chr(4 + strlen($lineCode) + strlen($group)).$group;
        }
        if($lineCode === "")
            $lineCode = "\x07\x00\x9B\x16";
        $recordLength = strlen($lineCode) + 3;
        if($recordLength > 255)
            Error("Atari BASIC line ".$lineNumber." is too long after tokenization (maximum 255 bytes).");
        $output .= pack("vC", $lineNumber, $recordLength).$lineCode;
        $previousLine = $lineNumber;
    }
    return $output;
}

function atariBuildVariableTables($variables)
{
    $vnt = "";
    $vvt = "";
    foreach($variables as $name => $variable)
    {
        $isArray = in_array($variable["type"], array("array", "stringArray"), true);
        $vntName = $isArray ? $name."(" : $name;
        if($vntName === "")
            continue;
        $vnt .= substr($vntName, 0, -1).chr(ord(substr($vntName, -1)) | 0x80);
        $type = in_array($variable["type"], array("string", "stringArray"), true)
            ? 0x80 : ($variable["type"] === "array" ? 0x40 : 0x00);
        $vvt .= chr($type).chr($variable["index"]).str_repeat("\0", 6);
    }
    return array($vnt."\0", $vvt);
}

function atariEncodeBasFile($program, $variables)
{
    list($vnt, $vvt) = atariBuildVariableTables($variables);
    $immediateLine = "\x00\x80\x0A\x0A\x19\x0F"."C:\x9B\x16"; // 32768 SAVE "C:"
    $tokenArea = $program.$immediateLine;
    $vntAddress = 0x100;
    $vnteAddress = $vntAddress + strlen($vnt) - 1;
    $vvtAddress = $vntAddress + strlen($vnt);
    $statementAddress = $vvtAddress + strlen($vvt);
    $stmcAddress = $statementAddress + strlen($tokenArea) - strlen($immediateLine);
    $starpAddress = $statementAddress + strlen($tokenArea);
    if($starpAddress > 0xA000)
        Error("Atari BASIC program and variable tables exceed the supported memory area.");
    $header = pack("v7", 0, $vntAddress, $vnteAddress, $vvtAddress, $statementAddress, $stmcAddress, $starpAddress);
    return $header.$vnt.$vvt.$tokenArea;
}

function atariCasChunk($type, $data, $aux = 0)
{
    if(strlen($type) !== 4 || strlen($data) > 0xFFFF)
        Error("Atari CAS output contains an invalid chunk.");
    return $type.pack("v2", strlen($data), $aux).$data;
}

function atariSioRecord($data, $isEof = false)
{
    $record = "\x55\x55".($isEof ? "\xFE" : "\xFC");
    if($isEof)
        $record .= str_repeat("\0", 128);
    else
        $record .= str_pad($data, 128, "\0");
    if(!$isEof && strlen($data) < 128)
    {
        $record[2] = "\xFA";
        $record[130] = chr(strlen($data));
    }
    $checksum = 0;
    for($index = 0; $index < 131; $index++)
        $checksum += ord($record[$index]);
    while($checksum > 0xFF)
        $checksum = ($checksum & 0xFF) + ($checksum >> 8);
    return $record.chr($checksum);
}

function atariBuildCas($basFile, $description)
{
    $description = preg_replace('/[^\x20-\x7E]/', '', $description);
    $description = substr($description, 0, 255);
    $cas = atariCasChunk("FUJI", $description);
    $cas .= atariCasChunk("baud", "", 600);
    $blocks = str_split($basFile, 128);
    foreach($blocks as $index => $block)
        $cas .= atariCasChunk("data", atariSioRecord($block), $index === 0 ? 20000 : 250);
    $cas .= atariCasChunk("data", atariSioRecord("", true), 250);
    return $cas;
}

function writeAtariOutputs($basicLines, &$parseOptions)
{
    if(count($parseOptions->varSpecs) > 0)
        Error("#!basic-vars:, #!basic-dim: and #!basic-array: directives are not supported for Atari BASIC output.");
    if($parseOptions->outputRawFileMode || $parseOptions->outputPlus3DOSFileMode
        || $parseOptions->outputTZX || $parseOptions->outputWav || $parseOptions->outputD64
        || $parseOptions->outputDsk || $parseOptions->outputCdt)
        Error("Atari BASIC output always creates a tokenized .BAS file and a cassette .CAS image; other output modes are not available.");
    if($parseOptions->parseREM)
        Error("The -f option is not available for Atari BASIC output; REM text is preserved literally.");
    if($parseOptions->commodoreSwapCase)
        Error("The -cs option is only available for Commodore output.");
    if($parseOptions->diskName !== null)
        Error("The -dn option is only available for C64 disk images.");
    if($parseOptions->autostartLine != 0x8000)
        Warning("Auto-start has no effect on Atari BASIC files; use RUN after loading.");

    $profile = atariMachineProfile($parseOptions->machineType);
    if($parseOptions->verboseMode)
        echo "Using Atari BASIC Rev. ".$profile["basic"]." for ".$profile["name"].PHP_EOL;

    $variables = array();
    $program = atariEncodeProgramLines($basicLines, $variables);
    $basFile = atariEncodeBasFile($program, $variables);
    $basFilename = changeExtension($parseOptions->outputFilename, "bas");
    $casFilename = changeExtension($parseOptions->outputFilename, "cas");
    $description = $parseOptions->spectrumFilename !== WAV_TAPE_NAME_DEFAULT
        ? $parseOptions->spectrumFilename
        : pathinfo($basFilename, PATHINFO_FILENAME);
    $cas = atariBuildCas($basFile, $description);
    if(file_put_contents($basFilename, $basFile) === false)
        Error("Unable to write ".$basFilename);
    if(file_put_contents($casFilename, $cas) === false)
        Error("Unable to write ".$casFilename);
    $parseOptions->outputFilename = $basFilename;
    $parseOptions->outputFiles = array($basFilename, $casFilename);
    echo "Done: wrote ".$basFilename." and ".$casFilename.".".PHP_EOL;
}
