<?php

require_once __DIR__ . '/politicas_webmail_sieve.php';

/**
 * Webmail permissions configured in the mail admin panel (mARTdesign)
 *
 * The PostfixAdmin fork stores, per mailbox, which webmail resources the user may use (table
 * webmail_policy; the keys are documented in DOCUMENTS/WEBMAIL_POLICY.md of that fork). This
 * plugin reads them for the logged-in user, once per request, and enforces them.
 *
 * Today one resource, forward.external (with forward.allowed_domains). With "block", the
 * mailbox cannot send whole messages automatically outside its own domain and the allowed
 * domains:
 *  - Sieve "redirect", with or without :copy (and "report"): the managesieve plugin of this fork
 *    calls sieve_checker() on every save and activation (forms, Forward section, raw editor,
 *    import, copy), and the redirect forms only offer the allowed domains (managesieve_domains).
 *    A rule already saved goes on while it stays unchanged (see check_sieve());
 *  - the Bcc and the Reply-To of the identities (identity_create, identity_update);
 *  - at sending time (message_before_send): "Resend" (bounce, every recipient), the Bcc that
 *    comes from the identity and the Reply-To family (Reply-To, Mail-Reply-To, Mail-Followup-To).
 * Normal sending (compose, reply and forward with typed To, Cc and Bcc) is not affected.
 *
 * The lock between the panel and the webmail (approved by Ary on 22/12/2026): when the panel
 * redirects the mailbox without keeping a copy (alias.goto without the mailbox itself), the
 * messages never reach the mailbox, so no Sieve rule of it runs. Then no new redirect or forward
 * can be saved or activated here (a rule already saved stays, as above), and the Filters, Forward
 * and Out of Office forms say why (template_object hooks). The other side of the lock is in the
 * PostfixAdmin fork (model/MailboxRedirect.php).
 *
 * When the permissions cannot be read (database down, wrong grant, plugin not configured), the
 * safe values apply: forwarding outside the own domain is blocked, and so is any new forward (the
 * panel lock cannot be checked). A failure never opens a door an admin closed.
 *
 * @license GNU GPLv3+
 */
class politicas_webmail extends rcube_plugin
{
    public $task = 'mail|settings';

    /** Defaults (no row in the table): today's behaviour. Same as WebmailPolicy::CATALOG. */
    private const DEFAULTS = ['forward.external' => 'allow', 'forward.allowed_domains' => ''];

    /** Safe values, used when the table cannot be read. Same as WebmailPolicy::CATALOG. */
    private const SAFE = ['forward.external' => 'block', 'forward.allowed_domains' => ''];

    /** @var array|null the logged-in user's permissions, read once per request */
    private $policy;

    /** @var bool whether the Sieve refusal message was already shown in this request */
    private $sieve_message_shown = false;

    #[\Override]
    public function init()
    {
        $this->load_config();
        $this->add_texts('localization/');
        $this->add_hook('config_get', [$this, 'config_get']);
        $this->add_hook('identity_create', [$this, 'identity_save']);
        $this->add_hook('identity_update', [$this, 'identity_save']);
        $this->add_hook('message_before_send', [$this, 'message_before_send']);
        // the lock between the panel and the webmail: the forms that create Sieve rules say it
        foreach (['filterform', 'forwardform', 'vacationform'] as $object) {
            $this->add_hook("template_object_{$object}", [$this, 'panel_notice']);
        }
    }

