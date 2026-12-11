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
 */
(function () {
  var NO_ERP = document.documentElement.classList.contains("sp-no-erp");
  var ERP = "https://erp.seuposto.app";
  var ultimo = "";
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
  function papelDas(tabela) {
    var cab = tabela.querySelectorAll(".oxd-table-header .oxd-table-header-cell");
    var papeis = [];
    var sit = [];
    var titulo = -1;
    var pessoa = false;
    cab.forEach(function (celula, i) {
      var texto = celula.textContent.replace(/\s+/g, " ").trim();
      if (celula.querySelector(".oxd-checkbox-wrapper")) papeis[i] = "ck";
      else if (/^(a[cç][oõ]es|actions)$/i.test(texto)) papeis[i] = "acoes";
      else if (/^(sobrenome|last name)/i.test(texto)) papeis[i] = "sobrenome";
      else {
        papeis[i] = "sub";
        if (titulo < 0 && TITULO.test(texto)) { titulo = i; pessoa = PESSOA.test(texto); }
      }
      sit[i] = SITUACAO.test(texto);
    });
    if (titulo < 0) titulo = papeis.indexOf("sub");
    if (titulo >= 0) papeis[titulo] = "titulo";
    cab.forEach(function (celula, i) { marcar(celula, "data-sp", papeis[i]); });
    return { papeis: papeis, sit: sit, pessoa: pessoa };
  }
  function iniciais(nome) {
    var partes = nome.trim().split(/\s+/).filter(function (p) { return p.length > 2; });
    var a = (partes[0] || nome.trim()).charAt(0);
    var b = partes.length > 1 ? partes[partes.length - 1].charAt(0) : "";
    return (a + b).toUpperCase();
  }
  function rotular() {
    document.querySelectorAll(".oxd-table").forEach(function (tabela) {
      var mapa = papelDas(tabela);
      if (!mapa.papeis.length) return;
      marcar(tabela, "data-sp-lista", mapa.pessoa ? "pessoas" : "itens");
      marcar(tabela, "data-sp-ck", mapa.papeis.indexOf("ck") >= 0 ? "" : null);
      var iSobrenome = mapa.papeis.indexOf("sobrenome");
      tabela.querySelectorAll(".oxd-table-card .oxd-table-row").forEach(function (linha) {
        var sobrenome = iSobrenome >= 0 && linha.children[iSobrenome] ? linha.children[iSobrenome].textContent.trim() : "";
        Array.prototype.forEach.call(linha.children, function (celula, i) {
          var papel = mapa.papeis[i] || "sub";
          marcar(celula, "data-sp", papel);
          var texto = celula.textContent.replace(/\s+/g, " ").trim();
          marcar(celula, "data-sp-vazia", !texto && papel === "sub" ? "" : null);
          var caso = papel === "sub" && mapa.sit[i] ? situacao(texto) : "";
          marcar(celula, "data-sp-sit", caso || null);
          if (papel === "titulo") {
            // Primeiro nome e sobrenome sao colunas separadas no Orange: o titulo junta os dois.
            var nomeTodo = (texto + (sobrenome ? " " + sobrenome : "")).trim();
            marcar(celula, "data-sp-nome", nomeTodo);
            marcar(celula, "data-sp-ini", mapa.pessoa ? iniciais(nomeTodo) : null);
          }
        });
      });
    });
  }
  var pedido = false;
  function aoMudar() {
    avisar();
    if (pedido) return;
    pedido = true;
    requestAnimationFrame(function () { pedido = false; rotular(); });
  }
  new MutationObserver(aoMudar).observe(document.body, { childList: true, subtree: true, characterData: true });
  if (document.readyState === "complete") aoMudar(); else window.addEventListener("load", aoMudar);
})();
