<?php

// Apple II Integer BASIC files and cassette recordings.

function isApple2Machine($machineType)
{
    return in_array(strtoupper($machineType), array("APPLE2", "APPLE2PLUS", "APPLE2E", "APPLE2C", "APPLE2GS"), true);
}

function apple2IntegerBasicNumberBytes($number, $lineNumber, $allow32768 = false)
{
    $number = (int)$number;
    if($number < 0 || $number > ($allow32768 ? 32768 : 32767))
        Error("Apple II Integer BASIC line ".$lineNumber." uses a value outside -32768 to 32767.");

    $firstDigit = (int)substr((string)$number, 0, 1);
    return chr(0xB0 + $firstDigit).pack('v', $number);
}

function apple2IntegerBasicVariableBytes($name, $lineNumber)
{
    $name = strtoupper($name);
    if(!preg_match('/^[A-Z][A-Z0-9]*$/', $name))
        Error("Apple II Integer BASIC line ".$lineNumber." has an unsupported variable name '".$name."'.");

    $tokens = array(
        "AND"=>true, "MOD"=>true, "NOT"=>true, "OR"=>true, "STEP"=>true,
        "THEN"=>true, "TO"=>true
    );
    if(isset($tokens[$name]))
        Error("Apple II Integer BASIC line ".$lineNumber." uses reserved word ".$name." as a variable.");

    $encoded = "";
    foreach(str_split($name) as $character)
        $encoded .= chr(ord($character) | 0x80);
    return $encoded;
}

function apple2IntegerBasicStringVariableBytes($name, $lineNumber)
{
    $name = strtoupper($name);
    if(!preg_match('/^([A-Z][A-Z0-9]*)\$$/', $name, $match))
        Error("Apple II Integer BASIC line ".$lineNumber." has an unsupported string variable name '".$name."'.");
    return apple2IntegerBasicVariableBytes($match[1], $lineNumber)."\x40";
}

function apple2IntegerBasicReadGroup($source, &$position, $lineNumber)
{
    while($position < strlen($source) && ctype_space($source[$position]))
        $position++;
    if($position >= strlen($source) || $source[$position] !== "(")
        Error("Apple II Integer BASIC line ".$lineNumber." has an incomplete expression.");

    $start = ++$position;
    $depth = 1;
    $inString = false;
    while($position < strlen($source))
    {
        $character = $source[$position];
        if($character === '"')
            $inString = !$inString;
        elseif(!$inString && $character === "(")
            $depth++;
        elseif(!$inString && $character === ")")
        {
            $depth--;
            if($depth === 0)
            {
                $group = substr($source, $start, $position - $start);
                $position++;
                return $group;
            }
        }
        $position++;
    }
    Error("Apple II Integer BASIC line ".$lineNumber." has unmatched parentheses.");
}

function apple2IntegerBasicSplitCommaArguments($source, $lineNumber)
{
    $arguments = array();
    $current = "";
    $depth = 0;
    $inString = false;
    for($position = 0; $position < strlen($source); $position++)
    {
        $character = $source[$position];
        if($character === '"')
            $inString = !$inString;
        elseif(!$inString && $character === "(")
            $depth++;
        elseif(!$inString && $character === ")")
            $depth--;

        if($character === "," && !$inString && $depth === 0)
        {
            if(trim($current) === "")
                Error("Apple II Integer BASIC line ".$lineNumber." has an empty comma-separated argument.");
            $arguments[] = trim($current);
            $current = "";
        }
        else
            $current .= $character;
    }
    if($inString || $depth !== 0)
        Error("Apple II Integer BASIC line ".$lineNumber." has unmatched string or parentheses in its arguments.");
    if(trim($current) === "")
        Error("Apple II Integer BASIC line ".$lineNumber." has an empty comma-separated argument.");
    $arguments[] = trim($current);
    return $arguments;
}

