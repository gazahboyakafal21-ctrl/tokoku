<?php

namespace App\Services;

use RuntimeException;
use setasign\Fpdi\Tfpdf\Fpdi;
use Throwable;

class ServiceDeliverablePreviewGenerator
{
    public function generate(string $sourcePath, string $mimeType, string $targetPath): void
    {
        try {
            $pdf = new Fpdi;
            $pdf->SetAutoPageBreak(false);

            if ($mimeType === 'application/pdf') {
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
            } else {
                $image = @getimagesize($sourcePath);
                if ($image === false || ! in_array($mimeType, ['image/jpeg', 'image/png'], true)) {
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
            }

            $pdf->Output('F', $targetPath);
        } catch (Throwable $exception) {
            if (is_file($targetPath)) {
                unlink($targetPath);
            }

            throw new ServiceDeliverablePreviewGenerationException(
                'File gagal diproses menjadi pratinjau ber-watermark. Simpan ulang file sebagai PDF, JPG, atau PNG lalu coba kembali.',
                previous: $exception,
            );
        }
    }

    private function addWatermark(Fpdi $pdf, float $width, float $height): void
    {
        $label = 'SITOKO - PREVIEW BELUM LUNAS';
        $pdf->SetFont('Helvetica', 'B', 16);
        $pdf->SetTextColor(145, 145, 145);
        $labelWidth = $pdf->GetStringWidth($label);
        $stepX = $labelWidth + 18;

        for ($y = 24; $y < $height; $y += 48) {
            for ($x = 8; $x + $labelWidth < $width; $x += $stepX) {
                $pdf->Text($x, $y, $label);
            }
        }

        $pdf->SetTextColor(0, 0, 0);
    }
}
