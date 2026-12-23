<?php

/**
 * Sieve script checks for the politicas_webmail plugin (mARTdesign)
 *
 * Pure functions, without Roundcube, so that they can be tested on their own:
 * - scan(): finds every "redirect" and "report" (vnd.dovecot.report; the target address) and
 *   every "include" (the script name) in a Sieve script (RFC 5228 lexical rules: # and bracketed
 *   comments, quoted strings with backslash escapes, multi-line "text:" strings). The body of
 *   "if false { ... }" (how Roundcube writes a disabled rule) never runs and is skipped; an
 *   "else" after it is checked as usual. Each target comes with the text of the whole top-level
 *   statement it belongs to (its tokens), so that the caller can accept a statement that was
 *   already saved, unchanged. A script that cannot be read safely (unterminated string or
 *   comment, unbalanced braces, unknown character outside strings, a redirect with a string list
 *   or without a target) is reported as unparsable, and the caller refuses it.
 * - address_allowed(): whether an address is a literal mailbox address in one of the allowed
 *   domains. Anything built at run time ("${...}" variables and encoded characters) is refused.
 * - panel_redirect(): the destinations of the panel's redirect without a copy, from the mailbox's
 *   own alias (alias.goto of PostfixAdmin), or none when the panel keeps the message in the mailbox.
 *
 * @license GNU GPLv3+
 */
class politicas_webmail_sieve
{
    /**
     * @return array{unparsable: bool, redirects: string[], statements: string[], includes: array<int, array{name: string, global: bool}>}
     *               statements[k] is the whole top-level statement of redirects[k]
     */
    public static function scan(string $script): array
    {
        $none = ['unparsable' => true, 'redirects' => [], 'statements' => [], 'includes' => []];
        $tokens = self::tokens($script);
        if ($tokens === null) {
            return $none;
        }
        $n = count($tokens);

        // top-level statements: a command ends at its ";", an "if" chain at the "}" that is not
        // followed by "elsif" or "else"; $statement[k] is the statement of token k
        $statement = [];
        $texts = [];
        $s = 0;
        $depth = 0;
        for ($k = 0; $k < $n; $k++) {
            $statement[$k] = $s;
            $texts[$s] = ($texts[$s] ?? '') . serialize($tokens[$k]); // byte-exact, also for invalid UTF-8
            $type = $tokens[$k][0];
            if ($type === '{') {
                $depth++;
            } elseif ($type === '}') {
                $depth--;
                if ($depth < 0) {
                    return $none;
                }
                $next = $tokens[$k + 1] ?? null;
                if ($depth === 0 && !($next && $next[0] === 'id' && in_array(strtolower($next[1]), ['elsif', 'else'], true))) {
                    $s++;
                }
            } elseif ($type === ';' && $depth === 0) {
                $s++;
            }
        }
        if ($depth !== 0) {
            return $none;
        }

        $redirects = [];
        $statements = [];
        $includes = [];

        for ($i = 0; $i < $n; $i++) {
            if ($tokens[$i][0] !== 'id') {
                continue;
            }
            $command = strtolower($tokens[$i][1]);

            // "if false { ... }" (a rule disabled in Roundcube) never runs: skip its block
            if (($command === 'if' || $command === 'elsif')
                && ($tokens[$i + 1][0] ?? '') === 'id' && strtolower($tokens[$i + 1][1]) === 'false'
                && ($tokens[$i + 2][0] ?? '') === '{'
            ) {
                $open = 0;
                for ($j = $i + 2; $j < $n; $j++) {
                    if ($tokens[$j][0] === '{') {
                        $open++;
                    } elseif ($tokens[$j][0] === '}' && --$open === 0) {
                        break;
                    }
                }
                $i = $j;
                continue;
            }

            if ($command !== 'redirect' && $command !== 'report' && $command !== 'include') {
                continue;
            }

            // the arguments, up to the ";" that ends the command
            $strings = [];
            $tags = [];
            $list = false;
            for ($j = $i + 1; $j < $n && $tokens[$j][0] !== ';'; $j++) {
                $type = $tokens[$j][0];
                if ($type === 'str') {
                    $strings[] = $tokens[$j][1];
                } elseif ($type === 'tag') {
                    $tags[] = strtolower($tokens[$j][1]);
                } elseif ($type === '[') {
                    $list = true;
                } elseif ($type === '{' || $type === '}') {
                    return $none; // a command without its ";"
                }
            }
            if ($j >= $n || $list || count($strings) === 0) {
                return $none;
            }

            // the address (or the script name) is the last argument; the strings before it
            // belong to tags such as :notify or :by (and, for "report", to the feedback type
            // and the message)
            $last = (string) end($strings);
            if ($command === 'include') {
                $includes[] = ['name' => $last, 'global' => in_array('global', $tags, true)];
            } else {
                $redirects[] = $last;
                $statements[] = $texts[$statement[$i]];
            }
            $i = $j;
        }

        return ['unparsable' => false, 'redirects' => $redirects, 'statements' => $statements, 'includes' => $includes];
    }

