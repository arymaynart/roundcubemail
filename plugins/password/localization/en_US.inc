<?php

/*
 +-----------------------------------------------------------------------+
 | Localization file of the Roundcube Webmail Password plugin            |
 |                                                                       |
 | Copyright (C) The Roundcube Dev Team                                  |
 |                                                                       |
 | Licensed under the GNU General Public License version 3 or            |
 | any later version with exceptions for skins & plugins.                |
 | See the README file for a full license statement.                     |
 +-----------------------------------------------------------------------+
*/

$labels['changepasswd']  = 'Change password';
$labels['curpasswd']  = 'Current Password:';
$labels['newpasswd']  = 'New Password:';
$labels['confpasswd']  = 'Confirm New Password:';

$messages['nopassword'] = 'Please input new password.';
$messages['nocurpassword'] = 'Please input current password.';
$messages['passwordincorrect'] = 'Current password incorrect.';
$messages['passwordinconsistency'] = 'Passwords do not match, please try again.';
$messages['crypterror'] = 'Could not save new password. Encryption function missing.';
$messages['connecterror'] = 'Could not save new password. Connection error.';
$messages['internalerror'] = 'Could not save new password.';
$messages['passwordshort'] = 'Password must be at least $length characters long.';
$messages['passwordweak'] = 'Password must include at least one number and one punctuation character.';
$messages['passwordtooweak'] = 'Password too weak.';
$messages['passwordnoseq'] = 'Password should not be a sequence like 123456 or QWERTY.';
$messages['passwordnocommon'] = 'Password should not be a common word or name.';
$messages['passwordforbidden'] = 'Password contains forbidden characters.';
$messages['firstloginchange'] = 'This is your first login. Please change your password.';
$messages['disablednotice'] = 'The system is currently under maintenance and password change is not possible at the moment. Everything should be back to normal soon. We apologize for any inconvenience.';
$messages['passwinhistory'] = 'This password has already been used previously.';
$messages['samepasswd'] = 'New password have to be different from the old one.';
$messages['passwdexpirewarning'] = 'Warning! Your password will expire soon, change it before $expirationdatetime.';
$messages['passwdexpired'] = 'Your password has expired, you have to change it now!';
$messages['passwdconstraintviolation'] = 'Password constraint violation. Password probably too weak.';
$messages['pwned_mustnotbedisclosed'] = 'Password must not be <a href="$href" target="_blank">commonly known</a>.';
$messages['pwned_isdisclosed'] = 'This password is commonly known.';
$messages['pwned_fetcherror'] = 'Failed to verify the password strength.';

// mARTdesign: forced change (password set by the administrator) and rule-based policy ("regras" driver)
$messages['adminsetpassword'] = 'Your password was set by the administrator. To continue, create a password of your own. In "Current Password", type the password you received.';
$messages['forcedchangedone'] = 'Password created. If you use this e-mail in Outlook, on your phone or in another program, change the password there too.';
$messages['regras_maiusculas'] = 'The password must contain at least $n uppercase letters.';
$messages['regras_numeros'] = 'The password must contain at least $n digits.';
$messages['regras_simbolos'] = 'The password must contain at least $n symbols (such as ! @ # $ %).';
$messages['regras_falta'] = 'It must have at least';
$messages['regras_e'] = 'and';
$messages['regras_falta_length'] = '$n characters';
$messages['regras_falta_upper'] = '$n uppercase letters';
$messages['regras_falta_digits'] = '$n digits';
$messages['regras_falta_symbols'] = '$n symbols';
$messages['forca_length'] = 'At least $n characters';
$messages['forca_upper'] = 'At least $n uppercase letters';
$messages['forca_digits'] = 'At least $n digits';
$messages['forca_symbols'] = 'At least $n symbols (such as ! @ # $ %)';
$messages['forca_estado'] = 'Requirements met: %n of 4';
$messages['forca_incompleta'] = 'The new password does not meet all the requirements in the list yet.';
$messages['forca_ok'] = 'met:';
$messages['forca_falta'] = 'missing:';
