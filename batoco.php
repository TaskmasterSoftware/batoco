<?php
// BATOCO (C) Taskmaster Software 2025 - This code is released under the GPL v3 license
// Uses code from UTO's drb.php from DAAD Ready
// Uses inspiration and some converted code from zxmakebas.c by Russell Marks, 1998
// zxtext2p.c by Chris Cowley
// A ZX81 BASIC to P-File Converter by maziac
// Lambatext2p by Xavsnap

//This code isn't designed to be efficient, but aiming for clarity so I can remember what it is supposed to do
//twenty years from now

//Run from the command line with: php batoco.php input.txt [options]
//or call it through a web server (see parseWebOptions() for the accepted parameters).

//Machine types SPECTRUM, NF300, LAMBDA1, LAMBDA2, ZX80, ZX81, TIMEX, PLUS3, NEXT

global $parseOptions;
global $basicLines;


//Line endings are normalised when the input file is read, so the deprecated
//auto_detect_line_endings setting is no longer needed.
define("WEB_MODE", PHP_SAPI !== 'cli');
//Web mode reads input files from WEB_INPUT_DIR (only with these extensions) and writes
//output files to WEB_OUTPUT_DIR. Define either constant before this point, or edit here.
if(!defined("WEB_INPUT_DIR")) define("WEB_INPUT_DIR", __DIR__);
if(!defined("WEB_OUTPUT_DIR")) define("WEB_OUTPUT_DIR", __DIR__);
define("WEB_INPUT_EXTENSIONS", ['txt','bas','asc','lst','zxb']);
define("WEB_MAX_INPUT_BYTES", 1048576);
//ZX80 variable names store the first letter as a five bit "reduced" letter in the low bits of the name byte.
//false: A=1 ... Z=26 (character code minus 37, as the ZX81 does). true: the low five bits of the character code.
//This is the one detail of the ZX80 variable format that wasn't confirmed, if variables made with
//#!basic-vars: aren't found by the ZX80 then change it.
define("ZX80_LETTER_MASK", false);

//The tokeniser looks one character past the end of a line in places. PHP 7 ignored that silently,
//PHP 8 reports a warning (and gives an empty string, which is what the code expects), so hide just that warning.
set_error_handler(function($errno, $errstr) {
    return strpos($errstr, 'Uninitialized string offset') !== false;
}, E_WARNING | E_NOTICE);

define("VERSION_NUMBER","0.2.0");
define("DEFAULT_OUTPUT","out.tap");
define("DEFAULT_OUTPUT_81","out.p");
define("DEFAULT_OUTPUT_80","out.o");
define("DEFAULT_EXTENSION","tap");
define("DEFAULT_EXTENSION_81","p");
define("DEFAULT_EXTENSION_80","o");



//================================================================= helper functions =====================================================
// Replace all instances of array keys in  string with array values
function strReplaceAssoc(array $replace, $subject) {

    return str_replace(array_keys($replace), array_values($replace), $subject);

 }
 // Replace all instances of array keys in  string with array values case insensitive
 function strReplaceAssoci(array $replace, $subject) {

    return str_ireplace(array_keys($replace), array_values($replace), $subject);

 }

 // Get string from between delimiters
 function getDelimitedString($string,$openingdelimiter,$closingdelimiter)
 {
    $pattern = "/".preg_quote($openingdelimiter, '/')."(.*?)".preg_quote($closingdelimiter, '/')."/";
    preg_match($pattern, $string, $matches);
    return $matches[1] ?? '';
 }

function frexp ( $number, $subMachine )
{

    $returnArray = array();
    //Check if not a float and between -65535 and 65535
    if(($number==(int)$number && $number>=-65535 && $number<=65535 && $subMachine!="ZX81") or $subMachine == "ZX80")//NOTE ZX81 only stores variables as floats, ZX80 as integers
    {
        /*There is an alternative way of storing whole numbers between -65535 and +65535:

        the first byte is 0.
        the second byte is 0 for a positive number, FFh for a negative one.
        the third and fourth bytes are the less (b7:0) and more (b15:8) significant bytes of the number (or the number +131072 if it is negative).
        the fifth byte is 0.  */
        if($subMachine=="ZX80")
        {
            $returnArray=[] ;
        }
        else
        {
            $returnArray[] = 0x0E;
            $returnArray[] = 0x00;
            if($number < 0)
                $returnArray[] = 0xFF;
            else
                $returnArray[] = 0x00;
            $returnArray[] = ($number & 0xff);
            $returnArray[] = ($number & 0xff00) >> 8;
            $returnArray[] = 0x00;
        }

    }
    else
    {
        $number = abs($number);
        $exponent = 0;
        // Normalize the number
        while ($number >= 1.0) {
            $number /= 2.0;
            $exponent++;
        }

        while ($number != 0 && $number < 0.5) {
            $number *= 2.0;
            $exponent--;
        }

        if ($exponent < -128 || $exponent > 127) {
            Error("Exponent out of range (number too big). Exponent = ".$exponent);
        }

        if ($number != 0) {
            $exponent = 128 + $exponent;
        }
        $number *= 2.0;
        $mantissa = 0;

        for ($f = 0; $f < 32; $f++) {
            $mantissa = ($mantissa << 1) | intval($number);
            $number -= (int) intval($number);
            $number *= 2.0;
        }
        /* Now, if (int)num is non-zero (well, 1) then we should generally
         * round up 1. We don't do this if it would cause an overflow in the
         * mantissa, though.
         */

         if (intval($number) && $mantissa != 0xFFFFFFFF) $mantissa++;

         /* finally, zero out the top bit */
         $mantissa &= 0x7FFFFFFF;
        //A numerical constant in the program is followed by its binary form, using the character CHR$ 14 followed by five bytes for the number itself.
        if($subMachine=="ZX81")
            $returnArray[] = 0X7E;
        else
            $returnArray[] = 0x0E;
        $returnArray[] = $exponent; //Zero has a special representation in which all 5 bytes are 0.
        $returnArray[] = ($mantissa & 0xFF000000) >> 24;
        $returnArray[] = ($mantissa & 0xFF0000) >> 16;
        $returnArray[] = ($mantissa & 0xFF00) >> 8;
        $returnArray[] = $mantissa & 0XFF;

    }
    return $returnArray;

}


//================================================================= end helper functions =================================================
function usageHelp($exitCode = 1) {
    echo "batoco.php - GPL v3 by TaskmasterSoftware.\n\n";

    echo "usage: php batoco [input_file] [-hlprt3v(vn)] [-a line] [-i incr] [-n speccy_filename]\n";
    echo "                [-o output_file] [-s line]\n\n";
    echo "Informational Flags\n";
    echo "        -vn     output version number.\n";
    echo "        -h      give this usage help.\n";
    echo "        -v      verbose mode.\n";
    echo "Label-related Flags\n";
    echo "        -i      in labels mode, set line number incr. (default 2).\n";
    echo "        -l      use labels rather than line numbers.\n";
    echo "        -s      in labels mode, set starting line number.\n";
    echo "Settings Flags\n";
    echo "        -m      set machine type: SPECTRUM, SPECTRUM16K, LAMBDA1, LAMBDA2, ZX80, ZX81, TIMEX, PLUS3, NEXT, SAM, TRS80, COCO1, COCO2, DRAGON32, DRAGON64, NF300, C64, VIC20, PET, CBM, PLUS4, C128, BBCMODELA, BBCMICRO, BBCMASTER, ELECTRON, CPC464, CPC664, CPC6128, MSX1, MSX2, ATARIBASICA, ATARIBASICB, ATARIBASICC, ATARI400, ATARI800, ATARI600XL, ATARI800XLB, ATARI800XLC, ATARI65XE, ATARI130XE, ATARI800XE, ATARIXEGS, ACORNATOM, ORIC1, ATMOS, APPLE1, APPLE2, APPLE2PLUS, APPLE2E, APPLE2C, APPLE2GS\n";
    echo "        -a      set auto-start line of basic file (default none).\n";
    echo "        -n      set cassette filename or description where supported.\n";
    echo "        -o      specify output file (default ",DEFAULT_OUTPUT,").\n";
    echo "        -r      output raw headerless file (default is .tap file).\n";
    echo "        -t      NEXT only: output a standard Spectrum .TAP cassette image (default is .BAS).\n";
    echo "        -z      output TZX file (only supported for Spectrum, including SPECTRUM16K, and TIMEX).\n";
    echo "        -f      tokenise the contents of REM statements.\n";
    echo "        -w      output WAV audio (SPECTRUM, TIMEX, ZX80, ZX81, LAMBDA, CPC; Apple I and Apple II tape profiles create WAV, except Apple IIc and IIgs; TRS-80 always creates WAV; NEXT is not verified).\n";
    echo "        -wr     WAV sample rate, 8000 to 192000 (default 44100).\n";
    echo "        -wi     invert the WAV signal (try this if a machine won't load the tape).\n";
    echo "        -cs     Commodore: lowercase letters in text are the unshifted ones (petcat's way).\n";
    echo "        -d      C64 only: make a .D64 disk image holding the program (named by -n or the output file).\n";
    echo "        -dsk    CPC only: make an AMSDOS .DSK; Apple II and SAM profiles create data disks by default.\n";
    echo "        -cdt    CPC only: make a native cassette .CDT image for stock machines (named by the output file).\n";
    echo "        -dn     C64 only: the name of the disk in the image (up to 16 characters).\n";
    echo "        -ap     Apple I BASIC profile (currently WOZ).\n";
    echo "Deprecated Flags\n";
    echo "        -3      output a +3DOS compatible file (default is .tap file).\n";
    echo "        -p      output .p instead (set ZX81 mode).\n";
    exit($exitCode);
}

function Error($msg)
{
    if(WEB_MODE)
    {
        //Anything echoed so far (verbose output, warnings) is sent along with the error
        $log = "";
        while(ob_get_level() > 0) $log .= ob_get_clean();
        if(!headers_sent())
        {
            http_response_code(400);
            header("Content-Type: text/plain; charset=utf-8");
        }
        echo $log."Error: ".$msg.PHP_EOL;
        exit(2);
    }
    echo "Error: ".$msg.PHP_EOL;
    exit(2);
}

function Warning($msg)
{
    echo "Warning: ".$msg.PHP_EOL;
}

//Replace the extension of a file name, keeping any directory part
function changeExtension($filename, $newExtension)
{
    $info = pathinfo($filename);
    $dir = (isset($info['dirname']) && $info['dirname'] !== '.') ? $info['dirname'].DIRECTORY_SEPARATOR : '';
    return $dir.$info['filename'].'.'.$newExtension;
}

//Turn an option value into an integer in a range, or stop with an error
function intOption($value, $min, $max, $what)
{
    if(!is_scalar($value) || !preg_match('/^\s*-?\d+\s*$/', (string)$value))
        Error($what." must be a whole number.");
    $value = (int)$value;
    if($value < $min || $value > $max)
        Error($what." must be in the range ".$min." to ".$max.".");
    return $value;
}



function parseCliOptions($argv, $nextParam, &$parseOptions)
{
    //Options that take a value must be followed by one
    $needValue = function($option) use (&$nextParam, $argv) {
        if($nextParam >= sizeof($argv))
            Error("Option ".$option." needs a value.");
        return $argv[$nextParam++];
    };
    $inputFound = false;
    while ($nextParam<sizeof($argv))
    {
        $currentParam = $argv[$nextParam]; $nextParam++;
        if (substr($currentParam,0,1)=='-' && strlen($currentParam) > 1)
        {
            $currentParam = strtoupper($currentParam);
            switch ($currentParam)
            {
                case "-VN" : echo "Version number: ",VERSION_NUMBER,"\n";exit(0);
                case "-V" : $parseOptions->verboseMode = true;break;
                case "-A" : $parseOptions->autostartLine = intOption($needValue($currentParam), 0, 9999, "Auto-start line");
                            break;
                case "-H" : usageHelp(0);
                case "-I" : $parseOptions->setLabelModeIncrement = intOption($needValue($currentParam), 1, 1000, "Label line increment");break;
                case "-L" : $parseOptions->useLabels = true;break;
                case "-N" : $parseOptions->spectrumFilename = $needValue($currentParam);break;
                case "-O" : $parseOptions->outputFilename = $needValue($currentParam);break;
                case "-P" : $parseOptions->zx81Mode = true;$parseOptions->outputFormat = "P81";break;
                case "-R" : $parseOptions->outputTapeMode = false;$parseOptions->outputRawFileMode = true;$parseOptions->outputFormat = "RAW";break;
                case "-3" : $parseOptions->outputTapeMode = false;$parseOptions->outputPlus3DOSFileMode = true;$parseOptions->outputFormat = "DOS";break;
                case "-S" : $parseOptions->setLabelsModeStartLineNumber = intOption($needValue($currentParam), 0, 9999, "Label start line number");break;
                case "-M" : $parseOptions->machineType = strtoupper($needValue($currentParam));break;
                case "-Z" : $parseOptions->outputTZX = true;break;
                case "-T" : $parseOptions->outputNextTap = true;break;
                case "-F" : $parseOptions->parseREM = true;break;
                case "-W" : $parseOptions->outputWav = true;break;
                case "-WR" : $parseOptions->wavRate = intOption($needValue($currentParam), 8000, 192000, "WAV sample rate");break;
                case "-WI" : $parseOptions->wavInvert = true;break;
                case "-CS" : $parseOptions->commodoreSwapCase = true;break;
                case "-D" : $parseOptions->outputD64 = true;break;
                case "-DSK" : $parseOptions->outputDsk = true;break;
                case "-CDT" : $parseOptions->outputCdt = true;break;
                case "-DN" : $parseOptions->diskName = $needValue($currentParam);break;
                case "-AP" : $parseOptions->apple1BasicProfile = $needValue($currentParam);break;
                default: Error("$currentParam is not a valid option");
            }
        }
        else
        {
            //The first thing that is not an option is the input file
            if($inputFound)
                Error("Unexpected extra argument: ".$currentParam);
            $parseOptions->inputFilename = $currentParam;
            $inputFound = true;
        }
    }
    if(!$inputFound)
        usageHelp();
}

//Shared by the GET and POST parsers.
//This file can be called like http://localhost/batoco.php?input=input.txt
//Supported parameters are
// v=on                     : Turns verbose mode on (the log is included in the response)
// a=<autostartline>        : Sets the line number to auto run the program from
// i=<IncrementInterval>    : In labels mode, set line number incr. (default 2).
// l=on                     : use labels rather than line numbers.
// n=<Filename>             : set Spectrum filename (to be given in tape header).
// o=<OutputFilename>       : name of the output file, written to WEB_OUTPUT_DIR (letters, digits, . _ - only).
// p=on                     : output .p instead (set ZX81 mode).
// r=on                     : output raw headerless file (default is .tap file).
// 3=on                     : output a +3DOS compatible file (default is .tap file).
// s=<StartNumber>          : in labels mode, set starting line number
// m=<Machine>              : machine type (SPECTRUM, SPECTRUM16K, LAMBDA1, LAMBDA2, ZX80, ZX81, TIMEX, PLUS3, NEXT, SAM, TRS80, COCO1, COCO2, DRAGON32, DRAGON64, NF300, C64, VIC20, PET, CBM, PLUS4, C128, BBCMODELA, BBCMICRO, BBCMASTER, ELECTRON, CPC464, CPC664, CPC6128, APPLE1, APPLE2, APPLE2PLUS, APPLE2E, APPLE2C, APPLE2GS)
// input=<Input filename>   : Name of the file (in the script's input directory) to read and convert
// z=on                     : output a TZX file (only supported for Spectrum, including SPECTRUM16K, or TIMEX)
// t=on                     : NEXT only, output a standard Spectrum .TAP cassette image instead of native .BAS
// f=on                     : Tokenise the contents of REM statements
// w=on                     : output WAV audio for cassette playback (NEXT tape audio is not verified)
// wr=<rate>                : WAV sample rate from 8000 to 192000 (default 44100)
// wi=on                    : invert the WAV signal (try this if a machine won't load the tape)
// cs=on                    : Commodore only, lowercase letters in text are the unshifted ones (the way petcat does it)
// d=on                     : C64 only, make a .D64 disk image holding the program (named by n= or the output file)
// dsk=on                   : CPC only, make an AMSDOS .DSK; Apple II profiles always create a DOS 3.3 data .DSK
// cdt=on                   : CPC only, make a native cassette .CDT image
// dn=<DiskName>            : C64 only, the name of the disk in the image (up to 16 characters)
// ap=<Profile>             : Apple I BASIC output profile (currently WOZ)
//e.g. http://localhost/batoco.php?input=inputfile.bas&v=on&l=on&n=ZMB-TEST&o=outputfile.tap
function parseWebOptions($source, &$parseOptions)
{
    $ok_key_names = ['input', 'v', 'a', 'i', 'l', 'n', 'o', 'p', 'r', '3', 's','m','z','t','f','w','wr','wi','cs','d','dsk','cdt','dn','ap'];
    $a = array_change_key_case($source, CASE_UPPER);
    $okUpper = array_map('strtoupper', $ok_key_names);
    foreach(array_keys($a) as $key)
    {
        if(!in_array((string)$key, $okUpper, true))
            Error("Bad Parameter Structure: Only use acceptable parameters.");
    }
    //Every value has to be a plain string (not an array such as o[]=x)
    foreach($a as $value)
    {
        if(!is_string($value))
            Error("Bad Parameter Structure: Only use acceptable parameters.");
    }

    if (array_key_exists("V",$a) ) $parseOptions->verboseMode = true;
    if (array_key_exists("A",$a) ) $parseOptions->autostartLine = intOption($a['A'], 0, 9999, "Auto-start line");
    if (array_key_exists("I",$a) ) $parseOptions->setLabelModeIncrement = intOption($a['I'], 1, 1000, "Label line increment");
    if (array_key_exists("L",$a) ) $parseOptions->useLabels = true;
    if (array_key_exists("N",$a) )
    {
        //The tape header only holds printable ASCII
        $machineForTapeName = isset($a['M'])
            ? normalizeMachineType($a['M'])
            : normalizeMachineType($parseOptions->machineType);
        $nameLimit = isAcornAtomMachine($machineForTapeName) ? 13 : 10;
        $parseOptions->spectrumFilename = substr(preg_replace('/[^\x20-\x7E]/', '', $a['N']), 0, $nameLimit);
    }
    if (array_key_exists("O",$a) )
    {
        //Output is written into WEB_OUTPUT_DIR, so just a file name is accepted (no directories)
        if(!preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,63}$/', $a['O']))
            Error("Output file name may only contain letters, digits, '.', '_' and '-' (maximum 64 characters).");
        $parseOptions->outputFilename = $a['O'];
    }
    if (array_key_exists("P",$a) ) { $parseOptions->zx81Mode = true; $parseOptions->outputFormat = "P81"; }
    if (array_key_exists("R",$a) ) { $parseOptions->outputTapeMode = false; $parseOptions->outputRawFileMode = true; $parseOptions->outputFormat = "RAW"; }
    if (array_key_exists("3",$a) ) { $parseOptions->outputTapeMode = false; $parseOptions->outputPlus3DOSFileMode = true; $parseOptions->outputFormat = "DOS"; }
    if (array_key_exists("S",$a) ) $parseOptions->setLabelsModeStartLineNumber = intOption($a['S'], 0, 9999, "Label start line number");
    if (array_key_exists("M",$a) ) $parseOptions->machineType = strtoupper($a['M']);
    if (array_key_exists("Z",$a) ) $parseOptions->outputTZX = true;
    if (array_key_exists("T",$a) ) $parseOptions->outputNextTap = true;
    if (array_key_exists("F",$a) ) $parseOptions->parseREM = true;
    if (array_key_exists("W",$a) ) $parseOptions->outputWav = true;
    if (array_key_exists("WR",$a) ) $parseOptions->wavRate = intOption($a['WR'], 8000, 192000, "WAV sample rate");
    if (array_key_exists("WI",$a) ) $parseOptions->wavInvert = true;
    if (array_key_exists("CS",$a) ) $parseOptions->commodoreSwapCase = true;
    if (array_key_exists("D",$a) ) $parseOptions->outputD64 = true;
    if (array_key_exists("DSK",$a) ) $parseOptions->outputDsk = true;
    if (array_key_exists("CDT",$a) ) $parseOptions->outputCdt = true;
    if (array_key_exists("DN",$a) ) $parseOptions->diskName = $a['DN'];
    if (array_key_exists("AP",$a) ) $parseOptions->apple1BasicProfile = $a['AP'];

    if (!array_key_exists("INPUT",$a) )
        Error("No input file given. Use ?input=<file> (one of: ".implode(", ", WEB_INPUT_EXTENSIONS)." files).");
    $parseOptions->inputFilename = resolveWebInputFile($a['INPUT']);
}

//Web mode may only read ordinary BASIC text files from WEB_INPUT_DIR
function resolveWebInputFile($name)
{
    if(!preg_match('/^[A-Za-z0-9][A-Za-z0-9._ -]{0,99}$/', $name))
        Error("Invalid input file name.");
    $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    if(!in_array($extension, WEB_INPUT_EXTENSIONS, true))
        Error("Input files must have one of these extensions: ".implode(", ", WEB_INPUT_EXTENSIONS).".");
    $dir = realpath(WEB_INPUT_DIR);
    $path = $dir === false ? false : realpath($dir.DIRECTORY_SEPARATOR.$name);
    if($path === false || !is_file($path) || dirname($path) !== $dir)
        Error("File not found");
    if(filesize($path) > WEB_MAX_INPUT_BYTES)
        Error("Input file is too large.");
    return $path;
}

function parsePostOptions(&$parseOptions)
{
    parseWebOptions($_POST, $parseOptions);
}

function parseURLOptions(&$parseOptions)
{
    parseWebOptions($_GET, $parseOptions);
}

//Web mode: output files are written to WEB_OUTPUT_DIR and left there for another program to pick up
function webSetup()
{
    ob_start();
    $dir = realpath(WEB_OUTPUT_DIR);
    if($dir === false || !is_dir($dir) || !is_writable($dir))
        Error("The output directory does not exist or is not writable.");
    //Relative output file names (and the temporary file used for headers) now resolve inside it
    chdir($dir);
}

//Web mode: report what happened (the file itself stays on disk)
function webFinish($parseOptions)
{
    $log = "";
    while(ob_get_level() > 0) $log .= ob_get_clean();
    header("Content-Type: text/plain; charset=utf-8");
    if($parseOptions->verboseMode)
        echo $log;
    $outputFiles = isset($parseOptions->outputFiles) ? $parseOptions->outputFiles : array($parseOptions->outputFilename);
    foreach($outputFiles as $filename)
        echo "OK: wrote ".$filename." (".filesize($filename)." bytes)".PHP_EOL;
}

require_once __DIR__.DIRECTORY_SEPARATOR."bbc-basic.php";
require_once __DIR__.DIRECTORY_SEPARATOR."cpc-basic.php";
require_once __DIR__.DIRECTORY_SEPARATOR."msx-basic.php";
require_once __DIR__.DIRECTORY_SEPARATOR."atari-basic.php";
require_once __DIR__.DIRECTORY_SEPARATOR."oric-basic.php";
require_once __DIR__.DIRECTORY_SEPARATOR."acorn-atom-basic.php";
require_once __DIR__.DIRECTORY_SEPARATOR."apple1-basic.php";
require_once __DIR__.DIRECTORY_SEPARATOR."apple2-basic.php";
require_once __DIR__.DIRECTORY_SEPARATOR."apple2-dos33.php";
require_once __DIR__.DIRECTORY_SEPARATOR."apple2-prodos.php";
require_once __DIR__.DIRECTORY_SEPARATOR."apple2-applesoft.php";
require_once __DIR__.DIRECTORY_SEPARATOR."sam-basic.php";
require_once __DIR__.DIRECTORY_SEPARATOR."trs80-basic.php";
require_once __DIR__.DIRECTORY_SEPARATOR."coco-dragon-basic.php";

//--------------------------------------------Add File Headers--------------------------------------------------------
//=================================== Commodore BASIC ===================================
//A BASIC V2 program is a .PRG file: the load address ($0801), then each line as a pointer to the next line,
//the line number, the tokenised text and a zero byte, and finally two zero bytes.
define("DEFAULT_OUTPUT_COMMODORE", "out.prg");
define("DEFAULT_OUTPUT_BBC", "out.bbc");
define("DEFAULT_OUTPUT_CPC", "out.bas");
define("DEFAULT_OUTPUT_MSX", "out.bas");
define("DEFAULT_OUTPUT_ATARI", "out.bas");
define("DEFAULT_OUTPUT_ATOM", "out.bin");
define("DEFAULT_OUTPUT_NEXT", "out.bas");
define("DEFAULT_OUTPUT_TRS80", "out.cas");
define("DEFAULT_OUTPUT_COCODRAGON", "out.cas");
define("C64_LOAD_ADDRESS", 0x0801);
define("C64_BASIC_LIMIT", 0xA000); //BASIC RAM ends at $9FFF
define("SPECTRUM16K_MAX_BASIC_BYTES", 0x8000 - 0x5CCB);

//Common BASIC V2 keywords in token order, the first is token $80. Like the real tokeniser, the first keyword in this
//order that matches is used, which is why TOTAL becomes TO + TAL and GOTO is found before GO.
function commodoreBasic2Keywords()
{
    return array("END","FOR","NEXT","DATA","INPUT#","INPUT","DIM","READ","LET","GOTO","RUN","IF","RESTORE","GOSUB",
        "RETURN","REM","STOP","ON","WAIT","LOAD","SAVE","VERIFY","DEF","POKE","PRINT#","PRINT","CONT","LIST","CLR",
        "CMD","SYS","OPEN","CLOSE","GET","NEW","TAB(","TO","FN","SPC(","THEN","NOT","STEP","+","-","*","/","^","AND",
        "OR",">","=","<","SGN","INT","ABS","USR","FRE","POS","SQR","RND","LOG","EXP","COS","SIN","TAN","ATN","PEEK",
        "LEN","STR$","VAL","ASC","CHR$","LEFT$","RIGHT$","MID$","GO");
}

function isCommodoreMachine($machineType)
{
    return in_array(strtoupper($machineType), array("C64", "VIC20", "PET", "CBM", "PLUS4", "C128"), true);
}

function normalizeMachineType($machineType)
{
    $compact = strtoupper(preg_replace('/[\s\-\/]+/', '', trim($machineType)));
    if($compact == "PETCBM")
        Error("Choose -m PET for BASIC 2.0 or -m CBM for BASIC 4.0.");
    $aliases = array(
        "SPECTRUM16K" => "SPECTRUM16K",
        "ZXSPECTRUM16K" => "SPECTRUM16K",
        "SAM" => "SAM",
        "SAMCOUPE" => "SAM",
        "SAMCOUPé" => "SAM",
        "SAMCOUPÉ" => "SAM",
        "TRS80" => "TRS80",
        "TRS80M1" => "TRS80",
        "TRS80MODELI" => "TRS80",
        "TRS80MODEL1" => "TRS80",
        "TRS80LEVELII" => "TRS80",
        "COCO" => "COCO2",
        "TANDYCOCO" => "COCO2",
        "TRS80COCO" => "COCO2",
        "COLORCOMPUTER" => "COCO2",
        "TANDYCOLORCOMPUTER" => "COCO2",
        "COCO1" => "COCO1",
        "TANDYCOCO1" => "COCO1",
        "TRS80COCO1" => "COCO1",
        "COLORCOMPUTER1" => "COCO1",
        "TANDYCOLORCOMPUTER1" => "COCO1",
        "COCO2" => "COCO2",
        "TANDYCOCO2" => "COCO2",
        "TRS80COCO2" => "COCO2",
        "COLORCOMPUTER2" => "COCO2",
        "TANDYCOLORCOMPUTER2" => "COCO2",
        "DRAGON" => "DRAGON32",
        "DRAGON32" => "DRAGON32",
        "DRAGON64" => "DRAGON64",
        "VIC20" => "VIC20",
        "PLUS4" => "PLUS4",
        "COMMODORE64" => "C64",
        "COMMODORE128" => "C128",
        "BBC" => "BBCMICRO",
        "BBCA" => "BBCMODELA",
        "BBCMODELA" => "BBCMODELA",
        "BBCMICROA" => "BBCMODELA",
        "BBCMICRO" => "BBCMICRO",
        "BBCMASTER" => "BBCMASTER",
        "MASTER" => "BBCMASTER",
        "MASTER128" => "BBCMASTER",
        "ACORNELECTRON" => "ELECTRON",
        "ELECTRON" => "ELECTRON",
        "MSX" => "MSX1",
        "MSX1" => "MSX1",
        "MSX2" => "MSX2",
        "ORIC" => "ORIC1",
        "ORIC1" => "ORIC1",
        "ATMOS" => "ATMOS",
        "APPLE1" => "APPLE1",
        "APPLEI" => "APPLE1",
        "APPLE1HUSTON" => "APPLE1",
        "APPLE2" => "APPLE2",
        "APPLEII" => "APPLE2",
        "APPLE2INTEGER" => "APPLE2",
        "APPLE2PLUS" => "APPLE2PLUS",
        "APPLEIIPLUS" => "APPLE2PLUS",
        "APPLE2E" => "APPLE2E",
        "APPLEIIE" => "APPLE2E",
        "APPLEIIEENHANCED" => "APPLE2E",
        "APPLE2C" => "APPLE2C",
        "APPLEIIC" => "APPLE2C",
        "APPLE2GS" => "APPLE2GS",
        "APPLEIIGS" => "APPLE2GS",
        "ATOM" => "ACORNATOM",
        "ACORNATOM" => "ACORNATOM",
        "ATARIBASICA" => "ATARIBASICA",
        "ATARIBASICREVA" => "ATARIBASICA",
        "ATARIBASICB" => "ATARIBASICB",
        "ATARIBASICREVB" => "ATARIBASICB",
        "ATARIBASICC" => "ATARIBASICC",
        "ATARIBASICREVC" => "ATARIBASICC",
        "ATARI400" => "ATARI400",
        "ATARI800" => "ATARI800",
        "ATARI400800" => "ATARI400",
        "ATARI600XL" => "ATARI600XL",
        "ATARI800XL" => "ATARI800XL",
        "ATARI800XLB" => "ATARI800XLB",
        "ATARI800XLREVB" => "ATARI800XLB",
        "ATARI800XLC" => "ATARI800XLC",
        "ATARI800XLREVC" => "ATARI800XLC",
        "ATARI65XE" => "ATARI65XE",
        "ATARI130XE" => "ATARI130XE",
        "ATARI800XE" => "ATARI800XE",
        "ATARIXEGS" => "ATARIXEGS",
        "464" => "CPC464",
        "CPC464" => "CPC464",
        "664" => "CPC664",
        "CPC664" => "CPC664",
        "6128" => "CPC6128",
        "CPC6128" => "CPC6128"
    );
    return isset($aliases[$compact]) ? $aliases[$compact] : strtoupper(trim($machineType));
}

