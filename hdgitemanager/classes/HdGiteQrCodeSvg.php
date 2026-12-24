<?php
/**
 * Générateur de QR Code SVG autonome (ISO/IEC 18004, mode octet, correction d'erreur M, versions 1 à 12).
 * Aucun appel réseau externe : le token API ne quitte jamais le serveur PrestaShop.
 */
if (!defined('_PS_VERSION_') && php_sapi_name() !== 'cli') {
    exit;
}

class HdGiteQrCodeSvg
{
    /**
     * Table ECC niveau M (versions 1 à 12) :
     * [totalDataCodewords, ecPerBlock, g1Blocks, g1Data, g2Blocks, g2Data]
     */
    private static $ECC_M = [
        1  => [16,  10, 1, 16, 0, 0],
        2  => [28,  16, 1, 28, 0, 0],
        3  => [44,  26, 1, 44, 0, 0],
        4  => [64,  18, 2, 32, 0, 0],
        5  => [86,  24, 2, 43, 0, 0],
        6  => [108, 16, 4, 27, 0, 0],
        7  => [124, 18, 4, 31, 0, 0],
        8  => [154, 22, 2, 38, 2, 39],
        9  => [182, 22, 3, 36, 2, 37],
        10 => [216, 26, 4, 43, 1, 44],
        11 => [254, 30, 1, 50, 4, 51],
        12 => [290, 22, 6, 36, 2, 37],
    ];

    /** Coordonnées des motifs d'alignement (versions 1 à 12). */
    private static $ALIGN = [
        1  => [],
        2  => [6, 18],
        3  => [6, 22],
        4  => [6, 26],
        5  => [6, 30],
        6  => [6, 34],
        7  => [6, 22, 38],
        8  => [6, 24, 42],
        9  => [6, 26, 46],
        10 => [6, 28, 50],
        11 => [6, 30, 54],
        12 => [6, 32, 58],
    ];

    /**
     * Retourne un <svg> prêt à insérer en HTML encodant $payload.
     *
     * @param string $payload Chaîne UTF-8 à encoder (jusqu'à ~285 octets)
     * @param int    $sizePx  Largeur/hauteur d'affichage en pixels
     * @return string
     */
    public static function renderSvg($payload, $sizePx = 220)
    {
        $matrix = self::encodeMatrix((string) $payload);
        $n = count($matrix);
        $quiet = 4;
        $total = $n + $quiet * 2;

        $path = '';
        for ($y = 0; $y < $n; $y++) {
            $row = $matrix[$y];
            for ($x = 0; $x < $n; $x++) {
                if ($row[$x]) {
                    $px = $x + $quiet;
                    $py = $y + $quiet;
                    $path .= 'M' . $px . ',' . $py . 'h1v1h-1z';
                }
            }
        }

        $size = (int) $sizePx;
        return '<svg xmlns="http://www.w3.org/2000/svg" width="' . $size . '" height="' . $size
            . '" viewBox="0 0 ' . $total . ' ' . $total . '" shape-rendering="crispEdges"'
            . ' role="img" aria-label="QR code de connexion HD Gîte Manager">'
            . '<rect width="' . $total . '" height="' . $total . '" fill="#ffffff"/>'
            . '<path d="' . $path . '" fill="#223b2e"/>'
            . '</svg>';
    }

