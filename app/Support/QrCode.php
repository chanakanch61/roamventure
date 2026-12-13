<?php

namespace App\Support;

/**
 * Minimal QR Code encoder (byte mode, error correction level M, versions 1–10) that renders to SVG.
 * Enough for a URL of up to 213 bytes; built here so printed documents need no outside QR service.
 * Follows ISO/IEC 18004 the same way as Project Nayuki's reference encoder.
 */
class QrCode
{
    // Level M, indexed by version (index 0 unused).
    private const ECC_PER_BLOCK = [0, 10, 16, 26, 18, 24, 16, 18, 22, 22, 26];

    private const BLOCKS = [0, 1, 1, 1, 2, 2, 4, 4, 4, 5, 5];

    private int $version;

    private int $size;

    private array $modules = [];

    private array $isFunction = [];

    public static function svg(string $text, int $quiet = 4): string
    {
        $qr = new self($text);
        $size = $qr->size + $quiet * 2;
        $path = '';
        foreach ($qr->modules as $y => $row) {
            foreach ($row as $x => $dark) {
                if ($dark) {
                    $path .= 'M'.($x + $quiet).','.($y + $quiet).'h1v1h-1z';
                }
            }
        }

        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 '.$size.' '.$size.'" shape-rendering="crispEdges" role="img" aria-label="QR Code"><rect width="'.$size.'" height="'.$size.'" fill="#fff"/><path d="'.$path.'" fill="#000"/></svg>';
    }

    /** @return bool[][] rows of modules, true = dark */
    public static function matrix(string $text, ?int $mask = null): array
    {
        return (new self($text, $mask))->modules;
    }

    public function __construct(string $text, ?int $forceMask = null)
    {
        $bytes = array_values(unpack('C*', $text) ?: []);
        for ($ver = 1; $ver <= 10; $ver++) {
            $capacity = $this->dataCodewords($ver) * 8;
            $needed = 4 + ($ver < 10 ? 8 : 16) + count($bytes) * 8;
            if ($needed <= $capacity) {
                break;
            }
        }
        if ($ver > 10) {
            throw new \InvalidArgumentException('Text too long for QR code');
        }
        $this->version = $ver;
        $this->size = $ver * 4 + 17;
        $this->modules = array_fill(0, $this->size, array_fill(0, $this->size, false));
        $this->isFunction = $this->modules;

        $bits = [];
        $push = function (int $value, int $len) use (&$bits) {
            for ($i = $len - 1; $i >= 0; $i--) {
                $bits[] = ($value >> $i) & 1;
            }
        };
        $push(4, 4);
        $push(count($bytes), $ver < 10 ? 8 : 16);
        foreach ($bytes as $b) {
            $push($b, 8);
        }
        $capacity = $this->dataCodewords($ver) * 8;
        $push(0, min(4, $capacity - count($bits)));
        $push(0, (8 - count($bits) % 8) % 8);
        for ($pad = 0xEC; count($bits) < $capacity; $pad ^= 0xEC ^ 0x11) {
            $push($pad, 8);
        }
        $data = [];
        foreach (array_chunk($bits, 8) as $chunk) {
            $data[] = bindec(implode('', $chunk));
        }

        $this->drawFunctionPatterns();
        $this->drawCodewords($this->addEccAndInterleave($data));

        if ($forceMask === null) {
            $best = 0;
            $min = PHP_INT_MAX;
            for ($m = 0; $m < 8; $m++) {
                $this->applyMask($m);
                $this->drawFormatBits($m);
                $penalty = $this->penalty();
                if ($penalty < $min) {
                    $min = $penalty;
                    $best = $m;
                }
                $this->applyMask($m); // XOR undoes it
            }
            $forceMask = $best;
        }
        $this->applyMask($forceMask);
        $this->drawFormatBits($forceMask);
    }

    private function rawDataModules(int $ver): int
    {
        $result = (16 * $ver + 128) * $ver + 64;
        if ($ver >= 2) {
            $align = intdiv($ver, 7) + 2;
            $result -= (25 * $align - 10) * $align - 55;
            if ($ver >= 7) {
                $result -= 36;
            }
        }

        return $result;
    }

    private function dataCodewords(int $ver): int
    {
        return intdiv($this->rawDataModules($ver), 8) - self::ECC_PER_BLOCK[$ver] * self::BLOCKS[$ver];
    }

    private function set(int $x, int $y, bool $dark): void
    {
        $this->modules[$y][$x] = $dark;
        $this->isFunction[$y][$x] = true;
    }

