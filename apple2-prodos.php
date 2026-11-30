<?php

// Creates a non-bootable 140 KB ProDOS volume with one Applesoft BASIC file.

function apple2ProDosFilename($filename)
{
    $name = strtoupper(pathinfo($filename, PATHINFO_FILENAME));
    $name = preg_replace('/[^A-Z0-9.]/', '.', $name);
    $name = trim($name, '.');
    if($name === "")
        $name = "PROGRAM";
    if(!preg_match('/^[A-Z]/', $name))
        $name = "P".$name;
    return substr($name, 0, 15);
}

function apple2ProDosBuildDisk($program, $filename)
{
    $blockSize = 512;
    $totalBlocks = 280;
    $volumeDirectoryStart = 2;
    $bitmapBlock = 6;
    $fileName = apple2ProDosFilename($filename);
    $programLength = strlen($program);
    if($programLength < 1 || $programLength > 0xFFFFFF)
        Error("Apple II ProDOS Applesoft files must be between 1 and 16777215 bytes.");

    $dataBlockCount = (int)ceil($programLength / $blockSize);
    $isSapling = $programLength > $blockSize;
    $blocksUsed = $dataBlockCount + ($isSapling ? 1 : 0);
    $firstAllocatedBlock = 7;
    $lastAllocatedBlock = $firstAllocatedBlock + $blocksUsed - 1;
    if($lastAllocatedBlock >= $totalBlocks || ($isSapling && $dataBlockCount > 256))
        Error("Apple II Applesoft file does not fit on a 140 KB ProDOS disk.");

    $disk = str_repeat("\0", $totalBlocks * $blockSize);
    $writeBlock = function($blockNumber, $contents) use (&$disk, $blockSize, $totalBlocks) {
        if($blockNumber < 0 || $blockNumber >= $totalBlocks || strlen($contents) !== $blockSize)
            Error("Apple II ProDOS disk block is out of range or has an invalid size.");
        $disk = substr_replace($disk, $contents, $blockNumber * $blockSize, $blockSize);
    };

    // Four linked directory blocks, with the volume header and first file entry in block 2.
    for($blockNumber = $volumeDirectoryStart; $blockNumber < 6; $blockNumber++)
    {
        $directory = str_repeat("\0", $blockSize);
        $directory = substr_replace(
            $directory,
            pack('v2', $blockNumber === $volumeDirectoryStart ? 0 : $blockNumber - 1,
                $blockNumber < 5 ? $blockNumber + 1 : 0),
            0,
            4
        );
        $writeBlock($blockNumber, $directory);
    }

    $volumeHeader = chr(0xF0 | strlen("BATOCOPRODOS"));
    $volumeHeader .= str_pad("BATOCOPRODOS", 15, "\0");
    $volumeHeader .= str_repeat("\0", 8);
    $volumeHeader .= str_repeat("\0", 4); // creation date and time
    $volumeHeader .= pack('v', 0); // version and minimum version
    $volumeHeader .= chr(0xE3); // destroy, rename, write, and read access
    $volumeHeader .= chr(0x27); // directory entry length
    $volumeHeader .= chr(13); // entries per directory block
    $volumeHeader .= pack('v', 1); // active file count
    $volumeHeader .= pack('v', $bitmapBlock);
    $volumeHeader .= pack('v', $totalBlocks);
    $volumeHeader = str_pad($volumeHeader, 39, "\0");
    $disk = substr_replace($disk, $volumeHeader, $volumeDirectoryStart * $blockSize + 4, 39);

    $keyBlock = $firstAllocatedBlock;
    $dataStartBlock = $firstAllocatedBlock + ($isSapling ? 1 : 0);
    if($isSapling)
    {
        $index = str_repeat("\0", $blockSize);
        for($indexNumber = 0; $indexNumber < $dataBlockCount; $indexNumber++)
        {
            $dataBlock = $dataStartBlock + $indexNumber;
            $index[$indexNumber] = chr($dataBlock & 0xFF);
            $index[256 + $indexNumber] = chr(($dataBlock >> 8) & 0xFF);
        }
        $writeBlock($keyBlock, $index);
    }

    for($dataIndex = 0; $dataIndex < $dataBlockCount; $dataIndex++)
    {
        $chunk = substr($program, $dataIndex * $blockSize, $blockSize);
        $writeBlock($dataStartBlock + $dataIndex, str_pad($chunk, $blockSize, "\0"));
    }

    $entry = chr(($isSapling ? 0x20 : 0x10) | strlen($fileName));
    $entry .= str_pad($fileName, 15, "\0");
    $entry .= chr(0xFC); // Applesoft BASIC
    $entry .= pack('v', $keyBlock);
    $entry .= pack('v', $blocksUsed);
    $entry .= substr(pack('V', $programLength), 0, 3);
    $entry .= str_repeat("\0", 4); // creation date and time
    $entry .= pack('v', 0); // version and minimum version
    $entry .= chr(0xE3);
    $entry .= pack('v', 0x0801); // Applesoft load address
    $entry .= str_repeat("\0", 4); // modification date and time
    $entry .= pack('v', $volumeDirectoryStart);
    $entry = str_pad($entry, 39, "\0");
    $disk = substr_replace($disk, $entry, $volumeDirectoryStart * $blockSize + 4 + 39, 39);

    // A set bit means free; bit 7 is the lowest-numbered block in each byte.
    $bitmap = str_repeat("\0", $blockSize);
    for($blockNumber = $lastAllocatedBlock + 1; $blockNumber < $totalBlocks; $blockNumber++)
    {
        $byteOffset = (int)floor($blockNumber / 8);
        $bitMask = 0x80 >> ($blockNumber % 8);
        $bitmap[$byteOffset] = chr(ord($bitmap[$byteOffset]) | $bitMask);
    }
    $writeBlock($bitmapBlock, $bitmap);

    return $disk;
}
