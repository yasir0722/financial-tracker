<?php

return [
    'disk' => 'receipt_private',
    'max_file_kilobytes' => (int) env('RECEIPT_MAX_FILE_KILOBYTES', 20480),
    'max_pdf_pages' => (int) env('RECEIPT_MAX_PDF_PAGES', 20),
    'queue_connection' => env('RECEIPT_QUEUE_CONNECTION', 'redis'),
    'tesseract_binary' => env('RECEIPT_TESSERACT_BINARY', 'tesseract'),
    'ocr_language' => env('RECEIPT_OCR_LANGUAGE', 'eng'),
    'pdfinfo_binary' => env('RECEIPT_PDFINFO_BINARY', 'pdfinfo'),
    'pdftoppm_binary' => env('RECEIPT_PDFTOPPM_BINARY', 'pdftoppm'),
    'telegram' => [
        'api_id' => env('TELEGRAM_API_ID'),
        'api_hash' => env('TELEGRAM_API_HASH'),
        'group_id' => env('TELEGRAM_RECEIPT_GROUP_ID'),
        'sender_id' => env('TELEGRAM_RECEIPT_SENDER_ID'),
        'fintrack_user_id' => env('TELEGRAM_FINTRACK_USER_ID'),
        'ingest_secret' => env('TELEGRAM_RECEIPT_INGEST_SECRET'),
        'ingest_url' => env('TELEGRAM_RECEIPT_INGEST_URL', 'http://webserver/api/telegram/receipts/ingest'),
    ],
];
