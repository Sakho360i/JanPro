<?php

namespace App\Support;

/**
 * Générateur PDF minimal (A4, polices standard Helvetica), sans dépendance.
 * Suffisant pour des documents tabulaires comme les bulletins. Le texte est
 * encodé en WinAnsi (Windows-1252) : les accents français passent.
 * Coordonnées en points, origine en HAUT à gauche (converties pour le PDF).
 */
class PdfWriter
{
    public const WIDTH = 595.28;

    public const HEIGHT = 841.89;

    /** Largeurs Helvetica / Helvetica-Bold (1/1000 em) des caractères 32 à 126. */
    private const W_REGULAR = [278, 278, 355, 556, 556, 889, 667, 191, 333, 333, 389, 584, 278, 333, 278, 278, 556, 556, 556, 556, 556, 556, 556, 556, 556, 556, 278, 278, 584, 584, 584, 556, 1015, 667, 667, 722, 722, 667, 611, 778, 722, 278, 500, 667, 556, 833, 722, 778, 667, 778, 722, 667, 611, 722, 667, 944, 667, 667, 611, 278, 278, 278, 469, 556, 333, 556, 556, 500, 556, 556, 278, 556, 556, 222, 222, 500, 222, 833, 556, 556, 556, 556, 333, 500, 278, 556, 500, 722, 500, 500, 500, 334, 260, 334, 584];

    private const W_BOLD = [278, 333, 474, 556, 556, 889, 722, 238, 333, 333, 389, 584, 278, 333, 278, 278, 556, 556, 556, 556, 556, 556, 556, 556, 556, 556, 333, 333, 584, 584, 584, 611, 975, 722, 722, 722, 722, 667, 611, 778, 722, 278, 556, 722, 611, 833, 722, 778, 667, 778, 722, 667, 611, 722, 667, 944, 667, 667, 611, 333, 278, 333, 584, 556, 333, 556, 611, 556, 611, 556, 333, 611, 611, 278, 278, 556, 278, 889, 611, 611, 611, 611, 389, 556, 333, 611, 556, 778, 556, 556, 500, 389, 280, 389, 584];

    /** @var list<string> */
    private array $pages = [];

    private string $current = '';

    public function __construct(private string $title = 'Document') {}

    public function addPage(): self
    {
        $this->flush();
        $this->current = '';

        return $this;
    }

    /** $align : left, right, center (x = bord gauche, droit ou centre). */
    public function text(float $x, float $y, string $text, float $size = 10, bool $bold = false, string $align = 'left', array $rgb = [0, 0, 0]): self
    {
        $width = $this->textWidth($text, $size, $bold);
        $x = match ($align) {
            'right' => $x - $width,
            'center' => $x - $width / 2,
            default => $x,
        };
        $font = $bold ? 'F2' : 'F1';
        $this->current .= sprintf(
            "BT %s rg /%s %s Tf %s %s Td (%s) Tj ET\n",
            $this->color($rgb), $font, $this->n($size), $this->n($x), $this->n(self::HEIGHT - $y), $this->escape($text)
        );

        return $this;
    }

    /** Coupe le texte pour tenir dans $maxWidth ; renvoie la hauteur utilisée. */
    public function paragraph(float $x, float $y, string $text, float $maxWidth, float $size = 10, bool $bold = false, float $leading = 1.3): float
    {
        $lines = [];
        $line = '';
        foreach (preg_split('/\s+/', trim($text)) as $word) {
            $try = $line === '' ? $word : $line.' '.$word;
            if ($line !== '' && $this->textWidth($try, $size, $bold) > $maxWidth) {
                $lines[] = $line;
                $line = $word;
            } else {
                $line = $try;
            }
        }
        if ($line !== '') {
            $lines[] = $line;
        }
        foreach ($lines as $i => $l) {
            $this->text($x, $y + $i * $size * $leading, $l, $size, $bold);
        }

        return count($lines) * $size * $leading;
    }

    public function line(float $x1, float $y1, float $x2, float $y2, float $width = 0.5, array $rgb = [0, 0, 0]): self
    {
        $this->current .= sprintf(
            "%s RG %s w %s %s m %s %s l S\n",
            $this->color($rgb), $this->n($width), $this->n($x1), $this->n(self::HEIGHT - $y1), $this->n($x2), $this->n(self::HEIGHT - $y2)
        );

        return $this;
    }

