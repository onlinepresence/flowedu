<?php

declare(strict_types=1);

namespace App\Services\Sms;

/**
 * SMS length/segment counting. One credit = one segment at mNotify.
 *
 * GSM-7: 160 chars single, 153 per part when multipart.
 * UCS-2 (any non-GSM character): 70 chars single, 67 per part.
 */
final class SmsSegments
{
    private const GSM7_BASIC = "@£\$¥èéùìòÇ\nØø\rÅåΔ_ΦΓΛΩΠΨΣΘΞÆæßÉ !\"#¤%&'()*+,-./0123456789:;<=>?¡ABCDEFGHIJKLMNOPQRSTUVWXYZÄÖÑÜ§¿abcdefghijklmnopqrstuvwxyzäöñüà";

    private const GSM7_EXTENSION = '^{}[]~|€';

    /**
     * @return array{encoding: string, length: int, segments: int, per_segment: int}
     */
    public static function count(string $message): array
    {
        $isGsm = true;
        foreach (mb_str_split($message) as $char) {
            if (! str_contains(self::GSM7_BASIC, $char) && ! str_contains(self::GSM7_EXTENSION, $char)) {
                $isGsm = false;
                break;
            }
        }

        if ($isGsm) {
            $length = 0;
            foreach (mb_str_split($message) as $char) {
                $length += str_contains(self::GSM7_EXTENSION, $char) ? 2 : 1;
            }

            $perSegment = $length <= 160 ? 160 : 153;
            $segments = $length === 0 ? 0 : (int) ceil($length / $perSegment);

            return ['encoding' => 'gsm7', 'length' => $length, 'segments' => max(1, $segments), 'per_segment' => $perSegment];
        }

        // UTF-16 code units (emoji count as 2).
        $length = (int) (strlen((string) mb_convert_encoding($message, 'UTF-16LE', 'UTF-8')) / 2);
        $perSegment = $length <= 70 ? 70 : 67;
        $segments = $length === 0 ? 0 : (int) ceil($length / $perSegment);

        return ['encoding' => 'ucs2', 'length' => $length, 'segments' => max(1, $segments), 'per_segment' => $perSegment];
    }
}