    private function drawFunctionPatterns(): void
    {
        $size = $this->size;
        for ($i = 0; $i < $size; $i++) {
            $this->set(6, $i, $i % 2 === 0);
            $this->set($i, 6, $i % 2 === 0);
        }
        foreach ([[3, 3], [$size - 4, 3], [3, $size - 4]] as [$cx, $cy]) {
            for ($dy = -4; $dy <= 4; $dy++) {
                for ($dx = -4; $dx <= 4; $dx++) {
                    $dist = max(abs($dx), abs($dy));
                    $xx = $cx + $dx;
                    $yy = $cy + $dy;
                    if ($xx >= 0 && $xx < $size && $yy >= 0 && $yy < $size) {
                        $this->set($xx, $yy, $dist !== 2 && $dist !== 4);
                    }
                }
            }
        }
        $positions = $this->alignmentPositions();
        $n = count($positions);
        for ($i = 0; $i < $n; $i++) {
            for ($j = 0; $j < $n; $j++) {
                if (($i === 0 && $j === 0) || ($i === 0 && $j === $n - 1) || ($i === $n - 1 && $j === 0)) {
                    continue;
                }
                for ($dy = -2; $dy <= 2; $dy++) {
                    for ($dx = -2; $dx <= 2; $dx++) {
                        $this->set($positions[$i] + $dx, $positions[$j] + $dy, max(abs($dx), abs($dy)) !== 1);
                    }
                }
            }
        }
        $this->drawFormatBits(0);
        if ($this->version >= 7) {
            $rem = $this->version;
            for ($i = 0; $i < 12; $i++) {
                $rem = ($rem << 1) ^ (($rem >> 11) * 0x1F25);
            }
            $bits = $this->version << 12 | $rem;
            for ($i = 0; $i < 18; $i++) {
                $bit = (($bits >> $i) & 1) === 1;
                $a = $size - 11 + $i % 3;
                $b = intdiv($i, 3);
                $this->set($a, $b, $bit);
                $this->set($b, $a, $bit);
            }
        }
    }

    private function alignmentPositions(): array
    {
        if ($this->version === 1) {
            return [];
        }
        $num = intdiv($this->version, 7) + 2;
        $step = (int) ceil(($this->version * 4 + 4) / ($num * 2 - 2)) * 2;
        $result = [];
        for ($pos = $this->size - 7; count($result) < $num - 1; $pos -= $step) {
            array_unshift($result, $pos);
        }
        array_unshift($result, 6);

        return $result;
    }

    private function drawFormatBits(int $mask): void
    {
        $data = 0 << 3 | $mask; // level M has format bits 00
        $rem = $data;
        for ($i = 0; $i < 10; $i++) {
            $rem = ($rem << 1) ^ (($rem >> 9) * 0x537);
        }
        $bits = ($data << 10 | $rem) ^ 0x5412;
        $bit = fn ($i) => (($bits >> $i) & 1) === 1;
        $size = $this->size;
        for ($i = 0; $i <= 5; $i++) {
            $this->set(8, $i, $bit($i));
        }
        $this->set(8, 7, $bit(6));
        $this->set(8, 8, $bit(7));
        $this->set(7, 8, $bit(8));
        for ($i = 9; $i < 15; $i++) {
            $this->set(14 - $i, 8, $bit($i));
        }
        for ($i = 0; $i < 8; $i++) {
            $this->set($size - 1 - $i, 8, $bit($i));
        }
        for ($i = 8; $i < 15; $i++) {
            $this->set(8, $size - 15 + $i, $bit($i));
        }
        $this->set(8, $size - 8, true);
    }

    private static function gfMul(int $x, int $y): int
    {
        $z = 0;
        for ($i = 7; $i >= 0; $i--) {
            $z = (($z << 1) ^ (($z >> 7) * 0x11D)) & 0xFF;
            $z ^= (($y >> $i) & 1) * $x;
        }

        return $z;
    }

