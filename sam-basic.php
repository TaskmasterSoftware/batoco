<?php

// SAM Coupé BASIC tokenized programs, SAM tape files, and SAMDOS/MGT disks.

function isSamMachine($machineType)
{
    return strtoupper($machineType) === "SAM";
}

function samBasicTokens()
{
    $tokens = array(
        "USING"=>0x85, "WRITE"=>0x86, "AT"=>0x87, "TAB"=>0x88, "OFF"=>0x89,
        "WHILE"=>0x8A, "UNTIL"=>0x8B, "LINE"=>0x8C, "THEN"=>0x8D, "TO"=>0x8E,
        "STEP"=>0x8F,

        "DIR"=>0x90, "FORMAT"=>0x91, "ERASE"=>0x92, "MOVE"=>0x93, "SAVE"=>0x94,
        "LOAD"=>0x95, "MERGE"=>0x96, "VERIFY"=>0x97, "OPEN"=>0x98, "CLOSE"=>0x99,
        "CIRCLE"=>0x9A, "PLOT"=>0x9B, "LET"=>0x9C, "BLITZ"=>0x9D, "BORDER"=>0x9E,
        "CLS"=>0x9F, "PALETTE"=>0xA0, "PEN"=>0xA1, "PAPER"=>0xA2, "FLASH"=>0xA3,
        "BRIGHT"=>0xA4, "INVERSE"=>0xA5, "OVER"=>0xA6, "FATPIX"=>0xA7,
        "CSIZE"=>0xA8, "BLOCKS"=>0xA9, "MODE"=>0xAA, "GRAB"=>0xAB, "PUT"=>0xAC,
        "BEEP"=>0xAD, "SOUND"=>0xAE, "NEW"=>0xAF, "RUN"=>0xB0, "STOP"=>0xB1,
        "CONTINUE"=>0xB2, "CLEAR"=>0xB3, "GOTO"=>0xB4, "GO TO"=>0xB4,
        "GOSUB"=>0xB5, "GO SUB"=>0xB5, "RETURN"=>0xB6, "REM"=>0xB7, "READ"=>0xB8,
        "DATA"=>0xB9, "RESTORE"=>0xBA, "PRINT"=>0xBB, "LPRINT"=>0xBC, "LIST"=>0xBD,
        "LLIST"=>0xBE, "DUMP"=>0xBF, "FOR"=>0xC0, "NEXT"=>0xC1, "PAUSE"=>0xC2,
        "DRAW"=>0xC3, "DEFAULT"=>0xC4, "DIM"=>0xC5, "INPUT"=>0xC6,
        "RANDOMIZE"=>0xC7, "DEF FN"=>0xC8, "DEFFN"=>0xC8, "DEF PROC"=>0xCA,
        "DEFPROC"=>0xCA, "END PROC"=>0xCB, "ENDPROC"=>0xCB, "RENUM"=>0xCC,
        "DELETE"=>0xCD, "REF"=>0xCE, "COPY"=>0xCF, "KEYIN"=>0xD1, "LOCAL"=>0xD2,
        "LOOP IF"=>0xD3, "LOOPIF"=>0xD3, "DO"=>0xD4, "LOOP"=>0xD5,
        "EXIT IF"=>0xD6, "EXITIF"=>0xD6, "IF"=>"IF", "ELSE"=>"ELSE",
        "END IF"=>0xDB, "ENDIF"=>0xDB, "KEY"=>0xDC, "ON ERROR"=>0xDD,
        "ONERROR"=>0xDD, "ON"=>0xDE, "GET"=>0xDF, "OUT"=>0xE0, "POKE"=>0xE1,
        "DPOKE"=>0xE2, "RENAME"=>0xE3, "CALL"=>0xE4, "ROLL"=>0xE5, "SCROLL"=>0xE6,
        "SCREEN"=>0xE7, "DISPLAY"=>0xE8, "BOOT"=>0xE9, "LABEL"=>0xEA, "FILL"=>0xEB,
        "WINDOW"=>0xEC, "AUTO"=>0xED, "POP"=>0xEE, "RECORD"=>0xEF, "DEVICE"=>0xF0,
        "PROTECT"=>0xF1, "HIDE"=>0xF2, "ZAP"=>0xF3, "POW"=>0xF4, "BOOM"=>0xF5,
        "ZOOM"=>0xF6
    );

    $functions = array(
        "PI"=>0x3B, "RND"=>0x3C, "POINT"=>0x3D, "FREE"=>0x3E, "LENGTH"=>0x3F,
        "ITEM"=>0x40, "ATTR"=>0x41, "FN"=>0x42, "BIN"=>0x43, "XMOUSE"=>0x44,
        "YMOUSE"=>0x45, "XPEN"=>0x46, "YPEN"=>0x47, "RAMTOP"=>0x48, "INSTR"=>0x4A,
        "INKEY$"=>0x4B, "SCREEN$"=>0x4C, "MEM$"=>0x4D, "PATH$"=>0x4F,
        "STRING$"=>0x50, "SIN"=>0x53, "COS"=>0x54, "TAN"=>0x55, "ASN"=>0x56,
        "ACS"=>0x57, "ATN"=>0x58, "LN"=>0x59, "EXP"=>0x5A, "ABS"=>0x5B, "SGN"=>0x5C,
        "SQR"=>0x5D, "INT"=>0x5E, "USR"=>0x5F, "IN"=>0x60, "PEEK"=>0x61,
        "DPEEK"=>0x62, "DVAR"=>0x63, "SVAR"=>0x64, "BUTTON"=>0x65, "EOF"=>0x66,
        "PTR"=>0x67, "UDG"=>0x69, "LEN"=>0x6B, "CODE"=>0x6C, "VAL$"=>0x6D,
        "VAL"=>0x6E, "TRUNC$"=>0x6F, "CHR$"=>0x70, "STR$"=>0x71, "BIN$"=>0x72,
        "HEX$"=>0x73, "USR$"=>0x74, "NOT"=>0x76, "MOD"=>0x7A, "DIV"=>0x7B,
        "BOR"=>0x7C, "BAND"=>0x7E, "OR"=>0x7F, "AND"=>0x80, "<>"=>0x81,
        "<="=>0x82, ">="=>0x83
    );
    foreach($functions as $name => $code)
        $tokens[$name] = array(0xFF, $code);

    return $tokens;
}

