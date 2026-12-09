/*
 * Seu Posto: o Orange dentro de uma janela do ERP (Ponto e Pessoas).
 * A marca html.sp-no-erp e' posta por uma linha no <head> (base.html.twig);
 * aqui so' se conta ao ERP o nome da pagina, para o titulo da janela
 * ("Ponto e Pessoas › Lista de funcionarios"). So' para o ERP: o alvo do
 * postMessage e' a origem dele.
 */
(function () {
  if (!document.documentElement.classList.contains("sp-no-erp")) return;
  var ERP = "https://erp.seuposto.app";
  var ultimo = "";
  function nome() {
    var trilha = document.querySelector(".oxd-topbar-header-breadcrumb");
    if (!trilha) return "";
    return trilha.textContent.replace(/\s+/g, " ").trim();
  }
  function avisar() {
    var titulo = nome();
    if (!titulo || titulo === ultimo) return;
    ultimo = titulo;
    try { window.parent.postMessage({ tipo: "orange-pagina", titulo: titulo }, ERP); } catch (e) { /* sem ERP: nada */ }
  }
  /*
   * As tabelas no jeito das listas do ERP (tema.css, bloco 8). Le o cabecalho
   * de cada tabela e marca cada celula com o papel dela: "ck" (caixa),
   * "titulo" (o nome que encabeca a linha), "sub" (o resto, na segunda linha)
   * e "acoes". O Vue redesenha as linhas; o observador marca de novo.
   */
  var TITULO = /^(nome|primeiro|name|first|funcion|employee|t[ií]tulo|title|vaga|vacancy|candidat|usu[aá]rio|user)/i;
  var PESSOA = /^(nome|primeiro|name|first|funcion|employee|candidat)/i;
  function papelDas(tabela) {
    var cab = tabela.querySelectorAll(".oxd-table-header .oxd-table-header-cell");
    var papeis = [];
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
      papeis["rotulo" + i] = texto;
    });
    if (titulo < 0) titulo = papeis.indexOf("sub");
    if (titulo >= 0) papeis[titulo] = "titulo";
    return { papeis: papeis, pessoa: pessoa };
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
      tabela.setAttribute("data-sp-lista", mapa.pessoa ? "pessoas" : "itens");
      var iSobrenome = mapa.papeis.indexOf("sobrenome");
      tabela.querySelectorAll(".oxd-table-card .oxd-table-row").forEach(function (linha) {
        var sobrenome = iSobrenome >= 0 && linha.children[iSobrenome] ? linha.children[iSobrenome].textContent.trim() : "";
        Array.prototype.forEach.call(linha.children, function (celula, i) {
          var papel = mapa.papeis[i] || "sub";
          if (celula.getAttribute("data-sp") !== papel) celula.setAttribute("data-sp", papel);
          var vazia = !celula.textContent.trim() && papel === "sub";
          if (vazia) celula.setAttribute("data-sp-vazia", ""); else celula.removeAttribute("data-sp-vazia");
          if (papel === "titulo") {
            // Primeiro nome e sobrenome sao colunas separadas no Orange: o titulo junta os dois.
            var nome = (celula.textContent.trim() + (sobrenome ? " " + sobrenome : "")).trim();
            if (celula.getAttribute("data-sp-nome") !== nome) celula.setAttribute("data-sp-nome", nome);
            if (mapa.pessoa) {
              var ini = iniciais(nome);
              if (celula.getAttribute("data-sp-ini") !== ini) celula.setAttribute("data-sp-ini", ini);
            }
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
