<?php

/**
 * Language of the login screen (mARTdesign)
 *
 * With $config['language'] empty (null), a new session shows the login screen in the language of
 * the browser (Accept-Language); after a logout, the screen keeps the language of the account that
 * left. This plugin adds the choice: a language selector on the login screen (template object
 * plugin.idioma_login, shown by the mARTdesign skin next to the theme switch). The choice is kept
 * in a cookie and wins over the browser on the next visits. A fixed $config['language'] wins over
 * everything: the plugin then does nothing and the selector is not shown.
 *
 * Roundcube loads the texts (system, skin and plugins) before the plugins start, so a new language
 * needs a new request: after storing the choice in the session, the plain login screen (GET, no
 * action, task empty or "login") is redirected once to itself, and comes in the chosen language.
 * The cookie is applied only there: the screen shown right after a logout or an expired session
 * keeps the language of the account (and Roundcube's notice), with the selector.
 *
 * After the login, the language saved in the account applies, as always (Settings > Preferences
 * > User interface). A new account (first login) starts in the language of the login screen.
 *
 * @license GNU GPLv3+
 */
class idioma_login extends rcube_plugin
{
    /** Before the login, Roundcube's task is always "login". */
    public $task = 'login';

    /** Cookie with the chosen language. */
    public const COOKIE = 'roundcube_idioma';

    /** @var mixed $config['language'] of the system, read in onload() */
    private $fixedLanguage;

    /**
     * Called as soon as the plugin is loaded, before Roundcube opens the session and mixes the
     * preferences of the account into the configuration: here $config['language'] is still the
     * system's. Read later (in init()), right after a logout it would be the language of the
     * account that left.
     */
    public function onload()
    {
        $this->fixedLanguage = rcube::get_instance()->config->get('language');
    }

    #[\Override]
    public function init()
    {
        $rcmail = rcmail::get_instance();

        // "auto" also means "follow the browser" in Roundcube
        $fixed = ($this->fixedLanguage === 'auto') ? null : $this->fixedLanguage;

        // logged in: the account's language rules; a fixed language wins over everything
        if (!empty($_SESSION['user_id']) || !empty($fixed)) {
            return;
        }

        // a request that has just closed a session (logout, expired session) still has the account's
        // preferences, its language included, mixed into the configuration
        $closedSession = !empty($rcmail->config->get('language')) && $rcmail->config->get('language') !== 'auto';

        // the plain login screen: GET, no action, task empty or "login", no session closed here. Not the
        // screen shown right after a logout or an expired session: that one keeps the language of the
        // account and Roundcube's notice
        $task = rcube_utils::get_input_string('_task', rcube_utils::INPUT_GET);
        $plain = ($_SERVER['REQUEST_METHOD'] ?? '') === 'GET' && empty($rcmail->action) && !$closedSession
            && ($task === '' || $task === 'login') && $rcmail->output && $rcmail->output->type == 'html';

        $languages = $rcmail->list_languages();
        $requested = rcube_utils::get_input_string('_idioma', rcube_utils::INPUT_GET);
        $cookie = (string) ($_COOKIE[self::COOKIE] ?? '');

        if ($requested !== '' && isset($languages[$requested])) {
            rcube_utils::setcookie(self::COOKIE, $requested, time() + 365 * 86400);
            $chosen = $requested;
        } elseif ($plain && isset($languages[$cookie])) {
            $chosen = $cookie;
        } else {
            $chosen = null;
        }

        if ($chosen !== null && $chosen !== ($_SESSION['language'] ?? null)) {
            $_SESSION['language'] = $chosen;

            // a new request, so that everything comes in the chosen language; once (_idioma_ok stops a
            // loop if the session does not hold), keeping the other parameters (for example _url)
            if ($plain && empty($_GET['_idioma_ok'])) {
                $params = array_filter($_GET, 'is_scalar');
                unset($params['_idioma']);
                $rcmail->output->redirect(['_task' => 'login', '_idioma_ok' => 1] + $params);
            }
        }

        if ($rcmail->output && $rcmail->output->type == 'html') {
            $this->register_handler('plugin.idioma_login', [$this, 'selector']);
            $rcmail->output->set_env('idioma_login', true);
        }
    }

    /**
     * The selector: a GET form with a button that reloads the login screen in the chosen language
     * (no submit on change: with the keyboard, each arrow would reload the screen; WCAG 3.2.2).
     *
     * @param array $attrib Template object attributes (id, class)
     *
     * @return string HTML
     */
    public function selector($attrib)
    {
        $rcmail = rcmail::get_instance();
        $id = !empty($attrib['id']) ? $attrib['id'] : 'idioma-login';
        $current = $_SESSION['language'] ?? 'en_US';

        $languages = $rcmail->list_languages();
        asort($languages, \SORT_NATURAL | \SORT_FLAG_CASE);

        // the names as Roundcube lists them in Settings: "English name (own name)"
        $options = '';
        foreach ($languages as $code => $name) {
            $options .= html::tag('option', [
                'value' => $code,
                'selected' => $code === $current ? 'selected' : null,
            ], rcube::Q($name), ['value', 'selected']);
        }

        $label = $rcmail->gettext('language');

        return html::tag('form', [
            'method' => 'get',
            'action' => './',
            'class' => !empty($attrib['class']) ? $attrib['class'] : 'idioma-login',
        ],
            html::tag('input', ['type' => 'hidden', 'name' => '_task', 'value' => 'login'])
            . html::label(['for' => $id, 'class' => 'voice'], rcube::Q($label))
            . html::tag('select', ['name' => '_idioma', 'id' => $id, 'class' => 'custom-select', 'title' => $label], $options)
            . html::tag('button', ['type' => 'submit', 'class' => 'button md-login-lang-ok'], rcube::Q($rcmail->gettext('ok')))
        );
    }
}