function samBasicTokenEntries()
{
    static $entries = null;
    if($entries !== null)
        return $entries;

    $entries = array();
    foreach(samBasicTokens() as $name => $token)
        $entries[] = array("name" => $name, "token" => $token);
    usort($entries, function($left, $right) {
        if(strlen($left["name"]) !== strlen($right["name"]))
            return strlen($right["name"]) <=> strlen($left["name"]);
        return strcmp($left["name"], $right["name"]);
    });
    return $entries;
}

function samMatchKeyword($text, $position)
{
    foreach(samBasicTokenEntries() as $entry)
    {
        $quoted = preg_quote($entry["name"], '/');
        $quoted = str_replace(' ', '[ \t]+', $quoted);
        if(!preg_match('/^'.$quoted.'(?![A-Za-z])/i', substr($text, $position), $match))
            continue;
        return array($entry["name"], $entry["token"], strlen($match[0]));
    }
    return null;
}

function samAppendToken(&$output, $token)
{
    if(is_array($token))
    {
        foreach($token as $byte)
            $output .= chr($byte);
    }
    else
        $output .= chr($token);
}

function samAppendNumber(&$output, $number, $lineNumber)
{
    if(!is_finite((float)$number))
        Error("SAM BASIC line ".$lineNumber." contains a number that cannot be represented.");
    foreach(frexp((float)$number, "SAM") as $byte)
        $output .= chr($byte);
}

function samContainsKeyword($text, $keyword, $start = 0, $limit = null)
{
    $length = $limit === null ? strlen($text) : min(strlen($text), $limit);
    $inString = false;
    for($position = $start; $position < $length; )
    {
        $character = $text[$position];
        if($character === '"')
        {
            if($inString && $position + 1 < $length && $text[$position + 1] === '"')
            {
                $position += 2;
                continue;
            }
            $inString = !$inString;
            $position++;
            continue;
        }
        if($inString)
        {
            $position++;
            continue;
        }
        if($character === ':')
            return false;
        if(ctype_alpha($character))
        {
            if(preg_match('/\G[A-Za-z][A-Za-z0-9_$]*/', $text, $match, 0, $position))
            {
                $word = strtoupper($match[0]);
                if($word === "REM")
                    return false;
                if($word === $keyword)
                    return true;
                $position += strlen($match[0]);
                continue;
            }
        }
        $position++;
    }
    return false;
}

