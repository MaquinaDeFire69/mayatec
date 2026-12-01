<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>@yield('title', 'Chaac-Net & Vial-Safe')</title>
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
<style>
:root{--teal:#0B3C49;--teal2:#12515F;--amber:#F2A541;--red:#D64545;--green:#2E9E6B;--ink:#0B3C49;--muted:#4A6670;--line:#C9D4D8;--bg:#F3F6F7}
*{box-sizing:border-box}
body{margin:0;font-family:Inter,Segoe UI,Arial,sans-serif;color:var(--ink);background:var(--bg)}
header{height:56px;background:var(--teal);color:#fff;display:flex;align-items:center;gap:20px;padding:0 20px}
header .brand{font-weight:700;font-size:17px}
header nav{display:flex;gap:4px;flex:1;flex-wrap:wrap}
header nav a{color:#CDEFE9;text-decoration:none;padding:8px 12px;border-radius:8px;font-size:14px}
header nav a.active,header nav a:hover{background:var(--teal2);color:#fff}
main{min-height:calc(100vh - 56px)}
.btn{border:0;border-radius:10px;padding:10px 16px;font-size:14px;font-weight:700;cursor:pointer;background:var(--teal);color:#fff}
.btn.amber{background:var(--amber);color:#1A1A1A}.btn.green{background:#25D366;color:#0B2B1A}
.btn.ghost{background:transparent;border:1px solid var(--line);color:var(--ink)}
.btn.small{padding:6px 10px;font-size:13px}.btn.red{background:var(--red)}
header .btn{background:var(--teal2)}
.card{background:#fff;border-radius:12px;padding:16px}
label{display:block;font-size:13px;color:var(--muted);margin:10px 0 4px}
input,select,textarea{width:100%;padding:10px 12px;border:1px solid var(--line);border-radius:10px;font:inherit;background:#fff}
.chips{display:flex;gap:8px;flex-wrap:wrap}
.chips input{display:none}
.chips label{margin:0;padding:8px 14px;border:1px solid var(--line);border-radius:18px;cursor:pointer;color:var(--ink);background:#fff}
.chips input:checked+label{background:var(--teal);color:#fff;border-color:var(--teal)}
.badge{display:inline-block;padding:3px 10px;border-radius:12px;font-size:12px;font-weight:700;color:#fff}
.badge.roja{background:var(--red)}.badge.ambar{background:var(--amber);color:#1A1A1A}.badge.verde{background:var(--green)}
.badge.pendiente{background:#6B7F87}.badge.aprobado{background:var(--teal)}.badge.rechazado{background:#8A8A8A}.badge.resuelto{background:var(--green)}
.msg{padding:10px 14px;border-radius:10px;margin-top:12px;font-size:14px}
.msg.ok{background:#E3F4EA;color:#14532D}.msg.err{background:#FDECEA;color:#7A1F1A}
dialog{border:0;border-radius:14px;padding:22px;width:min(360px,92vw)}
dialog::backdrop{background:rgba(0,0,0,.45)}
table{width:100%;border-collapse:collapse;font-size:14px}
th{text-align:left;font-size:12px;color:var(--muted);padding:10px 8px}
td{padding:10px 8px;border-top:1px solid #E1E8EA;vertical-align:middle}
.hide{display:none}
</style>
</head>
<body>
<header>
  <div class="brand">Chaac-Net &amp; Vial-Safe</div>
  <nav>
    <a href="/" class="{{ request()->is('/') ? 'active' : '' }}">Mapa</a>
    <a href="/ruta" class="{{ request()->is('ruta') ? 'active' : '' }}">Ruta segura</a>
    <a href="/reportar" class="{{ request()->is('reportar') ? 'active' : '' }}">Reportar</a>
    <a href="/alertas" class="{{ request()->is('alertas') ? 'active' : '' }}">Alertas</a>
    <a href="/panel" class="{{ request()->is('panel') ? 'active' : '' }}">Panel</a>
    <a href="/autoridades" class="{{ request()->is('autoridades') ? 'active' : '' }}">Autoridades</a>
  </nav>
  <span id="who" style="font-size:14px"></span>
  <button class="btn small" id="authBtn" type="button">Iniciar sesión</button>
</header>

<main>@yield('content')</main>

<dialog id="loginDialog">
  <h3 id="dlgTitle" style="margin:0 0 6px">Iniciar sesión</h3>
  <div id="regFields" class="hide">
    <label>Nombre</label><input id="regName">
    <label>Teléfono</label><input id="regPhone" placeholder="Ej. 9831234567">
  </div>
  <label>Correo</label><input id="loginEmail" type="email">
  <label>Contraseña</label><input id="loginPass" type="password">
  <div id="dlgMsg"></div>
  <div style="display:flex;gap:8px;margin-top:14px">
    <button class="btn" id="dlgSubmit" type="button" style="flex:1">Entrar</button>
    <button class="btn ghost" id="dlgCancel" type="button">Cerrar</button>
  </div>
  <p style="font-size:13px;margin:12px 0 0"><a href="#" id="dlgToggle">Crear cuenta</a></p>
</dialog>

<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script>
window.TYPES = {bache:'Bache',desfonde:'Desfonde',alcantarilla_sin_tapa:'Alcantarilla sin tapa',inundacion:'Inundación'};
window.SEV = {roja:'#D64545',ambar:'#F2A541',verde:'#2E9E6B'};
window.SEVNAME = {roja:'Roja',ambar:'Ámbar',verde:'Verde'};
window.CENTER = [18.5033,-88.3057];
window.esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
window.auth = {
  token: () => localStorage.getItem('cn_token'),
  user: () => { try { return JSON.parse(localStorage.getItem('cn_user')); } catch (e) { return null; } },
  set(t,u){ localStorage.setItem('cn_token',t); localStorage.setItem('cn_user',JSON.stringify(u)); },
  clear(){ localStorage.removeItem('cn_token'); localStorage.removeItem('cn_user'); }
};
window.api = async (path, opts = {}) => {
  const headers = { Accept: 'application/json' };
  if (auth.token()) headers.Authorization = 'Bearer ' + auth.token();
  let body = opts.body;
  if (body && !(body instanceof FormData)) { headers['Content-Type'] = 'application/json'; body = JSON.stringify(body); }
  const res = await fetch('/api/' + path, { method: opts.method || 'GET', headers, body });
  const data = res.status === 204 ? null : await res.json().catch(() => null);
  if (!res.ok) {
    const first = data && data.errors ? Object.values(data.errors).flat().join(' ') : null;
    const err = new Error(first || (data && data.message) || 'Error ' + res.status);
    err.status = res.status; throw err;
  }
  return data;
};
window.showMsg = (el, text, ok) => { el.innerHTML = `<div class="msg ${ok ? 'ok' : 'err'}">${esc(text)}</div>`; };
window.openLogin = () => document.getElementById('loginDialog').showModal();
window.requireLogin = () => { if (auth.token()) return true; openLogin(); return false; };
window.osm = map => L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {maxZoom:19, attribution:'&copy; OpenStreetMap'}).addTo(map);

(function () {
  const dlg = document.getElementById('loginDialog');
  const $ = id => document.getElementById(id);
  let register = false;
  function paint() {
    const u = auth.user();
    $('who').textContent = u ? u.name : '';
    $('authBtn').textContent = u ? 'Salir' : 'Iniciar sesión';
  }
  function mode(r) {
    register = r;
    $('regFields').classList.toggle('hide', !r);
    $('dlgTitle').textContent = r ? 'Crear cuenta' : 'Iniciar sesión';
    $('dlgSubmit').textContent = r ? 'Registrarme' : 'Entrar';
    $('dlgToggle').textContent = r ? 'Ya tengo cuenta' : 'Crear cuenta';
    $('dlgMsg').innerHTML = '';
  }
  $('authBtn').onclick = async () => {
    if (auth.user()) { try { await api('logout', {method:'POST'}); } catch (e) {} auth.clear(); paint(); location.reload(); }
    else { mode(false); dlg.showModal(); }
  };
  $('dlgCancel').onclick = () => dlg.close();
  $('dlgToggle').onclick = e => { e.preventDefault(); mode(!register); };
  $('dlgSubmit').onclick = async () => {
    try {
      const body = { email: $('loginEmail').value, password: $('loginPass').value };
      if (register) { body.name = $('regName').value; body.phone = $('regPhone').value; }
      const r = await api(register ? 'register' : 'login', { method: 'POST', body });
      auth.set(r.token, r.user); dlg.close(); paint(); location.reload();
    } catch (e) { showMsg($('dlgMsg'), e.message, false); }
  };
  paint();
})();
</script>
@stack('scripts')
</body>
</html>
