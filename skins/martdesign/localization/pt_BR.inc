<?php

/*
 +-----------------------------------------------------------------------+
 | Localization of the mARTdesign skin (texts of its own templates and   |
 | scripts). Roundcube loads en_US first and the user's language over    |
 | it (meta.json, "localization": true): a missing text shows in English.|
 | The martdesign_vazio_* texts go to a hidden element of                |
 | templates/includes/menu.html, read by watermark.html (a static page). |
 | A new language: translate every martdesign_vazio_* text and set       |
 | martdesign_idioma (the lang of those texts).                          |
 +-----------------------------------------------------------------------+
*/

$labels['martdesign_tema_alternar'] = 'Alternar tema claro/escuro';
$labels['martdesign_tema_alternar_curto'] = 'Alternar tema';
$labels['martdesign_tema_claro'] = 'Claro';
$labels['martdesign_tema_escuro'] = 'Escuro';
$labels['martdesign_tema_para_claro'] = 'Mudar para o tema claro';
$labels['martdesign_tema_para_escuro'] = 'Mudar para o tema escuro';
$labels['martdesign_vazio_mail_titulo'] = 'Nenhum e-mail selecionado';
$labels['martdesign_vazio_mail_texto'] = 'Escolha uma mensagem na lista ao lado para visualizar os detalhes, responder ou organizar.';
$labels['martdesign_vazio_contatos_titulo'] = 'Nenhum contato selecionado';
$labels['martdesign_vazio_contatos_texto'] = 'Escolha um contato na lista ao lado para ver ou editar os dados.';
$labels['martdesign_vazio_config_titulo'] = 'Nenhum item selecionado';
$labels['martdesign_vazio_config_texto'] = 'Escolha um item na lista ao lado para ver ou editar.';
// the language of these texts, for the lang attribute of watermark.html (it may differ from the page's)
$labels['martdesign_idioma'] = 'pt-BR';
