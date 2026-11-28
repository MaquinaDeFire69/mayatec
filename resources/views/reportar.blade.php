@extends('layouts.app')
@section('title', 'Reportar bache o desfonde')
@section('content')
<div style="max-width:980px;margin:0 auto;padding:24px;display:grid;grid-template-columns:1fr 1fr;gap:20px">
  <div class="card">
    <h2 style="margin:0 0 4px">Reportar bache o desfonde</h2>
    <div style="font-size:14px;color:var(--muted)">Sube una foto y marca la ubicación. Un validador revisará el reporte.</div>
    <label>Tipo</label>
    <div class="chips" id="types">
      <input type="radio" name="type" id="t1" value="bache" checked><label for="t1">Bache</label>
      <input type="radio" name="type" id="t2" value="desfonde"><label for="t2">Desfonde</label>
      <input type="radio" name="type" id="t3" value="alcantarilla_sin_tapa"><label for="t3">Alcantarilla sin tapa</label>
      <input type="radio" name="type" id="t4" value="inundacion"><label for="t4">Inundación</label>
    </div>
    <label>Foto</label>
    <input type="file" id="photo" accept="image/*" capture="environment">
    <img id="preview" class="hide" style="width:100%;border-radius:12px;margin-top:10px">
    <label>Comentario (opcional)</label>
    <textarea id="comment" rows="3" maxlength="500"></textarea>
    <label>Dirección o referencia (opcional)</label>
    <input id="address" maxlength="255">
    <div style="font-size:13px;color:var(--muted);margin-top:10px">Ubicación: <b id="coords">sin marcar</b></div>
    <div id="place" style="font-size:14px;margin-top:6px"></div>
    <button class="btn" id="send" type="button" style="width:100%;margin-top:14px;padding:14px">Enviar reporte</button>
    <div id="out"></div>
  </div>
  <div class="card">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px">
      <b>Ubicación</b>
      <button class="btn ghost small" id="gps" type="button">Usar mi ubicación</button>
    </div>
    <div id="map" style="height:430px;border-radius:12px"></div>
    <div style="font-size:13px;color:var(--muted);margin-top:8px">Haz clic en el mapa o arrastra el punto.</div>
  </div>
</div>
@endsection
@push('scripts')
<script>
const map = L.map('map').setView(CENTER, 14); osm(map);
let marker = null, lat = null, lng = null;
function setPoint(a, b) {
  lat = a; lng = b;
  if (marker) marker.setLatLng([a, b]);
  else { marker = L.marker([a, b], {draggable:true}).addTo(map); marker.on('dragend', () => { const p = marker.getLatLng(); setPoint(p.lat, p.lng); }); }
  coords.textContent = a.toFixed(5) + ', ' + b.toFixed(5);
  lookup(a, b);
}
let tm = null;
function lookup(a, b) {
  clearTimeout(tm);
  place.textContent = 'Buscando dirección...';
  tm = setTimeout(async () => {
    try {
      const g = await api(`geocode/reverse?lat=${a}&lng=${b}`);
      place.innerHTML = g.label
        ? '<b>' + esc(g.label) + '</b>' + (g.zone ? ' · Zona: ' + esc(g.zone.name) : '')
        : 'No se pudo identificar la dirección.';
      if (!address.dataset.touched && g.label) address.value = g.label;
    } catch (e) { place.textContent = 'No se pudo identificar la dirección.'; }
  }, 600);
}
address.oninput = () => { address.dataset.touched = '1'; };
map.on('click', e => setPoint(e.latlng.lat, e.latlng.lng));
gps.onclick = () => navigator.geolocation
  ? navigator.geolocation.getCurrentPosition(p => { setPoint(p.coords.latitude, p.coords.longitude); map.setView([p.coords.latitude, p.coords.longitude], 17); }, () => showMsg(out, 'No se pudo obtener tu ubicación.', false))
  : showMsg(out, 'Tu navegador no permite ubicación.', false);
photo.onchange = () => { const f = photo.files[0]; if (f) { preview.src = URL.createObjectURL(f); preview.classList.remove('hide'); } };
send.onclick = async () => {
  if (!requireLogin()) return;
  if (!photo.files[0]) return showMsg(out, 'Falta la foto.', false);
  if (lat === null) return showMsg(out, 'Marca la ubicación en el mapa.', false);
  const fd = new FormData();
  fd.append('type', document.querySelector('input[name=type]:checked').value);
  fd.append('lat', lat); fd.append('lng', lng);
  fd.append('photo', photo.files[0]); fd.append('source', 'web');
  if (comment.value) fd.append('comment', comment.value);
  if (address.value) fd.append('address_text', address.value);
  send.disabled = true;
  try {
    const r = await api('reports', {method:'POST', body: fd});
    showMsg(out, 'Reporte #' + r.id + ' enviado. Queda pendiente de validación.', true);
    photo.value = ''; preview.classList.add('hide'); comment.value = ''; address.value = '';
  } catch (e) { showMsg(out, e.message, false); }
  send.disabled = false;
};
</script>
@endpush
