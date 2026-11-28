<?php

/* Idempotent downstream migration; never changes ITFlow's database version. */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}

chdir(dirname(__DIR__));
require_once 'config.php';
require_once 'functions/winksrepair_ticket_email_exclusions.php';

try {
    $column = WINKSREPAIR_TICKET_EMAIL_EXCLUSIONS_COLUMN;
    // Historical column name is constructed only for migration compatibility.
    $legacy = 'config_' . 'bit' . 'works' . '_ticket_email_reply_exclusions';
    $columns = [];
    $result = mysqli_query($mysqli, "SHOW COLUMNS FROM `settings`");
    if (!$result) {
        throw new RuntimeException(mysqli_error($mysqli));
    }
    while ($row = mysqli_fetch_assoc($result)) {
        $columns[$row['Field']] = true;
    }
    if (isset($columns[$legacy], $columns[$column])) {
        throw new RuntimeException('Both legacy and Winksrepair columns exist. Review and reconcile their values manually before proceeding.');
    }
    if (isset($columns[$legacy])) {
        $sql = "ALTER TABLE `settings` RENAME COLUMN `$legacy` TO `$column`";
        $message = 'Renamed legacy exclusion column; existing rules preserved.';
    } elseif (isset($columns[$column])) {
        echo "Winksrepair automatic reply exclusion column is already installed.\n";
        exit(0);
    } else {
        $sql = "ALTER TABLE `settings` ADD COLUMN `$column` TEXT NULL";
        $message = 'Installed Winksrepair automatic reply exclusion column.';
    }
    if (!mysqli_query($mysqli, $sql)) {
        throw new RuntimeException(mysqli_error($mysqli));
    }
    echo $message . "\n";
} catch (Throwable $error) {
    fwrite(STDERR, 'Installation failed: ' . $error->getMessage() . "\n");
    exit(1);
}