function commodoreMachineProfile($machineType)
{
    $profiles = array(
        "C64" => array("name" => "C64", "basic" => "2.0", "loadAddress" => C64_LOAD_ADDRESS),
        "VIC20" => array("name" => "VIC-20", "basic" => "2.0", "loadAddress" => 0x1001),
        "PET" => array("name" => "PET BASIC 2.0", "basic" => "2.0", "loadAddress" => 0x0401),
        "CBM" => array("name" => "PET/CBM BASIC 4.0", "basic" => "4.0", "loadAddress" => 0x0401),
        "PLUS4" => array("name" => "Plus/4", "basic" => "3.5", "loadAddress" => 0x1001),
        "C128" => array("name" => "Commodore 128", "basic" => "7.0", "loadAddress" => 0x1C01)
    );
    $machineType = strtoupper($machineType);
    if(!isset($profiles[$machineType]))
        Error("No Commodore BASIC profile is defined for ".$machineType.".");
    return $profiles[$machineType];
}

//The common V2 tokens plus each machine's extensions. Extended C128 tokens are
//stored as their actual two-byte prefix sequences.
function commodoreKeywordTokens($machineType)
{
    static $cache = array();
    $machineType = strtoupper($machineType);
    if(isset($cache[$machineType])) return $cache[$machineType];
    $entries = array();
    foreach(commodoreBasic2Keywords() as $index => $keyword)
        $entries[] = array("token" => 0x80 + $index, "keyword" => $keyword, "bytes" => array(0x80 + $index));

    $extensions = array();
    if($machineType == "CBM")
    {
        $extensions = array(
            0xCC => "CONCAT", 0xCD => "DOPEN", 0xCE => "DCLOSE", 0xCF => "RECORD",
            0xD0 => "HEADER", 0xD1 => "COLLECT", 0xD2 => "BACKUP", 0xD3 => "COPY",
            0xD4 => "APPEND", 0xD5 => "DSAVE", 0xD6 => "DLOAD", 0xD7 => "CATALOG",
            0xD8 => "RENAME", 0xD9 => "SCRATCH", 0xDA => "DIRECTORY"
        );
    }
    elseif($machineType == "PLUS4" || $machineType == "C128")
    {
        $extensions = array(
            0xCC => "RGR", 0xCD => "RCLR",
            0xCF => "JOY", 0xD0 => "RDOT", 0xD1 => "DEC", 0xD2 => "HEX$",
            0xD3 => "ERR$", 0xD4 => "INSTR",
            0xD5 => "ELSE", 0xD6 => "RESUME", 0xD7 => "TRAP", 0xD8 => "TRON",
            0xD9 => "TROFF", 0xDA => "SOUND", 0xDB => "VOL", 0xDC => "AUTO",
            0xDD => "PUDEF", 0xDE => "GRAPHIC", 0xDF => "PAINT", 0xE0 => "CHAR",
            0xE1 => "BOX", 0xE2 => "CIRCLE", 0xE3 => "GSHAPE", 0xE4 => "SSHAPE",
            0xE5 => "DRAW", 0xE6 => "LOCATE", 0xE7 => "COLOR", 0xE8 => "SCNCLR",
            0xE9 => "SCALE", 0xEA => "HELP", 0xEB => "DO", 0xEC => "LOOP",
            0xED => "EXIT", 0xEE => "DIRECTORY", 0xEF => "DSAVE", 0xF0 => "DLOAD",
            0xF1 => "HEADER", 0xF2 => "SCRATCH", 0xF3 => "COLLECT", 0xF4 => "COPY",
            0xF5 => "RENAME", 0xF6 => "BACKUP", 0xF7 => "DELETE", 0xF8 => "RENUMBER",
            0xF9 => "KEY", 0xFA => "MONITOR", 0xFB => "USING", 0xFC => "UNTIL",
            0xFD => "WHILE"
        );
        if($machineType == "PLUS4") $extensions[0xCE] = "RLUM";
    }
    foreach($extensions as $token => $keyword)
        $entries[] = array("token" => (int)$token, "keyword" => $keyword, "bytes" => array((int)$token));

    if($machineType == "C128")
    {
        $prefixed = array(
            0xCE02 => "POT", 0xCE03 => "BUMP", 0xCE04 => "PEN", 0xCE05 => "RSPPOS",
            0xCE06 => "RSPRITE", 0xCE07 => "RSPCOLOR", 0xCE08 => "XOR",
            0xCE09 => "RWINDOW", 0xCE0A => "POINTER",
            0xFE02 => "BANK", 0xFE03 => "FILTER", 0xFE04 => "PLAY", 0xFE05 => "TEMPO",
            0xFE06 => "MOVSPR", 0xFE07 => "SPRITE", 0xFE08 => "SPRCOLOR",
            0xFE09 => "RREG", 0xFE0A => "ENVELOPE", 0xFE0B => "SLEEP",
            0xFE0C => "CATALOG", 0xFE0D => "DOPEN", 0xFE0E => "APPEND",
            0xFE0F => "DCLOSE", 0xFE10 => "BSAVE", 0xFE11 => "BLOAD",
            0xFE12 => "RECORD", 0xFE13 => "CONCAT", 0xFE14 => "DVERIFY",
            0xFE15 => "DCLEAR", 0xFE16 => "SPRSAV", 0xFE17 => "COLLISION",
            0xFE18 => "BEGIN", 0xFE19 => "BEND", 0xFE1A => "WINDOW",
            0xFE1B => "BOOT", 0xFE1C => "WIDTH", 0xFE1D => "SPRDEF",
            0xFE1E => "QUIT", 0xFE1F => "STASH", 0xFE21 => "FETCH",
            0xFE23 => "SWAP", 0xFE24 => "OFF", 0xFE25 => "FAST", 0xFE26 => "SLOW"
        );
        foreach($prefixed as $token => $keyword)
            $entries[] = array("token" => (int)$token, "keyword" => $keyword,
                "bytes" => array(($token >> 8) & 0xFF, $token & 0xFF));
    }

    usort($entries, function($a, $b) { return $a["token"] <=> $b["token"]; });
    $cache[$machineType] = $entries;
    return $cache[$machineType];
}

//Names for the control and graphics codes that can go in {braces}, the same names VICE's petcat uses
function commodoreControlCodes()
{
    return array(
        'ctrl-a'=>0x01, 'ctrl-b'=>0x02, 'stop'=>0x03, 'ctrl-d'=>0x04, 'wht'=>0x05, 'ctrl-f'=>0x06,
        'ctrl-g'=>0x07, 'dish'=>0x08, 'ensh'=>0x09, 'ctrl-k'=>0x0B, 'ctrl-l'=>0x0C, 'swlc'=>0x0E,
        'ctrl-o'=>0x0F, 'ctrl-p'=>0x10, 'down'=>0x11, 'rvon'=>0x12, 'home'=>0x13, 'del'=>0x14,
        'ctrl-u'=>0x15, 'ctrl-v'=>0x16, 'ctrl-w'=>0x17, 'ctrl-x'=>0x18, 'ctrl-y'=>0x19, 'ctrl-z'=>0x1A,
        'esc'=>0x1B, 'red'=>0x1C, 'rght'=>0x1D, 'grn'=>0x1E, 'blu'=>0x1F, 'orng'=>0x81,
        'f1'=>0x85, 'f3'=>0x86, 'f5'=>0x87, 'f7'=>0x88, 'f2'=>0x89, 'f4'=>0x8A,
        'f6'=>0x8B, 'f8'=>0x8C, 'sret'=>0x8D, 'swuc'=>0x8E, 'blk'=>0x90, 'up'=>0x91,
        'rvof'=>0x92, 'clr'=>0x93, 'inst'=>0x94, 'brn'=>0x95, 'lred'=>0x96, 'gry1'=>0x97,
        'gry2'=>0x98, 'lgrn'=>0x99, 'lblu'=>0x9A, 'gry3'=>0x9B, 'pur'=>0x9C, 'left'=>0x9D,
        'yel'=>0x9E, 'cyn'=>0x9F, 'cbm-k'=>0xA1, 'cbm-i'=>0xA2, 'cbm-t'=>0xA3, 'cbm-@'=>0xA4,
        'cbm-g'=>0xA5, 'cbm-+'=>0xA6, 'cbm-m'=>0xA7, 'cbm-pound'=>0xA8, 'shift-pound'=>0xA9, 'cbm-n'=>0xAA,
        'cbm-q'=>0xAB, 'cbm-d'=>0xAC, 'cbm-z'=>0xAD, 'cbm-s'=>0xAE, 'cbm-p'=>0xAF, 'cbm-a'=>0xB0,
        'cbm-e'=>0xB1, 'cbm-r'=>0xB2, 'cbm-w'=>0xB3, 'cbm-h'=>0xB4, 'cbm-j'=>0xB5, 'cbm-l'=>0xB6,
        'cbm-y'=>0xB7, 'cbm-u'=>0xB8, 'cbm-o'=>0xB9, 'shift-@'=>0xBA, 'cbm-f'=>0xBB, 'cbm-c'=>0xBC,
        'cbm-x'=>0xBD, 'cbm-v'=>0xBE, 'cbm-b'=>0xBF, 'shift-*'=>0xC0, 'shift-+'=>0xDB, 'cbm--'=>0xDC,
        'shift--'=>0xDD, 'cbm-*'=>0xDF
    );
}

function initCommodoreArrays(&$keywordArray, &$characterArray, &$controlCodeArray, &$controlCodeValues, $machineType)
{
    $keywordArray = array();
    foreach(commodoreKeywordTokens($machineType) as $entry) $keywordArray[$entry["keyword"]] = $entry["bytes"];
    $characterArray = array();
    $controlCodeArray = array();
    $controlCodeValues = array();
}

//The bytes for a {control code}: a name like {clr}, a number like {147} or {$93}, with an optional repeat count
//such as {3 down} or {down*3}
function commodoreControlBytes($content, $where)
{
    static $codes = null;
    if($codes === null) $codes = commodoreControlCodes();
    $content = trim($content);
    $count = 1;
    if(preg_match('/^(\d+)\s+(.+)$/', $content, $m)) { $count = (int)$m[1]; $content = trim($m[2]); }
    elseif(preg_match('/^(.+?)\s*\*\s*(\d+)$/', $content, $m)) { $content = trim($m[1]); $count = (int)$m[2]; }
    if($count < 1 || $count > 255)
        Error("The repeat count in {".$content."} must be from 1 to 255".$where);
    $key = strtolower($content);
    if(preg_match('/^\d+$/', $key)) $code = (int)$key;
    elseif(preg_match('/^\$([0-9a-f]{1,2})$/', $key, $h)) $code = hexdec($h[1]);
    elseif($key == 'pi') $code = 0xFF;
    elseif(preg_match('/^shift-([a-z])$/', $key, $sh)) $code = ord($sh[1]) + 0x60; //Shifted letters are $C1 to $DA
    elseif(isset($codes[$key])) $code = $codes[$key];
    else Error("Unknown control code {".$content."}".$where);
    if($code < 1 || $code > 255)
        Error("Control code {".$content."} must be from 1 to 255".$where);
    return array_fill(0, $count, $code);
}

//One character of text (inside quotes, after REM or in DATA) as a PETSCII code. Returns array(code, next position).
//Uppercase letters are unshifted letters in the standard Commodore start-up character set.
//With $swapCase (petcat's way) lowercase letters are the unshifted ones, which suits the lowercase character set.
function commodoreChar($text, $i, $swapCase, $where)
{
    $c = $text[$i];
    $o = ord($c);
    if($o >= 0x80)
    {
        if(substr($text, $i, 2) === "\xC2\xA3") return array(0x5C, $i + 2); //pound sign
        if(substr($text, $i, 2) === "\xCF\x80") return array(0xFF, $i + 2); //pi
        Error("A character with byte value ".sprintf("0x%02X", $o)." can't be stored".$where." - use a {...} code for it.");
    }
    if($c >= 'A' && $c <= 'Z') return array($swapCase ? $o + 0x80 : $o, $i + 1);
    if($c >= 'a' && $c <= 'z')
    {
        $GLOBALS['commodoreSawLowercase'] = true;
        return array($swapCase ? $o - 0x20 : $o + 0x60, $i + 1);
    }
    if($o >= 0x20 && $o <= 0x5F) return array($o, $i + 1); //Includes [ \ ] ^ and _ which are the pound, arrow and bracket codes
    if($c == '~') return array(0xFF, $i + 1);
    Error("The character '".($o < 0x20 ? sprintf("0x%02X", $o) : $c)."' can't be stored".$where." - use a {...} code for it.");
}

//One item of text: a character or a whole {control code}. Returns array(list of bytes, next position).
function commodoreTextItem($text, $i, $swapCase, $where)
{
    if($text[$i] == '{')
    {
        $end = strpos($text, '}', $i);
        if($end === false) Error("Missing } after a { code".$where);
        return array(commodoreControlBytes(substr($text, $i + 1, $end - $i - 1), $where), $end + 1);
    }
    $item = commodoreChar($text, $i, $swapCase, $where);
    return array(array($item[0]), $item[1]);
}

//Turn one numbered line into tokenised bytes, following the selected machine's keyword table.
function commodoreCrunch($text, $swapCase, $where, $machineType = "C64")
{
    $keywords = commodoreKeywordTokens($machineType);
    $out = array();
    $length = strlen($text);
    $i = 0;
    $inQuote = false;
    $inData = false;
    while($i < $length)
    {
        $c = $text[$i];
        if($inQuote)
        {
            if($c == '"') { $inQuote = false; $out[] = 0x22; $i++; continue; }
            $item = commodoreTextItem($text, $i, $swapCase, $where);
            $out = array_merge($out, $item[0]);
            $i = $item[1];
            continue;
        }
        if($c == '"') { $inQuote = true; $out[] = 0x22; $i++; continue; }
        if($inData)
        {
            //DATA items are plain text up to the next colon
            if($c == ':') { $inData = false; $out[] = 0x3A; $i++; continue; }
            $item = commodoreTextItem($text, $i, $swapCase, $where);
            $out = array_merge($out, $item[0]);
            $i = $item[1];
            continue;
        }
        if($c == ' ' || $c == "\t") { $out[] = 0x20; $i++; continue; }
        if($c == '?') { $out[] = 0x99; $i++; continue; } //? is short for PRINT
        $matched = false;
        foreach($keywords as $entry)
        {
            $keyword = $entry["keyword"];
            $size = strlen($keyword);
            if(strncasecmp(substr($text, $i, $size), $keyword, $size) === 0 && $i + $size <= $length)
            {
                $out = array_merge($out, $entry["bytes"]);
                $i += $size;
                $matched = true;
                if($keyword == "REM")
                {
                    //Everything after REM is a comment, quotes mean nothing
                    while($i < $length)
                    {
                        $item = commodoreTextItem($text, $i, $swapCase, $where);
                        $out = array_merge($out, $item[0]);
                        $i = $item[1];
                    }
                }
                elseif($keyword == "DATA") $inData = true;
                break;
            }
        }
        if($matched) continue;
        if($c == '{')
            Error("Control codes like {clr} can only be used inside quotes, REM or DATA".$where);
        if(ctype_alpha($c)) { $out[] = ord(strtoupper($c)); $i++; continue; } //Letters in code are always the unshifted ones
        $item = commodoreChar($text, $i, $swapCase, $where);
        $out[] = $item[0];
        $i = $item[1];
    }
    return $out;
}

//The first keyword hidden in a variable name, if any. The tokeniser would split the name there.
function commodoreKeywordInName($name, $machineType)
{
    $keywords = commodoreKeywordTokens($machineType);
    for($i = 0; $i < strlen($name); $i++)
    {
        foreach($keywords as $entry)
        {
            $keyword = $entry["keyword"];
            $size = strlen($keyword);
            if(strncasecmp(substr($name, $i), $keyword, $size) === 0 && strlen($name) - $i >= $size) return $keyword;
        }
    }
    return null;
}

//Check the aliases against the selected Commodore dialect and its two-character names.
function commodoreCheckAliases($aliases, $machineType)
{
    $significant = array();
    foreach($aliases as $long => $short)
    {
        $hidden = commodoreKeywordInName(rtrim($short, '$'), $machineType);
        if($hidden !== null)
            Error("The alias ".$long."=".$short." won't work, the ".$machineType." would read the keyword ".$hidden." inside ".$short.".");
        $suffix = (substr($short, -1) === '$') ? '$' : '';
        $significant[substr(rtrim($short, '$'), 0, 2).$suffix][$short] = true;
    }
    foreach($significant as $key => $names)
    {
        if(count($names) > 1)
            Warning("On the ".$machineType." only the first two characters of a variable name count, so ".implode(" and ", array_keys($names))." are the same variable.");
    }
}

//------------------------------------ D64 disk images ------------------------------------
//A standard 35 track D64: 683 sectors of 256 bytes, the BAM and directory on track 18. The program goes in as
//one PRG file, laid out the way the 1541 does it (starting at track 17, sector interleave 10).
define("D64_FILE_INTERLEAVE", 10);

function d64SectorsInTrack($track)
{
    if($track <= 17) return 21;
    if($track <= 24) return 19;
    if($track <= 30) return 18;
    return 17;
}

function d64Offset($track, $sector)
{
    $sectors = 0;
    for($t = 1; $t < $track; $t++) $sectors += d64SectorsInTrack($t);
    return ($sectors + $sector) * 256;
}

//A file or disk name as PETSCII, padded with shifted spaces (0xA0) to 16 characters
function d64Name($text, $given, $what)
{
    $bytes = array();
    foreach(str_split(strtoupper($text)) as $c)
    {
        $o = ord($c);
        if($o < 0x20 || $o > 0x5F || strpos('"*?,:', $c) !== false)
        {
            if($given) Error($what." contains '".$c."' which can't be used in a disk name.");
            continue; //A name worked out from the file name just drops what can't be used
        }
        $bytes[] = $o;
    }
    if(count($bytes) > 16)
    {
        if($given) Error($what." is longer than 16 characters.");
        $bytes = array_slice($bytes, 0, 16);
    }
    return $bytes;
}

//Take the next free sector the way the 1541 does: step on by the interleave, and if that runs off the end of
//the track go back to the start less one, then move forward to the first free sector.
function d64NextSector(&$free, $tracks, &$trackIndex, $track, $sector)
{
    while(true)
    {
        $count = d64SectorsInTrack($track);
        if(count($free[$track]) > 0)
        {
            $sector += D64_FILE_INTERLEAVE;
            if($sector >= $count)
            {
                $sector -= $count;
                if($sector != 0) $sector--;
            }
            for($i = 0; $i < $count; $i++)
            {
                $candidate = ($sector + $i) % $count;
                if(isset($free[$track][$candidate])) return array($track, $candidate);
            }
        }
        //This track is full, go to the next one
        $trackIndex++;
        if($trackIndex >= count($tracks)) Error("The disk is full.");
        $track = $tracks[$trackIndex];
    }
}

//Build the disk image for one PRG file
function c64BuildD64($data, $fileName, $diskName, $diskId)
{
    $image = str_repeat("\0", 683 * 256);
    //The order tracks are used in for a file that starts next to the directory
    $tracks = array();
    for($t = 17; $t >= 1; $t--) $tracks[] = $t;
    for($t = 19; $t <= 35; $t++) $tracks[] = $t;
    $free = array();
    for($t = 1; $t <= 35; $t++)
    {
        $free[$t] = array();
        for($s = 0; $s < d64SectorsInTrack($t); $s++) $free[$t][$s] = true;
    }
    unset($free[18][0], $free[18][1]); //The BAM and the first directory sector

    //Find the sectors the file will use
    $blocks = max(1, (int)ceil(strlen($data) / 254));
    $trackIndex = 0;
    $track = $tracks[0];
    $sector = 0;
    $chain = array();
    for($i = 0; $i < $blocks; $i++)
    {
        if($i == 0)
        {
            //The first sector is the first free one on the first track
            $sector = min(array_keys($free[$track]));
        }
        else
            list($track, $sector) = d64NextSector($free, $tracks, $trackIndex, $track, $sector);
        unset($free[$track][$sector]);
        $chain[] = array($track, $sector);
    }

    //The file's sectors
    for($i = 0; $i < $blocks; $i++)
    {
        $chunk = substr($data, $i * 254, 254);
        $offset = d64Offset($chain[$i][0], $chain[$i][1]);
        if($i < $blocks - 1)
        {
            $image[$offset] = chr($chain[$i + 1][0]);
            $image[$offset + 1] = chr($chain[$i + 1][1]);
        }
        else
        {
            $image[$offset] = chr(0);
            $image[$offset + 1] = chr(strlen($chunk) + 1); //Index of the last byte used in this sector
        }
        $image = substr_replace($image, $chunk, $offset + 2, strlen($chunk));
    }

    //The directory sector holds the one file
    $offset = d64Offset(18, 1);
    $entry = array(0x00, 0xFF, 0x82, $chain[0][0], $chain[0][1]);
    $name = array_pad($fileName, 16, 0xA0);
    $entry = array_merge($entry, $name, array_fill(0, 9, 0), array($blocks & 0xFF, $blocks >> 8));
    $image = substr_replace($image, implode('', array_map('chr', $entry)), $offset, 32);

    //The BAM
    $bam = array_fill(0, 256, 0);
    $bam[0] = 18; $bam[1] = 1; $bam[2] = 0x41; $bam[3] = 0;
    for($t = 1; $t <= 35; $t++)
    {
        $base = 4 * $t;
        $bam[$base] = count($free[$t]);
        foreach(array_keys($free[$t]) as $s)
            $bam[$base + 1 + ($s >> 3)] |= 1 << ($s & 7);
    }
    $diskNameBytes = array_pad($diskName, 16, 0xA0);
    for($i = 0; $i < 16; $i++) $bam[144 + $i] = $diskNameBytes[$i];
    $bam[160] = 0xA0; $bam[161] = 0xA0;
    $bam[162] = $diskId[0]; $bam[163] = $diskId[1];
    $bam[164] = 0xA0; $bam[165] = 0x32; $bam[166] = 0x41; //DOS type 2A
    for($i = 167; $i <= 170; $i++) $bam[$i] = 0xA0;
    $image = substr_replace($image, implode('', array_map('chr', $bam)), d64Offset(18, 0), 256);
    return $image;
}

//The file name and disk name for -d: -n and -dn if given, otherwise the name of the output file
function c64DiskNames($parseOptions)
{
    $fileGiven = ($parseOptions->spectrumFilename !== WAV_TAPE_NAME_DEFAULT);
    $fileText = $fileGiven ? $parseOptions->spectrumFilename : pathinfo($parseOptions->outputFilename, PATHINFO_FILENAME);
    $fileName = d64Name($fileText, $fileGiven, "The file name");
    if(count($fileName) == 0) $fileName = d64Name("PROGRAM", true, "");
    if($parseOptions->diskName !== null)
        $diskName = d64Name($parseOptions->diskName, true, "The disk name");
    else
        $diskName = $fileName;
    return array($fileName, $diskName);
}

//Write the program as a tokenized Commodore .PRG file
function writeCommodorePrg($basicLines, &$parseOptions)
{
    $GLOBALS['commodoreSawLowercase'] = false;
    $swapCase = $parseOptions->commodoreSwapCase;
    $machineType = $parseOptions->machineType;
    $profile = commodoreMachineProfile($machineType);
    $address = $profile["loadAddress"];
    if($parseOptions->verboseMode)
        echo "Using ".$profile["name"]." BASIC ".$profile["basic"]." at load address $".strtoupper(dechex($address)).PHP_EOL;
    $position = $address;
    $body = '';
    $lastNumber = -1;
    foreach($basicLines as $index => $line)
    {
        $line = rtrim($line, " \t\r\n");
        if($line === '') continue;
        if(!preg_match('/^\s*(\d+)\s*(.*)$/s', $line, $m))
            Error("Line ".($index + 1)." doesn't start with a line number: ".$line);
        $number = (int)$m[1];
        $where = " (line ".$number.")";
        if($number > 63999)
            Error("Line number ".$number." is too big, the ".$profile["name"]." allows up to 63999.");
        if($number <= $lastNumber)
            Error("Line ".$number." doesn't come after line ".$lastNumber.", ".$profile["name"]." line numbers must increase.");
        //A line with just a number deletes that line on a real Commodore, so there is nothing to store
        if(trim($m[2]) === '') continue;
        $lastNumber = $number;
        $bytes = commodoreCrunch($m[2], $swapCase, $where, $machineType);
        $next = $position + 4 + count($bytes) + 1;
        if($next > 0xFFFF) Error("The program is too big for the ".$profile["name"].".");
        $body .= pack('vv', $next, $number).implode('', array_map('chr', $bytes))."\0";
        $position = $next;
    }
    $body .= "\0\0";
    $position += 2;
    if($machineType == "C64" && $position > C64_BASIC_LIMIT)
        Warning("The program is ".($position - $address)." bytes, more than the ".(C64_BASIC_LIMIT - $address)." bytes of BASIC memory on a C64.");
    if($GLOBALS['commodoreSawLowercase'] && !$swapCase)
        Warning("Lowercase letters in text become shifted characters, which show as graphics in the ".$profile["name"]."'s start-up character set. Use capitals, or add {swlc} and the -cs option for lowercase text.");
    $out = ($parseOptions->outputFormat == "RAW") ? $body : pack('v', $address).$body;
    if($parseOptions->outputD64)
    {
        //Put the program on a disk image instead of writing it as a file
        list($fileName, $diskName) = c64DiskNames($parseOptions);
        $image = c64BuildD64($out, $fileName, $diskName, array(0x30, 0x30)); //Disk ID 00
        $parseOptions->outputFilename = changeExtension($parseOptions->outputFilename, "d64");
        $out = $image;
    }
    if(file_put_contents($parseOptions->outputFilename, $out) === false)
        Error("Unable to write ".$parseOptions->outputFilename);
    if($parseOptions->verboseMode) echo "Program is ".strlen($out)." bytes".PHP_EOL;
    echo "Done.".PHP_EOL;
}

//=================================== WAV output ===================================
//Turns the finished tape file into a WAV recording that can be played into the machine's EAR socket.
//Spectrum, Timex: standard speed tape (pilot tone, sync, then two equal pulses per bit).
//ZX81, Lambda and NF300: ZX81 tape (every bit is a burst of 150us pulses, 4 for a 0 and 9 for a 1, then a 1.3ms gap).
//ZX80: the same pulses, but with no file name.
define("WAV_LEAD_SILENCE", 1.0);       //Seconds of silence before the first Spectrum block
define("WAV_BLOCK_PAUSE", 1.0);        //Seconds of silence after each Spectrum block
define("WAV_ZX81_LEAD_SILENCE", 2.0);  //The ZX81 ROM leaves about 5 seconds, a loader doesn't need that much
define("WAV_END_SILENCE", 1.0);        //Seconds of silence at the end of the recording
define("WAV_TAPE_NAME_DEFAULT", "out.tap");

function wavHeader($rate, $dataBytes, $padData = false)
{
    //8 bit unsigned mono PCM
    return 'RIFF'.pack('V', 36 + $dataBytes + ($padData ? $dataBytes % 2 : 0)).'WAVE'.'fmt '.pack('VvvVVvv', 16, 1, 1, $rate, $rate, 1, 8).'data'.pack('V', $dataBytes);
}

function wavOpen($filename, $rate, $invert)
{
    $handle = @fopen($filename, 'wb');
    if($handle === false) Error("Unable to open WAV file ".$filename);
    fwrite($handle, wavHeader($rate, 0)); //The sizes are filled in when the file is closed
    return array('fh'=>$handle, 'rate'=>$rate, 'samples'=>0, 'time'=>0.0, 'buffer'=>'',
                 'high'=>$invert ? 0x00 : 0xFF, 'low'=>$invert ? 0xFF : 0x00, 'mid'=>0x80);
}

//Hold a level for a number of seconds. Positions are worked out from the total time so rounding never builds up.
function wavLevel(&$w, $seconds, $value)
{
    $w['time'] += $seconds;
    $end = (int)round($w['time'] * $w['rate']);
    wavHoldSamples($w, $end, $value);
}

