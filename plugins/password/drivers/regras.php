<?php

/**
 * mARTdesign: password strength by explicit rules, the same policy as the PostfixAdmin panel.
 *
 * The four rules (the length comes from the core option password_minimum_length):
 *  - at least password_minimum_length characters (default 8);
 *  - at least password_rules_min_upper upper-case letters (default 2);
 *  - at least password_rules_min_digits digits (default 2);
 *  - at least password_rules_min_symbols symbols (default 2): anything that is not a letter
 *    (with or without accent), a digit or a space.
 *
 * check_strength() returns how many of the four rules are met (0 to 4), so
 * password_minimum_score = 4 requires all of them.
 *
 * Config: $config['password_strength_driver'] = 'regras'; $config['password_minimum_score'] = 4;
 */
class rcube_regras_password
{
    /** Order of the rules (the same order the strength bar and the PostfixAdmin panel use). */
    public const RULES = ['length', 'upper', 'digits', 'symbols'];

    /**
     * How many characters of each kind the password has.
     *
     * @param string $passwd
     *
     * @return array<string,int>
     */
    public static function counts($passwd)
    {
        $passwd = (string) $passwd;

        return [
            'length' => mb_strlen($passwd, 'UTF-8'),
            'upper' => (int) preg_match_all('/\p{Lu}/u', $passwd),
            'digits' => (int) preg_match_all('/\p{Nd}/u', $passwd),
            'symbols' => (int) preg_match_all('/[^\p{L}\p{N}\s]/u', $passwd),
        ];
    }

    /**
     * The minimum of each rule, from the configuration.
     *
     * @return array<string,int>
     */
    public static function minimums()
    {
        $config = rcmail::get_instance()->config;

        return [
            'length' => max(0, (int) $config->get('password_minimum_length', 8)),
            'upper' => max(0, (int) $config->get('password_rules_min_upper', 2)),
            'digits' => max(0, (int) $config->get('password_rules_min_digits', 2)),
            'symbols' => max(0, (int) $config->get('password_rules_min_symbols', 2)),
        ];
    }

    /**
     * Rule texts shown under the form (the length rule is already shown by the core).
     *
     * @return array<string>
     */
    public function strength_rules()
    {
        $rcmail = rcmail::get_instance();
        $min = self::minimums();

        return [
            $rcmail->gettext(['name' => 'password.regras_maiusculas', 'vars' => ['n' => $min['upper']]]),
            $rcmail->gettext(['name' => 'password.regras_numeros', 'vars' => ['n' => $min['digits']]]),
            $rcmail->gettext(['name' => 'password.regras_simbolos', 'vars' => ['n' => $min['symbols']]]),
        ];
    }

    /**
     * @param string $passwd
     *
     * @return array{0:int,1:string} Number of rules met (0 to 4) and what is missing
     */
    public function check_strength($passwd)
    {
        $rcmail = rcmail::get_instance();
        $min = self::minimums();
        $got = self::counts($passwd);
        $met = 0;
        $missing = [];

        foreach (self::RULES as $rule) {
            if ($got[$rule] >= $min[$rule]) {
                $met++;
            } else {
                $missing[] = $rcmail->gettext(['name' => 'password.regras_falta_' . $rule, 'vars' => ['n' => $min[$rule]]]);
            }
        }

        $reason = '';
        if ($missing) {
            // "a, b e c": o último item vem depois do "e"
            $last = array_pop($missing);
            $list = $missing ? implode(', ', $missing) . ' ' . $rcmail->gettext('password.regras_e') . ' ' . $last : $last;
            $reason = $rcmail->gettext('password.regras_falta') . ' ' . $list . '.';
        }

        return [$met, $reason];
    }
}
