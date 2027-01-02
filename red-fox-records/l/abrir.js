/* Red Fox · links de playlist. Regra: o site do Spotify NUNCA carrega dentro do Instagram/Facebook/TikTok (lá ele pede login).
   Botão -> app do Spotify. Se não abrir, oferece levar esta página para o navegador do celular.
   Contagem no GoatCounter, sem cookies: /redfox/<página>/<evento>/<origem ?s=>
   Eventos: view, play, play-disco, play-capa, seguir, app-ok-<onde> (saiu para o app em até 4 s), app-preso-<onde> (continuou na página),
   app-tarde-<onde> (já contado como preso, mas saiu depois, em até 60 s), instalar, navegador, web, youtube */
(function(){
  var cfg = window.RF, ua = navigator.userAgent || "", src = "";
  var lang = document.documentElement.lang, en = /^en/i.test(lang), de = /^de/i.test(lang);
  var isAndroid = /Android/i.test(ua), isIOS = /iPhone|iPad|iPod/i.test(ua), mobile = isAndroid || isIOS;
  var app = /Instagram/i.test(ua) ? "ig" : /FBAN|FBAV|FB_IAB/i.test(ua) ? "fb" : /musical_ly|TikTok|Bytedance/i.test(ua) ? "tt" : "";
  var where = (app || "browser") + "-" + (isAndroid ? "android" : isIOS ? "ios" : "desktop");
  try{ src = (new URLSearchParams(location.search).get("s") || "").replace(/[^a-z0-9-]/gi, "").slice(0, 24); }catch(e){}
  function count(ev){
    try{
      (new Image()).src = "https://rigonandes.goatcounter.com/count?p=" + encodeURIComponent(cfg.base + ev + (src ? "/" + src : "")) +
        "&t=" + encodeURIComponent(cfg.name + " - " + ev + (src ? " [" + src + "]" : "")) +
        "&r=" + encodeURIComponent(document.referrer || "") + "&rnd=" + Math.random().toString(36).slice(2, 8);
    }catch(e){}
  }
  count("view");
  var web = document.getElementById("web"), tip = document.getElementById("igtip"), timer = null, waiting = false, stuckAt = 0;
  if(mobile) web.style.display = "none";
  if(app){
    // Dentro do Instagram: nenhum endereço do site do Spotify fica na página
    web.parentNode.removeChild(web);
    document.querySelectorAll("a[data-id]").forEach(function(a){ a.setAttribute("href", "#"); });
    var here = location.host + location.pathname + (src ? "?s=" + src : "");
    var ext = document.createElement("a");
    ext.className = "play"; ext.id = "ext"; ext.style.marginTop = ".8rem"; ext.style.textAlign = "center";
    ext.textContent = de ? "In meinem Browser öffnen" : en ? "Open in my browser" : "Abrir no meu navegador";
    ext.href = isAndroid ? "intent://" + here + "#Intent;scheme=https;action=android.intent.action.VIEW;category=android.intent.category.BROWSABLE;end" : "x-safari-https://" + here;
    ext.addEventListener("click", function(){ stuckAt = 0; count("navegador"); });
    tip.innerHTML = de ? "Spotify ging nicht auf? Wenn du die App nicht hast, installiere sie unten. Wenn doch, mach im Browser deines Handys weiter und tippe noch einmal. Oder tippe auf die drei Punkte in der Ecke und wähle <b>Im Browser öffnen</b>."
                       : en ? "Spotify didn't open? If you don't have the app, install it below. If you do, continue in your phone's browser, then tap Listen again. Or tap the three dots in the corner and choose <b>Open in browser</b>."
                       : "O Spotify não abriu? Se você não tem o app, instale abaixo. Se tem, continue no navegador do celular e toque em Ouvir de novo. Ou toque nos três pontinhos no canto e escolha <b>Abrir no navegador</b>.";
    tip.appendChild(ext);
  }
  // Para quem não tem o app: loja do celular (nunca o site do Spotify). Só aparece depois que o app não abre.
  var inst = null;
  if(mobile){
    inst = document.createElement("a");
    inst.className = "play"; inst.id = "instalar"; inst.style.marginTop = ".8rem"; inst.style.textAlign = "center";
    inst.textContent = de ? "Spotify installieren" : en ? "Install Spotify" : "Instalar o Spotify";
    inst.href = isAndroid ? "intent://details?id=com.spotify.music#Intent;scheme=market;package=com.android.vending;end" : "https://apps.apple.com/app/id324684580";
    inst.addEventListener("click", function(){ stuckAt = 0; count("instalar"); });
    if(app) tip.insertBefore(inst, ext);
    else { inst.style.display = "none"; tip.parentNode.insertBefore(inst, tip); }
  }
  function left(){
    if(stuckAt && Date.now() - stuckAt < 60000) count("app-tarde-" + where);
    stuckAt = 0;
    if(!waiting) return; waiting = false; clearTimeout(timer); count("app-ok-" + where);
  }
  document.addEventListener("visibilitychange", function(){ if(document.hidden) left(); });
  window.addEventListener("pagehide", left);
  document.querySelectorAll("a[data-id]").forEach(function(a){
    a.addEventListener("click", function(e){
      var k = a.getAttribute("data-kind"), id = a.getAttribute("data-id");
      count(a.getAttribute("data-ev"));
      if(!mobile) return;
      e.preventDefault();
      waiting = true; stuckAt = 0; clearTimeout(timer);
      timer = setTimeout(function(){
        if(!waiting) return; waiting = false;
        count("app-preso-" + where); stuckAt = Date.now();
        if(!app){ web.href = "https://open.spotify.com/" + k + "/" + id; web.style.display = ""; inst.style.display = ""; return; }
        tip.className = "show"; tip.scrollIntoView({block:"nearest"});
      }, 4000);
      location.href = isAndroid
        ? "intent://open.spotify.com/" + k + "/" + id + "#Intent;scheme=https;package=com.spotify.music;end"
        : "spotify:" + k + ":" + id;
    });
  });
  // Botão do YouTube (só nas páginas que têm playlist lá): link normal, só conta o toque
  var yt = document.getElementById("yt");
  if(yt) yt.addEventListener("click", function(){ waiting = false; stuckAt = 0; count("youtube"); });
  web.addEventListener("click", function(){ waiting = false; stuckAt = 0; count("web"); });
})();
