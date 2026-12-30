<?php

namespace App\Services;

use App\Models\Receipt;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Smalot\PdfParser\Parser;
use Symfony\Component\Process\Process;

class LocalReceiptOcr
{
    public function extract(Receipt $receipt): string
    {
        $directory = sys_get_temp_dir() . '/fintrack-receipt-' . Str::uuid();
        File::ensureDirectoryExists($directory, 0700, true);

        try {
            $inputPath = $directory . '/source.' . ($receipt->mime_type === 'application/pdf' ? 'pdf' : 'image');
            $this->copyPrivateFile($receipt, $inputPath);

            if ($receipt->mime_type === 'application/pdf') {
                $pageCount = $this->getPdfPageCount($inputPath);
                if ($pageCount < 1 || $pageCount > config('receipts.max_pdf_pages')) {
                    throw new RuntimeException('The PDF exceeds the supported page limit for local OCR.');
                }

                $text = $this->extractEmbeddedPdfText($inputPath);
                if (trim($text) !== '') {
                    return trim($text);
                }

                return $this->ocrPdfPages($inputPath, $directory, $pageCount);
            }

            return $this->runTesseract($inputPath);
        } finally {
            if (File::isDirectory($directory) && !File::deleteDirectory($directory)) {
                throw new RuntimeException('Temporary OCR files could not be removed.');
            }
        }
    }

    private function copyPrivateFile(Receipt $receipt, string $targetPath): void
    {
        $source = Storage::disk($receipt->file_disk)->readStream($receipt->file_path);
        if ($source === false) {
            throw new RuntimeException('The private receipt file could not be opened.');
        }

        $target = fopen($targetPath, 'wb');
        if ($target === false) {
            fclose($source);
            throw new RuntimeException('A temporary OCR file could not be created.');
        }

        try {
            if (stream_copy_to_stream($source, $target) === false) {
                throw new RuntimeException('The private receipt file could not be copied for OCR.');
            }
        } finally {
            fclose($source);
            fclose($target);
        }
    }

    private function extractEmbeddedPdfText(string $path): string
    {
        return (new Parser())->parseFile($path)->getText();
    }

    private function getPdfPageCount(string $pdfPath): int
    {
        $info = new Process([config('receipts.pdfinfo_binary'), $pdfPath]);
        $info->setTimeout(20);
        $info->mustRun();

        if (!preg_match('/^Pages:\s+(\d+)\s*$/mi', $info->getOutput(), $matches)) {
            throw new RuntimeException('The PDF page count could not be determined.');
        }

        return (int) $matches[1];
    }

    private function ocrPdfPages(string $pdfPath, string $directory, int $pageCount): string
    {
        $prefix = $directory . '/page';
        $convert = new Process([
            config('receipts.pdftoppm_binary'),
            '-f',
            '1',
            '-l',
            (string) $pageCount,
            '-r',
            '180',
            '-png',
            $pdfPath,
            $prefix,
        ]);
        $convert->setTimeout(90);
        $convert->mustRun();

        $pages = glob($prefix . '-*.png');
        if ($pages === false || $pages === []) {
            throw new RuntimeException('No PDF pages could be prepared for OCR.');
        }

        natsort($pages);
        $text = [];
        foreach ($pages as $page) {
            $text[] = $this->runTesseract($page);
        }

        return trim(implode("\n\n", $text));
    }

    private function runTesseract(string $path): string
    {
        $process = new Process([
            config('receipts.tesseract_binary'),
            $path,
            'stdout',
            '-l',
            config('receipts.ocr_language'),
        ]);
        $process->setTimeout(90);
        $process->mustRun();

        return trim($process->getOutput());
    }
}
