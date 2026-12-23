<?php

/*
 +-----------------------------------------------------------------------+
 | Localization file of the politicas_webmail plugin (mARTdesign)        |
 |                                                                       |
 | Licensed under the GNU General Public License version 3 or            |
 | any later version with exceptions for skins & plugins.                |
 +-----------------------------------------------------------------------+
*/

$messages['filtro_bloqueado'] = 'The change was not made: $destino is outside the domains this account can redirect or send copies to ($dominios). Ask whoever manages your company e-mail if you need another destination.';
$messages['filtro_ilegivel'] = 'The change was not made: the webmail could not check these rules. Check the fields and try again; if it goes on, ask whoever manages your company e-mail.';
$messages['identidade_bloqueada'] = 'The identity was not saved: in this account, Bcc and Reply-To only accept addresses of its own domain or of the domains allowed by whoever manages your company e-mail.';
$messages['reenvio_bloqueado'] = 'The message was not resent: in this account, "Resend" only accepts addresses of its own domain or of the domains allowed by whoever manages your company e-mail.';
$messages['responder_para_bloqueado'] = 'The message was not sent: in this account, Reply-To and Followup-To only accept addresses of its own domain or of the domains allowed by whoever manages your company e-mail.';
$messages['cco_identidade_bloqueada'] = 'The message was not sent: the automatic Bcc of this identity goes to an outside address this account cannot use. Remove that address from Bcc and send again; to keep it from happening again, also remove it from the identity, in Settings > Identities.';
$messages['permissoes_indisponiveis'] = 'The permissions of this account could not be checked right now and, for safety, the operation was not done. Try again in a few minutes; if it goes on, ask whoever manages your company e-mail.';
$messages['filtro_trava_painel'] = 'The change was not made: this e-mail is redirected by the admin panel to $painel, so a redirect or forward made here would not work.';
$messages['aviso_painel'] = 'This e-mail is redirected by the admin panel to $painel. The messages do not reach this mailbox: the Automations rules, the forward and the Out of Office reply do not work. To change it, ask whoever manages your company e-mail.';
