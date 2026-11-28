<?php

/* One-time, idempotent downstream migration; never changes ITFlow's database version. */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}

chdir(dirname(__DIR__));
require_once 'config.php';
require_once 'functions/bitworks_ticket_email_exclusions.php';

try {
    if (bitworksTicketEmailExclusionsReady()) {
        echo "Bitworks automatic reply exclusion column is already installed.\n";
        exit(0);
    }
    $column = BITWORKS_TICKET_EMAIL_EXCLUSIONS_COLUMN;
    if (!mysqli_query($mysqli, "ALTER TABLE `settings` ADD COLUMN `$column` TEXT NULL")) {
        throw new RuntimeException(mysqli_error($mysqli));
    }
    echo "Installed Bitworks automatic reply exclusion column.\n";
} catch (Throwable $error) {
    fwrite(STDERR, 'Installation failed: ' . $error->getMessage() . "\n");
    exit(1);
}
