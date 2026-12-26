/* Red Fox · pixel da Meta com consentimento.
   Sem RF_PIXEL definido, este arquivo não faz nada: não mostra aviso e não carrega nada.
   Com RF_PIXEL, nada é enviado à Meta antes de a pessoa tocar em "Accept"/"Aceitar".
   Uso na página, antes de abrir.js: <script>window.RF_PIXEL="ID";</script><script src="../pixel.js"></script> */
(function(){
  var ID = String(window.RF_PIXEL || "").replace(/\D/g, ""), KEY = "rf-consent", MAX = 180 * 864e5;
  if(!ID) return;
  var en = /^en/i.test(document.documentElement.lang), loaded = false, box = null;
  var T = en ? {t:"May we use the Meta pixel?", d:"With your OK, we tell Meta you visited, so we can show you our playlists again on Instagram and Facebook. The page works the same without it.", y:"Accept", n:"Decline", p:"Privacy", c:"Privacy choices"}
             : {t:"Podemos usar o pixel da Meta?", d:"Com o seu ok, avisamos a Meta que você passou por aqui, para mostrar nossa música de novo no Instagram e no Facebook. A página funciona igual sem isso.", y:"Aceitar", n:"Recusar", p:"Privacidade", c:"Escolhas de privacidade"};
  function read(){ try{ var v = JSON.parse(localStorage.getItem(KEY)); return v && Date.now() - v.at < MAX ? v.ok : null; }catch(e){ return null; } }
  function save(ok){ try{ localStorage.setItem(KEY, JSON.stringify({ok:ok, at:Date.now()})); }catch(e){} }
  function load(){
    if(loaded){ window.fbq("consent", "grant"); return; }
    loaded = true;
    var n = window.fbq = function(){ n.callMethod ? n.callMethod.apply(n, arguments) : n.queue.push(arguments); };
    window._fbq = n; n.push = n; n.loaded = true; n.version = "2.0"; n.queue = [];
    var s = document.createElement("script"); s.async = true; s.src = "https://connect.facebook.net/en_US/fbevents.js";
    document.head.appendChild(s);
    n("set", "autoConfig", false, ID); // sem captura automática de botões e formulários
    n("init", ID); n("track", "PageView");
  }
  function dropCookies(){
    ["_fbp", "_fbc"].forEach(function(c){
      var h = location.hostname.split(".");
      document.cookie = c + "=;path=/;max-age=0";
      for(var i = 0; i < h.length - 1; i++) document.cookie = c + "=;path=/;max-age=0;domain=." + h.slice(i).join(".");
    });
  }
  function choose(ok){
    save(ok); box.style.display = "none";
    if(ok) load(); else { if(loaded) window.fbq("consent", "revoke"); dropCookies(); }
  }
  function build(){
    var b = "flex:1;min-height:44px;border-radius:999px;border:1px solid #F3EBDD;background:transparent;color:#F3EBDD;font:600 1rem system-ui,sans-serif;cursor:pointer;";
    box = document.createElement("div");
    box.id = "rf-consent"; box.setAttribute("role", "region"); box.setAttribute("aria-label", T.t);
    box.style.cssText = "position:fixed;left:0;right:0;bottom:0;z-index:9;background:#1A1917;color:#F3EBDD;border-top:1px solid " + (window.RF_COR || "#FF5A1F") + ";padding:.9rem 1.2rem 1rem;text-align:left;font:.88rem/1.4 system-ui,sans-serif;";
    box.innerHTML = '<div style="max-width:460px;margin:auto"><b>' + T.t + '</b><p style="margin:.3rem 0 .7rem;color:#C9C0B2">' + T.d +
      ' <a style="color:inherit" href="' + (window.RF_PRIVACY || "../../privacy/") + '">' + T.p + '</a></p><div style="display:flex;gap:.7rem"><button type="button" data-ok="0" style="' + b + '">' + T.n + '</button><button type="button" data-ok="1" style="' + b + '">' + T.y + "</button></div></div>";
    box.querySelectorAll("button").forEach(function(x){ x.addEventListener("click", function(){ choose(x.getAttribute("data-ok") === "1"); }); });
    // Tela baixa (navegador do Facebook/Instagram): o aviso entra no fim da página, para nunca cobrir o botão do Spotify.
    if(window.innerHeight < 720){ box.style.position = "static"; box.style.marginTop = "1.4rem"; (document.querySelector("main") || document.body).appendChild(box); }
    else { document.body.appendChild(box); document.body.style.paddingBottom = "11rem"; }
    var again = document.createElement("button");
    again.type = "button"; again.id = "rf-escolhas"; again.textContent = T.c;
    again.style.cssText = "display:block;margin:1.2rem auto 0;padding:.6rem;background:none;border:0;color:#A39B8E;font:.82rem system-ui,sans-serif;text-decoration:underline;cursor:pointer;";
    again.addEventListener("click", function(){ box.style.display = ""; });
    (document.querySelector("main") || document.body).appendChild(again);
  }
  var was = read();
  build();
  if(was !== null) box.style.display = "none";
  if(was === true) load();
  document.querySelectorAll("a[data-id]").forEach(function(a){
    a.addEventListener("click", function(){ if(loaded && read() === true) window.fbq("trackCustom", "SpotifyTap", {page: (window.RF || {}).name || ""}); });
  });
})();
