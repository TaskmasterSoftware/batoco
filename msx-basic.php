<?php

// MSX BASIC 1.0/2.0 tokenized programs and BIOS-format cassette images.

function isMsxMachine($machineType)
{
    return in_array(strtoupper($machineType), array("MSX1", "MSX2"), true);
}

function msxMachineProfile($machineType)
{
    $profiles = array(
        "MSX1" => array("name" => "MSX1", "basic" => "1.0"),
        "MSX2" => array("name" => "MSX2", "basic" => "2.0")
    );
    $machineType = strtoupper($machineType);
    if(!isset($profiles[$machineType]))
        Error("No MSX BASIC profile is defined for ".$machineType.".");
    return $profiles[$machineType];
}

function msxBasicTokens($basicVersion)
{
    static $allTokens = null;
    if($allTokens === null)
    {
        $allTokens = array(
            ">"=>"EE", "="=>"EF", "<"=>"F0", "+"=>"F1", "-"=>"F2", "*"=>"F3", "/"=>"F4", "^"=>"F5", "\\"=>"FC",
            "ABS"=>"FF86", "AND"=>"F6", "ASC"=>"FF95", "ATN"=>"FF8E", "ATTR$"=>"E9", "AUTO"=>"A9",
            "BASE"=>"C9", "BEEP"=>"C0", "BIN$"=>"FF9D", "BLOAD"=>"CF", "BSAVE"=>"D0", "CALL"=>"CA",
            "CDBL"=>"FFA0", "CHR$"=>"FF96", "CINT"=>"FF9E", "CIRCLE"=>"BC", "CLEAR"=>"92", "CLOAD"=>"9B",
            "CLOSE"=>"B4", "CLS"=>"9F", "CMD"=>"D7", "COLOR"=>"BD", "CONT"=>"99", "COPY"=>"D6",
            "COS"=>"FF8C", "CSAVE"=>"9A", "CSNG"=>"FF9F", "CSRLIN"=>"E8", "CVD"=>"FFAA", "CVI"=>"FFA8",
            "CVS"=>"FFA9", "DATA"=>"84", "DEF"=>"97", "DEFDBL"=>"AE", "DEFINT"=>"AC", "DEFSNG"=>"AD",
            "DEFSTR"=>"AB", "DELETE"=>"A8", "DIM"=>"86", "DRAW"=>"BE", "DSKF"=>"FFA6", "DSKI$"=>"EA",
            "DSKO$"=>"D1", "ELSE"=>"3AA1", "END"=>"81", "EOF"=>"FFAB", "EQV"=>"F9", "ERASE"=>"A5",
            "ERL"=>"E1", "ERR"=>"E2", "ERROR"=>"A6", "EXP"=>"FF8B", "FIELD"=>"B1", "FILES"=>"B7",
            "FIX"=>"FFA1", "FN"=>"DE", "FOR"=>"82", "FPOS"=>"FFA7", "FRE"=>"FF8F", "GET"=>"B2",
            "GOSUB"=>"8D", "GOTO"=>"89", "HEX$"=>"FF9B", "IF"=>"8B", "IMP"=>"FA", "INKEY$"=>"EC",
            "INP"=>"FF90", "INPUT"=>"85", "INSTR"=>"E5", "INT"=>"FF85", "IPL"=>"D5", "KEY"=>"CC",
            "KILL"=>"D4", "LEFT$"=>"FF81", "LEN"=>"FF92", "LET"=>"88", "LFILES"=>"BB", "LINE"=>"AF",
            "LIST"=>"93", "LLIST"=>"9E", "LOAD"=>"B5", "LOC"=>"FFAC", "LOCATE"=>"D8", "LOF"=>"FFAD",
            "LOG"=>"FF8A", "LPRINT"=>"9D", "LSET"=>"B8", "MAX"=>"CD", "MERGE"=>"B6", "MID$"=>"FF83",
            "MKI$"=>"FFAE", "MKS$"=>"FFAF", "MKD$"=>"FFB0", "MOD"=>"FB", "MOTOR"=>"CE", "NAME"=>"D3",
            "NEW"=>"94", "NEXT"=>"83", "NOT"=>"E0", "OCT$"=>"FF9A", "OFF"=>"EB", "ON"=>"95", "OPEN"=>"B0",
            "OR"=>"F7", "OUT"=>"9C", "PAD"=>"FFA5", "PAINT"=>"BF", "PDL"=>"FFA4", "PEEK"=>"FF97",
            "PLAY"=>"C1", "POINT"=>"ED", "POKE"=>"98", "POS"=>"FF91", "PRESET"=>"C3", "PRINT"=>"91",
            "PSET"=>"C2", "PUT"=>"B3", "READ"=>"87", "REM"=>"8F", "RENUM"=>"AA", "RESUME"=>"A7",
            "RESTORE"=>"8C", "RETURN"=>"8E", "RIGHT$"=>"FF82", "RND"=>"FF88", "RSET"=>"B9", "RUN"=>"8A",
            "SAVE"=>"BA", "SCREEN"=>"C5", "SET"=>"D2", "SGN"=>"FF84", "SIN"=>"FF89", "SOUND"=>"C4",
            "SPACE$"=>"FF99", "SPC("=>"DF", "SPRITE"=>"C7", "SQR"=>"FF87", "STEP"=>"DC", "STICK"=>"FFA2",
            "STOP"=>"90", "STR$"=>"FF93", "STRIG"=>"FFA3", "STRING$"=>"E3", "SWAP"=>"A4", "TAB("=>"DB",
            "TAN"=>"FF8D", "THEN"=>"DA", "TIME"=>"CB", "TO"=>"D9", "TROFF"=>"A3", "TRON"=>"A2",
            "USING"=>"E4", "USR"=>"DD", "VAL"=>"FF94", "VARPTR"=>"E7", "VDP"=>"C8", "VPEEK"=>"FF98",
            "VPOKE"=>"C6", "WAIT"=>"96", "WIDTH"=>"A0", "XOR"=>"F8", "?"=>"91", "'"=>"3A8FE6"
        );
    }

    return $allTokens;
}