function apple2IntegerBasicStringExpressionBytes($source, $lineNumber)
{
    $source = strtoupper(trim($source));
    $bytes = "";
    $position = 0;
    $length = strlen($source);
    $expectingValue = true;

    while($position < $length)
    {
        if(ctype_space($source[$position]))
        {
            $position++;
            continue;
        }
        if($source[$position] === '"')
        {
            if(!$expectingValue)
                Error("Apple II Integer BASIC line ".$lineNumber." has an invalid string expression.");
            $end = strpos($source, '"', $position + 1);
            if($end === false)
                Error("Apple II Integer BASIC line ".$lineNumber." has an unterminated string.");
            $text = substr($source, $position + 1, $end - $position - 1);
            if(preg_match('/[^\x20-\x7E]/', $text))
                Error("Apple II Integer BASIC line ".$lineNumber." contains a non-ASCII string character.");
            $encodedText = "";
            foreach(str_split($text) as $character)
                $encodedText .= chr(ord($character) | 0x80);
            $bytes .= "\x28".$encodedText."\x29";
            $position = $end + 1;
            $expectingValue = false;
            continue;
        }
        if(preg_match('/\G([A-Z][A-Z0-9]*\$)/', $source, $match, 0, $position))
        {
            if(!$expectingValue)
                Error("Apple II Integer BASIC line ".$lineNumber." has an invalid string expression.");
            $name = $match[1];
            $position += strlen($name);
            $bytes .= apple2IntegerBasicStringVariableBytes($name, $lineNumber);
            $groupPosition = $position;
            while($groupPosition < $length && ctype_space($source[$groupPosition]))
                $groupPosition++;
            if($groupPosition < $length && $source[$groupPosition] === "(")
            {
                $position = $groupPosition;
                $arguments = apple2IntegerBasicSplitCommaArguments(
                    apple2IntegerBasicReadGroup($source, $position, $lineNumber),
                    $lineNumber
                );
                if(count($arguments) !== 2)
                    Error("Apple II Integer BASIC line ".$lineNumber." string substrings need a start and length.");
                $bytes .= "\x2D"
                    .apple2IntegerBasicExpressionBytes($arguments[0], $lineNumber)
                    ."\x3E"
                    .apple2IntegerBasicExpressionBytes($arguments[1], $lineNumber)
                    ."\x72";
            }
            $expectingValue = false;
            continue;
        }
        if($source[$position] === "(")
        {
            if(!$expectingValue)
                Error("Apple II Integer BASIC line ".$lineNumber." has an invalid string expression.");
            $group = apple2IntegerBasicReadGroup($source, $position, $lineNumber);
            $bytes .= "\x22".apple2IntegerBasicStringExpressionBytes($group)."\x72";
            $expectingValue = false;
            continue;
        }
        if($source[$position] === "+" && !$expectingValue)
        {
            $bytes .= "\x12";
            $position++;
            $expectingValue = true;
            continue;
        }
        Error("Apple II Integer BASIC line ".$lineNumber." has unsupported string expression syntax near '".$source[$position]."'.");
    }
    if($bytes === "" || $expectingValue)
        Error("Apple II Integer BASIC line ".$lineNumber." has an incomplete string expression.");
    return $bytes;
}