    /**
     * The logged-in user's permissions: ['block' => bool, 'domains' => accepted domains (the
     * own domain first, then the allowed ones; lower case, ASCII), 'read_ok' => bool,
     * 'panel_redirect' => the destinations of the panel's redirect without a copy (empty when
     * the panel does not redirect this mailbox that way), 'lock' => bool (no new Sieve redirect or
     * forward: the panel redirects without a copy, or that could not be read)].
     */
    public function policy(): array
    {
        if ($this->policy !== null) {
            return $this->policy;
        }

        $rcmail = rcmail::get_instance();
        $user = strtolower((string) $rcmail->get_user_name());
        $at = strrpos($user, '@');
        $own = ($at === false) ? '' : substr($user, $at + 1);

        if ($user === '' || empty($_SESSION['user_id'])) {
            // not logged in: nothing to enforce (and nothing to read yet)
            return ['block' => false, 'domains' => [], 'read_ok' => true, 'panel_redirect' => [], 'lock' => false];
        }

        $values = self::DEFAULTS;
        $read_ok = true;
        $panel_redirect = [];

        try {
            $db = self::panel_db();
            $table = (string) $rcmail->config->get('politicas_webmail_table', 'webmail_policy');
            $result = $db->query(
                'SELECT name, value FROM ' . $db->quote_identifier($table)
                . " WHERE scope = 'mailbox' AND target = ?", // the panel stores target in lower case
                $user
            );
            if ($error = $db->is_error($result)) {
                throw new Exception((string) $error);
            }
            while ($row = $db->fetch_assoc($result)) {
                if (array_key_exists($row['name'], $values)) {
                    $values[$row['name']] = (string) $row['value'];
                }
            }

            // the mailbox's own alias in the panel: Postfix applies it on arrival (only when active)
            $alias_table = (string) $rcmail->config->get('politicas_webmail_alias_table', 'alias');
            $result = $db->query(
                'SELECT goto, active FROM ' . $db->quote_identifier($alias_table) . ' WHERE address = ?',
                $user
            );
            if ($error = $db->is_error($result)) {
                throw new Exception((string) $error);
            }
            $alias = $db->fetch_assoc($result);
            if ($alias && in_array(strtolower((string) $alias['active']), ['1', 't', 'true'], true)) {
                $panel_redirect = politicas_webmail_sieve::panel_redirect($user, (string) $alias['goto']);
            }
        } catch (\Throwable $e) {
            rcube::raise_error([
                'code' => 500,
                'message' => 'politicas_webmail: cannot read the webmail permissions, the safe values apply: ' . $e->getMessage(),
            ], true, false);
            $values = self::SAFE;
            $read_ok = false;
            $panel_redirect = [];
        }

        $block = ($values['forward.external'] !== 'allow');
        $domains = ($own === '') ? [] : [$own];
        if ($block) {
            foreach (preg_split('/[\r\n,]+/', $values['forward.allowed_domains']) ?: [] as $d) {
                $d = strtolower(trim($d));
                if ($d !== '' && !in_array($d, $domains, true)) {
                    $domains[] = $d;
                }
            }
        }

        return $this->policy = [
            'block' => $block,
            'domains' => $domains,
            'read_ok' => $read_ok,
            'panel_redirect' => $panel_redirect,
            'lock' => $panel_redirect !== [] || !$read_ok,
        ];
    }

    /**
     * A connection to the PostfixAdmin database (also used by the plugin redirecionamentos_painel and
     * its command line load). Throws when there is no access. Each call opens its own: policy() calls
     * it once per request, the redirect list once per write.
     */
    public static function panel_db(): rcube_db
    {
        $rcube = rcube::get_instance();
        $dsn = self::db_dsn($rcube);
        if ($dsn === '') {
            throw new Exception('no access to the PostfixAdmin database (politicas_webmail_db_dsn, or the password plugin\'s password_db_dsn)');
        }

        // rcube_db::factory() ends the request (instead of throwing) on an unknown driver:
        // check it here, so that a typing error falls back to the safe values
        $driver = strtolower((string) strstr($dsn, ':', true)); // the same rule as rcube_db::factory()
        $driver = ['sqlite2' => 'sqlite', 'mysqli' => 'mysql'][$driver] ?? $driver;
        if ($driver === '' || !preg_match('/^[a-z0-9_]+$/', $driver) || !class_exists('rcube_db_' . $driver)) {
            throw new Exception("the database access has an unknown driver: {$driver}");
        }

        $db = rcube_db::factory($dsn, '', false);
        $db->set_debug((bool) $rcube->config->get('sql_debug'));

        return $db;
    }

