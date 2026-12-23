#!/usr/bin/env php
<?php

/*
 * Carga (e recarga) da lista de redirecionamentos do webmail no banco do painel (mARTdesign).
 *
 * Para cada caixa do PostfixAdmin, lê o conjunto de filtros ativo no disco (o atalho .dovecot.sieve
 * da pasta da caixa), separa os redirecionamentos com o mesmo leitor que o webmail usa depois de
 * cada gravação (redirecionamentos_painel_regras) e troca as linhas da caixa na tabela
 * mailbox_redirect. Ao fim, lista as caixas em que o painel redireciona sem cópia e o webmail
 * também redireciona ou encaminha (a trava não desfaz o que já existe: o Ary decide caso a caso).
 *
 * Uso (root, porque lê /var/vmail):
 *   php plugins/redirecionamentos_painel/bin/carga_inicial.php --previa      só mostra, não grava
 *   php plugins/redirecionamentos_painel/bin/carga_inicial.php               grava
 *   php plugins/redirecionamentos_painel/bin/carga_inicial.php --conta=a@b.c só uma caixa
 * Rode de novo depois de restaurar caixas ou de migrar contas (doveadm sync), que mudam os filtros
 * por fora do webmail.
 *
 * O acesso ao banco é o do plugin politicas_webmail (o do plugin de senha). Os erros saem na tela,
 * e não no log do webmail (que é do www-data: um arquivo criado aqui seria do root).
 */

define('INSTALL_PATH', realpath(__DIR__ . '/../../..') . '/');

require INSTALL_PATH . 'program/include/clisetup.php';
require_once INSTALL_PATH . 'plugins/managesieve/lib/Roundcube/rcube_sieve_script.php';
require_once INSTALL_PATH . 'plugins/politicas_webmail/politicas_webmail.php';
require_once INSTALL_PATH . 'plugins/redirecionamentos_painel/redirecionamentos_painel.php';

$rcube = rcube::get_instance();
$rcube->config->set('log_driver', 'stdout');
foreach ([INSTALL_PATH . 'plugins/redirecionamentos_painel/config.inc.php', INSTALL_PATH . 'plugins/politicas_webmail/config.inc.php'] as $file) {
    if (is_readable($file)) {
        $rcube->config->load_from_file($file);
    }
}

$opts = rcube_utils::get_opt(['p' => 'previa', 'c' => 'conta']);
$previa = isset($opts['previa']);
$so_conta = isset($opts['conta']) && is_string($opts['conta']) ? strtolower(trim($opts['conta'])) : '';

$vmail = rtrim((string) $rcube->config->get('redirecionamentos_painel_vmail', '/var/vmail'), '/');
$ativo = (string) $rcube->config->get('redirecionamentos_painel_sieve_ativo', '.dovecot.sieve');
$t_mailbox = (string) $rcube->config->get('redirecionamentos_painel_mailbox_table', 'mailbox');
$t_alias = (string) $rcube->config->get('politicas_webmail_alias_table', 'alias');
$t_redir = redirecionamentos_painel::table();

try {
    $db = redirecionamentos_painel::panel_db();
} catch (Throwable $e) {
    fwrite(STDERR, 'ERRO: sem acesso ao banco do painel: ' . $e->getMessage() . "\n");
    exit(1);
}

/** @return array<int, array<string, mixed>> */
$consulta = function (string $sql, ...$params) use ($db): array {
    $result = $db->query($sql, ...$params);
    if ($error = $db->is_error($result)) {
        throw new Exception((string) $error);
    }
    $rows = [];
    while ($row = $db->fetch_assoc($result)) {
        $rows[] = $row;
    }

    return $rows;
};

