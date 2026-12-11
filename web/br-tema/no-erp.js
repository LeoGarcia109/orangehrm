/*
 * Seu Posto: o tema do ERP no Orange (tema.css) e a ponte com a janela do ERP.
 *
 * Em qualquer lugar (direto em rh.seuposto.app ou dentro do ERP): marca os
 * papeis das celulas de cada tabela para o tema.css desenha-la como as listas
 * do ERP (bloco 11) e as situacoes como etiquetas.
 *
 * So' dentro do ERP (html.sp-no-erp, posta por uma linha no <head> de
 * base.html.twig): conta ao ERP o nome da pagina, para o titulo da janela
 * ("Ponto e Pessoas › Lista de funcionarios"). O alvo do postMessage e' a
 * origem do ERP.
 *
 * O tema claro/escuro: dentro do ERP segue a janela do ERP (pede com
 * "orange-quer-tema", recebe "erp-tema"); direto, o sistema ou o botao da
 * barra. Ver VISUAL-ERP.md, secao "O escuro".
 */
(function () {
  var NO_ERP = document.documentElement.classList.contains("sp-no-erp");
  var ERP = "https://erp.seuposto.app";
  var ultimo = "";

  /*
   * O tema (tema.css bloco 14). A linha do <head> ja' pos data-sp-tema antes
   * de pintar; aqui fica o que muda depois:
   * - dentro do ERP: pede o tema a' janela do ERP e segue o que ela mandar
   *   ({tipo: "erp-tema", tema: "claro"|"escuro"}), guardando o ultimo em
   *   sp-tema-erp para a proxima pagina ja' nascer certa;
   * - direto: segue o sistema (prefers-color-scheme) ate' a pessoa trocar no
   *   botao da barra; a troca fica em sp-tema. Trocar de volta para o que o
   *   sistema ja' mostra apaga a troca e volta a seguir o sistema.
   */
  var raiz = document.documentElement;
  var CHAVE = NO_ERP ? "sp-tema-erp" : "sp-tema";
  var COR_BARRA = { claro: "#F2F0EC", escuro: "#0a0a0f" };
  function ler(chave) { try { return localStorage.getItem(chave); } catch (e) { return null; } }
  function gravar(chave, valor) {
    try { if (valor) localStorage.setItem(chave, valor); else localStorage.removeItem(chave); } catch (e) { /* sem armazenamento: vale so' nesta pagina */ }
  }
  function valido(t) { return t === "claro" || t === "escuro"; }
  var consulta = null;
  try { consulta = window.matchMedia("(prefers-color-scheme: dark)"); } catch (e) { consulta = null; }
  function doSistema() { return consulta && consulta.matches ? "escuro" : "claro"; }
  function temaAtual() { return raiz.getAttribute("data-sp-tema") === "escuro" ? "escuro" : "claro"; }
  function aplicarTema(t) {
    if (!valido(t)) return;
    if (raiz.getAttribute("data-sp-tema") !== t) raiz.setAttribute("data-sp-tema", t);
    var meta = document.querySelector('meta[name="theme-color"]');
    if (meta) meta.setAttribute("content", COR_BARRA[t]);
    var botao = document.querySelector(".sp-tema-botao");
    if (botao) desenharBotao(botao, t);
  }
  // O botao da barra (so' direto, onde a barra existe): o rotulo diz para onde vai.
  function desenharBotao(botao, t) {
    var vai = t === "escuro" ? "claro" : "escuro";
    var rotulo = vai === "escuro" ? "Tema escuro" : "Tema claro";
    botao.setAttribute("aria-label", rotulo);
    botao.setAttribute("title", rotulo);
    botao.innerHTML = '<i class="oxd-icon bi-' + (vai === "escuro" ? "moon" : "sun") + '" aria-hidden="true"></i>';
  }
  function porBotao() {
    if (NO_ERP || document.querySelector(".sp-tema-botao")) return;
    var area = document.querySelector(".oxd-topbar-header-userarea");
    if (!area) return;
    var botao = document.createElement("button");
    botao.type = "button";
    botao.className = "sp-tema-botao";
    desenharBotao(botao, temaAtual());
    botao.addEventListener("click", function () {
      var novo = temaAtual() === "escuro" ? "claro" : "escuro";
      gravar(CHAVE, novo === doSistema() ? null : novo);
      aplicarTema(novo);
    });
    area.insertBefore(botao, area.firstChild);
  }
  if (NO_ERP) {
    window.addEventListener("message", function (evento) {
      if (evento.origin !== ERP || evento.source !== window.parent) return;
      var dados = evento.data;
      if (!dados || dados.tipo !== "erp-tema" || !valido(dados.tema)) return;
      gravar(CHAVE, dados.tema);
      aplicarTema(dados.tema);
    });
    try { window.parent.postMessage({ tipo: "orange-quer-tema" }, ERP); } catch (e) { /* sem ERP: fica o guardado */ }
  } else if (consulta) {
    var seguirSistema = function () { if (!valido(ler(CHAVE))) aplicarTema(doSistema()); };
    if (consulta.addEventListener) consulta.addEventListener("change", seguirSistema);
    else if (consulta.addListener) consulta.addListener(seguirSistema);
  }
  aplicarTema(temaAtual());

  function nome() {
    var trilha = document.querySelector(".oxd-topbar-header-breadcrumb");
    if (!trilha) return "";
    return trilha.textContent.replace(/\s+/g, " ").trim();
  }
  function avisar() {
    if (!NO_ERP) return;
    var titulo = nome();
    if (!titulo || titulo === ultimo) return;
    ultimo = titulo;
    try { window.parent.postMessage({ tipo: "orange-pagina", titulo: titulo }, ERP); } catch (e) { /* sem ERP: nada */ }
  }

  /*
   * As tabelas no jeito das listas do ERP. Le o cabecalho de cada tabela e
   * marca cada celula com o papel dela: "ck" (caixa), "titulo" (o nome que
   * encabeca a linha), "sub" (o resto, na segunda linha), "sobrenome" (junta
   * no titulo) e "acoes". Na coluna de situacao, o texto vira etiqueta
   * (data-sp-sit). O Vue redesenha as linhas; o observador marca de novo.
   */
  var TITULO = /^(nome|primeiro|name|first|funcion|colaborador|pessoa|employee|t[ií]tulo|title|vaga|vacancy|candidat|usu[aá]rio|user|formul|avalia|escala|cerca|local)/i;
  var PESSOA = /^(nome|primeiro|name|first|funcion|colaborador|pessoa|employee|candidat)/i;
  var SITUACAO = /^(status|situa[cç][aã]o|estado)/i;
  var SITUACOES = [
    ["ok", /^(aprovad|gozad|taken|approved|ativ[oa]\b|active|conclu[ií]d|assinad|cadastrad|pago|paga\b|confirmad|vigente|completed|done)/i],
    ["espera", /^(pendente|aguardando|em aprova|pending|submitted|enviad|a apurar|em andamento|rascunho|not submitted|n[aã]o enviad|link enviado)/i],
    ["info", /^(agendad|scheduled|programad|em f[eé]rias|novo|nova\b)/i],
    ["ruim", /^(recusad|rejeitad|rejected|cancelad|cancelled|canceled|reprovad|vencid|expirad|bloquead|travad|falt)/i],
    ["neutra", /^(inativ|inactive|encerrad|fechad|closed|desligad|arquivad)/i],
  ];
  function situacao(texto) {
    if (!texto || texto.length > 40) return "";
    for (var i = 0; i < SITUACOES.length; i++) if (SITUACOES[i][1].test(texto)) return SITUACOES[i][0];
    return "";
  }
  function marcar(el, atributo, valor) {
    if (valor === null) { if (el.hasAttribute(atributo)) el.removeAttribute(atributo); return; }
    if (el.getAttribute(atributo) !== valor) el.setAttribute(atributo, valor);
  }
  /*
   * Os rotulos das colunas: no computador vem da faixa de cabecalho; no
   * celular (e em janela estreita) o Orange troca a tabela por cartoes sem
   * faixa, com o rotulo dentro de cada celula (.oxd-table-card-cell .header).
   */
  function rotuloDa(celula) {
    var h = celula.querySelector(".oxd-table-card-cell > .header");
    return h ? h.textContent.replace(/\s+/g, " ").trim() : "";
  }
  function classificar(rotulos, temCaixa, temAcoes) {
    // rotulos: [{texto, ck, acoes}] na ordem das celulas
    var papeis = [], sit = [], titulo = -1, pessoa = false;
    rotulos.forEach(function (r, i) {
      if (r.ck) papeis[i] = "ck";
      else if (r.acoes || /^(a[cç][oõ]es|actions)$/i.test(r.texto)) papeis[i] = "acoes";
      else if (/^(sobrenome|last name)/i.test(r.texto)) papeis[i] = "sobrenome";
      else {
        papeis[i] = "sub";
        if (titulo < 0 && TITULO.test(r.texto)) { titulo = i; pessoa = PESSOA.test(r.texto); }
      }
      sit[i] = SITUACAO.test(r.texto);
    });
    if (titulo < 0) titulo = papeis.indexOf("sub");
    if (titulo >= 0) papeis[titulo] = "titulo";
    return { papeis: papeis, sit: sit, pessoa: pessoa };
  }
  function iniciais(nome) {
    var partes = nome.trim().split(/\s+/).filter(function (p) { return p.length > 2; });
    var a = (partes[0] || nome.trim()).charAt(0);
    var b = partes.length > 1 ? partes[partes.length - 1].charAt(0) : "";
    return (a + b).toUpperCase();
  }
  function marcarLinha(celulas, mapa) {
    var iSobrenome = mapa.papeis.indexOf("sobrenome");
    var sobrenome = iSobrenome >= 0 && celulas[iSobrenome] ? textoDe(celulas[iSobrenome]) : "";
    var primeira = true;
    celulas.forEach(function (celula, i) {
      var papel = mapa.papeis[i] || "sub";
      marcar(celula, "data-sp", papel);
      var texto = textoDe(celula);
      marcar(celula, "data-sp-vazia", !texto && papel === "sub" ? "" : null);
      var caso = papel === "sub" && mapa.sit[i] ? situacao(texto) : "";
      marcar(celula, "data-sp-sit", caso || null);
      // A primeira da linha de baixo nao leva o "·" (as celulas podem estar em caixas diferentes).
      var abre = papel === "sub" && !!texto && !caso && primeira;
      if (abre) primeira = false;
      marcar(celula, "data-sp-abre", abre ? "" : null);
      if (papel === "titulo") {
        // Primeiro nome e sobrenome sao colunas separadas no Orange: o titulo junta os dois.
        var nomeTodo = (texto + (sobrenome ? " " + sobrenome : "")).trim();
        marcar(celula, "data-sp-nome", nomeTodo);
        marcar(celula, "data-sp-ini", mapa.pessoa ? iniciais(nomeTodo) : null);
      }
    });
  }
  // O texto da celula sem o rotulo do celular.
  function textoDe(celula) {
    var dado = celula.querySelector(".oxd-table-card-cell > .data");
    return (dado || celula).textContent.replace(/\s+/g, " ").trim();
  }
  function rotular() {
    document.querySelectorAll(".oxd-table").forEach(function (tabela) {
      var cab = tabela.querySelectorAll(".oxd-table-header .oxd-table-header-cell");
      var mapa = null;
      if (cab.length) {
        mapa = classificar(Array.prototype.map.call(cab, function (c) {
          return { texto: c.textContent.replace(/\s+/g, " ").trim(), ck: !!c.querySelector(".oxd-checkbox-wrapper") };
        }));
        cab.forEach(function (celula, i) { marcar(celula, "data-sp", mapa.papeis[i]); });
        tabela.querySelectorAll(".oxd-table-card .oxd-table-row").forEach(function (linha) {
          marcarLinha(Array.prototype.slice.call(linha.children), mapa);
        });
      } else {
        // Cartoes do celular: cada linha diz os proprios rotulos.
        tabela.querySelectorAll(".oxd-table-card .oxd-table-row").forEach(function (linha) {
          var celulas = Array.prototype.slice.call(linha.querySelectorAll(".oxd-table-cell"));
          var m = classificar(celulas.map(function (c) {
            return { texto: rotuloDa(c), ck: !!c.querySelector(".oxd-checkbox-wrapper"), acoes: !!c.querySelector(".oxd-table-cell-actions") };
          }));
          if (!mapa) mapa = m;
          marcarLinha(celulas, m);
        });
      }
      if (!mapa || !mapa.papeis.length) return;
      // A largura das acoes reserva o lado direito da linha (lapis e lixeira
      // ocupam pouco; Aprovar, Recusar e "..." ocupam bem mais).
      tabela.querySelectorAll(".oxd-table-card .oxd-table-row").forEach(function (linha) {
        var acoes = linha.querySelector('[data-sp="acoes"]');
        if (acoes && medidor && !acoes.hasAttribute("data-sp-medida")) { acoes.setAttribute("data-sp-medida", ""); medidor.observe(acoes); }
        var w = acoes ? Math.ceil(acoes.getBoundingClientRect().width) : 0;
        var v = w + "px";
        if (linha.style.getPropertyValue("--sp-acoes") !== v) linha.style.setProperty("--sp-acoes", v);
        var largas = !!acoes && !!acoes.querySelector(".oxd-button, .oxd-table-dropdown");
        marcar(linha, "data-sp-acoes-largas", largas ? "" : null);
      });
      marcar(tabela, "data-sp-lista", mapa.pessoa ? "pessoas" : "itens");
      marcar(tabela, "data-sp-ck", mapa.papeis.indexOf("ck") >= 0 ? "" : null);
    });
  }
  // A largura das acoes muda sem mexer no DOM (a fonte chega, o botao muda de rotulo).
  var medidor = typeof ResizeObserver === "function" ? new ResizeObserver(function () { aoMudar(); }) : null;
  var pedido = false;
  function aoMudar() {
    avisar();
    porBotao();
    if (pedido) return;
    pedido = true;
    requestAnimationFrame(function () { pedido = false; rotular(); });
  }
  new MutationObserver(aoMudar).observe(document.body, { childList: true, subtree: true, characterData: true });
  if (document.readyState === "complete") aoMudar(); else window.addEventListener("load", aoMudar);
  window.addEventListener("resize", aoMudar);
})();