    /** Rectangle (x, y = coin haut gauche). Rempli si $fill est donné, sinon contour. */
    public function rect(float $x, float $y, float $w, float $h, ?array $fill = null, ?array $stroke = [0, 0, 0], float $lineWidth = 0.5): self
    {
        $ops = '';
        if ($fill) {
            $ops .= $this->color($fill).' rg ';
        }
        if ($stroke) {
            $ops .= strtoupper($this->color($stroke)).' RG '.$this->n($lineWidth).' w ';
        }
        $op = $fill && $stroke ? 'B' : ($fill ? 'f' : 'S');
        $this->current .= sprintf("%s%s %s %s %s re %s\n", $ops, $this->n($x), $this->n(self::HEIGHT - $y - $h), $this->n($w), $this->n($h), $op);

        return $this;
    }

    public function textWidth(string $text, float $size, bool $bold = false): float
    {
        $widths = $bold ? self::W_BOLD : self::W_REGULAR;
        $ascii = self::toAscii($text);
        $total = 0;
        for ($i = 0, $len = strlen($ascii); $i < $len; $i++) {
            $code = ord($ascii[$i]);
            $total += $widths[$code - 32] ?? 556;
        }

        return $total * $size / 1000;
    }

    public function output(): string
    {
        $this->flush();
        if (! $this->pages) {
            $this->pages[] = '';
        }

        $objects = [];
        $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objects[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $objects[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
        $objects[5] = '<< /Title ('.$this->escape($this->title).') /Producer (JangPro) >>';
        $kids = [];
        $next = 6;
        foreach ($this->pages as $content) {
            $pageId = $next++;
            $contentId = $next++;
            $kids[] = "$pageId 0 R";
            $objects[$pageId] = sprintf(
                '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %s %s] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents %d 0 R >>',
                $this->n(self::WIDTH), $this->n(self::HEIGHT), $contentId
            );
            if (function_exists('gzcompress')) {
                $data = gzcompress($content);
                $objects[$contentId] = '<< /Length '.strlen($data)." /Filter /FlateDecode >>\nstream\n".$data."\nendstream";
            } else {
                $objects[$contentId] = '<< /Length '.strlen($content)." >>\nstream\n".$content."\nendstream";
            }
        }
        $objects[2] = '<< /Type /Pages /Kids ['.implode(' ', $kids).'] /Count '.count($kids).' >>';
        ksort($objects);

        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];
        foreach ($objects as $id => $body) {
            $offsets[$id] = strlen($pdf);
            $pdf .= "$id 0 obj\n$body\nendobj\n";
        }
        $xref = strlen($pdf);
        $count = max(array_keys($objects)) + 1;
        $pdf .= "xref\n0 $count\n0000000000 65535 f \n";
        for ($i = 1; $i < $count; $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i] ?? 0);
        }
        $pdf .= "trailer\n<< /Size $count /Root 1 0 R /Info 5 0 R >>\nstartxref\n$xref\n%%EOF\n";

        return $pdf;
    }

    public function pageCount(): int
    {
        return count($this->pages) + ($this->current !== '' ? 1 : 0);
    }

    private function flush(): void
    {
        if ($this->current !== '') {
            $this->pages[] = $this->current;
            $this->current = '';
        }
    }

    private function escape(string $text): string
    {
        $encoded = mb_convert_encoding($text, 'Windows-1252', 'UTF-8');

        return strtr($encoded, ['\\' => '\\\\', '(' => '\\(', ')' => '\\)', "\r" => '', "\n" => ' ']);
    }

    /** Approximation pour le calcul des largeurs : « é » mesuré comme « e ». */
    private static function toAscii(string $text): string
    {
        $t = strtr($text, ['œ' => 'oe', 'Œ' => 'OE', 'æ' => 'ae', '’' => "'", '«' => '<', '»' => '>', "\u{202F}" => ' ', "\u{00A0}" => ' ', '—' => '--', '–' => '-', '·' => '.']);
        $t = class_exists(\Normalizer::class) ? \Normalizer::normalize($t, \Normalizer::FORM_D) : $t;

        return preg_replace('/[^\x20-\x7E]/', '', (string) $t);
    }

    private function color(array $rgb): string
    {
        return implode(' ', array_map(fn ($c) => $this->n($c / 255), $rgb));
    }

    private function n(float $v): string
    {
        return rtrim(rtrim(number_format($v, 3, '.', ''), '0'), '.') ?: '0';
    }
}
