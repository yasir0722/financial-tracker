# FinTrack Receipt OCR + AI + Telegram Integration Plan

## 1. Project Context

I am extending my existing personal Financial Tracker application with a receipt capture, OCR, AI extraction, and manual approval workflow.

### Existing stack
- Laravel 10
- PHP `^8.1` in Composer; the Dockerfile currently uses PHP 8.2
- Blade views with JavaScript frontend
- MySQL 8 in Docker Compose
- Redis (service and Laravel Redis queue connection configured)
- Nginx
- Docker Compose for local development

### Existing features
- Users
- Banks and financial accounts
- Financial transactions
- Spending categories
- Analytics
- CSV imports
- Vehicle and car-maintenance expenses
- Transaction duplicate review
- Transaction locking and protected modification/deletion

### Existing relevant files
- `resources/views/transactions/index.blade.php`
- `app/Http/Controllers/TransactionController.php`
- `routes/web.php`

Inspect the repository before assuming the existence or structure of any other models, tables, services, APIs, or frontend libraries.

## 2. Objective

Build a receipt-management module inside the existing FinTrack application.

The default workflow is **capture throughout the month, then reconcile monthly against transactions already imported into FinTrack**. A receipt is evidence, not a financial transaction. The workflow must allow me to:

1. Capture receipts quickly through one private, allowlisted Telegram receipt group and the web upload interface.
2. Upload images, screenshots, and PDFs directly through FinTrack when needed.
3. Extract transaction details using OCR and AI.
4. Keep captured receipts pending without creating transactions during capture or extraction.
5. Import bank CSV files using FinTrack's existing workflow, then reconcile receipts against those existing transactions at month end.
6. Review and correct extracted information, confirm or reject suggested matches, and defer uncertain cases.
7. Optionally copy a weekly OCR review packet into Copilot chat for manual help interpreting or formatting fields; the user initiates this transfer and reviews all suggestions.
8. Explicitly approve creation of a new transaction only for a receipt that remains unmatched.
9. Preserve the original receipt as supporting evidence and avoid duplicate transactions or accidental modifications to existing records.

The existing FinTrack transaction system remains the single source of truth for financial transactions.

Do not create a separate web application unless repository inspection reveals a compelling technical reason.

## 3. Non-Negotiable Data Safety Rules

Existing financial data must be preserved, including:
- Users
- Banks and financial accounts
- Transactions and balances
- Locked transactions
- Spending categories
- Vehicle and car-maintenance records

Never:
- Reset, truncate, drop, or destructively migrate existing financial tables or data.
- Run `migrate:fresh`, `db:wipe`, or equivalent destructive commands.
- Automatically seed existing financial data or run seeders against production.
- Delete or rewrite existing financial records to accommodate receipt functionality.
- Bypass transaction-lock protection.
- Run production migrations or other production database operations without my explicit approval.

Before any production database operation or deployment, explain the proposed change, identify its impact, recommend and verify a backup, and obtain explicit approval.

Use additive migrations for new receipt functionality wherever possible. Inspect existing migration conventions before implementing them.

Do not assume SQLite test compatibility. Existing duplicate-feature tests previously failed because SQLite does not support a foreign-key drop used in a migration. Investigate the failure and use the appropriate MySQL-compatible test setup where necessary. Do not change production migrations merely to make SQLite tests pass without understanding the consequences.

Receipt capture and extraction must never create, import, update, unlock, or delete a financial transaction. Preserve the existing CSV import workflow; receipt data must not be automatically imported into the ledger during CSV import.

The current transaction controller has ownership checks on several page actions, but lock protection is not uniform across every update/delete endpoint. Some bulk, duplicate-delete, import and recategorization paths explicitly skip locked transactions; do not assume that every existing route enforces locks. Verify each integration path and keep receipt linking strictly metadata-only. Transaction routes are inside the authenticated, verified and password-change middleware group; some controller actions also check transaction ownership. Receipt ownership must be checked on every receipt endpoint, and the linked transaction must belong to that same user.

## 4. Phase 1 — Repository Inspection

Before writing code, inspect:

- `composer.json`
- `package.json`
- Existing route definitions and middleware
- Transaction models and migrations
- Bank/account models and relationships
- Category models and relationships
- Transaction creation, update, locking, and deletion logic
- Car-expense creation flow, transaction linkage, and maintenance-item CSV import
- CSV import implementation
- Existing duplicate detection
- Authentication and authorisation conventions
- File storage configuration
- Queue configuration and existing workers
- Scheduler configuration
- Docker Compose services and environment variables
- Existing tests and test database configuration

