import argparse
import asyncio
import getpass
import logging
import os
import re
import stat
import tempfile
from pathlib import Path

import httpx
from telethon import TelegramClient, events
from telethon.errors import SessionPasswordNeededError


logging.basicConfig(level=logging.INFO, format="%(asctime)s %(levelname)s %(message)s")
logger = logging.getLogger("fintrack.telegram-poller")

ALLOWED_MIME_TYPES = {
    "image/jpeg",
    "image/png",
    "image/webp",
    "application/pdf",
}


def required_env(name: str) -> str:
    value = os.environ.get(name, "").strip()
    if not value:
        raise RuntimeError(f"Required setting {name} is missing from the local environment.")
    return value


def get_client() -> TelegramClient:
    api_id_text = required_env("TELEGRAM_API_ID")
    if not api_id_text.isdigit():
        raise RuntimeError("TELEGRAM_API_ID must be numeric.")

    api_hash = required_env("TELEGRAM_API_HASH")
    session_path = Path(required_env("TELEGRAM_RECEIPT_SESSION_PATH"))
    session_path.parent.mkdir(mode=0o700, parents=True, exist_ok=True)
    os.chmod(session_path.parent, stat.S_IRWXU)

    return TelegramClient(str(session_path), int(api_id_text), api_hash)


async def finish_login(client: TelegramClient) -> None:
    await client.connect()
    if not await client.is_user_authorized():
        if not os.isatty(0):
            raise RuntimeError("Run the poller login command from an interactive terminal.")

        phone = input("Telegram phone number: ").strip()
        if not re.fullmatch(r"\+?[0-9]{6,15}", phone):
            raise RuntimeError("Enter your phone number in international format, for example +60123456789.")

        sent_code = await client.send_code_request(phone)
        code = input("Telegram login code: ").strip()
        if not code:
            raise RuntimeError("The Telegram login code cannot be empty.")
        try:
            await client.sign_in(phone=phone, code=code, phone_code_hash=sent_code.phone_code_hash)
        except SessionPasswordNeededError:
            password = getpass.getpass("Telegram two-step verification password: ")
            await client.sign_in(password=password)

    me = await client.get_me()
    session_file = Path(client.session.filename)
    if session_file.exists():
        os.chmod(session_file, stat.S_IRUSR | stat.S_IWUSR)
    logger.info("Telegram session is authorized for account id %s.", me.id)


async def account_id(client: TelegramClient) -> int:
    await client.connect()
    if not await client.is_user_authorized():
        raise RuntimeError("No authorized Telegram session. Run the poller with --login in a terminal first.")

    me = await client.get_me()
    return me.id


async def assert_authorized_account(client: TelegramClient) -> int:
    sender_id = await account_id(client)
    expected_sender_id = required_env("TELEGRAM_RECEIPT_SENDER_ID")
    if not expected_sender_id.isdigit() or int(expected_sender_id) != sender_id:
        raise RuntimeError("The saved Telegram session does not match TELEGRAM_RECEIPT_SENDER_ID.")

    return sender_id


async def list_groups(client: TelegramClient) -> None:
    await account_id(client)
    async for dialog in client.iter_dialogs():
        if dialog.is_group or dialog.is_channel:
            participants = getattr(dialog.entity, "participants_count", None)
            is_forum = bool(getattr(dialog.entity, "forum", False))
            print(f"{dialog.id}\t{dialog.name}\t{participants if participants is not None else '?'}\tforum={int(is_forum)}")


async def identity(client: TelegramClient) -> None:
    sender_id = await account_id(client)
    print(f"Telegram account id: {sender_id}")


def supported_media(message) -> tuple[bool, str, str]:
    if message.photo:
        return True, f"telegram-photo-{message.id}.jpg", "image/jpeg"

    document = message.document
    if document is None:
        return False, "", ""

    mime_type = document.mime_type or ""
    if mime_type not in ALLOWED_MIME_TYPES:
        return False, "", ""

    filename = message.file.name if message.file and message.file.name else f"telegram-document-{message.id}"
    filename = Path(filename).name
    filename = re.sub(r"[\x00-\x1f\x7f]", "", filename)[:255] or f"telegram-document-{message.id}"
    return True, filename, mime_type


