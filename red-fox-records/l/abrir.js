/* Red Fox · links de playlist. Regra: o site do Spotify NUNCA carrega dentro do Instagram/Facebook/TikTok (lá ele pede login).
   Botão -> app do Spotify. Se não abrir, oferece levar esta página para o navegador do celular.
   Contagem no GoatCounter, sem cookies: /redfox/<página>/<evento>/<origem ?s=>
   Eventos: view, play, seguir, app-ok-<onde> (saiu para o app), app-preso-<onde> (continuou na página), navegador, web */
(function(){
  var cfg = window.RF, ua = navigator.userAgent || "", src = "";
  var en = /^en/i.test(document.documentElement.lang);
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
  var web = document.getElementById("web"), tip = document.getElementById("igtip"), timer = null, waiting = false;
  if(mobile) web.style.display = "none";
  if(app){
    // Dentro do Instagram: nenhum endereço do site do Spotify fica na página
    web.parentNode.removeChild(web);
    document.querySelectorAll("a[data-id]").forEach(function(a){ a.setAttribute("href", "#"); });
    var here = location.host + location.pathname + (src ? "?s=" + src : "");
    var ext = document.createElement("a");
    ext.className = "play"; ext.id = "ext"; ext.style.marginTop = ".8rem";
    ext.textContent = en ? "Open in my browser" : "Abrir no meu navegador";
    ext.href = isAndroid ? "intent://" + here + "#Intent;scheme=https;action=android.intent.action.VIEW;category=android.intent.category.BROWSABLE;end" : "x-safari-https://" + here;
    ext.addEventListener("click", function(){ count("navegador"); });
    tip.innerHTML = en ? "Spotify didn't open? Continue in your phone's browser, then tap Listen again. Or tap the three dots in the corner and choose <b>Open in browser</b>."
                       : "O Spotify não abriu? Continue no navegador do celular e toque em Ouvir de novo. Ou toque nos três pontinhos no canto e escolha <b>Abrir no navegador</b>.";
    tip.appendChild(ext);
  }
  function left(){ if(!waiting) return; waiting = false; clearTimeout(timer); count("app-ok-" + where); }
  document.addEventListener("visibilitychange", function(){ if(document.hidden) left(); });
  window.addEventListener("pagehide", left);
  document.querySelectorAll("a[data-id]").forEach(function(a){
    a.addEventListener("click", function(e){
      var k = a.getAttribute("data-kind"), id = a.getAttribute("data-id");
      count(a.getAttribute("data-ev"));
      if(!mobile) return;
      e.preventDefault();
      waiting = true; clearTimeout(timer);
      timer = setTimeout(function(){
        if(!waiting) return; waiting = false;
        count("app-preso-" + where);
        if(!app){ web.href = "https://open.spotify.com/" + k + "/" + id; web.style.display = ""; return; }
        tip.className = "show"; tip.scrollIntoView({block:"nearest"});
      }, 2500);
      location.href = isAndroid
        ? "intent://open.spotify.com/" + k + "/" + id + "#Intent;scheme=https;package=com.spotify.music;end"
        : "spotify:" + k + ":" + id;
    });
  });
  web.addEventListener("click", function(){ waiting = false; count("web"); });
})();
