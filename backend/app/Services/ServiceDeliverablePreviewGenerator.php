<?php

namespace App\Services;

use PhpZip\ZipFile;
use RuntimeException;
use setasign\Fpdi\Tfpdf\Fpdi;
use Throwable;

class ServiceDeliverablePreviewGenerator
{
    public function generate(
        string $sourcePath,
        string $mimeType,
        string $targetPath,
        string $extension,
    ): void {
        try {
            $pdf = new Fpdi;
            $pdf->SetAutoPageBreak(false);

            if ($extension === 'docx') {
                $this->addWordPreview($pdf, $sourcePath);
            } elseif ($mimeType === 'application/pdf') {
                $pageCount = $pdf->setSourceFile($sourcePath);

                for ($pageNumber = 1; $pageNumber <= $pageCount; $pageNumber++) {
                    $template = $pdf->importPage($pageNumber);
                    $size = $pdf->getTemplateSize($template);
                    $width = $size['width'];
                    $height = $size['height'];

                    $pdf->AddPage($size['orientation'], [$width, $height]);
                    $pdf->useTemplate($template, 0, 0, $width, $height);
                    $this->addWatermark($pdf, $width, $height);
                }
            } elseif (in_array($mimeType, ['image/jpeg', 'image/png'], true)) {
                $image = @getimagesize($sourcePath);
                if ($image === false) {
                    throw new RuntimeException('Format gambar tidak dapat diproses.');
                }

                $pageWidth = $image[0] > $image[1] ? 297 : 210;
                $pageHeight = $image[0] > $image[1] ? 210 : 297;
                $margin = 10;
                $scale = min(
                    ($pageWidth - 2 * $margin) / $image[0],
                    ($pageHeight - 2 * $margin) / $image[1],
                );
                $width = $image[0] * $scale;
                $height = $image[1] * $scale;
                $x = ($pageWidth - $width) / 2;
                $y = ($pageHeight - $height) / 2;

                $pdf->AddPage($pageWidth > $pageHeight ? 'L' : 'P', [$pageWidth, $pageHeight]);
                $pdf->Image($sourcePath, $x, $y, $width, $height, $mimeType === 'image/png' ? 'PNG' : 'JPG');
                $this->addWatermark($pdf, $pageWidth, $pageHeight);
            } else {
                throw new RuntimeException('Format file ini belum didukung untuk pratinjau.');
            }

            $pdf->Output('F', $targetPath);
        } catch (Throwable $exception) {
            if (is_file($targetPath)) {
                unlink($targetPath);
            }

            throw new ServiceDeliverablePreviewGenerationException(
                'File gagal diproses menjadi pratinjau. Untuk dokumen Word, simpan sebagai DOCX; untuk PDF dan gambar, coba unggah ulang file.',
                previous: $exception,
            );
        }
    }

    private function addWordPreview(Fpdi $pdf, string $sourcePath): void
    {
        $archive = new ZipFile;
        $archive->openFile($sourcePath);
        $xml = $archive->getEntryContents('word/document.xml');
        if (strlen($xml) > 20 * 1024 * 1024) {
            throw new RuntimeException('Dokumen Word terlalu besar untuk dipratinjau.');
        }

        $document = new \DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $loaded = $document->loadXML($xml, LIBXML_NONET | LIBXML_NOBLANKS);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        if (! $loaded) {
            throw new RuntimeException('Isi dokumen Word tidak dapat dibaca.');
        }

        $paragraphs = [];
        foreach ($document->getElementsByTagNameNS(
            'http://schemas.openxmlformats.org/wordprocessingml/2006/main',
            'p',
        ) as $paragraph) {
            $text = '';
            foreach ($paragraph->getElementsByTagNameNS(
                'http://schemas.openxmlformats.org/wordprocessingml/2006/main',
                't',
            ) as $run) {
                $text .= $run->textContent;
            }
            if (trim($text) !== '') {
                $paragraphs[] = trim($text);
            }
        }

        $pdf->SetMargins(15, 18, 15);
        $pdf->AddPage();
        $this->addWatermark($pdf, $pdf->GetPageWidth(), $pdf->GetPageHeight());
        $pdf->SetFont('Helvetica', 'B', 14);
        $pdf->SetTextColor(45, 70, 76);
        $pdf->MultiCell(0, 8, 'Pratinjau dokumen Word');
        $pdf->Ln(3);
        $pdf->SetFont('Helvetica', '', 11);
        $pdf->SetTextColor(35, 35, 35);
        $content = implode("\n\n", $paragraphs);
        if ($content === '') {
            $content = 'Dokumen tidak memiliki teks yang dapat ditampilkan.';
        }

        foreach (explode("\n", wordwrap($content, 110, "\n", true)) as $line) {
            if ($pdf->GetY() > $pdf->GetPageHeight() - 24) {
                $pdf->AddPage();
                $this->addWatermark($pdf, $pdf->GetPageWidth(), $pdf->GetPageHeight());
            }
            $pdf->MultiCell(0, 6, iconv('UTF-8', 'ISO-8859-1//TRANSLIT', $line) ?: '');
        }
    }

    private function addWatermark(Fpdi $pdf, float $width, float $height): void
    {
        $label = 'SiTOKO - PREVIEW BELUM LUNAS';
        $pdf->SetFont('Helvetica', 'B', 12);
        $labelWidth = $pdf->GetStringWidth($label);
        $stepX = $labelWidth + 27;

        for ($y = 22; $y < $height; $y += 42) {
            for ($x = 8; $x + $labelWidth + 8 < $width; $x += $stepX) {
                $pdf->SetFillColor(36, 112, 132);
                $pdf->SetTextColor(255, 255, 255);
                $pdf->Rect($x, $y - 7, 7, 7, 'F');
                $pdf->SetFont('Helvetica', 'B', 6);
                $pdf->SetTextColor(255, 255, 255);
                $pdf->Text($x + 1.6, $y - 2, 'S');
                $pdf->SetFont('Helvetica', 'B', 12);
                $pdf->SetTextColor(80, 120, 128);
                $pdf->Text($x + 10, $y, $label);
            }
        }

        $pdf->SetTextColor(0, 0, 0);
    }
}