Deliver an inspection summary containing:

1. Current transaction schema and relationships.
2. The correct method for creating a transaction.
3. Which transaction operations enforce lock protection and any gaps that need to be accounted for.
4. Existing validation and authorisation patterns.
5. Available queue and storage infrastructure.
6. Recommended integration points, including whether transaction creation has reusable shared business logic (the current manual-create path is in `TransactionController::store`).
7. Potential migration, queue/scheduler and testing risks. Redis and Redis queue support are configured, but the queue default is synchronous and Compose has no worker service. The scheduler has no active task or Compose scheduler service. The local filesystem disk is private under `storage/app`, but there is no receipt-specific disk and disk writes are configured not to throw; handle failures explicitly. `phpunit.xml` uses in-memory SQLite, and the known foreign-key-drop migration is incompatible with that setup. Do not treat the existing Compose MySQL volume as a disposable test database.

Do not modify code or run database-changing commands during this initial inspection.

## 5. Phase 2 — Receipt Schema and Reconciliation Design

Before implementation, present the proposed receipt schema and reconciliation lifecycle for review. Explain ownership, indexes, idempotency, privacy and foreign-key deletion behavior, and identify any decisions that need user input. Do not begin implementation until the schema and reconciliation design are approved.

Keep receipt metadata and extraction history separate from the financial ledger. A receipt-to-transaction relationship references existing FinTrack transactions; it does not duplicate their financial fields or create a second transaction ledger.

Design an additive receipt schema that follows existing project conventions.

### A. Receipts

Store:
- Receipt ID
- Owner/user ID, using existing conventions
- Capture source: Telegram or web upload
- Private file path
- Original filename
- MIME type
- File size
- SHA-256 file hash, unique/deduplicated within the owning user’s receipts
- Telegram update/message identifiers when applicable
- Capture timestamp
- Extraction status and reconciliation status as separate concepts
- Optional defer-until timestamp or review note
- Reconciliation outcome timestamp
- User-requested deletion timestamp, if using soft deletion
- Created and updated timestamps

### B. Receipt extractions

Store each extraction attempt separately so that retries or reprocessing do not overwrite previous results.

Suggested fields:
- Receipt ID
- Merchant name
- Receipt/transaction date
- Subtotal
- Tax amount
- Discount
- Total amount
- Currency
- Payment method
- Suggested spending category
- OCR text, subject to privacy and retention requirements
- Structured extraction JSON
- Field-level confidence or uncertainty
- Extraction provider/model
- Processing error details where appropriate
- Created timestamp

Use appropriate decimal types for monetary values. Never use floating-point values for financial calculations.

### C. Status lifecycle

Keep extraction state independent from reconciliation state so a failed extraction is not confused with an unresolved financial match.

Suggested extraction states:
- `awaiting_extraction`: receipt accepted and waiting for a worker.
- `processing`: an extraction attempt is running.
- `extracted`: an extraction result is available, even if some fields need correction.
- `failed`: extraction could not complete after the configured retries; preserve the receipt and error summary so it can be retried or reviewed manually.

Suggested reconciliation states:
- `pending`: no candidate has been confirmed; the receipt remains available for reconciliation.
- `possible_match`: one or more candidate transactions have been suggested and await user action.
- `needs_review`: extracted fields or matching evidence are uncertain or incomplete; missing required date or amount must be entered by the user before transaction creation.
- `linked_existing`: the user confirmed a link to an existing transaction.
- `transaction_created`: the user explicitly approved creating a new transaction and the transaction was created and linked atomically.
- `ignored`: the user explicitly chose not to reconcile this receipt.