function msxIsIdentifierByte($character)
{
    return $character !== "" && preg_match('/^[A-Za-z0-9_.$%#!]$/', $character) === 1;
}

function msxBcdNumber($numberText, $precision, $lineNumber)
{
    $number = (float)$numberText;
    if(!is_finite($number))
        Error("MSX BASIC line ".$lineNumber." contains a number outside the supported range.");
    if($number == 0.0)
        return "\0".str_repeat("\0", (int)($precision / 2));

    $negative = $number < 0;
    $absolute = abs($number);
    $exponent = (int)floor(log10($absolute));
    if($exponent < -64 || $exponent > 62)
        Error("MSX BASIC line ".$lineNumber." contains a number outside the supported BCD range.");

    $mantissa = (int)round(($absolute / pow(10, $exponent)) * pow(10, $precision - 1));
    if($mantissa >= pow(10, $precision))
    {
        $mantissa = (int)($mantissa / 10);
        $exponent++;
    }
    if($exponent < -64 || $exponent > 62)
        Error("MSX BASIC line ".$lineNumber." contains a number outside the supported BCD range.");

    $digits = str_pad((string)$mantissa, $precision, "0", STR_PAD_LEFT);
    if(strlen($digits) > $precision)
        $digits = substr($digits, 0, $precision);
    $packed = pack("H*", $digits);
    $exponentByte = ($exponent + 65) | ($negative ? 0x80 : 0);
    return chr($exponentByte).$packed;
}

function msxEncodeNumber($numberText, $lineNumber, $lineReference = false)
{
    if($lineReference)
    {
        if(!preg_match('/^\d+$/', $numberText) || (int)$numberText > 65529)
            Error("MSX BASIC line ".$lineNumber." has an invalid line-number reference.");
        return "\x0E".pack("v", (int)$numberText);
    }

    $suffix = substr($numberText, -1);
    $forceSingle = $suffix === "!";
    $forceDouble = $suffix === "#";
    if($forceSingle || $forceDouble)
        $numberText = substr($numberText, 0, -1);

    if(!$forceSingle && !$forceDouble && preg_match('/^\d+$/', $numberText))
    {
        $integer = (int)$numberText;
        if($integer <= 9)
            return chr(0x11 + $integer);
        if($integer <= 255)
            return "\x0F".chr($integer);
        if($integer <= 32767)
            return "\x1C".pack("v", $integer);
    }

    $single = msxBcdNumber($numberText, $forceDouble ? 14 : 6, $lineNumber);
    return ($forceDouble ? "\x1F" : "\x1D").$single;
}

