<?php

// Locomotive BASIC 1.0/1.1 tokenized programs for classic Amstrad CPC models.

function isCpcMachine($machineType)
{
    return in_array(strtoupper($machineType), array("CPC464", "CPC664", "CPC6128"), true);
}

function cpcMachineProfile($machineType)
{
    $profiles = array(
        "CPC464" => array("name" => "Amstrad CPC 464", "basic" => "1.0"),
        "CPC664" => array("name" => "Amstrad CPC 664", "basic" => "1.1"),
        "CPC6128" => array("name" => "Amstrad CPC 6128", "basic" => "1.1")
    );
    $machineType = strtoupper($machineType);
    if(!isset($profiles[$machineType]))
        Error("No Amstrad CPC profile is defined for ".$machineType.".");
    return $profiles[$machineType];
}

function cpcBasicKeywords($basicVersion)
{
    static $base = null;
    if($base === null)
    {
        $base = array(
            "AFTER"=>0x80, "AUTO"=>0x81, "BORDER"=>0x82, "CALL"=>0x83, "CAT"=>0x84,
            "CHAIN"=>0x85, "CLEAR"=>0x86, "CLG"=>0x87, "CLOSEIN"=>0x88, "CLOSEOUT"=>0x89,
            "CLS"=>0x8A, "CONT"=>0x8B, "DATA"=>0x8C, "DEF"=>0x8D, "DEFINT"=>0x8E,
            "DEFREAL"=>0x8F, "DEFSTR"=>0x90, "DEG"=>0x91, "DELETE"=>0x92, "DIM"=>0x93,
            "DRAW"=>0x94, "DRAWR"=>0x95, "EDIT"=>0x96, "ELSE"=>0x97, "END"=>0x98,
            "ENT"=>0x99, "ENV"=>0x9A, "ERASE"=>0x9B, "ERROR"=>0x9C, "EVERY"=>0x9D,
            "FOR"=>0x9E, "GOSUB"=>0x9F, "GOTO"=>0xA0, "IF"=>0xA1, "INK"=>0xA2,
            "INPUT"=>0xA3, "KEY"=>0xA4, "LET"=>0xA5, "LINE"=>0xA6, "LIST"=>0xA7,
            "LOAD"=>0xA8, "LOCATE"=>0xA9, "MEMORY"=>0xAA, "MERGE"=>0xAB, "MID$"=>0xAC,
            "MODE"=>0xAD, "MOVE"=>0xAE, "MOVER"=>0xAF, "NEXT"=>0xB0, "NEW"=>0xB1,
            "ON"=>0xB2, "ON BREAK"=>0xB3, "ON ERROR GOTO"=>0xB4,
            "ON ERROR GO TO"=>0xB4, "ON SQ"=>0xB5,
            "OPENIN"=>0xB6, "OPENOUT"=>0xB7, "ORIGIN"=>0xB8, "OUT"=>0xB9, "PAPER"=>0xBA,
            "PEN"=>0xBB, "PLOT"=>0xBC, "PLOTR"=>0xBD, "POKE"=>0xBE, "PRINT"=>0xBF,
            "'"=>0xC0, "RAD"=>0xC1, "RANDOMIZE"=>0xC2, "READ"=>0xC3, "RELEASE"=>0xC4,
            "REM"=>0xC5, "RENUM"=>0xC6, "RESTORE"=>0xC7, "RESUME"=>0xC8, "RETURN"=>0xC9,
            "RUN"=>0xCA, "SAVE"=>0xCB, "SOUND"=>0xCC, "SPEED"=>0xCD, "STOP"=>0xCE,
            "SYMBOL"=>0xCF, "TAG"=>0xD0, "TAGOFF"=>0xD1, "TROFF"=>0xD2, "TRON"=>0xD3,
            "WAIT"=>0xD4, "WEND"=>0xD5, "WHILE"=>0xD6, "WIDTH"=>0xD7, "WINDOW"=>0xD8,
            "WRITE"=>0xD9, "ZONE"=>0xDA, "DI"=>0xDB, "EI"=>0xDC,
            "ERL"=>0xE3, "FN"=>0xE4, "SPC"=>0xE5, "STEP"=>0xE6, "SWAP"=>0xE7,
            "TAB"=>0xEA, "THEN"=>0xEB, "TO"=>0xEC, "USING"=>0xED,
            ">="=>0xF0, "<>"=>0xF2, "<="=>0xF3, "=>"=>0xF0, "=<"=>0xF3,
            "AND"=>0xFA, "MOD"=>0xFB, "OR"=>0xFC, "XOR"=>0xFD, "NOT"=>0xFE,
            "GO SUB"=>0x9F, "GO TO"=>0xA0,
            "ABS"=>array(0xFF,0x00), "ASC"=>array(0xFF,0x01), "ATN"=>array(0xFF,0x02),
            "CHR$"=>array(0xFF,0x03), "CINT"=>array(0xFF,0x04), "COS"=>array(0xFF,0x05),
            "CREAL"=>array(0xFF,0x06), "EXP"=>array(0xFF,0x07), "FIX"=>array(0xFF,0x08),
            "FRE"=>array(0xFF,0x09), "INKEY"=>array(0xFF,0x0A), "INP"=>array(0xFF,0x0B),
            "INT"=>array(0xFF,0x0C), "JOY"=>array(0xFF,0x0D), "LEN"=>array(0xFF,0x0E),
            "LOG"=>array(0xFF,0x0F), "LOG10"=>array(0xFF,0x10), "LOWER$"=>array(0xFF,0x11),
            "PEEK"=>array(0xFF,0x12), "REMAIN"=>array(0xFF,0x13), "SGN"=>array(0xFF,0x14),
            "SIN"=>array(0xFF,0x15), "SPACE$"=>array(0xFF,0x16), "SQ"=>array(0xFF,0x17),
            "SQR"=>array(0xFF,0x18), "STR$"=>array(0xFF,0x19), "TAN"=>array(0xFF,0x1A),
            "UNT"=>array(0xFF,0x1B), "UPPER$"=>array(0xFF,0x1C), "VAL"=>array(0xFF,0x1D),
            "EOF"=>array(0xFF,0x40), "ERR"=>array(0xFF,0x41), "HIMEM"=>array(0xFF,0x42),
            "INKEY$"=>array(0xFF,0x43), "PI"=>array(0xFF,0x44), "RND"=>array(0xFF,0x45),
            "TIME"=>array(0xFF,0x46), "XPOS"=>array(0xFF,0x47), "YPOS"=>array(0xFF,0x48),
            "BIN$"=>array(0xFF,0x71), "DEC$"=>array(0xFF,0x72), "HEX$"=>array(0xFF,0x73),
            "INSTR"=>array(0xFF,0x74),
            "LEFT$"=>array(0xFF,0x75), "MAX"=>array(0xFF,0x76), "MIN"=>array(0xFF,0x77),
            "POS"=>array(0xFF,0x78), "RIGHT$"=>array(0xFF,0x79), "ROUND"=>array(0xFF,0x7A),
            "STRING$"=>array(0xFF,0x7B), "TEST"=>array(0xFF,0x7C), "TESTR"=>array(0xFF,0x7D),
            "VPOS"=>array(0xFF,0x7F)
        );
    }
    $tokens = $base;
    if($basicVersion === "1.1")
    {
        $tokens["FILL"] = 0xDD;
        $tokens["GRAPHICS"] = 0xDE;
        $tokens["MASK"] = 0xDF;
        $tokens["FRAME"] = 0xE0;
        $tokens["CURSOR"] = 0xE1;
        $tokens["DERR"] = array(0xFF,0x49);
        $tokens["COPYCHR$"] = array(0xFF,0x7E);
    }
    return $tokens;
}

