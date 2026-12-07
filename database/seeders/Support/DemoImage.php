<?php

namespace Database\Seeders\Support;

/**
 * Illustrated demo pictures for seeded venues (1200×800 SVG, no image library needed).
 * Scenes: hall, rooftop, restaurant, resort, community. Same seed = same picture.
 * Real photos in database/seeders/images/<category-slug>/ are used instead when present (see DemoVenuesSeeder).
 */
class DemoImage
{
    private const W = 1200;

    private const H = 800;

    private const PALETTES = [
        ['#4a1d2e', '#b8865b', '#f6d58e', '#7a2e3f'], // maroon and gold
        ['#1f2a44', '#6d83b3', '#f2e6c9', '#33456e'], // navy and cream
        ['#203a2f', '#7aa37a', '#f4e2b8', '#2f5243'], // green and ivory
        ['#3b2a4a', '#b07cc6', '#f7d6e0', '#56406b'], // plum and blush
        ['#3a2a1a', '#c08a4b', '#ffe3a3', '#5a3f22'], // wood and amber
    ];

    public static function svg(string $scene, int $variant, string $seed): string
    {
        mt_srand(crc32($scene.$variant.$seed));
        $p = self::PALETTES[$variant % count(self::PALETTES)];

        $body = match ($scene) {
            'rooftop' => self::rooftop($p),
            'restaurant' => self::restaurant($p),
            'resort' => self::resort($p),
            'community' => self::community($p),
            default => self::hall($p),
        };

        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 '.self::W.' '.self::H.'" width="'.self::W.'" height="'.self::H.'">'
            .'<defs>'
            .'<radialGradient id="glow"><stop offset="0" stop-color="#fff7d6" stop-opacity="0.95"/><stop offset="1" stop-color="#fff7d6" stop-opacity="0"/></radialGradient>'
            .'<linearGradient id="shade" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#000" stop-opacity="0"/><stop offset="1" stop-color="#000" stop-opacity="0.35"/></linearGradient>'
            .'</defs>'
            .$body
            .'<rect width="1200" height="800" fill="url(#shade)"/>'
            .'</svg>';
    }

    private static function r(int $min, int $max): int
    {
        return mt_rand($min, $max);
    }

    private static function gradient(string $id, string $top, string $bottom): string
    {
        return "<linearGradient id=\"$id\" x1=\"0\" y1=\"0\" x2=\"0\" y2=\"1\"><stop offset=\"0\" stop-color=\"$top\"/><stop offset=\"1\" stop-color=\"$bottom\"/></linearGradient>";
    }

    private static function chandelier(int $x, int $y, int $size): string
    {
        $out = "<line x1=\"$x\" y1=\"0\" x2=\"$x\" y2=\"$y\" stroke=\"#d9c08a\" stroke-width=\"2\"/>"
            ."<circle cx=\"$x\" cy=\"$y\" r=\"".($size * 2)."\" fill=\"url(#glow)\"/>";
        for ($i = 0; $i < 7; $i++) {
            $dx = (int) (cos($i / 7 * M_PI * 2) * $size * 0.7);
            $dy = (int) (sin($i / 7 * M_PI * 2) * $size * 0.25);
            $out .= '<circle cx="'.($x + $dx).'" cy="'.($y + $dy).'" r="'.max(3, intdiv($size, 7)).'" fill="#fff4c4"/>';
        }

        return $out;
    }

