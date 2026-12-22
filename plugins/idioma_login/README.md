# idioma_login (mARTdesign)

Language of the login screen.

- With `$config['language']` empty (null), a new session shows the login screen in the language
  of the browser (`Accept-Language`), falling back to English; after a logout, the screen keeps
  the language of the account that left.
- This plugin adds the choice: a language selector on the login screen. The choice is kept in a
  cookie (`roundcube_idioma`, one year, only the language code) and wins over the browser on the
  next visits. The list is the one of Settings > Preferences (Roundcube's names: "English name
  (own name)").
- Roundcube loads the texts before the plugins start, so after storing a new choice the plain
  login screen (GET, no action, task empty or `login`) is redirected once to itself, keeping its
  other parameters, and comes in the chosen language (`_idioma_ok` stops a loop if the session
  does not hold). The cookie is applied only there: the screen shown right after a logout or an
  expired session keeps the language of the account and Roundcube's notice, with the selector.
- After the login, the language saved in the account applies, as always (Settings > Preferences
  > User interface). A new account (first login) starts in the language of the login screen.
- A fixed `$config['language']` (other than `auto`) wins over everything: the plugin does nothing
  and the selector is not shown. It is read in `onload()`, before Roundcube mixes the account's preferences into the
  configuration (after a logout they would still hold the language of the account that left).

The mARTdesign skin shows the selector next to the theme switch:

```html
<roundcube:if condition="env:idioma_login" />
    <roundcube:object name="plugin.idioma_login" id="md-login-lang" class="md-login-lang" />
<roundcube:endif />
```

The selector is a GET form (`_task=login`, `_idioma=<code>`) with an "OK" button; it is not sent
when the selection changes (with the keyboard, each arrow would reload the screen; WCAG 3.2.2).
Only codes of `rcmail::list_languages()` are accepted, from the form and from the cookie.

## Configuration

Add `idioma_login` to `$config['plugins']` and leave `$config['language']` empty (null); a fixed
language there turns this plugin off.