    private function addEccAndInterleave(array $data): array
    {
        $numBlocks = self::BLOCKS[$this->version];
        $eccLen = self::ECC_PER_BLOCK[$this->version];
        $raw = intdiv($this->rawDataModules($this->version), 8);
        $numShort = $numBlocks - $raw % $numBlocks;
        $shortLen = intdiv($raw, $numBlocks);

        $divisor = array_merge(array_fill(0, $eccLen - 1, 0), [1]);
        $root = 1;
        for ($i = 0; $i < $eccLen; $i++) {
            for ($j = 0; $j < $eccLen; $j++) {
                $divisor[$j] = self::gfMul($divisor[$j], $root);
                if ($j + 1 < $eccLen) {
                    $divisor[$j] ^= $divisor[$j + 1];
                }
            }
            $root = self::gfMul($root, 0x02);
        }

        $blocks = [];
        $k = 0;
        for ($i = 0; $i < $numBlocks; $i++) {
            $len = $shortLen - $eccLen + ($i < $numShort ? 0 : 1);
            $dat = array_slice($data, $k, $len);
            $k += $len;
            $ecc = array_fill(0, $eccLen, 0);
            foreach ($dat as $b) {
                $factor = $b ^ array_shift($ecc);
                $ecc[] = 0;
                for ($e = 0; $e < $eccLen; $e++) {
                    $ecc[$e] ^= self::gfMul($divisor[$e], $factor);
                }
            }
            if ($i < $numShort) {
                $dat[] = 0;
            }
            $blocks[] = array_merge($dat, $ecc);
        }

        $result = [];
        $blockLen = count($blocks[0]);
        for ($i = 0; $i < $blockLen; $i++) {
            foreach ($blocks as $j => $block) {
                if ($i !== $shortLen - $eccLen || $j >= $numShort) {
                    $result[] = $block[$i];
                }
            }
        }

        return $result;
    }

    private function drawCodewords(array $data): void
    {
        $size = $this->size;
        $total = count($data) * 8;
        $i = 0;
        for ($right = $size - 1; $right >= 1; $right -= 2) {
            if ($right === 6) {
                $right = 5;
            }
            for ($vert = 0; $vert < $size; $vert++) {
                for ($j = 0; $j < 2; $j++) {
                    $x = $right - $j;
                    $upward = (($right + 1) & 2) === 0;
                    $y = $upward ? $size - 1 - $vert : $vert;
                    if (! $this->isFunction[$y][$x] && $i < $total) {
                        $this->modules[$y][$x] = (($data[$i >> 3] >> (7 - ($i & 7))) & 1) === 1;
                        $i++;
                    }
                }
            }
        }
    }

    private function applyMask(int $mask): void
    {
        for ($y = 0; $y < $this->size; $y++) {
            for ($x = 0; $x < $this->size; $x++) {
                $invert = match ($mask) {
                    0 => ($x + $y) % 2 === 0,
                    1 => $y % 2 === 0,
                    2 => $x % 3 === 0,
                    3 => ($x + $y) % 3 === 0,
                    4 => (intdiv($x, 3) + intdiv($y, 2)) % 2 === 0,
                    5 => $x * $y % 2 + $x * $y % 3 === 0,
                    6 => ($x * $y % 2 + $x * $y % 3) % 2 === 0,
                    default => (($x + $y) % 2 + $x * $y % 3) % 2 === 0,
                };
                if ($invert && ! $this->isFunction[$y][$x]) {
                    $this->modules[$y][$x] = ! $this->modules[$y][$x];
                }
            }
        }
    }

    private function penalty(): int
    {
        $size = $this->size;
        $result = 0;
        $dark = 0;
        $lines = [];
        for ($y = 0; $y < $size; $y++) {
            $lines[] = $this->modules[$y];
            $col = [];
            for ($x = 0; $x < $size; $x++) {
                $col[] = $this->modules[$x][$y];
                $dark += $this->modules[$y][$x] ? 1 : 0;
            }
            $lines[] = $col;
        }
        foreach ($lines as $line) {
            // Rule 1: runs of five or more same-colour modules.
            $run = 1;
            for ($i = 1; $i <= $size; $i++) {
                if ($i < $size && $line[$i] === $line[$i - 1]) {
                    $run++;
                } else {
                    if ($run >= 5) {
                        $result += $run - 2;
                    }
                    $run = 1;
                }
            }
            // Rule 3: finder-like 1:1:3:1:1 pattern with four light modules on either side.
            $s = '';
            foreach ($line as $m) {
                $s .= $m ? '1' : '0';
            }
            $s = '0000'.$s.'0000';
            foreach (['00001011101', '10111010000'] as $pattern) {
                $offset = 0;
                while (($pos = strpos($s, $pattern, $offset)) !== false) {
                    $result += 40;
                    $offset = $pos + 1;
                }
            }
        }
        // Rule 2: 2×2 blocks of the same colour.
        for ($y = 0; $y < $size - 1; $y++) {
            for ($x = 0; $x < $size - 1; $x++) {
                $c = $this->modules[$y][$x];
                if ($c === $this->modules[$y][$x + 1] && $c === $this->modules[$y + 1][$x] && $c === $this->modules[$y + 1][$x + 1]) {
                    $result += 3;
                }
            }
        }
        // Rule 4: balance of dark and light modules.
        $total = $size * $size;
        $k = (int) ceil(abs($dark * 20 - $total * 10) / $total) - 1;

        return $result + max(0, $k) * 10;
    }
}
