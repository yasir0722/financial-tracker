<p align="center"><a href="https://laravel.com" target="_blank"><img src="https://raw.githubusercontent.com/laravel/art/master/logo-lockup/5%20SVG/2%20CMYK/1%20Full%20Color/laravel-logolockup-cmyk-red.svg" width="400" alt="Laravel Logo"></a></p>

<p align="center">
<a href="https://github.com/laravel/framework/actions"><img src="https://github.com/laravel/framework/workflows/tests/badge.svg" alt="Build Status"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/dt/laravel/framework" alt="Total Downloads"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/v/laravel/framework" alt="Latest Stable Version"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/l/laravel/framework" alt="License"></a>
</p>

## Receipt capture and local OCR

The receipt inbox stores supported receipt images and PDFs on a private disk, then queues local OCR. Capture and OCR do not create or modify transactions. OCR output is a draft for manual review; no receipt data is sent to an AI provider automatically.

Merchant, date, total and currency are suggested from the OCR text using local rules. Dates are read day first. Check and correct them on the receipt page; corrected values are kept if OCR runs again.

The Docker image installs Tesseract and Poppler utilities for local OCR. Rebuild the app image after changing the Dockerfile. Receipt extraction jobs use Redis and the `receipt-worker` Compose service; the worker must be running for queued OCR to complete.

The Telegram intake uses a local MTProto user-session poller, not a Bot API bot token or a public webhook. Configure these values in the private `.env` file:

- `TELEGRAM_API_ID` and `TELEGRAM_API_HASH` from your Telegram application settings. Keep the API hash private.
- `TELEGRAM_RECEIPT_GROUP_ID` — the single group the poller may read.
- `TELEGRAM_RECEIPT_SENDER_ID` — the Telegram account ID allowed to submit its own group messages.
- `TELEGRAM_FINTRACK_USER_ID` — the existing FinTrack user that owns captured receipts.
- `TELEGRAM_RECEIPT_INGEST_SECRET` — a random secret shared only between the local poller and FinTrack's internal ingest route.
- `TELEGRAM_RECEIPT_SESSION_PATH` — private session-file location; never commit or share the session file.
- `RECEIPT_MAX_FILE_KILOBYTES`, `RECEIPT_MAX_PDF_PAGES`, and `RECEIPT_OCR_LANGUAGE` — upload/OCR limits.

Build the poller image with `docker compose build telegram-poller`. Authenticate in an interactive terminal with:

```sh
docker compose --profile telegram-poller run --no-deps --rm -it telegram-poller --login
```

At the `Telegram phone number:` prompt, enter your number in international format and press Enter. Then enter the Telegram code at the code prompt and, if requested, your two-step verification password. Do not paste a shell command at a login prompt. Never send login codes/passwords or the session file to chat.

After login, run `docker compose --profile telegram-poller run --no-deps --rm telegram-poller --identity` and `docker compose --profile telegram-poller run --no-deps --rm telegram-poller --list-groups` to display the account and group IDs locally. Configure `TELEGRAM_RECEIPT_SENDER_ID`, `TELEGRAM_RECEIPT_GROUP_ID`, and `TELEGRAM_FINTRACK_USER_ID` in `.env`. With FinTrack's app/webserver and receipt worker already running against the intended database, use `docker compose --profile telegram-poller run --no-deps --rm telegram-poller --once --max-files 1` to fetch one recent matching receipt for a test. It scans recent history but only accepts media authored by the logged-in account; the normal poller watches only new messages from that account in the configured group. The Laravel ingest endpoint is internal to the Compose network and protected by the shared ingest secret; no public webhook tunnel is needed.

The MTProto session can access the logged-in Telegram account. Keep it private and use it only on a trusted machine. The poller filters to the configured group and the logged-in account's own messages; it does not scan other dialogs.

The BotFather bot token is not used by this MTProto mode. Local OCR remains on the FinTrack worker; no receipt is sent to an AI provider automatically.

The receipt detail page provides OCR text for review and manual copying. If you paste it into Copilot chat, that text is shared with the chat service. Inspect and redact it first. Copilot is not connected to the application or its database. Car-maintenance item CSVs continue to use the existing preview and explicit **Use these items** action.

## About Laravel

Laravel is a web application framework with expressive, elegant syntax. We believe development must be an enjoyable and creative experience to be truly fulfilling. Laravel takes the pain out of development by easing common tasks used in many web projects, such as:

- [Simple, fast routing engine](https://laravel.com/docs/routing).
- [Powerful dependency injection container](https://laravel.com/docs/container).
- Multiple back-ends for [session](https://laravel.com/docs/session) and [cache](https://laravel.com/docs/cache) storage.
- Expressive, intuitive [database ORM](https://laravel.com/docs/eloquent).
- Database agnostic [schema migrations](https://laravel.com/docs/migrations).
- [Robust background job processing](https://laravel.com/docs/queues).
- [Real-time event broadcasting](https://laravel.com/docs/broadcasting).

Laravel is accessible, powerful, and provides tools required for large, robust applications.

## Learning Laravel

Laravel has the most extensive and thorough [documentation](https://laravel.com/docs) and video tutorial library of all modern web application frameworks, making it a breeze to get started with the framework.

You may also try the [Laravel Bootcamp](https://bootcamp.laravel.com), where you will be guided through building a modern Laravel application from scratch.

If you don't feel like reading, [Laracasts](https://laracasts.com) can help. Laracasts contains thousands of video tutorials on a range of topics including Laravel, modern PHP, unit testing, and JavaScript. Boost your skills by digging into our comprehensive video library.

## Laravel Sponsors

We would like to extend our thanks to the following sponsors for funding Laravel development. If you are interested in becoming a sponsor, please visit the [Laravel Partners program](https://partners.laravel.com).

### Premium Partners

- **[Vehikl](https://vehikl.com/)**
- **[Tighten Co.](https://tighten.co)**
- **[WebReinvent](https://webreinvent.com/)**
- **[Kirschbaum Development Group](https://kirschbaumdevelopment.com)**
- **[64 Robots](https://64robots.com)**
- **[Curotec](https://www.curotec.com/services/technologies/laravel/)**
- **[Cyber-Duck](https://cyber-duck.co.uk)**
- **[DevSquad](https://devsquad.com/hire-laravel-developers)**
- **[Jump24](https://jump24.co.uk)**
- **[Redberry](https://redberry.international/laravel/)**
- **[Active Logic](https://activelogic.com)**
- **[byte5](https://byte5.de)**
- **[OP.GG](https://op.gg)**

## Contributing

Thank you for considering contributing to the Laravel framework! The contribution guide can be found in the [Laravel documentation](https://laravel.com/docs/contributions).

## Code of Conduct

In order to ensure that the Laravel community is welcoming to all, please review and abide by the [Code of Conduct](https://laravel.com/docs/contributions#code-of-conduct).

## Security Vulnerabilities

If you discover a security vulnerability within Laravel, please send an e-mail to Taylor Otwell via [taylor@laravel.com](mailto:taylor@laravel.com). All security vulnerabilities will be promptly addressed.

## License

The Laravel framework is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).