    /** Wedding / convention hall: stage, chandeliers, round tables. */
    private static function hall(array $p): string
    {
        [$dark, $mid, $light, $accent] = $p;
        $out = '<defs>'.self::gradient('wall', $dark, $accent).self::gradient('floor', $mid, $dark).'</defs>'
            .'<rect width="1200" height="800" fill="url(#wall)"/>'
            .'<rect y="470" width="1200" height="330" fill="url(#floor)"/>';

        // Stage with curtain and flower backdrop
        $out .= "<rect x=\"330\" y=\"250\" width=\"540\" height=\"220\" fill=\"$accent\" stroke=\"$light\" stroke-width=\"4\"/>"
            ."<path d=\"M330 250 Q600 330 870 250 L870 280 Q600 360 330 280Z\" fill=\"$light\" opacity=\"0.85\"/>"
            ."<rect x=\"310\" y=\"455\" width=\"580\" height=\"30\" fill=\"$light\" opacity=\"0.7\"/>";
        for ($i = 0; $i < 26; $i++) {
            $out .= '<circle cx="'.self::r(350, 850).'" cy="'.self::r(300, 440).'" r="'.self::r(8, 18).'" fill="'.($i % 2 ? '#f7c6d0' : '#fff3e0').'" opacity="0.85"/>';
        }
        $out .= "<rect x=\"560\" y=\"380\" width=\"80\" height=\"60\" rx=\"8\" fill=\"$light\"/>"; // sofa

        foreach ([[150, 120, 60], [400, 90, 48], [800, 90, 48], [1050, 120, 60], [600, 60, 40]] as [$x, $y, $s]) {
            $out .= self::chandelier($x, $y, $s);
        }

        // Round tables in perspective rows
        foreach ([[540, 40, 0.55], [610, 52, 0.75], [700, 66, 1.0]] as [$y, $rx, $scale]) {
            $count = (int) round(5 / $scale) + 1;
            for ($i = 0; $i < $count; $i++) {
                $x = (int) (($i + 0.5) * self::W / $count) + self::r(-15, 15);
                for ($c = 0; $c < 6; $c++) {
                    $out .= '<circle cx="'.($x + (int) (cos($c) * $rx * 1.25)).'" cy="'.($y + (int) (sin($c) * $rx * 0.35) - 6).'" r="'.(int) (9 * $scale + 3)."\" fill=\"$accent\" stroke=\"$light\" stroke-width=\"2\"/>";
                }
                $out .= "<ellipse cx=\"$x\" cy=\"$y\" rx=\"$rx\" ry=\"".(int) ($rx * 0.32)."\" fill=\"#fbf7ef\"/>"
                    ."<circle cx=\"$x\" cy=\"".($y - (int) (14 * $scale))."\" r=\"".(int) (7 * $scale + 2).'" fill="#f7c6d0"/>';
            }
        }

        return $out;
    }

    /** Rooftop at dusk: skyline with lit windows, string lights, lounge seats. */
    private static function rooftop(array $p): string
    {
        [$dark, $mid, $light, $accent] = $p;
        $out = '<defs>'.self::gradient('sky', '#1b2340', '#f0a36b').'</defs>'
            .'<rect width="1200" height="800" fill="url(#sky)"/>'
            .'<circle cx="'.self::r(200, 1000).'" cy="430" r="70" fill="#ffd9a0" opacity="0.8"/>';

        for ($x = 0; $x < 1200; $x += self::r(50, 110)) {
            $w = self::r(45, 100);
            $h = self::r(120, 330);
            $out .= '<rect x="'.$x.'" y="'.(560 - $h).'" width="'.$w.'" height="'.$h.'" fill="#1c1f2e"/>';
            for ($wy = 560 - $h + 15; $wy < 545; $wy += 22) {
                for ($wx = $x + 8; $wx < $x + $w - 10; $wx += 16) {
                    if (self::r(0, 3) > 0) {
                        $out .= "<rect x=\"$wx\" y=\"$wy\" width=\"7\" height=\"10\" fill=\"#ffd77a\" opacity=\"".(self::r(4, 10) / 10).'"/>';
                    }
                }
            }
        }

        $out .= "<rect y=\"560\" width=\"1200\" height=\"240\" fill=\"$dark\"/>"
            ."<rect y=\"545\" width=\"1200\" height=\"18\" fill=\"$mid\"/>";
        for ($x = 0; $x <= 1200; $x += 60) {
            $out .= "<line x1=\"$x\" y1=\"545\" x2=\"$x\" y2=\"505\" stroke=\"$mid\" stroke-width=\"4\"/>";
        }
        $out .= "<line x1=\"0\" y1=\"505\" x2=\"1200\" y2=\"505\" stroke=\"$mid\" stroke-width=\"5\"/>";

        // String lights
        foreach ([[60, 160], [120, 230]] as [$top, $sag]) {
            $out .= "<path d=\"M0 $top Q600 ".($top + $sag)." 1200 $top\" stroke=\"#333\" stroke-width=\"2\" fill=\"none\"/>";
            for ($i = 1; $i < 24; $i++) {
                $t = $i / 24;
                $x = (int) (1200 * $t);
                $y = (int) ((1 - $t) ** 2 * $top + 2 * (1 - $t) * $t * ($top + $sag) + $t ** 2 * $top);
                $out .= "<circle cx=\"$x\" cy=\"".($y + 6).'" r="16" fill="url(#glow)"/>'."<circle cx=\"$x\" cy=\"".($y + 6).'" r="5" fill="#fff1b8"/>';
            }
        }

        // Lounge sofas and tables
        for ($i = 0; $i < 4; $i++) {
            $x = 90 + $i * 290 + self::r(-20, 20);
            $out .= "<rect x=\"$x\" y=\"620\" width=\"170\" height=\"60\" rx=\"14\" fill=\"$light\"/>"
                .'<rect x="'.($x + 10)."\" y=\"600\" width=\"150\" height=\"34\" rx=\"10\" fill=\"$accent\"/>"
                .'<ellipse cx="'.($x + 85).'" cy="720" rx="50" ry="14" fill="'.$mid.'"/>';
        }

        return $out;
    }

