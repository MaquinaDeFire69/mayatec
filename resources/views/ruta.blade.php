@extends('layouts.app')
@section('title', 'Ruta segura')
@section('content')
<div style="display:flex;height:calc(100vh - 56px)">
  <aside style="width:320px;background:var(--teal);color:#fff;padding:20px;overflow:auto">
    <div style="font-size:12px;letter-spacing:1px;color:#9FD3DC">CHAAC-NET &amp; VIAL-SAFE</div>
    <h2 style="margin:4px 0 2px">Ruta segura</h2>
    <div style="font-size:14px;color:#CDEFE9;line-height:1.5">Evita las calles con reportes activos en ámbar y rojo.</div>

    <div class="chips" style="margin-top:16px">
      <input type="radio" name="target" id="tA" value="A" checked><label for="tA" style="color:var(--ink)">Origen (A)</label>
      <input type="radio" name="target" id="tB" value="B"><label for="tB" style="color:var(--ink)">Destino (B)</label>
    </div>
    <div style="font-size:13px;color:#CDEFE9;margin-top:8px">Elige A o B y haz clic en el mapa.</div>

    <div style="background:var(--teal2);border-radius:10px;padding:10px 12px;margin-top:12px;font-size:14px">
      <b>A</b> <span id="txtA">sin marcar</span>
    </div>
    <div style="background:var(--teal2);border-radius:10px;padding:10px 12px;margin-top:8px;font-size:14px">
      <b>B</b> <span id="txtB">sin marcar</span>
    </div>

    <button class="btn ghost small" id="gps" type="button" style="color:#fff;border-color:#2c6573;margin-top:10px">Usar mi ubicación como origen</button>
    <button class="btn amber" id="go" type="button" style="width:100%;margin-top:14px;padding:14px">Calcular ruta segura</button>
    <button class="btn ghost small" id="clear" type="button" style="color:#fff;border-color:#2c6573;margin-top:8px">Limpiar</button>

    <div id="out" style="margin-top:10px"></div>

    <div id="summary" class="hide" style="background:#fff;color:var(--ink);border-radius:12px;padding:14px;margin-top:12px">
      <div id="sMsg" style="font-size:14px;margin-bottom:10px"></div>
      <div style="display:flex;align-items:center;gap:8px;font-size:14px"><span style="width:26px;height:6px;border-radius:3px;background:var(--green);display:inline-block"></span><b>Ruta segura:</b> <span id="sSafe"></span></div>
      <div id="rowFast" style="display:flex;align-items:center;gap:8px;font-size:14px;margin-top:6px"><span style="width:26px;height:0;border-top:4px dashed var(--red);display:inline-block"></span><b>Más rápida:</b> <span id="sFast"></span></div>
    </div>

    <div style="margin-top:18px;font-size:13px;line-height:1.9;color:#CDEFE9">
      <div><span style="color:#FF8A8A">●</span> Rojo: zona que se evita (radio mayor)</div>
      <div><span style="color:#F2A541">●</span> Ámbar: zona que se evita</div>
    </div>
  </aside>
  <div id="map" style="flex:1"></div>
</div>
@endsection
@push('scripts')
<script>
const map = L.map('map').setView(CENTER, 13); osm(map);
const hz = L.layerGroup().addTo(map), rt = L.layerGroup().addTo(map);
const RADIUS = { roja: 60, ambar: 40 };
let A = null, B = null, mA = null, mB = null, timers = {};

const pin = (c, t) => L.divIcon({
  className: '', iconSize: [28, 28], iconAnchor: [14, 14],
  html: `<div style="background:${c};color:#fff;width:28px;height:28px;border-radius:50%;border:3px solid #fff;display:flex;align-items:center;justify-content:center;font-weight:700;box-shadow:0 1px 4px rgba(0,0,0,.4)">${t}</div>`
});
const target = () => document.querySelector('input[name=target]:checked').value;

