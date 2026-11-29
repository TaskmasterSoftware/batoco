<?php

// Creates a non-bootable 35-track DOS 3.3 data disk with one BASIC file.

function apple2Dos33Offset($track, $sector)
{
    return ($track * 16 + $sector) * 256;
}

function apple2Dos33Filename($filename)
{
    $name = strtoupper(pathinfo($filename, PATHINFO_FILENAME));
    $name = preg_replace('/[^A-Z0-9._-]/', '_', $name);
    $name = trim($name, " ._-");
    if($name === "")
        $name = "PROGRAM";
    if(strlen($name) > 30)
        $name = substr($name, 0, 30);
    $encoded = "";
    foreach(str_split($name) as $character)
        $encoded .= chr(ord($character) | 0x80);
    return str_pad($encoded, 30, "\xA0");
}

function apple2Dos33BuildDisk($file, $filename, $fileType = 0x01)
{
    $diskTracks = 35;
    $sectorsPerTrack = 16;
    $sectorSize = 256;
    $catalogTrack = 17;
    $catalogSector = 15;
    $vtocSector = 0;
    $pairsPerList = 122;
    $totalSectors = $diskTracks * $sectorsPerTrack;
    if(strlen($file) === 0 || strlen($file) > 65535)
        Error("Apple II BASIC disk files must be between 1 and 65535 bytes.");
    if(!in_array($fileType, array(0x01, 0x02), true))
        Error("Apple II DOS 3.3 disks support Integer BASIC or Applesoft BASIC files only.");

    // Keep tracks 0-2 reserved as system tracks and track 17 for DOS metadata.
    $available = array();
    for($track = 3; $track < $catalogTrack; $track++)
        for($sector = 0; $sector < $sectorsPerTrack; $sector++)
            $available[] = array($track, $sector);
    for($track = $catalogTrack + 1; $track < $diskTracks; $track++)
        for($sector = 0; $sector < $sectorsPerTrack; $sector++)
            $available[] = array($track, $sector);

    $dataSectorCount = (int)ceil(strlen($file) / $sectorSize);
    $listSectorCount = (int)ceil($dataSectorCount / $pairsPerList);
    if($dataSectorCount + $listSectorCount > count($available))
        Error("Apple II BASIC file does not fit on a DOS 3.3 disk.");

    $trackSectorLists = array_slice($available, 0, $listSectorCount);
    $dataSectors = array_slice($available, $listSectorCount, $dataSectorCount);
    $allocated = array();
    foreach(array_merge($trackSectorLists, $dataSectors) as $trackSector)
        $allocated[$trackSector[0].":".$trackSector[1]] = true;

    $disk = str_repeat("\0", $totalSectors * $sectorSize);
    for($listIndex = 0; $listIndex < $listSectorCount; $listIndex++)
    {
        $list = str_repeat("\0", $sectorSize);
        if(isset($trackSectorLists[$listIndex + 1]))
        {
            $list[1] = chr($trackSectorLists[$listIndex + 1][0]);
            $list[2] = chr($trackSectorLists[$listIndex + 1][1]);
        }
        $list = substr_replace($list, pack('v', $listIndex * $pairsPerList), 5, 2);
        $firstDataIndex = $listIndex * $pairsPerList;
        $lastDataIndex = min($firstDataIndex + $pairsPerList, $dataSectorCount);
        for($dataIndex = $firstDataIndex; $dataIndex < $lastDataIndex; $dataIndex++)
        {
            $pairOffset = 0x0C + ($dataIndex - $firstDataIndex) * 2;
            $list[$pairOffset] = chr($dataSectors[$dataIndex][0]);
            $list[$pairOffset + 1] = chr($dataSectors[$dataIndex][1]);
        }
        $listOffset = apple2Dos33Offset($trackSectorLists[$listIndex][0], $trackSectorLists[$listIndex][1]);
        $disk = substr_replace($disk, $list, $listOffset, $sectorSize);
    }

    for($dataIndex = 0; $dataIndex < $dataSectorCount; $dataIndex++)
    {
        $chunk = substr($file, $dataIndex * $sectorSize, $sectorSize);
        $chunk = str_pad($chunk, $sectorSize, "\0");
        $sectorOffset = apple2Dos33Offset($dataSectors[$dataIndex][0], $dataSectors[$dataIndex][1]);
        $disk = substr_replace($disk, $chunk, $sectorOffset, $sectorSize);
    }

    $catalog = str_repeat("\0", $sectorSize);
    $catalog[1] = "\0";
    $catalog[2] = "\0";
    $entry = chr($trackSectorLists[0][0]).chr($trackSectorLists[0][1]).chr($fileType);
    $entry .= apple2Dos33Filename($filename);
    $entry .= pack('v', $dataSectorCount + $listSectorCount);
    $catalog = substr_replace($catalog, $entry, 0x0B, strlen($entry));
    $catalogOffset = apple2Dos33Offset($catalogTrack, $catalogSector);
    $disk = substr_replace($disk, $catalog, $catalogOffset, $sectorSize);

    $vtoc = str_repeat("\0", $sectorSize);
    $vtoc[0] = "\x04";
    $vtoc[1] = chr($catalogTrack);
    $vtoc[2] = chr($catalogSector);
    $vtoc[3] = "\x03";
    $vtoc[6] = "\x20"; // Volume 32, matching the supplied DOS 3.3 reference disk.
    $vtoc[0x27] = chr($pairsPerList);
    $lastAllocated = $dataSectors[count($dataSectors) - 1];
    $vtoc[0x30] = chr($lastAllocated[0]);
    $vtoc[0x31] = "\x01";
    $vtoc[0x34] = chr($diskTracks);
    $vtoc[0x35] = chr($sectorsPerTrack);
    $vtoc = substr_replace($vtoc, pack('v', $sectorSize), 0x36, 2);

    for($track = 0; $track < $diskTracks; $track++)
    {
        $bitmap = array(0, 0, 0, 0);
        if($track >= 3 && $track !== $catalogTrack)
        {
            for($sector = 0; $sector < $sectorsPerTrack; $sector++)
                $bitmap[(int)floor($sector / 8)] |= 1 << ($sector % 8);
        }
        for($sector = 0; $sector < $sectorsPerTrack; $sector++)
        {
            if(isset($allocated[$track.":".$sector]))
                $bitmap[(int)floor($sector / 8)] &= ~(1 << ($sector % 8));
        }
        $bitmapBytes = "";
        foreach($bitmap as $byte)
            $bitmapBytes .= chr($byte);
        $vtoc = substr_replace($vtoc, $bitmapBytes, 0x38 + $track * 4, 4);
    }

    $vtocOffset = apple2Dos33Offset($catalogTrack, $vtocSector);
    $disk = substr_replace($disk, $vtoc, $vtocOffset, $sectorSize);
    return $disk;
}