    /** Restaurant: pendant lamps, windows at night, set tables. */
    private static function restaurant(array $p): string
    {
        [$dark, $mid, $light, $accent] = $p;
        $out = '<defs>'.self::gradient('rwall', $accent, $dark).'</defs>'
            .'<rect width="1200" height="800" fill="url(#rwall)"/>';

        for ($i = 0; $i < 3; $i++) {
            $x = 80 + $i * 380;
            $out .= "<rect x=\"$x\" y=\"110\" width=\"280\" height=\"300\" fill=\"#16203a\" stroke=\"$light\" stroke-width=\"8\"/>"
                .'<line x1="'.($x + 140).'" y1="110" x2="'.($x + 140)."\" y2=\"410\" stroke=\"$light\" stroke-width=\"6\"/>";
            for ($s = 0; $s < 12; $s++) {
                $out .= '<circle cx="'.self::r($x + 10, $x + 270).'" cy="'.self::r(120, 300).'" r="2" fill="#fff"/>';
            }
        }

        $out .= "<rect y=\"480\" width=\"1200\" height=\"320\" fill=\"$mid\"/>";
        for ($y = 490; $y < 800; $y += 28) {
            $out .= "<line x1=\"0\" y1=\"$y\" x2=\"1200\" y2=\"$y\" stroke=\"$dark\" stroke-opacity=\"0.25\" stroke-width=\"2\"/>";
        }

        for ($i = 0; $i < 5; $i++) {
            $x = 120 + $i * 240;
            $out .= "<line x1=\"$x\" y1=\"0\" x2=\"$x\" y2=\"".(200 + ($i % 2) * 40)."\" stroke=\"#222\" stroke-width=\"2\"/>"
                .'<path d="M'.($x - 30).' '.(230 + ($i % 2) * 40).' L'.($x - 12).' '.(198 + ($i % 2) * 40).' L'.($x + 12).' '.(198 + ($i % 2) * 40).' L'.($x + 30).' '.(230 + ($i % 2) * 40)."Z\" fill=\"$dark\"/>"
                ."<circle cx=\"$x\" cy=\"".(250 + ($i % 2) * 40).'" r="70" fill="url(#glow)"/>';
        }

        foreach ([[560, 0.8], [680, 1.1]] as [$y, $scale]) {
            for ($i = 0; $i < 4; $i++) {
                $x = 150 + $i * 300 + ($scale > 1 ? 60 : 0);
                $w = (int) (170 * $scale);
                $out .= '<rect x="'.($x - 20).'" y="'.($y - 50 * $scale)."\" width=\"".(int) (26 * $scale).'" height="'.(int) (80 * $scale)."\" rx=\"6\" fill=\"$accent\"/>"
                    .'<rect x="'.($x + $w - 6).'" y="'.($y - 50 * $scale)."\" width=\"".(int) (26 * $scale).'" height="'.(int) (80 * $scale)."\" rx=\"6\" fill=\"$accent\"/>"
                    ."<rect x=\"$x\" y=\"$y\" width=\"$w\" height=\"".(int) (18 * $scale)."\" fill=\"#fbf7ef\"/>"
                    .'<circle cx="'.($x + $w / 2).'" cy="'.($y - 8).'" r="'.(int) (8 * $scale).'" fill="#ffcf6b"/>';
            }
        }

        return $out;
    }

