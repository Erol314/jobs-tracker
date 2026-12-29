<?php

declare(strict_types=1);

namespace App\Mail;

use App\Models\MailAccount;

/**
 * Read-only access to one kind of mailbox (Gmail, and later others such as Outlook or IMAP).
 * Connecting is provider-specific (OAuth, credentials…) and lives in the provider's own controller and settings UI;
 * everything after that (sync, Claude sorting, MCP, Replies page) only uses this interface.
 *
 * Errors: throw MailAuthFailed when only the owner can fix it (access revoked, wrong credentials): checking stops
 * until they reconnect. Throw anything else for passing errors (rate limits, server errors): that run fails and the
 * next one tries again.
 */
interface MailProvider
{
    /** The key stored in mail_accounts.provider and mail_messages.provider, e.g. "gmail". */
    public function key(): string;

    /** Shown to the owner, e.g. "Gmail". */
    public function label(): string;

    /**
     * IDs of messages matching the search, newest first, at most $max. Leave out sent mail and chats; leave out
     * promotions and social mail where the provider can tell them apart.
     *
     * @return list<string>
     */
    public function search(MailAccount $account, MailSearch $search, int $max): array;

    public function message(MailAccount $account, string $id): FoundMessage;

    /** The message as plain UTF-8 text, at most 8,000 characters, for Claude to read once. Never stored. */
    public function body(MailAccount $account, string $id): string;

    /** Give up the app's access, if the provider has a way; errors are ignored. */
    public function revoke(MailAccount $account): void;

    /** A link that opens the message in the provider's web app, or null when there is none. */
    public function webUrl(MailAccount $account, string $id): ?string;
}
