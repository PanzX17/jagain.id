<?php

namespace App\Services\SiteScan;

use App\Models\SiteScan;
use Phar;
use PharData;

/**
 * Laporan Uji Keamanan Website dalam format Word (.docx).
 * Dirakit dengan PharData bawaan PHP, jadi tidak butuh pustaka tambahan maupun ext-zip.
 * Bukti temuan berasal dari situs yang dipindai (tak tepercaya): semua teks lewat esc().
 */
class WordReport
{
    private const SEVERITY = ['critical' => 'Kritis', 'high' => 'Tinggi', 'medium' => 'Sedang', 'low' => 'Rendah', 'info' => 'Info'];
    private const STATUS = ['queued' => 'Dalam antrian', 'running' => 'Berjalan', 'done' => 'Selesai', 'failed' => 'Gagal'];
    private const COLOR = ['critical' => '991B1B', 'high' => 'C2410C', 'medium' => 'A16207', 'low' => '1D4ED8', 'info' => '475569'];

    /** Isi berkas .docx sebagai string biner. */
    public function build(SiteScan $scan): string
    {
        $tmp = tempnam(sys_get_temp_dir(), 'ssr');
        $path = $tmp . '.zip';

        try {
            $zip = new PharData($path, 0, null, Phar::ZIP);
            $zip->addFromString('[Content_Types].xml', $this->contentTypes());
            $zip->addFromString('_rels/.rels', $this->rels());
            $zip->addFromString('word/_rels/document.xml.rels', $this->documentRels());
            $zip->addFromString('word/styles.xml', $this->styles());
            $zip->addFromString('word/document.xml', $this->document($scan));
            unset($zip);

            return file_get_contents($path);
        } finally {
            @unlink($path);
            @unlink($tmp);
        }
    }

    private function document(SiteScan $scan): string
    {
        $time = fn ($at) => $at ? $at->copy()->timezone(config('app.timezone'))->format('d-m-Y H:i T') : '-';

        $body = $this->p('Laporan Uji Keamanan Website', 'Title');
        $body .= $this->p('jagain.id');
        $body .= $this->table([
            ['Domain', $scan->domain],
            ['URL target', $scan->target_url],
            ['Status', self::STATUS[$scan->status] ?? $scan->status],
            ['Kedalaman', ucfirst($scan->depth ?: 'standar')],
            ['Cakupan', implode(', ', array_map(fn ($s) => SiteScan::SCOPES[$s] ?? $s, $scan->scopes ?? []))],
            ['Diminta oleh', $scan->user?->name ?? '-'],
            ['Waktu pemindaian', $time($scan->created_at)],
            ['Selesai', $time($scan->finished_at)],
            ['Persetujuan wewenang', $time($scan->consented_at)],
            ['Pemindaian ke', (string) ($scan->scan_count ?: 1)],
        ]);

        if ($scan->error) {
            $body .= $this->p('Kesalahan', 'Heading1') . $this->p($scan->error);
        }

        if ($scan->summary) {
            $previous = $scan->previous_summary;
            $rows = [array_merge(['Tingkat', 'Jumlah'], $previous ? ['Sebelumnya'] : [])];
            foreach (self::SEVERITY as $key => $label) {
                $rows[] = array_merge([$label, (string) ($scan->summary[$key] ?? 0)], $previous ? [(string) ($previous[$key] ?? 0)] : []);
            }
            $body .= $this->p('Ringkasan', 'Heading1') . $this->table($rows, true);
        }

        $body .= $this->p('Temuan', 'Heading1');
        $findings = $scan->findings ?? [];
        if (!$findings) {
            $body .= $this->p($scan->status === 'done' ? 'Tidak ada temuan pada cakupan yang dipindai.' : 'Belum ada temuan yang tercatat.');
        }
        foreach (array_values($findings) as $i => $f) {
            $severity = $f['severity'] ?? 'info';
            $body .= $this->p(($i + 1) . '. ' . ($f['title'] ?? '-'), 'Heading2');
            $body .= $this->p('Tingkat: ' . (self::SEVERITY[$severity] ?? $severity), null, self::COLOR[$severity] ?? null, true);
            foreach (['evidence' => 'Bukti', 'why' => 'Mengapa berisiko', 'fix' => 'Saran perbaikan'] as $key => $label) {
                $body .= $this->p($label, 'Heading3') . $this->p((string) ($f[$key] ?? '-'));
            }
            if (($f['advice_source'] ?? null) === 'static') {
                $body .= $this->p('Saran bersifat standar per kategori (belum dibuat oleh AI).', null, '64748B');
            }
        }

        if ($scan->tool_versions) {
            $body .= $this->p('Tool yang dipakai', 'Heading1');
            foreach ($scan->tool_versions as $tool => $version) {
                $body .= $this->p("{$tool} {$version}");
            }
        }

        // A4, margin 2 cm.
        return $this->xml('<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body>' . $body
            . '<w:sectPr><w:pgSz w:w="11906" w:h="16838"/><w:pgMar w:top="1134" w:right="1134" w:bottom="1134" w:left="1134" w:header="567" w:footer="567" w:gutter="0"/></w:sectPr>'
            . '</w:body></w:document>');
    }