function wavHoldSamples(&$w, $end, $value)
{
    $count = $end - $w['samples'];
    if($count > 0)
    {
        $w['buffer'] .= str_repeat(chr($value), $count);
        $w['samples'] = $end;
        if(strlen($w['buffer']) > 65536) { fwrite($w['fh'], $w['buffer']); $w['buffer'] = ''; }
    }
}

function wavClose(&$w, $padData = false)
{
    fwrite($w['fh'], $w['buffer']);
    if($padData && $w['samples'] % 2) fwrite($w['fh'], "\0");
    fseek($w['fh'], 0);
    fwrite($w['fh'], wavHeader($w['rate'], $w['samples'], $padData));
    fclose($w['fh']);
}

//One block of a Spectrum TAP file (flag, data and checksum)
function wavSpectrumBlock(&$w, $block)
{
    $level = true;
    $pulse = function($tStates) use (&$w, &$level) {
        wavLevel($w, $tStates / 3500000, $level ? $w['high'] : $w['low']);
        $level = !$level;
    };
    //Header blocks (flag 0) get a longer pilot tone than data blocks
    $pilotPulses = (ord($block[0]) < 0x80) ? 8063 : 3223;
    for($i = 0; $i < $pilotPulses; $i++) $pulse(2168);
    $pulse(667);
    $pulse(735);
    for($i = 0; $i < strlen($block); $i++)
    {
        $byte = ord($block[$i]);
        for($bit = 7; $bit >= 0; $bit--)
        {
            $length = (($byte >> $bit) & 1) ? 1710 : 855;
            $pulse($length);
            $pulse($length);
        }
    }
    //One last pulse the other way round so the loader sees the end of the final bit, then silence
    wavLevel($w, 0.001, $level ? $w['high'] : $w['low']);
    wavLevel($w, WAV_BLOCK_PAUSE - 0.001, $w['mid']);
}

//One byte of ZX81 tape, most significant bit first
function wavZX81Byte(&$w, $byte)
{
    for($bit = 7; $bit >= 0; $bit--)
    {
        $pulses = (($byte >> $bit) & 1) ? 9 : 4;
        for($i = 0; $i < $pulses; $i++)
        {
            wavLevel($w, 0.00015, $w['high']);
            wavLevel($w, 0.00015, $w['low']);
        }
        wavLevel($w, 0.0013, $w['mid']);
    }
}

//The name recorded before a ZX81 program, taken from -n or else the output file name
function wavZX81Name($parseOptions, $sinclairBasic)
{
    $given = ($parseOptions->spectrumFilename !== WAV_TAPE_NAME_DEFAULT);
    $text = $given ? $parseOptions->spectrumFilename : pathinfo($parseOptions->outputFilename, PATHINFO_FILENAME);
    $codes = array();
    foreach(str_split(strtoupper($text)) as $c)
    {
        //Only real characters (codes below 64) can be part of a name, not keywords
        if(array_key_exists($c, $sinclairBasic) && $sinclairBasic[$c] < 64) $codes[] = $sinclairBasic[$c];
        elseif($given) Error("The tape name contains '".$c."' which the ZX81 can't store.");
    }
    if(count($codes) == 0) $codes[] = $sinclairBasic["A"];
    $codes = array_slice($codes, 0, 127);
    $codes[count($codes) - 1] |= 0x80; //The last character of the name has bit 7 set
    return $codes;
}

//Replace the tape file that has just been written with a WAV recording of it
function writeWavFile(&$parseOptions, $sinclairBasic)
{
    $source = $parseOptions->outputFilename;
    $data = file_get_contents($source);
    if($data === false) Error("Unable to read ".$source." to make the WAV file.");
    $wavName = changeExtension($source, "wav");
    unlink($source);
    $w = wavOpen($wavName, $parseOptions->wavRate, $parseOptions->wavInvert);
    if($parseOptions->outputFormat == "TAP")
    {
        wavLevel($w, WAV_LEAD_SILENCE, $w['mid']);
        $pos = 0;
        $length = strlen($data);
        while($pos < $length)
        {
            if($pos + 2 > $length) Error("The TAP file is damaged.");
            $blockLength = ord($data[$pos]) | (ord($data[$pos + 1]) << 8);
            $block = substr($data, $pos + 2, $blockLength);
            if(strlen($block) != $blockLength || $blockLength < 2) Error("The TAP file is damaged.");
            wavSpectrumBlock($w, $block);
            $pos += 2 + $blockLength;
        }
    }
    else
    {
        //ZX81 style: silence, the name, then the file exactly as a .P file holds it.
        //The ZX80 uses the same pulses but its files have no name, just the data from address 16384 on.
        wavLevel($w, WAV_ZX81_LEAD_SILENCE, $w['mid']);
        if($parseOptions->outputFormat != "O80")
        {
            foreach(wavZX81Name($parseOptions, $sinclairBasic) as $byte) wavZX81Byte($w, $byte);
        }
        for($i = 0; $i < strlen($data); $i++) wavZX81Byte($w, ord($data[$i]));
    }
    wavLevel($w, WAV_END_SILENCE, $w['mid']);
    $seconds = $w['samples'] / $w['rate'];
    wavClose($w);
    $parseOptions->outputFilename = $wavName;
    if($parseOptions->verboseMode) echo "WAV file is ".round($seconds, 1)." seconds long at ".$parseOptions->wavRate." Hz".PHP_EOL;
}

//=================================== Prefilled variables (VARS) ===================================
//Used by the #!basic-vars: #!basic-dim: and #!var-alias: preprocessor commands.

//Split a list of entries on the ¦ separator (UTF-8 or single byte Latin-1 versions)
function varsSplit($text)
{
    if(strpos($text, "\xC2\xA6") !== false) return explode("\xC2\xA6", $text);
    return explode("\xA6", $text);
}

//Split the contents of a #!basic-array: entry on commas. Commas inside "quotes" are kept and the quotes removed,
//items that aren't quoted have spaces trimmed from both ends.
function varsSplitItems($text)
{
    $items = array();
    $current = '';
    $quoted = false;
    $inQuotes = false;
    for($i = 0; $i < strlen($text); $i++)
    {
        $c = $text[$i];
        if($c == '"' && (!$inQuotes && trim($current) === '' || $inQuotes))
        {
            if(!$inQuotes) { $inQuotes = true; $quoted = true; $current = ''; }
            else $inQuotes = false;
            continue;
        }
        if($c == ',' && !$inQuotes)
        {
            $items[] = $quoted ? $current : trim($current);
            $current = '';
            $quoted = false;
            continue;
        }
        //Only spaces may follow a closing quote
        if($quoted && !$inQuotes)
        {
            if($c == ' ') continue;
            Error("Unexpected text after a closing quote in array values: ".$text);
        }
        $current .= $c;
    }
    if($inQuotes) Error("Missing closing quote in array values: ".$text);
    $items[] = $quoted ? $current : trim($current);
    return $items;
}

//Convert text into the machine's character codes
function varsTextBytes($text, $sinclairBasic, $what)
{
    $bytes = array();
    for($i = 0; $i < strlen($text); $i++)
    {
        $c = $text[$i];
        if(array_key_exists($c, $sinclairBasic)) $bytes[] = $sinclairBasic[$c];
        elseif(array_key_exists(strtoupper($c), $sinclairBasic)) $bytes[] = $sinclairBasic[strtoupper($c)];
        else Error($what." contains ".(ord($c) > 126 ? sprintf("the non-ASCII byte 0x%02X", ord($c)) : "the character '".$c."'")." which can't be stored for this machine.");
    }
    return $bytes;
}

//The low five bits of a variable's name byte (A=1 ... Z=26)
function varsLetterCode($letter, $parseOptions, $sinclairBasic)
{
    $letter = strtoupper($letter);
    if($parseOptions->subMachine == "SPECTRUM") return ord($letter) & 0x1F;
    return $sinclairBasic[$letter] - 37; //ZX81 character set, A is 38
}

//Name bytes of a numeric variable with a name longer than one character
function varsLongNameBytes($name, $parseOptions, $sinclairBasic)
{
    $bytes = array();
    $count = strlen($name);
    for($i = 0; $i < $count; $i++)
    {
        if($i == 0)
            $b = 0xA0 | varsLetterCode($name[$i], $parseOptions, $sinclairBasic);
        elseif($parseOptions->subMachine == "SPECTRUM")
            $b = ord(strtolower($name[$i]));
        else
            $b = $sinclairBasic[strtoupper($name[$i])];
        if($i == $count - 1) $b |= 0x80; //The last character has bit 7 set
        $bytes[] = $b;
    }
    return $bytes;
}

//The five bytes stored for a number in a variable
function varsNumberBytes($value, $subMachine)
{
    $bytes = array_slice(frexp($value, $subMachine), 1); //Drop the CHR$ 14 marker used inside program lines
    $isInteger = ($value == (int)$value && $value >= -65535 && $value <= 65535 && $subMachine != "ZX81");
    //frexp() works on the absolute value, so set the sign bit of floating point numbers here
    if($value < 0 && !$isInteger) $bytes[1] |= 0x80;
    return $bytes;
}

//The ZX80 stores integers as two bytes, low byte first
function varsZX80Int($value, $what)
{
    $number = (float)$value;
    if($number != floor($number))
        Error($what." must be a whole number, the ZX80 only has integers.");
    if($number < -32768 || $number > 32767)
        Error($what." must be from -32768 to 32767.");
    $unsigned = ((int)$number) & 0xFFFF;
    return array($unsigned & 0xFF, $unsigned >> 8);
}

//The reduced letter held in the low five bits of a ZX80 variable's name byte
function varsZX80LetterCode($letter, $sinclairBasic)
{
    $code = $sinclairBasic[strtoupper($letter)];
    return ZX80_LETTER_MASK ? ($code & 0x1F) : ($code - 37);
}

//Name bytes of a ZX80 integer variable with a long name
function varsZX80LongNameBytes($name, $sinclairBasic)
{
    $bytes = array();
    $count = strlen($name);
    for($i = 0; $i < $count; $i++)
    {
        if($i == 0)
            $b = 0x40 | varsZX80LetterCode($name[$i], $sinclairBasic);
        else
            $b = $sinclairBasic[strtoupper($name[$i])];
        if($i == $count - 1) $b |= 0x80; //The last character is inverted
        $bytes[] = $b;
    }
    return $bytes;
}

//A ZX80 array of integers. DIM A(N) has N+1 elements, numbered from 0, and N can be at most 255.
function varsZX80Array($spec, $key, $name, $isString, $value, $dimText, $where, $sinclairBasic)
{
    if($isString)
        Error("The ZX80 has no string arrays, use #!basic-vars:A\$=text to make a string variable".$where);
    if(strlen($name) > 1)
        Error("Array name ".$key." must be a single letter".$where);
    $values = array();
    if($spec['kind'] == 'array')
    {
        foreach(varsSplitItems($value) as $item)
        {
            if(!is_numeric($item) || !is_finite((float)$item))
                Error("Array ".$key." needs numeric values, found '".$item."'".$where);
            $values[] = varsZX80Int($item, "Array ".$key." value".$where);
        }
        $sizeText = $dimText;
    }
    else
        $sizeText = $value;
    if($sizeText === null)
    {
        //Only #!basic-array: can leave the size out, it holds as many values as were given
        $highest = count($values) - 1;
    }
    else
    {
        if(!ctype_digit(trim($sizeText)))
            Error("The ZX80 only has one dimensional arrays, the size of ".$key." must be one whole number".$where);
        $highest = (int)trim($sizeText);
    }
    if($highest < 0 || $highest > 255)
        Error("ZX80 arrays are DIM ".$key."(0 to 255) in size".$where);
    if(count($values) > $highest + 1)
        Error("Array ".$key." has ".count($values)." values but only room for ".($highest + 1).$where);
    $entry = array(0xA0 | varsZX80LetterCode($name, $sinclairBasic), $highest);
    for($i = 0; $i <= $highest; $i++)
    {
        $element = isset($values[$i]) ? $values[$i] : array(0, 0);
        $entry[] = $element[0];
        $entry[] = $element[1];
    }
    return $entry;
}

//Build the bytes of the whole variables area from the #!basic-vars: and #!basic-dim: entries
function buildVarsArea($specs, $aliases, $parseOptions, $sinclairBasic)
{
    $sub = $parseOptions->subMachine;
    $vars = array();
    $seen = array();
    foreach($specs as $spec)
    {
        $where = " (line ".$spec['line'].")";
        $dimText = null;
        if($spec['kind'] == 'array')
        {
            //Arrays can have their sizes after the name: A(2,3)=1,2,3,4,5,6
            if(!preg_match('/^([A-Za-z][A-Za-z0-9]*)(\$?)\s*(?:\(([^)]*)\))?\s*=(.*)$/s', $spec['text'], $m))
                Error("Bad array definition '".$spec['text']."'".$where." - use NAME=v1,v2,v3 or NAME(sizes)=v1,v2,v3.");
            if(trim($m[3]) !== '') $dimText = $m[3];
            $value = $m[4];
        }
        else
        {
            if(!preg_match('/^([A-Za-z][A-Za-z0-9]*)(\$?)\s*=(.*)$/s', $spec['text'], $m))
                Error("Bad variable definition '".$spec['text']."'".$where." - use NAME=value or NAME\$=text.");
            $value = $m[3];
        }
        $key = strtoupper($m[1]).$m[2];
        //Variables can be given using an alias name
        if(isset($aliases[$key])) $key = $aliases[$key];
        $isString = (substr($key, -1) === '$');
        $name = rtrim($key, '$');
        if(isset($seen[$key]))
            Error("Variable ".$key." is defined more than once".$where);
        $seen[$key] = true;

        if($spec['kind'] == 'var')
        {
            if($isString)
            {
                if(strlen($name) > 1)
                    Error("String variable name ".$key." must be a single letter".$where);
                //Quotes can be used to keep leading or trailing spaces
                if(strlen($value) >= 2 && $value[0] == '"' && substr($value, -1) == '"') $value = substr($value, 1, -1);
                $chars = varsTextBytes($value, $sinclairBasic, "String variable ".$key.$where);
                $length = count($chars);
                if($length > 0xFFFF) Error("String variable ".$key." is too long".$where);
                if($sub == "ZX80")
                {
                    //ZX80 strings are the text followed by an end marker of 1 (the quote character), so they can't hold quotes
                    if(in_array(1, $chars, true))
                        Error("ZX80 string variable ".$key." can't contain a quote mark".$where);
                    $entry = array_merge(array(0x80 | varsZX80LetterCode($name, $sinclairBasic)), $chars, array(0x01));
                }
                else
                    $entry = array_merge(array(0x40 | varsLetterCode($name, $parseOptions, $sinclairBasic), $length & 0xFF, $length >> 8), $chars);
            }
            else
            {
                $value = trim($value);
                if(!is_numeric($value) || !is_finite((float)$value))
                    Error("Variable ".$key." needs a numeric value".$where);
                if($sub == "ZX80")
                {
                    $number = varsZX80Int($value, "Variable ".$key.$where);
                    if(strlen($name) == 1)
                        $entry = array_merge(array(0x60 | varsZX80LetterCode($name, $sinclairBasic)), $number);
                    else
                        $entry = array_merge(varsZX80LongNameBytes($name, $sinclairBasic), $number);
                }
                else
                {
                    $number = varsNumberBytes((float)$value, $sub);
                    if(strlen($name) == 1)
                        $entry = array_merge(array(0x60 | varsLetterCode($name, $parseOptions, $sinclairBasic)), $number);
                    else
                        $entry = array_merge(varsLongNameBytes($name, $parseOptions, $sinclairBasic), $number);
                }
            }
        }
        elseif($sub == "ZX80")
        {
            $entry = varsZX80Array($spec, $key, $name, $isString, $value, $dimText, $where, $sinclairBasic);
        }
        else
        {
            //Arrays. DIM A$(20) is a character array with one dimension, DIM A$(5,10) is 5 strings of 10 characters
            if(strlen($name) > 1)
                Error("Array name ".$key." must be a single letter".$where);
            $fill = ($isString && $sub == "SPECTRUM") ? 0x20 : 0x00; //Character arrays start as spaces, numeric arrays as zero
            $dims = array();
            $dimSource = ($spec['kind'] == 'dim') ? $value : $dimText;
            if($dimSource !== null)
            {
                foreach(explode(',', $dimSource) as $d)
                {
                    $d = trim($d);
                    if(!ctype_digit($d) || (int)$d < 1 || (int)$d > 0xFFFF)
                        Error("Bad array size '".$d."' for ".$key.$where." - sizes must be whole numbers from 1 to 65535.");
                    $dims[] = (int)$d;
                }
            }

            //Work out the values given for #!basic-array:
            $texts = array();
            $numbers = array();
            if($spec['kind'] == 'array')
            {
                $items = varsSplitItems($value);
                if($isString)
                {
                    foreach($items as $item)
                        $texts[] = varsTextBytes($item, $sinclairBasic, "Array ".$key.$where);
                    if(count($dims) == 0)
                    {
                        //A single text is a one dimensional array, several texts are an array of strings as long as the longest
                        $longest = max(array_map('count', $texts));
                        $dims = (count($texts) == 1) ? array($longest) : array(count($texts), $longest);
                        if($longest < 1) Error("Array ".$key." needs at least one character".$where);
                    }
                }
                else
                {
                    foreach($items as $item)
                    {
                        if(!is_numeric($item) || !is_finite((float)$item))
                            Error("Array ".$key." needs numeric values, found '".$item."'".$where);
                        $numbers[] = varsNumberBytes((float)$item, $sub);
                    }
                    if(count($dims) == 0) $dims = array(count($numbers));
                }
            }
            if(count($dims) > 255) Error("Too many dimensions for ".$key.$where);
            $elements = array_product($dims);
            $elementSize = $isString ? 1 : 5;
            $length = 1 + 2 * count($dims) + $elements * $elementSize;
            if($length > 0xFFFF)
                Error("Array ".$key." is too large to store (maximum 65535 bytes)".$where);

            //Build the contents
            $data = array();
            if($spec['kind'] == 'dim')
            {
                $data = array_fill(0, $elements * $elementSize, $fill);
            }
            elseif($isString)
            {
                //The last size is the length of each string
                $stringLength = end($dims);
                $stringCount = $elements / $stringLength;
                if(count($texts) > $stringCount)
                    Error("Array ".$key." has ".count($texts)." strings but only room for ".$stringCount.$where);
                for($i = 0; $i < $stringCount; $i++)
                {
                    $text = isset($texts[$i]) ? $texts[$i] : array();
                    if(count($text) > $stringLength)
                        Error("String ".($i + 1)." of array ".$key." is longer than ".$stringLength." characters".$where);
                    $data = array_merge($data, $text, array_fill(0, $stringLength - count($text), $fill));
                }
            }
            else
            {
                if(count($numbers) > $elements)
                    Error("Array ".$key." has ".count($numbers)." values but only room for ".$elements.$where);
                foreach($numbers as $number) $data = array_merge($data, $number);
                $data = array_merge($data, array_fill(0, ($elements - count($numbers)) * 5, 0));
            }

            $type = $isString ? 0xC0 : 0x80;
            $entry = array($type | varsLetterCode($name, $parseOptions, $sinclairBasic), $length & 0xFF, $length >> 8, count($dims));
            foreach($dims as $d) { $entry[] = $d & 0xFF; $entry[] = $d >> 8; }
            $entry = array_merge($entry, $data);
        }
        $vars = array_merge($vars, $entry);
    }
    return $vars;
}

//Read the entries of a #!var-alias: line into the alias table (LONGNAME=X¦OTHERNAME$=Y$)
function parseVarAliases($text, &$aliases, $keywords, $lineNumber)
{
    foreach(varsSplit($text) as $entry)
    {
        $entry = trim($entry);
        if($entry === '') continue;
        if(!preg_match('/^([A-Za-z][A-Za-z0-9]*\$?)\s*=\s*([A-Za-z][A-Za-z0-9]*\$?)$/', $entry, $m))
            Error("Bad alias '".$entry."' (line ".$lineNumber.") - use LONGNAME=X or LONGNAME\$=X\$.");
        $long = strtoupper($m[1]);
        $short = strtoupper($m[2]);
        if((substr($long, -1) === '$') !== (substr($short, -1) === '$'))
            Error("Alias ".$long." and ".$short." must both be string names or both be numeric names (line ".$lineNumber.").");
        if(substr($short, -1) === '$' && strlen($short) > 2)
            Error("String variable names must be a single letter, so ".$short." can't be used (line ".$lineNumber.").");
        if(array_key_exists($long, $keywords) || array_key_exists($short, $keywords))
            Error("Alias ".$long."=".$short." uses a BASIC keyword (line ".$lineNumber.").");
        if(isset($aliases[$long]) && $aliases[$long] !== $short)
            Error("Alias ".$long." is given two different names (line ".$lineNumber.").");
        $aliases[$long] = $short;
    }
    //An alias can't point at another alias, that would be confusing
    foreach($aliases as $long => $short)
    {
        if(isset($aliases[$short]))
            Error("Alias ".$long." points at ".$short." which is itself an alias.");
    }
    if(count($aliases) != count(array_unique($aliases)))
        Warning("More than one alias points at the same variable (line ".$lineNumber.").");
}

//Replace aliased names in one BASIC line. Text inside quotes, REM comments, numbers and keywords are left alone.
function applyVarAliases($line, $aliases)
{
    $out = '';
    $pos = 0;
    $length = strlen($line);
    $pattern = '/\G(?:"(?:[^"]|"")*"?|0[xX][0-9A-Fa-f]+|\d[0-9.]*(?:[eE][+-]?\d+)?|[A-Za-z][A-Za-z0-9]*\$?|.)/s';
    while($pos < $length && preg_match($pattern, $line, $m, 0, $pos))
    {
        $token = $m[0];
        if(ctype_alpha($token[0]))
        {
            $upper = strtoupper($token);
            if($upper === "REM")
            {
                //Everything after REM is a comment
                $out .= substr($line, $pos);
                break;
            }
            if(isset($aliases[$upper])) $token = $aliases[$upper];
        }
        $out .= $token;
        $pos += strlen($m[0]);
    }
    return $out;
}

function prependPlus3Header($outputFileName,&$parseOptions)
{
    $fileSize = filesize($outputFileName) + 128; // Final file size wit header
    $inputHandle = fopen($outputFileName, 'r') or die("Unable to open file!");
    $outputHandle = fopen(PREPEND_TMP, "w") or die("Unable to open file!");
    $header = array();
    $header[]= ord('P'); //+3DOS signature
    $header[]= ord('L');
    $header[]= ord('U');
    $header[]= ord('S');
    $header[]= ord('3');
    $header[]= ord('D');
    $header[]= ord('O');
    $header[]= ord('S');
    $header[]= 0x1A; // Soft EOF
    $header[]= 0x01; // Issue
    $header[]= 0x00; // Version
    $header[]= $fileSize & 0XFF;  // Four bytes for file size
    $header[]= ($fileSize & 0xFF00) >> 8;
    $header[]= ($fileSize & 0xFF0000) >> 16;
    $header[]= ($fileSize & 0xFF000000) >> 24;
    $header[]= 0x00; // Bytes:
    $fileSize -= 128; // Get original size
    $header[]= $fileSize & 0x00FF;  // Two bytes for data size
    $header[]= ($fileSize & 0xFF00) >> 8;
    //Bytes 18 and 19 Autostart LINE Number (or 8000h..FFFFh if no autostart)
    $header[]= ($parseOptions->autostartLine & 0x00FF);  // Two bytes for data size
    $header[]= ($parseOptions->autostartLine & 0xFF00) >> 8;
    //Bytes 20 and 21 hold the size of the program, any variables follow it
    $progSize = ($parseOptions->programLength >= 0) ? $parseOptions->programLength : $fileSize;
    $header[]= $progSize & 0x00FF;
    $header[]= ($progSize & 0xFF00) >> 8;
    while (sizeof($header)<127) $header[]= 0x00; // Fillers
    $checksum = 0;
    for ($i=0;$i<127;$i++)  $checksum+=$header[$i];
    $header[]= $checksum & 0xFF; // Checksum

    // Dump header
    for ($i=0;$i<128;$i++) fputs($outputHandle, chr($header[$i]), 1);

    //Reset checksum
    $checksum=0;
    // Dump original file
    while (!feof($inputHandle))
    {
        $c = fgetc($inputHandle);
        //Calculate checksum
        fputs($outputHandle,$c,1);
    }
    fclose($inputHandle);
    fclose($outputHandle);
    unlink($outputFileName);
    rename(PREPEND_TMP ,$outputFileName);
}

function prependSpectrumTapeHeader(&$parseOptions)
{

    //$fileSize = filesize($parseOptions->outputFilename) + 17; // Final file size with header
    $fileSize = filesize($parseOptions->outputFilename);
    $inputHandle = fopen($parseOptions->outputFilename, 'r') or die("Unable to open file!");
    $outputHandle = fopen(PREPEND_TMP, "w") or die("Unable to open file!");

    /*Each block is preceeded by a 16bit length value (eg. 0013h for Header blocks), followed by "length" bytes which contain the same
    information as stored on real cassettes (including the leading Blocktype byte, and ending Checksum byte).*/

    // This is the file type 0 for BASIC, 1 for BASIC Number array, 2 for BASIC Character array or 3 for binary CODE file or SCREEN$ file
    $header[]= 0x00;
    //Set 10 byte filename to blank default which is chr(20h)
    while(count($header)<11)$header[]=0x20;
    //Now copy in the filename, but only the first ten characters
    $StrPtr=0;
    while(($StrPtr < strlen($parseOptions->spectrumFilename)) and ($StrPtr < 9))
    {
        $header[$StrPtr+1] = ord($parseOptions->spectrumFilename[$StrPtr]);
        $StrPtr++;
    }
    //Bytes 11 and 12 contain the length of the following file
    $header[]= ($fileSize & 0x00FF);  // Two bytes for data size
    $header[]= ($fileSize & 0xFF00) >> 8;
    //Bytes 13 and 14 Autostart LINE Number (or 8000h..FFFFh if no autostart)
    $header[]= ($parseOptions->autostartLine & 0x00FF);  // Two bytes for data size
    $header[]= ($parseOptions->autostartLine & 0xFF00) >> 8;
    //Bytes 15 and 16 the size of the PROG area, data after this is the variables area
    $progSize = ($parseOptions->programLength >= 0) ? $parseOptions->programLength : $fileSize;
    $header[]= ($progSize & 0x00FF);  // Two bytes for program size
    $header[]= ($progSize & 0xFF00) >> 8;

    //Checksum (above 18 bytes XORed with each other)
    $checksum = 0;
    for ($i=1;$i<17;$i++)
        $checksum^=$header[$i];

    $header[]= ($checksum &= 0xFF); // Checksum
    //Start TAP file
    fputs($outputHandle, chr(0x13));
    fputs($outputHandle, chr(0x00));
    fputs($outputHandle, chr(0x00));
    // Dump header
    for ($i=0;$i<18;$i++) fputs($outputHandle, chr($header[$i]), 1);
    //If using TZX
    if($parseOptions->outputTZX)
    {
        // Standard Speed Block
        fputs($outputHandle, chr(0x10));
        fputs($outputHandle, chr(0xE8));
        fputs($outputHandle, chr(0x03));
    }

    // write (most of) tap bit for data block
    fputs($outputHandle, chr(($fileSize+2) & 0x00FF));
    fputs($outputHandle, chr((($fileSize+2) & 0xFF00) >> 8));
    fputs($outputHandle, chr(0xFF));


    //Reset checksum
    $checksum=0xFF;
    // Dump original file
    while (!feof($inputHandle))
    {
        $c = fgetc($inputHandle);

        //Calculate checksum
        $checksum^=ord($c);
        fputs($outputHandle,$c,1);
    }
    //Add checksum on end
    fputs($outputHandle,(chr($checksum &= 0xFF)),1);
    fclose($inputHandle);
    fclose($outputHandle);
    unlink($parseOptions->outputFilename);
    //pause to allow temp file to be unlocked
    if(PHP_OS_FAMILY === 'Windows')
    {
        echo "Pausing to allow time for the temp file to unlock." . PHP_EOL;
        sleep(1);
    }
    rename(PREPEND_TMP ,$parseOptions->outputFilename);
    echo "Done." . PHP_EOL;
}

