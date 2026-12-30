<?php

namespace App\Services;

use App\Models\Receipt;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class ReceiptFileStorage
{
    private const MIME_EXTENSIONS = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'application/pdf' => 'pdf',
    ];

    /**
     * @return array{receipt: Receipt, duplicate: bool}
     */
    public function store(
        User $user,
        string $sourcePath,
        string $source,
        ?string $originalFilename = null,
        ?string $reviewNote = null
    ): array {
        $size = filesize($sourcePath);
        if ($size === false || $size < 1 || $size > config('receipts.max_file_kilobytes') * 1024) {
            throw new \InvalidArgumentException('The receipt file is empty or exceeds the allowed size.');
        }

        $mimeType = (new \finfo(FILEINFO_MIME_TYPE))->file($sourcePath);
        if (!is_string($mimeType) || !isset(self::MIME_EXTENSIONS[$mimeType])) {
            throw new \InvalidArgumentException('Upload a JPEG, PNG, WebP image, or PDF receipt.');
        }

        if ($mimeType === 'application/pdf') {
            $signature = file_get_contents($sourcePath, false, null, 0, 5);
            if ($signature !== '%PDF-') {
                throw new \InvalidArgumentException('The uploaded PDF file is invalid.');
            }
        }

        $hash = hash_file('sha256', $sourcePath);
        if ($hash === false) {
            throw new RuntimeException('Unable to calculate the receipt file hash.');
        }

        $existing = Receipt::where('user_id', $user->id)
            ->where('file_sha256', $hash)
            ->first();

        if ($existing) {
            return ['receipt' => $existing, 'duplicate' => true];
        }

        $filename = $this->safeOriginalFilename($originalFilename, self::MIME_EXTENSIONS[$mimeType]);
        $path = $user->id . '/' . Str::uuid() . '.' . self::MIME_EXTENSIONS[$mimeType];
        $stream = fopen($sourcePath, 'rb');

        if ($stream === false) {
            throw new RuntimeException('Unable to read the uploaded receipt.');
        }

        try {
            $stored = Storage::disk(config('receipts.disk'))->put($path, $stream);
        } finally {
            fclose($stream);
        }

        if (!$stored) {
            throw new RuntimeException('Unable to store the receipt in private storage.');
        }

        try {
            $receipt = Receipt::create([
                'user_id' => $user->id,
                'source' => $source,
                'file_disk' => config('receipts.disk'),
                'file_path' => $path,
                'original_filename' => $filename,
                'mime_type' => $mimeType,
                'file_size' => $size,
                'file_sha256' => $hash,
                'captured_at' => now(),
                'extraction_status' => Receipt::EXTRACTION_AWAITING,
                'reconciliation_status' => Receipt::RECONCILIATION_PENDING,
                'review_note' => $reviewNote,
            ]);
        } catch (QueryException $exception) {
            $this->removeStoredFile($path);

            $existing = Receipt::where('user_id', $user->id)
                ->where('file_sha256', $hash)
                ->first();

            if ($existing) {
                return ['receipt' => $existing, 'duplicate' => true];
            }

            throw $exception;
        } catch (\Throwable $exception) {
            $this->removeStoredFile($path);
            throw $exception;
        }

        return ['receipt' => $receipt, 'duplicate' => false];
    }

    private function safeOriginalFilename(?string $filename, string $extension): string
    {
        $filename = basename(str_replace('\\', '/', (string) $filename));
        $filename = preg_replace('/[\x00-\x1F\x7F]/u', '', $filename) ?? '';
        $filename = trim($filename);

        if ($filename === '') {
            return 'receipt.' . $extension;
        }

        return mb_substr($filename, 0, 255);
    }

    private function removeStoredFile(string $path): void
    {
        $disk = Storage::disk(config('receipts.disk'));
        if ($disk->exists($path) && (!$disk->delete($path) || $disk->exists($path))) {
            throw new RuntimeException('An unreferenced private receipt file could not be removed.');
        }
    }
}