    /**
     * Encode $payload en matrice booléenne NxN (true = module foncé).
     *
     * @param string $payload
     * @return array<int, array<int, bool>>
     */
    public static function encodeMatrix($payload)
    {
        $bytes = array_values(unpack('C*', $payload));
        $len = count($bytes);

        $version = 0;
        foreach (self::$ECC_M as $v => $spec) {
            $countBits = $v <= 9 ? 8 : 16;
            $capacityBits = $spec[0] * 8;
            if (4 + $countBits + $len * 8 <= $capacityBits) {
                $version = $v;
                break;
            }
        }
        if ($version === 0) {
            throw new RuntimeException('Données QR trop longues (' . $len . ' octets).');
        }

        $spec = self::$ECC_M[$version];
        list($totalData, $ecPerBlock, $g1Blocks, $g1Data, $g2Blocks, $g2Data) = $spec;

        // 1. Flux binaire mode Octet (0100) + longueur + octets + terminateur + padding
        $bits = [];
        self::appendBits($bits, 0b0100, 4);
        self::appendBits($bits, $len, $version <= 9 ? 8 : 16);
        foreach ($bytes as $b) {
            self::appendBits($bits, $b, 8);
        }

        $capBits = $totalData * 8;
        $termLen = min(4, $capBits - count($bits));
        self::appendBits($bits, 0, $termLen);
        while (count($bits) % 8 !== 0) {
            $bits[] = 0;
        }

        $dataCodewords = [];
        for ($i = 0; $i < count($bits); $i += 8) {
            $val = 0;
            for ($j = 0; $j < 8; $j++) {
                $val = ($val << 1) | $bits[$i + $j];
            }
            $dataCodewords[] = $val;
        }
        $padBytes = [0xEC, 0x11];
        $padIdx = 0;
        while (count($dataCodewords) < $totalData) {
            $dataCodewords[] = $padBytes[$padIdx % 2];
            $padIdx++;
        }

        // 2. Découpage en blocs + calcul Reed-Solomon + entrelacement
        $dataBlocks = [];
        $ecBlocks = [];
        $offset = 0;
        $gen = self::rsGenerator($ecPerBlock);

        for ($b = 0; $b < $g1Blocks; $b++) {
            $block = array_slice($dataCodewords, $offset, $g1Data);
            $offset += $g1Data;
            $dataBlocks[] = $block;
            $ecBlocks[] = self::rsRemainder($block, $gen);
        }
        for ($b = 0; $b < $g2Blocks; $b++) {
            $block = array_slice($dataCodewords, $offset, $g2Data);
            $offset += $g2Data;
            $dataBlocks[] = $block;
            $ecBlocks[] = self::rsRemainder($block, $gen);
        }

        $interleaved = [];
        $maxDataLen = max($g1Data, $g2Data);
        for ($i = 0; $i < $maxDataLen; $i++) {
            foreach ($dataBlocks as $block) {
                if ($i < count($block)) {
                    $interleaved[] = $block[$i];
                }
            }
        }
        for ($i = 0; $i < $ecPerBlock; $i++) {
            foreach ($ecBlocks as $ec) {
                $interleaved[] = $ec[$i];
            }
        }

        // 3. Construction de la matrice de base (motifs fonctionnels)
        $size = $version * 4 + 17;
        $modules = array_fill(0, $size, array_fill(0, $size, false));
        $isFunc = array_fill(0, $size, array_fill(0, $size, false));

        self::drawFinder($modules, $isFunc, 0, 0);
        self::drawFinder($modules, $isFunc, $size - 7, 0);
        self::drawFinder($modules, $isFunc, 0, $size - 7);

        // Motifs de synchronisation (timing)
        for ($i = 8; $i < $size - 8; $i++) {
            $dark = ($i % 2) === 0;
            self::setFunc($modules, $isFunc, $i, 6, $dark);
            self::setFunc($modules, $isFunc, 6, $i, $dark);
        }

        // Motifs d'alignement
        $align = self::$ALIGN[$version];
        $alignCount = count($align);
        for ($i = 0; $i < $alignCount; $i++) {
            for ($j = 0; $j < $alignCount; $j++) {
                $isTopLeft = ($i === 0 && $j === 0);
                $isTopRight = ($i === 0 && $j === $alignCount - 1);
                $isBottomLeft = ($i === $alignCount - 1 && $j === 0);
                if ($isTopLeft || $isTopRight || $isBottomLeft) {
                    continue;
                }
                self::drawAlignment($modules, $isFunc, $align[$i], $align[$j]);
            }
        }

        // Réserve les zones d'infos de format + module noir fixe
        self::reserveFormat($modules, $isFunc, $size);
        if ($version >= 7) {
            self::drawVersionInfo($modules, $isFunc, $version, $size);
        }

        // 4. Placement des bits de données + ECC en zigzag
        $bitStream = [];
        foreach ($interleaved as $cw) {
            for ($b = 7; $b >= 0; $b--) {
                $bitStream[] = (($cw >> $b) & 1) === 1;
            }
        }

        $bitIdx = 0;
        $totalBits = count($bitStream);
        $upward = true;
        for ($right = $size - 1; $right >= 1; $right -= 2) {
            if ($right === 6) {
                $right = 5;
            }
            for ($vert = 0; $vert < $size; $vert++) {
                $y = $upward ? ($size - 1 - $vert) : $vert;
                for ($j = 0; $j < 2; $j++) {
                    $x = $right - $j;
                    if (!$isFunc[$y][$x]) {
                        $modules[$y][$x] = ($bitIdx < $totalBits) ? $bitStream[$bitIdx] : false;
                        $bitIdx++;
                    }
                }
            }
            $upward = !$upward;
        }

        // 5. Sélection du meilleur masque parmi les 8 masques ISO
        $bestMask = 0;
        $bestPenalty = PHP_INT_MAX;
        $bestMatrix = $modules;

        for ($mask = 0; $mask < 8; $mask++) {
            $cand = $modules;
            self::applyMask($cand, $isFunc, $mask, $size);
            self::drawFormatInfo($cand, $mask, $size);
            $penalty = self::penaltyScore($cand, $size);
            if ($penalty < $bestPenalty) {
                $bestPenalty = $penalty;
                $bestMask = $mask;
                $bestMatrix = $cand;
            }
        }

        return $bestMatrix;
    }