function samHasShortIfBefore($text, $limit)
{
    $inString = false;
    $hasIf = false;
    $hasThen = false;
    for($position = 0; $position < $limit; )
    {
        $character = $text[$position];
        if($character === '"')
        {
            if($inString && $position + 1 < $limit && $text[$position + 1] === '"')
            {
                $position += 2;
                continue;
            }
            $inString = !$inString;
            $position++;
            continue;
        }
        if($inString)
        {
            $position++;
            continue;
        }
        if($character === ':')
        {
            if($hasIf && $hasThen)
                return true;
            $hasIf = false;
            $hasThen = false;
            $position++;
            continue;
        }
        if(ctype_alpha($character)
            && preg_match('/\G[A-Za-z][A-Za-z0-9_$]*/', $text, $match, 0, $position))
        {
            $word = strtoupper($match[0]);
            if($word === "REM")
                break;
            if($word === "IF")
                $hasIf = true;
            elseif($word === "THEN" && $hasIf)
                $hasThen = true;
            $position += strlen($match[0]);
            continue;
        }
        $position++;
    }
    return $hasIf && $hasThen;
}

function samAppendDataLiteral($text, &$position, &$output, $lineNumber)
{
    $inString = false;
    $length = strlen($text);
    while($position < $length)
    {
        $character = $text[$position];
        if(ord($character) > 0x7E || (ord($character) < 0x20 && $character !== "\t"))
            Error("SAM BASIC line ".$lineNumber." contains a non-printable or non-ASCII character.");
        if($character === '"')
        {
            if($inString && $position + 1 < $length && $text[$position + 1] === '"')
            {
                $output .= '""';
                $position += 2;
                continue;
            }
            $inString = !$inString;
            $output .= '"';
            $position++;
            continue;
        }
        $output .= $character === "\t" ? " " : $character;
        $position++;
        if($character === ':' && !$inString)
            break;
    }
}

function samTokenizeLine($text, $lineNumber, &$longIfDepth)
{
    if(preg_match('/[^\x09\x20-\x7E]/', $text))
        Error("SAM BASIC line ".$lineNumber." contains a non-ASCII character.");

    $text = str_replace("\t", " ", $text);
    $output = "";
    $position = 0;
    $length = strlen($text);
    $inString = false;
    $pendingLongElse = false;
    $expectBinary = false;

    while($position < $length)
    {
        $character = $text[$position];

        if($inString)
        {
            $output .= $character;
            $position++;
            if($character === '"' && $position < $length && $text[$position] === '"')
            {
                $output .= '"';
                $position++;
            }
            elseif($character === '"')
                $inString = false;
            continue;
        }

        if($character === '"')
        {
            $inString = true;
            $output .= '"';
            $position++;
            continue;
        }

        if($expectBinary)
        {
            while($position < $length && ctype_space($text[$position]))
            {
                $output .= $text[$position];
                $position++;
            }
            if(!preg_match('/\G[01]+/', $text, $match, 0, $position))
                Error("SAM BASIC line ".$lineNumber." needs a binary literal after BIN.");
            $literal = $match[0];
            $value = 0;
            foreach(str_split($literal) as $digit)
                $value = $value * 2 + (int)$digit;
            $output .= $literal;
            $position += strlen($literal);
            samAppendNumber($output, $value, $lineNumber);
            $expectBinary = false;
            continue;
        }

        if(ctype_space($character))
        {
            $output .= $character;
            $position++;
            continue;
        }

        if($character === '&' && preg_match('/\G&([0-9A-Fa-f]+)/', $text, $match, 0, $position))
        {
            $literal = $match[0];
            $output .= $literal;
            $position += strlen($literal);
            samAppendNumber($output, hexdec(substr($literal, 1)), $lineNumber);
            $pendingLongElse = false;
            continue;
        }

        if(($character >= '0' && $character <= '9')
            || ($character === '.' && $position + 1 < $length && ctype_digit($text[$position + 1])))
        {
            if(!preg_match('/\G(?:[0-9]+(?:\.[0-9]*)?|\.[0-9]+)(?:[eE][+-]?[0-9]+)?/', $text, $match, 0, $position))
                Error("SAM BASIC line ".$lineNumber." has an invalid numeric literal.");
            $literal = $match[0];
            $output .= $literal;
            $position += strlen($literal);
            samAppendNumber($output, (float)$literal, $lineNumber);
            $pendingLongElse = false;
            continue;
        }

        if(ctype_alpha($character))
        {
            $matched = samMatchKeyword($text, $position);
            if($matched !== null)
            {
                list($name, $token, $tokenLength) = $matched;
                if($name === "IF")
                {
                    $shortIf = samContainsKeyword($text, "THEN", $position + $tokenLength);
                    samAppendToken($output, $shortIf ? 0xD8 : 0xD7);
                    if(!$shortIf && !$pendingLongElse)
                        $longIfDepth++;
                    $pendingLongElse = false;
                }
                elseif($name === "ELSE")
                {
                    $shortElse = samHasShortIfBefore($text, $position);
                    if($shortElse)
                        samAppendToken($output, 0xDA);
                    elseif($longIfDepth > 0)
                    {
                        samAppendToken($output, 0xD9);
                        $pendingLongElse = true;
                    }
                    else
                        Error("SAM BASIC line ".$lineNumber." has ELSE without a matching IF.");
                }
                else
                {
                    if($name === "END IF")
                    {
                        if($longIfDepth <= 0)
                            Error("SAM BASIC line ".$lineNumber." has END IF without a matching long IF.");
                        $longIfDepth--;
                    }
                    samAppendToken($output, $token);
                    $pendingLongElse = false;
                    if($name === "BIN")
                        $expectBinary = true;
                    if($name === "REM")
                    {
                        $position += $tokenLength;
                        while($position < $length)
                        {
                            $output .= $text[$position];
                            $position++;
                        }
                        break;
                    }
                    if($name === "DATA")
                    {
                        $position += $tokenLength;
                        samAppendDataLiteral($text, $position, $output, $lineNumber);
                        continue;
                    }
                }
                $position += $tokenLength;
                continue;
            }

            if(preg_match('/\G[A-Za-z][A-Za-z0-9_]*\$?/', $text, $match, 0, $position))
            {
                $word = $match[0];
                if(strcasecmp($word, "END") === 0)
                    Error("SAM BASIC uses STOP; END is not a SAM BASIC keyword.");
                $output .= $word;
                $position += strlen($word);
                $pendingLongElse = false;
                continue;
            }
        }

        if(($character === '<' && $position + 1 < $length
                && ($text[$position + 1] === '>' || $text[$position + 1] === '='))
            || ($character === '>' && $position + 1 < $length && $text[$position + 1] === '='))
        {
            $operator = $character.$text[$position + 1];
            $codes = array("<>"=>0x81, "<="=>0x82, ">="=>0x83);
            $output .= chr(0xFF).chr($codes[$operator]);
            $position += 2;
            $pendingLongElse = false;
            continue;
        }

        $output .= $character;
        $position++;
        $pendingLongElse = false;
    }

    if($inString)
        Error("SAM BASIC line ".$lineNumber." has an unterminated string.");
    if($expectBinary)
        Error("SAM BASIC line ".$lineNumber." needs a binary literal after BIN.");
    return $output;
}

