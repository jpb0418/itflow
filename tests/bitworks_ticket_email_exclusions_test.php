<?php

// Standalone regression tests. No database, dependencies, or mailbox needed.
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}
require_once __DIR__ . '/../functions/bitworks_ticket_email_exclusions.php';

$checks = 0;
function checkSame($expected, $actual, string $description): void {
    global $checks;
    $checks++;
    if ($expected !== $actual) {
        fwrite(STDERR, "FAIL: $description\nExpected: " . var_export($expected, true) . "\nActual: " . var_export($actual, true) . "\n");
        exit(1);
    }
}

[$rules, $error] = bitworksTicketEmailExclusionsParse("  SUPPORT@Vendor.example \r\n\r\n*@Alerts.example\rnotifications@*\n*@*.monitor.example\nalerts@*.systems.example\n support@vendor.example\n");
checkSame('', $error, 'valid list');
checkSame(['support@vendor.example', '*@alerts.example', 'notifications@*', '*@*.monitor.example', 'alerts@*.systems.example'], $rules, 'trim, lowercase, normalize line ends and remove duplicates');

foreach ([
    'support@vendor.example' => 'configured',
    'SUPPORT@VENDOR.EXAMPLE' => 'configured',
    ' support@vendor.example ' => 'configured',
    'support@other.example' => null,
    'support+tag@vendor.example' => null,
    'someone@vendor.example' => null,
    'someone@alerts.example' => 'configured',
    'someone@sub.alerts.example' => null,
    'someone@notalerts.example' => null,
    'someone@alerts.example.evil.test' => null,
    'notifications@any.example' => 'configured',
    'notifications@other.example' => 'configured',
    'notifications-extra@other.example' => null,
    'notifications' => null,
    'someone@sub.monitor.example' => 'configured',
    'someone@a.b.monitor.example' => 'configured',
    'someone@monitor.example' => null,
    'someone@evilmonitor.example' => null,
    'someone@sub.monitor.example.evil.test' => null,
    'alerts@sub.systems.example' => 'configured',
    'other@sub.systems.example' => null,
    'alerts@systems.example' => null,
    'no-reply@vendor.example' => 'no-reply',
    'NoReply@vendor.example' => 'no-reply',
    'DO_NOT_REPLY@vendor.example' => 'no-reply',
    'do.not.reply@vendor.example' => 'no-reply',
    'human@example.com' => null,
    'someone@@alerts.example' => null,
    '' => null,
] as $email => $expected) {
    checkSame($expected, bitworksTicketEmailExclusionReason($email, $rules), "matching: $email");
}

foreach (['noreply@example.com', 'no_reply@example.com', 'do-not-reply@example.com', 'user@no-reply.example.com'] as $email) {
    checkSame('no-reply', bitworksTicketEmailExclusionReason($email, []), "legacy exclusion with empty list: $email");
}
checkSame(null, bitworksTicketEmailExclusionReason('support@vendor.example', []), 'empty list leaves ordinary senders unchanged');
checkSame([[], ''], bitworksTicketEmailExclusionsParse("\r\n \t\n"), 'clear the list');
checkSame([['support@*'], ''], bitworksTicketEmailExclusionsParse('support@*'), 'explicit all-support-mailboxes rule');
checkSame('configured', bitworksTicketEmailExclusionReason('support@another.example', ['support@*']), 'all-support-mailboxes matching');
checkSame([['alerts+tag@example.com', 'o\'brien@example.com', 'a.b@example.com'], ''], bitworksTicketEmailExclusionsParse("alerts+tag@example.com\no'brien@example.com\na.b@example.com"), 'literal email punctuation');
checkSame(null, bitworksTicketEmailExclusionReason('axb@example.com', ['a.b@example.com']), 'dot is not a regex wildcard');
checkSame('configured', bitworksTicketEmailExclusionReason('o\'brien@example.com', ["o'brien@example.com"]), 'literal apostrophe');

foreach ([
    '*', '*@*', '@example.com', 'foo@', 'example.com', 'foo@invalid', 'foo@-bad.example', 'foo@*.example',
    'foo*@example.com', 'foo@exam*ple.com', '*@*.*.example.com', 'foo@@example.com', 'foo bar@example.com',
    'Name <foo@example.com>', 'a<b>@example.com', 'a\\b@example.com', 'a"b@example.com', 'foo@example.com,bar@example.com',
    'a..b@example.com', 'a' . chr(0) . '@example.com', str_repeat('x', 255) . '@example.com', ['foo@example.com'],
] as $invalid) {
    [$parsed, $problem] = bitworksTicketEmailExclusionsParse($invalid);
    checkSame([], $parsed, 'reject invalid rule: ' . var_export($invalid, true));
    checkSame(true, $problem !== '', 'error for invalid rule');
}
[$parsed, $problem] = bitworksTicketEmailExclusionsParse("valid@example.com\n\nnot-a-rule");
checkSame([], $parsed, 'invalid list is rejected as a whole');
checkSame(true, str_starts_with($problem, 'Line 3 '), 'invalid rule line number');
$limit = implode("\n", array_map(static fn($i) => "user$i@example.com", range(1, 200)));
checkSame(200, count(bitworksTicketEmailExclusionsParse($limit)[0]), '200 distinct rules accepted');
checkSame(true, bitworksTicketEmailExclusionsParse($limit . "\nuser201@example.com")[1] !== '', '201 distinct rules rejected');
checkSame(true, bitworksTicketEmailExclusionsParse(str_repeat(' ', 32001))[1] !== '', 'oversized input rejected');

printf("PASS: %d assertions\n", $checks);
