<?php

namespace App\Support;

use InvalidArgumentException;

final class Utf8Text
{
    public static function requireValid(string $value): string
    {
        if (! mb_check_encoding($value, 'UTF-8')) {
            throw new InvalidArgumentException('Invalid text encoding. Save the file as CSV UTF-8 or upload an Excel workbook. No invalid bytes were replaced.');
        }
        return $value;
    }

    /** Decode only an explicit BOM; never guess the encoding of customer data. */
    public static function decodeFile(string $bytes): string
    {
        foreach (["\x00\x00\xFE\xFF" => 'UTF-32BE', "\xFF\xFE\x00\x00" => 'UTF-32LE', "\xEF\xBB\xBF" => 'UTF-8', "\xFE\xFF" => 'UTF-16BE', "\xFF\xFE" => 'UTF-16LE'] as $bom => $encoding) {
            if (! str_starts_with($bytes, $bom)) continue;
            $bytes = substr($bytes, strlen($bom));
            if (! mb_check_encoding($bytes, $encoding)) throw new InvalidArgumentException('Invalid '.$encoding.' text. Export the file again as CSV UTF-8.');
            return self::requireValid($encoding === 'UTF-8' ? $bytes : mb_convert_encoding($bytes, 'UTF-8', $encoding));
        }
        return self::requireValid($bytes);
    }

    public static function cell(mixed $value): string
    {
        return trim(self::requireValid((string) ($value ?? '')));
    }

    public static function csvRows(string $path): array
    {
        $bytes = file_get_contents($path);
        if ($bytes === false) throw new InvalidArgumentException('Cannot read the uploaded CSV.');
        $text = self::decodeFile($bytes);
        $firstLine = strtok($text, "\r\n") ?: '';
        $delimiter = ',';
        $columns = 1;
        foreach ([',', ';', "\t"] as $candidate) {
            $count = count(str_getcsv($firstLine, $candidate, '"', ''));
            if ($count > $columns) { $delimiter = $candidate; $columns = $count; }
        }
        $stream = fopen('php://temp', 'w+');
        try {
            fwrite($stream, $text);
            rewind($stream);
            $rows = [];
            while (($row = fgetcsv($stream, 0, $delimiter, '"', '')) !== false) {
                if (count(array_filter($row, fn ($cell) => $cell !== null && trim($cell) !== '')) > 0) $rows[] = array_map(self::cell(...), $row);
            }
            return $rows;
        } finally {
            fclose($stream);
        }
    }
}
