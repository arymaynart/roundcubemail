<?php

use PHPUnit\Framework\TestCase;

/**
 * mARTdesign: politicas_webmail_sieve (pure functions: Sieve scan and address check)
 */
class PoliticasWebmailSieveTest extends TestCase
{
    public function testScanFindsRedirectsWithAndWithoutCopy(): void
    {
        $s = "require [\"copy\",\"fileinto\"];\n# rule:[Encaminhar]\nif true\n{\n\tredirect :copy \"Fulano@Gmail.com\";\n}\n"
            . "if header :contains \"subject\" \"x\" { redirect \"chefe@empresa.com.br\"; stop; }\n";
        $r = politicas_webmail_sieve::scan($s);
        $this->assertFalse($r['unparsable']);
        $this->assertSame(['Fulano@Gmail.com', 'chefe@empresa.com.br'], $r['redirects']);
        $this->assertSame([], $r['includes']);
    }

    public function testScanIgnoresCommentsAndStrings(): void
    {
        $s = "# redirect \"a@fora.com\";\n/* redirect \"b@fora.com\"; */\n"
            . "if header :contains \"subject\" \"redirect \\\"c@fora.com\\\";\" { fileinto \"INBOX.x\"; }\n"
            . "vacation :subject \"redirect\" text:\nredirect \"d@fora.com\";\n..ponto\n.\n;\n";
        $r = politicas_webmail_sieve::scan($s);
        $this->assertFalse($r['unparsable']);
        $this->assertSame([], $r['redirects']);
    }

    public function testScanTakesTheLastArgumentAsAddress(): void
    {
        $r = politicas_webmail_sieve::scan("redirect :notify \"success\" :copy \"x@empresa.com.br\";");
        $this->assertSame(['x@empresa.com.br'], $r['redirects']);
        $r = politicas_webmail_sieve::scan("REDIRECT \"Y@Empresa.com.br\";");
        $this->assertSame(['Y@Empresa.com.br'], $r['redirects']);
    }

    public function testScanFindsIncludes(): void
    {
        $r = politicas_webmail_sieve::scan("require \"include\";\ninclude :personal \"antigo\";\ninclude :global \"geral\";\ninclude \"outro\";");
        $this->assertFalse($r['unparsable']);
        $this->assertSame([
            ['name' => 'antigo', 'global' => false],
            ['name' => 'geral', 'global' => true],
            ['name' => 'outro', 'global' => false],
        ], $r['includes']);
    }

    public function testScanSkipsDisabledRules(): void
    {
        // how Roundcube writes a disabled rule (rcube_sieve_script::as_text)
        $s = "require [\"copy\"];\r\n# rule:[Gmail]\r\nif false # true\r\n{\r\n\tredirect :copy \"Doc@gmail.com\";\r\n}\r\n";
        $r = politicas_webmail_sieve::scan($s);
        $this->assertFalse($r['unparsable']);
        $this->assertSame([], $r['redirects']);

        // nested blocks inside the disabled one are skipped too; what comes after is checked
        $r = politicas_webmail_sieve::scan("if FALSE { if true { redirect \"a@x.com\"; } } redirect \"b@y.com\";");
        $this->assertSame(['b@y.com'], $r['redirects']);

        // "else" after a disabled block runs: checked
        $r = politicas_webmail_sieve::scan("if false { redirect \"a@x.com\"; } elsif false { redirect \"b@x.com\"; } else { redirect \"c@y.com\"; }");
        $this->assertSame(['c@y.com'], $r['redirects']);

        // "false" inside a test list is not a disabled rule
        $r = politicas_webmail_sieve::scan("if anyof (false, true) { redirect \"a@x.com\"; }");
        $this->assertSame(['a@x.com'], $r['redirects']);
    }

    public function testScanFindsReport(): void
    {
        $r = politicas_webmail_sieve::scan("require \"vnd.dovecot.report\"; report :headers_only \"abuse\" \"veja\" \"x@gmail.com\";");
        $this->assertSame(['x@gmail.com'], $r['redirects']);
    }

    public function testScanStatements(): void
    {
        // the whole top-level statement of each redirect; comments do not count
        $a = politicas_webmail_sieve::scan("# rule:[A]\nif header :is \"to\" \"x\" { redirect \"a@gmail.com\"; }\nredirect \"b@gmail.com\";");
        $b = politicas_webmail_sieve::scan("# rule:[Outro nome]\r\nif header :is \"to\" \"x\"\r\n{\r\n\tredirect \"a@gmail.com\";\r\n}\r\nredirect \"b@gmail.com\";");
        $this->assertCount(2, $a['statements']);
        $this->assertSame($a['statements'], $b['statements']);
        $this->assertNotSame($a['statements'][0], $a['statements'][1]);

        // an if chain is one statement
        $c = politicas_webmail_sieve::scan("if true { keep; } elsif true { redirect \"a@gmail.com\"; } else { redirect \"b@gmail.com\"; }");
        $this->assertSame($c['statements'][0], $c['statements'][1]);

        // a changed condition is another statement
        $d = politicas_webmail_sieve::scan("if header :is \"to\" \"y\" { redirect \"a@gmail.com\"; }");
        $this->assertNotSame($a['statements'][0], $d['statements'][0]);
    }