    private static function appendBits(&$bits, $value, $count)
    {
        for ($i = $count - 1; $i >= 0; $i--) {
            $bits[] = ($value >> $i) & 1;
        }
    }

    private static function setFunc(&$modules, &$isFunc, $x, $y, $dark)
    {
        $modules[$y][$x] = $dark;
        $isFunc[$y][$x] = true;
    }

    private static function drawFinder(&$modules, &$isFunc, $ox, $oy)
    {
        $size = count($modules);
        for ($dy = -1; $dy <= 7; $dy++) {
            for ($dx = -1; $dx <= 7; $dx++) {
                $x = $ox + $dx;
                $y = $oy + $dy;
                if ($x < 0 || $y < 0 || $x >= $size || $y >= $size) {
                    continue;
                }
                $inSquare = ($dx >= 0 && $dx <= 6 && $dy >= 0 && $dy <= 6);
                $dark = $inSquare && (
                    $dx === 0 || $dx === 6 || $dy === 0 || $dy === 6
                    || ($dx >= 2 && $dx <= 4 && $dy >= 2 && $dy <= 4)
                );
                self::setFunc($modules, $isFunc, $x, $y, $dark);
            }
        }
    }

    private static function drawAlignment(&$modules, &$isFunc, $cx, $cy)
    {
        for ($dy = -2; $dy <= 2; $dy++) {
            for ($dx = -2; $dx <= 2; $dx++) {
                $dist = max(abs($dx), abs($dy));
                self::setFunc($modules, $isFunc, $cx + $dx, $cy + $dy, $dist !== 1);
            }
        }
    }

    private static function reserveFormat(&$modules, &$isFunc, $size)
    {
        for ($i = 0; $i <= 8; $i++) {
            if ($i !== 6) {
                self::setFunc($modules, $isFunc, 8, $i, false);
                self::setFunc($modules, $isFunc, $i, 8, false);
            }
        }
        for ($i = 0; $i < 8; $i++) {
            self::setFunc($modules, $isFunc, $size - 1 - $i, 8, false);
        }
        for ($i = 0; $i < 7; $i++) {
            self::setFunc($modules, $isFunc, 8, $size - 1 - $i, false);
        }
        // Module noir fixe (8, 4*version + 9) = (8, size - 8)
        self::setFunc($modules, $isFunc, 8, $size - 8, true);
    }

    private static function drawFormatInfo(&$modules, $mask, $size)
    {
        // ECC Level M = bits 00
        $data = (0b00 << 3) | $mask;
        $rem = $data;
        for ($i = 0; $i < 10; $i++) {
            $rem = ($rem << 1) ^ ((($rem >> 9) & 1) ? 0x537 : 0);
        }
        $bits = (($data << 10) | $rem) ^ 0x5412;

        // Copie 1 (autour du motif haut-gauche)
        for ($i = 0; $i <= 5; $i++) {
            $modules[$i][8] = (($bits >> $i) & 1) === 1;
        }
        $modules[7][8] = (($bits >> 6) & 1) === 1;
        $modules[8][8] = (($bits >> 7) & 1) === 1;
        $modules[8][7] = (($bits >> 8) & 1) === 1;
        for ($i = 9; $i < 15; $i++) {
            $modules[8][14 - $i] = (($bits >> $i) & 1) === 1;
        }

        // Copie 2 (haut-droite & bas-gauche)
        for ($i = 0; $i < 8; $i++) {
            $modules[8][$size - 1 - $i] = (($bits >> $i) & 1) === 1;
        }
        for ($i = 8; $i < 15; $i++) {
            $modules[$size - 15 + $i][8] = (($bits >> $i) & 1) === 1;
        }
        $modules[$size - 8][8] = true;
    }