function apple2IntegerBasicExpressionBytes($source, $lineNumber)
{
    $source = strtoupper($source);
    $tokens = array();
    $position = 0;
    $length = strlen($source);
    $expectingValue = true;

    while($position < $length)
    {
        if(ctype_space($source[$position]))
        {
            $position++;
            continue;
        }

        if(preg_match('/\G(\d+)/', $source, $match, 0, $position))
        {
            $number = (int)$match[1];
            if($number > 32767)
                Error("Apple II Integer BASIC line ".$lineNumber." uses a value outside -32768 to 32767.");
            $tokens[] = array("value", apple2IntegerBasicNumberBytes($number, $lineNumber));
            $position += strlen($match[1]);
            $expectingValue = false;
            continue;
        }

        if(preg_match('/\G([A-Z][A-Z0-9]*)(\$?)/', $source, $match, 0, $position))
        {
            $word = $match[1];
            $stringSuffix = $match[2];
            $matchedLength = strlen($match[0]);
            if(in_array($word, array("LEN", "ASC"), true) && $stringSuffix === "")
            {
                if(!$expectingValue)
                    Error("Apple II Integer BASIC line ".$lineNumber." has an invalid numeric expression.");
                $position += $matchedLength;
                $group = apple2IntegerBasicReadGroup($source, $position, $lineNumber);
                $tokens[] = array(
                    "value",
                    ($word === "LEN" ? "\x3B" : "\x3C")
                        .apple2IntegerBasicStringExpressionBytes($group, $lineNumber)
                        ."\x72"
                );
                $expectingValue = false;
                continue;
            }
            if(in_array($word, array("AND", "MOD", "OR"), true) && $stringSuffix === "")
            {
                if($expectingValue)
                    Error("Apple II Integer BASIC line ".$lineNumber." has an invalid numeric expression.");
                $operatorTokens = array("AND"=>0x1D, "OR"=>0x1E, "MOD"=>0x1F);
                $tokens[] = array("operator", chr($operatorTokens[$word]));
                $expectingValue = true;
            }
            elseif($word === "NOT" && $stringSuffix === "")
            {
                if(!$expectingValue)
                    Error("Apple II Integer BASIC line ".$lineNumber." has an invalid numeric expression.");
                $tokens[] = array("unary", "\x37");
            }
            else
            {
                if(!$expectingValue)
                    Error("Apple II Integer BASIC line ".$lineNumber." has an invalid numeric expression.");
                if($stringSuffix !== "")
                    Error("Apple II Integer BASIC line ".$lineNumber." uses a string variable in a numeric expression.");
                $variableBytes = apple2IntegerBasicVariableBytes($word, $lineNumber);
                $position += $matchedLength;
                $groupPosition = $position;
                while($groupPosition < $length && ctype_space($source[$groupPosition]))
                    $groupPosition++;
                if($groupPosition < $length && $source[$groupPosition] === "(")
                {
                    $position = $groupPosition;
                    $index = apple2IntegerBasicReadGroup($source, $position, $lineNumber);
                    if(strpos($index, ",") !== false)
                        Error("Apple II Integer BASIC line ".$lineNumber." supports only one-dimensional numeric arrays.");
                    $variableBytes .= "\x2A".apple2IntegerBasicExpressionBytes($index, $lineNumber)."\x72";
                }
                $tokens[] = array("value", $variableBytes);
                $expectingValue = false;
            }
            if(in_array($word, array("AND", "MOD", "OR"), true) && $stringSuffix === ""
                || $word === "NOT" && $stringSuffix === "")
                $position += $matchedLength;
            continue;
        }

        $twoCharacterOperator = substr($source, $position, 2);
        $comparisonTokens = array(
            ">="=>0x18, "<="=>0x1A, "<>"=>0x1B
        );
        if(isset($comparisonTokens[$twoCharacterOperator]))
        {
            Error("Apple II Integer BASIC line ".$lineNumber." has a comparison operator outside an IF condition.");
        }

        $character = $source[$position];
        if($character === "(")
        {
            if(!$expectingValue)
                Error("Apple II Integer BASIC line ".$lineNumber." has an invalid numeric expression.");
            $tokens[] = array("open", "\x22");
            $position++;
            continue;
        }
        if($character === ")")
        {
            if($expectingValue)
                Error("Apple II Integer BASIC line ".$lineNumber." has an invalid numeric expression.");
            $tokens[] = array("close", "\x72");
            $position++;
            $expectingValue = false;
            continue;
        }

        $binaryTokens = array("+"=>0x12, "-"=>0x13, "*"=>0x14, "/"=>0x15, "^"=>0x20);
        if(isset($binaryTokens[$character]))
        {
            if($expectingValue)
            {
                if($character === "+")
                    $tokens[] = array("unary", "\x35");
                elseif($character === "-")
                    $tokens[] = array("unary", "\x36");
                else
                    Error("Apple II Integer BASIC line ".$lineNumber." has an invalid numeric expression.");
            }
            else
            {
                $tokens[] = array("operator", chr($binaryTokens[$character]));
                $expectingValue = true;
            }
            $position++;
            continue;
        }

        if($character === "=" || $character === "#" || $character === ">" || $character === "<")
            Error("Apple II Integer BASIC line ".$lineNumber." has a comparison operator outside an IF condition.");
        Error("Apple II Integer BASIC line ".$lineNumber." has unsupported expression syntax near '".$character."'.");
    }

    if(count($tokens) === 0 || $expectingValue)
        Error("Apple II Integer BASIC line ".$lineNumber." has an incomplete numeric expression.");

    $bytes = "";
    $openParens = 0;
    foreach($tokens as $token)
    {
        if($token[0] === "open")
            $openParens++;
        elseif($token[0] === "close")
        {
            $openParens--;
            if($openParens < 0)
                Error("Apple II Integer BASIC line ".$lineNumber." has unmatched parentheses.");
        }
        $bytes .= $token[1];
    }
    if($openParens !== 0)
        Error("Apple II Integer BASIC line ".$lineNumber." has unmatched parentheses.");

    return $bytes;
}