Define valid transitions and guards in the implementation. Capture creates an `awaiting_extraction` receipt with reconciliation `pending`; a queued job may transition extraction through `processing` to `extracted` or `failed`, without changing the ledger. A failed extraction remains available for manual field entry and retry; extraction retries do not reset reconciliation decisions. A successful extraction with missing date, amount, or an unsupported currency is routed to `needs_review`; transaction creation is blocked until required fields are supplied and the currency is handled according to the MYR-first rule below. Matching can suggest candidates and move reconciliation to `possible_match`; it never confirms a link. Rejecting a candidate records the decision; the receipt remains `possible_match` if other candidates remain, otherwise it returns to `pending` or stays `needs_review` when user input is required. The user may confirm a valid existing transaction, mark the receipt for manual review, or defer it. Rejected candidates must not be suggested again unchanged unless evidence changes or the user requests a deliberate rescan. Deferring leaves the receipt unresolved (normally `pending` or `needs_review`, with an optional defer-until date) and available across month boundaries; month end must never discard or automatically resolve it. A user-confirmed link moves it to `linked_existing`; a receipt in this state cannot link to another transaction in version 1. Explicit approval for a new transaction is allowed only after the required fields and duplicate candidates have been reviewed; successful atomic creation and linking moves it to `transaction_created`, which also permits no second linked transaction. A transaction already linked to any receipt cannot be linked or selected for creation from another receipt. Only an explicit ignore action moves it to `ignored`.

Use the configured Telegram group ID plus MTProto message ID as a unique delivery key. A repeated poll must return the already accepted receipt rather than create another one. For web uploads and distinct Telegram messages, calculate the SHA-256 hash per user. If that user already has the same file, warn and offer to open the existing receipt instead of silently creating another receipt. Extraction retries create distinct attempts for the same receipt. A repeated or concurrent transaction approval must be protected by a persisted, database-unique idempotency key scoped to the receipt/approval and a transaction boundary. Different images of one purchase have different hashes, so file deduplication cannot replace transaction-level matching.

### D. Receipt-to-transaction links (version 1: one-to-one)

Use a separate receipt-to-transaction linking table. In version 1, enforce a strict one-to-one relationship: each receipt may link to at most one transaction, and each transaction may link to at most one receipt. Add unique constraints independently on `receipt_id` and `transaction_id`, so duplicate links and both one-to-many and many-to-one relationships are rejected by the database, including concurrent requests.

This is the simplest model that makes the relationship explicit and preserves room for link metadata/history without changing the existing ledger. Multiple receipts for one transaction and one receipt split across multiple transactions are not supported in version 1; do not implement or imply either workflow. Reconsider only as a separately approved future change if a concrete use case justifies relaxing the cardinality.

Use one link type (`supporting_receipt`) in version 1. Store:
- Receipt ID
- Existing transaction identifier
- Link type
- Link timestamp

Inspect the existing transaction primary key and relationships before selecting foreign-key types or names.

When confirming a link, validate that the receipt belongs to the signed-in user, is not already linked, and remains eligible for reconciliation; validate that the transaction belongs to the same user and is not linked to any receipt. Enforce uniqueness in the database on both foreign keys as the final guard against concurrent confirmations. If either side is already linked, reject the action with a clear message and leave the receipt pending or in its current unresolved state; never silently replace a link.

Linking an existing transaction must not change its amount, dates, description, category, account, lock state, or any other financial field. Deleting a receipt at the user's explicit request removes its private file, extraction history, candidate evidence and receipt-link rows, and deletes or anonymizes identifying receipt metadata; it never deletes or changes a linked transaction. Soft-deleting a linked transaction leaves the receipt and link intact and presents the target as deleted/unavailable; do not silently relink it. Restrict hard deletion of a transaction while receipt links exist. Any future data-erasure process must be separately reviewed and preserve required link/audit history without cascading into receipts or car-maintenance records.

If needed, introduce a processing-attempt or audit table after evaluating existing audit facilities.

Suggested transaction candidates are not confirmed links. Persist candidate decisions and their matching evidence (including user rejection) separately from the confirmed link table, or define another reliable way to prevent rejected candidates from reappearing unchanged. A transaction already linked to a receipt cannot be offered as available for another receipt; show that it is already linked. Confirm this schema need during design review.