    private static function drawVersionInfo(&$modules, &$isFunc, $version, $size)
    {
        $rem = $version;
        for ($i = 0; $i < 12; $i++) {
            $rem = ($rem << 1) ^ ((($rem >> 11) & 1) ? 0x1F25 : 0);
        }
        $bits = ($version << 12) | $rem;

        for ($i = 0; $i < 18; $i++) {
            $dark = (($bits >> $i) & 1) === 1;
            $a = $size - 11 + ($i % 3);
            $b = (int) floor($i / 3);
            self::setFunc($modules, $isFunc, $a, $b, $dark);
            self::setFunc($modules, $isFunc, $b, $a, $dark);
        }
    }

    private static function applyMask(&$modules, $isFunc, $mask, $size)
    {
        for ($y = 0; $y < $size; $y++) {
            for ($x = 0; $x < $size; $x++) {
                if ($isFunc[$y][$x]) {
                    continue;
                }
                switch ($mask) {
                    case 0: $inv = (($x + $y) % 2) === 0; break;
                    case 1: $inv = ($y % 2) === 0; break;
                    case 2: $inv = ($x % 3) === 0; break;
                    case 3: $inv = (($x + $y) % 3) === 0; break;
                    case 4: $inv = (((int) ($y / 2) + (int) ($x / 3)) % 2) === 0; break;
                    case 5: $inv = (($x * $y) % 2 + ($x * $y) % 3) === 0; break;
                    case 6: $inv = ((($x * $y) % 2 + ($x * $y) % 3) % 2) === 0; break;
                    default: $inv = ((($x + $y) % 2 + ($x * $y) % 3) % 2) === 0; break;
                }
                if ($inv) {
                    $modules[$y][$x] = !$modules[$y][$x];
                }
            }
        }
    }

    private static function penaltyScore($m, $size)
    {
        $score = 0;

        // Règle 1 : suites horizontales et verticales >= 5
        for ($y = 0; $y < $size; $y++) {
            $runColor = $m[$y][0];
            $runLen = 1;
            for ($x = 1; $x < $size; $x++) {
                if ($m[$y][$x] === $runColor) {
                    $runLen++;
                    if ($runLen === 5) {
                        $score += 3;
                    } elseif ($runLen > 5) {
                        $score += 1;
                    }
                } else {
                    $runColor = $m[$y][$x];
                    $runLen = 1;
                }
            }
        }
        for ($x = 0; $x < $size; $x++) {
            $runColor = $m[0][$x];
            $runLen = 1;
            for ($y = 1; $y < $size; $y++) {
                if ($m[$y][$x] === $runColor) {
                    $runLen++;
                    if ($runLen === 5) {
                        $score += 3;
                    } elseif ($runLen > 5) {
                        $score += 1;
                    }
                } else {
                    $runColor = $m[$y][$x];
                    $runLen = 1;
                }
            }
        }

        // Règle 2 : blocs 2x2 homogènes
        for ($y = 0; $y < $size - 1; $y++) {
            for ($x = 0; $x < $size - 1; $x++) {
                $c = $m[$y][$x];
                if ($c === $m[$y][$x + 1] && $c === $m[$y + 1][$x] && $c === $m[$y + 1][$x + 1]) {
                    $score += 3;
                }
            }
        }

        // Règle 4 : équilibre clair/foncé
        $dark = 0;
        for ($y = 0; $y < $size; $y++) {
            for ($x = 0; $x < $size; $x++) {
                if ($m[$y][$x]) {
                    $dark++;
                }
            }
        }
        $total = $size * $size;
        $k = (int) floor(abs($dark * 20 - $total * 10) / $total);
        $score += $k * 10;

        return $score;
    }

    private static function gfMul($x, $y)
    {
        $z = 0;
        for ($i = 7; $i >= 0; $i--) {
            $z = ($z << 1) ^ (($z >> 7) * 0x11D);
            $z ^= (($y >> $i) & 1) * $x;
        }
        return $z;
    }

    private static function rsGenerator($degree)
    {
        $result = array_fill(0, $degree, 0);
        $result[$degree - 1] = 1;
        $root = 1;
        for ($i = 0; $i < $degree; $i++) {
            for ($j = 0; $j < $degree; $j++) {
                $result[$j] = self::gfMul($result[$j], $root);
                if ($j + 1 < $degree) {
                    $result[$j] ^= $result[$j + 1];
                }
            }
            $root = self::gfMul($root, 0x02);
        }
        return $result;
    }

    private static function rsRemainder($data, $gen)
    {
        $deg = count($gen);
        $rem = array_fill(0, $deg, 0);
        foreach ($data as $b) {
            $factor = $b ^ array_shift($rem);
            $rem[] = 0;
            for ($i = 0; $i < $deg; $i++) {
                $rem[$i] ^= self::gfMul($gen[$i], $factor);
            }
        }
        return $rem;
    }
}