function apple2IntegerBasicSplitStatements($source, $lineNumber)
{
    if(preg_match('/^REM(?:\s|$)/i', ltrim($source)))
        return array(trim($source));

    $statements = array();
    $current = "";
    $inString = false;
    $depth = 0;
    for($position = 0; $position < strlen($source); $position++)
    {
        $character = $source[$position];
        if($character === '"')
            $inString = !$inString;
        elseif(!$inString && $character === "(")
            $depth++;
        elseif(!$inString && $character === ")")
            $depth--;

        if($character === ":" && !$inString && $depth === 0)
        {
            if(preg_match('/^REM(?:\s|$)/i', ltrim($current)))
            {
                $current .= $character;
                continue;
            }
            if(trim($current) === "")
                Error("Apple II Integer BASIC line ".$lineNumber." contains an empty statement before a colon.");
            $statements[] = trim($current);
            $current = "";
        }
        else
            $current .= $character;
    }

    if($inString)
        Error("Apple II Integer BASIC line ".$lineNumber." has an unterminated string.");
    if($depth !== 0)
        Error("Apple II Integer BASIC line ".$lineNumber." has unmatched parentheses.");
    if(trim($current) === "")
        Error("Apple II Integer BASIC line ".$lineNumber." ends with an empty statement.");
    $statements[] = trim($current);
    return $statements;
}

function apple2IntegerBasicIfBytes($source, $lineNumber)
{
    if(!preg_match('/^IF\s+(.+?)\s*(<>|>=|<=|#|=|>|<)\s*(.+?)\s+THEN\s+(\d+)$/i', $source, $match))
        return false;

    $comparisonTokens = array("="=>0x16, "#"=>0x17, ">="=>0x18, ">"=>0x19,
        "<="=>0x1A, "<>"=>0x1B, "<"=>0x1C);
    $target = (int)$match[4];
    if($target < 1 || $target > 32767)
        Error("Apple II Integer BASIC line ".$lineNumber." has an IF target outside 1 to 32767.");

    return "\x60"
        .apple2IntegerBasicExpressionBytes($match[1], $lineNumber)
        .chr($comparisonTokens[$match[2]])
        .apple2IntegerBasicExpressionBytes($match[3], $lineNumber)
        ."\x25"
        .apple2IntegerBasicNumberBytes($target, $lineNumber);
}