function samEncodeProgram($basicLines, $autostartLine)
{
    $program = "";
    $lastLineNumber = -1;
    $longIfDepth = 0;
    $lineNumbers = array();

    foreach($basicLines as $index => $line)
    {
        $line = rtrim($line, " \t\r\n");
        if(trim($line) === "")
            continue;
        if(!preg_match('/^\s*(\d+)\s*(.*)$/s', $line, $match))
            Error("SAM BASIC line ".($index + 1)." must start with a line number.");

        $lineNumber = (int)$match[1];
        if($lineNumber > 0xFEFF)
            Error("SAM BASIC line number ".$lineNumber." is above 65279.");
        if($lineNumber <= $lastLineNumber)
            Error("SAM BASIC line ".$lineNumber." must be greater than the previous line number.");
        $lastLineNumber = $lineNumber;

        $lineText = samTokenizeLine($match[2], $lineNumber, $longIfDepth);
        if(strlen($lineText) + 1 > 16127)
            Error("SAM BASIC line ".$lineNumber." is longer than the 16127-byte line limit.");

        $lineNumbers[] = $lineNumber;
        $program .= pack('n', $lineNumber)
            .pack('v', strlen($lineText) + 1)
            .$lineText."\r";
    }

    if($program === "")
        Error("SAM BASIC program has no numbered lines.");
    if($longIfDepth !== 0)
        Error("SAM BASIC program has a long IF without a matching END IF.");
    if($autostartLine !== 0x8000 && !in_array($autostartLine, $lineNumbers, true))
        Error("SAM BASIC auto-start line ".$autostartLine." does not exist in the program.");

    $program .= "\xFF";
    if(strlen($program) > 512 * 1024)
        Error("SAM BASIC program exceeds the 512 KB supported file size.");
    return $program;
}