async def forward_receipt(client: TelegramClient, message, sender_id: int) -> bool:
    supported, filename, mime_type = supported_media(message)
    if not supported or message.sender_id != sender_id:
        return False

    secret = required_env("TELEGRAM_RECEIPT_INGEST_SECRET")
    ingest_url = required_env("TELEGRAM_RECEIPT_INGEST_URL")
    group_id = required_env("TELEGRAM_RECEIPT_GROUP_ID")

    with tempfile.TemporaryDirectory(prefix="fintrack-mtproto-") as directory:
        os.chmod(directory, stat.S_IRWXU)
        path = await client.download_media(message, file=str(Path(directory) / filename))
        if not path or not Path(path).is_file():
            raise RuntimeError("Telegram media could not be downloaded.")

        with open(path, "rb") as receipt_file, httpx.Client(timeout=90) as http:
            response = http.post(
                ingest_url,
                headers={"X-Receipt-Ingest-Secret": secret},
                data={
                    "group_id": group_id,
                    "message_id": str(message.id),
                    "sender_id": str(sender_id),
                    "caption": (message.message or "")[:2000],
                    "original_filename": filename,
                },
                files={"receipt_file": (filename, receipt_file, mime_type)},
            )

        if response.status_code not in (200, 202):
            raise RuntimeError(f"FinTrack receipt ingestion returned HTTP {response.status_code}.")

        result = response.json()
        logger.info(
            "Processed Telegram group message %s (duplicate=%s).",
            message.id,
            bool(result.get("duplicate")),
        )
        return True


async def fetch_latest(client: TelegramClient, sender_id: int, maximum: int, scan_limit: int) -> None:
    group_id = required_env("TELEGRAM_RECEIPT_GROUP_ID")
    if not re.fullmatch(r"-?\d+", group_id):
        raise RuntimeError("TELEGRAM_RECEIPT_GROUP_ID must be a numeric group id.")

    group = await client.get_entity(int(group_id))
    processed = 0
    async for message in client.iter_messages(group, limit=scan_limit):
        if message.sender_id != sender_id or not supported_media(message)[0]:
            continue
        if await forward_receipt(client, message, sender_id):
            processed += 1
            if processed >= maximum:
                break

    logger.info("One-time fetch complete; receipts processed: %s.", processed)


async def monitor(client: TelegramClient, sender_id: int) -> None:
    group_id = required_env("TELEGRAM_RECEIPT_GROUP_ID")
    if not re.fullmatch(r"-?\d+", group_id):
        raise RuntimeError("TELEGRAM_RECEIPT_GROUP_ID must be a numeric group id.")

    group = await client.get_entity(int(group_id))

    @client.on(events.NewMessage(chats=group))
    async def on_new_message(event):
        if event.message.sender_id != sender_id or not supported_media(event.message)[0]:
            return
        try:
            await forward_receipt(client, event.message, sender_id)
        except Exception as error:
            logger.error(
                "Telegram message %s could not be ingested (%s).",
                event.message.id,
                type(error).__name__,
            )

    logger.info("Monitoring the configured Telegram group for this account's receipt media.")
    await client.run_until_disconnected()


async def main() -> None:
    parser = argparse.ArgumentParser(description="Local MTProto receipt poller for one Telegram group.")
    parser.add_argument("--login", action="store_true", help="Sign in interactively and save a private session.")
    parser.add_argument("--identity", action="store_true", help="Print the authorized account's numeric id.")
    parser.add_argument("--list-groups", action="store_true", help="List group ids and names in the local terminal.")
    parser.add_argument("--once", action="store_true", help="Fetch recent media once, then exit.")
    parser.add_argument("--max-files", type=int, default=1, help="Maximum receipt files to ingest in one-time mode.")
    parser.add_argument("--scan-limit", type=int, default=100, help="Maximum recent group messages to inspect.")
    args = parser.parse_args()

    client = get_client()
    try:
        if args.login:
            await finish_login(client)
            return

        if args.identity:
            print(f"Telegram account id: {await account_id(client)}")
        elif args.list_groups:
            await list_groups(client)
        else:
            sender_id = await assert_authorized_account(client)
            if not args.once:
                await monitor(client, sender_id)
                return

            if args.max_files < 1 or args.scan_limit < 1:
                raise RuntimeError("--max-files and --scan-limit must be positive.")
            await fetch_latest(client, sender_id, args.max_files, args.scan_limit)
    finally:
        await client.disconnect()


if __name__ == "__main__":
    asyncio.run(main())