function apple2IntegerBasicStatementBytes($source, $lineNumber)
{
    $source = trim($source);
    if(preg_match('/^REM(?:\s|$)/i', $source))
    {
        $comment = trim(substr($source, 3));
        if(preg_match('/[^\x20-\x7E]/', $comment))
            Error("Apple II Integer BASIC line ".$lineNumber." contains non-ASCII REM text.");
        $encoded = "";
        foreach(str_split(strtoupper($comment)) as $character)
            $encoded .= chr(ord($character) | 0x80);
        return "\x5D".$encoded;
    }

    if(preg_match('/^DIM\s+(.+)$/i', $source, $match))
    {
        $dimensions = apple2IntegerBasicSplitCommaArguments($match[1], $lineNumber);
        $bytes = "\x4F";
        foreach($dimensions as $index => $dimension)
        {
            if(!preg_match('/^([A-Z][A-Z0-9]*)(\$?)\s*\(\s*(\d+)\s*\)$/i', $dimension, $dimensionMatch))
                Error("Apple II Integer BASIC line ".$lineNumber." uses unsupported DIM syntax: ".$dimension);
            $name = strtoupper($dimensionMatch[1]);
            $isString = $dimensionMatch[2] === "$";
            $size = (int)$dimensionMatch[3];
            if($size < 1 || $size > 255)
                Error("Apple II Integer BASIC line ".$lineNumber." DIM sizes must be in the range 1 to 255.");
            $bytes .= ($isString
                ? apple2IntegerBasicStringVariableBytes($name."$", $lineNumber)
                : apple2IntegerBasicVariableBytes($name, $lineNumber))
                ."\x2A"
                .apple2IntegerBasicNumberBytes($size, $lineNumber)
                ."\x72";
            if($index < count($dimensions) - 1)
                $bytes .= "\x23";
        }
        return $bytes;
    }

    if(preg_match('/^END$/i', $source))
        return "\x51";
    if(preg_match('/^RETURN$/i', $source))
        return "\x5B";
    if(preg_match('/^GOTO\s+(\d+)$/i', $source, $match))
    {
        $target = (int)$match[1];
        if($target < 1 || $target > 32767)
            Error("Apple II Integer BASIC line ".$lineNumber." has a GOTO target outside 1 to 32767.");
        return "\x5F".apple2IntegerBasicNumberBytes($target, $lineNumber);
    }
    if(preg_match('/^GOSUB\s+(\d+)$/i', $source, $match))
    {
        $target = (int)$match[1];
        if($target < 1 || $target > 32767)
            Error("Apple II Integer BASIC line ".$lineNumber." has a GOSUB target outside 1 to 32767.");
        return "\x5C".apple2IntegerBasicNumberBytes($target, $lineNumber);
    }

    $ifBytes = apple2IntegerBasicIfBytes($source, $lineNumber);
    if($ifBytes !== false)
        return $ifBytes;

    if(preg_match('/^FOR\s+([A-Z][A-Z0-9]*)\s*=\s*(.+?)\s+TO\s+(.+?)(?:\s+STEP\s+(.+))?$/i', $source, $match))
    {
        $bytes = "\x55".apple2IntegerBasicVariableBytes($match[1], $lineNumber)."\x56"
            .apple2IntegerBasicExpressionBytes($match[2], $lineNumber)
            ."\x57".apple2IntegerBasicExpressionBytes($match[3], $lineNumber);
        if(isset($match[4]) && trim($match[4]) !== "")
            $bytes .= "\x58".apple2IntegerBasicExpressionBytes($match[4], $lineNumber);
        return $bytes;
    }
    if(preg_match('/^NEXT(?:\s+([A-Z][A-Z0-9]*))?$/i', $source, $match))
        return "\x59".(isset($match[1]) && $match[1] !== ""
            ? apple2IntegerBasicVariableBytes($match[1], $lineNumber)
            : "");

    if(preg_match('/^PRINT\s+(.+)$/is', $source, $match))
    {
        $value = trim($match[1]);
        if(strlen($value) >= 2 && $value[0] === '"' && substr($value, -1) === '"')
        {
            $text = substr($value, 1, -1);
            if(strpos($text, '"') !== false)
                Error("Apple II Integer BASIC line ".$lineNumber." does not support embedded quotes in PRINT strings.");
            if(preg_match('/[^\x20-\x7E]/', $text))
                Error("Apple II Integer BASIC line ".$lineNumber." contains a non-ASCII string character.");
            $encoded = "";
            foreach(str_split(strtoupper($text)) as $character)
                $encoded .= chr(ord($character) | 0x80);
            return "\x61\x28".$encoded."\x29";
        }
        $stringProbe = $value;
        while(isset($stringProbe[0]) && $stringProbe[0] === "(")
            $stringProbe = ltrim(substr($stringProbe, 1));
        if($value !== "" && (isset($stringProbe[0]) && $stringProbe[0] === '"'
            || preg_match('/^[A-Z][A-Z0-9]*\$/i', $stringProbe)))
            return "\x63".apple2IntegerBasicStringExpressionBytes($value, $lineNumber);
        return "\x62".apple2IntegerBasicExpressionBytes($value, $lineNumber);
    }

    $explicitLet = false;
    if(preg_match('/^LET\s+/i', $source))
    {
        $explicitLet = true;
        $source = preg_replace('/^LET\s+/i', '', $source, 1);
    }
    if(preg_match('/^([A-Z][A-Z0-9]*)(\$?)/i', $source, $match))
    {
        $name = strtoupper($match[1]);
        $isString = $match[2] === "$";
        $position = strlen($match[0]);
        $left = substr($source, $position);
        $subscript = false;
        $leftPosition = 0;
        while($leftPosition < strlen($left) && ctype_space($left[$leftPosition]))
            $leftPosition++;
        if($leftPosition < strlen($left) && $left[$leftPosition] === "(")
        {
            $leftPosition = 0;
            $index = apple2IntegerBasicReadGroup($left, $leftPosition, $lineNumber);
            if($isString)
            {
                $substringArguments = apple2IntegerBasicSplitCommaArguments($index, $lineNumber);
                if(count($substringArguments) !== 2)
                    Error("Apple II Integer BASIC line ".$lineNumber." string substrings need a start and length.");
                $subscript = true;
            }
            else
            {
                if(strpos($index, ",") !== false)
                    Error("Apple II Integer BASIC line ".$lineNumber." supports only one-dimensional numeric arrays.");
                $subscript = true;
            }
            $left = substr($left, $leftPosition);
        }
        if(preg_match('/^\s*=\s*(.+)$/s', $left, $assignment))
        {
            if($isString)
            {
                $target = apple2IntegerBasicStringVariableBytes($name."$", $lineNumber);
                if($subscript)
                    $target .= "\x2D"
                        .apple2IntegerBasicExpressionBytes($substringArguments[0], $lineNumber)
                        ."\x3E"
                        .apple2IntegerBasicExpressionBytes($substringArguments[1], $lineNumber)
                        ."\x72";
                $value = apple2IntegerBasicStringExpressionBytes($assignment[1], $lineNumber);
            }
            else
            {
                $target = apple2IntegerBasicVariableBytes($name, $lineNumber);
                if($subscript)
                {
                    $subscriptSource = substr($source, $position);
                    $subscriptPosition = 0;
                    while($subscriptPosition < strlen($subscriptSource)
                        && ctype_space($subscriptSource[$subscriptPosition]))
                        $subscriptPosition++;
                    $arrayIndex = apple2IntegerBasicReadGroup(
                        $subscriptSource,
                        $subscriptPosition,
                        $lineNumber
                    );
                    $target .= "\x2A".apple2IntegerBasicExpressionBytes($arrayIndex, $lineNumber)."\x72";
                }
                $value = apple2IntegerBasicExpressionBytes($assignment[1], $lineNumber);
            }
            return ($explicitLet ? "\x5E" : "").$target."\x71".$value;
        }
    }

    Error("Apple II Integer BASIC line ".$lineNumber." uses syntax outside the supported subset: ".$source);
}