    /**
     * The access to the PostfixAdmin database: politicas_webmail_db_dsn when set; otherwise the one
     * the password plugin already uses to write passwords (password_db_dsn; decision of 22/12/2026:
     * no MySQL account only for this). That is in the configuration only when the password plugin ran
     * its init(), which it does not in AJAX and framed requests ($noajax, $noframe), where most of the
     * checks of this plugin happen: so its configuration file is the usual source, read here in a
     * scope of its own (nothing of it goes into the global configuration), from the plugin folder or,
     * as the password plugin's load_config() also accepts, from config/password.inc.php. Variables in
     * the host (%h...) are replaced as the password plugin does.
     */
    private static function db_dsn($rcmail): string
    {
        $dsn = (string) $rcmail->config->get('politicas_webmail_db_dsn');
        if ($dsn === '') {
            $dsn = (string) $rcmail->config->get('password_db_dsn');
        }
        if ($dsn === '') {
            $file = (string) $rcmail->config->get('politicas_webmail_password_config', __DIR__ . '/../password/config.inc.php');
            $dsn = self::dsn_from_file($file);
        }
        if ($dsn === '' && !$rcmail->config->get('politicas_webmail_password_config')) {
            foreach ($rcmail->config->resolve_paths('password.inc.php') as $file) {
                $dsn = self::dsn_from_file($file);
                if ($dsn !== '') {
                    break;
                }
            }
        }

        if (strpos($dsn, '%') !== false) {
            $parsed = rcube_db::parse_dsn($dsn);
            $host = rcube_utils::parse_host($parsed['hostspec']);
            if ($host != $parsed['hostspec']) {
                $dsn = str_replace('@' . $parsed['hostspec'], '@' . $host, $dsn);
            }
        }

        return $dsn;
    }

    /**
     * password_db_dsn from the password plugin's configuration file, or '' (no file, no value).
     */
    private static function dsn_from_file(string $file): string
    {
        if ($file === '' || !is_readable($file)) {
            return '';
        }
        $config = [];
        // like rcube_config::load_from_file(): anything the file prints (a blank line after the closing
        // PHP tag, a BOM) is dropped, or it would break the AJAX answers and the headers
        ob_start();
        try {
            include $file;
        } finally {
            ob_end_clean();
        }

        return (string) ($config['password_db_dsn'] ?? '');
    }

    /**
     * Whether an address may receive automatic copies from this mailbox.
     */
    public function address_allowed($address): bool
    {
        $policy = $this->policy();
        if (!$policy['block']) {
            return true;
        }
        return politicas_webmail_sieve::address_allowed((string) $address, $policy['domains']);
    }

    /**
     * config_get hook: the redirect forms of managesieve only offer the accepted domains.
     */
    public function config_get($args)
    {
        if ($args['name'] === 'managesieve_domains' && !empty($_SESSION['user_id'])) {
            $policy = $this->policy();
            if ($policy['block']) {
                $args['result'] = $policy['domains'];
            }
        }

        return $args;
    }

    /**
     * identity_create / identity_update hooks: no Bcc or Reply-To outside the accepted domains.
     */
    public function identity_save($args)
    {
        if (!$this->policy()['block']) {
            return $args;
        }

        foreach (['bcc', 'reply-to'] as $field) {
            foreach ($this->addresses($args['record'][$field] ?? '') as $address) {
                if (!$this->address_allowed($address)) {
                    $args['abort'] = true;
                    $args['result'] = false;
                    $args['message'] = 'politicas_webmail.' . $this->label('identidade_bloqueada');

                    return $args;
                }
            }
        }

        return $args;
    }