    private function p(string $text, ?string $style = null, ?string $color = null, bool $bold = false): string
    {
        $pPr = $style ? "<w:pPr><w:pStyle w:val=\"{$style}\"/></w:pPr>" : '';
        $rPr = ($bold ? '<w:b/>' : '') . ($color ? "<w:color w:val=\"{$color}\"/>" : '');
        $rPr = $rPr ? "<w:rPr>{$rPr}</w:rPr>" : '';
        $runs = implode("<w:r><w:br/></w:r>", array_map(
            fn ($line) => "<w:r>{$rPr}<w:t xml:space=\"preserve\">{$this->esc($line)}</w:t></w:r>",
            preg_split('/\r\n|\r|\n/', $text),
        ));

        return "<w:p>{$pPr}{$runs}</w:p>";
    }

    /** Tabel bergaris. $header = baris pertama dicetak tebal; selain itu kolom pertama yang tebal. */
    private function table(array $rows, bool $header = false): string
    {
        $columns = count($rows[0]);
        $widths = $columns === 2 ? [2800, 6838] : array_fill(0, $columns, intdiv(9638, $columns));

        $border = '';
        foreach (['top', 'left', 'bottom', 'right', 'insideH', 'insideV'] as $side) {
            $border .= "<w:{$side} w:val=\"single\" w:sz=\"4\" w:color=\"CBD5E1\"/>";
        }
        $xml = "<w:tbl><w:tblPr><w:tblW w:w=\"9638\" w:type=\"dxa\"/><w:tblBorders>{$border}</w:tblBorders>"
            . '<w:tblCellMar><w:left w:w="100" w:type="dxa"/><w:right w:w="100" w:type="dxa"/></w:tblCellMar></w:tblPr><w:tblGrid>';
        foreach ($widths as $w) {
            $xml .= "<w:gridCol w:w=\"{$w}\"/>";
        }
        $xml .= '</w:tblGrid>';

        foreach ($rows as $r => $row) {
            $xml .= '<w:tr>';
            foreach ($row as $c => $cell) {
                $bold = $header ? $r === 0 : $c === 0;
                $xml .= "<w:tc><w:tcPr><w:tcW w:w=\"{$widths[$c]}\" w:type=\"dxa\"/></w:tcPr>{$this->p((string) $cell, null, null, $bold)}</w:tc>";
            }
            $xml .= '</w:tr>';
        }

        return $xml . '</w:tbl>';
    }

    private function esc(string $text): string
    {
        // Karakter kontrol tidak sah di XML dan membuat Word menolak membuka berkas.
        $clean = preg_replace('/[^\x{9}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', mb_scrub($text, 'UTF-8'));

        return htmlspecialchars($clean, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    private function xml(string $body): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . $body;
    }

    private function styles(): string
    {
        $style = fn (string $id, string $name, int $size, int $before, ?int $level = null) =>
            "<w:style w:type=\"paragraph\" w:styleId=\"{$id}\"><w:name w:val=\"{$name}\"/><w:basedOn w:val=\"Normal\"/><w:next w:val=\"Normal\"/><w:qFormat/>"
            . "<w:pPr><w:keepNext/><w:spacing w:before=\"{$before}\" w:after=\"80\"/>" . ($level === null ? '' : "<w:outlineLvl w:val=\"{$level}\"/>") . '</w:pPr>'
            . "<w:rPr><w:b/><w:color w:val=\"0B2F2A\"/><w:sz w:val=\"{$size}\"/></w:rPr></w:style>";

        return $this->xml('<w:styles xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">'
            . '<w:docDefaults><w:rPrDefault><w:rPr><w:rFonts w:ascii="Calibri" w:hAnsi="Calibri" w:cs="Calibri"/><w:sz w:val="22"/><w:lang w:val="id-ID"/></w:rPr></w:rPrDefault>'
            . '<w:pPrDefault><w:pPr><w:spacing w:after="100" w:line="259" w:lineRule="auto"/></w:pPr></w:pPrDefault></w:docDefaults>'
            . '<w:style w:type="paragraph" w:default="1" w:styleId="Normal"><w:name w:val="Normal"/><w:qFormat/></w:style>'
            . $style('Title', 'Title', 40, 0)
            . $style('Heading1', 'heading 1', 30, 320, 0)
            . $style('Heading2', 'heading 2', 26, 240, 1)
            . $style('Heading3', 'heading 3', 22, 120, 2)
            . '</w:styles>');
    }

    private function contentTypes(): string
    {
        return $this->xml('<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/>'
            . '<Override PartName="/word/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.styles+xml"/>'
            . '</Types>');
    }

    private function rels(): string
    {
        return $this->xml('<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/>'
            . '</Relationships>');
    }

    private function documentRels(): string
    {
        return $this->xml('<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            . '</Relationships>');
    }
}