    /** Resort: sky, sea, palms, pool and umbrellas. */
    private static function resort(array $p): string
    {
        [, $mid, $light, $accent] = $p;
        $out = '<defs>'.self::gradient('rsky', '#5fb3e6', '#d8f0ff').self::gradient('sea', '#2b87b8', '#58b7d6').'</defs>'
            .'<rect width="1200" height="800" fill="url(#rsky)"/>'
            .'<circle cx="'.self::r(150, 1050).'" cy="140" r="60" fill="#fff4b0"/>';
        for ($i = 0; $i < 4; $i++) {
            $x = self::r(0, 1000);
            $out .= "<ellipse cx=\"$x\" cy=\"".self::r(80, 220).'" rx="'.self::r(60, 110).'" ry="22" fill="#fff" opacity="0.8"/>';
        }
        $out .= '<rect y="360" width="1200" height="120" fill="url(#sea)"/>'
            .'<rect y="470" width="1200" height="330" fill="#f1dcae"/>'
            .'<rect x="250" y="560" width="700" height="170" rx="20" fill="#43c1dd" stroke="#fff" stroke-width="10"/>';
        for ($y = 590; $y < 720; $y += 26) {
            $out .= "<path d=\"M270 $y Q450 ".($y - 10)." 600 $y T930 $y\" stroke=\"#bdf0fa\" stroke-width=\"3\" fill=\"none\"/>";
        }

        foreach ([80, 1080, 180] as $i => $x) {
            $top = 230 + $i * 40;
            $out .= "<path d=\"M$x 560 Q".($x + 25).' '.($top + 150).' '.($x + 10)." $top\" stroke=\"#7a5230\" stroke-width=\"16\" fill=\"none\"/>";
            for ($l = 0; $l < 6; $l++) {
                $a = $l / 6 * M_PI * 2;
                $out .= '<path d="M'.($x + 10).' '.$top.' Q'.($x + 10 + (int) (cos($a) * 60)).' '.($top + (int) (sin($a) * 30) - 30).' '.($x + 10 + (int) (cos($a) * 120)).' '.($top + (int) (sin($a) * 40) + 30).'" stroke="#2f7d3b" stroke-width="14" fill="none" stroke-linecap="round"/>';
            }
        }

        foreach ([320, 520, 720, 920] as $x) {
            $out .= "<line x1=\"$x\" y1=\"540\" x2=\"$x\" y2=\"470\" stroke=\"#666\" stroke-width=\"4\"/>"
                .'<path d="M'.($x - 55).' 480 Q'.$x.' 420 '.($x + 55)." 480Z\" fill=\"".($x % 400 ? $accent : $mid).'"/>'
                .'<rect x="'.($x + 10)."\" y=\"530\" width=\"60\" height=\"14\" rx=\"5\" fill=\"$light\"/>";
        }

        return $out;
    }

    /** Community centre: building front with columns, banner, trees. */
    private static function community(array $p): string
    {
        [$dark, $mid, $light, $accent] = $p;
        $out = '<defs>'.self::gradient('csky', '#8fc6ea', '#e6f3fb').'</defs>'
            .'<rect width="1200" height="800" fill="url(#csky)"/>'
            .'<rect y="620" width="1200" height="180" fill="#7fae6a"/>'
            .'<rect x="460" y="640" width="280" height="160" fill="#cfc6b4"/>';

        $out .= "<rect x=\"230\" y=\"250\" width=\"740\" height=\"370\" fill=\"$light\"/>"
            ."<path d=\"M200 255 L600 120 L1000 255Z\" fill=\"$accent\"/>"
            ."<rect x=\"200\" y=\"250\" width=\"800\" height=\"22\" fill=\"$mid\"/>";
        for ($i = 0; $i < 6; $i++) {
            $out .= '<rect x="'.(270 + $i * 130).'" y="272" width="34" height="348" fill="#fbf7ef" stroke="'.$mid.'" stroke-width="3"/>';
        }
        for ($i = 0; $i < 5; $i++) {
            $out .= '<rect x="'.(320 + $i * 130).'" y="330" width="70" height="90" fill="#3f5f7f" opacity="0.8"/>'
                .'<rect x="'.(320 + $i * 130).'" y="470" width="70" height="90" fill="#3f5f7f" opacity="0.8"/>';
        }
        $out .= "<rect x=\"540\" y=\"500\" width=\"120\" height=\"120\" fill=\"$dark\"/>"
            ."<rect x=\"420\" y=\"180\" width=\"360\" height=\"44\" rx=\"6\" fill=\"$dark\"/>";
        for ($i = 0; $i < 3; $i++) {
            $out .= '<rect x="'.(470 - $i * 20).'" y="'.(620 + $i * 18).'" width="'.(260 + $i * 40).'" height="18" fill="#b9b1a0"/>';
        }

        foreach ([90, 1110, 160, 1040] as $i => $x) {
            $y = 520 + ($i > 1 ? 40 : 0);
            $out .= '<rect x="'.($x - 10)."\" y=\"$y\" width=\"20\" height=\"110\" fill=\"#6b4a2b\"/>"
                ."<circle cx=\"$x\" cy=\"".($y - 20).'" r="'.self::r(60, 80).'" fill="#3f8a4a"/>'
                .'<circle cx="'.($x + 30).'" cy="'.($y - 50).'" r="45" fill="#4f9d58"/>';
        }

        return $out;
    }
}