function samPack24($value)
{
    return chr($value & 0xFF)
        .chr(($value >> 8) & 0xFF)
        .chr(($value >> 16) & 0xFF);
}

function samTapeHeader($name, $programLength, $autostartLine)
{
    $header = array_fill(0, 80, 0);
    $header[0] = 16;
    $paddedName = str_pad($name, 10, " ");
    for($i = 0; $i < 10; $i++)
        $header[1 + $i] = ord($paddedName[$i]);

    $length24 = samPack24($programLength);
    for($i = 0; $i < 3; $i++)
    {
        $header[16 + $i] = ord($length24[$i]);
        $header[19 + $i] = ord($length24[$i]);
        $header[22 + $i] = ord($length24[$i]);
    }

    $pages = intdiv($programLength, 16384);
    $remainder = $programLength % 16384;
    $header[31] = 0;
    $header[32] = 0;
    $header[33] = 0x80;
    $header[34] = $pages;
    $tapeLength = 0x8000 + $remainder;
    $header[35] = $tapeLength & 0xFF;
    $header[36] = ($tapeLength >> 8) & 0xFF;
    if($autostartLine !== 0x8000)
    {
        $header[37] = 0;
        $header[38] = $autostartLine & 0xFF;
        $header[39] = ($autostartLine >> 8) & 0xFF;
    }
    else
    {
        $header[37] = 0xFF;
        $header[38] = 0xFF;
        $header[39] = 0xFF;
    }

    return implode("", array_map('chr', $header));
}

function samTapeBlock($flag, $payload)
{
    $block = chr($flag).$payload;
    $checksum = 0;
    for($i = 0; $i < strlen($block); $i++)
        $checksum ^= ord($block[$i]);
    $block .= chr($checksum);
    return pack('v', strlen($block)).$block;
}

function samTapeImage($program, $name, $autostartLine)
{
    $header = samTapeHeader($name, strlen($program), $autostartLine);
    return samTapeBlock(0x00, $header).samTapeBlock(0xFF, $program);
}

function samMgtSectorAddress($index)
{
    if($index < 760)
    {
        $side = 0;
        $track = 4 + intdiv($index, 10);
        $sector = ($index % 10) + 1;
    }
    else
    {
        $sideIndex = $index - 760;
        $side = 1;
        $track = intdiv($sideIndex, 10);
        $sector = ($sideIndex % 10) + 1;
    }
    return array($track, $side, $sector, $track | ($side ? 0x80 : 0));
}

function samMgtSectorOffset($track, $side, $sector)
{
    return (($track * 2 + $side) * 10 + ($sector - 1)) * 512;
}

function samDiskProgramHeader($programLength)
{
    $pages = intdiv($programLength, 16384);
    $remainder = $programLength % 16384;
    return chr(16)
        .pack('v', $remainder)
        .pack('v', 0x8000)
        ."\0\0"
        .chr($pages)
        .chr(0);
}