    public function testScanRefusesUnbalancedBraces(): void
    {
        $this->assertTrue(politicas_webmail_sieve::scan("if true { keep;")['unparsable']);
        $this->assertTrue(politicas_webmail_sieve::scan("keep; }")['unparsable']);
        $this->assertTrue(politicas_webmail_sieve::scan("if false { redirect \"a@x.com\";")['unparsable']);
    }

    public function testScanRefusesWhatItCannotRead(): void
    {
        $this->assertTrue(politicas_webmail_sieve::scan("redirect \"a@b.com")['unparsable']);
        $this->assertTrue(politicas_webmail_sieve::scan("/* sem fim\nredirect \"a@fora.com\";")['unparsable']);
        $this->assertTrue(politicas_webmail_sieve::scan("redirect [\"a@b.com\", \"c@d.com\"];")['unparsable']);
        $this->assertTrue(politicas_webmail_sieve::scan("redirect;")['unparsable']);
        $this->assertTrue(politicas_webmail_sieve::scan("if true { redirect \"a@b.com\" }")['unparsable']);
        $this->assertTrue(politicas_webmail_sieve::scan("redirect \"a@b.com\"")['unparsable']);
        $this->assertTrue(politicas_webmail_sieve::scan("redirect «a@b.com»;")['unparsable']);
        $this->assertTrue(politicas_webmail_sieve::scan("vacation text:\nsem ponto final\n")['unparsable']);
    }

    public function testScanAcceptsEmptyAndPlainScripts(): void
    {
        $this->assertFalse(politicas_webmail_sieve::scan('')['unparsable']);
        $this->assertFalse(politicas_webmail_sieve::scan("/* empty script */")['unparsable']);
        $r = politicas_webmail_sieve::scan("require [\"fileinto\",\"vacation\"];\nif header :contains \"X-Spam-Flag\" \"YES\" { fileinto \"Junk\"; stop; }\n"
            . "vacation :days 1 :subject \"Férias\" \"Estou fora até segunda.\";\n");
        $this->assertFalse($r['unparsable']);
        $this->assertSame([], $r['redirects']);
    }

    public function testAddressAllowed(): void
    {
        $d = ['empresa.com.br', 'grupo.com.br'];
        $this->assertTrue(politicas_webmail_sieve::address_allowed('vendas@empresa.com.br', $d));
        $this->assertTrue(politicas_webmail_sieve::address_allowed(' Vendas@EMPRESA.com.br ', $d));
        $this->assertTrue(politicas_webmail_sieve::address_allowed('x@grupo.com.br', $d));

        $this->assertFalse(politicas_webmail_sieve::address_allowed('fulano@gmail.com', $d));
        $this->assertFalse(politicas_webmail_sieve::address_allowed('x@sub.empresa.com.br', $d));
        $this->assertFalse(politicas_webmail_sieve::address_allowed('x@empresa.com.br.fora.com', $d));
        $this->assertFalse(politicas_webmail_sieve::address_allowed('${endereco}', $d));
        $this->assertFalse(politicas_webmail_sieve::address_allowed('x@${dominio}', $d));
        $this->assertFalse(politicas_webmail_sieve::address_allowed('a@empresa.com.br@gmail.com', $d));
        $this->assertFalse(politicas_webmail_sieve::address_allowed('Nome <a@empresa.com.br>', $d));
        $this->assertFalse(politicas_webmail_sieve::address_allowed('a@empresa.com.br, b@gmail.com', $d));
        $this->assertFalse(politicas_webmail_sieve::address_allowed('empresa.com.br', $d));
        $this->assertFalse(politicas_webmail_sieve::address_allowed('', $d));
        $this->assertFalse(politicas_webmail_sieve::address_allowed('a@empresa.com.br', []));
    }

    public function testPanelRedirect(): void
    {
        // the mailbox itself in goto: the message stays in it (no panel redirect)
        $this->assertSame([], politicas_webmail_sieve::panel_redirect('ana@d.com.br', 'ana@d.com.br,financeiro@d.com.br'));
        $this->assertSame([], politicas_webmail_sieve::panel_redirect('Ana@D.com.br', ' ANA@d.com.br , x@y.com'));
        $this->assertSame([], politicas_webmail_sieve::panel_redirect('ana@d.com.br', 'ana@d.com.br'));
        $this->assertSame([], politicas_webmail_sieve::panel_redirect('ana@d.com.br', ''));
        // without it: the destinations
        $this->assertSame(['comercial@d.com.br', 'x@y.com'], politicas_webmail_sieve::panel_redirect('carla@d.com.br', 'comercial@d.com.br, x@y.com'));
        // the panel's vacation alias is not a destination
        $this->assertSame(['x@y.com'], politicas_webmail_sieve::panel_redirect('a@d.com.br', 'a#d.com.br@autoreply.d.com.br,x@y.com'));
        $this->assertSame([], politicas_webmail_sieve::panel_redirect('a@d.com.br', 'a#d.com.br@autoreply.d.com.br,a@d.com.br'));
    }
}