function apple2IntegerBasicEncodeProgram($basicLines)
{
    $program = "";
    $lastLineNumber = 0;
    foreach($basicLines as $index => $line)
    {
        $line = rtrim($line, " \t\r\n");
        if(trim($line) === "")
            continue;
        if(!preg_match('/^\s*(\d+)\s*(.*)$/s', $line, $match))
            Error("Apple II Integer BASIC line ".($index + 1)." must start with a line number.");

        $lineNumber = (int)$match[1];
        if($lineNumber < 1 || $lineNumber > 32767)
            Error("Apple II Integer BASIC line numbers must be in the range 1 to 32767.");
        if($lineNumber <= $lastLineNumber)
            Error("Apple II Integer BASIC line ".$lineNumber." must be greater than the previous line number.");

        $source = $match[2];
        if(strlen($source) > 128)
            Error("Apple II Integer BASIC line ".$lineNumber." exceeds the 128-character source-line limit.");
        if(preg_match('/[^\x20-\x7E\t]/', $source))
            Error("Apple II Integer BASIC line ".$lineNumber." contains a non-ASCII source character.");
        $source = str_replace("\t", " ", $source);
        if(trim($source) === "")
            continue;

        $statements = apple2IntegerBasicSplitStatements($source, $lineNumber);
        $statementBytes = "";
        foreach($statements as $statementIndex => $statement)
        {
            if($statementIndex > 0)
                $statementBytes .= "\x03";
            $statementBytes .= apple2IntegerBasicStatementBytes($statement, $lineNumber);
        }
        $recordLength = 1 + 2 + strlen($statementBytes) + 1;
        if($recordLength > 255)
            Error("Apple II Integer BASIC line ".$lineNumber." exceeds the 255-byte tokenized record limit.");
        $program .= chr($recordLength).pack('v', $lineNumber).$statementBytes."\x01";
        $lastLineNumber = $lineNumber;
    }

    if($program === "")
        Error("Apple II Integer BASIC needs at least one numbered program line.");
    if(strlen($program) > 0x8E00)
        Error("Apple II Integer BASIC program exceeds the default 48 KB DOS 3.3 workspace.");

    return array(
        "program" => $program,
        "file" => pack('v', strlen($program)).$program
    );
}

