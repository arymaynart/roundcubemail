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

$labels['martdesign_tema_alternar'] = 'Switch between light and dark mode';
$labels['martdesign_tema_alternar_curto'] = 'Switch theme';
$labels['martdesign_tema_claro'] = 'Light';
$labels['martdesign_tema_escuro'] = 'Dark';
$labels['martdesign_tema_para_claro'] = 'Switch to light mode';
$labels['martdesign_tema_para_escuro'] = 'Switch to dark mode';
$labels['martdesign_vazio_mail_titulo'] = 'No message selected';
$labels['martdesign_vazio_mail_texto'] = 'Select a message from the list to view its details, reply to it or organize it.';
$labels['martdesign_vazio_contatos_titulo'] = 'No contact selected';
$labels['martdesign_vazio_contatos_texto'] = 'Select a contact from the list to view or edit their details.';
$labels['martdesign_vazio_config_titulo'] = 'No item selected';
$labels['martdesign_vazio_config_texto'] = 'Select an item from the list to view or edit it.';
// the language of these texts, for the lang attribute of watermark.html (it may differ from the page's)
$labels['martdesign_idioma'] = 'en';