function prependZX81TapeHeader(&$parseOptions,$sinclairBasic)
{
    if($parseOptions->verboseMode)echo "Writing ZX81 Header".PHP_EOL;

    $fileSize = filesize($parseOptions->outputFilename);
    //Length of any prefilled variables, they sit before the end marker of the variables area
    $varsLen = count($parseOptions->VARS);
    $inputHandle = fopen($parseOptions->outputFilename, 'r') or die("Unable to open file!");
    $outputHandle = fopen(PREPEND_TMP, "w") or die("Unable to open file!");

    //Write out the filename
   /*$StrPtr=0;
    while(($StrPtr < strlen($parseOptions->spectrumFilename)) and ($StrPtr < 9))
    {
        fputs($outputHandle, chr($sinclairBasic[$parseOptions->spectrumFilename[$StrPtr]]),1);
        $StrPtr++;
    }*/

    // Make sysvars: 116 bytes from 0x4009 (16393) to 16509
    //Create 116 byte array for the header and zero it
    $header=array_fill(0, 116, 0);
    //Set D_File size, this is currently either 24 lines of 33 characters (including line end), or 24 lines of 1 character (line end)
    //In the future this might be flexible to support prefilled display files
    if($parseOptions->full_D_FILE)
        $D_FILE_SIZE = 0x0318;
    else
        $D_FILE_SIZE = 0x21;
    //Program start address
    $programStartAddress = 0x407D;
    //Skip 	Version
    $header[1] = ($parseOptions->firstLineNum & 0x00FF); //E_PPC - Line number of line which has the edit cursor
    $header[2] = ($parseOptions->firstLineNum & 0xFF00)>>8;// E_PPC  high
    $header[3] = (($fileSize+ $programStartAddress) & 0x00FF);    // Two bytes for data size  // D_FILE   - Address of display file
    $header[4] = (($fileSize+ $programStartAddress) & 0xFF00)>>8; // Two bytes for data size>>8;
    $header[5] = (($fileSize+ $programStartAddress+1) & 0x00FF);    // DF_CC - Address of print position in display file
    $header[6] = (($fileSize+ $programStartAddress+1) & 0xFF00)>>8; // DF_CC high
    $header[7] = (($fileSize+ $programStartAddress+$D_FILE_SIZE+1) & 0x00FF);    // VARS - Address of program variables
    $header[8] = (($fileSize+ $programStartAddress+$D_FILE_SIZE+1) & 0xFF00)>>8; // VARS high
    //Skip 	DEST - Address of variable in assignment.
    $header[11] = (($fileSize+ $programStartAddress+$D_FILE_SIZE+2+$varsLen) & 0x00FF);   // E_LINE   - Pointer to line edit buffer
    $header[12] = (($fileSize+ $programStartAddress+$D_FILE_SIZE+2+$varsLen) & 0xFF00)>>8;// E_LINE high
    $header[13] = (($fileSize+ $programStartAddress+$D_FILE_SIZE+2+$varsLen) & 0x00FF);   // CH_ADD   - Address of the next character to be interpreted
    $header[14] = (($fileSize+ $programStartAddress+$D_FILE_SIZE+2+$varsLen) & 0xFF00)>>8;
    //Skip X_PTR	Address of the character preceding the  marker.
    $header[17] = (($fileSize+ $programStartAddress+$D_FILE_SIZE+2+$varsLen) & 0x00FF);   //STKBOT   - Points to the bottom of the calculator stack
    $header[18] = (($fileSize+ $programStartAddress+$D_FILE_SIZE+2+$varsLen) & 0xFF00)>>8;//STKBOT high
    $header[19] = (($fileSize+ $programStartAddress+$D_FILE_SIZE+2+$varsLen) & 0x00FF);   // STKEND   - Points to the end of the calculator stack
    $header[20] = (($fileSize+ $programStartAddress+$D_FILE_SIZE+2+$varsLen) & 0xFF00)>>8;//STKEND high
    //Skip BERG	Calculator's b register.
    $header[22] = 0x5d;                             // MEM      - Address of area used for calculator's memory (we point this at MEMBOT 0x405D
    $header[23] = 0x40;                             //MEM high
    //24 is not used
    $header[25] = 2;                                // DF_SZ       - Number of lines (including 1 blank line) in lower part of the screen
    //Skip 	S_TOP	The number of the top program line in automatic listings.
    $header[28] = 0xFF;                             // LAST_K      - Shows which keys are pressed
    $header[29] = 0xFF;
    $header[30] = 0xFF;                             // DEBOUNCE    - Debounce status of keyboard
    $header[31] = 55;                               // MARGIN      - Number of scanlines before start of display (55=PAL, 31=NTSC)
    $header[32] = $header[3];                       // NXTLIN low  - Address of next program line to be executed
    $header[33] = $header[4];                       // NXTLIN high
    //If using startline 32 and 33 are startline+0x407e;
    //Skip OLDPPC	Line number of which CONT jumps.
    //Skip FLAGX	Various flags.
    //Skip STRLEN	Length of string type destination in assignment.
    $header[39] = 0x8D;                             // T_ADDR      - Address of next item in syntax table
    $header[40] = 0x0C;                             // T_ADDR high
    //Skip SEED	The seed for RND. This is the variable that is set by RAND.
    $header[43] = 0x7D;                             // FRAMES      - Counts the frames displayed on the television. Bit 15 is 1. Bits 0 to 14 are decremented for each frame set to the television. This can be used for timing, but PAUSE also uses it. PAUSE resets to 0 bit 15, & puts in bits 0 to 14 the length of the pause. When these have been counted down to zero, the pause stops. If the pause stops because of a key depression, bit 15 is set to 1 again.
    $header[44] = 0xFD;
    //Skip COORDS	x-coordinate of last point PLOTted.
    //Skip COORDS	y-coordinate of last point PLOTted.
    $header[47] = 0xBC;                             // PR_CC       - Least significant byte of address of next position for LPRINT to print
    $header[48] = 0x21;                             // S_POSN x    - Column number for print position
    $header[49] = 0x18;                             // S_POSN y    - Row number for print position
    $header[50] = 0x40;                             // CDFLAG      - Various flags. Bit 7 is set during SLOW mode, Bit 6 is the true fast/slow flag
    $header[83] = 118;                              // PRBUF      - Printer buffer (33 bytes, 33rd is NEWLINE)
    //TESTing purposes only echo var_dump($header);
    // Dump header
    for ($i=0;$i<116;$i++) fputs($outputHandle, chr($header[$i]), 1);

    // Dump original file
    while (!feof($inputHandle))
    {
        fputs($outputHandle,fgetc($inputHandle),1);
    }
    //Add a HALT
    fputs($outputHandle, chr(0x76));
    //Now write an empty display buffer
    //Each line of the D_FILE (display file) is 0-32 characters long and ends with a HALT 0x76
    //There are 24 of these lines. A collapsed D_FILE might only ha

    //var_dump($parseOptions->D_FILE);
    for ( $i= 0; $i<24; $i++ )
    {
        //If D_FILE isn't collapsed fill with zeros
        if($parseOptions->full_D_FILE)
        {
            //Check if D_FILE has content
           if(isset($parseOptions->D_FILE[$i]))
            {
                //We have content so output it to currentline, each line of D_FILE is held as an array of 32 BYTES
                foreach ( $parseOptions->D_FILE[$i] AS $D_BYTE )
                    fputs($outputHandle,chr($D_BYTE), 1);
            }
            else
            {
                for ($j= 0; $j< 32; $j++)
                    fputs($outputHandle,chr(0x00), 1);
            }
        }

        fputs($outputHandle,chr(0x76), 1);
    }
    //Add any prefilled variables then the termination byte
    foreach($parseOptions->VARS as $varsByte) fputs($outputHandle,chr($varsByte), 1);
    fputs($outputHandle,chr(0x80), 1);


    fclose($inputHandle);
    fclose($outputHandle);
    unlink($parseOptions->outputFilename);
    //pause to allow temp file to be unlocked
    if(PHP_OS_FAMILY === 'Windows')
    {
        echo "Pausing to allow time for the temp file to unlock." . PHP_EOL;
        sleep(1);
    }
    rename(PREPEND_TMP ,$parseOptions->outputFilename);
    echo "Done." . PHP_EOL;
}

function prependZX80TapeHeader(&$parseOptions,$sinclairBasic)
{
    if($parseOptions->verboseMode)echo "Writing ZX80 Header".PHP_EOL;

    $fileSize = filesize($parseOptions->outputFilename);
    $inputHandle = fopen($parseOptions->outputFilename, 'r') or die("Unable to open file!");
    $outputHandle = fopen(PREPEND_TMP, "w") or die("Unable to open file!");

    //Write out the filename
    /*$StrPtr=0;
    while(($StrPtr < strlen($parseOptions->spectrumFilename)) and ($StrPtr < 9))
    {
        fputs($outputHandle, chr($sinclairBasic[$parseOptions->spectrumFilename[$StrPtr]]),1);
        $StrPtr++;
    }*/

    // Make sysvars: 40 bytes from 0x4009 (16393) to 16509
    //Create 116 byte array for the header and zero it
    $header=array_fill(0, 40, 0);
    //Set D_File size, this is currently either 24 lines of 33 characters (including line end), or 24 lines of 1 character (line end)
    //In the future this might be flexible to support prefilled display files
    if($parseOptions->full_D_FILE)
        $D_FILE_SIZE = 0x0318;
    else
        $D_FILE_SIZE = 0x21;
    //Program start address
    $programStartAddress = 0x4028;

    //SYS VARS
    $header[0] =255; //Address 16384 - 1 Byte - 1 Less than runtime error number
    $header[1] = 0x88;  //Address 16385 - 1 Byte - Sundry flags which control BASIC system
    $header[2] = 0xFE;  //Address 16386 - 1 Word - Statement number of current statement
    $header[3] = 0xFF;
    $header[6] = ($parseOptions->firstLineNum & 0x00FF); //Address 16390 - 1 word - statement number of > Cursor
    $header[7] = ($parseOptions->firstLineNum & 0xFF00)>>8;
    //Length of any prefilled variables, they sit before the end marker of the variables area
    $varsLen = count($parseOptions->VARS);
    $varsAddress = $programStartAddress + $fileSize;
    $eLineAddress = $varsAddress + $varsLen + 1; //The address after the 0x80 end marker
    $dFileAddress = $eLineAddress + 2; //Two past E-LINE, as in the original layout
    $header[8] = $varsAddress & 0x00FF;   //Address 16392 - 1 word - VARS
    $header[9] = ($varsAddress & 0xFF00)>>8;
    $header[10] = $eLineAddress & 0x00FF; //Address 16394 - 1 word - E-LINE - Space assigned for input or edit lines, cleared after use
    $header[11] = ($eLineAddress & 0xFF00)>>8;
    $header[4] = ($eLineAddress + 1) & 0x00FF; //Address 16388 - 1 word - position in RAM of K or L cursor last line
    $header[5] = (($eLineAddress + 1) & 0xFF00)>>8;
    $header[12] = $dFileAddress & 0x00FF; //Address 16396 - 1 word - D-LINE - Always contains 25 newline characters, first and last bytes are 0x76, in between are 24 lines 0 - 32
    $header[13] = ($dFileAddress & 0xFF00)>>8;
    $header[14] = ($dFileAddress + 1) & 0x00FF; //Address 16398 - 1 Word - DF-EA - points to start of the lower part of the screen this is between D-LINE and DF-END
    $header[15] = (($dFileAddress + 1) & 0xFF00)>>8;
    $header[16] = $header[14]; //Address 16400 - 1 Word - DF-END - points to end of display file
    $header[17] = $header[15];
    $header[18] = 0x02; //Address 16402 - 1 Byte - Number of lines in lower half of screen
    $header[19] = 0x00; //Address 16403 - 1 Word -  Statement number of first line on screen
    $header[20] = 0x00;
    $header[21] = 0x00; //Address 16405 - 1 Word - Address of charater or token preceding the S marker
    $header[22] = 0x00;
    $header[23] = 0x00; //Address 16407 - 1 Word - Statement number that CONTINUE jumps to
    $header[24] = 0x00;
    $header[25] = 0x00;    //Address 16409 - 1 Byte - sundry flags which control the syntax analysis
    $header[26] = 0xB0;    //Address 16410 - 1 Word - Address of next item in syntax table
    $header[27] = 0x07;
    $header[28] = 0x00; //Address 16412 - 1 Word - Seed for random number generator
    $header[29] = 0x00;
    $header[30] = 0x1B; //Address 16414 - 1 word - Number of frames since the ZX-80 was switched on
    $header[31] = 0x18;
    $header[32] = $header[12]; //Address 16416 - 1 Word - Address of 1st character of 1st variable name
    $header[33] = $header[13];
    $header[34] = 0x00; //Address 16418 - 1 Word - Value of last expession or variable
    $header[35] = 0x00;
    $header[36] = 0x21;  //Address 16420 - 1 Byte - position of next line character to be written to screen
    $header[37] = 0x17; //Address 16421 - 1 Byte - Position of current line on screen
    $header[38] = $header[4]; //Address 16422 - 1 Word - Address of character after closing bracket of PEEK or newline after POKE statement
    $header[39] = $header[5];

/*SYSVARS begin at 16384
Program begins at 16424
VARS begin at 16424 + Program length
After vars is 1 Byte 0x80
E_LINE is address after this byte
D_FILE is after E_LINE
After end of D_File is spare space
then the stack pointed by SP

Each program line is same as ZX Spectrum, except no line length stored and line end is 0x76

Variables are stored as Integers
*/
    // Dump header
    for ($i=0;$i<40;$i++) fputs($outputHandle, chr($header[$i]), 1);

    // Dump original file
    while (!feof($inputHandle))
    {
        fputs($outputHandle,fgetc($inputHandle),1);
    }
    //Add a HALT
    //fputs($outputHandle, chr(0x76));
    //Now write an empty display buffer
    //Each line of the D_FILE (display file) is 0-32 characters long and ends with a HALT 0x76
    //There are 24 of these lines. A collapsed D_FILE might only ha
    /*for ( $i= 0; $i<24; $i++ )
    {
        //If D_FILE isn't collapsed fill with zeros
        if($parseOptions->full_D_FILE)
        {
            for ($j= 0; $j< 32; $j++)
                fputs($outputHandle,chr(0x00), 1);
        }

        fputs($outputHandle,chr(0x76), 1);
    }*/
    //Add any prefilled variables then the termination byte
    foreach($parseOptions->VARS as $varsByte) fputs($outputHandle,chr($varsByte), 1);
    fputs($outputHandle,chr(0x80), 1);


    fclose($inputHandle);
    fclose($outputHandle);
    unlink($parseOptions->outputFilename);
    //pause to allow temp file to be unlocked
    if(PHP_OS_FAMILY === 'Windows')
    {
        echo "Pausing to allow time for the temp file to unlock." . PHP_EOL;
        sleep(1);
    }
    rename(PREPEND_TMP ,$parseOptions->outputFilename);
    echo "Done." . PHP_EOL;
}

function prependLambdaTapeHeader(&$parseOptions,$sinclairBasic)
{
    if($parseOptions->verboseMode)echo "Writing LAMBDA Header".PHP_EOL;

    $fileSize = filesize($parseOptions->outputFilename);
    //Length of any prefilled variables, they sit after the start marker of the variables area
    $varsLen = count($parseOptions->VARS);
    $inputHandle = fopen($parseOptions->outputFilename, 'r') or die("Unable to open file!");
    $outputHandle = fopen(PREPEND_TMP, "w") or die("Unable to open file!");


    //Set D_File size, Lambda always has a full sized D-FILE
    $D_FILE_SIZE = 0x0318;

    $VARS_SIZE = 1;

    // Make sysvars: 116 bytes from 0x4009 (16384) to 16509
    //Create 116 byte array for the header and zero it
    $header=array_fill(0, 116, 0);
    //Program start address 17302
    $programStartAddress = 0x4396;
    echo "File size is: ".$fileSize.PHP_EOL;
    //Skip 	Version
    $header[0] = 0xFF; //VERSN - 16393 - 1 Byte - 00h=ZX81, FFh=Lambda
    $header[1] = 0x7D; //D_FILE Address - 16509 - 1 Word
    $header[2] = 0x40; //
    $header[3] = ($programStartAddress & 0x00FF); //PROGRAM - 16396 - 1 Word = 17302
    $header[4] = ($programStartAddress & 0xFF00)>>8;
    $header[5] = 0x7D; //DF-CC - Address of print position in display file - 16509 - 1 Word -
    $header[6] = 0x40; //
    $header[7] = (($programStartAddress + $fileSize+ 1) & 0x00FF); //VARS - 16400 - 1 Word
    $header[8] = (($programStartAddress + $fileSize+ 1) & 0xFF00)>>8;//
    $header[9] = 0x00;//DEST - 16402 - 1 Word
    $header[10] = 0x00;//
    $header[11] = (($programStartAddress + $fileSize+ 1 + $varsLen) & 0x00FF); //E-LINE - 16404 - 1 Word
    $header[12] = (($programStartAddress + $fileSize+ 1 + $varsLen) & 0xFF00)>>8;
    $header[13] = (($programStartAddress + $fileSize+ 1 + $varsLen) & 0x00FF);//CH-ADD - 16406 - 1 Word
    $header[14] = (($programStartAddress + $fileSize+ 1 + $varsLen) & 0xFF00)>>8; //
    $header[15] = 0x3B;//X-PTR - 16408 - 1 Word
    $header[16] = 0x40; //
    $header[17] = (($programStartAddress + $fileSize+ 1 + $varsLen) & 0x00FF);//STKBOT - 16410 - 1 Word
    $header[18] = (($programStartAddress + $fileSize+ 1 + $varsLen) & 0xFF00)>>8; //
    $header[19] = (($programStartAddress + $fileSize+ 1 + $varsLen) & 0x00FF);//STKEND - 16412 - 1 Word
    $header[20] = (($programStartAddress + $fileSize+ 1 + $varsLen) & 0xFF00)>>8;//
    $header[21] = 0x80;//BERG - 16414 - Byte
    $header[22] = 0x5D;//MEM - 16415 - 1 Word
    $header[23] = 0x40;//
    $header[24] = 0x19; //MUNIT - 16417 - 1 Byte - TEMPO, for music
    $header[25] = 0x02;//DF-SZ - 16418 - 1 Byte - Number of lines (including 1 blank line) in lower part of the screen
    //Skip S-TOP - 16419 - 1 Word
    //
    $header[28] = 0xFF; //LAST_K - 16421 - 1 Word
    $header[29] = 0xFF; //
    $header[30] = 0x0F; //BOUNCE - 16423 - 1 Byte
    $header[31] = 0x1F; //MARGIN - 16424 - 1 Byte - Number of scanlines before start of display (55=PAL, 31=NTSC)
    //$header[32] = ($parseOptions->firstLineNum & 0x00FF); //E_PPC - 16425 - 1 Word - Line number of line which has the edit cursor
    //$header[33] = ($parseOptions->firstLineNum & 0xFF00)>>8;// E_PPC  high

    $header[32] = 0x1E; //E_PPC - 16425 - 1 Word - Line number of line which has the edit cursor
    $header[33] = 0x00;// E_PPC  high

    //Skip OLDPPC - 16427 - 1 Word - CONT
    //Skip FLAG X - 16429 - 1 Byte
    //Skip STRLEN - 16430 - 1 Word
    //Skip
    $header[39] = 0x34; //T_ADDR - 16432 - 1 Word
    $header[40] = 0x1B; //
    //Skip SEED - 16434 - 1 Word
    //Skip
    $header[43] = 0x7A; //FRAMES - 16436 - 1 Word
    $header[44] = 0xE4;//
    //Skip PPC - 16438 - 1 Word
    //
    $header[47] = 0x3C; //PR CC - 16440 - 1 Byte
    $header[48] = 0x21; //S_POSN - 16441 - 1 Word
    $header[49] = 0x18; //
    $header[50] = 0x40;//CDFLAG - 16443 - 1 Byte (additional bit4=graphics_cursor, bit5=beep_disable)
    //PrintBuffer 33 Bytes
    $header[83] = 0x76; //End of printbuffer
    //MEMBOT - 16477 - 30 Bytes
    $header[114] = 0x76; //BLINK - 16507 - 1 Word
    $header[115] = 0x43; //BLINK - 16507 - 1 Word

    // Dump header
    for ($i=0;$i<116;$i++) fputs($outputHandle, chr($header[$i]), 1);

    //Unlike ZX80 or ZX81 we now write the D_FILE
    fputs($outputHandle, chr(0x76));
    //Now write an empty display buffer
    //Each line of the D_FILE (display file) is 0-32 characters long and ends with a HALT 0x76
    //There are 24 of these lines. A collapsed D_FILE might only ha
    for ( $i= 0; $i<24; $i++ )
    {
        //Check if D_FILE has content
        if(isset($parseOptions->D_FILE[$i]))
        {
            //We have content so output it to currentline, each line of D_FILE is held as an array of 32 BYTES
            foreach ( $parseOptions->D_FILE[$i] AS $D_BYTE )
                fputs($outputHandle,chr($D_BYTE), 1);
        }
        else
        {
            for ($j= 0; $j< 32; $j++)
                fputs($outputHandle,chr(0x00), 1);
        }

        fputs($outputHandle,chr(0x76), 1);
    }

    // Now we dump the original file
    while (!feof($inputHandle))
    {
        fputs($outputHandle,fgetc($inputHandle),1);
    }
    //Add start and end markers of empty VARS area
    fputs($outputHandle,chr(0xFF), 1);
    foreach($parseOptions->VARS as $varsByte) fputs($outputHandle,chr($varsByte), 1);
    fputs($outputHandle,chr(0x80), 1);

    fclose($inputHandle);
    fclose($outputHandle);
    unlink($parseOptions->outputFilename);
    //pause to allow temp file to be unlocked
    if(PHP_OS_FAMILY === 'Windows')
    {
        echo "Pausing to allow time for the temp file to unlock." . PHP_EOL;
        sleep(1);
    }
    rename(PREPEND_TMP ,$parseOptions->outputFilename);
    echo "Done." . PHP_EOL;
}

function prependTZXHeader(&$parseOptions)
{
    $fileSize = filesize($parseOptions->outputFilename); // Final file size
    $header = array();
    //Intro Block
    $header[]= ord('Z');
    $header[]= ord('X');
    $header[]= ord('T');
    $header[]= ord('a');
    $header[]= ord('p');
    $header[]= ord('e');
    $header[]= ord('!');
    $header[]= 0x1A; // Soft EOF
    $header[]= 0x01; // Issue
    $header[]= 0x0D; // Version
    // Start Text block
    $header[]= 0x30;
    $header[]= 0x11;//Length of text block - Alter this to match the section below
    $header[]= ord('C');
    $header[]= ord('R');
    $header[]= ord('E');
    $header[]= ord('A');
    $header[]= ord('T');
    $header[]= ord('E');
    $header[]= ord('D');
    $header[]= ord(' ');
    $header[]= ord('B');
    $header[]= ord('Y');
    $header[]= ord(' ');
    $header[]= ord('B');
    $header[]= ord('A');
    $header[]= ord('T');
    $header[]= ord('O');
    $header[]= ord('C');
    $header[]= ord('O');
    // Standard Speed Block
    $header[]= 0x10;
    $header[]= 0xE8;   //Pause after this block in milliseconds
    $header[]= 0x03;
    //$header[]= $fileSize & 0x00FF;  // Two bytes for data size
    //$header[]= ($fileSize & 0xFF00) >> 8;

    $outputHandle = fopen(PREPEND_TMP, "w") or die("Unable to open file!");
    // Dump header
    for ($i=0;$i<sizeof($header);$i++) fputs($outputHandle, chr($header[$i]), 1);

    fwrite($outputHandle,file_get_contents($parseOptions->outputFilename));
    fclose($outputHandle);
    unlink($parseOptions->outputFilename);
    //pause to allow temp file to be unlocked
    if(PHP_OS_FAMILY === 'Windows')
    {
        echo "Pausing to allow time for the temp file to unlock." . PHP_EOL;
        sleep(1);
    }
    rename(PREPEND_TMP ,$parseOptions->outputFilename);
}
//--------------------------------------------End Add File Headers-----------------------------------------------------

//-------------------------------------------------Init Functions------------------------------------------------------

function initArrays(&$keywordArray, &$characterArray, &$controlCodeArray, &$controlCodeValues, &$parseOptions)
{
    $parseOptions->machineType = normalizeMachineType($parseOptions->machineType);
    switch ($parseOptions->machineType)
    {
        case "SPECTRUM" :
        case "SPECTRUM16K" :
            initSpectrumArrays($keywordArray, $characterArray, $controlCodeArray, $controlCodeValues);
            $parseOptions->subMachine = "SPECTRUM";
            $parseOptions->caseSensitive = true;
            $parseOptions->lineEnding = 0x0D;
            if($parseOptions->outputTZX)
            {
                $parseOptions->outputFilename = changeExtension($parseOptions->outputFilename, "tzx");
            }
            break;

        case "PLUS3" :
            initSpectrumArrays($keywordArray, $characterArray, $controlCodeArray, $controlCodeValues);
            $parseOptions->subMachine = "SPECTRUM";
            $parseOptions->caseSensitive = true;
            $parseOptions->lineEnding = 0x0D;
            if($parseOptions->outputFilename == DEFAULT_OUTPUT)
                $parseOptions->outputFilename = "Output";
            $parseOptions->outputFormat = "DOS";
            break;

        case "TIMEX" :
            initTimexArrays($keywordArray, $characterArray, $controlCodeArray, $controlCodeValues);
            $parseOptions->subMachine = "SPECTRUM";
            $parseOptions->caseSensitive = true;
            $parseOptions->lineEnding = 0x0D;
            if($parseOptions->outputTZX)
            {
                $parseOptions->outputFilename = changeExtension($parseOptions->outputFilename, "tzx");
            }
            break;

        case "LAMBDA1" :
            //LAMBDA1 is the same as LAMBDA2, except 2 has extra keywords for Colour,etc
            initLambdaArrays($keywordArray, $characterArray, $controlCodeArray, $controlCodeValues);
            $parseOptions->subMachine = "ZX81";
            $parseOptions->caseSensitive = false;
            $parseOptions->lineEnding = 0x76;
            $parseOptions->outputFormat = "LAMBDA";
            if($parseOptions->outputFilename == DEFAULT_OUTPUT)
                $parseOptions->outputFilename = DEFAULT_OUTPUT_81;
            break;

        case "LAMBDA2" :
            initLambda2Arrays($keywordArray, $characterArray, $controlCodeArray, $controlCodeValues);
            $parseOptions->subMachine = "ZX81";
            $parseOptions->caseSensitive = false;
            $parseOptions->lineEnding = 0x76;
            $parseOptions->outputFormat = "LAMBDA";
            if($parseOptions->outputFilename == DEFAULT_OUTPUT)
                $parseOptions->outputFilename = DEFAULT_OUTPUT_81;
            break;

        case "NF300" :
            initNF300Arrays($keywordArray, $characterArray, $controlCodeArray, $controlCodeValues);
            $parseOptions->subMachine = "ZX81";
            $parseOptions->caseSensitive = false;
            $parseOptions->lineEnding = 0x76;
            $parseOptions->outputFormat = "LAMBDA";
            if($parseOptions->outputFilename == DEFAULT_OUTPUT)
                $parseOptions->outputFilename = DEFAULT_OUTPUT_81;
            break;

        case "ZX80" :
            initZX80Arrays($keywordArray, $characterArray, $controlCodeArray, $controlCodeValues);
            $parseOptions->subMachine = "ZX80";
            $parseOptions->caseSensitive = false;
            $parseOptions->lineEnding = 0x76;
            $parseOptions->outputFormat = "O80";
            if($parseOptions->outputFilename == DEFAULT_OUTPUT)
                $parseOptions->outputFilename = DEFAULT_OUTPUT_80;
            break;

        case "ZX81" :
            initZX81Arrays($keywordArray, $characterArray, $controlCodeArray, $controlCodeValues);
            $parseOptions->subMachine = "ZX81";
            $parseOptions->caseSensitive = false;
            $parseOptions->lineEnding = 0x76;
            $parseOptions->outputFormat = "P81";
            if($parseOptions->outputFilename == DEFAULT_OUTPUT)
                $parseOptions->outputFilename = DEFAULT_OUTPUT_81;
            break;

        case "C64" :
        case "VIC20" :
        case "PET" :
        case "CBM" :
        case "PLUS4" :
        case "C128" :
            initCommodoreArrays($keywordArray, $characterArray, $controlCodeArray, $controlCodeValues, $parseOptions->machineType);
            $parseOptions->subMachine = $parseOptions->machineType;
            $parseOptions->caseSensitive = false;
            $parseOptions->lineEnding = 0x00;
            //-r gives the program without its load address, anything else is a .PRG
            if($parseOptions->outputFormat == "TAP")
                $parseOptions->outputFormat = "PRG";
            elseif($parseOptions->outputFormat != "RAW")
                Error("A Commodore machine can only make .PRG files, or raw programs with -r.");
            if($parseOptions->outputFilename == DEFAULT_OUTPUT)
                $parseOptions->outputFilename = DEFAULT_OUTPUT_COMMODORE;
            break;

        case "BBCMODELA" :
        case "BBCMICRO" :
        case "BBCMASTER" :
        case "ELECTRON" :
            $parseOptions->subMachine = $parseOptions->machineType;
            $parseOptions->caseSensitive = false;
            $parseOptions->lineEnding = 0x0D;
            $parseOptions->outputFormat = "BBC";
            if($parseOptions->outputFilename == DEFAULT_OUTPUT)
                $parseOptions->outputFilename = DEFAULT_OUTPUT_BBC;
            break;

        case "ACORNATOM" :
            $parseOptions->subMachine = $parseOptions->machineType;
            $parseOptions->caseSensitive = false;
            $parseOptions->lineEnding = 0x0D;
            $parseOptions->outputFormat = "ATOM";
            if($parseOptions->outputFilename == DEFAULT_OUTPUT)
                $parseOptions->outputFilename = DEFAULT_OUTPUT_ATOM;
            break;

        case "APPLE1" :
            $parseOptions->subMachine = $parseOptions->machineType;
            $parseOptions->caseSensitive = false;
            $parseOptions->lineEnding = 0x0D;
            if($parseOptions->outputFormat === "TAP")
                $parseOptions->outputFormat = "APPLE1";
            elseif($parseOptions->outputFormat !== "APPLE1")
                Error("Apple I output always creates a raw .BAS workspace and an ACI .WAV cassette.");
            if($parseOptions->outputFilename == DEFAULT_OUTPUT)
                $parseOptions->outputFilename = "out.bas";
            break;

        case "APPLE2" :
        case "APPLE2PLUS" :
        case "APPLE2E" :
        case "APPLE2C" :
        case "APPLE2GS" :
            $parseOptions->subMachine = $parseOptions->machineType;
            $parseOptions->caseSensitive = false;
            $parseOptions->lineEnding = 0x0D;
            $parseOptions->outputFormat = "APPLE2";
            if($parseOptions->outputFilename == DEFAULT_OUTPUT)
                $parseOptions->outputFilename = "out.bas";
            break;

        case "MSX1" :
        case "MSX2" :
            $parseOptions->subMachine = $parseOptions->machineType;
            $parseOptions->caseSensitive = false;
            $parseOptions->lineEnding = 0x0D;
            $parseOptions->outputFormat = "MSX";
            if($parseOptions->outputFilename == DEFAULT_OUTPUT)
                $parseOptions->outputFilename = DEFAULT_OUTPUT_MSX;
            break;

        case "ORIC1" :
        case "ATMOS" :
            $parseOptions->subMachine = $parseOptions->machineType;
            $parseOptions->caseSensitive = false;
            $parseOptions->lineEnding = 0x00;
            if($parseOptions->outputFormat === "TAP")
                $parseOptions->outputFormat = "ORIC";
            break;

        case "ATARIBASICA" :
        case "ATARIBASICB" :
        case "ATARIBASICC" :
        case "ATARI400" :
        case "ATARI800" :
        case "ATARI600XL" :
        case "ATARI800XL" :
        case "ATARI800XLB" :
        case "ATARI800XLC" :
        case "ATARI65XE" :
        case "ATARI130XE" :
        case "ATARI800XE" :
        case "ATARIXEGS" :
            $parseOptions->subMachine = $parseOptions->machineType;
            $parseOptions->caseSensitive = false;
            $parseOptions->lineEnding = 0x0D;
            $parseOptions->outputFormat = "ATARI";
            if($parseOptions->outputFilename == DEFAULT_OUTPUT)
                $parseOptions->outputFilename = DEFAULT_OUTPUT_ATARI;
            break;

        case "CPC464" :
        case "CPC664" :
        case "CPC6128" :
            $parseOptions->subMachine = $parseOptions->machineType;
            $parseOptions->caseSensitive = false;
            $parseOptions->lineEnding = 0x00;
            if($parseOptions->outputFormat == "TAP")
                $parseOptions->outputFormat = "CPC";
            elseif($parseOptions->outputFormat != "RAW")
                Error("Choose CPC AMSDOS .BAS, raw (-r), DSK (-dsk), cassette CDT (-cdt) or WAV (-w) output.");
            if($parseOptions->outputFilename == DEFAULT_OUTPUT)
                $parseOptions->outputFilename = DEFAULT_OUTPUT_CPC;
            break;

        case "NEXT" :
            initNextArrays($keywordArray, $characterArray, $controlCodeArray, $controlCodeValues);
            $parseOptions->subMachine = "SPECTRUM";
            $parseOptions->caseSensitive = true;
            $parseOptions->lineEnding = 0x0D;
            if($parseOptions->outputNextTap)
            {
                $parseOptions->outputFormat = "TAP";
                $parseOptions->outputFilename = changeExtension(
                    $parseOptions->outputFilename == DEFAULT_OUTPUT
                        ? DEFAULT_OUTPUT_NEXT
                        : $parseOptions->outputFilename,
                    "tap"
                );
            }
            else
            {
                if($parseOptions->outputFilename == DEFAULT_OUTPUT)
                    $parseOptions->outputFilename = DEFAULT_OUTPUT_NEXT;
                $parseOptions->outputFormat = "DOS";
            }
            break;

        case "SAM" :
            $parseOptions->subMachine = "SAM";
            $parseOptions->caseSensitive = false;
            $parseOptions->lineEnding = 0x0D;
            $parseOptions->outputFormat = "SAM";
            break;

        case "TRS80" :
            $parseOptions->subMachine = "TRS80";
            $parseOptions->caseSensitive = false;
            $parseOptions->lineEnding = 0x0D;
            $parseOptions->outputFormat = "TRS80";
            if($parseOptions->outputFilename == DEFAULT_OUTPUT)
                $parseOptions->outputFilename = DEFAULT_OUTPUT_TRS80;
            break;

        case "COCO1" :
        case "COCO2" :
        case "DRAGON32" :
        case "DRAGON64" :
            $parseOptions->subMachine = $parseOptions->machineType;
            $parseOptions->caseSensitive = false;
            $parseOptions->lineEnding = 0x0D;
            $parseOptions->outputFormat = "COCODRAGON";
            if($parseOptions->outputFilename == DEFAULT_OUTPUT)
                $parseOptions->outputFilename = DEFAULT_OUTPUT_COCODRAGON;
            break;

            default :
                Error("Invalid machine type specified: Valid machines are SPECTRUM, SPECTRUM16K, LAMBDA1, LAMBDA2, ZX80, ZX81, TIMEX, PLUS3, NEXT, SAM, TRS80, COCO1, COCO2, DRAGON32, DRAGON64, NF300, C64, VIC20, PET, CBM, PLUS4, C128, BBCMODELA, BBCMICRO, BBCMASTER, ELECTRON, CPC464, CPC664, CPC6128, MSX1, MSX2, ATARIBASICA, ATARIBASICB, ATARIBASICC, ATARI400, ATARI800, ATARI600XL, ATARI800XLB, ATARI800XLC, ATARI65XE, ATARI130XE, ATARI800XE, ATARIXEGS, ACORNATOM, ORIC1, ATMOS, APPLE1, APPLE2, APPLE2PLUS, APPLE2E, APPLE2C, APPLE2GS");
        }
}