    /**
     * message_before_send hook (every message the webmail sends passes here).
     */
    public function message_before_send($args)
    {
        if (!$this->policy()['block']) {
            return $args;
        }

        $rcmail = rcmail::get_instance();
        $headers = (isset($args['message']) && is_object($args['message']) && method_exists($args['message'], 'headers'))
            ? (array) $args['message']->headers() : [];

        // "Resend" (bounce): the message goes out whole, with its original headers, to every
        // recipient: To ("mailto") and the Cc and Bcc of the resend form (rcube::deliver_message()
        // adds them after this hook)
        if ((isset($args['message']) && $args['message'] instanceof rcmail_resend_mail) || $rcmail->action === 'bounce') {
            $recipients = array_merge((array) $args['mailto'], [$headers['To'] ?? '', $headers['Cc'] ?? '', $headers['Bcc'] ?? '']);
            foreach ($recipients as $list) {
                foreach ($this->addresses($list) as $address) {
                    if (!$this->address_allowed($address)) {
                        return $this->refuse_sending($args, 'reenvio_bloqueado');
                    }
                }
            }
        }

        // replies sent elsewhere
        foreach (['Reply-To', 'Mail-Reply-To', 'Mail-Followup-To'] as $name) {
            foreach ($this->addresses($headers[$name] ?? '') as $address) {
                if (!$this->address_allowed($address)) {
                    return $this->refuse_sending($args, 'responder_para_bloqueado');
                }
            }
        }

        // the Bcc that comes from the identity (a Bcc typed by hand is normal sending)
        $identity_id = rcube_utils::get_input_string('_from', rcube_utils::INPUT_POST);
        if ($identity_id !== '' && ctype_digit($identity_id) && !empty($headers['Bcc'])) {
            $identity = $rcmail->user->get_identity((int) $identity_id);
            if (!empty($identity['bcc'])) {
                $sent = array_map('strtolower', $this->addresses($headers['Bcc']));
                foreach ($this->addresses($identity['bcc']) as $address) {
                    if (!$this->address_allowed($address) && in_array(strtolower($address), $sent, true)) {
                        return $this->refuse_sending($args, 'cco_identidade_bloqueada');
                    }
                }
            }
        }

        return $args;
    }

    /**
     * The check the managesieve plugin of this fork runs on every save and activation, or null
     * when this mailbox is not blocked (nothing to check, nothing to read):
     * function (string $script, callable $loader, ?string $name): ?string, where $loader($name)
     * returns the text of a script of the user (for "include" and for the saved version), or
     * false/null, and $name is the script being saved (null on activation). Returns null when
     * the script may be saved or activated, or the refused target.
     */
    public function sieve_checker(): ?callable
    {
        $policy = $this->policy();
        if (!$policy['block'] && !$policy['lock']) {
            return null;
        }

        return function ($script, $loader, $name = null) {
            return $this->check_sieve((string) $script, $loader, 0, is_string($name) && $name !== '' ? $name : null);
        };
    }