    /**
     * Whether $address is a literal address (no "${", no spaces, no "<>", one "@") whose domain,
     * in lower case and in ASCII (IDNA), is one of $domains (lower case, ASCII).
     *
     * @param string[] $domains
     */
    public static function address_allowed(string $address, array $domains): bool
    {
        $address = trim($address);
        if ($address === '' || strpos($address, '${') !== false || substr_count($address, '@') !== 1) {
            return false;
        }
        if (preg_match('/[\s<>"(),;:\[\]\\\\]/', $address)) {
            return false;
        }

        [$local, $domain] = explode('@', $address);
        if ($local === '' || $domain === '') {
            return false;
        }

        $domain = strtolower($domain);
        if (preg_match('/[^\x20-\x7e]/', $domain)) {
            $ascii = function_exists('idn_to_ascii') ? idn_to_ascii($domain, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46) : false;
            if (!is_string($ascii) || $ascii === '') {
                return false;
            }
            $domain = strtolower($ascii);
        }
        if (!preg_match('/^(?!-)[a-z0-9-]{1,63}(?<!-)(\.(?!-)[a-z0-9-]{1,63}(?<!-))+$/', $domain)) {
            return false;
        }

        return in_array($domain, $domains, true);
    }

    /**
     * Sieve tokens as [type, value]: 'id', 'tag', 'str', 'num' and the punctuation itself.
     * Null when the script cannot be read safely.
     *
     * @return array<int, array{0: string, 1: string}>|null
     */
    private static function tokens(string $s): ?array
    {
        $tokens = [];
        $i = 0;
        $n = strlen($s);

        while ($i < $n) {
            $c = $s[$i];

            if ($c === ' ' || $c === "\t" || $c === "\r" || $c === "\n") {
                $i++;
                continue;
            }
            if ($c === '#') {
                $e = strpos($s, "\n", $i);
                $i = ($e === false) ? $n : $e + 1;
                continue;
            }
            if ($c === '/' && substr($s, $i, 2) === '/*') {
                $e = strpos($s, '*/', $i + 2);
                if ($e === false) {
                    return null;
                }
                $i = $e + 2;
                continue;
            }
            if ($c === '"') {
                $v = '';
                $i++;
                while (true) {
                    if ($i >= $n) {
                        return null;
                    }
                    $ch = $s[$i];
                    if ($ch === '\\') {
                        if ($i + 1 >= $n) {
                            return null;
                        }
                        $v .= $s[$i + 1];
                        $i += 2;
                        continue;
                    }
                    if ($ch === '"') {
                        $i++;
                        break;
                    }
                    $v .= $ch;
                    $i++;
                }
                $tokens[] = ['str', $v];
                continue;
            }
            // multi-line string: "text:" up to a line with a single "." (dot-stuffing undone)
            if (preg_match('/text:[ \t]*(#[^\n]*)?\r?\n/Ai', $s, $m, 0, $i)) {
                $i += strlen($m[0]);
                $v = '';
                while (true) {
                    if ($i >= $n) {
                        return null;
                    }
                    $e = strpos($s, "\n", $i);
                    $line = ($e === false) ? substr($s, $i) : substr($s, $i, $e - $i);
                    $i = ($e === false) ? $n : $e + 1;
                    $line = rtrim($line, "\r");
                    if ($line === '.') {
                        break;
                    }
                    if (strpos($line, '..') === 0) {
                        $line = substr($line, 1);
                    }
                    $v .= $line . "\n";
                }
                $tokens[] = ['str', $v];
                continue;
            }
            if ($c === ':' && preg_match('/:([A-Za-z_][A-Za-z0-9_]*)/A', $s, $m, 0, $i)) {
                $tokens[] = ['tag', $m[1]];
                $i += strlen($m[0]);
                continue;
            }
            if (preg_match('/[A-Za-z_][A-Za-z0-9_]*/A', $s, $m, 0, $i)) {
                $tokens[] = ['id', $m[0]];
                $i += strlen($m[0]);
                continue;
            }
            if (preg_match('/[0-9]+[KkMmGg]?/A', $s, $m, 0, $i)) {
                $tokens[] = ['num', $m[0]];
                $i += strlen($m[0]);
                continue;
            }
            if (strpos(';,()[]{}', $c) !== false) {
                $tokens[] = [$c, $c];
                $i++;
                continue;
            }

            return null; // a character that has no place outside a string
        }

        return $tokens;
    }

    /**
     * The destinations of the panel's redirect without a copy: alias.goto of the mailbox without the
     * mailbox itself (compared as AliasHandler does, exactly) and without the panel's vacation alias
     * ("user#domain@autoreply..."). Empty when the mailbox is in goto (the message stays in it) or
     * when there is nothing else.
     *
     * @return string[]
     */
    public static function panel_redirect(string $mailbox, string $goto): array
    {
        $mailbox = strtolower(trim($mailbox));
        $others = [];
        foreach (explode(',', $goto) as $address) {
            $address = trim($address);
            if ($address === '') {
                continue;
            }
            if (strtolower($address) === $mailbox) {
                return [];
            }
            if (preg_match('/^[^@]*#[^@]*@/', $address)) {
                continue;
            }
            $others[] = $address;
        }

        return $others;
    }
}