function checkOutputFile(&$parseOptions)
{
    $Extension = strrpos($parseOptions->outputFilename,".");
    if($Extension===false)
    {
        Warning("Output file name ".$parseOptions->outputFilename." has no extension. Suitable extension being added.");
        switch ($parseOptions->machineType)
        {
            case "SPECTRUM" :
            case "SPECTRUM16K" :
            case "TIMEX" :
                $parseOptions->outputFilename=$parseOptions->outputFilename.".TAP";
                break;
            case "PLUS3" :
                break;
            case "NEXT" :
                $parseOptions->outputFilename=$parseOptions->outputFilename.".BAS";
                break;
            case "SAM" :
                $parseOptions->outputFilename=$parseOptions->outputFilename.".TAP";
                break;
            case "TRS80" :
                $parseOptions->outputFilename=$parseOptions->outputFilename.".CAS";
                break;
            case "ZX81" :
            case "NF300" :
            case "LAMBDA1" :
            case "LAMBDA2" :
                $parseOptions->outputFilename=$parseOptions->outputFilename.".P";
                break;
            case "ZX80" :
                $parseOptions->outputFilename=$parseOptions->outputFilename.".O";
                break;
            case "C64" :
            case "VIC20" :
            case "PET" :
            case "CBM" :
            case "PLUS4" :
            case "C128" :
                $parseOptions->outputFilename=$parseOptions->outputFilename.".PRG";
                break;
            case "COCO1" :
            case "COCO2" :
            case "DRAGON32" :
            case "DRAGON64" :
                $parseOptions->outputFilename=$parseOptions->outputFilename.".CAS";
                break;
            case "BBCMODELA" :
            case "BBCMICRO" :
            case "BBCMASTER" :
            case "ELECTRON" :
                $parseOptions->outputFilename=$parseOptions->outputFilename.".BBC";
                break;
            case "ACORNATOM" :
                $parseOptions->outputFilename=$parseOptions->outputFilename.".BIN";
                break;
            case "APPLE1" :
            case "APPLE2" :
            case "APPLE2PLUS" :
            case "APPLE2E" :
            case "APPLE2C" :
            case "APPLE2GS" :
                $parseOptions->outputFilename=$parseOptions->outputFilename.".BAS";
                break;
            case "ORIC1" :
            case "ATMOS" :
                $parseOptions->outputFilename=$parseOptions->outputFilename.".TAP";
                break;
            case "CPC464" :
            case "CPC664" :
            case "CPC6128" :
                $parseOptions->outputFilename=$parseOptions->outputFilename.".BAS";
                break;
            case "MSX1" :
            case "MSX2" :
                $parseOptions->outputFilename=$parseOptions->outputFilename.".BAS";
                break;
            case "ATARIBASICA" :
            case "ATARIBASICB" :
            case "ATARIBASICC" :
            case "ATARI400" :
            case "ATARI800" :
            case "ATARI600XL" :
            case "ATARI800XL" :
            case "ATARI800XLB" :
            case "ATARI800XLC" :
            case "ATARI65XE" :
            case "ATARI130XE" :
            case "ATARI800XE" :
            case "ATARIXEGS" :
                $parseOptions->outputFilename=$parseOptions->outputFilename.".BAS";
                break;
            default:
                Warning("Machine type unknown adding TAP extension");
                $parseOptions->outputFilename=$parseOptions->outputFilename.".TAP";
                break;
        }
    }
    else
    {
        $Extension = strtoupper(substr($parseOptions->outputFilename,$Extension+1));
        switch (strtoupper($Extension))
        {
            case "TAP":
                if(($parseOptions->machineType !== "SPECTRUM") and ($parseOptions->machineType !== "SPECTRUM16K") and ($parseOptions->machineType !== "TIMEX") and ($parseOptions->machineType !== "PLUS3") and ($parseOptions->machineType !== "NEXT") and !isSamMachine($parseOptions->machineType) && !isOricMachine($parseOptions->machineType))
                    Warning("Unusal file extension ".$Extension." given for machine type ".$parseOptions->machineType.". Trusting you know best.");
                break;
            case "TZX":
                if($parseOptions->machineType !== "SPECTRUM" and $parseOptions->machineType !== "SPECTRUM16K" and $parseOptions->machineType !== "TIMEX")
                    Warning("Unusal file extension ".$Extension." given for machine type ".$parseOptions->machineType.". Trusting you know best.");
                break;
            case "P":
                if($parseOptions->subMachine != "ZX81")
                    Warning("Unusal file extension ".$Extension." given for machine type ".$parseOptions->machineType.". Trusting you know best.");
                break;
            case "D64":
                if($parseOptions->machineType !== "C64" || !$parseOptions->outputD64)
                    Warning("Unusal file extension ".$Extension." given for machine type ".$parseOptions->machineType.". Use -d on the C64 to make a disk image.");
                break;
            case "DSK":
                if(!isApple2Machine($parseOptions->machineType) && !isSamMachine($parseOptions->machineType)
                    && (!isCpcMachine($parseOptions->machineType) || !$parseOptions->outputDsk))
                    Warning("Use -dsk with a CPC machine to make a DSK disk image.");
                break;
            case "PO":
                if($parseOptions->machineType !== "APPLE2GS")
                    Warning("ProDOS-order disk images are only supported for the Apple IIgs Applesoft profile.");
                break;
            case "CDT":
                if(!isCpcMachine($parseOptions->machineType) || !$parseOptions->outputCdt)
                    Warning("Use -cdt with a CPC machine to make a CDT cassette image.");
                break;
            case "PRG":
                if(!isCommodoreMachine($parseOptions->machineType))
                    Warning("Unusal file extension ".$Extension." given for machine type ".$parseOptions->machineType.". Trusting you know best.");
                break;
            case "BBC":
            case "TOK":
                if(!isBbcMachine($parseOptions->machineType))
                    Warning("Unusal file extension ".$Extension." given for machine type ".$parseOptions->machineType.". Trusting you know best.");
                break;
            case "UEF":
                if(!isBbcMachine($parseOptions->machineType) && !isAcornAtomMachine($parseOptions->machineType))
                    Warning("Unusal file extension ".$Extension." given for machine type ".$parseOptions->machineType.". Trusting you know best.");
                break;
            case "BIN":
                if(!isAcornAtomMachine($parseOptions->machineType))
                    Warning("Unusal file extension ".$Extension." given for machine type ".$parseOptions->machineType.". Trusting you know best.");
                break;
            case "BAS":
                if(!isCpcMachine($parseOptions->machineType) && !isMsxMachine($parseOptions->machineType)
                    && !isAtariMachine($parseOptions->machineType) && !isApple1Machine($parseOptions->machineType)
                    && !isApple2Machine($parseOptions->machineType) && $parseOptions->machineType !== "NEXT"
                    && !isTrs80Machine($parseOptions->machineType) && !isCocoDragonMachine($parseOptions->machineType))
                    Warning("Unusal file extension ".$Extension." given for machine type ".$parseOptions->machineType.". Trusting you know best.");
                break;
            case "CAS":
                if(!isMsxMachine($parseOptions->machineType) && !isAtariMachine($parseOptions->machineType)
                    && !isTrs80Machine($parseOptions->machineType) && !isCocoDragonMachine($parseOptions->machineType))
                    Warning("Unusual file extension ".$Extension." given for machine type ".$parseOptions->machineType.". Use an MSX, Atari, CoCo, Dragon, or TRS-80 profile for a CAS cassette image.");
                break;
            case "WAV":
                if(!$parseOptions->outputWav && !isApple1Machine($parseOptions->machineType)
                    && !isApple2Machine($parseOptions->machineType) && !isTrs80Machine($parseOptions->machineType)
                    && !isCocoDragonMachine($parseOptions->machineType))
                    Warning("Unusal file extension ".$Extension." given for machine type ".$parseOptions->machineType.". Use -w to make a WAV recording.");
                break;
            case "O":
                if($parseOptions->machineType !== "ZX80")
                    Warning("Unusal file extension ".$Extension." given for machine type ".$parseOptions->machineType.". Trusting you know best.");
                break;
            default:
                Warning("Unusal file extension ".$Extension." given for machine type ".$parseOptions->machineType.". Trusting you know best.");
                break;
        }
    }
}

function initSpectrumArrays(&$keywordArray, &$characterArray, &$controlCodeArray, &$controlCodeValues)
{
    $keywordArray = array(

        "RND"=>165,
        "INKEY$"=>166,
        "PI"=>167,
        "FN"=>168,
        "POINT"=>169,
        "SCREEN$"=>170,
        "ATTR"=>171,
        "AT"=>172,
        "TAB"=>173,
        "VAL$"=>174,
        "CODE"=>175,
        "VAL"=>176,
        "LEN"=>177,
        "SIN"=>178,
        "COS"=>179,
        "TAN"=>180,
        "ASN"=>181,
        "ACS"=>182,
        "ATN"=>183,
        "LN"=>184,
        "EXP"=>185,
        "INT"=>186,
        "SQR"=>187,
        "SGN"=>188,
        "ABS"=>189,
        "PEEK"=>190,
        "IN"=>191,
        "USR"=>192,
        "STR$"=>193,
        "CHR$"=>194,
        "NOT"=>195,
        "BIN"=>196,
        "OR"=>197,
        "AND"=>198,
        "LINE"=>202,
        "THEN"=>203,
        "TO"=>204,
        "STEP"=>205,
        "DEF FN"=>206,
        "CAT"=>207,
        "FORMAT"=>208,
        "MOVE"=>209,
        "ERASE"=>210,
        "OPEN #"=>211,
        "CLOSE #"=>212,
        "MERGE"=>213,
        "VERIFY"=>214,
        "BEEP"=>215,
        "CIRCLE"=>216,
        "INK"=>217,
        "PAPER"=>218,
        "FLASH"=>219,
        "BRIGHT"=>220,
        "INVERSE"=>221,
        "OVER"=>222,
        "OUT"=>223,
        "LPRINT"=>224,
        "LLIST"=>225,
        "STOP"=>226,
        "READ"=>227,
        "DATA"=>228,
        "RESTORE"=>229,
        "NEW"=>230,
        "BORDER"=>231,
        "CONTINUE"=>232,
        "DIM"=>233,
        "REM"=>234,
        "FOR"=>235,
        "GO TO"=>236,
        "GOTO"=>236,
        "GO SUB"=>237,
        "GOSUB"=>237,
        "INPUT"=>238,
        "LOAD"=>239,
        "LIST"=>240,
        "LET"=>241,
        "PAUSE"=>242,
        "NEXT"=>243,
        "POKE"=>244,
        "PRINT"=>245,
        "PLOT"=>246,
        "RUN"=>247,
        "SAVE"=>248,
        "RANDOMIZE"=>249,
        "RANDOMISE"=>249,
        "IF"=>250,
        "CLS"=>251,
        "DRAW"=>252,
        "CLEAR"=>253,
        "RETURN"=>254,
        "COPY"=>255
        );

        $controlCodeArray = array(
            "COMMA"=>6,
            "EDIT"=>7,
            "LEFT"=>8,
            "RIGHT"=>9,
            "DOWN"=>10,
            "UP"=>11,
            "BKSPC"=>12,
            "ENT"=>13,
            "NUMBER"=>14,
            "INK"=>16,
            "BLK"=>16,
            "WHT"=>16,
            "RED"=>16,
            "MAG"=>16,
            "GRN"=>16,
            "CYN"=>16,
            "YEL"=>16,
            "BLU"=>16,
            "PAPER"=>17,
            "PBLK"=>17,
            "PWHT"=>17,
            "PRED"=>17,
            "PMAG"=>17,
            "PGRN"=>17,
            "PCYN"=>17,
            "PYEL"=>17,
            "PBLU"=>17,
            "FLASH"=>18,
            "BRIGHT"=>19,
            "INVERSE"=>20,
            "OVER"=>21,
            "OVRON"=>21,
            "OVROFF"=>21,
            "AT"=>22,
            "TAB"=>23);

        $controlCodeValues = array(

            "BLK"=>0,
            "WHT"=>7,
            "RED"=>2,
            "MAG"=>3,
            "GRN"=>4,
            "CYN"=>5,
            "YEL"=>6,
            "BLU"=>1,
            "ON"=>1,
            "OFF"=>0
        );

        $characterArray = array(
            "SPACE"=>32,
            " "=>32,
            "!"=>33,
            "\""=>34,
            "#"=>35,
            "$"=>36,
            "%"=>37,
            "&"=>38,
            "'"=>39,
            "("=>40,
            ")"=>41,
            "*"=>42,
            "+"=>43,
            ","=>44,
            "-"=>45,
            "."=>46,
            "/"=>47,
            "0"=>48,
            "1"=>49,
            "2"=>50,
            "3"=>51,
            "4"=>52,
            "5"=>53,
            "6"=>54,
            "7"=>55,
            "8"=>56,
            "9"=>57,
            ":"=>58,
            ";"=>59,
            "<"=>60,
            "="=>61,
            ">"=>62,
            "?"=>63,
            "@"=>64,
            "A"=>65,
            "B"=>66,
            "C"=>67,
            "D"=>68,
            "E"=>69,
            "F"=>70,
            "G"=>71,
            "H"=>72,
            "I"=>73,
            "J"=>74,
            "K"=>75,
            "L"=>76,
            "M"=>77,
            "N"=>78,
            "O"=>79,
            "P"=>80,
            "Q"=>81,
            "R"=>82,
            "S"=>83,
            "T"=>84,
            "U"=>85,
            "V"=>86,
            "W"=>87,
            "X"=>88,
            "Y"=>89,
            "Z"=>90,
            "["=>91,
            "¡"=>91,
            "\\"=>92,
            "Ñ"=>92,
            "]"=>93,
            "¿"=>93,
            "^"=>94,
            "_"=>95,
            "£"=>96,
            "€"=>96,
            "a"=>97,
            "b"=>98,
            "c"=>99,
            "d"=>100,
            "e"=>101,
            "f"=>102,
            "g"=>103,
            "h"=>104,
            "i"=>105,
            "j"=>106,
            "k"=>107,
            "l"=>108,
            "m"=>109,
            "n"=>110,
            "o"=>111,
            "p"=>112,
            "q"=>113,
            "r"=>114,
            "s"=>115,
            "t"=>116,
            "u"=>117,
            "v"=>118,
            "w"=>119,
            "x"=>120,
            "y"=>121,
            "z"=>122,
            "{"=>123,
            "|"=>124,
            "ñ"=>124,
            "}"=>125,
            "~"=>126,
            "©"=>127,
            "BLANKBLANK"=>128,
            "BLANK'"=>129,
            "'BLANK"=>130,
            "''"=>131,
            "BLANK."=>132,
            "BLANK:"=>133,
            "'."=>134,
            "':"=>135,
            ".BLANK"=>136,
            ".'"=>137,
            ":BLANK"=>138,
            ":'"=>139,
            ".."=>140,
            ".:"=>141,
            ":."=>142,
            "::"=>143,
            "(a)"=>144,
            "(b)"=>145,
            "(c)"=>146,
            "(d)"=>147,
            "(e)"=>148,
            "(f)"=>149,
            "(g)"=>150,
            "(h)"=>151,
            "(i)"=>152,
            "(j)"=>153,
            "(k)"=>154,
            "(l)"=>155,
            "(m)"=>156,
            "(n)"=>157,
            "(o)"=>158,
            "(p)"=>159,
            "(q)"=>160,
            "(r)"=>161,
            "(s)"=>162,
            "(t)"=>163,
            "(u)"=>164,
            "<="=>199,
            ">="=>200,
            "<>"=>201);

}

function initTimexArrays(&$keywordArray, &$characterArray, &$controlCodeArray, &$controlCodeValues)
{
    //Call Spectrum setup and then replace the few keywords that are different
    initSpectrumArrays($keywordArray, $characterArray, $controlCodeArray, $controlCodeValues);
    unset($characterArray["{"]);
    unset($characterArray["|"]);
    unset($characterArray["}"]);
    unset($characterArray["~"]);
    unset($characterArray["©"]);
    $keywordArray += ["ON ERR" => 123, "STICK" => 124, "SOUND" => 125, "FREE" => 126, "RESET" => 127];
}

function initLambdaArrays(&$keywordArray, &$characterArray, &$controlCodeArray, &$controlCodeValues)
{
    $characterArray = array(
        "BLANKBLANK"=>0,
        " "=>0,
        "'BLANK"=>1,
        "BLANK'"=>2,
        "''"=>3,
        ".BLANK"=>4,
        ":BLANK"=>5,
        ".'"=>6,
        ":'"=>7,
        "!:"=>8, //Car
        ":>"=>9, //Triangle top left
        "<:"=>10, //Triangle bottom right
        "\""=>11,
        "]["=>12, //Spider
        "$"=>13,
        ")("=>14, //Butterfly
        "##"=>15, //Ghost
        "("=>16,
        ")"=>17,
        ">"=>18,
        "<"=>19,
        "="=>20,
        "+"=>21,
        "-"=>22,
        "*"=>23,
        "/"=>24,
        ";"=>25,
        ","=>26,
        "."=>27,
        "0"=>28,
        "1"=>29,
        "2"=>30,
        "3"=>31,
        "4"=>32,
        "5"=>33,
        "6"=>34,
        "7"=>35,
        "8"=>36,
        "9"=>37,
        "A"=>38,
        "a"=>38,
        "B"=>39,
        "b"=>39,
        "C"=>40,
        "c"=>40,
        "D"=>41,
        "d"=>41,
        "E"=>42,
        "e"=>42,
        "F"=>43,
        "f"=>43,
        "G"=>44,
        "g"=>44,
        "H"=>45,
        "h"=>45,
        "I"=>46,
        "i"=>46,
        "J"=>47,
        "j"=>47,
        "K"=>48,
        "k"=>48,
        "L"=>49,
        "l"=>49,
        "M"=>50,
        "m"=>50,
        "N"=>51,
        "n"=>51,
        "O"=>52,
        "o"=>52,
        "P"=>53,
        "p"=>53,
        "Q"=>54,
        "q"=>54,
        "R"=>55,
        "r"=>55,
        "S"=>56,
        "s"=>56,
        "T"=>57,
        "t"=>57,
        "U"=>58,
        "u"=>58,
        "V"=>59,
        "v"=>59,
        "W"=>60,
        "w"=>60,
        "X"=>61,
        "x"=>61,
        "Y"=>62,
        "y"=>62,
        "Z"=>63,
        "z"=>63,
        "UP"=>112,
        "DOWN"=>113,
        "LEFT"=>114,
        "RIGHT"=>115,
        "GRAPHICS"=>116,
        "EDIT"=>117,
        "ENTER"=>118,
        "DELETE"=>119,
        "L MODE"=>120,
        "BREAK"=>121,
        "LINE NO"=>121,
        "NUMBER"=>126,
        "CURSOR"=>127,
        "::"=>128,
        "% "=>128,
        ".:"=>129,
        ":."=>130,
        ".."=>131,
        "':"=>132,
        "BLANK:"=>133,
        "'."=>134,
        "BLANK."=>135,
        ":!"=>136, //Car inverse
        ">:"=>137, //Triangle bottom right
        ":<"=>138, //Triangle bottom left
        "%\""=>139,
        "[]"=>140, //Spider inverse
        "#$"=>141,
        "()"=>142, //Butterfly inverse
        "@@"=>143, //Ghost inverse
        "%("=>144,
        "%)"=>145,
        "%>"=>146,
        "%<"=>147,
        "%="=>148,
        "%+"=>149,
        "%-"=>150,
        "%*"=>151,
        "%/"=>152,
        "%;"=>153,
        "%,"=>154,
        "%."=>155,
        "%0"=>156,
        "%1"=>157,
        "%2"=>158,
        "%3"=>159,
        "%4"=>160,
        "%5"=>161,
        "%6"=>162,
        "%7"=>163,
        "%8"=>164,
        "%9"=>165,
        "%A"=>166,
        "%a"=>166,
        "%B"=>167,
        "%b"=>167,
        "%C"=>168,
        "%c"=>168,
        "%D"=>169,
        "%d"=>169,
        "%E"=>170,
        "%e"=>170,
        "%F"=>171,
        "%f"=>171,
        "%G"=>172,
        "%g"=>172,
        "%H"=>173,
        "%h"=>173,
        "%I"=>174,
        "%i"=>174,
        "%J"=>175,
        "%j"=>175,
        "%K"=>176,
        "%k"=>176,
        "%L"=>177,
        "%l"=>177,
        "%M"=>178,
        "%m"=>178,
        "%N"=>179,
        "%n"=>179,
        "%O"=>180,
        "%o"=>180,
        "%P"=>181,
        "%p"=>181,
        "%Q"=>182,
        "%q"=>182,
        "%R"=>183,
        "%r"=>183,
        "%S"=>184,
        "%s"=>184,
        "%T"=>185,
        "%t"=>185,
        "%U"=>186,
        "%u"=>186,
        "%V"=>187,
        "%v"=>187,
        "%W"=>188,
        "%w"=>188,
        "%X"=>189,
        "%x"=>189,
        "%Y"=>190,
        "%y"=>190,
        "%Z"=>191,
        "%z"=>191,
        "**"=>214,
        "<="=>217,
        ">="=>218,
        "<>"=>219
    );
    $keywordArray = array(



        "THEN"=>64,
        "TO"=>65,
        "STEP"=>66,
        "RND"=>67,
        "INKEY$"=>68,
        "PI"=>69,
        "CODE"=>192,
        "VAL"=>193,
        "LEN"=>194,
        "SIN"=>195,
        "COS"=>196,
        "TAN"=>197,
        "ASN"=>198,
        "ACS"=>199,
        "ATN"=>200,
        "LOG"=>201,
        "EXP"=>202,
        "INT"=>203,
        "SQR"=>204,
        "SGN"=>205,
        "ABS"=>206,
        "PEEK"=>207,
        "USR"=>208,
        "STR$"=>209,
        "CHR$"=>210,
        "NOT"=>211,
        "AT"=>212,
        "TAB"=>213,
        "OR"=>215,
        "AND"=>216,
        "TEMPO"=>220,
        "MUSIC"=>221,
        "SOUND"=>222,
        "BEEP"=>223,
        "NOBEEP"=>224,
        "LPRINT"=>225,
        "LLIST"=>226,
        "STOP"=>227,
        "SLOW"=>228,
        "FAST"=>229,
        "NEW"=>230,
        "SCROLL"=>231,
        "CONT"=>232,
        "DIM"=>233,
        "REM"=>234,
        "FOR"=>235,
        "GOTO"=>236,
        "GOSUB"=>237,
        "INPUT"=>238,
        "LOAD"=>239,
        "LIST"=>240,
        "LET"=>241,
        "PAUSE"=>242,
        "NEXT"=>243,
        "POKE"=>244,
        "PRINT"=>245,
        "PLOT"=>246,
        "RUN"=>247,
        "SAVE"=>248,
        "RAND"=>249,
        "IF"=>250,
        "CLS"=>251,
        "UNPLOT"=>252,
        "CLEAR"=>253,
        "RETURN"=>254,
        "COPY"=>255,
    );
}
function initLambda2Arrays(&$keywordArray, &$characterArray, &$controlCodeArray, &$controlCodeValues)
{
    //Call Lambda setup and then replace the few keywords that are different
    initLambdaArrays($keywordArray, $characterArray, $controlCodeArray, $controlCodeValues);
    $keywordArray += ["INK" => 70, "PAPER" => 71, "BORDER" => 72];
}

function initNF300Arrays(&$keywordArray, &$characterArray, &$controlCodeArray, &$controlCodeValues)
{
    //Call Lambda2 setup and then replace the few keywords that are different
    initLambda2Arrays($keywordArray, $characterArray, $controlCodeArray, $controlCodeValues);
    $keywordArray += ["READ" => 73, "DATA" => 74, "RESTORE" => 75];
}

