<?php

/*
 * Classes for managesieve operations (using PEAR::Net_Sieve)
 *
 * Copyright (C) The Roundcube Dev Team
 * Copyright (C) Kolab Systems AG
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program. If not, see https://www.gnu.org/licenses/.
 */

// Managesieve Protocol: RFC5804

class rcube_sieve
{
    private $sieve;           // Net_Sieve object
    private $error = false;   // error flag
    private $errorLines = []; // array of line numbers within sieve script which raised an error
    private $list = [];       // scripts list
    private $exts;            // array of supported extensions
    private $active;          // active script name

    public $script;           // rcube_sieve_script object
    public $current;          // name of currently loaded script

    /**
     * mARTdesign: optional check run before every save and activation (plugin
     * politicas_webmail): function (string $script, callable $loader, ?string $name): ?string,
     * which returns null when the script may be saved or activated. $loader($name) returns the
     * text of a script of the user (for "include" and for the saved version of the script being
     * saved), or false; $name is the script being saved, null on activation.
     *
     * @var callable|null
     */
    public $policy_check;

    /**
     * mARTdesign: optional callback run after every write that worked (save, save_script, copy,
     * activate, deactivate, remove; plugin redirecionamentos_painel, which keeps the panel's list
     * of the mailbox's redirects): function (string $active, string $text): void, with the name of
     * the active script after the write ('' when there is none) and its text. It cannot undo or
     * refuse the write, and an error in it never turns a write that worked into a failure.
     *
     * @var callable|null
     */
    public $after_write;

    public const ERROR_CONNECTION = 1;
    public const ERROR_LOGIN = 2;
    public const ERROR_NOT_EXISTS = 3; // script not exists
    public const ERROR_INSTALL = 4;    // script installation
    public const ERROR_ACTIVATE = 5;   // script activation
    public const ERROR_DELETE = 6;     // script deletion
    public const ERROR_INTERNAL = 7;   // internal error
    public const ERROR_DEACTIVATE = 8; // script activation
    public const ERROR_POLICY = 9;     // refused by $policy_check (mARTdesign)
    public const ERROR_OTHER = 255;    // other/unknown error

    /**
     * Object constructor
     *
     * @param string $username  Username (for managesieve login)
     * @param string $password  Password (for managesieve login)
     * @param string $host      Managesieve server hostname/address
     * @param int    $port      Managesieve server port number
     * @param string $auth_type Managesieve authentication method
     * @param bool   $usetls    Enable/disable TLS use
     * @param array  $disabled  Disabled extensions
     * @param bool   $debug     Enable/disable debugging
     * @param string $auth_cid  Proxy authentication identifier
     * @param string $auth_pw   Proxy authentication password
     * @param array  $options   list of options to pass to stream_context_create()
     */
    public function __construct($username, $password = '', $host = 'localhost', $port = 4190,
        $auth_type = null, $usetls = true, $disabled = [], $debug = false,
        $auth_cid = null, $auth_pw = null, $options = [], $gssapi_principal = null,
        $gssapi_cname = null)
    {
        $this->sieve = new \Net_Sieve();

        if ($debug) {
            $this->sieve->setDebug(true, [$this, 'debug_handler']);
        }

        if (isset($gssapi_principal)) {
            $this->sieve->setServicePrincipal($gssapi_principal);
        }

        if (isset($gssapi_cname)) {
            $this->sieve->setServiceCN($gssapi_cname);
        }

        $result = $this->sieve->connect($host, $port, $options, $usetls);

        if ($result instanceof \PEAR_Error) {
            $this->_set_error(self::ERROR_CONNECTION);
            return;
        }

        $authz = null;

        if (!empty($auth_cid)) {
            $authz = $username;
            $username = $auth_cid;
        }

        if (!empty($auth_pw)) {
            $password = $auth_pw;
        }

        // @phpstan-ignore-next-line
        if ($username === null || $username === '' || $password === null || $password === '') {
            return;
        }

        $result = $this->sieve->login($username, $password, $auth_type ? strtoupper($auth_type) : null, $authz);

        if ($result instanceof \PEAR_Error) {
            $this->_set_error(self::ERROR_LOGIN);
            return;
        }

        $this->exts = $this->get_extensions();

        // disable features by config
        if (!empty($disabled)) {
            // we're working on lower-cased names
            $disabled = array_map('strtolower', (array) $disabled);
            foreach ($disabled as $ext) {
                if (($idx = array_search($ext, $this->exts)) !== false) {
                    unset($this->exts[$idx]);
                }
            }
        }
    }

    public function __destruct()
    {
        $this->sieve->disconnect();
    }

    /**
     * Getter for error code
     */
    public function error()
    {
        return $this->error ?: false;
    }

