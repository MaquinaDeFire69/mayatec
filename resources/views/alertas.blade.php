@extends('layouts.app')
@section('title', 'Activar alertas')
@section('content')
<div style="max-width:980px;margin:0 auto;padding:24px;display:grid;grid-template-columns:1fr 1fr;gap:20px">
  <div class="card">
    <h2 style="margin:0 0 4px">Activa tus alertas</h2>
    <div style="font-size:14px;color:var(--muted)">Gratis por WhatsApp</div>
    <label>¿Cómo quieres recibirlas?</label>
    <div class="chips">
      <input type="radio" name="mode" id="m1" value="colonia" checked><label for="m1">Por colonia</label>
      <input type="radio" name="mode" id="m2" value="punto"><label for="m2">Punto en el mapa</label>
    </div>
    <div id="boxColonia"><label>Colonia</label><select id="zone"></select></div>
    <div id="boxPunto" class="hide">
      <label>Radio de aviso</label>
      <div class="chips">
        <input type="radio" name="r" id="r1" value="300"><label for="r1">300 m</label>
        <input type="radio" name="r" id="r2" value="500" checked><label for="r2">500 m</label>
        <input type="radio" name="r" id="r3" value="1000"><label for="r3">1 km</label>
      </div>
      <div style="font-size:13px;color:var(--muted);margin-top:8px">Punto: <b id="coords">sin marcar</b></div>
      <div id="place" style="font-size:14px;margin-top:6px"></div>
    </div>
    <label>Avisarme cuando haya</label>
    <div class="chips">
      <input type="checkbox" id="nf" checked><label for="nf">Calles anegadas</label>
      <input type="checkbox" id="ns"><label for="ns">Nuevos desfondes</label>
    </div>
    <label>Número de WhatsApp</label>
    <input id="phone" placeholder="Ej. 9831234567">
    <label style="display:flex;gap:8px;align-items:flex-start;color:var(--ink);margin-top:12px"><input type="checkbox" id="consent" style="width:auto;margin-top:3px"><span>Acepto recibir alertas de Chaac-Net por WhatsApp. Puedo dejar de recibirlas respondiendo BAJA.</span></label>
    <button class="btn green" id="save" type="button" style="width:100%;margin-top:14px;padding:14px">Activar alertas en WhatsApp</button>
    <div id="out"></div>
    <h3 style="margin:22px 0 6px">Mis alertas</h3>
    <div id="mine" style="font-size:14px"></div>
  </div>
  <div class="card">
    <b>Mapa</b>
    <div id="map" style="height:480px;border-radius:12px;margin-top:10px"></div>
    <div style="font-size:13px;color:var(--muted);margin-top:8px" id="hint">Elige "Punto en el mapa" para marcar tu ubicación.</div>
  </div>
</div>
@endsection
@push('scripts')
<script>
const map = L.map('map').setView(CENTER, 13); osm(map);
let marker = null, circle = null, lat = null, lng = null, zones = [];
const mode = () => document.querySelector('input[name=mode]:checked').value;
const radius = () => +document.querySelector('input[name=r]:checked').value;
function drawCircle() { if (circle) circle.setRadius(radius()); }
function setPoint(a, b) {
  lat = a; lng = b; coords.textContent = a.toFixed(5) + ', ' + b.toFixed(5);
  lookup(a, b);
  if (marker) { marker.setLatLng([a, b]); circle.setLatLng([a, b]); }
  else {
    marker = L.marker([a, b], {draggable:true}).addTo(map);
    circle = L.circle([a, b], {radius: radius(), color:'#0B3C49', dashArray:'6 6', fillOpacity:.15}).addTo(map);
    marker.on('drag', () => circle.setLatLng(marker.getLatLng()));
    marker.on('dragend', () => { const p = marker.getLatLng(); setPoint(p.lat, p.lng); });
  }
}
let tm = null;
function lookup(a, b) {
  clearTimeout(tm);
  place.textContent = 'Buscando dirección...';
  tm = setTimeout(async () => {
    try {
      const g = await api(`geocode/reverse?lat=${a}&lng=${b}`);
      place.innerHTML = g.label
        ? '<b>' + esc(g.label) + '</b>' + (g.zone ? '<br>Colonia detectada: ' + esc(g.zone.name) : '')
        : 'No se pudo identificar la dirección.';
    } catch (e) { place.textContent = 'No se pudo identificar la dirección.'; }
  }, 600);
}
map.on('click', e => { if (mode() === 'punto') setPoint(e.latlng.lat, e.latlng.lng); });
document.querySelectorAll('input[name=mode]').forEach(i => i.onchange = () => {
  boxColonia.classList.toggle('hide', mode() !== 'colonia');
  boxPunto.classList.toggle('hide', mode() !== 'punto');
  hint.textContent = mode() === 'punto' ? 'Haz clic en el mapa para marcar tu punto.' : 'Se avisará de lo que pase en la colonia elegida.';
});
document.querySelectorAll('input[name=r]').forEach(i => i.onchange = drawCircle);
zone.onchange = () => { const z = zones.find(x => x.id == zone.value); if (z && mode() === 'colonia') map.setView([z.lat, z.lng], 15); };
async function mine() {
  if (!auth.token()) { document.getElementById('mine').textContent = 'Inicia sesión para ver tus alertas.'; return; }
  const rows = await api('subscriptions');
  document.getElementById('mine').innerHTML = rows.length ? rows.map(s =>
    `<div style="display:flex;justify-content:space-between;align-items:center;border-top:1px solid #E1E8EA;padding:8px 0">
      <span>${s.mode === 'colonia' ? esc(s.zone_name) : 'Punto · ' + s.radius_m + ' m'} · ${esc(s.phone)}</span>
      <button class="btn ghost small" onclick="del(${s.id})">Quitar</button></div>`).join('') : 'Aún no tienes alertas.';
}
window.del = async id => { await api('subscriptions/' + id, {method:'DELETE'}); mine(); };
save.onclick = async () => {
  if (!requireLogin()) return;
  const body = { mode: mode(), phone: phone.value, notify_flooding: nf.checked, notify_sinkholes: ns.checked, channel: 'whatsapp', consent: consent.checked };
  if (mode() === 'colonia') body.zone_id = zone.value;
  else { if (lat === null) return showMsg(out, 'Marca tu punto en el mapa.', false); body.lat = lat; body.lng = lng; body.radius_m = radius(); }
  try { await api('subscriptions', {method:'POST', body}); showMsg(out, 'Alertas activadas.', true); mine(); }
  catch (e) { showMsg(out, e.message, false); }
};
(async () => { zones = await api('zones'); zone.innerHTML = zones.map(z => `<option value="${z.id}">${esc(z.name)}</option>`).join(''); mine(); })();
</script>
@endpush
