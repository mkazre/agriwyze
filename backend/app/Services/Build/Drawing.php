<?php

namespace App\Services\Build;

/** Draws a plan to scale as SVG. Everything is given in metres. Plain attributes only, so that the phone can show it too. */
class Drawing
{
    private const PAD = 74;

    private array $body = [];

    private float $scale;

    private float $w;

    private float $h;

    public const INK = '#0e1a14', LEAF = '#0b6b45', SOFT = '#4e5d55', WALL = '#0e1a14', FLOOR = '#ffffff', LITTER = '#f3e7cf', YARD = '#e4eed8', WATER = '#bfe0ee', WATER_D = '#2b7a9b', SOIL = '#d9b98a', LIME = '#c8f169', STEEL = '#d5dcd8', ROOF = '#0b6b45', WARM = '#f6cfa9';

    public function __construct(float $metresWide, float $metresHigh, private string $title, float $width = 860, float $tallest = 520)
    {
        $this->scale = min(($width - 2 * self::PAD) / max(0.1, $metresWide), $tallest / max(0.1, $metresHigh));
        $this->w = $width;
        $this->h = $metresHigh * $this->scale + 2 * self::PAD;
        $this->left = ($width - $metresWide * $this->scale) / 2;
    }

    private float $left;

    public function x(float $m): float
    {
        return round($this->left + $m * $this->scale, 1);
    }

    public function y(float $m): float
    {
        return round(self::PAD + $m * $this->scale, 1);
    }

    public function px(float $m): float
    {
        return $m * $this->scale;
    }

    public function raw(string $svg): self
    {
        $this->body[] = $svg;

        return $this;
    }

    public function rect(float $x, float $y, float $w, float $h, string $fill = 'none', string $stroke = self::INK, float $line = 1.5, string $more = ''): self
    {
        return $this->raw(sprintf('<rect x="%s" y="%s" width="%s" height="%s" fill="%s" stroke="%s" stroke-width="%s"%s/>', $this->x($x), $this->y($y), round($this->px($w), 1), round($this->px($h), 1), $fill, $stroke, $line, $more ? " $more" : ''));
    }

    public function line(float $x1, float $y1, float $x2, float $y2, string $stroke = self::INK, float $line = 1.5, ?string $dash = null): self
    {
        return $this->raw(sprintf('<line x1="%s" y1="%s" x2="%s" y2="%s" stroke="%s" stroke-width="%s"%s/>', $this->x($x1), $this->y($y1), $this->x($x2), $this->y($y2), $stroke, $line, $dash ? ' stroke-dasharray="'.$dash.'"' : ''));
    }

    /** @param list<array{0: float, 1: float}> $points */
    public function shape(array $points, string $fill, string $stroke = self::INK, float $line = 1.5): self
    {
        return $this->raw(sprintf('<polygon points="%s" fill="%s" stroke="%s" stroke-width="%s" stroke-linejoin="round"/>', implode(' ', array_map(fn ($p) => $this->x($p[0]).','.$this->y($p[1]), $points)), $fill, $stroke, $line));
    }

    /** Radius in pixels, so that small things stay visible on a big plan. */
    public function dot(float $x, float $y, float $r = 4, string $fill = self::LEAF, string $stroke = 'none'): self
    {
        return $this->raw(sprintf('<circle cx="%s" cy="%s" r="%s" fill="%s" stroke="%s"/>', $this->x($x), $this->y($y), $r, $fill, $stroke));
    }

    public function text(float $x, float $y, string $text, int $size = 13, string $anchor = 'middle', string $fill = self::INK, int $dy = 0, bool $bold = true): self
    {
        return $this->raw(sprintf('<text x="%s" y="%s" font-family="Manrope, sans-serif" font-size="%d" font-weight="%s" text-anchor="%s" fill="%s">%s</text>', $this->x($x), $this->y($y) + $dy, $size, $bold ? '700' : '500', $anchor, $fill, e($text)));
    }

