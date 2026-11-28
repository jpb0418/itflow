<?php

/*
 * Bitworks downstream extension: automatic replies to new emailed tickets.
 * Kept outside ITFlow's numbered database migrations. The custom column is
 * installed by scripts/bitworks_install_ticket_email_exclusions.php (or db.sql
 * on a new install). Until then, the upstream no-reply behavior is unchanged.
 */

const BITWORKS_TICKET_EMAIL_EXCLUSIONS_COLUMN = 'config_bitworks_ticket_email_reply_exclusions';
const BITWORKS_TICKET_EMAIL_EXCLUSIONS_MAX_BYTES = 32000;
const BITWORKS_TICKET_EMAIL_EXCLUSIONS_MAX_RULES = 200;

/** Exact column lookup, independently of ITFlow's database version. */
function bitworksTicketEmailExclusionsReady(): bool {
    global $mysqli;
    static $ready = null;
    if ($ready === null) {
        $column = BITWORKS_TICKET_EMAIL_EXCLUSIONS_COLUMN;
        $result = mysqli_query($mysqli, "SHOW COLUMNS FROM `settings` WHERE `Field` = '$column'");
        $ready = $result && mysqli_num_rows($result) > 0;
    }
    return $ready;
}

/** Saved list, read once per request/cron run. */
function bitworksTicketEmailExclusionsText(): string {
    global $mysqli;
    static $text = null;
    if ($text === null) {
        $text = '';
        if (bitworksTicketEmailExclusionsReady()) {
            $column = BITWORKS_TICKET_EMAIL_EXCLUSIONS_COLUMN;
            $row = mysqli_fetch_assoc(mysqli_query($mysqli, "SELECT `$column` FROM `settings` WHERE company_id = 1"));
            $text = (string) ($row[$column] ?? '');
        }
    }
    return $text;
}

/**
 * Supported syntax: mailbox@domain, *@domain, mailbox@*, and
 * mailbox@*.domain (including *@*.domain). A subdomain rule does not match
 * the base domain. Wildcards are literal syntax, never user-supplied regex.
 */
function bitworksTicketEmailExclusionPatternValid(string $pattern): bool {
    if (strlen($pattern) > 254 || substr_count($pattern, '@') !== 1 || preg_match('/[\x00-\x20\x7f<>"\\\\]/', $pattern)) {
        return false;
    }
    [$mailbox, $domain] = explode('@', $pattern, 2);
    if ($mailbox === '' || $domain === '' || ($mailbox === '*' && $domain === '*')) {
        return false;
    }
    if ($mailbox !== '*' && str_contains($mailbox, '*')) {
        return false;
    }
    $test_mailbox = $mailbox === '*' ? 'mailbox' : $mailbox;
    $test_domain = $domain === '*' ? 'example.com' : (str_starts_with($domain, '*.') ? substr($domain, 2) : $domain);
    if (str_contains($test_domain, '*')) {
        return false;
    }
    return filter_var("$test_mailbox@$test_domain", FILTER_VALIDATE_EMAIL) !== false;
}

/** Returns [valid, unique, normalized rules; first validation error or '']. */
function bitworksTicketEmailExclusionsParse($text): array {
    if (!is_string($text) || strlen($text) > BITWORKS_TICKET_EMAIL_EXCLUSIONS_MAX_BYTES) {
        return [[], 'Enter a text list of no more than 32,000 bytes of email exclusion rules.'];
    }
    $rules = [];
    foreach (preg_split('/\r\n|\r|\n/', $text) as $index => $line) {
        $pattern = strtolower(trim($line, " \t"));
        if ($pattern === '') {
            continue;
        }
        if (!bitworksTicketEmailExclusionPatternValid($pattern)) {
            return [[], 'Line ' . ($index + 1) . ' is invalid. Use mailbox@domain, *@domain, mailbox@* or mailbox@*.domain. *@* is not allowed.'];
        }
        $rules[$pattern] = true;
        if (count($rules) > BITWORKS_TICKET_EMAIL_EXCLUSIONS_MAX_RULES) {
            return [[], 'Enter no more than 200 unique exclusion rules.'];
        }
    }
    return [array_keys($rules), ''];
}

/** Cached normalized rules. An absent custom column is equivalent to an empty list. */
function bitworksTicketEmailExclusionRules(): array {
    static $rules = null;
    if ($rules === null) {
        [$rules, $error] = bitworksTicketEmailExclusionsParse(bitworksTicketEmailExclusionsText());
        if ($error !== '') {
            // The UI rejects invalid lists; this can only occur after an out-of-band edit.
            logApp('Ticket', 'error', 'Bitworks automatic reply exclusion list is invalid: ' . $error);
        }
    }
    return $rules;
}

/** Why an address is excluded, or null. Preserve ITFlow's existing no-reply regex. */
function bitworksTicketEmailExclusionReason(string $email, array $rules): ?string {
    $email = strtolower(trim($email));
    if (preg_match('/do[\W_]*not[\W_]*reply|no[\W_]*reply/i', $email)) {
        return 'no-reply';
    }
    if (!$rules || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
        return null;
    }
    $at = strrpos($email, '@');
    $mailbox = substr($email, 0, $at);
    $domain = substr($email, $at + 1);
    foreach ($rules as $rule) {
        [$rule_mailbox, $rule_domain] = explode('@', $rule, 2);
        if ($rule_mailbox !== '*' && $rule_mailbox !== $mailbox) {
            continue;
        }
        if ($rule_domain === '*' || $rule_domain === $domain
            || (str_starts_with($rule_domain, '*.') && str_ends_with($domain, substr($rule_domain, 1)))) {
            return 'configured';
        }
    }
    return null;
}