    /**
     * Saves current script into server
     */
    public function save($name = null)
    {
        if (!$this->sieve) {
            return $this->_set_error(self::ERROR_INTERNAL);
        }

        if (!$this->script) {
            return $this->_set_error(self::ERROR_INTERNAL);
        }

        if (!$name) {
            $name = $this->current;
        }

        $script = $this->script->as_text();

        if (!$script) {
            $script = '/* empty script */';
        }

        if (!$this->policy_allows($script, $name)) {
            return $this->_set_error(self::ERROR_POLICY);
        }

        $result = $this->sieve->installScript($name, $script);
        if ($result instanceof \PEAR_Error) {
            return $this->_set_error(self::ERROR_INSTALL);
        }

        $this->written();

        return true;
    }

    /**
     * Saves text script into server
     */
    public function save_script($name, $content = null)
    {
        if (!$this->sieve) {
            return $this->_set_error(self::ERROR_INTERNAL);
        }

        if (!$content) {
            $content = '/* empty script */';
        }

        if (!$this->policy_allows($content, $name)) {
            return $this->_set_error(self::ERROR_POLICY);
        }

        $result = $this->sieve->installScript($name, $content);

        if ($result instanceof \PEAR_Error) {
            $rawErrorMessage = $result->getMessage();
            $errMessages = preg_split("/{$name}:/", $rawErrorMessage);

            if (count($errMessages) > 0) {
                foreach ($errMessages as $singleError) {
                    $res = preg_match('/line (\d+):(.*)/i', $singleError, $matches);

                    if ($res === 1) {
                        $this->errorLines[] = ['line' => $matches[1], 'msg' => $matches[2]];
                    }
                }
            }

            return $this->_set_error(self::ERROR_INSTALL);
        }

        $this->written();

        return true;
    }

    /**
     * mARTdesign: runs $after_write (if set) with the active script after a write that worked.
     * Reads through the connection directly, so that the error state of this object (which the
     * caller may look at) does not change.
     */
    private function written()
    {
        if (!is_callable($this->after_write)) {
            return;
        }

        try {
            $active = $this->sieve->getActive();
            if ($active instanceof \PEAR_Error) {
                throw new \Exception('cannot read the active script name: ' . $active->getMessage());
            }
            $active = is_string($active) ? $active : '';
            $text = '';
            if ($active !== '') {
                $text = $this->sieve->getScript($active);
                if ($text instanceof \PEAR_Error) {
                    throw new \Exception("cannot read the active script {$active}: " . $text->getMessage());
                }
            }
            call_user_func($this->after_write, $active, (string) $text);
        } catch (\Throwable $e) {
            \rcube::raise_error([
                'code' => 500,
                'message' => 'managesieve: after the write, the redirect list was not updated: ' . $e->getMessage(),
            ], true, false);
        }
    }

    /**
     * mARTdesign: whether $policy_check (if set) allows this script text
     *
     * @param string      $script Script text
     * @param string|null $name   Name of the script being saved (null on activation)
     *
     * @return bool
     */
    private function policy_allows($script, $name = null)
    {
        if (!is_callable($this->policy_check)) {
            return true;
        }

        $loader = function ($name) {
            $text = $this->sieve->getScript($name);

            return is_string($text) ? $text : false;
        };

        return call_user_func($this->policy_check, (string) $script, $loader, $name) === null;
    }

    /**
     * mARTdesign: whether $policy_check (if set) would allow activating a set with this text.
     * Sets ERROR_POLICY when not. Used before saving a set that is going to be activated, so that
     * a refused activation does not leave the set changed.
     *
     * @param string $script Script text
     *
     * @return bool
     */
    public function policy_allows_activation($script)
    {
        if (!$this->policy_allows((string) $script, null)) {
            return $this->_set_error(self::ERROR_POLICY);
        }

        return true;
    }

    /**
     * Returns the current error line within the saved sieve script
     */
    public function get_error_lines()
    {
        return $this->errorLines;
    }

    /**
     * Activates specified script
     */
    public function activate($name = null)
    {
        if (!$this->sieve) {
            return $this->_set_error(self::ERROR_INTERNAL);
        }

        if (!$name) {
            $name = $this->current;
        }

        if (is_callable($this->policy_check)) {
            $content = $this->sieve->getScript($name);
            if (!is_string($content) || !$this->policy_allows($content)) {
                return $this->_set_error(self::ERROR_POLICY);
            }
        }

        $result = $this->sieve->setActive($name);

        if ($result instanceof \PEAR_Error) {
            return $this->_set_error(self::ERROR_ACTIVATE);
        }

        $this->active = $name;

        $this->written();

        return true;
    }

    /**
     * De-activates specified script
     */
    public function deactivate()
    {
        if (!$this->sieve) {
            return $this->_set_error(self::ERROR_INTERNAL);
        }

        $result = $this->sieve->setActive('');

        if ($result instanceof \PEAR_Error) {
            return $this->_set_error(self::ERROR_DEACTIVATE);
        }

        $this->active = null;

        $this->written();

        return true;
    }

