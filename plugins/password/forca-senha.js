/**
 * Barrinha de força da senha (mARTdesign): o mesmo arquivo no Roundcube e no PostfixAdmin.
 *
 * Regras (as mesmas que o servidor confere): um mínimo de caracteres, de letras maiúsculas,
 * de números e de símbolos (símbolo é o que não é letra, com ou sem acento, número nem espaço).
 * A barrinha cresce e muda de cor conforme as regras são cumpridas: vermelho (nenhuma),
 * laranja (1), amarelo (2), lima (3) e verde (as 4). A lista embaixo marca cada regra (a marca é
 * desenhada no CSS, sem depender de fonte), e o leitor de tela ouve "cumprido"/"falta" em cada item.
 *
 * O servidor desenha a marcação; este script só a atualiza:
 *   <div class="forca-senha" data-forca-para="ID_DO_CAMPO" data-forca-min="8,2,2,2"
 *        data-forca-estado="Requisitos cumpridos: %n de 4"
 *        data-forca-ok="cumprido:" data-forca-falta="falta:"
 *        data-forca-incompleta="A senha ainda não cumpre todos os requisitos. Falta:">  (opcional)
 *     <div class="forca-senha__trilho" aria-hidden="true"><div class="forca-senha__barra"></div></div>
 *     <ul class="forca-senha__regras"><li data-regra="length">...</li> ... </ul>
 *     <span class="forca-senha__estado" aria-live="polite"></span>
 *   </div>
 * O data-forca-incompleta é o aviso falado quando o envio é barrado; o Roundcube não usa, porque
 * lá quem avisa é o diálogo do próprio webmail.
 */