    /** A label inside a box, left out when the box is too small to hold it. */
    public function label(float $x, float $y, float $w, float $h, string $text, ?string $sub = null): self
    {
        $size = 13;
        $needs = strlen($text) * 7.2;
        if ($needs > $this->px($w) - 6 && $needs * 0.85 <= $this->px($w) - 4) {
            $size = 11;
        } elseif ($needs > $this->px($w) - 6) {
            return $this;
        }
        if ($this->px($h) < 18) {
            return $this;
        }
        $two = $sub && $this->px($h) > 40 && strlen($sub) * 6 < $this->px($w) - 4;
        // A light plate keeps words readable over lines.
        $wide = min($this->px($w) - 2, max($needs * $size / 13, $two ? strlen($sub) * 6 : 0) + 10);
        $this->raw(sprintf('<rect x="%s" y="%s" width="%s" height="%s" rx="5" fill="#ffffff" fill-opacity="0.82"/>', round($this->x($x + $w / 2) - $wide / 2, 1), round($this->y($y + $h / 2) - ($two ? 19 : 11), 1), round($wide, 1), $two ? 36 : 21));
        $this->text($x + $w / 2, $y + $h / 2, $text, $size, dy: $two ? -4 : 4);

        return $two ? $this->text($x + $w / 2, $y + $h / 2, $sub, 11, fill: self::SOFT, dy: 12, bold: false) : $this;
    }

    public function across(float $x1, float $x2, float $y, string $text, int $off = -22): self
    {
        $py = $this->y($y) + $off;
        [$a, $b] = [$this->x($x1), $this->x($x2)];

        return $this->raw("<path d=\"M{$a} {$py}H{$b}M{$a} ".($py - 5).'V'.($py + 5)."M{$b} ".($py - 5).'V'.($py + 5).'" stroke="'.self::SOFT.'" stroke-width="1.2" fill="none"/>')
            ->raw('<text x="'.(($a + $b) / 2).'" y="'.($py + ($off < 0 ? -7 : 17)).'" font-family="Manrope, sans-serif" font-size="13" font-weight="700" text-anchor="middle" fill="'.self::INK.'">'.e($text).'</text>');
    }

    public function down(float $x, float $y1, float $y2, string $text, int $off = -22): self
    {
        $px = $this->x($x) + $off;
        [$a, $b] = [$this->y($y1), $this->y($y2)];
        $tx = $px + ($off < 0 ? -7 : 16);
        $ty = ($a + $b) / 2;

        return $this->raw("<path d=\"M{$px} {$a}V{$b}M".($px - 5)." {$a}H".($px + 5).'M'.($px - 5)." {$b}H".($px + 5).'" stroke="'.self::SOFT.'" stroke-width="1.2" fill="none"/>')
            ->raw("<text x=\"{$tx}\" y=\"{$ty}\" transform=\"rotate(-90 {$tx} {$ty})\" font-family=\"Manrope, sans-serif\" font-size=\"13\" font-weight=\"700\" text-anchor=\"middle\" fill=\"".self::INK.'">'.e($text).'</text>');
    }

    public function north(): self
    {
        $x = $this->w - 34;

        return $this->raw("<path d=\"M{$x} 20l8 22-8-5-8 5z\" fill=\"".self::LEAF."\"/><text x=\"{$x}\" y=\"56\" font-family=\"Manrope, sans-serif\" font-size=\"12\" font-weight=\"800\" text-anchor=\"middle\" fill=\"".self::INK.'">N</text>');
    }

    /** @param array<string, string> $items name => colour */
    public function key(array $items): self
    {
        $x = 20;
        $y = $this->h - 16;
        foreach ($items as $name => $c) {
            $this->raw("<rect x=\"{$x}\" y=\"".($y - 10)."\" width=\"12\" height=\"12\" rx=\"3\" fill=\"{$c}\" stroke=\"".self::SOFT.'" stroke-width="0.8"/><text x="'.($x + 17)."\" y=\"{$y}\" font-family=\"Manrope, sans-serif\" font-size=\"12\" font-weight=\"600\" fill=\"".self::SOFT.'">'.e($name).'</text>');
            $x += 34 + strlen($name) * 6.6;
        }

        return $this;
    }

    public function svg(): string
    {
        $h = round($this->h);

        return "<svg xmlns=\"http://www.w3.org/2000/svg\" viewBox=\"0 0 {$this->w} {$h}\" role=\"img\" aria-label=\"".e($this->title).'"><rect width="100%" height="100%" fill="#fbfcfb"/><text x="20" y="28" font-family="Manrope, sans-serif" font-size="16" font-weight="800" fill="'.self::INK.'">'.e($this->title).'</text>'.implode('', $this->body).'</svg>';
    }
}
