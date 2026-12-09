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
  new MutationObserver(avisar).observe(document.body, { childList: true, subtree: true, characterData: true });
  if (document.readyState === "complete") avisar(); else window.addEventListener("load", avisar);
})();