Apply these business decisions:
- Support MYR first. Preserve non-MYR receipts and flag them for manual review; never automatically convert currency. Do not create a transaction for a non-MYR receipt unless an explicitly approved FinTrack-compatible handling is defined.
- For receipt-created transactions, use one date only: `transaction_date`. Default it to the receipt date, allow the user to edit it, and require confirmation. Store `posted_date` as `NULL` for these rows; this requires an additive migration to make the column nullable, while preserving all existing values and continuing to populate it for bank CSV imports. Audit existing code for assumptions that it is always non-null. Do not treat an order date, receipt date or payment date as interchangeable without review.
- Require the user to confirm the amount, existing bank/account, transaction type and other required fields. Never guess the payment account.
- Keep original receipt files and extraction history until the user explicitly chooses to delete the receipt. Retention does not authorize automatic cleanup or deletion.
- Warn on a same-user SHA-256 match and offer to open the existing receipt; do not silently create a duplicate receipt.
- After explicit receipt deletion, allow backup copies to remain until normal backup rotation expires them; protect backups with appropriate access controls.
- After explicit receipt deletion, retain a minimal Telegram `(source_key, event_id, deleted)` replay tombstone indefinitely so a repeated message cannot recreate the receipt. Remove sender, file and content details from that tombstone.
- Use local OCR as the initial extraction path. External AI is optional and must not receive receipt content unless later explicitly configured and approved. A user may manually copy a review packet into Copilot chat; this sends the copied text to that service, so provide a clear privacy notice and allow the user to inspect/redact before copying. Do not automatically send data to chat or connect Copilot/Playwright to the production database.

Version 1 does not support split payments across multiple transaction rows or attaching multiple receipt files to one transaction. If a user uploads the same file again, warn and direct them to the existing receipt rather than creating another receipt/link.

## 6. Phase 3 — Private Receipt Capture and Extraction (No Transactions)

### Local Telegram MTProto poller

Use `TELEGRAM_API_ID` and `TELEGRAM_API_HASH` with an interactive user-account login. The account session file is sensitive and must stay in private local storage; never paste a login code, two-step password, API hash or session file into chat. The poller reads only one configured receipt group and only messages authored by the logged-in account. It accepts:
- Paper receipt photos
- E-receipt images
- PDF documents
- Online shopping screenshots
- Bank and e-wallet screenshots

Requirements:
- Restrict the poller to the configured group ID and logged-in sender ID; do not enumerate or monitor other dialogs during normal operation.
- Provide local `--identity` and `--list-groups` setup commands so numeric IDs can be found in the user's terminal without sharing them in chat.
- Provide a bounded one-time fetch option for initial verification and a long-running mode for new group messages.
- Use message IDs and group ID for idempotent ingestion. A repeated message or duplicate file must not create another receipt.
- Validate file types and file sizes.
- Never trust message filenames or MIME types alone.
- Download media to a short-lived private temp directory, then send it only to FinTrack's internal ingest endpoint over the Docker network.
- Queue local OCR after ingestion; polling and extraction must never create a transaction.
- Provide useful error messages if capture fails.

Support optional Telegram captions for context, such as `petrol`, `groceries`, or `work`. The internal ingest endpoint must require a separate shared secret and revalidate the configured group, sender, FinTrack user and file data. No public webhook or HTTPS tunnel is needed.

Do not expose API hashes, the user session, the internal ingest secret or receipt contents in source code or logs. BotFather bot tokens are not used by this MTProto user-session path.

### Web upload

Add a receipt upload interface to FinTrack using the existing Blade and JavaScript conventions.

Allow users to upload images and PDFs and confirm that the receipt is stored for later reconciliation, not recorded as a transaction.

Store receipt files outside the public web root. Serve previews only through authorised application routes.

## 7. Phase 3 (continued) — OCR and AI Extraction

Create a provider-independent extraction service so the OCR engine and any optional AI provider can be changed without rewriting the receipt module. Version 1 should use local OCR (for example, Tesseract) and manual review as the initial path; do not require a separate AI account or send receipt content to an external provider by default.

Suggested responsibilities:
- File validation and preprocessing
- OCR text extraction
- Optional AI-assisted field interpretation only after a provider is explicitly configured and receipt-data sharing is approved
- Structured output validation
- Confidence and uncertainty tracking
- Extraction history
- Retry and failure handling

Evaluate local OCR such as Tesseract first. OCR reads text but may not reliably identify the meaning of every field; keep uncertain extraction values as suggestions for user review. Any future cloud/vision provider is optional, requires separate privacy and cost approval, and must not be called with receipt data merely because a provider package is installed.

Do not assume that OCR or AI output is accurate.

Extract where available:
- Merchant
- Receipt date
- Transaction date, if different
- Invoice/order/reference number
- Subtotal
- Tax
- Discount
- Total
- Currency
- Payment method
- Line items
- Suggested spending category

Treat Malaysian date formats and MYR amounts carefully.

For bank/e-wallet screenshots, distinguish transaction evidence from merchant receipts.

For online purchases, distinguish order dates from actual payment dates.

Validate totals where possible. If subtotal, tax, discount and total do not reconcile, flag the receipt for review rather than silently correcting the amount.