function initZX81Arrays(&$keywordArray, &$characterArray, &$controlCodeArray, &$controlCodeValues)
{
    $characterArray = array(
        "BLANKBLANK"=>0,
        " "=>0,
        "'BLANK"=>1,
        "BLANK'"=>2,
        "''"=>3,
        ".BLANK"=>4,
        ":BLANK"=>5,
        ".'"=>6,
        ":'"=>7,
        "##"=>8, //Pixel block
        "~~"=>9, //Pixel top block
        ",,"=>10, //Pixel bottom block
        "\""=>11,
        "£"=>12,
        "$"=>13,
        ":"=>14,
        "?"=>15,
        "("=>16,
        ")"=>17,
        ">"=>18,
        "<"=>19,
        "="=>20,
        "+"=>21,
        "-"=>22,
        "*"=>23,
        "/"=>24,
        ";"=>25,
        ","=>26,
        "."=>27,
        "0"=>28,
        "1"=>29,
        "2"=>30,
        "3"=>31,
        "4"=>32,
        "5"=>33,
        "6"=>34,
        "7"=>35,
        "8"=>36,
        "9"=>37,
        "A"=>38,
        "a"=>38,
        "B"=>39,
        "b"=>39,
        "C"=>40,
        "c"=>40,
        "D"=>41,
        "d"=>41,
        "E"=>42,
        "e"=>42,
        "F"=>43,
        "f"=>43,
        "G"=>44,
        "g"=>44,
        "H"=>45,
        "h"=>45,
        "I"=>46,
        "i"=>46,
        "J"=>47,
        "j"=>47,
        "K"=>48,
        "k"=>48,
        "L"=>49,
        "l"=>49,
        "M"=>50,
        "m"=>50,
        "N"=>51,
        "n"=>51,
        "O"=>52,
        "o"=>52,
        "P"=>53,
        "p"=>53,
        "Q"=>54,
        "q"=>54,
        "R"=>55,
        "r"=>55,
        "S"=>56,
        "s"=>56,
        "T"=>57,
        "t"=>57,
        "U"=>58,
        "u"=>58,
        "V"=>59,
        "v"=>59,
        "W"=>60,
        "w"=>60,
        "X"=>61,
        "x"=>61,
        "Y"=>62,
        "y"=>62,
        "Z"=>63,
        "z"=>63,
        "UP"=>112,
        "DOWN"=>113,
        "LEFT"=>114,
        "RIGHT"=>115,
        "GRAPHICS"=>116,
        "EDIT"=>117,
        "NEWLINE"=>118,
        "RUBOUT"=>119,
        "K/L MODE"=>120,
        "FUNCTION"=>121,
        "NUMBER"=>126,
        "CURSOR"=>127,
        "::"=>128,
        "% "=>128,
        ".:"=>129,
        ":."=>130,
        ".."=>131,
        "':"=>132,
        "BLANK:"=>133,
        "'."=>134,
        "BLANK."=>135,
        "@@"=>136, //Inverse pixel block
        "!!"=>137, //Inverse pixel top
        "::"=>138, //Inverse pixel bottom
        "%\""=>139,
        "%£"=>140,
        "%$"=>141,
        "%:"=>142,
        "%?"=>143,
        "%("=>144,
        "%)"=>145,
        "%>"=>146,
        "%<"=>147,
        "%="=>148,
        "%+"=>149,
        "%-"=>150,
        "%*"=>151,
        "%/"=>152,
        "%;"=>153,
        "%,"=>154,
        "%."=>155,
        "%0"=>156,
        "%1"=>157,
        "%2"=>158,
        "%3"=>159,
        "%4"=>160,
        "%5"=>161,
        "%6"=>162,
        "%7"=>163,
        "%8"=>164,
        "%9"=>165,
        "%A"=>166,
        "%a"=>166,
        "%B"=>167,
        "%b"=>167,
        "%C"=>168,
        "%c"=>168,
        "%D"=>169,
        "%d"=>169,
        "%E"=>170,
        "%e"=>170,
        "%F"=>171,
        "%f"=>171,
        "%G"=>172,
        "%g"=>172,
        "%H"=>173,
        "%h"=>173,
        "%I"=>174,
        "%i"=>174,
        "%J"=>175,
        "%j"=>175,
        "%K"=>176,
        "%k"=>176,
        "%L"=>177,
        "%l"=>177,
        "%M"=>178,
        "%m"=>178,
        "%N"=>179,
        "%n"=>179,
        "%O"=>180,
        "%o"=>180,
        "%P"=>181,
        "%p"=>181,
        "%Q"=>182,
        "%q"=>182,
        "%R"=>183,
        "%r"=>183,
        "%S"=>184,
        "%s"=>184,
        "%T"=>185,
        "%t"=>185,
        "%U"=>186,
        "%u"=>186,
        "%V"=>187,
        "%v"=>187,
        "%W"=>188,
        "%w"=>188,
        "%X"=>189,
        "%x"=>189,
        "%Y"=>190,
        "%y"=>190,
        "%Z"=>191,
        "%z"=>191,
        "(A)"=>192,
        "**"=>216,
        "<="=>219,
        ">="=>220,
        "<>"=>221
    );
    $keywordArray = array(



        "RND"=>64,
        "INKEY$"=>65,
        "PI"=>66,
        "AT"=>193,
        "TAB"=>194,
        "CODE"=>196,
        "VAL"=>197,
        "LEN"=>198,
        "SIN"=>199,
        "COS"=>200,
        "TAN"=>201,
        "ASN"=>202,
        "ACS"=>203,
        "ATN"=>204,
        "LN"=>205,
        "EXP"=>206,
        "INT"=>207,
        "SQR"=>208,
        "SQN"=>209,
        "ABS"=>210,
        "PEEK"=>211,
        "USR"=>212,
        "STR$"=>213,
        "CHR$"=>214,
        "NOT"=>215,
        "OR"=>217,
        "AND"=>218,
        "THEN"=>222,
        "TO"=>223,
        "STEP"=>224,
        "LPRINT"=>225,
        "LLIST"=>226,
        "STOP"=>227,
        "SLOW"=>228,
        "FAST"=>229,
        "NEW"=>230,
        "SCROLL"=>231,
        "CONT"=>232,
        "DIM"=>233,
        "REM"=>234,
        "FOR"=>235,
        "GOTO"=>236,
        "GOSUB"=>237,
        "INPUT"=>238,
        "LOAD"=>239,
        "LIST"=>240,
        "LET"=>241,
        "PAUSE"=>242,
        "NEXT"=>243,
        "POKE"=>244,
        "PRINT"=>245,
        "PLOT"=>246,
        "RUN"=>247,
        "SAVE"=>248,
        "RAND"=>249,
        "IF"=>250,
        "CLS"=>251,
        "UNPLOT"=>252,
        "CLEAR"=>253,
        "RETURN"=>254,
        "COPY"=>255,
    );
}

function initZX80Arrays(&$keywordArray, &$characterArray, &$controlCodeArray, &$controlCodeValues)
{
    $characterArray = array(
        "BLANKBLANK"=>0,
        " "=>0,
        "\""=>1,
        "BLANK:"=>2,
        ".."=>3,
        "'BLANK"=>4,
        "BLANK'"=>5,
        ".BLANK"=>6,
        "BLANK."=>7,
        ".'"=>8,
        "##"=>9, //Pixel Block
        "~~"=>10, //Pixel Top
        ",,"=>11, //Pixel Bottom
        "£"=>12,
        "$"=>13,
        ":"=>14,
        "?"=>15,
        "("=>16,
        ")"=>17,
        "-"=>18,
        "+"=>19,
        "*"=>20,
        "/"=>21,
        "="=>22,
        ">"=>23,
        "<"=>24,
        ";"=>25,
        ","=>26,
        "."=>27,
        "0"=>28,
        "1"=>29,
        "2"=>30,
        "3"=>31,
        "4"=>32,
        "5"=>33,
        "6"=>34,
        "7"=>35,
        "8"=>36,
        "9"=>37,
        "A"=>38,
        "a"=>38,
        "B"=>39,
        "b"=>39,
        "C"=>40,
        "c"=>40,
        "D"=>41,
        "d"=>41,
        "E"=>42,
        "e"=>42,
        "F"=>43,
        "f"=>43,
        "G"=>44,
        "g"=>44,
        "H"=>45,
        "h"=>45,
        "I"=>46,
        "i"=>46,
        "J"=>47,
        "j"=>47,
        "K"=>48,
        "k"=>48,
        "L"=>49,
        "l"=>49,
        "M"=>50,
        "m"=>50,
        "N"=>51,
        "n"=>51,
        "O"=>52,
        "o"=>52,
        "P"=>53,
        "p"=>53,
        "Q"=>54,
        "q"=>54,
        "R"=>55,
        "r"=>55,
        "S"=>56,
        "s"=>56,
        "T"=>57,
        "t"=>57,
        "U"=>58,
        "u"=>58,
        "V"=>59,
        "v"=>59,
        "W"=>60,
        "w"=>60,
        "X"=>61,
        "x"=>61,
        "Y"=>62,
        "y"=>62,
        "Z"=>63,
        "z"=>63,
        "UP"=>112,
        "DOWN"=>113,
        "LEFT"=>114,
        "RIGHT"=>115,
        "GRAPHICS"=>116,
        "EDIT"=>117,
        "NEL"=>118,
        "RUBOUT"=>119,
        "NUMBER"=>126,
        "CURSOR"=>127,
        "% "=>128,
        "%\""=>129,
        "BLANK:"=>130,
        "''"=>131,
        ".:"=>132,
        ":."=>133,
        "':"=>134,
        ":'"=>135,
        "'."=>136,
        "@@"=>137, //Inverse pixel block
        "!!"=>138, //Inverse pixel top
        ";;"=>139, //Inverse pixel bottom
        "%£"=>140,
        "%$"=>141,
        "%:"=>142,
        "%?"=>143,
        "%("=>144,
        "%)"=>145,
        "%-"=>146,
        "%+"=>147,
        "%*"=>148,
        "%/"=>149,
        "%="=>150,
        "%>"=>151,
        "%<"=>152,
        "%;"=>153,
        "%,"=>154,
        "%."=>155,
        "%0"=>156,
        "%1"=>157,
        "%2"=>158,
        "%3"=>159,
        "%4"=>160,
        "%5"=>161,
        "%6"=>162,
        "%7"=>163,
        "%8"=>164,
        "%9"=>165,
        "%A"=>166,
        "%a"=>166,
        "%B"=>167,
        "%b"=>167,
        "%C"=>168,
        "%c"=>168,
        "%D"=>169,
        "%d"=>169,
        "%E"=>170,
        "%e"=>170,
        "%F"=>171,
        "%f"=>171,
        "%G"=>172,
        "%g"=>172,
        "%H"=>173,
        "%h"=>173,
        "%I"=>174,
        "%i"=>174,
        "%J"=>175,
        "%j"=>175,
        "%K"=>176,
        "%k"=>176,
        "%L"=>177,
        "%l"=>177,
        "%M"=>178,
        "%m"=>178,
        "%N"=>179,
        "%n"=>179,
        "%O"=>180,
        "%o"=>180,
        "%P"=>181,
        "%p"=>181,
        "%Q"=>182,
        "%q"=>182,
        "%R"=>183,
        "%r"=>183,
        "%S"=>184,
        "%s"=>184,
        "%T"=>185,
        "%t"=>185,
        "%U"=>186,
        "%u"=>186,
        "%V"=>187,
        "%v"=>187,
        "%W"=>188,
        "%w"=>188,
        "%X"=>189,
        "%x"=>189,
        "%Y"=>190,
        "%y"=>190,
        "%Z"=>191,
        "%z"=>191,
        "(A)"=>212,
        ";"=>215,
        "'"=>216,
        ")"=>217,
        "("=>218,
        "-"=>220,
        "+"=>221,
        "*"=>222,
        "/"=>223,
        "**"=>226,
        "="=>227,
        ">"=>228,
        "<"=>229
    );
    $keywordArray = array(
        "THEN"=>213,
        "TO"=>214,
        "NOT"=>219,
        "AND"=>224,
        "OR"=>225,
        "LIST"=>230,
        "RETURN"=>231,
        "CLS"=>232,
        "DIM"=>233,
        "SAVE"=>234,
        "FOR"=>235,
        "GOTO"=>236,
        "GO TO"=>236,
        "POKE"=>237,
        "INPUT"=>238,
        "RANDOMISE"=>239,
        "RANDOMIZE"=>239,
        "LET"=>240,
        "NEXT"=>243,
        "PRINT"=>244,
        "NEW"=>246,
        "RUN"=>247,
        "STOP"=>248,
        "CONTINUE"=>249,
        "IF"=>250,
        "GOSUB"=>251,
        "GO SUB"=>251,
        "LOAD"=>252,
        "CLEAR"=>253,
        "REM"=>254
    );
}

function initNextArrays(&$keywordArray, &$characterArray, &$controlCodeArray, &$controlCodeValues)
{

    $controlCodeArray = array(
        "PRNTCOMMA"=>6,
        "EDIT"=>7,
        "BKSPC"=>12,
        "ENT"=>13,
        "NUMBER"=>14,
        "INK"=>16,
        "BLK"=>16,
        "WHT"=>16,
        "RED"=>16,
        "MAG"=>16,
        "GRN"=>16,
        "CYN"=>16,
        "YEL"=>16,
        "BLU"=>16,
        "PAPER"=>17,
        "PBLK"=>17,
        "PWHT"=>17,
        "PRED"=>17,
        "PMAG"=>17,
        "PGRN"=>17,
        "PCYN"=>17,
        "PYEL"=>17,
        "PBLU"=>17,
        "FLASH"=>18,
        "BRIGHT"=>19,
        "INVERSE"=>20,
        "OVER"=>21,
        "AT"=>22,
        "TAB"=>23);

    $controlCodeValues = array(

        "BLK"=>0,
        "WHT"=>7,
        "RED"=>2,
        "MAG"=>3,
        "GRN"=>4,
        "CYN"=>5,
        "YEL"=>6,
        "BLU"=>1,
        "ON"=>1,
        "OFF"=>0
    );

    $keywordArray = array(

        "DPEEK"=>138,
        "MOD"=>139,
        "UNTIL"=>142,
        "ERROR"=>143,
        "ON"=>144,
        "DEFPROC"=>145,
        "ENDPROC"=>146,
        "PROC"=>147,
        "LOCAL"=>148,
        "DRIVER"=>149,
        "WHILE"=>150,
        "REPEAT"=>151,
        "ELSE"=>152,
        "REMOUNT"=>153,
        "BANK"=>154,
        "TILE"=>155,
        "LAYER"=>156,
        "PALETTE"=>157,
        "SPRITE"=>158,
        "PWD"=>159,
        "CD"=>160,
        "MKDIR"=>161,
        "RMDIR"=>162,
        "SPECTRUM"=>163,
        "PLAY"=>164,
        "RND"=>165,
        "INKEY$"=>166,
        "PI"=>167,
        "FN"=>168,
        "POINT"=>169,
        "SCREEN$"=>170,
        "ATTR"=>171,
        "AT"=>172,
        "TAB"=>173,
        "VAL$"=>174,
        "CODE"=>175,
        "VAL"=>176,
        "LEN"=>177,
        "SIN"=>178,
        "COS"=>179,
        "TAN"=>180,
        "ASN"=>181,
        "ACS"=>182,
        "ATN"=>183,
        "LN"=>184,
        "EXP"=>185,
        "INT"=>186,
        "SQR"=>187,
        "SGN"=>188,
        "ABS"=>189,
        "PEEK"=>190,
        "IN"=>191,
        "USR"=>192,
        "STR$"=>193,
        "CHR$"=>194,
        "NOT"=>195,
        "BIN"=>196,
        "OR"=>197,
        "AND"=>198,
        "LINE"=>202,
        "THEN"=>203,
        "TO"=>204,
        "STEP"=>205,
        "DEF FN"=>206,
        "CAT"=>207,
        "FORMAT"=>208,
        "MOVE"=>209,
        "ERASE"=>210,
        "OPEN #"=>211,
        "CLOSE #"=>212,
        "MERGE"=>213,
        "VERIFY"=>214,
        "BEEP"=>215,
        "CIRCLE"=>216,
        "INK"=>217,
        "PAPER"=>218,
        "FLASH"=>219,
        "BRIGHT"=>220,
        "INVERSE"=>221,
        "OVER"=>222,
        "OUT"=>223,
        "LPRINT"=>224,
        "LLIST"=>225,
        "STOP"=>226,
        "READ"=>227,
        "DATA"=>228,
        "RESTORE"=>229,
        "NEW"=>230,
        "BORDER"=>231,
        "CONTINUE"=>232,
        "DIM"=>233,
        "REM"=>234,
        "FOR"=>235,
        "GO TO"=>236,
        "GOTO"=>236,
        "GO SUB"=>237,
        "GOSUB"=>237,
        "INPUT"=>238,
        "LOAD"=>239,
        "LIST"=>240,
        "LET"=>241,
        "PAUSE"=>242,
        "NEXT"=>243,
        "POKE"=>244,
        "PRINT"=>245,
        "PLOT"=>246,
        "RUN"=>247,
        "SAVE"=>248,
        "RANDOMIZE"=>249,
        "RANDOMISE"=>249,
        "IF"=>250,
        "CLS"=>251,
        "DRAW"=>252,
        "CLEAR"=>253,
        "RETURN"=>254,
        "COPY"=>255
        );

        $characterArray = array(
            "PRINT comma"=>6,
            "Edit"=>7,
            "Backspace"=>12,
            "Enter"=>13,
            "number"=>14,
            "Not used"=>15,
            "INK control"=>16,
            "PAPER control"=>17,
            "FLASH control"=>18,
            "BRIGHT control"=>19,
            "INVERSE control"=>20,
            "OVER control"=>21,
            "AT control"=>22,
            "TAB control"=>23,
            "SPACE"=>32,
            " "=>32,
            "!"=>33,
            "\""=>34,
            "#"=>35,
            "$"=>36,
            "%"=>37,
            "&"=>38,
            "'"=>39,
            "("=>40,
            ")"=>41,
            "*"=>42,
            "+"=>43,
            ","=>44,
            "-"=>45,
            "."=>46,
            "/"=>47,
            "0"=>48,
            "1"=>49,
            "2"=>50,
            "3"=>51,
            "4"=>52,
            "5"=>53,
            "6"=>54,
            "7"=>55,
            "8"=>56,
            "9"=>57,
            ":"=>58,
            ";"=>59,
            "<"=>60,
            "="=>61,
            ">"=>62,
            "?"=>63,
            "@"=>64,
            "A"=>65,
            "B"=>66,
            "C"=>67,
            "D"=>68,
            "E"=>69,
            "F"=>70,
            "G"=>71,
            "H"=>72,
            "I"=>73,
            "J"=>74,
            "K"=>75,
            "L"=>76,
            "M"=>77,
            "N"=>78,
            "O"=>79,
            "P"=>80,
            "Q"=>81,
            "R"=>82,
            "S"=>83,
            "T"=>84,
            "U"=>85,
            "V"=>86,
            "W"=>87,
            "X"=>88,
            "Y"=>89,
            "Z"=>90,
            "["=>91,
            "¡"=>91,
            "\\"=>92,
            "Ñ"=>92,
            "]"=>93,
            "¿"=>93,
            "^"=>94,
            "_"=>95,
            "£"=>96,
            "€"=>96,
            "a"=>97,
            "b"=>98,
            "c"=>99,
            "d"=>100,
            "e"=>101,
            "f"=>102,
            "g"=>103,
            "h"=>104,
            "i"=>105,
            "j"=>106,
            "k"=>107,
            "l"=>108,
            "m"=>109,
            "n"=>110,
            "o"=>111,
            "p"=>112,
            "q"=>113,
            "r"=>114,
            "s"=>115,
            "t"=>116,
            "u"=>117,
            "v"=>118,
            "w"=>119,
            "x"=>120,
            "y"=>121,
            "z"=>122,
            "{"=>123,
            "|"=>124,
            "ñ"=>124,
            "}"=>125,
            "~"=>126,
            "©"=>127,
            "BLANKBLANK"=>128,
            "BLANK'"=>129,
            "'BLANK"=>130,
            "''"=>131,
            "BLANK."=>132,
            "BLANK:"=>133,
            "'."=>134,
            "':"=>135,
            ".BLANK"=>136,
            ".'"=>137,
            ":BLANK"=>138,
            ":'"=>139,
            ".."=>140,
            ".:"=>141,
            ":."=>142,
            "::"=>143,
            "(a)"=>144,
            "(b)"=>145,
            "(c)"=>146,
            "(d)"=>147,
            "(e)"=>148,
            "(f)"=>149,
            "(g)"=>150,
            "(h)"=>151,
            "(i)"=>152,
            "(j)"=>153,
            "(k)"=>154,
            "(l)"=>155,
            "(m)"=>156,
            "(n)"=>157,
            "(o)"=>158,
            "(p)"=>159,
            "(q)"=>160,
            "(r)"=>161,
            "(s)"=>162,
            "(t)"=>163,
            "(u)"=>164,
            "<="=>199,
            "=>"=>200,
            "<>"=>201,
            "<<"=>140,
            ">>"=>141);
}
//-------------------------------------------------End Init Functions--------------------------------------------------
//-------------------------------------------------MAIN----------------------------------------------------------------




// Parse optional parameters
$parseOptions= new stdClass();
$parseOptions->verboseMode = false;
$parseOptions->parseREM = false;
$parseOptions->autostartLine = 0x8000;
$parseOptions->spectrumFilename = "out.tap";
$parseOptions->outputFilename = DEFAULT_OUTPUT;
$parseOptions->outputFileExtension = DEFAULT_EXTENSION;
$parseOptions->zx81Mode = false;
$parseOptions->outputTapeMode = true;
$parseOptions->outputRawFileMode = false;
$parseOptions->outputTZX = false;
$parseOptions->outputNextTap = false;
$parseOptions->outputWav = false;
$parseOptions->wavRate = 44100;
$parseOptions->wavInvert = false;
$parseOptions->commodoreSwapCase = false;
$parseOptions->outputD64 = false;
$parseOptions->outputDsk = false;
$parseOptions->outputCdt = false;
$parseOptions->diskName = null;
$parseOptions->apple1BasicProfile = null;
$parseOptions->outputPlus3DOSFileMode = false;
$parseOptions->useLabels = false;
$parseOptions->setLabelModeIncrement = 2;
$parseOptions->setLabelsModeStartLineNumber = 10;
$parseOptions->inputFilename = "default.txt";
$parseOptions->outputFormat = "TAP";
$parseOptions->machineType = "SPECTRUM"; //Default Spectrum profile uses the existing 48K-compatible BASIC format
$parseOptions->subMachine = "SPECTRUM"; //While internally the submachine treats them alike where needed
$parseOptions->caseSensitive = true; //ZX80,ZX81 and Lambda only do upper case, these would be false
$parseOptions->firstLineNum = -1;
$parseOptions->full_D_FILE = true;
$parseOptions->D_FILE = array();
$parseOptions->use_VARS = false;
$parseOptions->VARS = array();
$parseOptions->varSpecs = array();
$parseOptions->varAliases = array();
$parseOptions->programLength = -1;
if (WEB_MODE)
{
    //Web mode: GET parameters, or POST parameters if the request is a POST
    if (($_SERVER["REQUEST_METHOD"] ?? '') === "POST")
        parsePostOptions($parseOptions);
    else
        parseURLOptions($parseOptions);
    webSetup();
}
else
{
    // Check params need at least arg[0] the php file name and arg[1] the input file name
    if (!isset($argv) || sizeof($argv) < 2) usageHelp();
    parseCliOptions($argv, 1, $parseOptions);
}

//Setup the keywords
$sinclairBasicKeywords = array();
$sinclairBasic = array();
$sinclairControlCodes = array();
$sinclairControlValues = array();
initArrays($sinclairBasicKeywords, $sinclairBasic, $sinclairControlCodes, $sinclairControlValues, $parseOptions);
if($parseOptions->outputNextTap)
{
    if($parseOptions->machineType !== "NEXT")
        Error("The -t option is only available with -m NEXT.");
    if($parseOptions->outputRawFileMode || $parseOptions->outputPlus3DOSFileMode)
        Error("NEXT .TAP output can't be combined with -r or -3.");
}
if($parseOptions->machineType === "NEXT" && $parseOptions->outputTZX)
    Error("Spectrum NEXT cassette output supports standard .TAP only; TZX output is unavailable.");
if($parseOptions->machineType === "NEXT" && $parseOptions->outputWav)
    Error("NEXT WAV cassette output is unavailable because Spectrum tape audio compatibility has not been verified.");
if($parseOptions->outputCdt)
{
    if(!isCpcMachine($parseOptions->machineType))
        Error("CDT cassette images are only available for Amstrad CPC machines (-m CPC464, CPC664 or CPC6128).");
    if($parseOptions->outputRawFileMode || $parseOptions->outputDsk || $parseOptions->outputD64 || $parseOptions->outputWav || $parseOptions->outputTZX || $parseOptions->outputPlus3DOSFileMode)
        Error("Choose CDT output alone; -cdt can't be used with -r, -dsk, -d, -w, -z or -3.");
}
if($parseOptions->outputDsk)
{
    if(!isCpcMachine($parseOptions->machineType) && !isApple2Machine($parseOptions->machineType)
        && !isSamMachine($parseOptions->machineType))
        Error("DSK disk images are only available for Amstrad CPC, Apple II, and SAM Coupé profiles.");
    if(isCpcMachine($parseOptions->machineType) && ($parseOptions->outputRawFileMode || $parseOptions->outputD64 || $parseOptions->outputWav || $parseOptions->outputTZX || $parseOptions->outputPlus3DOSFileMode))
        Error("Choose DSK output alone; -dsk can't be used with -r, -d, -w, -z or -3.");
}
checkOutputFile($parseOptions);
if($parseOptions->outputD64)
{
    if($parseOptions->machineType !== "C64")
        Error("D64 disk images are only available for the C64 (-m C64).");
    if($parseOptions->outputFormat == "RAW")
        Error("A disk image needs the program's load address, so it can't be used with -r.");
    if($parseOptions->outputWav || $parseOptions->outputTZX)
        Error("Choose one kind of output: D64, WAV or TZX.");
}
if($parseOptions->outputWav)
{
    if($parseOptions->outputTZX)
        Error("Choose either TZX (-z) or WAV (-w) output, not both.");
    switch($parseOptions->outputFormat)
    {
        case "CPC":
        case "TAP":
        case "P81":
        case "LAMBDA":
        case "O80":
        case "APPLE1":
        case "APPLE2":
        case "TRS80":
        case "COCODRAGON":
            break;
        case "SAM":
            Error("SAM BASIC WAV output is not available yet; use the generated SAM .TAP cassette image.");
        case "PRG":
            Error("WAV output isn't available for Commodore PRG files.");
        default:
            Error("WAV output needs a tape format, so it can't be used with -r (raw) or the +3DOS and Next disk files. Use -m SPECTRUM for tape.");
    }
}
//Temporary file used when headers are added to the output (the output file name is final by now)
define("PREPEND_TMP", $parseOptions->outputFilename.".prepend.tmp");

if($parseOptions->verboseMode)echo "Machine Type = ".$parseOptions->machineType." Sub machine type = ".$parseOptions->subMachine.PHP_EOL;

//SaNiTy checks

if($parseOptions->useLabels && (($parseOptions->setLabelModeIncrement < 1) || ($parseOptions->setLabelModeIncrement > 1000)))
{
    Error("Label line incr. must be in the range 1 to 1000.");
}

if(($parseOptions->autostartLine != 0x8000) && (($parseOptions->autostartLine < 0) || ($parseOptions->autostartLine > 9999)))
{
    Error("Autostart line number must be in the range 1 to 9999.");
}

// Check input file exists
if($parseOptions->verboseMode)
    echo "Inputfile name is : ".$parseOptions->inputFilename. " ".PHP_EOL;
if (!file_exists($parseOptions->inputFilename)) Error('File not found');

//Read the input, accepting Windows, Unix and old Mac line endings and an optional UTF-8 BOM
$rawInput = file_get_contents($parseOptions->inputFilename);
if($rawInput === false) Error("Unable to read input file");
$rawInput = preg_replace('/^\xEF\xBB\xBF/', '', $rawInput);
$basicLines = preg_split('/\r\n|\r|\n/', $rawInput);
if(count($basicLines) > 0 && end($basicLines) === '') array_pop($basicLines);
if($parseOptions->verboseMode)echo "Opening file";
// Add each line to an array
/*if ($fp) {
   $basicLines = explode("\n", fread($fp, filesize($parseOptions->inputFilename)));
   //$basicLines = explode(0x0A, fread($fp, filesize($parseOptions->inputFilename)));
}*/
if($parseOptions->verboseMode)
{
echo "Input file contains: ",count($basicLines)," lines",PHP_EOL;
    foreach ($basicLines as $x)
    {
        echo "$x",PHP_EOL;
    }
}

//------------------------------------- Start Parsing File---------------------------------

//var_dump($basicLines);
$Linenum=0;


$currentLineNum=0;
$TempBuffer = [];
$TempString = "";
$unSetLines=false;

