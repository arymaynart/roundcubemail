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

$labels['changepasswd']  = 'Alterar a senha';
$labels['curpasswd']  = 'Senha atual:';
$labels['newpasswd']  = 'Nova senha:';
$labels['confpasswd']  = 'Confirmar nova senha:';
$messages['nopassword'] = 'Por favor, informe a nova senha.';
$messages['nocurpassword'] = 'Por favor, informe a senha atual.';
$messages['passwordincorrect'] = 'Senha atual incorreta.';
$messages['passwordinconsistency'] = 'As duas senhas não são iguais. Digite a mesma senha nos dois campos.';
$messages['crypterror'] = 'Não foi possível gravar a nova senha. Função de criptografia ausente.';
$messages['connecterror'] = 'Não foi possível gravar a nova senha. Erro de conexão.';
$messages['internalerror'] = 'Não foi possível gravar a nova senha.';
$messages['passwordshort'] = 'A senha precisa ter pelo menos $length caracteres.';
$messages['passwordweak'] = 'A senha precisa conter ao menos um número e um caractere de pontuação.';
$messages['passwordtooweak'] = 'Senha fraca demais.';
$messages['passwordnoseq'] = 'Senha não deve ser uma sequência como 123456 ou QWERTY.';
$messages['passwordnocommon'] = 'Senha não deve ser uma palavra comum ou nome.';
$messages['passwordforbidden'] = 'A senha contém caracteres proibidos.';
$messages['firstloginchange'] = 'Este é o seu primeiro acesso. Por favor, altere sua senha.';
$messages['disablednotice'] = 'O sistema está em manutenção e a senha não pode ser alterada no momento. Tudo voltará ao normal em breve. Pedimos desculpas pelo inconveniente.';
$messages['passwinhistory'] = 'Esta senha já foi usada antes.';
$messages['samepasswd'] = 'A nova senha deve ser diferente da antiga.';
$messages['passwdexpirewarning'] = 'Atenção! Sua senha vai expirar em breve, altere ela antes de $expirationdatetime.';
$messages['passwdexpired'] = 'Sua senha expirou, você precisa alterá-la agora!';
$messages['passwdconstraintviolation'] = 'Restrição de senha violada. Senha provavelmente muito fraca.';
$messages['pwned_mustnotbedisclosed'] = 'A senha não deve ser <a href="$href" target="_blank">vulgarmente conhecida</a>.';
$messages['pwned_isdisclosed'] = 'Esta senha é vulgarmente conhecida.';
$messages['pwned_fetcherror'] = 'Falha ao verificar a força da senha.';

// mARTdesign: troca obrigatória (senha definida pelo administrador) e política por regras (driver "regras")
$messages['adminsetpassword'] = 'Sua senha foi definida pelo administrador. Para continuar, crie uma senha só sua. Em "Senha atual", digite a senha que você recebeu.';
$messages['forcedchangedone'] = 'Senha criada. Se você usa este e-mail no Outlook, no celular ou em outro programa, troque a senha lá também.';
$messages['regras_maiusculas'] = 'A senha precisa ter pelo menos $n letras maiúsculas.';
$messages['regras_numeros'] = 'A senha precisa ter pelo menos $n números.';
$messages['regras_simbolos'] = 'A senha precisa ter pelo menos $n símbolos (como ! @ # $ %).';
$messages['regras_falta'] = 'Ela precisa ter pelo menos';
$messages['regras_e'] = 'e';
$messages['regras_falta_length'] = '$n caracteres';
$messages['regras_falta_upper'] = '$n letras maiúsculas';
$messages['regras_falta_digits'] = '$n números';
$messages['regras_falta_symbols'] = '$n símbolos';
$messages['forca_length'] = 'Pelo menos $n caracteres';
$messages['forca_upper'] = 'Pelo menos $n letras maiúsculas';
$messages['forca_digits'] = 'Pelo menos $n números';
$messages['forca_symbols'] = 'Pelo menos $n símbolos (como ! @ # $ %)';
$messages['forca_estado'] = 'Requisitos cumpridos: %n de 4';
$messages['forca_incompleta'] = 'A senha nova ainda não cumpre todos os requisitos da lista.';
$messages['forca_ok'] = 'cumprido:';
$messages['forca_falta'] = 'falta:';