Use structured JSON with strict server-side validation. Never allow model output to directly execute SQL, modify transactions, or invoke arbitrary application actions.

If an external provider is later approved, keep its API keys in environment variables and document required configuration in an example environment file without real credentials.

Extraction only creates or updates extraction-attempt data and receipt extraction status. It must not create or alter financial transactions or mark a receipt reconciled.

## 8. Phase 3 (continued) — Queue Processing

Use the existing Laravel queue infrastructure where practical.

Inspect whether Redis queues are already configured. Reuse them if appropriate; otherwise evaluate Laravel's database queue before introducing additional infrastructure.

Implement queued jobs for:
- Receipt extraction
- Retryable processing failures
- Optional duplicate-file warnings and transaction-candidate generation

Requirements:
- Idempotent processing
- Bounded retries
- Useful error logging without exposing sensitive receipt data
- Safe handling of repeated jobs
- Explicit failure states
- No transaction creation, modification, linking, or deletion during capture, extraction, or candidate generation

Do not add Docker services or external infrastructure unless required.

## 9. Phase 4 — Pending Receipt Inbox

Add a dedicated receipt inbox within FinTrack using the existing Blade and JavaScript architecture.

Do not replace or unnecessarily refactor the existing transaction duplicate-review interface.

### Pending inbox capabilities

Show:
- Receipt thumbnail or PDF preview
- Merchant
- Receipt date
- Total and currency
- Suggested category
- Capture source
- Extraction status and reconciliation status
- Extraction confidence/uncertainty
- Possible duplicate-file warning
- Capture date and, where useful, the month the receipt relates to
- A same-user duplicate-upload warning with a direct action to open the existing receipt
- Local OCR results and a user-initiated weekly review packet that can be inspected, redacted, and copied for optional manual use in Copilot chat
- For car-maintenance receipts, support the existing one-receipt-at-a-time workflow described below

Provide filters for:
- Month
- Receipts with unknown or missing receipt dates, using capture date as a separate filter
- Pending reconciliation
- Processing
- Failed extraction
- Possible transaction matches
- Needs manual review
- Linked to existing transaction
- Transaction created
- Ignored

Allow me to:
- Open the original receipt through an authorized private preview route.
- View and correct extracted fields, then retry failed extraction when appropriate.
- For a repeated same-user file hash, open the existing receipt rather than silently create a duplicate.
- Generate a weekly copyable/exportable review packet from selected receipt fields and OCR text. For car-maintenance entry, also support preparing one receipt at a time for the existing item-CSV workflow below. Do not automatically send the packet to Copilot or any other external service. Before copying, show exactly what will be included and warn that pasted content is shared with the chat service; allow sensitive OCR text to be omitted or redacted.
- Extract helpful car-maintenance suggestions where legible (such as workshop, service date, odometer, invoice number and line items) for review and manual entry. The packet and any CSV are assistance only; they must not automatically create a transaction, car-expense record, vehicle record or car-expense item.
- Explicitly delete a receipt and its private file, extraction history and links after confirmation; this must never delete or modify any linked transaction.
- Keep receipts pending across month boundaries; never discard, create a transaction, or mark one resolved automatically because a month ended.
Keep this inbox distinct from the existing transaction duplicate-review interface.

Use existing validation, authorisation and UI conventions.

Do not require a new frontend framework.

### Car-maintenance receipt workflow (one receipt at a time)

The existing car-expense form at `car-expenses/create` already accepts a maintenance-items CSV, previews its rows, and adds them to the form only after the user selects **Use these items**. Its item columns are `category`, `item_name`, `brand`, `model`, `quantity`, `unit_price`, `labour_cost`, `warranty_month`, `warranty_km`, and `remarks`. Preserve this format and preview/confirm interaction.

For each car-maintenance receipt:
1. Capture it privately and run local OCR. Keep the receipt pending; extraction must not save a car expense or create a transaction.
2. Provide an inspectable, user-initiated copy packet for that single receipt. The user may paste it into Copilot chat and ask for CSV rows matching the existing maintenance-items template. Clearly warn that manually pasted text is shared with the chat service; let the user redact it first. Do not send the receipt, OCR text, or extracted fields to Copilot automatically.
3. The user saves or pastes Copilot's CSV output into the existing form's CSV chooser, inspects the current preview, and explicitly selects **Use these items** before rows are added to the form. If future local OCR generates a draft CSV directly, keep the same preview and explicit add action.
4. The user reviews/corrects item rows and enters the other maintenance fields (vehicle, service date, odometer, workshop, invoice and notes). A valid existing or explicitly approved transaction must be selected first; the existing workflow requires the maintenance grand total to match that transaction amount.
5. The user explicitly saves the car-maintenance record through the existing form.