//-------------------------------------------------------START OF PREPROCESSOR------------------------------------------------------
//First pass clean up input and sort labels
if($parseOptions->useLabels) $Linenum=$parseOptions->setLabelsModeStartLineNumber;
$LabelNumberArray = [];
foreach ($basicLines as $CurrentLine)
{

    $TempBuffer = [];
    if($parseOptions->verboseMode)echo "Current line number: ",$currentLineNum," Current Linenumber to write: ",$Linenum,PHP_EOL;
    $Ptr = 0;
    //Delete all empty lines
    if (strlen(trim($CurrentLine)) === 0)
    {
        unset( $basicLines[$currentLineNum] );
        if($parseOptions->verboseMode)echo "Unset: ",$currentLineNum,PHP_EOL;
        $currentLineNum++;
        continue;
    }

    //TO DO
    //If last character of the line equals \\ then append next line to this one and delete next line
    if($CurrentLine[strlen($CurrentLine)-1] == '\\')
    {
        $basicLines[$currentLineNum] = rtrim($basicLines[$currentLineNum]," \n\r\t\v\x00\\") . ltrim($basicLines[$currentLineNum+1]);
        unset( $basicLines[$currentLineNum+1] );
        if($parseOptions->verboseMode)echo "Split line detected. next line unset: ",$currentLineNum,PHP_EOL;
    }

    //Walk the line skipping empty spaces
    while(ctype_space($CurrentLine[$Ptr])) $Ptr++;
    switch ($CurrentLine[$Ptr])
    {
        case "1":
        case "2":
        case "3":
        case "4":
        case "5":
        case "6":
        case "7":
        case "8":
        case "9":
            if($parseOptions->useLabels)
            {
                //Line number used when in label mode
                Error("Line: " . $currentLineNum . " Line number used in label mode.");
                //Kind of unnecessary as we exited above already
                break;
            }
            //If a number and not using labels we are done with processing this line
            else break;
        case "#":
            //Delete lines starting with # as they are shell comments
            if($CurrentLine[$Ptr+1] == "!")
            {
                //If a line starts with '#!', it is a special comment that can define additional properties for the P-File generation.

                //If you don't use any '#!' in your BASIC program, a P-File is created that contains the BASIC program, but an empty DFILE (blank screen). When you load the P-File, it is loaded but not started.

                //To make the program automatically start, you need to add a special comment like:

                #!basic-start:100

                //which will start the BASIC program at line 100 after loading.

                //With lines like:

                //#!dfile:
                //#!dfile:   HELLO
                //#!dfile:   WORLD

                //you would create a DFILE with the text "HELLO" "WORLD" spanning over two lines, starting at the second line and the third column. You can omit the trailing (unused) DFILE lines. When converting, they are appended automatically.
                //By default, an expanded DFILE is created. If you want to use a collapsed DFILE, you can add:

                //#!dfile-collapsed:

                //It is also possible to write code that only appears for a certain target

                //#!machine:ZX81

                //Would include all code until

                //#!end-machine:

                //Multiple machines can be listed

                //#!machine:ZX81,LAMBDA1, LAMBDA2,ZX80

                //Additionally to exclude code for a certain machine

                //#!machine-not:ZX81

                //#!warning: Warning message

                //Batoco gives a warning message

                //#!error: Error message

                //Batoco gives an error message and quits

                //These comments are not nestable

                //Prefilled variables. The variables are stored in the file's variable area, so the BASIC program
                //doesn't need lines to create them (which saves memory). Separate entries with ¦ or use several lines.

                //#!basic-vars:A=23¦FATCAT=12¦A$=WHAT a Lovely DAY

                //or

                //#!basic-vars:A=23
                //#!basic-vars:FATCAT=12

                //Numeric variables can have long names. String values are kept exactly as written (spaces included),
                //put the text in quotes if it needs leading or trailing spaces: A$="  HI  "

                //#!basic-dim:A$=20¦B$=4,10¦C=100¦D=3,4

                //Creates arrays like DIM A$(20), DIM B$(4,10), DIM C(100) and DIM D(3,4). Character arrays start filled
                //with spaces and numeric arrays with zero. Array names must be a single letter.

                //#!basic-array:A=1,2,3¦B$=ab,cd,ef¦C(2,3)=1,2,3,4,5,6¦D$(3,5)=hi,there

                //Creates arrays that already hold values. A=1,2,3 is DIM A(3) holding 1, 2 and 3. A single text (E$=HELLO)
                //makes a one dimensional character array, several texts make an array of strings as long as the longest.
                //Put the sizes after the name, like C(2,3), to choose them (the last size of a string array is the length
                //of each string). Numbers fill the array row by row, anything not given stays zero (or spaces for text),
                //and giving too many values is an error. Items are separated by commas, put an item in "quotes" if it
                //contains a comma or needs leading or trailing spaces.

                //On the Spectrum family the variables are saved with the program and kept when it auto-starts
                //(see #!basic-start), but a RUN or CLEAR in the program will wipe them.

                //The ZX80 only has whole number variables (-32768 to 32767), string variables A$ to Z$ and one dimensional
                //numeric arrays that start from element 0, so DIM A(10) holds 11 values and 255 is the largest size.
                //#!basic-vars:COUNT=5¦A$=HELLO and #!basic-array:A=1,2,3 or #!basic-dim:A=10 work, but not string arrays,
                //fractions, or arrays with more than one dimension.

                //Commodore profiles make tokenized .PRG files using the selected BASIC dialect (use -r to omit the load address).
                //Keywords can be in any case, and ? means PRINT. Put control codes in {braces} inside quotes, REM or DATA:
                //{clr} {home} {red} {down} {rvon} and so on (the names VICE's petcat uses), {$93} or {147} for any code,
                //{3 down} or {down*3} to repeat one, {pi} for the pi symbol. Capital letters in text are the unshifted
                //letters that show as capitals when the machine starts up. Use {swlc} and the -cs option if you want lowercase
                //text the way petcat writes it. Line numbers must go up (to 63999). #!basic-vars: #!basic-dim: and
                //#!basic-array: aren't available (variables aren't stored in the file) and #!basic-start does nothing,
                //type RUN. #!var-alias: is handy here: only the first two characters of a name count, and the tokeniser splits
                //keywords hidden in names (TOTAL is read as TO and TAL), so write SCORE=S and use SCORE in the program.
                //Like the real Commodore tokeniser, text after DATA is left alone until the next colon, even after a quoted string.

                //-d makes a .D64 disk image (35 tracks) holding the program as one PRG file, laid out the way the 1541 does it.
                //The file is named by -n, or else by the output file name, and the disk by -dn (up to 16 characters each,
                //no quotes, commas, colons, * or ?). Names are stored as capitals and the disk ID is 00.

                //#!var-alias:SCORE=S¦LIVES=L¦NAME$=N$

                //Lets the BASIC use readable names that are swapped for the short ones when converting. Only whole names
                //are replaced, never text inside quotes or REM comments, and keywords can't be used. Names must be
                //separated from other letters and digits by a space or symbol, so write FOR I=1 TO SCORE. The short
                //names can also be used in #!basic-vars: and #!basic-dim: and the long names are accepted there too.

                $Ptr=strpos($CurrentLine,":");
                $TempBuffer=strtoupper(substr($CurrentLine,2,$Ptr-2));

                if($parseOptions->verboseMode)echo "Found PreProcessor token ".$TempBuffer." in Line No. ".$currentLineNum.PHP_EOL;
                switch($TempBuffer)
                {
                    case "BASIC-START":
                        if($unSetLines==false)
                        {

                            if($parseOptions->autostartLine != 0x8000)
                            {
                                Warning("AutoStart line set by parameters, about to be overridden in Line no".$currentLineNum);
                            }
                            if($parseOptions->useLabels)
                            {
                                //If using labels store label and we will adjust it once we have processed all labels
                                $parseOptions->autostartLine=substr($CurrentLine,$Ptr+1);
                            }
                            else
                            {
                                //If not using labels store the line number value
                                $parseOptions->autostartLine=(int)substr($CurrentLine,$Ptr+1);
                            }
                            //Set $parseOptions->autostartLine to number given
                            if($parseOptions->verboseMode)echo "Setting autostart line, Line No. ".$currentLineNum.PHP_EOL;
                        }
                        break;
                    case "BASIC-VARS":
                    case "BASIC-DIM":
                    case "BASIC-ARRAY":
                        if($unSetLines==false)
                        {
                            $parseOptions->use_VARS = true;
                            $specKind = array("BASIC-VARS"=>'var', "BASIC-DIM"=>'dim', "BASIC-ARRAY"=>'array')[$TempBuffer];
                            foreach(varsSplit(rtrim(substr($CurrentLine,$Ptr+1))) as $entry)
                            {
                                $entry = ltrim($entry);
                                if($entry === '') continue;
                                $parseOptions->varSpecs[] = array('kind'=>$specKind,'text'=>$entry,'line'=>$currentLineNum+1);
                            }
                        }
                        break;
                    case "VAR-ALIAS":
                        if($unSetLines==false)
                            parseVarAliases(rtrim(substr($CurrentLine,$Ptr+1)), $parseOptions->varAliases, $sinclairBasicKeywords, $currentLineNum+1);
                        break;
                    case "DFILE":
                        if($unSetLines==false)
                        {

                            //Add contents after : to a new line of the D_FILE
                            $Ptr++; //Skip :
                            $parseOptions->full_D_FILE = true;
                            //Clear TempBuffer
                            $TempBuffer=[];

                            while($Ptr < strlen($CurrentLine))
                            {
                                if($CurrentLine[$Ptr] == "\\")
                                {
                                    switch($CurrentLine[$Ptr+1])
                                    {
                                        //case "\\":
                                        case "%": //Inverse characters
                                            $TempBuffer[] = $sinclairBasic[$CurrentLine[$Ptr+1].$CurrentLine[$Ptr+2]];
                                            $Ptr = $Ptr + 2;
                                            break;
                                        case "&": //"" character
                                            $TempBuffer[] = $sinclairBasic["(A)"];
                                            $Ptr = $Ptr + 2;
                                            break;
                                        case '\'': case '.': case ':': case ' ': case "'": case '!': case '>': case '<':case '#':case '~':case ')': case '(':case '@':// block graphics char
                                            //echo ($CurrentLine[$Ptr+1]==" "?"BLANK":$CurrentLine[$Ptr+1]).($CurrentLine[$Ptr+2]==" "?"BLANK":$CurrentLine[$Ptr+2])." returns ".$sinclairBasic[($CurrentLine[$Ptr+1]==" "?"BLANK":$CurrentLine[$Ptr+1]).($CurrentLine[$Ptr+2]==" "?"BLANK":$CurrentLine[$Ptr+2])].PHP_EOL;
                                            $TempBuffer[] = $sinclairBasic[($CurrentLine[$Ptr+1]==" "?"BLANK":$CurrentLine[$Ptr+1]).($CurrentLine[$Ptr+2]==" "?"BLANK":$CurrentLine[$Ptr+2])];
                                            $Ptr = $Ptr + 2;
                                            break;
                                    }
                                }
                                else
                                    $TempBuffer[] = $sinclairBasic[$CurrentLine[$Ptr]];
                                $Ptr++;
                            }

                            //Check line length
                            if(count($TempBuffer) > 32)
                                Error("Line is too long for D_FILE line. Line No. ".$currentLineNum);

                            //Pad line to 32 characters
                            $TempBuffer = array_pad($TempBuffer,32,$sinclairBasic[" "]);
                            //Add line to D_FILE
                            $parseOptions->D_FILE[] = $TempBuffer;

                            if($parseOptions->verboseMode)echo "Adding line '".implode($TempBuffer)."' to D_FILE, Line No. ".$currentLineNum.PHP_EOL;
                        }
                        break;
                    case "DFILE-COLLAPSED":
                        if($unSetLines==false)
                        {
                            //Check if D_FILE is actually empty if not warn that d_file is not empty
                            if(!empty($parseOptions->D_FILE))
                                Warning("D_FILE collapse requested, but D_FILE has content. Request ignored, Line No. ".$currentLineNum);
                            else
                                //Set D_FILE collapsed
                                $parseOptions->full_D_FILE = false;

                            if($parseOptions->verboseMode)echo "Collapsing D_FILE, Line No. ".$currentLineNum.PHP_EOL;
                        }
                        break;
                    case "PARSE-REM":
                        if($unSetLines==false)
                        {

                            $parseOptions->parseREM = true;
                        }
                        break;
                    case "MACHINE":
                        //Get list of machines
                        $MachineList=explode(",",strtoupper(trim(substr($CurrentLine,$Ptr+1))));
                        //var_dump($MachineList);
                        //Check if current machine is in specified list
                        if(in_array($parseOptions->machineType,$MachineList))
                        {
                            if($parseOptions->verboseMode)echo "Machine in include list Line No. ".$currentLineNum.PHP_EOL;
                            //For an include case just need to remove end-machine, so nothing more to do
                            if($parseOptions->verboseMode)echo "Machine Type is ".$parseOptions->machineType.". In array, Line No. ".$currentLineNum.PHP_EOL;
                            $unSetLines=false;
                        }
                        else
                        {
                            //Need to unset everything up to end-machine
                            $unSetLines=true;
                        }
                        //Need to remember to remove end-machine line from listing
                        break;
                    case "MACHINE-SUB-TYPE":
                        //Get list of machines
                        $MachineList=explode(",",strtoupper(trim(substr($CurrentLine,$Ptr+1))));
                        //var_dump($MachineList);
                        //Check if current machine is in specified list
                        if(in_array($parseOptions->subMachine,$MachineList))
                        {
                            if($parseOptions->verboseMode)echo "Machine in include list Line No. ".$currentLineNum.PHP_EOL;
                            //For an include case just need to remove end-machine, so nothing more to do
                            if($parseOptions->verboseMode)echo "Machine Type is ".$parseOptions->subMachine.". In array, Line No. ".$currentLineNum.PHP_EOL;
                            $unSetLines=false;
                        }
                        else
                        {
                            //Need to unset everything up to end-machine
                            $unSetLines=true;
                        }
                        //Need to remember to remove end-machine line from listing
                        break;
                    case "MACHINE-NOT":
                        //Get list of machines
                        $MachineList=explode(",",strtoupper(trim(substr($CurrentLine,$Ptr+1))));
                        //var_dump($MachineList);
                        if(!in_array($parseOptions->machineType,$MachineList))
                        {
                            if($parseOptions->verboseMode)echo "Machine in exclude list Line No. ".$currentLineNum.PHP_EOL;

                            if($parseOptions->verboseMode)echo "Machine Type is ".$parseOptions->machineType.". Not in array, Line No. ".$currentLineNum.PHP_EOL;
                            //For a not case unset everyline until end-machine
                            $unSetLines=false;
                        }
                        else
                        {
                            $unSetLines=true;
                        }
                        break;

                    case "MACHINE-NOT-SUB-TYPE":
                        //Get list of machines
                        $MachineList=explode(",",strtoupper(trim(substr($CurrentLine,$Ptr+1))));
                        //var_dump($MachineList);
                        if(!in_array($parseOptions->subMachine,$MachineList))
                        {
                            if($parseOptions->verboseMode)echo "Machine in exclude list Line No. ".$currentLineNum.PHP_EOL;

                            if($parseOptions->verboseMode)echo "Machine Type is ".$parseOptions->subMachine.". Not in array, Line No. ".$currentLineNum.PHP_EOL;
                             //For a not case unset everyline until end-machine
                            $unSetLines=false;
                        }
                        else
                        {
                            $unSetLines=true;
                        }
                        break;
                    case "END-MACHINE":
                        $unSetLines = false;
                        if($parseOptions->verboseMode)echo "Machine Type is ".$parseOptions->machineType.". End machine, Line No. ".$currentLineNum.PHP_EOL;
                        break;
                    case "WARNING":
                        if(!$unSetLines)
                            Warning(substr($CurrentLine,$Ptr+1));
                        break;
                    case "ERROR":
                        if(!$unSetLines)
                            Error(substr($CurrentLine,$Ptr+1));
                        break;
                }
                //Now remove line from listing
                unset( $basicLines[$currentLineNum] );
                if($parseOptions->verboseMode)echo "Unsetting Preprocessor line. Line No. ",$currentLineNum,PHP_EOL;
            }
            else
            {
                unset( $basicLines[$currentLineNum] );
                if($parseOptions->verboseMode)echo "Unsetting comment line. Line No. ",$currentLineNum,PHP_EOL;
            }

            $currentLineNum++;
            continue 2;
        case "@":
            //If using labels we now have a label that needs to be assigned a number
            if($parseOptions->useLabels)
            {
                $TempPos = strpos($CurrentLine,":");
                if($TempPos)
                {
                    if($TempPos < $Ptr)
                    {
                        Error("Line: " . $currentLineNum . "Label end tag ':' occurs before label start tag '@'");
                    }
                }
                else
                {
                    Error("Line: " . $currentLineNum . "Incomplete token definition, label should close with an end tag ':'");
                }
                $TempBuffer[] = $CurrentLine[$Ptr];
                $Ptr++;
                while(!ctype_punct($CurrentLine[$Ptr]))
                {
                    $TempBuffer[] = $CurrentLine[$Ptr];
                    $Ptr++;
                }
                //Check if label has been used before
                if (array_key_exists(implode($TempBuffer), $LabelNumberArray))
                    Error("Line: " . $currentLineNum . "Attempt to redefine label" . implode($TempBuffer));
                $LabelNumberArray[implode($TempBuffer)] = $Linenum;
                $TempBuffer = [];
            }
            //Now delete line whether we are using labels or not
            unset( $basicLines[$currentLineNum] );



            break;
        default:
            if($unSetLines==false)
            {
                // If using labels add line number
                if($parseOptions->useLabels)
                {
                    $TempString = (string)$Linenum . " " . $CurrentLine;
                    $basicLines[$currentLineNum] = $TempString;

                    if($parseOptions->verboseMode)echo "Processed: ",$currentLineNum,PHP_EOL;
                    //If using labels increment linenumber
                    if($parseOptions->useLabels) $Linenum = $Linenum+$parseOptions->setLabelModeIncrement;
                }
            }
    }
    //If we are here it should be a line of code check if it needs deleting
    if($unSetLines==true)
    {
        unset( $basicLines[$currentLineNum] );
        if($parseOptions->verboseMode)echo "Wrong machine type, unsetting line. Line No. ",$currentLineNum,PHP_EOL;
    }
    $currentLineNum++;
}
$basicLines = array_values( $basicLines );
//If using labels see if we have a startline
if($parseOptions->useLabels)
{
    if($parseOptions->autostartLine != 0x8000)
    {
        if(in_array($parseOptions->autostartLine,$LabelNumberArray))
            $parseOptions->autostartLine=$LabelNumberArray[$parseOptions->autostartLine];
        else
            Error("Auto start line either contains unknown label or was set on commandline while using label mode.");
    }
}

//-------------------------------------------------------END OF PREPROCESSOR------------------------------------------------------
echo "\n\n";
$currentLineNum = 0;
//We now need a second pass to replace labels with line numbers
if($parseOptions->useLabels)
{
    $Ptr = 0;
    foreach ($basicLines as $CurrentLine)
    {
        $basicLines[$currentLineNum] = strReplaceAssoci($LabelNumberArray,$CurrentLine);
        $currentLineNum++;
    }
}

//Replace variable aliases now that any labels have been replaced
if(count($parseOptions->varAliases) > 0)
{
    foreach ($basicLines as $aliasKey => $aliasLine)
        $basicLines[$aliasKey] = applyVarAliases($aliasLine, $parseOptions->varAliases);
}
if(isAtariMachine($parseOptions->machineType))
{
    writeAtariOutputs($basicLines, $parseOptions);
    if(WEB_MODE)
        webFinish($parseOptions);
    exit(0);
}
if(isAcornAtomMachine($parseOptions->machineType))
{
    writeAcornAtomOutputs($basicLines, $parseOptions);
    if(WEB_MODE)
        webFinish($parseOptions);
    exit(0);
}
if(isApple1Machine($parseOptions->machineType))
{
    writeApple1Outputs($basicLines, $parseOptions);
    if(WEB_MODE)
        webFinish($parseOptions);
    exit(0);
}
if(isApple2Machine($parseOptions->machineType))
{
    $apple2ProDosOutput = strtoupper(pathinfo($parseOptions->outputFilename, PATHINFO_EXTENSION)) === "PO";
    if($apple2ProDosOutput && $parseOptions->machineType !== "APPLE2GS")
        Error("ProDOS disk output is available only for the Apple IIgs Applesoft profile; use -m APPLE2GS.");
    if($parseOptions->outputRawFileMode || $parseOptions->outputTZX || $parseOptions->outputPlus3DOSFileMode
        || $parseOptions->outputD64 || $parseOptions->outputCdt)
        Error("Apple II profiles create tokenized .BAS and DOS 3.3 data .DSK outputs; select a cassette-capable model for WAV.");
    if($parseOptions->parseREM || $parseOptions->autostartLine != 0x8000
        || $parseOptions->spectrumFilename !== "out.tap" || $parseOptions->commodoreSwapCase
        || $parseOptions->diskName !== null || $parseOptions->apple1BasicProfile !== null)
        Error("Apple II does not use -a, -f, -n, -cs, -dn or -ap; use the output basename for the DOS filename.");
    if(isApple2ApplesoftMachine($parseOptions->machineType))
    {
        if(!isApple2CassetteMachine($parseOptions->machineType)
            && ($parseOptions->outputWav || strtoupper(pathinfo($parseOptions->outputFilename, PATHINFO_EXTENSION)) === "WAV"))
            Error("This Apple II model has no built-in cassette port, so Applesoft WAV output is unavailable.");
        writeApple2ApplesoftOutputs($basicLines, $parseOptions, $apple2ProDosOutput);
    }
    elseif($apple2ProDosOutput)
        Error("ProDOS disk output requires an Applesoft BASIC model profile.");
    else
        writeApple2Outputs($basicLines, $parseOptions);
    if(WEB_MODE)
        webFinish($parseOptions);
    exit(0);
}
if(isOricMachine($parseOptions->machineType))
{
    writeOricOutputs($basicLines, $parseOptions);
    if(WEB_MODE)
        webFinish($parseOptions);
    exit(0);
}
if(isMsxMachine($parseOptions->machineType))
{
    writeMsxOutputs($basicLines, $parseOptions);
    if(WEB_MODE)
        webFinish($parseOptions);
    exit(0);
}
if(isBbcMachine($parseOptions->machineType))
{
    writeBbcOutputs($basicLines, $parseOptions);
    if(WEB_MODE)
        webFinish($parseOptions);
    exit(0);
}
if(isCpcMachine($parseOptions->machineType))
{
    writeCpcOutputs($basicLines, $parseOptions);
    if(WEB_MODE)
        webFinish($parseOptions);
    exit(0);
}
if(isSamMachine($parseOptions->machineType))
{
    writeSamOutputs($basicLines, $parseOptions);
    if(WEB_MODE)
        webFinish($parseOptions);
    exit(0);
}
if(isTrs80Machine($parseOptions->machineType))
{
    writeTrs80Outputs($basicLines, $parseOptions);
    if(WEB_MODE)
        webFinish($parseOptions);
    exit(0);
}
if(isCocoDragonMachine($parseOptions->machineType))
{
    writeCocoDragonOutputs($basicLines, $parseOptions);
    if(WEB_MODE)
        webFinish($parseOptions);
    exit(0);
}
//Commodore machines don't use the Sinclair tokeniser below.
if(isCommodoreMachine($parseOptions->machineType))
{
    if(count($parseOptions->varSpecs) > 0)
        Error("#!basic-vars:, #!basic-dim: and #!basic-array: can't be used on Commodore machines, their variables aren't stored in the program file.");
    if($parseOptions->outputTZX)
        Error("TZX files are only for the Spectrum and Timex.");
    if($parseOptions->outputFormat != "PRG" && $parseOptions->outputFormat != "RAW")
        Error("A Commodore machine can only make .PRG files, or raw programs with -r.");
    if($parseOptions->autostartLine != 0x8000)
        Warning("Auto-start has no effect on Commodore BASIC, type RUN to start the program.");
    commodoreCheckAliases($parseOptions->varAliases, $parseOptions->machineType);
    writeCommodorePrg($basicLines, $parseOptions);
    if(WEB_MODE)
        webFinish($parseOptions);
    exit(0);
}

//Build the prefilled variables area
if(count($parseOptions->varSpecs) > 0)
{
    $parseOptions->VARS = buildVarsArea($parseOptions->varSpecs, $parseOptions->varAliases, $parseOptions, $sinclairBasic);
    if($parseOptions->verboseMode) echo "Variables area is ".count($parseOptions->VARS)." bytes".PHP_EOL;
}

$currentLineNum = 0;
$Linenum = 0;
$TempPtr = 0;
if($parseOptions->verboseMode) var_dump($basicLines);

//Open output file
$OutputFile = @fopen($parseOptions->outputFilename,"w") or Error("Unable to open output file ".$parseOptions->outputFilename);