try {
    $sql = 'SELECT username, maildir FROM ' . $db->quote_identifier($t_mailbox);
    $caixas = $so_conta === '' ? $consulta($sql . ' ORDER BY username') : $consulta($sql . ' WHERE username = ?', $so_conta);
    $apelidos = [];
    foreach ($consulta('SELECT address, goto, active FROM ' . $db->quote_identifier($t_alias)) as $row) {
        $apelidos[strtolower((string) $row['address'])] = $row;
    }
    $atuais = [];
    foreach ($consulta('SELECT username, origem, filtro, destino, modo, ligado FROM ' . $db->quote_identifier($t_redir) . ' ORDER BY username, posicao, id') as $row) {
        $atuais[strtolower((string) $row['username'])][] = [
            'origem' => (string) $row['origem'],
            'filtro' => (string) $row['filtro'],
            'destino' => (string) $row['destino'],
            'modo' => (string) $row['modo'],
            'ligado' => !in_array(strtolower((string) $row['ligado']), ['0', 'f', 'false', ''], true),
        ];
    }
} catch (Throwable $e) {
    fwrite(STDERR, 'ERRO ao ler o banco do painel: ' . $e->getMessage() . "\n");
    exit(1);
}

if ($so_conta !== '' && !$caixas) {
    fwrite(STDERR, "ERRO: a caixa {$so_conta} não existe no painel\n");
    exit(1);
}

$lidas = 0;
$com_linhas = 0;
$mudaram = 0;
$erros = 0;
$conflitos = [];

foreach ($caixas as $caixa) {
    $conta = strtolower((string) $caixa['username']);
    $lidas++;
    $pasta = $vmail . '/' . trim((string) $caixa['maildir'], '/');
    $arquivo = $pasta . '/' . $ativo;

    // sem atalho, ou atalho para um arquivo que não existe: nenhum conjunto ativo
    $texto = '';
    if (is_file($arquivo)) {
        $lido = @file_get_contents($arquivo);
        if ($lido === false) {
            echo "ERRO  {$conta}: não consegui ler {$arquivo}\n";
            $erros++;
            continue;
        }
        $texto = $lido;
    }

    try {
        $linhas = redirecionamentos_painel_regras::rows($texto);
    } catch (Throwable $e) {
        echo "ERRO  {$conta}: o leitor de filtros falhou: " . $e->getMessage() . "\n";
        $erros++;
        continue;
    }

    $antes = $atuais[$conta] ?? [];
    $muda = $antes !== $linhas;
    if ($linhas) {
        $com_linhas++;
        foreach ($linhas as $l) {
            printf(
                "%s  %s: %s%s, %s, %s%s\n",
                $muda ? 'NOVO ' : 'igual',
                $conta,
                $l['origem'],
                $l['filtro'] !== '' ? ' "' . $l['filtro'] . '"' : '',
                $l['modo'],
                $l['destino'],
                $l['ligado'] ? '' : ' (desligado)'
            );
        }
    } elseif ($muda) {
        echo "NOVO   {$conta}: sem redirecionamento no webmail (antes havia " . count($antes) . " linha(s))\n";
    }

    // o painel redireciona sem cópia, e o webmail também redireciona ou encaminha
    $apelido = $apelidos[$conta] ?? null;
    if ($apelido && in_array(strtolower((string) $apelido['active']), ['1', 't', 'true'], true)) {
        $painel = politicas_webmail_sieve::panel_redirect($conta, (string) $apelido['goto']);
        $ligadas = array_filter($linhas, function ($l) { return $l['ligado']; });
        if ($painel && $ligadas) {
            $conflitos[] = sprintf(
                '%s: painel redireciona sem cópia para %s; webmail: %s',
                $conta,
                implode(', ', $painel),
                implode('; ', array_map(function ($l) {
                    return $l['origem'] . ($l['filtro'] !== '' ? ' "' . $l['filtro'] . '"' : '') . ' ' . $l['modo'] . ' ' . $l['destino'];
                }, $ligadas))
            );
        }
    }

    if ($muda) {
        $mudaram++;
        if (!$previa) {
            try {
                redirecionamentos_painel::store($db, $t_redir, $conta, $linhas);
            } catch (Throwable $e) {
                echo "ERRO  {$conta}: não gravou: " . $e->getMessage() . "\n";
                $erros++;
            }
        }
    }
}

echo "\n";
printf("caixas lidas: %d; com redirecionamento no webmail: %d; %s: %d; erros: %d\n",
    $lidas, $com_linhas, $previa ? 'mudariam (prévia, nada gravado)' : 'gravadas', $mudaram, $erros);
echo 'caixas com redirecionamento sem cópia no painel E redirecionamento ligado no webmail: ' . count($conflitos) . "\n";
foreach ($conflitos as $c) {
    echo "  CONFLITO  {$c}\n";
}

exit($erros ? 2 : 0);
