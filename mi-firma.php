<?php
session_start();
require_once 'includes/Class-usuario.php';
require_once 'includes/Class-firmas.php';

$Usuario_class = new Usuario();

if (!$Usuario_class->usuarioLogueado()) {
    header("Location: login.php");
    exit;
}

$usuario = $Usuario_class->obtenerUsuarioPorId($_SESSION['user_id']);

if (!$usuario) {
    $_SESSION['error'] = 'No se pudo cargar la información del usuario';
    header("Location: index.php");
    exit;
}

$Firma_class = new FirmaCorreo();
$firma_defecto = $Firma_class->datosPorDefecto($usuario);
$firma = $Firma_class->obtenerPorUsuario($usuario['id'], $firma_defecto) ?? $firma_defecto;

$mensaje = $_SESSION['exito'] ?? $_SESSION['error'] ?? '';
unset($_SESSION['exito'], $_SESSION['error']);

$json_flags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;

function valor($texto) {
    return htmlspecialchars($texto, ENT_QUOTES, 'UTF-8');
}
?>
<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Generador de firmas | Talleres Unidos LTDA.</title>
<link rel="shortcut icon" href="assets/images/favicon.ico">
<style>
:root{color-scheme:light;--green:#719d2e;--dark:#315b24;--lime:#8dc63f;--ink:#30343b;--muted:#687078;--line:#dce5d5;--bg:#f4f6f2}
*{box-sizing:border-box;min-width:0}
body{margin:0;background:var(--bg);font:15px/1.5 Arial,Helvetica,sans-serif;color:var(--ink)}
@media (prefers-reduced-motion:reduce){*,*::before,*::after{animation:none!important;transition:none!important}}
</style>
</head>
<body>
<style>
.top{background:var(--dark);color:#fff;padding:22px max(4vw,16px)}
.top .in{max-width:1280px;margin:0 auto;display:flex;align-items:center;gap:16px}
.top img{width:58px;height:auto;background:#fff;border-radius:10px;padding:4px}
.top h1{margin:0;font-size:24px}.top p{margin:2px 0 0;color:#cfe3b5;font-size:14px}
.top .back{margin-left:auto;color:#cfe3b5;font-size:13px;text-decoration:none;white-space:nowrap}
.top .back:hover{color:#fff}
</style>
<header class="top"><div class="in">
  <img src="<?php echo valor($firma['base']); ?>logo.png" alt="">
  <div><h1>Generador de firmas</h1><p>Talleres Unidos LTDA. · Completa tus datos y copia la firma a tu correo.</p></div>
  <a class="back" href="index.php">&larr; Volver al sistema</a>
</div></header>

<style>
.wrap{max-width:1280px;margin:0 auto;padding:22px max(4vw,16px) 60px;display:grid;grid-template-columns:minmax(0,360px) minmax(0,1fr);gap:22px;align-items:start}
@media(max-width:900px){.wrap{grid-template-columns:minmax(0,1fr)}}
.panel{background:#fff;border:1px solid #e2e7df;border-radius:14px;padding:18px}
@media(min-width:901px){.panel{position:sticky;top:14px;max-height:calc(100vh - 28px);overflow:auto}}
.panel h2{font-size:16px;color:var(--dark);margin:0 0 12px}
.panel h2+.f{margin-top:0}
.f{display:flex;flex-direction:column;gap:4px;margin-top:10px}
label{font-size:12px;font-weight:700;color:#4d5748}
input[type=text]{width:100%;border:1px solid #cfd7ca;border-radius:8px;padding:10px 11px;font:16px Arial;color:var(--ink);background:#fff}
input:focus{outline:2px solid #c9dfac;border-color:var(--green)}
.sec{margin-top:20px;padding-top:16px;border-top:1px solid var(--line)}
.rs{display:grid;grid-template-columns:24px 82px minmax(0,1fr);align-items:center;gap:8px;margin-top:8px}
.rs input[type=checkbox]{width:20px;height:20px;accent-color:var(--dark)}
.rsn{font-size:13px;font-weight:700;color:#3f4a3a}
.miss{display:inline-block;font:700 11px Arial;color:#55713d;border:1px dashed #9cb88a;border-radius:6px;padding:4px 6px;white-space:nowrap}
.rs input[type=text]{padding:8px 10px;font-size:14px}
.rs input[type=text]:disabled{background:#f3f5f1;color:#9aa39a}
.note{font-size:12px;color:var(--muted);margin:8px 0 0}
details summary{cursor:pointer;font-weight:700;color:var(--dark);font-size:14px}
.save{display:flex;gap:8px;flex-wrap:wrap}
.save button{flex:1}
</style>
<main class="wrap">
<aside class="panel">
  <h2>1. Tus datos</h2>
  <div class="f"><label for="name">Nombre completo</label><input type="text" id="name" maxlength="200" value="<?php echo valor($firma['name']); ?>"></div>
  <div class="f"><label for="role">Cargo</label><input type="text" id="role" maxlength="200" value="<?php echo valor($firma['role']); ?>"></div>
  <div class="f"><label for="phone">Teléfono</label><input type="text" id="phone" maxlength="200" value="<?php echo valor($firma['phone']); ?>"></div>
  <div class="f"><label for="email">Correo electrónico</label><input type="text" id="email" maxlength="200" value="<?php echo valor($firma['email']); ?>"></div>
  <div class="f"><label for="website">Página web</label><input type="text" id="website" maxlength="200" value="<?php echo valor($firma['website']); ?>"></div>
  <div class="f"><label for="address">Dirección</label><input type="text" id="address" maxlength="200" value="<?php echo valor($firma['address']); ?>"></div>

  <div class="sec">
    <h2>2. Redes sociales</h2>
    <p class="note" style="margin-top:-6px">Marca las que quieres mostrar debajo del eslogan y pega el enlace de la empresa.</p>
    <div id="rsList"></div>
  </div>

  <div class="sec">
    <details>
      <summary>Configuración avanzada</summary>
      <div class="f"><label for="base">URL pública de la carpeta de imágenes</label><input type="text" id="base" maxlength="500" value="<?php echo valor($firma['base']); ?>"></div>
      <p class="note">La firma copiada carga el logo, los íconos y los GIF desde aquí. Todos los archivos de la carpeta <b>talleres</b> deben estar en esa dirección.</p>
    </details>
  </div>

  <div class="sec">
    <form method="POST" action="action/guardar-firma.php" id="form-firma" class="save">
      <input type="hidden" name="datos" id="input-datos">
      <button type="submit" class="sec2" name="restablecer" value="1" id="btn-restablecer">Restablecer</button>
      <button type="submit" class="pri" id="btn-guardar">Guardar mis datos</button>
    </form>
    <p class="note">Guarda tus datos para encontrarlos la próxima vez que entres.</p>
  </div>
</aside>

<style>
.gal h2{font-size:16px;color:var(--dark);margin:0 0 12px}
.card{background:#fff;border:1px solid #e2e7df;border-radius:14px;margin-bottom:18px;overflow:hidden}
.card .hd{display:flex;justify-content:space-between;align-items:flex-start;gap:12px;flex-wrap:wrap;padding:14px 18px;border-bottom:1px solid var(--line)}
.card h3{margin:0;font-size:16px;color:var(--dark)}
.card .hd p{margin:3px 0 0;font-size:13px;color:var(--muted);max-width:460px}
.tag{display:inline-block;font-size:11px;font-weight:700;color:var(--dark);background:#eaf1e3;border-radius:20px;padding:2px 8px;margin-left:6px;vertical-align:2px}
.btns{display:flex;gap:8px;flex-wrap:wrap}
button{border:0;border-radius:8px;padding:11px 14px;font:700 13px Arial;cursor:pointer;min-height:44px}
.pri{background:var(--dark);color:#fff}.sec2{background:#eaf1e3;color:var(--dark)}
button:hover{filter:brightness(.95)}button:focus-visible{outline:2px solid var(--lime);outline-offset:2px}
.stage{padding:26px 20px;overflow-x:auto;background:#fbfcfa}
.mail{background:#fff;max-width:640px;margin:0 auto;padding:20px 22px;border-radius:10px;box-shadow:0 1px 3px #0000000f,0 8px 24px #1d30100d}
.mail .pre{font-size:13px;color:#6b7280;margin-bottom:14px}
.meta{display:flex;justify-content:space-between;gap:10px;flex-wrap:wrap;padding:9px 18px;font-size:12px;color:var(--muted);border-top:1px solid var(--line)}
textarea{display:none;width:100%;height:150px;border:0;border-top:1px solid var(--line);padding:12px 18px;font:12px ui-monospace,Menlo,monospace;background:#f8faf6;color:#3b4436}
textarea.on{display:block}
.help{background:#fff;border:1px solid #e2e7df;border-radius:14px;padding:16px 20px;font-size:14px}
.help ol{margin:8px 0 0;padding-left:20px}.help li{margin-bottom:6px}
.toast{position:fixed;left:50%;bottom:20px;transform:translateX(-50%) translateY(16px);background:var(--dark);color:#fff;padding:10px 16px;border-radius:10px;font-size:13px;opacity:0;transition:.25s;pointer-events:none}
.toast.on{opacity:1;transform:translateX(-50%)}
</style>
<section class="gal">
  <h2>3. Tu firma</h2>
  <div id="list"></div>
  <div class="help">
    <b>Cómo instalarla</b>
    <ol>
      <li>Los íconos de redes salen de los archivos <b>rs-linkedin.png</b>, <b>rs-instagram.png</b>, etc. de la carpeta de imágenes. Si aquí ves el nombre de la red en un recuadro punteado, ese archivo todavía no está subido.</li>
      <li><b>Gmail:</b> pulsa <i>Copiar firma</i> → ⚙️ Ver todos los ajustes → General → Firma → Crear nueva → pega → Guardar cambios.</li>
      <li><b>Outlook:</b> Configuración → Cuentas → Firmas → pega. Outlook de escritorio muestra solo el primer cuadro de los GIF, que ya es una imagen completa.</li>
    </ol>
  </div>
</section>
</main>
<div class="toast" id="toast"></div>

<script>
{
const SLOGAN = "Ingeniería en Equipo que Trabaja y Crece con Firmeza";
const COMPANY = "TALLERES UNIDOS LTDA.";
const F = "Arial,Helvetica,sans-serif";
const C = {dark:"#315b24", green:"#719d2e", rule:"#78a82b", ink:"#30343b", gray:"#666666", soft:"#55713d", line:"#dce5d5"};
const REDES = Object.entries(<?php echo json_encode(FirmaCorreo::REDES, $json_flags); ?>).map(([k,[l,ph]]) => [k,l,ph]);
const GUARDADO = <?php echo json_encode($firma['redes'], $json_flags); ?>;
const MENSAJE = <?php echo json_encode($mensaje, $json_flags); ?>;
const $ = id => document.getElementById(id);
const esc = s => String(s ?? "").replace(/[&<>"']/g, c => ({"&":"&amp;","<":"&lt;",">":"&gt;",'"':"&quot;","'":"&#39;"}[c]));
const url = s => { s=(s||"").trim(); if(!s) return ""; return /^https?:\/\//i.test(s) ? s : "https://"+s; };

$("rsList").innerHTML = REDES.map(([k,l,ph]) => `
  <div class="rs">
    <input type="checkbox" id="on-${k}" aria-label="Mostrar ${l}" ${GUARDADO[k]?.on?"checked":""}>
    <span class="rsn">${l}</span>
    <input type="text" id="u-${k}" maxlength="500" placeholder="${ph}…" aria-label="Enlace de ${l}" value="${esc(GUARDADO[k]?.url)}">
  </div>`).join("");

function data(){
  const v = {}; ["name","role","phone","email","website","address"].forEach(id => v[id] = $(id).value.trim());
  v.redes = REDES.filter(([k]) => $("on-"+k).checked).map(([k,l,ph]) => ({k,l,href:url($("u-"+k).value)||ph}));
  return v;
}

/* piezas */
const img = (b,f,w,h,alt="",extra="") => `<img src="${b}${f}" width="${w}"${h?` height="${h}"`:""} alt="${esc(alt)}" style="display:block;border:0;${h?"":"height:auto;"}${extra}">`;
function contacts(v,b,{icon="ic-",size=16,col=C.ink}={}){
  const rows = [];
  const r = (ic,text,href) => rows.push(`<tr><td width="${size+8}" style="padding:3px 0;vertical-align:middle">${img(b,icon+ic+".png",size,size)}</td><td style="padding:3px 0;font-family:${F};font-size:13px;color:${col};vertical-align:middle">${href?`<a href="${esc(href)}" style="color:${col};text-decoration:none">${esc(text)}</a>`:esc(text)}</td></tr>`);
  if(v.phone) r("phone",v.phone,"tel:"+v.phone.replace(/[^\d+]/g,""));
  if(v.email) r("mail",v.email,"mailto:"+v.email);
  if(v.website) r("web",v.website.replace(/^https?:\/\//i,""),url(v.website));
  if(v.address) r("pin",v.address,"");
  return rows;
}
const ctable = rows => `<table cellpadding="0" cellspacing="0" border="0">${rows.join("")}</table>`;
function socials(v,b,align="center",size=24,pv=false){
  if(!v.redes.length) return "";
  const fb = pv ? ` onerror="this.outerHTML='<span class=&quot;miss&quot;>'+this.alt+'</span>'"` : "";
  return `<table cellpadding="0" cellspacing="0" border="0" align="${align}" style="margin:0 ${align==="center"?"auto":"0"}"><tr>${v.redes.map(r=>`<td style="padding:0 5px"><a href="${esc(r.href)}" target="_blank" title="${r.l}"><img src="${b}rs-${r.k}.png" width="${size}" height="${size}" alt="${r.l}" style="display:block;border:0"${fb}></a></td>`).join("")}</tr></table>`;
}
const nameBlock = (v,align="left",big=21) => `
<div style="font-family:${F};font-size:${big}px;line-height:1.15;font-weight:bold;color:${C.dark};text-align:${align}">${esc(v.name||"Nombre completo")}</div>
${v.role?`<div style="font-family:${F};font-size:15px;color:${C.gray};margin-top:4px;text-align:${align}">${esc(v.role)}</div>`:""}
<div style="font-family:${F};font-size:11px;font-weight:bold;letter-spacing:1px;color:${C.green};margin-top:6px;text-align:${align}">${COMPANY}</div>`;
const slogan = (align="center",pad="12px 4px 8px") => `<div style="font-family:${F};font-size:12px;color:${C.soft};font-style:italic;text-align:${align};padding:${pad}">${SLOGAN}</div>`;

const ESTILOS = [
  {id:"brillo", t:"Firma corporativa", tag:"Animada", d:"Un destello de luz recorre el logo cada pocos segundos y una línea verde fluye sobre el eslogan.",
   h:(v,b,pv)=>`<table cellpadding="0" cellspacing="0" border="0" width="560" style="width:560px;border-collapse:collapse">
<tr><td width="160" align="center" valign="middle" style="padding:6px 18px 6px 0">${img(b,"logo-brillo.gif",150,0,"Talleres Unidos LTDA.","width:150px;max-width:100%")}</td>
<td width="3" bgcolor="${C.rule}" style="background:${C.rule};font-size:1px;line-height:1px">&nbsp;</td>
<td valign="middle" style="padding:6px 0 6px 20px">${nameBlock(v)}<div style="height:10px;line-height:10px;font-size:1px">&nbsp;</div>${ctable(contacts(v,b))}</td></tr>
<tr><td colspan="3" style="padding-top:12px">${img(b,"linea.gif",560,3,"","width:560px;max-width:100%;height:3px")}</td></tr>
<tr><td colspan="3">${slogan()}</td></tr>
<tr><td colspan="3" align="center">${socials(v,b,"center",24,pv)}</td></tr></table>`},
];

// Only http(s) folders are used, so a typo cannot inject markup into the image URLs
const base = () => { const s=$("base").value.trim(); return /^https?:\/\/[^\s<>"'`]+$/i.test(s) ? s.replace(/\/?$/,"/") : ""; };
const inFrame = (()=>{try{return window.self!==window.top}catch(e){return true}})();

function render(){
  const v = data();
  $("list").innerHTML = ESTILOS.map(e => `
  <article class="card">
    <div class="hd"><div><h3>${e.t}${e.tag?`<span class="tag">${e.tag}</span>`:""}</h3><p>${e.d}</p></div>
      <div class="btns">
        <button class="pri" data-a="rich" data-id="${e.id}">Copiar firma</button>
        <button class="sec2" data-a="code" data-id="${e.id}">Copiar HTML</button>
        ${inFrame?"":`<button class="sec2" data-a="dl" data-id="${e.id}">Descargar</button>`}
        <button class="sec2" data-a="show" data-id="${e.id}">Ver código</button>
      </div></div>
    <div class="stage"><div class="mail"><div class="pre">Cordialmente,</div>${e.h(v,base(),true)}</div></div>
    <div class="meta"><span>${e.tag?"GIF animado · ":""}tablas y estilos en línea</span><span id="n-${e.id}"></span></div>
    <textarea id="t-${e.id}" readonly aria-label="Código HTML de ${e.t}"></textarea>
  </article>`).join("");
  code();
}
function code(){
  const v = data();
  ESTILOS.forEach(e => { const h=e.h(v,base()); $("t-"+e.id).value=h; $("n-"+e.id).textContent=h.length.toLocaleString("es")+" / 10.000 caracteres (límite de Gmail)"; });
}
function toast(t){const el=$("toast");el.textContent=t;el.classList.add("on");clearTimeout(el._t);el._t=setTimeout(()=>el.classList.remove("on"),2400)}
async function copyRich(h){
  try{await navigator.clipboard.write([new ClipboardItem({"text/html":new Blob([h],{type:"text/html"}),"text/plain":new Blob([h],{type:"text/plain"})})]);return true}
  catch(e){const d=document.createElement("div");d.contentEditable="true";d.style.cssText="position:fixed;left:-9999px;top:0";d.innerHTML=h;document.body.appendChild(d);
    const r=document.createRange();r.selectNodeContents(d);const s=getSelection();s.removeAllRanges();s.addRange(r);let ok=false;try{ok=document.execCommand("copy")}catch(_){}s.removeAllRanges();d.remove();return ok}
}
async function copyText(t){
  try{await navigator.clipboard.writeText(t);return true}
  catch(e){const a=document.createElement("textarea");a.value=t;a.style.cssText="position:fixed;left:-9999px";document.body.appendChild(a);a.select();let ok=false;try{ok=document.execCommand("copy")}catch(_){}a.remove();return ok}
}
document.addEventListener("click", async ev => {
  const btn = ev.target.closest("button[data-a]"); if(!btn) return;
  const e = ESTILOS.find(x=>x.id===btn.dataset.id); const h = e.h(data(),base());
  if(btn.dataset.a==="rich") toast(await copyRich(h)?"Firma copiada: pégala en la configuración de firma":"No se pudo copiar; usa “Ver código”");
  if(btn.dataset.a==="code") toast(await copyText(h)?"HTML copiado":"No se pudo copiar; usa “Ver código”");
  if(btn.dataset.a==="dl"){const doc=`<!doctype html><html lang="es"><head><meta charset="utf-8"><title>Firma ${esc(e.t)} - Talleres Unidos LTDA.</title></head><body>${h}</body></html>`;
    const a=document.createElement("a");a.href=URL.createObjectURL(new Blob([doc],{type:"text/html;charset=utf-8"}));a.download="firma_"+e.id+".html";a.click();setTimeout(()=>URL.revokeObjectURL(a.href),1000);toast("Archivo descargado")}
  if(btn.dataset.a==="show"){const t=$("t-"+e.id);t.classList.toggle("on");btn.textContent=t.classList.contains("on")?"Ocultar código":"Ver código"}
});
document.addEventListener("input", () => render());
document.addEventListener("change", ev => { if(ev.target.type==="checkbox"){ const k=ev.target.id.slice(3); $("u-"+k).disabled=!ev.target.checked; render(); }});
REDES.forEach(([k]) => $("u-"+k).disabled = !$("on-"+k).checked);

// Save the form as this user's signature, or reset it to the profile defaults
$("form-firma").addEventListener("submit", ev => {
  if(ev.submitter && ev.submitter.id==="btn-restablecer"){
    if(!confirm("¿Restablecer la firma con los datos de tu perfil? Se perderán los cambios guardados.")) ev.preventDefault();
    return;
  }
  const d = {base:$("base").value.trim(), redes:{}};
  ["name","role","phone","email","website","address"].forEach(id => d[id] = $(id).value.trim());
  REDES.forEach(([k]) => d.redes[k] = {on:$("on-"+k).checked, url:$("u-"+k).value.trim()});
  $("input-datos").value = JSON.stringify(d);
});

render();
if(MENSAJE) toast(MENSAJE);
}
</script>
</body>
</html>