This is a user-assisted path to reduce typing, not automatic record creation. Do not auto-submit the form, bypass transaction ownership or total validation, or change existing car-expense and transaction records. Non-maintenance receipts continue through the general monthly reconciliation workflow.

## 10. Phase 5 — Monthly Reconciliation Against Existing Transactions

Reconciliation happens after the user imports the month's bank CSV through FinTrack's existing CSV import functionality. Do not replace, alter, or disrupt that workflow, and do not automatically import receipt-derived entries during CSV import. Reconciliation compares pending receipts with transactions already in FinTrack.

Provide a monthly reconciliation inbox/workflow that can:
- Filter receipts by month, status, merchant and amount where practical, while keeping older unresolved receipts available.
- Show extracted details alongside candidate transactions.
- Suggest matches using amount, receipt/payment/transaction dates, merchant versus transaction description, bank/account where available, reference numbers, payment method and other useful evidence.
- Treat missing receipt dates or amounts as uncertainty: route the receipt to manual review, never fabricate values, and require user-entered required fields before creating a transaction.
- Explain which evidence contributed to each suggestion and identify missing or conflicting evidence.
- Show possible candidates for manual review; amount-only similarity is never sufficient to auto-link.
- Let the user confirm a candidate, reject an individual candidate, defer a receipt, or mark it for manual review.
- Show the final outcome and linked transaction for each reconciled receipt.

Matching is a suggestion, not proof of payment. Never automatically confirm or link a match, including apparently high-confidence or exact-amount matches. Record rejected candidates and do not present them again unchanged unless evidence changes or the user requests a deliberate rescan. A receipt that has no suitable candidate remains available and pending across month boundaries.

Different images of the same purchase will not share a file hash; they must still be compared with existing transactions using transaction-level evidence and confirmed by the user.

## 11. Phase 6 — Explicit User-Confirmed Matching and Transaction Creation

This is the most important financial integration phase. Linking a receipt to an existing transaction is the normal successful reconciliation outcome when a match is confirmed. Creating a transaction is a separate, explicit exception for an unmatched receipt.

Inspect and reuse the existing transaction creation business logic. Do not create a parallel expense-creation implementation that bypasses existing validation or side effects.

### Confirming an existing transaction

- Require an explicit user action to confirm the selected candidate.
- Verify the signed-in user owns the receipt and is authorized to link the selected transaction.
- Preserve all financial fields and the lock state; linking evidence changes only receipt/link metadata.
- A locked transaction may be linked only if the user is authorized, and must never be unlocked, modified or deleted by this workflow.

### Creating a new transaction from an unmatched receipt

- Require explicit approval separate from capture, extraction, candidate generation and match confirmation.
- Default the proposed transaction date to the receipt date, allow the user to edit it, and require confirmation. If the receipt date is missing or uncertain, require the user to enter a date rather than invent one.
- Require the user to confirm the amount, appropriate existing bank/account, transaction type (debit/credit as supported by FinTrack), valid existing spending category, and all other required ledger fields.
- Do not silently assume every receipt is an expense, paid from a particular account, or denominated in MYR. Handle refunds, reversals, transfers and account movements according to existing FinTrack capabilities.
- Support MYR first. Preserve non-MYR receipts and flag them for manual review; never automatically convert them. Do not create a non-MYR transaction unless an explicitly approved FinTrack-compatible handling is defined.
- Check for similar existing transactions using dates, amounts, merchant/description and references. Show candidates and require the user to resolve or explicitly proceed despite warnings.
- Use a database-backed idempotency key and transaction boundary to prevent duplicate creation on retries, repeated clicks, or concurrent approvals. Enforce the one-to-one constraints on both sides in the database, and reject approval if the receipt or selected transaction is already linked.
- Atomically create the transaction through existing FinTrack business rules and link the receipt. If either operation fails, roll back the other and leave a recoverable receipt state.

Support these distinct outcomes:
1. Link the receipt to an existing transaction after user confirmation, without changing financial data.
2. Create and link a new transaction only after explicit user approval and required-field confirmation.
3. Keep the receipt pending/deferred or mark it ignored through an explicit user action.