    /**
     * A redirect outside the accepted domains is refused, unless (when $name is given) the whole
     * top-level statement that holds it was already in the saved version of the same script,
     * unchanged: what is already saved goes on (the plan of 22/12/2026), and the mailbox can still
     * rename, disable or delete that rule and change the other ones, but cannot create, widen or
     * re-enable one. Activation ($name null) accepts no redirect outside.
     * With the panel lock ('lock'), the same holds for every redirect, wherever it goes.
     *
     * @param callable|null $loader
     */
    public function check_sieve(string $script, $loader, int $depth, ?string $name = null): ?string
    {
        $policy = $this->policy();
        if (!$policy['block'] && !$policy['lock']) {
            return null;
        }

        $scan = politicas_webmail_sieve::scan($script);
        if ($scan['unparsable']) {
            return $this->sieve_refused('(script)', 'filtro_ilegivel');
        }

        $saved = null;
        foreach ($scan['redirects'] as $k => $target) {
            if (!$policy['lock'] && $this->address_allowed($target)) {
                continue;
            }
            // a target built at run time ("${...}") is never taken as already saved: a change elsewhere
            // in the script (a "set", a "require") could point it somewhere else
            if ($name !== null && $depth === 0 && strpos($target, '${') === false) {
                if ($saved === null) {
                    $saved = $this->saved_statements($loader, $name);
                }
                if (in_array($scan['statements'][$k], $saved, true)) {
                    continue;
                }
            }

            return $this->sieve_refused($target, $policy['lock'] ? 'filtro_trava_painel' : 'filtro_bloqueado');
        }

        // a script of the user included here runs too (global scripts are the admin's)
        foreach ($scan['includes'] as $include) {
            if ($include['global']) {
                continue;
            }
            $text = ($depth < 3 && is_callable($loader)) ? $loader($include['name']) : null;
            if (!is_string($text)) {
                return $this->sieve_refused($include['name'], 'filtro_ilegivel'); // cannot be checked: refused
            }
            $refused = $this->check_sieve($text, $loader, $depth + 1);
            if ($refused !== null) {
                return $refused;
            }
        }

        return null;
    }

    /**
     * The top-level statements with a redirect in the saved version of script $name (none when
     * it does not exist or cannot be read).
     *
     * @param callable|null $loader
     *
     * @return string[]
     */
    private function saved_statements($loader, string $name): array
    {
        $text = is_callable($loader) ? $loader($name) : null;
        if (!is_string($text)) {
            return [];
        }
        $scan = politicas_webmail_sieve::scan($text);

        return $scan['unparsable'] ? [] : $scan['statements'];
    }

    /**
     * Shows (once per request) why the filter set was not saved or activated.
     */
    private function sieve_refused(string $target, string $label = 'filtro_bloqueado'): string
    {
        if (!$this->sieve_message_shown) {
            $this->sieve_message_shown = true;
            rcmail::get_instance()->output->show_message('politicas_webmail.' . $this->label($label), 'error', [
                'dominios' => '@' . implode(', @', $this->policy()['domains']),
                'destino' => $target,
                'painel' => implode(', ', $this->policy()['panel_redirect']),
            ], false);
        }

        return $target;
    }

    /**
     * template_object hooks of the forms that create Sieve rules (Filters, Forward, Out of Office):
     * when the panel redirects this mailbox without a copy, the form starts with a notice, because
     * the messages never reach the mailbox and none of these rules would run.
     */
    public function panel_notice($args)
    {
        if (empty($_SESSION['user_id'])) {
            return $args;
        }

        $destinations = $this->policy()['panel_redirect'];
        if ($destinations) {
            $text = $this->gettext(['name' => 'aviso_painel', 'vars' => ['painel' => implode(', ', $destinations)]]);
            $args['content'] = html::div(['class' => 'boxwarning mf-aviso-painel', 'role' => 'note'], rcube::Q($text))
                . $args['content'];
        }

        return $args;
    }

    private function refuse_sending(array $args, string $label): array
    {
        $args['abort'] = true;
        $args['result'] = false;
        $args['error'] = 'politicas_webmail.' . $this->label($label);

        return $args;
    }

    /**
     * The message to show: when the permissions could not be read (safe values), the refusal is
     * not the admin's choice, and a message of its own says so.
     */
    private function label(string $label): string
    {
        return $this->policy()['read_ok'] ? $label : 'permissoes_indisponiveis';
    }

    /**
     * The e-mail addresses in a header value or an identity field ("a@b.c, Name <d@e.f>").
     *
     * @param mixed $value
     *
     * @return string[]
     */
    private function addresses($value): array
    {
        if (is_array($value)) {
            $value = implode(', ', $value);
        }
        $value = trim((string) $value);
        if ($value === '') {
            return [];
        }

        $list = rcube_mime::decode_address_list($value, null, false, null, true);

        return array_values(array_filter(array_map('trim', (array) $list), 'strlen'));
    }
}