function cpcAppendNumber($number)
{
    if($number >= 0 && $number <= 9)
        return chr(0x0E + $number);
    if($number >= 0 && $number <= 255)
        return "\x19".chr($number);
    if($number >= -32768 && $number <= 32767)
        return "\x1A".pack("v", $number & 0xFFFF);
    // The ROM reads 0x1A as signed. Larger positive decimal constants must
    // use the native real format or 32768..65535 become negative at runtime.
    if($number >= 32768 && $number <= 65535)
        return cpcAppendFloat($number);
    return null;
}

function cpcAppendFloat($number)
{
    $value = abs((float)$number);
    if(!is_finite($value))
        return null;
    if($value == 0.0)
        return "\x1F\x00\x00\x00\x00\x00";
    $exponent = 0;
    while($value >= 1.0)
    {
        $value /= 2.0;
        $exponent++;
    }
    while($value < 0.5)
    {
        $value *= 2.0;
        $exponent--;
    }
    $storedExponent = $exponent + 128;
    if($storedExponent < 1 || $storedExponent > 255)
        return null;
    $mantissa = (int)round($value * 4294967296.0);
    if($mantissa >= 4294967296)
    {
        $mantissa = 0x80000000;
        $storedExponent++;
    }
    if($storedExponent > 255)
        return null;
    $mantissa &= 0x7FFFFFFF;
    $bytes = pack("V", $mantissa);
    if($number < 0)
        $bytes[3] = chr(ord($bytes[3]) | 0x80);
    return "\x1F".$bytes.chr($storedExponent);
}