if(!WEB_MODE) echo ">";
foreach ($basicLines as $CurrentLine)
{

    if(!WEB_MODE) echo "=";
    $currentLineNum++;
    $LastLinenum=$Linenum;

    //Create TempOutputLine String to hold the contents to write to the output file.
    $TempBuffer=[];
    //Skip Empty Lines, containing only spaces, tabs or newlines
    if (strlen(trim($CurrentLine)) === 0) continue;
    $CurrentLineLength = strlen($CurrentLine);
    $Ptr = 0;
    // get line number

        //Skip empty space at start of line
        while(ctype_space($CurrentLine[$Ptr])) $Ptr++;
        if(!ctype_digit($CurrentLine[$Ptr]))
        {
            Error("line: " . $currentLineNum ." missing line number");
        }
        //Keep reading until not a digit
        for($Ptr; $Ptr < $CurrentLineLength; $Ptr++)
        {
            if(ctype_digit($CurrentLine[$Ptr]))
                $TempBuffer[] = $CurrentLine[$Ptr];
            else
                break;
        }
        //Convert array to string then cast to an integer
        $Linenum = (int)implode("",$TempBuffer);
        if($parseOptions->verboseMode)echo "Found line number: ",$Linenum,PHP_EOL;
        //Clear temp buffer
        $TempBuffer = [];
        //Check line number has increased
        if($Linenum<=$LastLinenum)
        {
            Error("line: " . $currentLineNum . " line no. not greater than previous one");
        }
    //SaNiTy check
    if($Linenum<0 || $Linenum>9999)
    {
          Error("line: ".$currentLineNum." line no. out of range, should be 1 - 9999, found ".$Linenum.PHP_EOL);
    }

        //TO DO
    //If ZX81 Before writing line number check if it matches autostart line
    //If so record current size of output and store that in $parseOptions->autostartLine + programs start address
    if($Linenum === $parseOptions->autostartLine and $parseOptions->subMachine == "ZX81")
    {
        if($parseOptions->verboseMode)echo "Found auto start line number: ",$Linenum,PHP_EOL;
    }

    //Write line number to buffer, MSB first, LSB second
    $TempBuffer[] = ($Linenum  & 0xff00) >> 8;
    $TempBuffer[] = $Linenum & 0xff;

    // Remember the first line number to use when writing the sysvars
    if ($parseOptions->firstLineNum == -1) $parseOptions->firstLineNum = $Linenum;

    //Now add 2 empty indexes to fill later with the line length unless machine is ZX80 which doesn't store the line length
    if($parseOptions->machineType != "ZX80")
    {
        $TempBuffer[] = 0;
        $TempBuffer[] = 0;
    }

    //Skip empty space before first keyword
    while(ctype_space($CurrentLine[$Ptr])) $Ptr++;
    //Start line by saying we are not in a string
    $InString = false;
    //Now parse the rest of the line
    while($Ptr < strlen($CurrentLine))
    {
        //Deal with strings
        if($CurrentLine[$Ptr] == "\"")
        {
            $InString = !$InString;
            //Add opening/closing string quotes
            $TempBuffer[] = $sinclairBasic["\""];
            $Ptr++;
            continue;
        }
        if($InString)
        {
            //Deal with blocks, escape characters here here
            if($CurrentLine[$Ptr] == "\\")
            {
                switch($parseOptions->subMachine)
                {
                    case "SPECTRUM":
                        if(ctype_alpha($CurrentLine[$Ptr+1]) && !strchr("VWXYZvwxyz",$CurrentLine[$Ptr+1]))
                        {
                            $TempBuffer[] = $sinclairBasic["(".$CurrentLine[$Ptr+1].")"];
                            $Ptr=$Ptr+2;
                            continue 2;
                        }
                        else //Now UDGS are out of the way, lets check for other escape characters
                        {
                            switch($CurrentLine[$Ptr+1])
                            {
                                //case "\\":
                                case "@":
                                    $TempBuffer[] = $sinclairBasic[$CurrentLine[$Ptr+1]];
                                    $Ptr = $Ptr + 2;
                                    continue 3;
                                    break;
                                case "*": // copyright symbol
                                    $TempBuffer[] = $sinclairBasic["@"];
                                    $Ptr = $Ptr + 2;
                                    continue 3;
                                    break;
                                case '\'': case '.': case ':': case ' ': // block graphics char
                                    $TempBuffer[] = $sinclairBasic[($CurrentLine[$Ptr+1]==" "?"BLANK":$CurrentLine[$Ptr+1]).($CurrentLine[$Ptr+2]==" "?"BLANK":$CurrentLine[$Ptr+2])];
                                    $Ptr = $Ptr + 3;
                                    continue 3;
                                    break;
                                default:
                                    Warning("line: " . $currentLineNum .  "unknown escape charater  " . $CurrentLine[$Ptr] . $CurrentLine[$Ptr+1] . " inserting literally");
                                    $TempBuffer[] =  $sinclairBasic[$CurrentLine[$Ptr]];
                                    $TempBuffer[] =  $sinclairBasic[$CurrentLine[$Ptr+1]];
                                    $Ptr = $Ptr + 2;
                                    continue 3;
                                    break;
                            }
                        }
                        break;
                    case "ZX80" : case "ZX81" :
                        switch($CurrentLine[$Ptr+1])
                        {
                            //case "\\":
                            case "%": //Inverse characters
                                $TempBuffer[] = $sinclairBasic[$CurrentLine[$Ptr+1].$CurrentLine[$Ptr+2]];
                                $Ptr = $Ptr + 3;
                                continue 3;
                                break;
                            case "&": //"" character
                                $TempBuffer[] = $sinclairBasic["(A)"];
                                $Ptr = $Ptr + 3;
                                continue 3;
                                break;
                            case '\'': case '.': case ':': case ' ': case "'": case '!': case '>': case '<':case '#':case '~':case ')': case '(':case '@':// block graphics char
                                //echo ($CurrentLine[$Ptr+1]==" "?"BLANK":$CurrentLine[$Ptr+1]).($CurrentLine[$Ptr+2]==" "?"BLANK":$CurrentLine[$Ptr+2])." returns ".$sinclairBasic[($CurrentLine[$Ptr+1]==" "?"BLANK":$CurrentLine[$Ptr+1]).($CurrentLine[$Ptr+2]==" "?"BLANK":$CurrentLine[$Ptr+2])].PHP_EOL;
                                $TempBuffer[] = $sinclairBasic[($CurrentLine[$Ptr+1]==" "?"BLANK":$CurrentLine[$Ptr+1]).($CurrentLine[$Ptr+2]==" "?"BLANK":$CurrentLine[$Ptr+2])];
                                $Ptr = $Ptr + 3;
                                continue 3;
                                break;
                        }
                        break;

                }

            }
            //Deal with control codes
            if($CurrentLine[$Ptr] == "{")
            {
                $TextBuffer=substr($CurrentLine,$Ptr+1);
                $controlCode=strtoupper(substr($TextBuffer,0,strpos($TextBuffer,"}")));
                //Move pointer on string length plus delimiters
                $Ptr=$Ptr+(strlen($controlCode)+2);
                $TextBuffer="";
                switch($controlCode)
                {
                    case 'BLK': case 'WHT': case 'RED': case 'MAG': case 'GRN': case 'CYN': case 'YEL': case 'BLU':
                        if(array_key_exists($controlCode,$sinclairControlCodes))
                        {
                            $TempBuffer[] = $sinclairControlCodes[$controlCode];
                            $TempBuffer[] = $sinclairControlValues[$controlCode];
                            echo $controlCode;
                        }
                        continue 2;
                    case 'PBLK': case 'PWHT': case 'PRED': case 'PMAG': case 'PGRN': case 'PCYN': case 'PYEL': case 'PBLU':
                        if(array_key_exists($controlCode,$sinclairControlCodes))
                        {
                            $TempBuffer[] = $sinclairControlCodes[$controlCode];
                            $TempBuffer[] = $sinclairControlValues[substr($controlCode,1)];
                        }
                        continue 2;
                    case 'RVON': case 'RVOFF': case 'FLON': case 'FLOFF': case 'BRON': case 'BROFF': case 'OVRON': case 'OVROFF':
                        if(array_key_exists($controlCode,$sinclairControlCodes))
                        {
                            $TempBuffer[] = $sinclairControlCodes[$controlCode];
                            // If control code contains ON add value 1 or else 0
                            if (strpos($controlCode, "ON") === false)
                                $TempBuffer[] = 0;
                            else
                                $TempBuffer[] = 1;
                        }
                        continue 2;
                    default:
                    //This could be the ones that take parameters like AT, TAB, PAPER and INK or others like EDIT, etc
                        $tempCodeArray  = explode("=",$controlCode);
                        if(array_key_exists($tempCodeArray[0],$sinclairControlCodes))
                        {
                            $TempBuffer[] = $sinclairControlCodes[$tempCodeArray[0]];
                        }
                        //Do we have a parameter?
                        if(array_key_exists(1,$tempCodeArray))
                        {
                            //Get first parameter
                            $tempCodeArray=explode(",",$tempCodeArray[1]);
                            $TempBuffer[] = (int)$tempCodeArray[0];
                            //Do we have a second?
                            if(array_key_exists(1,$tempCodeArray))
                                $TempBuffer[] = (int)$tempCodeArray[1];
                        }
                        var_dump($first_token, $second_token);
                        continue 2;
                }
            }
            if($parseOptions->caseSensitive == true)
            {
                if(array_key_exists($CurrentLine[$Ptr],$sinclairBasic))
                {
                    $TempBuffer[] = $sinclairBasic[$CurrentLine[$Ptr]];

                }
            }
            else
            {
                if(array_key_exists(strtoupper($CurrentLine[$Ptr]),$sinclairBasic))
                    $TempBuffer[] = $sinclairBasic[strtoupper($CurrentLine[$Ptr])];

            }
        }
        if($Ptr == strlen($CurrentLine))
            continue;

        //If not in a string then anything starting with a character is either a keyword or variable
        if((ctype_alpha($CurrentLine[$Ptr])) && !$InString && ($Ptr != strlen($CurrentLine)-1) )
        {
            $TextBuffer="";
            $TextBuffer2="";
            if($Ptr < strlen($CurrentLine))
            {
                //Need to get all alphabetical characters and $ to allow for SCREEN$,VAL$, etc and String variables
                while($Ptr < strlen($CurrentLine) and ((ctype_alpha($CurrentLine[$Ptr])) or ($CurrentLine[$Ptr] == "$")))
                {
                    $TextBuffer=$TextBuffer . $CurrentLine[$Ptr];
                    /*if($Ptr < strlen($CurrentLine)-1)
                        $Ptr++;
                    else
                        continue ;*/
                    //The code commented out above should prevent out of range errors which it does
                    //However it generates an extra character on the end of the line after $ characters
                    //For now we just $Ptr++
                    $Ptr++;
                }

            }

            if($parseOptions->verboseMode)echo "Current Buffer State: ".strtoupper($TextBuffer).PHP_EOL;
            //Check if REM, if so record keyword and then transfer everything after REM to $TempBuffer and continue, unless $parseOptions->parseREM = true

            if($parseOptions->parseREM == false)
            {
                if(strtoupper($TextBuffer) == "REM")
                {
                    $TempBuffer[] =  $sinclairBasicKeywords[strtoupper($TextBuffer)];
                    //Eat one more space
                    $Ptr++;
                    while($Ptr < strlen($CurrentLine))
                    {
                        $TempBuffer[] = $sinclairBasic[$CurrentLine[$Ptr]];
                        if($parseOptions->verboseMode)echo "Current Character = ".$sinclairBasic[$CurrentLine[$Ptr]].PHP_EOL;
                        $Ptr++;
                    }
                    if($parseOptions->verboseMode)echo "Found keyword: ".strtoupper($TextBuffer).PHP_EOL;
                    //Now jump to next line
                    continue;
                }
            }
            //Check if it is GO, if so keep GOing for TO or SUB
            if(strcasecmp($TextBuffer,"GO") == 0)
            {

                //Set TempPtr to current location we will need this to go back to if it is a variable named GO
                $TempPtr = $Ptr;
                $Ptr++;
                while((!ctype_alpha($CurrentLine[$Ptr])))
                {

                    $Ptr++;
                    if($Ptr >= strlen($CurrentLine))
                        break;
                }

                while((ctype_alpha($CurrentLine[$Ptr])))
                {
                    $TextBuffer2=$TextBuffer2 . $CurrentLine[$Ptr];
                    $Ptr++;
                }
                if((strcasecmp($TextBuffer2,"TO" == 0)) or (strcasecmp($TextBuffer2,"SUB" == 0)))
                {
                    $TextBuffer=$TextBuffer . $TextBuffer2;
                    if(array_key_exists(strtoupper($TextBuffer),$sinclairBasicKeywords))
                    {
                        $TempBuffer[] = $sinclairBasicKeywords[strtoupper($TextBuffer)];
                        $TextBuffer = "";
                    }
                    if($parseOptions->verboseMode)echo "Found keyword: ".strtoupper($TextBuffer).PHP_EOL;
                    $Ptr++;
                    continue;
                }
                else
                {
                    //It wasn't a keyword so reset Ptr
                    if($parseOptions->verboseMode)echo "Found GO, but not followed by SUB or TO. Reseting pointer. ".PHP_EOL;
                    $Ptr = $TempPtr;
                }
            }
            //Check if OPEN or CLOSE, if so seek for hash sign and write to file
            if((strcasecmp($TextBuffer,"OPEN") == 0) or (strcasecmp($TextBuffer,"CLOSE") == 0))
            {
                //Set TempPtr to current location we will need this to go back to if it is a variable named GO
                $TempPtr = $Ptr;
                while(!((strcmp($CurrentLine[$Ptr],"#")==0)))
                {
                    $Ptr++;
                    if($Ptr >= strlen($CurrentLine))
                        break;
                }

                if(strcasecmp($CurrentLine[$Ptr],"#" == 0))
                {
                    $TextBuffer=$TextBuffer . $CurrentLine[$Ptr];
                    if(array_key_exists(strtoupper($TextBuffer),$sinclairBasicKeywords))
                        $TempBuffer[] = $sinclairBasicKeywords[strtoupper($TextBuffer)];
                    if($parseOptions->verboseMode)echo "Found keyword: ".strtoupper($TextBuffer).PHP_EOL;
                    continue;
                }
                else
                {
                    //It wasn't a keyword so reset Ptr
                    $Ptr = $TempPtr;
                }
            }
            //If BIN deal with the first of our number types, anything after BIN shoukd be 1s and 0s
            if((strcasecmp($TextBuffer,"BIN") == 0))
            {
                if(array_key_exists(strtoupper($TextBuffer),$sinclairBasicKeywords))
                        $TempBuffer[] = $sinclairBasicKeywords[strtoupper($TextBuffer)];
                $Ptr++;
                if($parseOptions->verboseMode)echo "Found keyword: ".strtoupper($TextBuffer).PHP_EOL;

                $TempBinNumber = 0;
                //Get rid of blank spaces
                while(ctype_space($CurrentLine[$Ptr])) $Ptr++;
                //We are expecting a 1 or 0 after a BIN
                if($CurrentLine[$Ptr]!='0' && $CurrentLine[$Ptr]!='1')
                {
                    Error("line: ". $currentLineNum . "Bad BIN number" . PHP_EOL);
                }

                //Here the current character is a 1 or 0
                //Check if next is a x
                if($CurrentLine[$Ptr]=='0' && strtoupper($CurrentLine[$Ptr+1])=='X')
                {
                    //Move on pointer
                    $TempHexNumber = "";
                    $Ptr += 2;
                    while(strchr("0123456789AaBbCcDdEeFf",$CurrentLine[$Ptr]))
                    {
                        $TempHexNumber = $TempHexNumber . $CurrentLine[$Ptr];
                        $Ptr++;
                        if($Ptr >= strlen($CurrentLine))
                        break;
                    }
                    //We should now have a hex number
                    if($parseOptions->verboseMode)echo "Found hex number: ".strtoupper($TempHexNumber).PHP_EOL;
                    //Convert hex number to binary and write back into $TempBuffer
                    $chars = str_split(base_convert($TempHexNumber, 16, 2));
                    foreach($chars as $char)
                    {
                        //Multiply by 2
                        $TempBinNumber*=2;
                        //Add the 1 or 0
                        $TempBinNumber+=(int)$char;
                        //Write phyiscal number out
                        if(array_key_exists($char,$sinclairBasic))
                            $TempBuffer[] = $sinclairBasic[$char];
                    }
                    //Now continue as if we had a binary file.
                }
                else
                {
                    while((strcmp($CurrentLine[$Ptr],'0')==0) or (strcmp($CurrentLine[$Ptr],'1')==0))
                    {
                        //Multiply by 2
                        $TempBinNumber*=2;
                        //Add the 1 or 0
                        $TempBinNumber+=(int)$CurrentLine[$Ptr];
                        //Write phyiscal number out
                        if(array_key_exists($CurrentLine[$Ptr],$sinclairBasic))
                            $TempBuffer[] = $sinclairBasic[$CurrentLine[$Ptr]];
                        //Move to next number
                        $Ptr++;
                        if($Ptr >= strlen($CurrentLine))
                        break;
                    }
                }

                //Sinclair basic then stores the value of the binary number after the physical representation
                if($parseOptions->verboseMode)echo "Temp number = " . $TempBinNumber . PHP_EOL;
                $exponentMantissaArray = frexp($TempBinNumber,$parseOptions->subMachine);
                foreach($exponentMantissaArray as $element)
                {
                    $TempBuffer[] = $element;
                }
                continue;
            }
            //Check for DEF it is either KEYWORD DEF FN or variable def
            if(strcasecmp($TextBuffer,"DEF") == 0)
            {
                //Set TempPtr to current location we will need this to go back to if it is a variable named DEF
                $TempPtr = $Ptr;
                $Ptr++;
                while((!ctype_alpha($CurrentLine[$Ptr])))
                {
                    $Ptr++;
                    if($Ptr >= strlen($CurrentLine))
                        break;
                }

                while((ctype_alpha($CurrentLine[$Ptr])))
                {
                    $TextBuffer2=$TextBuffer2 . $CurrentLine[$Ptr];
                    $Ptr++;
                }
                if(strcasecmp($TextBuffer2,"FN") == 0)
                {
                    $TextBuffer=$TextBuffer ." ". $TextBuffer2;
                    if(array_key_exists(strtoupper($TextBuffer),$sinclairBasicKeywords))
                        $TempBuffer[] = $sinclairBasicKeywords[strtoupper($TextBuffer)];
                    if($parseOptions->verboseMode)echo "Found keyword: ".strtoupper($TextBuffer).PHP_EOL;
                    $Ptr++;
                    continue;
                }
                else
                {
                    //It wasn't a keyword so reset Ptr
                    if($parseOptions->verboseMode)echo "Found DEF, but not followed by FN. Reseting pointer. ".PHP_EOL;
                    $Ptr = $TempPtr;
                }
            }
            //Timex has a single ON ERR token; Spectrum NEXT tokenizes ON and ERROR separately.
            if($parseOptions->machineType == "TIMEX")
            {
                if(strcasecmp($TextBuffer,"ON") == 0)
                {
                    //Set TempPtr to current location we will need this to go back to if it is a variable named DEF
                    $TempPtr = $Ptr;
                    $Ptr++;
                    while((!ctype_alpha($CurrentLine[$Ptr])))
                    {
                        $Ptr++;
                        if($Ptr >= strlen($CurrentLine))
                            break;
                    }

                    while((ctype_alpha($CurrentLine[$Ptr])))
                    {
                        $TextBuffer2=$TextBuffer2 . $CurrentLine[$Ptr];
                        $Ptr++;
                    }
                    if(strcasecmp($TextBuffer2,"ERR") == 0)
                    {
                        $TextBuffer=$TextBuffer ." ". $TextBuffer2;
                        if(array_key_exists(strtoupper($TextBuffer),$sinclairBasicKeywords))
                            $TempBuffer[] = $sinclairBasicKeywords[strtoupper($TextBuffer)];
                        if($parseOptions->verboseMode)echo "Found keyword: ".strtoupper($TextBuffer).PHP_EOL;
                        $Ptr++;
                        continue;
                    }
                    else
                    {
                        //It wasn't a keyword so reset Ptr
                        if($parseOptions->verboseMode)echo "Found ON, but not followed by ERR. Reseting pointer. ".PHP_EOL;
                        $Ptr = $TempPtr;
                    }
                }
            }

            //Check if matches token array if so write to file
            if(array_key_exists(strtoupper($TextBuffer),$sinclairBasicKeywords))
            {
                $TempBuffer[] = $sinclairBasicKeywords[strtoupper($TextBuffer)];
                //Eat up a space if there is a space following
                if(ctype_space($CurrentLine[$Ptr]))
                    $Ptr++;
                if($parseOptions->verboseMode)echo "Found keyword: ".strtoupper($TextBuffer).PHP_EOL;
                $TextBuffer = "";
                continue;
            }

            //If we are here it must be a variable
            //Write what we have to the output file and clear the buffer

            $chars = str_split($TextBuffer,1);
            foreach($chars as $char)
            {
                if(array_key_exists($char,$sinclairBasic))
                {
                    if($parseOptions->caseSensitive)
                    {
                        $TempBuffer[] = $sinclairBasic[$char];
                    }
                    else
                    {
                        $TempBuffer[] = $sinclairBasic[strtoupper($char)];
                    }
                }
            }

            $TextBuffer = "";

            //we might have more of the same variable if it ends in a number or contains spaces e.g. Dog Faced Boy 23 which is legal in Sinclair Basic

            while((ctype_alpha($CurrentLine[$Ptr])) or (ctype_digit($CurrentLine[$Ptr])) or (ctype_space($CurrentLine[$Ptr])))
            {
                if(!(ctype_space($CurrentLine[$Ptr])))
                {
                    $TextBuffer=$TextBuffer . $CurrentLine[$Ptr];
                    if($parseOptions->verboseMode)echo "Start of variable output ptr value: ".$CurrentLine[$Ptr].PHP_EOL;
                    if($parseOptions->verboseMode)echo "Start of variable output TestBuffer: ".$TextBuffer.PHP_EOL;
                }
                else
                {
                    //Check if we have reached a key word
                    if(array_key_exists(strtoupper($TextBuffer),$sinclairBasicKeywords))
                    {
                        if($parseOptions->verboseMode)echo "Found keyword while searching variables: ".strtoupper($TextBuffer).PHP_EOL;
                        $TempBuffer[] = $sinclairBasicKeywords[strtoupper($TextBuffer)];
                        $TextBuffer = "";
                        if($Ptr+1 < strlen($CurrentLine))
                            $Ptr++;
                        continue 2;
                    }
                    else
                    {
                        //The rest should be variable write it out and clear buffer

                        if($parseOptions->verboseMode)echo "Writing TestBuffer: ".$TextBuffer.PHP_EOL;
                        $chars = str_split($TextBuffer,1);
                        foreach($chars as $char)
                        {
                            if(array_key_exists($char,$sinclairBasic))
                            {
                                if($parseOptions->caseSensitive)
                                {
                                    $TempBuffer[] = $sinclairBasic[$char];
                                }
                                else
                                {
                                    $TempBuffer[] = $sinclairBasic[strtoupper($char)];
                                }
                            }
                        }
                        $TextBuffer = "";
                    }
                }
                $Ptr++;
                if($Ptr == strlen($CurrentLine))
                {
                    //Break here so we can write variable to buffer
                    break;
                }
            }
        }
        //Flush buffer
        $chars = str_split($TextBuffer,1);
        foreach($chars as $char)
        {
            if(array_key_exists($char,$sinclairBasic))
            {
                if($parseOptions->caseSensitive)
                {
                    $TempBuffer[] = $sinclairBasic[$char];
                }
                else
                {
                    $TempBuffer[] = $sinclairBasic[strtoupper($char)];
                }
            }

        }
        $TextBuffer = "";
        //Hopefully we have dealt with anynumbers on the end of variable names so now convert any variables
        if(!$InString && (ctype_digit($CurrentLine[$Ptr]) or $CurrentLine[$Ptr] == "."))
        {
            $TempNumberBuffer="";
            while(ctype_digit($CurrentLine[$Ptr]) or (strcmp($CurrentLine[$Ptr], ".") == 0) or (strcmp($CurrentLine[$Ptr], "e")==0))
            {
                $TempNumberBuffer = $TempNumberBuffer . $CurrentLine[$Ptr];
                if(array_key_exists($CurrentLine[$Ptr],$sinclairBasic))
                    $TempBuffer[] = $sinclairBasic[$CurrentLine[$Ptr]];
                $Ptr++;
                if($Ptr >= strlen($CurrentLine))
                    break;
            }
            if($parseOptions->verboseMode)echo "Temp number buffer =".$TempNumberBuffer .PHP_EOL;
            $exponentMantissaArray = frexp(floatval($TempNumberBuffer),$parseOptions->subMachine);
            foreach($exponentMantissaArray as $element)
            {
                $TempBuffer[] = $element;
            }
            continue;
        }

        //If not inside a string and we have got this far everything else must be directly translatable
        if(!$InString)
        {
            //Check for awkward characters like <=,>= & <>
            if(strchr("<>*\"",$CurrentLine[$Ptr]))
            {
                switch($CurrentLine[$Ptr])
                {
                    case "<":
                        if(strcmp(">" ,$CurrentLine[$Ptr+1])== 0)
                        {
                            $TempBuffer[] = $sinclairBasic[$CurrentLine[$Ptr].$CurrentLine[$Ptr+1]];
                            if($parseOptions->verboseMode)echo "Ptr =" . $CurrentLine[$Ptr] . "Ptr+1 =" . $CurrentLine[$Ptr+1] . "Sinclairbasic returns: ". $sinclairBasic[$CurrentLine[$Ptr].$CurrentLine[$Ptr+1]];
                            $Ptr=$Ptr+2;
                            continue 2;
                        }
                    else if (strcmp("=" ,$CurrentLine[$Ptr+1])== 0)
                    {
                        $TempBuffer[] = $sinclairBasic[$CurrentLine[$Ptr].$CurrentLine[$Ptr+1]];
                        if($parseOptions->verboseMode)echo "Ptr =" . $CurrentLine[$Ptr] . "Ptr+1 =" . $CurrentLine[$Ptr+1] . "Sinclairbasic returns: ". $sinclairBasic[$CurrentLine[$Ptr].$CurrentLine[$Ptr+1]];
                        $Ptr=$Ptr+2;
                        continue 2;
                    }
                    case ">":
                        if (strcmp("=" ,$CurrentLine[$Ptr+1])== 0)
                    {
                        $TempBuffer[] = $sinclairBasic[$CurrentLine[$Ptr].$CurrentLine[$Ptr+1]];
                        if($parseOptions->verboseMode)echo "Ptr =" . $CurrentLine[$Ptr] . "Ptr+1 =" . $CurrentLine[$Ptr+1] . "Sinclairbasic returns: ". $sinclairBasic[$CurrentLine[$Ptr].$CurrentLine[$Ptr+1]];
                        $Ptr=$Ptr+2;
                        continue 2;
                    }
                    case "*":
                    if (strcmp("*" ,$CurrentLine[$Ptr])== 0 and strcmp("*" ,$CurrentLine[$Ptr+1])== 0)
                    {
                        $TempBuffer[] = $sinclairBasic[$CurrentLine[$Ptr].$CurrentLine[$Ptr+1]];
                        if($parseOptions->verboseMode)echo "Ptr =" . $CurrentLine[$Ptr] . "Ptr+1 =" . $CurrentLine[$Ptr+1] . "Sinclairbasic returns: ". $sinclairBasic[$CurrentLine[$Ptr].$CurrentLine[$Ptr+1]];
                        $Ptr=$Ptr+2;
                        continue 2;
                    }
                    case "\"":
                    if (strcmp("\"" ,$CurrentLine[$Ptr])== 0 and strcmp("\"" ,$CurrentLine[$Ptr+1])== 0)
                    {
                        $TempBuffer[] = $sinclairBasic[$CurrentLine[$Ptr].$CurrentLine[$Ptr+1]];
                        if($parseOptions->verboseMode)echo "Ptr =" . $CurrentLine[$Ptr] . "Ptr+1 =" . $CurrentLine[$Ptr+1] . "Sinclairbasic returns: ". $sinclairBasic[$CurrentLine[$Ptr].$CurrentLine[$Ptr+1]];
                        $Ptr=$Ptr+2;
                        continue 2;
                    }
                }
            }
            //If zx81 or zx80 also need to check ** and ""
            if($parseOptions->machineType == "ZX80"  or $parseOptions->subMachine == "ZX81")
            {
                //Check for awkward characters like **,"" raise to power of and display file quotes
                if(strchr("*\"",$CurrentLine[$Ptr]))
                {
                    switch($CurrentLine[$Ptr])
                    {
                        case "*":
                            if (strcmp("*" ,$CurrentLine[$Ptr])== 0 and strcmp("*" ,$CurrentLine[$Ptr+1])== 0)
                            {
                                $TempBuffer[] = $sinclairBasic[$CurrentLine[$Ptr].$CurrentLine[$Ptr+1]];
                                if($parseOptions->verboseMode)echo "Ptr =" . $CurrentLine[$Ptr] . "Ptr+1 =" . $CurrentLine[$Ptr+1] . "Sinclairbasic returns: ". $sinclairBasic[$CurrentLine[$Ptr].$CurrentLine[$Ptr+1]];
                                $Ptr=$Ptr+2;
                                continue 2;
                            }
                        case "\"":
                            if (strcmp("\"" ,$CurrentLine[$Ptr])== 0 and strcmp("\"" ,$CurrentLine[$Ptr+1])== 0)
                            {
                                $TempBuffer[] = $sinclairBasic[$CurrentLine[$Ptr].$CurrentLine[$Ptr+1]];
                                if($parseOptions->verboseMode)echo "Ptr =" . $CurrentLine[$Ptr] . "Ptr+1 =" . $CurrentLine[$Ptr+1] . "Sinclairbasic returns: ". $sinclairBasic[$CurrentLine[$Ptr].$CurrentLine[$Ptr+1]];
                                $Ptr=$Ptr+2;
                                continue 2;
                            }
                    }
                }
            }
            //Anything left just converts directly
            if(!ctype_space($CurrentLine[$Ptr]))
                if(array_key_exists($CurrentLine[$Ptr],$sinclairBasic))
                    $TempBuffer[] = $sinclairBasic[$CurrentLine[$Ptr]];
        }
        $Ptr++;
    }
    //Add endline
    $TempBuffer[] = $parseOptions->lineEnding;
    if($parseOptions->machineType != "ZX80")
    {
        //Line length = size of the array minus 2 for the line number and the line size
        $TempLineLength = count($TempBuffer) - 4;
        // Add line length to array elements
        $TempBuffer[2] = ($TempLineLength & 0xff);
        $TempBuffer[3] = ($TempLineLength & 0xff00) >> 8;
    }
    if($parseOptions->verboseMode)
    {
        for($x = 0; $x < count($TempBuffer); $x++)
        {
            if($parseOptions->verboseMode)echo $TempBuffer[$x] . " ";
        }
        if($parseOptions->verboseMode)echo  " String length: " . count($TempBuffer) . PHP_EOL;
    }
    //Write to file byte by byte
    for($x = 0; $x < count($TempBuffer); $x++)
    {
        fputs($OutputFile, chr($TempBuffer[$x]), 1);
    }
    //Write Spectrum Header

}
fclose($OutputFile);

//On the Spectrum family the variables follow the program in the same block, the header says where the program ends
$parseOptions->programLength = -1;
if($parseOptions->machineType === "SPECTRUM16K"
    && in_array($parseOptions->outputFormat, array("TAP", "RAW", "DOS"), true))
{
    clearstatcache();
    $storedBasicBytes = filesize($parseOptions->outputFilename) + count($parseOptions->VARS);
    if($storedBasicBytes > SPECTRUM16K_MAX_BASIC_BYTES)
    {
        @unlink($parseOptions->outputFilename);
        Error("Spectrum 16K program and stored variables exceed the approximate 9,013-byte BASIC area.");
    }
}
if(count($parseOptions->VARS) > 0 && $parseOptions->subMachine == "SPECTRUM" && in_array($parseOptions->outputFormat, array("TAP","RAW","DOS")))
{
    clearstatcache();
    $parseOptions->programLength = filesize($parseOptions->outputFilename);
    if($parseOptions->programLength + count($parseOptions->VARS) > 65000)
        Error("The program and its variables are too big for one block.");
    file_put_contents($parseOptions->outputFilename, implode('', array_map('chr', $parseOptions->VARS)), FILE_APPEND);
    clearstatcache(); //The header code reads the new file size
}

//Now we append the spectrum header and write file
switch($parseOptions->outputFormat)
{
    case "TAP" :
        prependSpectrumTapeHeader($parseOptions);
        break;
    case "RAW" :
        //Do nothing as file has already been written
        break;
    case "DOS" :
        prependPlus3Header($parseOptions->outputFilename,$parseOptions);
        break;
    case "P81" :
        prependZX81TapeHeader($parseOptions,$sinclairBasic);
        break;
    case "O80" :
        prependZX80TapeHeader($parseOptions,$sinclairBasic);
        break;
    case "LAMBDA":
        prependLambdaTapeHeader($parseOptions,$sinclairBasic);
        break;
}

if($parseOptions->outputTZX)
{
    //SAnitY ChEckS
    if($parseOptions->machineType != "SPECTRUM" and $parseOptions->machineType != "SPECTRUM16K" and $parseOptions->machineType != "TIMEX")
        Error("TZX file type is only supported for SPECTRUM and TIMEX Tape based outputs.");
    else
        prependTZXHeader($parseOptions);
}

if($parseOptions->outputWav)
    writeWavFile($parseOptions, $sinclairBasic);

if(WEB_MODE)
    webFinish($parseOptions);

/*
TO DO

IF THEN needs a special case - DONE

IF is48 THEN GOTO is currently reading is48THENGOTO as a variable if there is an IF we need to stop variable reading if there is a THEN with space either side - DONE

This works l$>64, this doesn't l$<64 - DONE

Floats, Binary and Integers insert value - DONE?

Add ability to use HEX afer BIN - DONE

Deal with split lines - DONE?

DEF FN - DONE?

Maybe allow SCREEN$ without a space between keyword and () - DONE

FUTURE

Add PLUS 3 - ?DONE

Add ZX81 - ?DONE

Add ZX80 - ?DONE

Expand Spectrum NEXT BASIC feature coverage

Future

Lambda support, Timex, etc

TZX Support

Add filename endings .P,.O,.TAP,.TZX



Output WAV support



TO DO

4. Fix autorun address (for ZX81,Lambda, ZX80?)*/

?>