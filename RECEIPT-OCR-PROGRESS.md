# Receipt OCR Progress

**Status: PAUSED** (31 December 2026)

- Full plan: [RECEIPT-OCR-IMPLEMENTATION-PLAN.md](RECEIPT-OCR-IMPLEMENTATION-PLAN.md)
- All receipt work is on the `receipt-ocr` branch, not merged into `main`.
- The server is on `8795868` and has none of it.

Legend: ✅ done · 🟡 partly done · ⏳ pending

## Resume here

1. ⏳ Upload 3 to 5 real receipt photos and note any wrong merchant, date, total or currency.
2. ⏳ Fix the misreads in `app/Services/ReceiptFieldParser.php` and add each case to `tests/Unit/ReceiptFieldParserTest.php`.
3. ⏳ Fix the page issues listed below.
4. ⏳ Start monthly matching.

## Overview

| Part | Status | Notes |
|---|---|---|
| Database tables and models | ✅ | Two new migrations, not run on the server |
| Web upload and private storage | ✅ | JPEG, PNG, WebP and PDF, up to 20 MB; the same file opens the existing receipt |
| Local OCR, queue and retry | 🟡 | Image OCR works; PDFs and retry not tried in the running app |
| Reading merchant, date, total, currency | 🟡 | Works on made-up samples; real photos not tested |
| Correcting details | ✅ | Corrections are kept if OCR runs again |
| Telegram capture | 🟡 | Built and configured; live message not tested |
| Receipt inbox | 🟡 | List, preview, copy text, delete and status filter work |
| Monthly matching | ⏳ | Tables and models only |
| Confirm a match or create a transaction | ⏳ | Not started |
| Reminders (optional) | ⏳ | Not started |
| Deployment | ⏳ | README notes only |

## Pending

### OCR and reading fields
- ⏳ Test real phone photos, faded receipts, e-wallet screenshots and PDFs.
- ⏳ Try a failed OCR and its retry in the running app.
- ⏳ Decide how to handle iPhone HEIC photos, which are not accepted now.
- ⏳ Read the other planned fields: subtotal, tax, discount, reference, payment method, line items and suggested category.
- ⏳ Fill in receipts scanned before field reading was added. They stay blank unless typed in by hand.

### Receipt pages
- ⏳ Page does not refresh when OCR finishes.
- ⏳ Success message appears twice.
- ⏳ Privacy hint under the copy button is too dark to read.
- ⏳ Times are 8 hours behind Malaysia, because the app uses UTC.

### Inbox
- ⏳ Filters for month, missing date, processing and failed extraction.
- ⏳ Weekly review packet.
- ⏳ Car-maintenance packet, one receipt at a time.
- ⏳ Ignore and defer actions.

### Matching and transactions
- ⏳ Suggest matching bank transactions, with reasons.
- ⏳ Confirm, reject or defer a match. Never link automatically.
- ⏳ Create a transaction from an unmatched receipt, only after explicit approval.

### Telegram
- ⏳ Send one real receipt through the poller and check it reaches the inbox.

### Before deployment
- ⏳ Review the `receipt-ocr` branch and merge it into `main`.
- ⏳ Back up the server database. One migration changes the existing `transactions` table.
- ⏳ Provide Tesseract, Poppler, Redis, a running receipt worker and the new `.env` values.
- ⏳ Run the two new migrations.

## Tests

Last full run, on a throwaway MySQL database: **45 passed, 7 failed**. All receipt tests passed. The same 7 fail on commit `8795868`, without the receipt work:

- ⏳ Four auth pages fail because the frontend assets were not built in the test copy.
- ⏳ `CarMaintenanceTest`: attaching a car expense.
- ⏳ `ProfileTest`: deleting an account.
- ⏳ `ExampleTest`: homepage redirects instead of returning 200.

⏳ The default SQLite test setup is broken by the older migration `2026_04_30_084154_remove_user_id_from_banks_table.php`. Use a separate MySQL test database for now, never the real one.

## Running it locally again

The OCR trial ran in a temporary copy with a throwaway database. It has been stopped and its data removed. The real local database was not used.

- Port 3306 was in use by the `kelas-ngaji-app` MySQL container, so this project's own database cannot start until that is stopped or the port is changed.
- Read [DATABASE_SAFETY.md](DATABASE_SAFETY.md) and back up before running the new migrations on the real local database.
- The `receipt-worker` service must be running for OCR to finish. Restart it after code changes.