Transaction outcomes:
1. Link the receipt to one existing transaction after user confirmation, without changing its financial data.
2. Create and link one new transaction only after explicit user approval.
3. Keep the receipt pending/deferred or mark it ignored through an explicit user action.

Never automatically unlock, modify, or delete a locked transaction.

Do not assume all bank screenshots are expenses. Transfers, refunds, reversals and account movements may need special treatment based on existing FinTrack capabilities.

## 12. Phase 7 — Idempotency, Authorization, Lock Safety and Testing

Add tests covering:

### Capture and lifecycle
- Valid image upload
- Valid PDF upload
- Invalid file rejection
- Unauthorised Telegram user rejection
- Invalid internal poller-ingest secret rejection
- Repeated MTProto message delivery creates no duplicate receipt
- Poller ignores messages outside the configured group and media not authored by the logged-in account
- User-session login and session-file permissions are handled locally and the session is never logged or exported
- Same-user duplicate file hashes warn and link the user to the existing receipt; other users' identical files remain separate
- Deleting a receipt removes its private evidence and links but preserves every linked transaction and car-maintenance record
- Soft-deleting a linked transaction preserves the receipt and shows a deleted/unavailable link target; hard delete is restricted while links exist
- Extraction retries retain attempt history without creating transactions
- Pending and deferred receipts persist across month boundaries

### Extraction
- Correct field mapping
- Invalid or missing totals
- Missing date and amount handling
- MYR extraction, non-MYR manual-review routing and no automatic conversion
- Date and currency handling
- Reconciliation failures
- Failed provider requests
- Safe retries

### Reconciliation and duplicate handling
- Candidate ranking considers more than amount and communicates its evidence
- Exact amount alone never automatically links a receipt
- Candidate confirmation links the selected existing transaction only
- Candidate rejection and deferral preserve the receipt for future review
- Same merchant/date/amount with different images is treated as a candidate, not proof
- Bank/e-wallet evidence is not automatically equated with a merchant receipt
- Duplicate receipt/transaction links are rejected
- One receipt cannot link to multiple transactions, and one transaction cannot link to multiple receipts
- Concurrent confirmation/approval cannot bypass either one-to-one uniqueness constraint
- A transaction already linked to another receipt is shown as unavailable, not offered as a confirmable candidate
- CSV import remains unchanged and does not create receipt-derived transactions

### Transaction integration
- Capture and extraction never create transactions
- Explicit approval required
- User-confirmed transaction creation and receipt linking are atomic
- Approval retries and concurrent approvals do not create duplicate transactions
- Linking an existing transaction does not alter any financial field or lock state
- Locked transaction protection
- A user cannot preview a receipt or link a transaction owned by another user
- Rollback on failure
- Preservation of existing transaction records
- Ownership checks for upload, preview, extraction retry, reconciliation and links

### Regression
- Existing transaction CRUD
- Duplicate-review search and lock-status filters
- Keep/delete controls
- CSV imports
- Existing car-maintenance item CSV template, preview, explicit **Use these items** action, and save validation remain compatible
- Categories and bank/account relationships
- Vehicle and car-maintenance features
- Analytics and existing balances

Use a separate, verified disposable MySQL-compatible test database and verify its connection/database identity before any destructive test setup. Do not point test resets at the persistent default Docker Compose MySQL volume. Investigate the known SQLite foreign-key migration failure instead of masking it. Never run destructive test setup against production or any database containing real financial data.

## 13. Phase 8 — Optional Reconciliation Reminders

Consider an optional configurable weekly reminder or monthly reconciliation reminder through Laravel Scheduler. Reminders should summarize only non-sensitive counts or indicate that review is available, and include a link to the authenticated receipt inbox. Do not include receipt images, merchant names, amounts, account details, or other sensitive receipt/financial information in Telegram messages. The weekly workflow may offer a user-initiated copy/export of the OCR review packet for manual Copilot chat prompting, subject to the privacy notice and redaction controls above; no automatic chat integration is required.

Make the schedule configurable. Document any required scheduler or worker configuration in deployment instructions. Reminders must not mark receipts reconciled, discard them, or trigger transaction creation.

## 14. Phase 9 — Deployment and Operations

