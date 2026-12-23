<?php

/**
 * The redirects of a Sieve script, as the panel lists them (mARTdesign, plugin redirecionamentos_painel)
 *
 * Pure functions over the rules of rcube_sieve_script (the managesieve plugin's own reader), so that
 * they can be tested on their own. One row per destination of each rule with a "redirect":
 *  - origem: 'resposta' for the rule the "Out of Office" screen edits (the first rule whose first
 *    action is "vacation"), 'encaminhar' for the rule the "Forward" screen edits (the first simple
 *    redirect rule, with the same test as rcube_sieve_forward::forward_rule()), 'filtro' otherwise;
 *  - filtro: the rule name;
 *  - destino: the target address;
 *  - modo: 'copia' when the message also stays in the mailbox (":copy", or a "keep" or "fileinto" in
 *    the same rule), 'redireciona' when it goes only to the destination;
 *  - ligado: false for a disabled rule (Roundcube writes it as "if false"); it does not redirect.
 *
 * @license GNU GPLv3+
 */
class redirecionamentos_painel_regras
{
    /**
     * @return list<array{origem: string, filtro: string, destino: string, modo: string, ligado: bool}>
     */
    public static function rows(string $text): array
    {
        if (trim($text) === '') {
            return [];
        }

        $script = new rcube_sieve_script($text);

        return self::rows_from_rules((array) $script->content);
    }

    /**
     * @param array<int, array<string, mixed>> $rules rcube_sieve_script::$content
     *
     * @return list<array{origem: string, filtro: string, destino: string, modo: string, ligado: bool}>
     */
    public static function rows_from_rules(array $rules): array
    {
        $rules = array_values($rules);
        $vacation = self::vacation_index($rules);
        $forward = self::forward_index($rules);
        $rows = [];

        foreach ($rules as $idx => $rule) {
            $actions = is_array($rule['actions'] ?? null) ? $rule['actions'] : [];
            $keeps = false;
            $targets = [];
            foreach ($actions as $action) {
                $type = (string) ($action['type'] ?? '');
                if ($type === 'keep' || $type === 'fileinto') {
                    $keeps = true;
                } elseif ($type === 'redirect' && is_string($action['target'] ?? null) && trim($action['target']) !== '') {
                    $targets[] = $action;
                }
            }
            if (!$targets) {
                continue;
            }

            if ($idx === $vacation) {
                $origem = 'resposta';
            } elseif ($idx === $forward) {
                $origem = 'encaminhar';
            } else {
                $origem = 'filtro';
            }

            foreach ($targets as $action) {
                $rows[] = [
                    'origem' => $origem,
                    'filtro' => (string) ($rule['name'] ?? ''),
                    'destino' => trim((string) $action['target']),
                    'modo' => (!empty($action['copy']) || $keeps) ? 'copia' : 'redireciona',
                    'ligado' => empty($rule['disabled']),
                ];
            }
        }

        return $rows;
    }

    /**
     * The rule the "Out of Office" screen edits: the first one whose first action is "vacation"
     * (rcube_sieve_vacation::vacation_rule()), or null.
     *
     * @param list<array<string, mixed>> $rules
     */
    public static function vacation_index(array $rules): ?int
    {
        foreach ($rules as $idx => $rule) {
            if (($rule['actions'][0]['type'] ?? '') === 'vacation') {
                return $idx;
            }
        }

        return null;
    }

    /**
     * The rule the "Forward" screen edits (rcube_sieve_forward::forward_rule()): the first rule whose
     * first action is "redirect", that runs for every message ("true", not negated) and that has only
     * keep, stop, discard and one redirect, with nothing after a stop. Or null.
     *
     * @param list<array<string, mixed>> $rules
     */
    public static function forward_index(array $rules): ?int
    {
        foreach ($rules as $idx => $rule) {
            $actions = is_array($rule['actions'] ?? null) ? $rule['actions'] : [];
            if (($actions[0]['type'] ?? '') !== 'redirect') {
                continue;
            }

            $ignore = false;
            $target = null;
            $stop = false;
            foreach ($actions as $action) {
                if ($stop) {
                    $ignore = true;
                }
                $type = $action['type'] ?? '';
                if ($type === 'stop') {
                    $stop = true;
                } elseif ($type === 'redirect') {
                    if (!empty($target)) {
                        $ignore = true;
                    } else {
                        $target = $action['target'] ?? null;
                    }
                } elseif ($type !== 'keep' && $type !== 'discard') {
                    $ignore = true;
                }
            }

            $tests = is_array($rule['tests'] ?? null) ? $rule['tests'] : [];
            if (count($tests) != 1 || ($tests[0]['test'] ?? '') !== 'true' || ($tests[0]['not'] ?? null) != null) {
                $ignore = true;
            }

            if (!$ignore) {
                return $idx;
            }
        }

        return null;
    }
}
