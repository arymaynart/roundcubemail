<?php

/**
 * Session ends when the stored password is refused (mARTdesign)
 *
 * Roundcube keeps the password in the session and logs in to IMAP again on every request.
 * When the password is changed elsewhere (admin panel, batch change, another device, password
 * recovery) or the account is disabled, every request is refused only after the server's
 * failure delay (Dovecot auth_failure_delay, 10 s on our server), and the interface stops
 * answering, logout included, because it ignores clicks while a request is pending.
 *
 * On the storage_connect hook of a logged-in session this plugin asks for a second attempt
 * (the reconnect plugin does the same), so the hook runs again after a failed first attempt.
 * If the server answered AUTHENTICATIONFAILED (RFC 5530), the session ends and the user goes
 * to the login page with a message. Any other failure (UNAVAILABLE, network) is left as it
 * was: the plugin never asks for more than that one look, so nothing waits longer than before.
 *
 * @license GNU GPLv3+
 */
class sessao_senha extends rcube_plugin
{
    #[\Override]
    public function init()
    {
        $this->add_hook('storage_connect', [$this, 'storage_connect']);
        $this->add_hook('unauthenticated', [$this, 'unauthenticated']);
        $this->include_script('sessao_senha.js');
        $this->include_stylesheet('sessao_senha.css');
    }

    /**
     * storage_connect hook: runs before each IMAP connection attempt
     *
     * @param array $args Hook arguments (attempt, retry, host, user...)
     *
     * @return array Hook arguments
     */
    public function storage_connect($args)
    {
        $rcmail = rcmail::get_instance();

        // A wrong password typed on the login form is the login page's business
        if (empty($_SESSION['user_id']) || $rcmail->task == 'login' || $rcmail->task == 'logout') {
            return $args;
        }

        if ($args['attempt'] == 1) {
            // Only so that this hook runs again and can see the answer to the first attempt
            $args['retry'] = true;

            return $args;
        }

        $storage = $rcmail->get_storage();

        if ($storage instanceof rcube_imap && $storage->conn->resultcode === 'AUTHENTICATIONFAILED') {
            $this->end_session();
        }

        return $args;
    }

    /**
     * unauthenticated hook: the login page, telling why the session ended
     *
     * @param array $args Hook arguments
     *
     * @return array Hook arguments
     */
    public function unauthenticated($args)
    {
        if (rcube_utils::get_input_string('_err', rcube_utils::INPUT_GET) === 'senha') {
            $this->add_texts('localization/');
            rcmail::get_instance()->output->show_message('sessao_senha.encerrada', 'warning', null, true, -1);
        }

        return $args;
    }

    /**
     * Ends the session and sends the browser to the login page (does not return)
     */
    private function end_session()
    {
        $rcmail = rcmail::get_instance();

        rcube::write_log('errors', sprintf(
            'Session of %s ended: the IMAP server refused the stored password (AUTHENTICATIONFAILED); request from %s',
            $_SESSION['username'] ?? '?', rcube_utils::remote_ip()
        ));

        $this->add_texts('localization/');
        $rcmail->kill_session();

        // Background requests and frames: the client goes to the login page by itself; in the
        // compose screen it keeps the message as a local draft instead, and sessao_senha.js
        // replaces the warning with one that says so and links to the login page
        if (!empty($rcmail->output->ajax_call) || $rcmail->output->get_env('framed')) {
            $rcmail->output->show_message('sessao_senha.encerrada', 'warning', null, true, -1);
            $rcmail->output->command('session_error', $rcmail->url(['_task' => 'login', '_err' => 'senha']));
            $rcmail->output->command('plugin.sessao_senha', [
                'escrevendo' => $this->gettext('escrevendo'),
                'escrevendo_sem_copia' => $this->gettext('escrevendo_sem_copia'),
                'entrar' => $this->gettext('entrar'),
                'url_escrevendo' => $rcmail->url(['_task' => 'login', '_action' => 'compose', '_err' => 'senha']),
            ]);
            $rcmail->output->send('iframe');
        }

        $rcmail->output->redirect(['_task' => 'login', '_err' => 'senha'], 0);
    }
}
