<?php

require_once __DIR__ . '/redirecionamentos_painel_regras.php';

/**
 * The panel's list of each mailbox's webmail redirects (mARTdesign)
 *
 * The mail admin panel (PostfixAdmin fork) shows, in its e-mail list, the redirects and forwards of
 * each mailbox, the panel's own and the webmail's, each with its origin (decision of Ary, 22/12/2026).
 * The webmail's ones live in the mailbox's Sieve script, on the mail server; the panel reads only its
 * database. So this plugin writes them there, in the table mailbox_redirect (PostfixAdmin migration
 * 1857): after every write of the mailbox's filters that worked (save, copy, activation, deactivation,
 * removal of a set), the managesieve plugin of this fork calls sieve_writer(), and the rows of the
 * mailbox are replaced by the ones of its active script (redirecionamentos_painel_regras), in one
 * transaction. The command line bin/carga_inicial.php fills the table for every mailbox, at the start
 * and whenever the filters change outside the webmail (a restore, a migration).
 *
 * It only writes down what was saved: it never refuses or changes a filter (that is the plugin
 * politicas_webmail, which also owns the access to the panel's database). When the table cannot be
 * written, the filter stays saved and the error goes to the log; the next write or a new load fixes it.
 *
 * @license GNU GPLv3+
 */
class redirecionamentos_painel extends rcube_plugin
{
    public $task = 'mail|settings';

    #[\Override]
    public function init()
    {
        $this->load_config();
    }

    /**
     * The callback the managesieve plugin of this fork runs after every write that worked:
     * function (string $active, string $text): void (rcube_sieve::$after_write).
     */
    public function sieve_writer(): callable
    {
        return function ($active, $text) {
            $username = strtolower((string) rcmail::get_instance()->get_user_name());
            if ($username === '') {
                return;
            }
            $rows = ((string) $active === '') ? [] : redirecionamentos_painel_regras::rows((string) $text);
            self::store(self::panel_db(), self::table(), $username, $rows);
        };
    }

    /**
     * The panel's database: the access of the plugin politicas_webmail (the password plugin's, by the
     * decision of 22/12/2026: no MySQL account only for this).
     */
    public static function panel_db(): rcube_db
    {
        if (!class_exists('politicas_webmail') || !method_exists('politicas_webmail', 'panel_db')) {
            throw new Exception('the plugin politicas_webmail (access to the panel database) is not loaded');
        }

        return politicas_webmail::panel_db();
    }

    public static function table(): string
    {
        return (string) rcube::get_instance()->config->get('redirecionamentos_painel_table', 'mailbox_redirect');
    }

    /**
     * Replaces the rows of a mailbox by these, in one transaction.
     *
     * @param list<array{origem: string, filtro: string, destino: string, modo: string, ligado: bool}> $rows
     */
    public static function store(rcube_db $db, string $table, string $username, array $rows): void
    {
        $username = strtolower($username);
        $at = strrpos($username, '@');
        $domain = ($at === false) ? '' : substr($username, $at + 1);
        $now = date('Y-m-d H:i:s');
        $t = $db->quote_identifier($table);

        $db->startTransaction();
        try {
            $result = $db->query("DELETE FROM {$t} WHERE username = ?", $username);
            if ($error = $db->is_error($result)) {
                throw new Exception((string) $error);
            }
            foreach (array_values($rows) as $position => $row) {
                $result = $db->query(
                    "INSERT INTO {$t} (username, domain, origem, filtro, destino, modo, ligado, posicao, atualizado)"
                    . ' VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
                    $username,
                    $domain,
                    $row['origem'],
                    mb_substr($row['filtro'], 0, 255),
                    mb_substr($row['destino'], 0, 255),
                    $row['modo'],
                    $row['ligado'] ? 1 : 0,
                    $position,
                    $now
                );
                if ($error = $db->is_error($result)) {
                    throw new Exception((string) $error);
                }
            }
            $db->endTransaction();
        } catch (\Throwable $e) {
            $db->rollbackTransaction();
            throw $e;
        }
    }
}