function cpcTokenizeLine($source, $basicVersion, $lineNumber)
{
    $tokens = cpcBasicKeywords($basicVersion);
    $keywords = array_keys($tokens);
    usort($keywords, function($left, $right) {
        return strlen($right) <=> strlen($left);
    });

    $output = "";
    $length = strlen($source);
    $position = 0;
    $state = "code";
    $expectLineReference = false;
    $lineReferenceList = false;
    while($position < $length)
    {
        $character = $source[$position];
        $byte = ord($character);
        if($byte > 0x7F)
            Error("CPC BASIC line ".$lineNumber." contains a non-ASCII character. Use 7-bit ASCII source.");

        if($state === "string" || $state === "literal")
        {
            if($state === "literal" && $character === ':')
            {
                $output .= "\x01";
                $state = "code";
                $expectLineReference = false;
                $lineReferenceList = false;
            }
            else
                $output .= $character;
            $position++;
            if($state === "string" && $character === '"')
                $state = "code";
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

        if(ctype_digit($character) || ($character === '&' && $position + 1 < $length))
        {
            $start = $position;
            $isFloat = false;
            if($character === '&')
            {
                $position++;
                $base = 16;
                if(strtoupper($source[$position]) === 'X')
                {
                    $base = 2;
                    $position++;
                }
                elseif(strtoupper($source[$position]) === 'H')
                    $position++;
                $digitsStart = $position;
                while($position < $length && ($base === 2
                    ? ($source[$position] === '0' || $source[$position] === '1')
                    : ctype_xdigit($source[$position])))
                    $position++;
                if($position === $digitsStart)
                    Error("CPC BASIC line ".$lineNumber." has an invalid hexadecimal or binary number.");
                $number = intval(substr($source, $digitsStart, $position - $digitsStart), $base);
            }
            else
            {
                while($position < $length && ctype_digit($source[$position]))
                    $position++;
                $isFloat = false;
                if($position < $length && $source[$position] === '.'
                    && $position + 1 < $length && ctype_digit($source[$position + 1]))
                {
                    $isFloat = true;
                    $position++;
                    while($position < $length && ctype_digit($source[$position]))
                        $position++;
                }
                if($position < $length && ($source[$position] === 'E' || $source[$position] === 'e'))
                {
                    $isFloat = true;
                    $position++;
                    if($position < $length && ($source[$position] === '+' || $source[$position] === '-'))
                        $position++;
                    $exponentStart = $position;
                    while($position < $length && ctype_digit($source[$position]))
                        $position++;
                    if($position === $exponentStart)
                        Error("CPC BASIC line ".$lineNumber." has an invalid numeric exponent.");
                }
                $literal = substr($source, $start, $position - $start);
                $isFloat = $isFloat || strpos($literal, '.') !== false;
                $number = $isFloat ? (float)$literal : (int)$literal;
            }
            if($expectLineReference)
            {
                if(!$isFloat && $number >= 0 && $number <= 65535)
                {
                    $output .= "\x1E".pack("v", $number);
                    $lineReferenceList = true;
                }
                else
                    Error("CPC BASIC line ".$lineNumber." has an invalid line-number reference.");
            }
            else
            {
                if($character === '&')
                    $encoded = $number <= 65535
                        ? chr($base === 2 ? 0x1B : 0x1C).pack("v", $number) : null;
                else
                    $encoded = $isFloat ? cpcAppendFloat($number) : cpcAppendNumber($number);
                if($encoded === null)
                    Error("CPC BASIC line ".$lineNumber." contains a number outside the supported range.");
                $output .= $encoded;
            }
            $expectLineReference = false;
            continue;
        }

        if($character === ':')
        {
            $output .= chr(0x01);
            $position++;
            $expectLineReference = false;
            $lineReferenceList = false;
            continue;
        }
        if($character === "'")
        {
            $output .= "\xC0";
            $position++;
            $state = "literal";
            $expectLineReference = false;
            $lineReferenceList = false;
            continue;
        }
        if($character === '>')
        {
            if($position + 1 < $length && $source[$position + 1] === '=')
            {
                $output .= "\xF0";
                $position += 2;
            }
            else
            {
                $output .= "\xEE";
                $position++;
            }
            $expectLineReference = false;
            continue;
        }
        if($character === '<')
        {
            if($position + 1 < $length && $source[$position + 1] === '>')
            {
                $output .= "\xF2";
                $position += 2;
            }
            elseif($position + 1 < $length && $source[$position + 1] === '=')
            {
                $output .= "\xF3";
                $position += 2;
            }
            else
            {
                $output .= "\xF1";
                $position++;
            }
            $expectLineReference = false;
            continue;
        }
        if($character === '=')
        {
            if($position + 1 < $length && $source[$position + 1] === '>')
            {
                $output .= "\xF0";
                $position += 2;
            }
            elseif($position + 1 < $length && $source[$position + 1] === '<')
            {
                $output .= "\xF3";
                $position += 2;
            }
            else
            {
                $output .= "\xEF";
                $position++;
            }
            $expectLineReference = false;
            continue;
        }
        $operatorTokens = array("+"=>0xF4, "-"=>0xF5, "*"=>0xF6, "/"=>0xF7, "^"=>0xF8, "\\"=>0xF9);
        if(isset($operatorTokens[$character]))
        {
            $output .= chr($operatorTokens[$character]);
            $position++;
            $expectLineReference = false;
            continue;
        }

        if(ctype_alpha($character) || $character === '_')
        {
            $matched = null;
            foreach($keywords as $keyword)
            {
                $keywordLength = strlen($keyword);
                if($position + $keywordLength > $length
                    || strncasecmp(substr($source, $position, $keywordLength), $keyword, $keywordLength) !== 0)
                    continue;
                $previous = $position > 0 ? $source[$position - 1] : '';
                $next = $position + $keywordLength < $length ? $source[$position + $keywordLength] : '';
                if($keyword !== "'" && $previous !== '' && preg_match('/[A-Za-z0-9_]/', $previous))
                    continue;
                if(preg_match('/^[A-Za-z0-9_]/', $next))
                    continue;
                if(strpos($keyword, ' ') !== false
                    && preg_match('/^ON (BREAK|SQ)$/', $keyword)
                    && !preg_match('/^ON\s+(BREAK|SQ)\b/i', substr($source, $position)))
                    continue;
                if($keyword === "ON ERROR GOTO"
                    && !preg_match('/^ON\s+ERROR\s+GO ?TO\b/i', substr($source, $position)))
                    continue;
                $matched = $keyword;
                break;
            }
            if($matched !== null)
            {
                $encoded = $tokens[$matched];
                $output .= is_array($encoded) ? implode('', array_map('chr', $encoded)) : chr($encoded);
                $position += strlen($matched);
                if(strpos($matched, ' ') !== false)
                    while($position < $length && ctype_space($source[$position]))
                        $position++;

                if($matched === "REM" || $matched === "'")
                    $state = "literal";
                elseif($matched === "DATA")
                    $state = "literal";
                $expectLineReference = in_array($matched, array("GOTO", "GOSUB", "RESTORE", "THEN", "ELSE"), true)
                    || $matched === "ON ERROR GOTO" || $matched === "ON ERROR GO TO";
                $lineReferenceList = in_array($matched, array("GOTO", "GOSUB"), true);
                continue;
            }
            if($basicVersion === "1.0")
            {
                foreach(array("COPYCHR$", "GRAPHICS", "CURSOR", "FILL", "FRAME", "MASK", "DERR") as $newKeyword)
                {
                    $newLength = strlen($newKeyword);
                    if(strncasecmp(substr($source, $position, $newLength), $newKeyword, $newLength) === 0)
                        Error("CPC BASIC 1.0 on the CPC 464 does not support ".$newKeyword.".");
                }
            }
            // Variables are not ASCII in a saved tokenized program. The ROM
            // resolves the initially zero offset when it first uses the name.
            $start = $position;
            while($position < $length && preg_match('/[A-Za-z0-9_]/', $source[$position]))
                $position++;
            $name = substr($source, $start, $position - $start);
            $type = 0x0D;
            if($position < $length && strpos('%$!', $source[$position]) !== false)
            {
                $types = array('%'=>0x02, '$'=>0x03, '!'=>0x04);
                $type = $types[$source[$position++]];
            }
            $name[strlen($name) - 1] = chr(ord($name[strlen($name) - 1]) | 0x80);
            $output .= chr($type)."\x00\x00".$name;
            $expectLineReference = false;
            $lineReferenceList = false;
            continue;
        }

        if($lineReferenceList && $character === ',')
            $expectLineReference = true;
        elseif(!ctype_space($character) && $character !== ',')
        {
            $expectLineReference = false;
            $lineReferenceList = false;
        }
        $output .= $character;
        $position++;
    }
    return $output;
}

function cpcEncodeProgram($basicLines, $profile)
{
    $program = "";
    $previousLine = 0;
    foreach($basicLines as $index => $line)
    {
        if(!preg_match('/^\s*(\d+)\s*(.*)$/', $line, $match))
            Error("CPC BASIC source line ".($index + 1)." must start with a line number.");
        $lineNumber = (int)$match[1];
        if($lineNumber < 1 || $lineNumber > 65535)
            Error("CPC BASIC line numbers must be from 1 to 65535.");
        if($lineNumber <= $previousLine)
            Error("CPC BASIC line ".$lineNumber." must be greater than the previous line number.");
        if(strlen($match[2]) > 255)
            Error("CPC BASIC line ".$lineNumber." exceeds the 255-character input limit.");
        $content = cpcTokenizeLine($match[2], $profile["basic"], $lineNumber);
        $lineData = pack("v", $lineNumber).$content."\0";
        $lineLength = strlen($lineData) + 2;
        if($lineLength > 65535)
            Error("CPC BASIC line ".$lineNumber." is too long for the native file format.");
        $program .= pack("v", $lineLength).$lineData;
        $previousLine = $lineNumber;
    }
    $program .= "\0\0";
    if(strlen($program) > 49152)
        Error("CPC BASIC program exceeds the supported 48 KB size limit.");
    return $program;
}

function cpcAmsdosFilename($filename)
{
    $base = strtoupper(pathinfo($filename, PATHINFO_FILENAME));
    $base = preg_replace('/[^A-Z0-9_!#$%&\'()@^{}~-]/', '_', $base);
    return str_pad(substr($base, 0, 8), 8, ' ');
}

function cpcBuildAmsdosHeader($program, $filename)
{
    $length = strlen($program);
    if($length > 65535)
        Error("CPC BASIC program is too large for an AMSDOS file header.");
    $header = str_repeat("\0", 128);
    $header[0] = "\0";
    $header = substr_replace($header, cpcAmsdosFilename($filename), 1, 8);
    $header = substr_replace($header, "BAS", 9, 3);
    $header[18] = "\0"; // File type 0 is BASIC.
    $header = substr_replace($header, pack("v", $length), 19, 2);
    $header = substr_replace($header, pack("v", 0x0170), 21, 2);
    $header[23] = "\xFF";
    $header = substr_replace($header, pack("v", $length), 24, 2);
    $header = substr_replace($header, pack("v", 0), 26, 2);
    $header = substr_replace($header, substr(pack("V", $length), 0, 3), 64, 3);
    $checksum = 0;
    for($i = 0; $i < 67; $i++)
        $checksum = ($checksum + ord($header[$i])) & 0xFFFF;
    $header = substr_replace($header, pack("v", $checksum), 67, 2);
    return $header;
}

// Standard single-sided, 40-track DATA-format DSK: 9 x 512-byte sectors,
// 1 KB allocation blocks, two directory blocks and 16 KB CP/M extents.
function cpcBuildDsk($file, $filename)
{
    if(strlen($file) === 0 || strlen($file) > 178 * 1024)
        Error("CPC disk file must fit the 178 KB DATA-format disk capacity.");
    $data = str_repeat("\xE5", 40 * 9 * 512);
    $nextBlock = 2;
    for($offset = 0, $extent = 0; $offset < strlen($file); $offset += 16384, $extent++)
    {
        $length = min(16384, strlen($file) - $offset);
        $entry = "\0".cpcAmsdosFilename($filename)."BAS";
        $entry .= chr($extent)."\0\0".chr((int)ceil($length / 128));
        $blocks = (int)ceil($length / 1024);
        for($block = 0; $block < 16; $block++)
            $entry .= $block < $blocks ? chr($nextBlock++) : "\0";
        $data = substr_replace($data, $entry, $extent * 32, 32);
    }
    $data = substr_replace($data, $file, 2048, strlen($file));
    $header = str_pad("MV - CPCEMU Disk-File\r\nDisk-Info\r\n", 34, "\0");
    $header .= str_pad("BATOCO", 14, " ").pack("CCv", 40, 1, 4864);
    $image = str_pad($header, 256, "\0");
    for($track = 0; $track < 40; $track++)
    {
        $info = str_pad("Track-Info\r\n", 16, "\0");
        $info .= pack("C8", $track, 0, 0, 0, 2, 9, 0x4E, 0xE5);
        for($sector = 0; $sector < 9; $sector++)
            $info .= pack("C8", $track, 0, 0xC1 + $sector, 2, 0, 0, 0, 0);
        $image .= str_pad($info, 256, "\0").substr($data, $track * 4608, 4608);
    }
    return $image;
}

// Firmware cassette CRC: CCITT polynomial, seed FFFF, complemented,
// most-significant byte first. Sync and trailer bytes are not included.
function cpcCassetteCrc($segment)
{
    $crc = 0xFFFF;
    for($i = 0; $i < strlen($segment); $i++)
    {
        $crc ^= ord($segment[$i]) << 8;
        for($bit = 0; $bit < 8; $bit++)
            $crc = (($crc << 1) ^ (($crc & 0x8000) ? 0x1021 : 0)) & 0xFFFF;
    }
    return pack("n", $crc ^ 0xFFFF);
}

function cpcCassetteRecord($data, $sync, $pause)
{
    $record = chr($sync);
    foreach(str_split($data, 256) as $segment)
    {
        $segment = str_pad($segment, 256, "\0");
        $record .= $segment.cpcCassetteCrc($segment);
    }
    $record .= str_repeat("\xFF", 4); // Firmware's 32-one-bit trailer.
    // Shared by CDT and WAV. Durations are 3.5 MHz ticks, not CPC cycles.
    return array("pilot" => 2333, "sync1" => 1166, "sync2" => 1166,
        "zero" => 1166, "one" => 2333, "count" => 4096,
        "pause" => $pause, "data" => $record);
}

function cpcCassetteRecords($program, $filename)
{
    // Cassette names are 16 bytes, not AMSDOS 8.3 names. Keep a predictable,
    // typeable ASCII basename; the BASIC file type is carried separately.
    $name = strtoupper(pathinfo($filename, PATHINFO_FILENAME));
    $name = preg_replace('/[^A-Z0-9_-]/', '_', $name);
    $name = str_pad(substr($name, 0, 16), 16, "\0");
    $length = strlen($program);
    for($offset = 0, $block = 1; $offset < $length; $offset += 2048, $block++)
    {
        $data = substr($program, $offset, 2048);
        $last = $offset + strlen($data) === $length;
        $header = $name.chr($block).($last ? "\xFF" : "\0")."\0";
        $header .= pack("vvCvv", strlen($data), 0x0170 + $offset,
            $block === 1 ? 0xFF : 0, $length, 0);
        $header = str_pad($header, 64, "\0");
        yield cpcCassetteRecord($header, 0x2C, 1000);
        yield cpcCassetteRecord($data, 0x16, 2500);
    }
}

function cpcBuildCdt($program, $filename)
{
    $image = "ZXTape!\x1A\x01\x14"."\x20".pack("v", 2000);
    foreach(cpcCassetteRecords($program, $filename) as $record)
        $image .= "\x11".pack("v6Cv", $record["pilot"], $record["sync1"],
            $record["sync2"], $record["zero"], $record["one"], $record["count"],
            8, $record["pause"]).substr(pack("V", strlen($record["data"])), 0, 3).$record["data"];
    return $image;
}

function cpcWriteWav($program, $filename, $rate, $invert)
{
    // Stream unsigned 8-bit mono PCM; cumulative timing avoids pulse-rounding drift.
    $w = wavOpen($filename, $rate, $invert);
    $ticks = 0;
    $hold = function($duration, $value) use (&$w, &$ticks) {
        $ticks += $duration;
        // Integer rounding keeps exact half-sample edges deterministic.
        wavHoldSamples($w, intdiv($ticks * $w["rate"] + 1750000, 3500000), $value);
    };
    $hold(7000000, $w["mid"]);
    foreach(cpcCassetteRecords($program, $filename) as $record)
    {
        $level = true;
        $pulse = function($ticks) use (&$w, &$level, $hold) {
            $hold($ticks, $level ? $w["high"] : $w["low"]);
            $level = !$level;
        };
        for($i = 0; $i < $record["count"]; $i++) $pulse($record["pilot"]);
        $pulse($record["sync1"]);
        $pulse($record["sync2"]);
        for($i = 0; $i < strlen($record["data"]); $i++)
            for($bit = 7; $bit >= 0; $bit--)
            {
                $duration = (ord($record["data"][$i]) & (1 << $bit)) ? $record["one"] : $record["zero"];
                $pulse($duration);
                $pulse($duration);
            }
        // Hold the final pulse's opposite level for 1 ms before returning to silence.
        $hold(3500, $level ? $w["high"] : $w["low"]);
        $hold(($record["pause"] - 1) * 3500, $w["mid"]);
    }
    wavClose($w, true);
}

function writeCpcOutputs($basicLines, &$parseOptions)
{
    if(count($parseOptions->varSpecs) > 0)
        Error("#!basic-vars:, #!basic-dim: and #!basic-array: are not supported for CPC BASIC output.");
    if($parseOptions->outputPlus3DOSFileMode || $parseOptions->outputTZX || $parseOptions->outputD64)
        Error("Choose CPC AMSDOS .BAS, raw (-r), DSK (-dsk), cassette CDT (-cdt) or WAV (-w) output.");
    if($parseOptions->parseREM)
        Error("The -f option is not available for CPC BASIC output; REM text is preserved literally.");
    if($parseOptions->commodoreSwapCase)
        Error("The -cs option is only available for Commodore output.");
    if($parseOptions->diskName !== null)
        Error("The -dn option is only available for C64 disk images.");
    if($parseOptions->autostartLine != 0x8000)
        Warning("Auto-start has no effect on CPC BASIC; use RUN after loading the program.");

    $profile = cpcMachineProfile($parseOptions->machineType);
    if($parseOptions->verboseMode)
        echo "Using ".$profile["name"]." Locomotive BASIC ".$profile["basic"].PHP_EOL;
    $program = cpcEncodeProgram($basicLines, $profile);
    $filename = changeExtension($parseOptions->outputFilename, "bas");
    if($parseOptions->outputWav)
    {
        $filename = changeExtension($filename, "wav");
        cpcWriteWav($program, $filename, $parseOptions->wavRate, $parseOptions->wavInvert);
        $parseOptions->outputFilename = $filename;
        $parseOptions->outputFiles = array($filename);
        echo "Done: wrote ".$filename.".".PHP_EOL;
        return;
    }
    $output = $parseOptions->outputRawFileMode ? $program : cpcBuildAmsdosHeader($program, $filename).$program;
    if($parseOptions->outputDsk)
    {
        $output = cpcBuildDsk($output, $filename);
        $filename = changeExtension($filename, "dsk");
    }
    elseif($parseOptions->outputCdt)
    {
        $output = cpcBuildCdt($program, $filename);
        $filename = changeExtension($filename, "cdt");
    }
    if(file_put_contents($filename, $output) === false)
        Error("Unable to write ".$filename);
    $parseOptions->outputFilename = $filename;
    $parseOptions->outputFiles = array($filename);
    echo "Done: wrote ".$filename.".".PHP_EOL;
}
