/**
 * MartFlow / mARTdesign Runtime Skin Helpers for Roundcube 1.7.7
 *
 * 1. Keeps TinyMCE editor viewport display-only stylesheet synced with Creme (Light)
 *    and Carbono (Dark) modes — NEVER injects inline colors into sent email HTML.
 * 2. Handles Login screen Light/Dark switcher smoothly.
 * 3. Collapses hover-expandable left rail immediately after clicking theme/about.
 * 4. Shortens overly wide pt-BR "Agrupamento por assunto" toolbar label to "Agrupar".
 */
(function () {
	'use strict';

	var root = document.documentElement;

	// Display-only stylesheet injected into TinyMCE iframe <head> (never serialized into sent mail)
	var EDITOR_THEME_CSS = [
		'html, body, body.mce-content-body {',
		'  color-scheme: light;',
		'  background-color: #faf9f5 !important;',
		'  color: #1a1a1a !important;',
		'  caret-color: #1a1a1a !important;',
		'  font-family: Inter, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Arial, sans-serif;',
		'  padding: 16px 20px;',
		'  margin: 0;',
		'  line-height: 1.65;',
		'}',
		'html.dark-mode, html.dark-mode body, html.dark-mode body.mce-content-body {',
		'  color-scheme: dark;',
		'  background-color: #181818 !important;',
		'  color: #fcf9e0 !important;',
		'  caret-color: #fcf9e0 !important;',
		'}',
		'html.dark-mode body.mce-content-body ::selection {',
		'  background: rgba(245, 71, 31, 0.35);',
		'  color: #fcf9e0;',
		'}',
		'html.dark-mode body.mce-content-body a { color: #ff6a3d; }',
		'html.dark-mode body.mce-content-body blockquote {',
		'  border-left: 3px solid #f5471f;',
		'  color: #a09880;',
		'  background-color: #121212;',
		'}',
		'html.dark-mode body.mce-content-body [style*="color: #1a1a1a" i],',
		'html.dark-mode body.mce-content-body [style*="color:#1a1a1a" i],',
		'html.dark-mode body.mce-content-body [style*="color: rgb(26, 26, 26)" i],',
		'html.dark-mode body.mce-content-body [style*="color: #000" i],',
		'html.dark-mode body.mce-content-body [style*="color:#000" i],',
		'html.dark-mode body.mce-content-body [style*="color: rgb(0, 0, 0)" i],',
		'html.dark-mode body.mce-content-body [style*="color: #111" i],',
		'html.dark-mode body.mce-content-body [style*="color:#111" i],',
		'html.dark-mode body.mce-content-body [style*="color: #222" i],',
		'html.dark-mode body.mce-content-body [style*="color:#222" i],',
		'html.dark-mode body.mce-content-body [style*="color: #333" i],',
		'html.dark-mode body.mce-content-body [style*="color:#333" i],',
		'html.dark-mode body.mce-content-body [style*="color: black" i],',
		'html.dark-mode body.mce-content-body [style*="color:black" i] {',
		'  color: #fcf9e0 !important;',
		'}',
		'html.dark-mode body.mce-content-body [style*="color: #5a5040" i],',
		'html.dark-mode body.mce-content-body [style*="color:#5a5040" i],',
		'html.dark-mode body.mce-content-body [style*="color: rgb(90, 80, 64)" i] {',
		'  color: #d6d0be !important;',
		'}'
	].join('\n');

	function syncDocTheme(doc) {
		if (!doc || !doc.documentElement) {
			return;
		}
		var isDark = root.classList.contains('dark-mode');
		doc.documentElement.classList.toggle('dark-mode', isDark);
		doc.documentElement.setAttribute('data-theme', isDark ? 'carbono' : 'creme');
	}

	function syncEditorFrames() {
		var isDark = root.classList.contains('dark-mode');
		root.setAttribute('data-theme', isDark ? 'carbono' : 'creme');

		// 1. Sync via TinyMCE API (most reliable when multiple/recreated editors exist)
		if (window.tinymce && window.tinymce.editors) {
			for (var t = 0; t < window.tinymce.editors.length; t++) {
				try {
					var ed = window.tinymce.editors[t];
					if (ed && typeof ed.getDoc === 'function') {
						syncDocTheme(ed.getDoc());
					}
				} catch (e) {}
			}
		}

		// 2. Fallback DOM sweep for any TinyMCE editor iframe
		var frames = document.querySelectorAll('.tox-edit-area__iframe');
		for (var i = 0; i < frames.length; i++) {
			try {
				var doc = frames[i].contentDocument || (frames[i].contentWindow && frames[i].contentWindow.document);
				syncDocTheme(doc);
			} catch (e) {}
		}
	}

	// Hook TinyMCE BEFORE initialization so display-only CSS is injected even if embed.css is cached
	if (window.rcmail) {
		rcmail.addEventListener('editor-init', function (o) {
			if (!o || !o.config) {
				return;
			}

			var prevStyle = o.config.content_style || '';
			o.config.content_style = (prevStyle ? prevStyle + '\n' : '') + EDITOR_THEME_CSS;

			if (typeof o.config.content_css === 'string' && o.config.content_css.indexOf('v=22') === -1) {
				o.config.content_css += (o.config.content_css.indexOf('?') > -1 ? '&' : '?') + 'v=22';
			}

			var prevSetup = o.config.setup_callback;
			o.config.setup_callback = function (ed) {
				if (typeof prevSetup === 'function') {
					prevSetup(ed);
				}
				ed.on('init LoadContent', function () {
					try {
						syncDocTheme(ed.getDoc());
					} catch (e) {}
				});
			};
		});

		rcmail.addEventListener('editor-load', function (e) {
			try {
				if (e && e.ref && e.ref.editor && typeof e.ref.editor.getDoc === 'function') {
					syncDocTheme(e.ref.editor.getDoc());
				}
			} catch (err) {}
			syncEditorFrames();
			setTimeout(syncEditorFrames, 120);
		});
	}

	// Observe Light/Dark class toggles on <html>
	if (window.MutationObserver) {
		new MutationObserver(syncEditorFrames).observe(root, {
			attributes: true,
			attributeFilter: ['class']
		});

		// Catch dynamically mounted TinyMCE iframes (e.g. toggling Plain -> HTML mode)
		if (document.body) {
			new MutationObserver(function (mutations) {
				for (var m = 0; m < mutations.length; m++) {
					var nodes = mutations[m].addedNodes;
					for (var n = 0; n < nodes.length; n++) {
						var node = nodes[n];
						if (node && node.nodeType === 1) {
							if (node.classList && node.classList.contains('tox-edit-area__iframe')) {
								node.addEventListener('load', syncEditorFrames);
								syncEditorFrames();
							} else if (node.querySelector) {
								var ifr = node.querySelector('.tox-edit-area__iframe');
								if (ifr) {
									ifr.addEventListener('load', syncEditorFrames);
									syncEditorFrames();
								}
							}
						}
					}
				}
			}).observe(document.body, { childList: true, subtree: true });
		}
	}

	// Collapse left rail immediately on pointer leave after clicking Light/Dark or About
	var railLinks = document.querySelectorAll('#taskmenu a.theme, #taskmenu a.about');
	for (var j = 0; j < railLinks.length; j++) {
		railLinks[j].addEventListener('click', function () {
			this.blur();
			setTimeout(syncEditorFrames, 30);
		});
	}

	// Shorten overly wide pt-BR "Agrupamento por assunto" in list header toolbar (tooltip stays full)
	var threadLabels = document.querySelectorAll('#layout-list > .header a.threads span.inner');
	for (var k = 0; k < threadLabels.length; k++) {
		if ((threadLabels[k].textContent || '').trim().toLowerCase() === 'agrupamento por assunto') {
			threadLabels[k].textContent = 'Agrupar';
		}
	}

	// Login screen Creme/Carbono toggle
	var loginThemeBtn = document.getElementById('md-login-theme-toggle');
	if (loginThemeBtn) {
		var loginThemeLabel = loginThemeBtn.querySelector('.md-theme-label');

		var syncLoginThemeUI = function () {
			var isDark = root.classList.contains('dark-mode');
			root.setAttribute('data-theme', isDark ? 'carbono' : 'creme');
			// 22/12/2026: os textos vêm traduzidos do login.html (data-rotulo-* e data-leitor-*, rótulos do
			// tema em localization/), no idioma de quem entra; o inglês fica por baixo dos outros idiomas
			var rotulo = loginThemeBtn.getAttribute(isDark ? 'data-rotulo-claro' : 'data-rotulo-escuro');
			if (loginThemeLabel && rotulo) {
				loginThemeLabel.textContent = rotulo;
			}
			// o leitor de tela ouve para que modo o botão leva (o texto visível continua dentro do nome)
			var leitor = loginThemeBtn.getAttribute(isDark ? 'data-leitor-claro' : 'data-leitor-escuro');
			if (leitor) {
				loginThemeBtn.setAttribute('aria-label', leitor);
			}
			var logo = document.getElementById('logo');
			if (logo) {
				// 07/12/2026: as duas versões vêm explícitas do login.html (data-src-light e data-src-dark).
				// Antes, a versão clara era a que estivesse no src quando este script rodava; como o ui.js do
				// Elastic roda antes e já põe a escura quando a página abre no escuro, a volta ao claro
				// repunha a escura até recarregar a página.
				var lightSrc = logo.getAttribute('data-src-light') || logo.getAttribute('data-src-small');
				var darkSrc = logo.getAttribute('data-src-dark');
				var currentSrc = isDark && darkSrc ? darkSrc : lightSrc;
				if (currentSrc) {
					logo.setAttribute('src', currentSrc);
					// O Elastic redesenha o logotipo ao redimensionar e na troca de tema do sistema (screen_logo,
					// ui.js) com o modo que ele guarda, que este botão não atualiza. Por isso as entradas dele
					// apontam sempre para a versão atual, e o vigia da classe do html (logo abaixo) corrige o
					// logotipo quando o tema muda por fora do botão. Supõe, como hoje no login.html, small = light
					// e small-dark = dark: se o celular ganhar um logotipo compacto, separar as entradas aqui.
					if (window.rcmail && rcmail.env && rcmail.env.additional_logos) {
						rcmail.env.additional_logos.dark = currentSrc;
						rcmail.env.additional_logos.small = currentSrc;
						rcmail.env.additional_logos['small-dark'] = currentSrc;
					}
					if (window.jQuery) {
						window.jQuery(logo).data('src-default', currentSrc);
					}
				}
			}
		};

		syncLoginThemeUI();

		// Vigia da classe do html: quando o tema muda por fora do botão (o sistema em modo automático,
		// que o Elastic segue), o logotipo e o rótulo acompanham. Só olha a classe, então o data-theme
		// gravado aqui não dispara de novo.
		if (window.MutationObserver) {
			new MutationObserver(syncLoginThemeUI).observe(root, { attributes: true, attributeFilter: ['class'] });
		}

		loginThemeBtn.addEventListener('click', function () {
			var nowDark = !root.classList.contains('dark-mode');
			root.classList.toggle('dark-mode', nowDark);
			try {
				document.cookie = 'colorMode=' + (nowDark ? 'dark' : 'light') + '; path=/; SameSite=Lax';
			} catch (e) {}
			syncLoginThemeUI();
		});
	}

	syncEditorFrames();

	// v2.12: agrupa as imagens anexadas (p.image-attachment) num bloco com titulo, dentro do cartao
	var groupImageAttachments = function () {
		var body = document.getElementById('messagebody');
		if (!body || body.querySelector('.mf-image-attachments')) return;
		var items = body.querySelectorAll('p.image-attachment');
		if (!items.length) return;
		var box = document.createElement('div');
		var title = document.createElement('p');
		box.className = 'mf-image-attachments';
		title.className = 'mf-image-attachments-title';
		title.textContent = items.length === 1 ? '1 imagem anexada' : items.length + ' imagens anexadas';
		box.appendChild(title);
		items[0].parentNode.insertBefore(box, items[0]);
		for (var i = 0; i < items.length; i++) box.appendChild(items[i]);
	};
	if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', groupImageAttachments);
	else groupImageAttachments();

	// 5. Voltar e Cancelar (07/12/2026, pedido do Ary). No computador o Elastic esconde os botões de voltar (só
	//    aparecem em tela pequena), e os formulários só têm "Salvar". Entram:
	//    a) "Cancelar" ao lado de "Enviar", ao escrever ou responder: roda o comando "list" do próprio Roundcube, que
	//       pergunta antes de descartar uma mensagem alterada e, em janela separada, fecha a janela;
	//    b) "Cancelar" ao lado de "Salvar" nos formulários das configurações e dos contatos que abrem num quadro ao
	//       lado da lista: fecha o quadro sem gravar, como o voltar do Elastic em tela pequena; no contato que já
	//       existe, volta a mostrar o contato;
	//    c) "Cancelar" nas três páginas de configuração que não abrem em quadro (senha, ausência, encaminhamento):
	//       volta às Preferências. Na troca obrigatória de senha não entra (env.password_forced, plugin password);
	//    d) "Voltar" na mensagem aberta em página inteira (duplo clique na lista), como primeiro botão da barra; em
	//       tela pequena fica só o do Elastic.
	//    Nada é gravado por estes botões. O alvo é o botão de gravar (classe "submit") fora da busca
	//    (".searchoptions", como o próprio ui.js faz): assim o "Buscar" das Pastas e o "Editar" da ficha do contato
	//    ficam de fora. O "Cancelar" herda o tabindex do botão ao lado (o "Enviar" tem tabindex 1). O Elastic
	//    esconde botão com a classe "cancel" nos formulários (ui.js), por isso a classe aqui é "mf-cancelar".
	if (window.rcmail && rcmail.addEventListener) {
		var mfBotao = function (rotulo, aoClicar, vizinho) {
			var b = document.createElement('button');
			b.type = 'button';
			b.className = 'btn btn-secondary mf-cancelar';
			b.textContent = rotulo;
			if (vizinho && vizinho.tabIndex > 0) b.tabIndex = vizinho.tabIndex;
			b.addEventListener('click', function (e) {
				e.preventDefault();
				aoClicar();
			});
			return b;
		};

		// o quadro (iframe) do formulário se fecha pela página de fora, como o hide_content() do Elastic
		var mfFecharQuadro = function () {
			var p = window.parent, rc = p && p.rcmail;
			if (!rc || p === window) return;
			var modo = p.UI && p.UI.get_screen_mode ? p.UI.get_screen_mode() : 'large';
			if ((modo === 'small' || modo === 'phone') && p.UI.show_list) {
				p.UI.show_list(); // em tela pequena o show_list já fecha o quadro e desmarca a lista
				return;
			}
			if (p.$) {
				p.$('[data-list]', p.document.getElementById('layout-list') || p.document).each(function () {
					var lista = rc[p.$(this).data('list')];
					if (lista && lista.clear_selection) lista.clear_selection();
					else if (lista && lista.select) lista.select();
				});
			}
			rc.show_contentframe(false);
		};

		rcmail.addEventListener('init', function () {
			var env = rcmail.env, quadro = rcmail.is_framed(), alvo, botao;
			var rotulo = function (nome, reserva) {
				var t = rcmail.get_label(nome);
				return t && t !== nome ? t : reserva;
			};

			// a) escrever e responder
			if (env.task === 'mail' && env.action === 'compose') {
				var sair = function () { rcmail.command('list'); };
				alvo = document.querySelector('.formbuttons button.send');
				if (alvo && !alvo.parentNode.querySelector('.mf-cancelar')) {
					botao = mfBotao(rotulo('cancel', 'Cancelar'), sair, alvo);
					alvo.insertAdjacentElement('afterend', botao);
				}
				// em tela pequena o Elastic esconde o .formbuttons e leva o "Enviar" para a barra de baixo (ui.js,
				// register_content_buttons): o "Cancelar" vai para lá também, no desenho dos vizinhos
				var rodape = document.querySelector('.content-frame-navigation .buttons');
				if (rodape && !rodape.querySelector('.mf-cancelar')) {
					var n = document.createElement('a');
					n.href = '#cancel';
					n.className = 'button mf-cancelar';
					n.setAttribute('role', 'button');
					n.innerHTML = '<span class="inner"></span>';
					n.firstChild.textContent = rotulo('cancel', 'Cancelar');
					n.addEventListener('click', function (e) {
						e.preventDefault();
						sair();
					});
					rodape.appendChild(n);
				}
				return;
			}

			// d) mensagem aberta em página inteira
			if (env.task === 'mail' && env.action === 'show' && !quadro) {
				// o ui.js (toolbar_init) já trocou a barra do cabeçalho por <ul id="toolbar-menu"> com um <li> por botão
				var barra = document.getElementById('toolbar-menu') || document.getElementById('messagetoolbar');
				if (barra && !barra.querySelector('.mf-voltar')) {
					var a = document.createElement('a');
					a.href = '#back';
					a.className = 'mf-voltar';
					a.title = rotulo('back', 'Voltar');
					a.innerHTML = '<span class="inner"></span>';
					a.firstChild.textContent = rotulo('back', 'Voltar');
					a.addEventListener('click', function (e) {
						e.preventDefault();
						if (env.extwin) rcmail.command('close');
						else if (document.referrer && document.referrer.indexOf(location.origin) === 0 && history.length > 1) history.back();
						else rcmail.command('list');
					});
					var item = a;
					a.setAttribute('role', 'button');
					if (barra.tagName === 'UL') {
						item = document.createElement('li');
						item.setAttribute('role', 'menuitem');
						item.appendChild(a);
					}
					item.classList.add('hidden-small'); // em tela pequena fica o voltar do Elastic
					barra.insertBefore(item, barra.firstChild);
				}
				return;
			}

			// b) e c) formulários das configurações e dos contatos
			if (env.task !== 'settings' && env.task !== 'addressbook') return;
			if (env.task === 'addressbook' && env.action !== 'edit' && env.action !== 'add') return;
			if (env.task === 'settings' && env.action.indexOf('plugin.password') === 0 && env.password_forced) return;
			if (!quadro && ['plugin.password', 'plugin.managesieve-vacation', 'plugin.managesieve-forward'].indexOf(env.action) < 0) return;
			alvo = null;
			var gravar = document.querySelectorAll('.formbuttons button.submit');
			for (var i = 0; i < gravar.length && !alvo; i++) {
				if (!gravar[i].closest('.searchoptions')) alvo = gravar[i];
			}
			if (!alvo || alvo.parentNode.querySelector('.mf-cancelar')) return;

			if (quadro) {
				botao = mfBotao(rotulo('cancel', 'Cancelar'), function () {
					if (env.task === 'addressbook' && env.action === 'edit' && env.cid) {
						// contato que já existe: volta a mostrar o contato, sem gravar
						location.href = rcmail.url('show', { _source: env.source, _cid: env.cid, _framed: 1 });
					} else {
						mfFecharQuadro();
					}
				}, alvo);
			} else if (env.task === 'settings') {
				botao = mfBotao(rotulo('cancel', 'Cancelar'), function () {
					location.href = rcmail.url('preferences');
				}, alvo);
			} else {
				return;
			}
			alvo.insertAdjacentElement('afterend', botao);
		});
	}
})();