function apple2CassetteChecksum($data)
{
    $checksum = 0xFF;
    for($index = 0; $index < strlen($data); $index++)
        $checksum ^= ord($data[$index]);
    return chr($checksum);
}

function apple2WavHold(&$wave, &$ticks, $durationMicroseconds, $value)
{
    $ticks += $durationMicroseconds;
    $endSample = (int)round($ticks * $wave["rate"] / 1000000);
    wavHoldSamples($wave, $endSample, $value);
}

function apple2WavPulse(&$wave, &$ticks, &$high, $durationMicroseconds)
{
    apple2WavHold($wave, $ticks, $durationMicroseconds, $high ? $wave["high"] : $wave["low"]);
    $high = !$high;
}

function apple2WavRecord(&$wave, &$ticks, &$high, $data)
{
    // Monitor cassette header: 8192 cycles at 1300 microseconds per cycle.
    for($cycle = 0; $cycle < 8192; $cycle++)
    {
        apple2WavPulse($wave, $ticks, $high, 650);
        apple2WavPulse($wave, $ticks, $high, 650);
    }

    // One half-cycle at 2500 Hz followed by one at 2000 Hz marks the data.
    apple2WavPulse($wave, $ticks, $high, 200);
    apple2WavPulse($wave, $ticks, $high, 250);
    $record = $data.apple2CassetteChecksum($data);
    for($offset = 0; $offset < strlen($record); $offset++)
    {
        $byte = ord($record[$offset]);
        for($bit = 7; $bit >= 0; $bit--)
        {
            $halfCycle = (($byte >> $bit) & 1) ? 500 : 250;
            apple2WavPulse($wave, $ticks, $high, $halfCycle);
            apple2WavPulse($wave, $ticks, $high, $halfCycle);
        }
    }
}

function apple2WriteCassetteWav($filename, $program, $parseOptions)
{
    $wave = wavOpen($filename, $parseOptions->wavRate, $parseOptions->wavInvert);
    $ticks = 0;
    $high = false;
    apple2WavHold($wave, $ticks, 1000000, $wave["mid"]);
    apple2WavRecord($wave, $ticks, $high, pack('v', strlen($program)));
    apple2WavRecord($wave, $ticks, $high, $program);
    wavClose($wave, true);
}

function apple2OutputBase($filename)
{
    $extension = pathinfo($filename, PATHINFO_EXTENSION);
    if($extension === "")
        return $filename;
    return substr($filename, 0, -(strlen($extension) + 1));
}

function writeApple2Outputs($basicLines, $parseOptions)
{
    $encoded = apple2IntegerBasicEncodeProgram($basicLines);
    $base = apple2OutputBase($parseOptions->outputFilename);
    $files = array(
        "bas" => $base.".bas",
        "wav" => $base.".wav",
        "dsk" => $base.".dsk"
    );
    $disk = apple2Dos33BuildDisk($encoded["file"], $files["bas"]);

    if(@file_put_contents($files["bas"], $encoded["file"]) === false)
        Error("Unable to write Apple II Integer BASIC file ".$files["bas"].".");
    apple2WriteCassetteWav($files["wav"], $encoded["program"], $parseOptions);
    if(@file_put_contents($files["dsk"], $disk) === false)
        Error("Unable to write Apple II DOS 3.3 disk image ".$files["dsk"].".");

    $parseOptions->outputFilename = $files["bas"];
    $parseOptions->outputFiles = array_values($files);
    if($parseOptions->verboseMode)
    {
        echo "Apple II Integer BASIC program: ".strlen($encoded["program"])." token bytes".PHP_EOL;
        echo "Apple II cassette WAV: ".$parseOptions->wavRate." Hz, two DOS 3.3-compatible cassette records".PHP_EOL;
        echo "Apple II DSK: non-bootable DOS 3.3 data disk with one type-I file".PHP_EOL;
    }
}