function samMgtDiskImage($program, $name, $autostartLine)
{
    $diskSize = 819200;
    $disk = str_repeat("\0", $diskSize);
    $fileData = samDiskProgramHeader(strlen($program)).$program;
    $sectorCount = (int)ceil(strlen($fileData) / 510);
    if($sectorCount < 1 || $sectorCount > 1560)
        Error("SAMDOS file does not fit on a standard 80-track disk.");

    // Empty SAMDOS directory entries have file type zero; unused fields are $FF.
    $directory = str_repeat("\x00".str_repeat("\xFF", 255), 80);
    $entry = array_fill(0, 256, 0xFF);
    $entry[0] = 16;
    $paddedName = str_pad($name, 10, " ");
    for($i = 0; $i < 10; $i++)
        $entry[1 + $i] = ord($paddedName[$i]);
    $entry[11] = ($sectorCount >> 8) & 0xFF;
    $entry[12] = $sectorCount & 0xFF;
    list($firstTrack, $firstSide, $firstSector, $firstTrackByte) = samMgtSectorAddress(0);
    $entry[13] = $firstTrackByte;
    $entry[14] = $firstSector;

    $sectorMap = array_fill(0, 195, 0);
    for($index = 0; $index < $sectorCount; $index++)
        $sectorMap[intdiv($index, 8)] |= 1 << ($index % 8);
    for($i = 0; $i < count($sectorMap); $i++)
        $entry[15 + $i] = $sectorMap[$i];

    $programLength = strlen($program);
    $length24 = samPack24($programLength);
    for($i = 0; $i < 3; $i++)
    {
        $entry[221 + $i] = ord($length24[$i]);
        $entry[224 + $i] = ord($length24[$i]);
        $entry[227 + $i] = ord($length24[$i]);
    }
    $entry[236] = 0;
    $entry[237] = 0;
    $entry[238] = 0x80;
    $entry[239] = intdiv($programLength, 16384);
    $remainder = $programLength % 16384;
    $entry[240] = $remainder & 0xFF;
    $entry[241] = ($remainder >> 8) & 0xFF;
    if($autostartLine !== 0x8000)
    {
        $entry[242] = 0;
        $entry[243] = $autostartLine & 0xFF;
        $entry[244] = ($autostartLine >> 8) & 0xFF;
    }
    else
    {
        $entry[242] = 0xFF;
        $entry[243] = 0xFF;
        $entry[244] = 0xFF;
    }

    $directory = substr_replace($directory, implode("", array_map('chr', $entry)), 0, 256);
    for($slot = 0; $slot < 80; $slot++)
    {
        $track = intdiv($slot, 20);
        $sector = intdiv($slot % 20, 2) + 1;
        $side = 0;
        $withinSector = ($slot % 2) * 256;
        $destination = samMgtSectorOffset($track, $side, $sector) + $withinSector;
        $disk = substr_replace($disk, substr($directory, $slot * 256, 256), $destination, 256);
    }

    for($index = 0; $index < $sectorCount; $index++)
    {
        list($track, $side, $sector, $trackByte) = samMgtSectorAddress($index);
        $chunk = substr($fileData, $index * 510, 510);
        $chunk = str_pad($chunk, 510, "\0");
        if($index + 1 < $sectorCount)
        {
            list($_nextTrack, $_nextSide, $nextSector, $nextTrackByte) = samMgtSectorAddress($index + 1);
            $link = chr($nextTrackByte).chr($nextSector);
        }
        else
            $link = "\0\0";
        $destination = samMgtSectorOffset($track, $side, $sector);
        $disk = substr_replace($disk, $chunk.$link, $destination, 512);
    }

    return $disk;
}

function samOutputName($parseOptions)
{
    $name = $parseOptions->spectrumFilename !== WAV_TAPE_NAME_DEFAULT
        ? $parseOptions->spectrumFilename
        : pathinfo($parseOptions->outputFilename, PATHINFO_FILENAME);
    $name = strtoupper($name);
    if($name === "" || strlen($name) > 10 || preg_match('/[^\x20-\x7E]/', $name)
        || preg_match('/[\/\\\\:]/', $name))
        Error("SAM tape and disk filenames must be 1 to 10 printable ASCII characters without path separators.");
    return $name;
}

function writeSamOutputs($basicLines, &$parseOptions)
{
    if(count($parseOptions->varSpecs) > 0)
        Error("Preloaded SAM BASIC variables are not supported yet.");
    if($parseOptions->outputRawFileMode || $parseOptions->outputPlus3DOSFileMode
        || $parseOptions->outputTZX || $parseOptions->outputWav || $parseOptions->outputD64
        || $parseOptions->outputCdt || $parseOptions->parseREM)
        Error("SAM BASIC creates a SAM .TAP cassette image and a SAMDOS .DSK data disk; -r, -3, -z, -w, -d, -cdt and -f are not supported.");
    if($parseOptions->commodoreSwapCase || $parseOptions->diskName !== null
        || $parseOptions->apple1BasicProfile !== null)
        Error("The -cs, -dn and -ap options are not available for SAM BASIC.");

    $extension = strtoupper(pathinfo($parseOptions->outputFilename, PATHINFO_EXTENSION));
    if($extension !== "TAP" && $extension !== "DSK")
        Error("SAM BASIC output must use a .TAP or .DSK filename.");

    $program = samEncodeProgram($basicLines, $parseOptions->autostartLine);
    $name = samOutputName($parseOptions);
    $tapPath = changeExtension($parseOptions->outputFilename, "tap");
    $diskPath = changeExtension($parseOptions->outputFilename, "dsk");
    $tap = samTapeImage($program, $name, $parseOptions->autostartLine);
    $disk = samMgtDiskImage($program, $name, $parseOptions->autostartLine);

    if(file_put_contents($tapPath, $tap) === false)
        Error("Unable to write SAM tape image ".$tapPath);
    if(file_put_contents($diskPath, $disk) === false)
        Error("Unable to write SAMDOS disk image ".$diskPath);

    $parseOptions->outputFiles = array($tapPath, $diskPath);
    echo "Done.".PHP_EOL;
}