function msxTokenizeLine($source, $basicVersion, $lineNumber)
{
    $tokens = msxBasicTokens($basicVersion);
    $keywords = array_keys($tokens);
    usort($keywords, function($left, $right) {
        return strlen($right) <=> strlen($left);
    });

    $output = "";
    $length = strlen($source);
    $position = 0;
    $state = "code";
    $dataQuoted = false;
    $expectLineReference = false;
    $lineReferenceList = false;
    while($position < $length)
    {
        $character = $source[$position];
        if(ord($character) > 0x7F)
            Error("MSX BASIC line ".$lineNumber." contains a non-ASCII character. Use 7-bit ASCII source.");

        if($state === "remark")
        {
            $output .= substr($source, $position);
            break;
        }
        if($state === "string")
        {
            $output .= $character;
            $position++;
            if($character === '"')
                $state = "code";
            continue;
        }
        if($state === "data")
        {
            if($character === '"' )
            {
                $dataQuoted = !$dataQuoted;
                $output .= $character;
                $position++;
                continue;
            }
            if($character === ":" && !$dataQuoted)
            {
                $state = "code";
                $expectLineReference = false;
                $lineReferenceList = false;
                $output .= $character;
                $position++;
                continue;
            }
            $output .= $character;
            $position++;
            continue;
        }
        if($character === '"')
        {
            $output .= $character;
            $position++;
            $state = "string";
            $expectLineReference = false;
            continue;
        }

        $remaining = substr($source, $position);
        if($basicVersion === "1.0"
            && preg_match('/^(?:BASE\s*\(|PAD\s*\(|COPY\b|PUT\s+KANJI\b|GET\s+(?:DATE|TIME)\b|SET\s+(?:ADJUST|BEEP|DATE|PAGE|PASSWORD|PROMPT|SCREEN|TIME|VIDEO)\b)/i', $remaining))
            Error("MSX BASIC 1.0 line ".$lineNumber." uses an MSX2-only command or function.");
        if(preg_match('/^&([HO])([0-9A-F]+)/i', $remaining, $numberMatch))
        {
            $base = strtoupper($numberMatch[1]) === "H" ? 16 : 8;
            $digits = $numberMatch[2];
            if($base === 8 && preg_match('/[^0-7]/', $digits))
                Error("MSX BASIC line ".$lineNumber." contains an invalid octal number.");
            $value = intval($digits, $base);
            if($value > 65535)
                Error("MSX BASIC line ".$lineNumber." contains a hexadecimal or octal number over 65535.");
            $output .= ($base === 16 ? "\x0C" : "\x0B").pack("v", $value);
            $position += strlen($numberMatch[0]);
            $expectLineReference = false;
            continue;
        }
        if(preg_match('/^(?:\d+(?:\.\d*)?|\.\d+)(?:[Ee][+-]?\d+)?[!#]?/', $remaining, $numberMatch))
        {
            $numberText = $numberMatch[0];
            $output .= msxEncodeNumber($numberText, $lineNumber, $expectLineReference);
            $position += strlen($numberText);
            $expectLineReference = false;
            continue;
        }

        if($character === ":")
        {
            $output .= $character;
            $position++;
            $expectLineReference = false;
            $lineReferenceList = false;
            continue;
        }

        $matched = null;
        foreach($keywords as $keyword)
        {
            $keywordLength = strlen($keyword);
            if(strncasecmp(substr($source, $position, $keywordLength), $keyword, $keywordLength) !== 0)
                continue;
            $previous = $position > 0 ? $source[$position - 1] : "";
            $next = $position + $keywordLength < $length ? $source[$position + $keywordLength] : "";
            $isWordToken = preg_match('/^[A-Za-z]/', $keyword) === 1;
            if($isWordToken && (msxIsIdentifierByte($previous) || ($next !== "" && msxIsIdentifierByte($next))))
                continue;
            $matched = $keyword;
            break;
        }
        if($matched !== null)
        {
            $output .= pack("H*", $tokens[$matched]);
            $position += strlen($matched);
            if($matched === "REM" || $matched === "'")
                $state = "remark";
            elseif($matched === "DATA")
                $state = "data";
            $expectLineReference = in_array($matched, array("GOTO", "GOSUB", "RESTORE", "THEN", "ELSE"), true);
            $lineReferenceList = in_array($matched, array("GOTO", "GOSUB"), true);
            continue;
        }

        if($lineReferenceList && $character === ",")
            $expectLineReference = true;
        elseif(!ctype_space($character) && $character !== ",")
        {
            $expectLineReference = false;
            $lineReferenceList = false;
        }
        $output .= $character;
        $position++;
    }
    return $output;
}

