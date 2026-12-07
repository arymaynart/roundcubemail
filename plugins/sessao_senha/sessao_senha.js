/**
 * Session ends when the stored password is refused (mARTdesign): the browser side.
 * See sessao_senha.php. The server sends the plugin.sessao_senha callback together with the
 * core session_error command, which the client runs first.
 *
 * @license GNU GPLv3+
 */
(function () {
    if (!window.rcmail) {
        return;
    }

    var compose_url = './?_task=login&_action=compose&_err=senha',
        // commands that leave the compose screen: after the session ended they go to the login
        // page through the link instead (Logout would also erase the local copy)
        leave = ['logout', 'list', 'mail', 'compose', 'addressbook', 'settings', 'switch-task'],
        // commands that would only meet a dead session: blocked, and the warning comes back
        // (a tap still closes it, so that on a phone the person can see and copy the end of the text)
        dead = ['send', 'savedraft'];

    // The warning of the compose screen, with the way in (a 44 px link, see sessao_senha.css).
    // It only promises the copy kept in this browser if the copy is there: the person may have
    // turned that option off, or the browser may refuse to store it.
    function compose_warning(r) {
        var d = r.env.sessao_senha_texts || {},
            kept = r.env.save_localstorage && r.env.compose_id
                && r.local_storage_get_item('compose.' + r.env.compose_id),
            text = kept ? d.escrevendo : d.escrevendo_sem_copia;

        r.display_message(r.quote_html(text || '') + ' <a class="sessao-senha-entrar" href="'
            + compose_url + '">' + r.quote_html(d.entrar || '') + '</a>', 'warning', -1, 'sessao_senha');
    }

    // The session ended
    rcmail.addEventListener('plugin.sessao_senha', function (data) {
        var r = rcmail.is_framed() ? parent.rcmail : rcmail;

        r.env.sessao_senha = true;

        if (r.env.action == 'compose') {
            // session_error kept the message in this browser, if that option is on and the browser
            // allowed it (compose_warning checks); say what happened, and give a way in that does
            // not go through Logout. The login page keeps _action=compose and opens Compose after
            // login, where Roundcube offers the copy back.
            compose_url = data.url_escrevendo || compose_url;
            r.env.sessao_senha_texts = data;
            r.clear_messages();
            compose_warning(r);
        } else {
            // No more clicks: session_error sends the browser to the login page in 2 seconds
            r.set_busy(true, 'loading');
        }
    });

    $.each(leave.concat(dead), function (i, command) {
        rcmail.addEventListener('before' + command, function () {
            if (rcmail.env.sessao_senha && rcmail.env.action == 'compose') {
                if (leave.indexOf(command) > -1) {
                    rcmail.redirect(compose_url, false);
                } else {
                    compose_warning(rcmail);
                }

                return false;
            }
        });
    });

    rcmail.addEventListener('message', function (p) {
        if (!p.object) {
            return;
        }

        // Login page: the warning is read together with the username field
        if (rcmail.task == 'login' && p.type == 'warning' && /[?&]_err=senha(&|$)/.test(location.search)) {
            var user = document.getElementById('rcmloginuser');

            p.object.attr('id', 'sessao-senha-aviso');

            if (user) {
                user.setAttribute('aria-describedby', 'sessao-senha-aviso');

                // The field got the focus before the warning existed: focus it again, so that
                // screen readers read the description too
                if (document.activeElement === user) {
                    user.blur();
                    setTimeout(function () {
                        user.focus();
                    }, 50);
                }
            }
        }
    });
})();
