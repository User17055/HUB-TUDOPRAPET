<?php
declare(strict_types=1);

/**
 * PDF A4 com a fonte Poppins embutida: texto, linhas e fotos JPEG transparentes, sem dependência.
 * Medidas em pontos, a partir do canto superior esquerdo. Fontes em backend/assets/fonts (só o alfabeto latino, com as larguras em poppins.json).
 */
final class Pdf
{
    public const WIDTH = 595.0;
    public const HEIGHT = 842.0;
    private const ASSETS = __DIR__ . '/../assets/';
    private const FONTS = ['R' => 'Regular', 'B' => 'SemiBold'];

    private static ?array $metrics = null;
    private array $pages = [];
    private array $images = [];
    private array $states = [];
    private int $page = -1;

    public function addPage(): void { $this->pages[] = ''; $this->page = count($this->pages) - 1; }
    public function pageCount(): int { return count($this->pages); }
    public function goTo(int $page): void { $this->page = $page; }

    public function line(float $x1, float $y1, float $x2, float $y2, string $color, float $thickness): void
    {
        $this->add(sprintf("%s RG %.2F w 1 J %.2F %.2F m %.2F %.2F l S\n", self::rgb($color), $thickness, $x1, self::HEIGHT - $y1, $x2, self::HEIGHT - $y2));
    }

    /** Foto JPEG centralizada no ponto, com o lado maior em $max e transparência de 0 (invisível) a 1. */
    public function image(string $file, float $x, float $y, float $max, float $opacity): void
    {
        $this->images[$file] ??= 'I' . count($this->images); $state = 'G' . (int)round($opacity * 100); $this->states[$state] = $opacity;
        [$w, $h] = getimagesize($file); $scale = $max / max($w, $h); $w *= $scale; $h *= $scale;
        $this->add(sprintf("q /%s gs %.2F 0 0 %.2F %.2F %.2F cm /%s Do Q
", $state, $w, $h, $x - $w / 2, self::HEIGHT - $y - $h / 2, $this->images[$file]));
    }

    /** $y é a linha de base. $x é o começo, o meio (C) ou o fim (R) do texto. */
    public function text(float $x, float $y, string $text, float $size = 8, string $color = '#172033', bool $bold = false, string $align = 'L'): void
    {
        if ($align !== 'L') $x -= self::width($text, $size, $bold) / ($align === 'C' ? 2 : 1);
        $this->add(sprintf("BT %s rg /%s %.2F Tf %.2F %.2F Td (%s) Tj ET\n", self::rgb($color), $bold ? 'B' : 'R', $size, $x, self::HEIGHT - $y, strtr(self::encode($text), ['\\' => '\\\\', '(' => '\\(', ')' => '\\)'])));
    }

    /** Texto cortado com reticências para caber na largura. */
    public static function fit(string $text, float $max, float $size, bool $bold = false): string
    {
        if (self::width($text, $size, $bold) <= $max) return $text;
        while ($text !== '' && self::width(rtrim($text) . '…', $size, $bold) > $max) $text = mb_substr($text, 0, -1);
        return rtrim($text) . '…';
    }

    public function output(): string
    {
        $objects = ['<< /Type /Catalog /Pages 2 0 R >>', '']; $fonts = ''; $xobjects = '';
        foreach (self::FONTS as $key => $name) {
            $m = self::metrics()[$name]; $n = count($objects) + 1; $fonts .= "/{$key} {$n} 0 R ";
            $ttf = (string)file_get_contents(self::ASSETS . "fonts/Poppins-{$name}.ttf"); $packed = (string)gzcompress($ttf);
            $objects[] = "<< /Type /Font /Subtype /TrueType /BaseFont /Poppins-{$name} /Encoding /WinAnsiEncoding /FirstChar 32 /LastChar 255 /Widths [" . implode(' ', $m['widths']) . '] /FontDescriptor ' . ($n + 1) . ' 0 R >>';
            $objects[] = "<< /Type /FontDescriptor /FontName /Poppins-{$name} /Flags 32 /FontBBox [" . implode(' ', $m['bbox']) . "] /ItalicAngle 0 /Ascent {$m['ascent']} /Descent {$m['descent']} /CapHeight {$m['cap']} /StemV 80 /FontFile2 " . ($n + 2) . ' 0 R >>';
            $objects[] = '<< /Length ' . strlen($packed) . ' /Length1 ' . strlen($ttf) . " /Filter /FlateDecode >>\nstream\n{$packed}\nendstream";
        }
        foreach ($this->images as $file => $key) {
            $jpeg = (string)file_get_contents($file); [$w, $h] = getimagesizefromstring($jpeg);
            $objects[] = "<< /Type /XObject /Subtype /Image /Width {$w} /Height {$h} /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length " . strlen($jpeg) . " >>\nstream\n{$jpeg}\nendstream";
            $xobjects .= "/{$key} " . count($objects) . ' 0 R ';
        }
        $kids = []; $states = '';
        foreach ($this->states as $key => $opacity) $states .= sprintf('/%s << /ca %.2F >> ', $key, $opacity);
        foreach ($this->pages as $content) {
            $objects[] = '<< /Length ' . strlen($content) . " >>\nstream\n{$content}endstream";
            $objects[] = sprintf('<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %d %d] /Resources << /Font << %s>> /XObject << %s>> /ExtGState << %s>> >> /Contents %d 0 R >>', self::WIDTH, self::HEIGHT, $fonts, $xobjects, $states, count($objects));
            $kids[] = count($objects) . ' 0 R';
        }
        $objects[1] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . count($kids) . ' >>';
        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n"; $xref = "0000000000 65535 f \n";
        foreach ($objects as $i => $body) { $xref .= sprintf("%010d 00000 n \n", strlen($pdf)); $pdf .= ($i + 1) . " 0 obj\n{$body}\nendobj\n"; }
        $size = count($objects) + 1;
        return $pdf . "xref\n0 {$size}\n{$xref}trailer\n<< /Size {$size} /Root 1 0 R >>\nstartxref\n" . strlen($pdf) . "\n%%EOF\n";
    }

    private function add(string $content): void { $this->pages[$this->page] .= $content; }

    private static function metrics(): array { return self::$metrics ??= json_decode((string)file_get_contents(self::ASSETS . 'fonts/poppins.json'), true, 8, JSON_THROW_ON_ERROR); }

    /** O que a fonte não tem (emoji) vira "?". */
    private static function encode(string $text): string { return mb_convert_encoding($text, 'Windows-1252', 'UTF-8'); }

    private static function width(string $text, float $size, bool $bold): float
    {
        $widths = self::metrics()[self::FONTS[$bold ? 'B' : 'R']]['widths']; $total = 0;
        foreach (unpack('C*', self::encode($text)) ?: [] as $c) $total += $widths[$c - 32] ?? 0;
        return $total * $size / 1000;
    }

    private static function rgb(string $color): string { return implode(' ', array_map(static fn($h) => sprintf('%.3F', hexdec($h) / 255), str_split(substr($color, 1), 2))); }
}