function msxEncodeProgram($basicLines, $profile)
{
    $records = array();
    $previousLine = 0;
    foreach($basicLines as $index => $line)
    {
        if(!preg_match('/^\s*(\d+)\s*(.*)$/', $line, $match))
            Error("MSX BASIC source line ".($index + 1)." must start with a line number.");
        $lineNumber = (int)$match[1];
        if($lineNumber < 1 || $lineNumber > 65529)
            Error("MSX BASIC line numbers must be from 1 to 65529.");
        if($lineNumber <= $previousLine)
            Error("MSX BASIC line ".$lineNumber." must be greater than the previous line number.");
        $content = msxTokenizeLine($match[2], $profile["basic"], $lineNumber);
        if(strlen($content) > 255)
            Error("MSX BASIC line ".$lineNumber." exceeds the 255-byte tokenized-line limit.");
        $records[] = pack("v", $lineNumber).$content."\0";
        $previousLine = $lineNumber;
    }

    $program = "\xFF";
    $address = 0x8001;
    $offset = 0;
    foreach($records as $record)
    {
        $nextAddress = $address + $offset + 2 + strlen($record);
        if($nextAddress > 0xFFFF)
            Error("MSX BASIC program exceeds the supported 16-bit memory address range.");
        $program .= pack("v", $nextAddress).$record;
        $offset += 2 + strlen($record);
    }
    $program .= "\0\0";
    if(strlen($program) > 32768)
        Error("MSX BASIC program exceeds the supported 32 KB file size limit.");
    return $program;
}

function msxTapeFilename($candidate)
{
    $name = strtoupper(preg_replace('/[^A-Za-z0-9 _-]/', '_', $candidate));
    $name = trim(substr($name, 0, 6));
    if($name === "")
        $name = "PROGRAM";
    return str_pad(substr($name, 0, 6), 6, " ");
}

function msxBuildCas($program, $tapeFilename)
{
    if($program === "" || $program[0] !== "\xFF")
        Error("MSX CAS output requires a tokenized BASIC program.");
    $sync = "\x1F\xA6\xDE\xBA\xCC\x13\x7D\x74";
    $name = msxTapeFilename($tapeFilename);
    return $sync.str_repeat("\xD3", 10).$name.$sync.substr($program, 1).str_repeat("\0", 7);
}

function writeMsxOutputs($basicLines, &$parseOptions)
{
    if(count($parseOptions->varSpecs) > 0)
        Error("#!basic-vars:, #!basic-dim: and #!basic-array: are not supported for MSX BASIC output.");
    if($parseOptions->outputRawFileMode || $parseOptions->outputPlus3DOSFileMode
        || $parseOptions->outputTZX || $parseOptions->outputWav || $parseOptions->outputD64
        || $parseOptions->outputDsk || $parseOptions->outputCdt)
        Error("MSX BASIC output always creates a tokenized .BAS file and a cassette .CAS image; other output modes are not available.");
    if($parseOptions->parseREM)
        Error("The -f option is not available for MSX BASIC output; REM text is preserved literally.");
    if($parseOptions->commodoreSwapCase)
        Error("The -cs option is only available for Commodore output.");
    if($parseOptions->diskName !== null)
        Error("The -dn option is only available for C64 disk images.");
    if($parseOptions->autostartLine != 0x8000)
        Warning("Auto-start has no effect on MSX BASIC files; use RUN after loading.");

    $profile = msxMachineProfile($parseOptions->machineType);
    if($parseOptions->verboseMode)
        echo "Using ".$profile["name"]." BASIC ".$profile["basic"].PHP_EOL;
    $program = msxEncodeProgram($basicLines, $profile);
    $basFilename = changeExtension($parseOptions->outputFilename, "bas");
    $casFilename = changeExtension($parseOptions->outputFilename, "cas");
    $candidate = $parseOptions->spectrumFilename !== "out.tap"
        ? $parseOptions->spectrumFilename
        : pathinfo($basFilename, PATHINFO_FILENAME);
    $cas = msxBuildCas($program, $candidate);

    if(file_put_contents($basFilename, $program) === false)
        Error("Unable to write ".$basFilename);
    if(file_put_contents($casFilename, $cas) === false)
        Error("Unable to write ".$casFilename);
    $parseOptions->outputFilename = $basFilename;
    $parseOptions->outputFiles = array($basFilename, $casFilename);
    echo "Done: wrote ".$basFilename." and ".$casFilename.".".PHP_EOL;
}