    /**
     * Removes specified script
     */
    public function remove($name = null)
    {
        if (!$this->sieve) {
            return $this->_set_error(self::ERROR_INTERNAL);
        }

        if (!$name) {
            $name = $this->current;
        }

        // script must be deactivated first
        if ($name == $this->sieve->getActive()) {
            $result = $this->sieve->setActive('');

            if ($result instanceof \PEAR_Error) {
                return $this->_set_error(self::ERROR_DELETE);
            }

            $this->active = null;
        }

        $result = $this->sieve->removeScript($name);

        if ($result instanceof \PEAR_Error) {
            return $this->_set_error(self::ERROR_DELETE);
        }

        if ($name == $this->current) {
            $this->current = null;
        }

        $this->list = null;

        $this->written();

        return true;
    }

    /**
     * Gets list of supported by server Sieve extensions
     *
     * @return array|false
     */
    public function get_extensions()
    {
        if ($this->exts) {
            return $this->exts;
        }

        if (!$this->sieve) {
            return $this->_set_error(self::ERROR_INTERNAL);
        }

        $ext = $this->sieve->getExtensions();

        if ($ext instanceof \PEAR_Error) {
            return [];
        }

        // we're working on lower-cased names
        $ext = array_map('strtolower', (array) $ext);

        if ($this->script) {
            $supported = $this->script->get_extensions();
            $ext = array_values(array_intersect($ext, $supported));
        }

        return $ext;
    }

    /**
     * Gets list of scripts from server
     *
     * @return array|false
     */
    public function get_scripts()
    {
        if (!$this->list) {
            if (!$this->sieve) {
                return $this->_set_error(self::ERROR_INTERNAL);
            }

            $active = null;
            $list = $this->sieve->listScripts($active);

            if ($list instanceof \PEAR_Error) {
                return $this->_set_error(self::ERROR_OTHER);
            }

            $this->list = $list;
            $this->active = $active;
        }

        return $this->list;
    }

    /**
     * Returns active script name
     */
    public function get_active()
    {
        if ($this->active !== null) {
            return $this->active;
        }

        if (!$this->sieve) {
            return $this->_set_error(self::ERROR_INTERNAL);
        }

        return $this->active = $this->sieve->getActive();
    }

    /**
     * Loads script by name
     */
    public function load($name)
    {
        if ($this->current === $name) {
            return true;
        }

        $script = $this->get_script($name);

        if ($script === false) {
            return false;
        }

        // try to parse to Roundcube format
        $this->script = $this->_parse($script);

        $this->current = $name;

        return true;
    }

    /**
     * Loads script from text content
     */
    public function load_script($script)
    {
        if (!$this->sieve) {
            return $this->_set_error(self::ERROR_INTERNAL);
        }

        // try to parse to Roundcube format
        $this->script = $this->_parse($script);
    }

    /**
     * Creates rcube_sieve_script object from text script
     */
    private function _parse($txt)
    {
        // parse
        $script = new rcube_sieve_script($txt, $this->exts);

        // fix/convert to Roundcube format
        if (!empty($script->content)) {
            // replace all elsif with if+stop, we support only ifs
            foreach ($script->content as $idx => $rule) {
                if (empty($rule['type']) || !preg_match('/^(if|elsif|else)$/', $rule['type'])) {
                    continue;
                }

                $script->content[$idx]['type'] = 'if';

                // 'stop' not found?
                foreach ($rule['actions'] as $action) {
                    if (preg_match('/^(stop|vacation)$/', $action['type'])) {
                        continue 2;
                    }
                }

                if (!empty($script->content[$idx + 1]) && $script->content[$idx + 1]['type'] != 'if') {
                    $script->content[$idx]['actions'][] = ['type' => 'stop'];
                }
            }
        }

        return $script;
    }

    /**
     * Gets specified script as text
     */
    public function get_script($name)
    {
        if (!$this->sieve) {
            return $this->_set_error(self::ERROR_INTERNAL);
        }

        $content = $this->sieve->getScript($name);

        if ($content instanceof \PEAR_Error) {
            return $this->_set_error(self::ERROR_OTHER);
        }

        return $content;
    }

    /**
     * Creates empty script or a copy of another script
     */
    public function copy($name, $copy)
    {
        if (!$this->sieve) {
            return $this->_set_error(self::ERROR_INTERNAL);
        }

        $content = '';

        if ($copy) {
            $content = $this->sieve->getScript($copy);

            if ($content instanceof \PEAR_Error) {
                return $this->_set_error(self::ERROR_OTHER);
            }
        }

        return $this->save_script($name, $content);
    }

    private function _set_error($error)
    {
        $this->error = $error;
        return false;
    }

    /**
     * This is our own debug handler for connection
     */
    public function debug_handler($sieve, $message)
    {
        rcube::write_log('sieve', preg_replace('/\r\n$/', '', $message));
    }
}
