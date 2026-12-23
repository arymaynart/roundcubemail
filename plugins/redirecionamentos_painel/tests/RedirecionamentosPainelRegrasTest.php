<?php

use PHPUnit\Framework\TestCase;

/**
 * mARTdesign: redirecionamentos_painel_regras (the redirects of a Sieve script, as the panel lists them)
 */
class RedirecionamentosPainelRegrasTest extends TestCase
{
    private const FORWARD_COPY = "require [\"copy\"];\n# rule:[Encaminhar]\nif true\n{\n\tredirect :copy \"Bruno.Lima@gmail.com\";\n}\n";

    public function testEmptyScriptHasNoRows(): void
    {
        $this->assertSame([], redirecionamentos_painel_regras::rows(''));
        $this->assertSame([], redirecionamentos_painel_regras::rows("/* empty script */\n"));
    }

    public function testForwardScreenRuleWithCopy(): void
    {
        $rows = redirecionamentos_painel_regras::rows(self::FORWARD_COPY);
        $this->assertSame([['origem' => 'encaminhar', 'filtro' => 'Encaminhar', 'destino' => 'Bruno.Lima@gmail.com', 'modo' => 'copia', 'ligado' => true]], $rows);
    }

    public function testForwardScreenRuleWithoutCopyRedirects(): void
    {
        $s = "# rule:[Encaminhar]\nif true\n{\n\tredirect \"a@fora.com\";\n}\n";
        $rows = redirecionamentos_painel_regras::rows($s);
        $this->assertSame('encaminhar', $rows[0]['origem']);
        $this->assertSame('redireciona', $rows[0]['modo']);
    }

    public function testForwardWithKeepIsACopy(): void
    {
        $s = "# rule:[Encaminhar]\nif true\n{\n\tredirect \"a@fora.com\";\n\tkeep;\n}\n";
        $rows = redirecionamentos_painel_regras::rows($s);
        $this->assertSame('encaminhar', $rows[0]['origem']);
        $this->assertSame('copia', $rows[0]['modo']);
    }

    public function testConditionalFilterIsAFilter(): void
    {
        $s = "require [\"copy\"];\n# rule:[Notas fiscais]\nif header :contains \"subject\" \"nota\"\n{\n\tredirect :copy \"contabilidade@escritorio.com.br\";\n}\n"
            . "# rule:[Tudo]\nif true\n{\n\tredirect \"chefe@empresa.com.br\";\n}\n";
        $rows = redirecionamentos_painel_regras::rows($s);
        $this->assertCount(2, $rows);
        $this->assertSame(['filtro', 'Notas fiscais', 'copia'], [$rows[0]['origem'], $rows[0]['filtro'], $rows[0]['modo']]);
        // the first simple "true" redirect rule is the one the Forward screen shows
        $this->assertSame(['encaminhar', 'redireciona'], [$rows[1]['origem'], $rows[1]['modo']]);
    }

    public function testOnlyTheFirstSimpleRuleIsTheForwardScreen(): void
    {
        $s = "# rule:[A]\nif true\n{\n\tredirect \"a@x.com\";\n}\n# rule:[B]\nif true\n{\n\tredirect \"b@x.com\";\n}\n";
        $rows = redirecionamentos_painel_regras::rows($s);
        $this->assertSame(['encaminhar', 'filtro'], [$rows[0]['origem'], $rows[1]['origem']]);
        $this->assertSame('B', $rows[1]['filtro']);
    }

    public function testForwardScreenSkipsRulesItCannotShow(): void
    {
        // two targets: the Forward screen ignores this rule, and so it is a filter
        $s = "# rule:[Dois]\nif true\n{\n\tredirect \"a@x.com\";\n\tredirect \"b@x.com\";\n}\n";
        $rows = redirecionamentos_painel_regras::rows($s);
        $this->assertCount(2, $rows);
        $this->assertSame(['filtro', 'filtro'], [$rows[0]['origem'], $rows[1]['origem']]);
        $this->assertSame(['a@x.com', 'b@x.com'], [$rows[0]['destino'], $rows[1]['destino']]);
    }

    public function testDisabledRuleIsOff(): void
    {
        $s = "# rule:[Cópia antiga]\nif false # header :contains \"from\" \"x\"\n{\n\tredirect \"diego@hotmail.com\";\n}\n";
        $rows = redirecionamentos_painel_regras::rows($s);
        $this->assertSame([['origem' => 'filtro', 'filtro' => 'Cópia antiga', 'destino' => 'diego@hotmail.com', 'modo' => 'redireciona', 'ligado' => false]], $rows);
    }

    public function testVacationWithRedirectIsTheOutOfOfficeReply(): void
    {
        $s = "require [\"vacation\",\"copy\"];\n# rule:[Fora do Escritório]\nif true\n{\n\tvacation :days 1 :subject \"Férias\" \"Volto logo\";\n\tredirect :copy \"recepcao@empresa.com.br\";\n}\n";
        $rows = redirecionamentos_painel_regras::rows($s);
        $this->assertSame([['origem' => 'resposta', 'filtro' => 'Fora do Escritório', 'destino' => 'recepcao@empresa.com.br', 'modo' => 'copia', 'ligado' => true]], $rows);
    }

    public function testVacationWithoutRedirectHasNoRow(): void
    {
        $s = "require [\"vacation\"];\n# rule:[Fora do Escritório]\nif true\n{\n\tvacation :days 1 :subject \"Férias\" \"Volto logo\";\n}\n";
        $this->assertSame([], redirecionamentos_painel_regras::rows($s));
    }

    public function testFileintoKeepsACopy(): void
    {
        $s = "require [\"fileinto\"];\n# rule:[Pasta e chefe]\nif header :contains \"from\" \"cliente\"\n{\n\tfileinto \"INBOX.Clientes\";\n\tredirect \"chefe@empresa.com.br\";\n}\n";
        $rows = redirecionamentos_painel_regras::rows($s);
        $this->assertSame('copia', $rows[0]['modo']);
    }

    public function testRulesWithoutRedirectAreLeftOut(): void
    {
        $s = "require [\"fileinto\"];\n# rule:[Pasta]\nif header :contains \"from\" \"x\"\n{\n\tfileinto \"INBOX.X\";\n}\n" . self::FORWARD_COPY;
        $rows = redirecionamentos_painel_regras::rows($s);
        $this->assertCount(1, $rows);
        $this->assertSame('encaminhar', $rows[0]['origem']);
    }

    public function testTopLevelRedirectIsAFilterWithoutName(): void
    {
        $rows = redirecionamentos_painel_regras::rows("redirect \"a@x.com\";\n");
        $this->assertSame([['origem' => 'filtro', 'filtro' => '', 'destino' => 'a@x.com', 'modo' => 'redireciona', 'ligado' => true]], $rows);
    }
}