Document:
- New environment variables
- Telegram API ID/hash setup, local interactive sign-in, session-file protection, group/account ID discovery, poller one-time fetch and continuous monitor commands
- Internal poller-ingest secret and Compose network setup
- Authorized Telegram sender configuration
- Queue worker configuration
- Scheduler configuration
- Private storage permissions
- Backup and restore procedures
- AI provider configuration
- Local OCR installation and configuration
- Manual weekly OCR review packet, privacy notice and redaction behavior
- Rate limits and cost controls
- Failed-job handling
- Log retention and sensitive-data handling
- Extraction and reconciliation retry procedures
- Monthly CSV-import and receipt-reconciliation operating workflow
- Explicit currency, account-selection and date-handling behavior

Do not deploy automatically or run production migrations without explicit approval.

## 15. Recommended Implementation Order

Implement incrementally:

1. Repository inspection and integration report.
2. Review and approve the additive receipt schema, lifecycle, reconciliation design and unresolved business decisions before implementation.
3. Implement private web and Telegram receipt capture, idempotent delivery handling, extraction and queue jobs; do not create transactions.
4. Implement the pending receipt inbox, private preview, extraction status, correction and retry handling, plus the user-initiated weekly packet and one-at-a-time car-maintenance CSV assistance without replacing the existing CSV preview/confirm flow.
5. Implement monthly reconciliation against existing FinTrack transactions after the existing CSV import workflow; show explainable candidates and support confirmation, rejection and deferral.
6. Implement explicit user-confirmed one-to-one existing-transaction links and separately approved creation for unmatched receipts, using existing transaction business rules and database-enforced uniqueness on both relationship columns.
7. Verify idempotency, authorization, lock safety and regression coverage using an isolated, verified disposable MySQL-compatible test database.
8. Add optional weekly or monthly reminders without sensitive receipt data.
9. Document Telegram, local OCR and any separately approved AI providers, queue workers, scheduler, private storage, backup rotation, retries, costs, failures, weekly Copilot-assisted manual review and monthly operating procedures.

After each phase:
- Summarise changed files.
- Explain important implementation decisions.
- Run relevant non-destructive tests.
- Report failures honestly.
- Wait for approval before production operations.

Do not treat this plan as approval to implement phases beyond the one explicitly approved by the user. Schema design must be reviewed before implementation; production operations always require separate explicit approval.

## 16. Definition of Done

The feature is complete when:
- I can send a receipt to Telegram or upload it through FinTrack.
- The original document is retained securely.
- OCR/AI extracts useful transaction details.
- Local OCR can prepare a review packet that I may manually inspect, redact and paste into Copilot chat; nothing is sent automatically.
- Car-maintenance receipts can be processed one at a time: OCR text can be manually pasted into Copilot to prepare CSV matching the current maintenance-items template; the existing CSV preview and **Use these items** confirmation populate form rows, and the user reviews and explicitly saves. No record is created during capture/OCR or Copilot prompting.
- Uncertain values are flagged for correction.
- Capture and extraction leave receipts pending and never create ledger transactions.
- I can review pending and unresolved receipts across month boundaries.
- Original files and extraction history remain until I explicitly delete the receipt.
- After importing bank CSVs through the existing FinTrack workflow, I can reconcile receipts against existing transactions.
- Suggested matches explain their evidence and always require user confirmation.
- Each receipt and each transaction can participate in at most one receipt link in version 1.
- Re-uploading the same file for the same user warns and opens the retained existing receipt instead of creating another receipt.
- I can explicitly approve creation for an unmatched receipt, or defer/ignore it.
- Receipt links and any approved transaction creation use existing FinTrack logic.
- Duplicate creation is prevented.
- Locked transactions remain protected.
- Existing financial records and vehicle expenses remain intact.
- Existing functionality passes regression tests.
- Setup, backup and deployment procedures are documented.

## Instructions to GitHub Copilot

Start with Phase 1 only unless the user explicitly approves a later phase.

Inspect the existing repository and produce a concise architecture/integration report. Do not implement the feature yet. Do not run database-changing commands, destructive operations, automatic seeding, or production operations.

After I review the report, present the schema and reconciliation design for approval before implementation. Implement only one explicitly approved phase at a time. Receipt capture and extraction must never create transactions; reconciliation suggestions are not confirmations; existing transactions may be linked only after user confirmation; new transactions require separate explicit approval. Use local OCR/manual review initially. Never send receipt contents to Copilot or another external provider automatically; any user-initiated copy action must show its contents and privacy warning first.
