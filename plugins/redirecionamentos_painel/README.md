# redirecionamentos_painel (mARTdesign)

Keeps, in the mail admin panel's database (PostfixAdmin fork, table `mailbox_redirect`, migration 1857),
the list of each mailbox's webmail redirects and forwards, so that the panel's e-mail list can show them
next to its own (column "Redirecionamentos") and lock the two against each other.

- **When it writes:** after every write of the mailbox's Sieve scripts that worked (save, copy, activation,
  deactivation, removal of a set). The managesieve plugin of this fork calls `sieve_writer()` through
  `rcube_sieve::$after_write`, with the active script; the rows of the mailbox are replaced in one
  transaction.
- **What it writes:** one row per destination of each rule with a `redirect` in the active script
  (`redirecionamentos_painel_regras`):
  - `origem`: `resposta` (Out of Office), `encaminhar` (Forward screen) or `filtro`;
  - the rule name and the destination;
  - `modo`: `copia` when the message also stays in the mailbox (`:copy`, `keep` or `fileinto`), `redireciona` otherwise;
  - `ligado`: whether the rule is enabled.
- **Database access:** the plugin `politicas_webmail`'s, which is the password plugin's `password_db_dsn`.
  No MySQL account only for this.
- **Errors:** a failed write of the list never fails the filter write. It is logged ("the redirect list was
  not updated"), and the next write or a new load fixes the row.
- **Initial load and reload:** `bin/carga_inicial.php`, run as root.
  - It reads `/var/vmail/<maildir>/.dovecot.sieve` of every mailbox and replaces the rows.
  - With `--previa` it only shows what would change; with `--conta=a@b.c` it reads one mailbox.
  - It lists the mailboxes where the panel redirects without a copy and the webmail also redirects.
  - Run it again after a restore or a migration (`doveadm sync`): those change the filters outside the webmail.

Configuration (optional, `config.inc.php.dist`): the table name, and, for the command line, the mailbox
table, the mail folder and the active script link name.

The lock itself (a panel redirect without a copy never lives with a webmail redirect or forward) is not
here: the webmail side is in `politicas_webmail`, the panel side in the PostfixAdmin fork
(`model/MailboxRedirect.php`).
