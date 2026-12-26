<?php

namespace App\Support;

/**
 * مدة الفيديو بالثواني من رأس الملف، بلا ffmpeg (TAS-2970):
 * MP4 وMOV من صندوق mvhd داخل moov، وWebM من عنصر Duration داخل Segment › Info.
 * يُرجع null إن تعذّرت القراءة، فيُرفض الملف.
 */
class VideoProbe
{
    public static function seconds(string $path): ?float
    {
        $f = @fopen($path, 'rb');
        if (! $f) {
            return null;
        }
        try {
            $head = (string) fread($f, 8);
            if (strlen($head) < 8) {
                return null;
            }
            if (substr($head, 0, 4) === "\x1A\x45\xDF\xA3") {
                return self::webm($f);
            }

            return self::mp4($f, 0, fstat($f)['size']);
        } finally {
            fclose($f);
        }
    }

    /** يمر على صناديق MP4 بين $from و$to، ويدخل moov حتى يجد mvhd */
    private static function mp4($f, int $from, int $to): ?float
    {
        $pos = $from;
        while ($pos + 8 <= $to) {
            fseek($f, $pos);
            $h = (string) fread($f, 8);
            if (strlen($h) < 8) {
                return null;
            }
            $size = unpack('N', substr($h, 0, 4))[1];
            $type = substr($h, 4, 4);
            $headLen = 8;
            if ($size === 1) {
                $big = unpack('J', (string) fread($f, 8))[1];
                $size = (int) $big;
                $headLen = 16;
            } elseif ($size === 0) {
                $size = $to - $pos;
            }
            if ($size < $headLen) {
                return null;
            }
            if ($type === 'moov') {
                return self::mp4($f, $pos + $headLen, $pos + $size);
            }
            if ($type === 'mvhd') {
                $body = (string) fread($f, 32);
                $v = ord($body[0] ?? "\0");
                [$scale, $dur] = $v === 1
                    ? [unpack('N', substr($body, 20, 4))[1], unpack('J', substr($body, 24, 8))[1]]
                    : [unpack('N', substr($body, 12, 4))[1], unpack('N', substr($body, 16, 4))[1]];

                return $scale > 0 ? $dur / $scale : null;
            }
            $pos += $size;
        }

        return null;
    }

    private static function webm($f): ?float
    {
        fseek($f, 0);
        [, $size] = self::element($f) ?? [null, null]; // رأس EBML
        if ($size === null) {
            return null;
        }
        fseek($f, $size, SEEK_CUR);
        $seg = self::element($f);
        if (! $seg || $seg[0] !== 0x18538067) {
            return null;
        }
        // أبناء Segment حتى Info (يأتي عادة بعد SeekHead مباشرة)
        for ($i = 0; $i < 20; $i++) {
            $el = self::element($f);
            if (! $el) {
                return null;
            }
            [$id, $len] = $el;
            if ($id !== 0x1549A966) {
                if ($len === null || $id === 0x1F43B675) { // حجم مجهول أو بدأت المقاطع ولم نجد Info
                    return null;
                }
                fseek($f, $len, SEEK_CUR);

                continue;
            }
            $end = ftell($f) + $len;
            $scale = 1000000;
            $dur = null;
            while (ftell($f) < $end && ($c = self::element($f))) {
                [$cid, $clen] = $c;
                $data = (string) fread($f, (int) $clen);
                if ($cid === 0x2AD7B1) {
                    $scale = (int) hexdec(bin2hex($data));
                } elseif ($cid === 0x4489) {
                    $dur = $clen === 4 ? unpack('G', $data)[1] : ($clen === 8 ? unpack('E', $data)[1] : null);
                }
            }

            return $dur !== null && $scale > 0 ? $dur * $scale / 1e9 : null;
        }

        return null;
    }

    /** يقرأ رأس عنصر EBML: [المعرّف بعلامته، الحجم أو null إن كان مجهولًا] */
    private static function element($f): ?array
    {
        $id = self::vint($f, true);
        if ($id === null) {
            return null;
        }
        $len = self::vint($f, false, $unknown);

        return $len === null && ! $unknown ? null : [$id, $unknown ? null : $len];
    }

    private static function vint($f, bool $keepMarker, ?bool &$unknown = false): ?int
    {
        $unknown = false;
        $first = fread($f, 1);
        if ($first === '' || $first === false) {
            return null;
        }
        $b = ord($first);
        $len = 1;
        while ($len <= 8 && ! ($b & (0x80 >> ($len - 1)))) {
            $len++;
        }
        if ($len > 8) {
            return null;
        }
        $value = $keepMarker ? $b : $b & (0xFF >> $len);
        $allOnes = ($b & (0xFF >> $len)) === (0xFF >> $len);
        for ($i = 1; $i < $len; $i++) {
            $c = ord((string) fread($f, 1));
            $allOnes = $allOnes && $c === 0xFF;
            $value = ($value << 8) | $c;
        }
        if (! $keepMarker && $allOnes) {
            $unknown = true;
        }

        return $value;
    }
}