function setPoint(which, lat, lng) {
  const el = which === 'A' ? txtA : txtB;
  el.textContent = lat.toFixed(5) + ', ' + lng.toFixed(5);
  if (which === 'A') { A = {lat, lng}; if (mA) mA.setLatLng([lat, lng]); else mA = L.marker([lat, lng], {icon: pin('#2E9E6B', 'A'), draggable: true}).addTo(map).on('dragend', e => { const p = e.target.getLatLng(); setPoint('A', p.lat, p.lng); }); }
  else { B = {lat, lng}; if (mB) mB.setLatLng([lat, lng]); else mB = L.marker([lat, lng], {icon: pin('#0B3C49', 'B'), draggable: true}).addTo(map).on('dragend', e => { const p = e.target.getLatLng(); setPoint('B', p.lat, p.lng); }); }
  rt.clearLayers(); summary.classList.add('hide');
  clearTimeout(timers[which]);
  timers[which] = setTimeout(async () => {
    try { const g = await api(`geocode/reverse?lat=${lat}&lng=${lng}`); if (g.label) el.textContent = g.label; } catch (e) {}
  }, which === 'A' ? 500 : 1700);
}

map.on('click', e => {
  const w = target();
  setPoint(w, e.latlng.lat, e.latlng.lng);
  if (w === 'A') document.getElementById('tB').checked = true;
});

gps.onclick = () => navigator.geolocation
  ? navigator.geolocation.getCurrentPosition(p => { setPoint('A', p.coords.latitude, p.coords.longitude); map.setView([p.coords.latitude, p.coords.longitude], 15); document.getElementById('tB').checked = true; }, () => showMsg(out, 'No se pudo obtener tu ubicación.', false))
  : showMsg(out, 'Tu navegador no permite ubicación.', false);

clear.onclick = () => {
  [mA, mB].forEach(m => m && map.removeLayer(m)); mA = mB = A = B = null;
  txtA.textContent = txtB.textContent = 'sin marcar';
  rt.clearLayers(); summary.classList.add('hide'); out.innerHTML = '';
  document.getElementById('tA').checked = true;
};

async function loadHazards() {
  try {
    const data = await api('reports');
    hz.clearLayers();
    data.filter(r => r.severity === 'roja' || r.severity === 'ambar').forEach(r =>
      L.circle([r.lat, r.lng], {radius: RADIUS[r.severity], color: SEV[r.severity], fillColor: SEV[r.severity], fillOpacity: .25, weight: 2})
        .bindPopup(`<b>${esc(TYPES[r.type])}</b><br>${esc([r.road, r.neighborhood].filter(Boolean).join(', '))}`).addTo(hz));
  } catch (e) {}
}

const fmt = r => (r.distance_m / 1000).toFixed(1) + ' km · ' + Math.max(1, Math.round(r.duration_s / 60)) + ' min';

go.onclick = async () => {
  if (!A || !B) return showMsg(out, 'Marca el origen (A) y el destino (B).', false);
  go.disabled = true; out.innerHTML = ''; rt.clearLayers(); summary.classList.add('hide');
  try {
    const r = await api('routes/safe', {method: 'POST', body: {o_lat: A.lat, o_lng: A.lng, d_lat: B.lat, d_lng: B.lng}});
    const showFast = r.status !== 'clear';
    if (showFast) L.geoJSON(r.fastest.geometry, {style: {color: '#D64545', weight: 4, dashArray: '8 8', opacity: .85}}).addTo(rt);
    const safe = L.geoJSON(r.safe.geometry, {style: {color: '#2E9E6B', weight: 6, opacity: .95}}).addTo(rt);
    map.fitBounds(safe.getBounds().pad(0.2));

    let msg = r.message;
    if (r.status === 'ok') {
      const extra = Math.round((r.safe.duration_s - r.fastest.duration_s) / 60);
      msg += extra > 0 ? ` Toma ${extra} min más que la más rápida.` : '';
    }
    sMsg.textContent = msg;
    sSafe.textContent = fmt(r.safe);
    sFast.textContent = fmt(r.fastest);
    rowFast.classList.toggle('hide', !showFast);
    summary.classList.remove('hide');
    if (r.status === 'unavoidable' || r.status === 'partial') showMsg(out, 'Revisa el trayecto con cuidado: puede pasar por zonas afectadas.', false);
  } catch (e) { showMsg(out, e.message, false); }
  go.disabled = false;
};

loadHazards(); setInterval(loadHazards, 30000);
</script>
@endpush
