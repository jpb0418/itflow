# Winksrepair: Automatic Reply Exclusion List

Downstream feature for ITFlow. Based on the supplied `itflow-master.zip`, whose archive comment identifies upstream commit `2e436503ec09a271bdc300aa8d0c9b43639142ad` and whose `includes/app_version.php` declares **26.12.2**. It is not a patch against the older 26.11.2 release.

## Deployment

1. Apply the supplied patch to the matching source revision in your Git fork, review, test and commit it to the branch your instance tracks. Do not edit only the production files: ITFlow's updater hard-resets tracked files to its configured remote branch.
2. Back up the database and application, then deploy the tested branch to a staging instance. If upgrading from an older release, finish the ordinary ITFlow application and database updates first.
3. In the deployed application directory, as the application's normal service/file owner, run:

   ```sh
   php scripts/winksrepair_install_ticket_email_exclusions.php
   ```

   For existing installations, run this installer immediately after deploying the renamed code, with Apache and cron paused. It renames the legacy column in place, preserving saved rules. If both column names exist, it stops without modifying either. Rollback to the old code requires reversing the column rename or restoring the database backup. This one-time migration uses the existing database connection in `config.php`. It needs permission to `ALTER TABLE settings`. It is safe to rerun sequentially; if the column already exists, it exits without changing anything. Fresh installations using the fork's `db.sql` already have the column. Until the column exists, the custom field is disabled and the original no-reply rules continue to work.
4. Go to **Admin > Settings > Tickets > Email to ticket**. Enter the desired rules in **Automatic Reply Exclusion List**, save and use **Try an Email** to verify the saved settings. Make sure email-to-ticket parsing and unknown senders are enabled if testing an unknown sender.
5. Test against a real mailbox in a non-production instance: check that a matching unknown sender creates a ticket without an acknowledgement or watcher, and an unmatched unknown sender creates a ticket with the normal acknowledgement and watcher. Verify actual mail queue entries, CC handling, and subsequent intentional replies before production rollout.

## Rules

One pattern per line; whitespace at the ends, capitalization, duplicates and blank lines are normalized. An empty list preserves stock behavior. Limits: 200 distinct rules, 32,000 bytes and 254 bytes per pattern. Invalid rules are rejected with a line number; the settings page saves nothing when validation fails.

| Pattern | Matches |
| --- | --- |
| `support@vendor.example` | That exact email address |
| `*@vendor.example` | All addresses at the exact domain, not its subdomains |
| `support@*` | That exact mailbox at any valid email domain |
| `*@*.vendor.example` | Any mailbox at a subdomain of vendor.example, not the base domain |
| `alerts@*.vendor.example` | The alerts mailbox at subdomains only |

No arbitrary regular expressions or partial wildcards are accepted, and `*@*` is rejected. ITFlow's existing no-reply/donotreply matching remains enabled regardless of the list. Nothing is excluded by default beyond that original behavior.

Use exact vendor addresses where possible; `support@*` also suppresses acknowledgements for legitimate support contacts using that mailbox name.

## Scope and behavior

- Matching does **not** alter the inbound ticket creation, sender/client lookup, bounce handling, or duplicate/reply processing rules.
- Matching senders do not receive the new-ticket acknowledgement. Matching unknown senders and matching CC addresses are not automatically added as ticket watchers. Nonmatching addresses keep their existing behavior.
- Existing watchers are not removed. Known contacts remain the ticket contact and can still receive other notifications. Internal/new-ticket-address and colleague notifications, manual replies, explicit recipients, and existing-ticket closed-reply messages are not changed by this feature. It is not a global outbound email blocklist.
- An excluded unknown sender is no longer automatically recognized as a watcher on later replies: the upstream stranger-handling rules may treat replies as internal notes without reopening the ticket and omit their attachments. Add a watcher manually if that vendor needs ongoing correspondence.
- The saved setting lives in `settings.config_winksrepair_ticket_email_reply_exclusions`, a nullable `TEXT` column for the normal company row. It is included in normal database backups. A pre-feature backup may lack the column; rerun the installer after restoring one.
- The custom installer intentionally does not change `CURRENT_DATABASE_VERSION` or add a numbered migration; upstream releases retain their database migration sequence. A future upstream migration that rebuilds `settings` should be reviewed for preservation of this column. The parser reads the list once per run. Invalid out-of-band database edits log an error and leave only the built-in exclusion active; use the settings UI to validate changes.

## Testing and ongoing maintenance

Run from the repository root:

```sh
php tests/winksrepair_ticket_email_exclusions_test.php
```

The standalone suite tests matching, normalization, limits, invalid input, exact domain boundaries and legacy no-reply rules without a database or mailbox. Review conflicts in the parser, settings page/handler, function loader, preview and `db.sql` when merging upstream. The feature was tested with PHP 8.4 for syntax and rule logic; live MariaDB migration, browser, IMAP and SMTP behavior must be verified in staging.