(function () {
    'use strict';

    var REGRAS = ['length', 'upper', 'digits', 'symbols'];
    var NIVEIS = ['vermelho', 'laranja', 'amarelo', 'lima', 'verde'];

    function contar(s) {
        s = String(s || '');
        return {
            length: Array.from(s).length,
            upper: (s.match(/\p{Lu}/gu) || []).length,
            digits: (s.match(/\p{Nd}/gu) || []).length,
            symbols: (s.match(/[^\p{L}\p{N}\s]/gu) || []).length
        };
    }

    function avaliar(s, min) {
        var c = contar(s), ok = {}, cumpridas = 0;
        REGRAS.forEach(function (r) {
            ok[r] = c[r] >= (min[r] || 0);
            if (ok[r]) {
                cumpridas++;
            }
        });
        return { cumpridas: cumpridas, ok: ok, total: REGRAS.length };
    }

    function minimos(caixa) {
        var v = (caixa.getAttribute('data-forca-min') || '8,2,2,2').split(','), m = {};
        REGRAS.forEach(function (r, i) {
            m[r] = parseInt(v[i], 10) || 0;
        });
        return m;
    }

    function caixaDe(campo) {
        return campo && campo.id ? document.querySelector('.forca-senha[data-forca-para="' + campo.id + '"]') : null;
    }

    // só regrava quando muda: a região viva não repete o mesmo texto a cada tecla
    function escrever(el, texto) {
        if (el && el.textContent !== texto) {
            el.textContent = texto;
        }
    }

    // true se o campo está vazio (quem decide se é obrigatório é o servidor) ou cumpre as 4 regras;
    // senão destaca o que falta, marca o campo como inválido e avisa o leitor de tela
    function segura(campo) {
        if (typeof campo === 'string') {
            campo = document.getElementById(campo);
        }
        var caixa = caixaDe(campo);
        if (!campo || !caixa || campo.value === '') {
            return true;
        }
        var a = avaliar(campo.value, minimos(caixa));
        if (a.cumpridas === a.total) {
            return true;
        }

        caixa.classList.add('forca-senha--alerta');
        campo.setAttribute('aria-invalid', 'true');

        var aviso = caixa.getAttribute('data-forca-incompleta'),
            estado = caixa.querySelector('.forca-senha__estado');
        if (aviso && estado) {
            var faltam = [], itens = caixa.querySelectorAll('[data-regra]'), i;
            for (i = 0; i < itens.length; i++) {
                if (!a.ok[itens[i].getAttribute('data-regra')]) {
                    var t = itens[i].getAttribute('data-texto') || itens[i].textContent;
                    faltam.push(t.charAt(0).toLowerCase() + t.slice(1));
                }
            }
            // esvazia antes, para o aviso ser falado de novo mesmo quando se repete
            estado.textContent = '';
            setTimeout(function () {
                estado.textContent = aviso + ' ' + faltam.join(', ') + '.';
            }, 60);
        }
        return false;
    }

    function ligar(caixa) {
        var campo = document.getElementById(caixa.getAttribute('data-forca-para'));
        if (!campo || caixa.getAttribute('data-forca-ligada')) {
            return;
        }
        caixa.setAttribute('data-forca-ligada', '1');

        var min = minimos(caixa),
            barra = caixa.querySelector('.forca-senha__barra'),
            estado = caixa.querySelector('.forca-senha__estado'),
            lista = caixa.querySelector('.forca-senha__regras'),
            itens = caixa.querySelectorAll('[data-regra]'),
            modelo = caixa.getAttribute('data-forca-estado') || '%n / 4',
            txtOk = caixa.getAttribute('data-forca-ok') || '',
            txtFalta = caixa.getAttribute('data-forca-falta') || '',
            i;

        // o campo aponta para a lista: o leitor de tela lê os requisitos junto com o campo
        if (lista) {
            if (!lista.id) {
                lista.id = campo.id + '-regras';
            }
            var desc = (campo.getAttribute('aria-describedby') || '').split(/\s+/).filter(Boolean);
            if (desc.indexOf(lista.id) < 0) {
                desc.push(lista.id);
                campo.setAttribute('aria-describedby', desc.join(' '));
            }
        }

        // cada item guarda o próprio texto e ganha um "cumprido:"/"falta:" só para o leitor de tela
        for (i = 0; i < itens.length; i++) {
            itens[i].setAttribute('data-texto', itens[i].textContent.trim());
            if (txtOk || txtFalta) {
                var sr = document.createElement('span');
                sr.className = 'forca-senha__sr';
                itens[i].insertBefore(sr, itens[i].firstChild);
            }
        }

        caixa.classList.add('forca-senha--ativa');

        function atualizar() {
            var s = campo.value, vazio = s === '', a = avaliar(s, min), j;

            NIVEIS.forEach(function (n) {
                caixa.classList.remove('forca-senha--' + n);
            });
            caixa.classList.toggle('forca-senha--vazia', vazio);
            if (!vazio) {
                caixa.classList.add('forca-senha--' + NIVEIS[a.cumpridas]);
            }
            if (vazio || a.cumpridas === a.total) {
                caixa.classList.remove('forca-senha--alerta');
                campo.removeAttribute('aria-invalid');
            }
            if (barra) {
                barra.style.width = vazio ? '0' : ((a.cumpridas + 1) * 20) + '%';
            }
            for (j = 0; j < itens.length; j++) {
                var ok = !vazio && !!a.ok[itens[j].getAttribute('data-regra')];
                itens[j].classList.toggle('forca-senha__regra--ok', ok);
                escrever(itens[j].querySelector('.forca-senha__sr'), (ok ? txtOk : txtFalta) + ' ');
            }
            caixa.setAttribute('data-forca-cumpridas', vazio ? '' : String(a.cumpridas));
            escrever(estado, vazio ? '' : modelo.replace('%n', String(a.cumpridas)));
        }

        campo.addEventListener('input', atualizar);
        // formulário enviado pelo botão (PostfixAdmin): não envia senha incompleta
        if (campo.form) {
            campo.form.addEventListener('submit', function (e) {
                if (!segura(campo)) {
                    e.preventDefault();
                    campo.focus();
                }
            });
        }
        atualizar();
    }

    function ligarTodas(raiz) {
        var caixas = (raiz || document).querySelectorAll('.forca-senha[data-forca-para]'), i;
        for (i = 0; i < caixas.length; i++) {
            ligar(caixas[i]);
        }
    }

    window.ForcaSenha = { contar: contar, avaliar: avaliar, segura: segura, ligarTodas: ligarTodas };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function () {
            ligarTodas();
        });
    } else {
        ligarTodas();
    }
}());
