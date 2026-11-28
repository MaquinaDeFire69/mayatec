@extends('layouts.app')
@section('title', 'Mapa Modo Tormenta')
@section('content')
<div style="display:flex;height:calc(100vh - 56px)">
  <aside style="width:280px;background:var(--teal);color:#fff;padding:20px;overflow:auto">
    <div style="font-size:12px;letter-spacing:1px;color:#9FD3DC">CHAAC-NET &amp; VIAL-SAFE</div>
    <h2 style="margin:4px 0 2px">Modo Tormenta</h2>
    <div style="font-size:14px;color:#CDEFE9">Mapa público de Chetumal</div>
    <label style="color:#9FD3DC">Zona</label>
    <select id="fZone"><option value="">Selecciona una zona</option><option value="all">Todas las zonas</option></select>
    <div id="count" style="font-size:13px;color:#CDEFE9;margin-top:6px"></div>
    <label style="color:#9FD3DC">Tipo</label>
    <select id="fType"><option value="">Todos</option><option value="bache">Baches</option><option value="desfonde">Desfondes</option><option value="alcantarilla_sin_tapa">Alcantarillas sin tapa</option><option value="inundacion">Inundación</option></select>
    <label style="color:#9FD3DC">Severidad</label>
    <select id="fSev"><option value="">Todas</option><option value="roja">Roja</option><option value="ambar">Ámbar</option><option value="verde">Verde</option></select>
    <div style="margin:18px 0 6px;font-size:13px;color:#9FD3DC">Estado por zona</div>
    <div id="zones" style="display:flex;flex-direction:column;gap:8px"></div>
    <div style="margin-top:18px;font-size:13px;line-height:1.9">
      <div><span style="color:#7FD6A8">●</span> Verde: libre</div>
      <div><span style="color:#F2A541">●</span> Ámbar: precaución</div>
      <div><span style="color:#FF8A8A">●</span> Rojo: evitar</div>
    </div>
    <a href="/reportar" class="btn amber" style="display:block;text-align:center;text-decoration:none;margin-top:18px">Reportar un problema</a>
  </aside>
  <div id="map" style="flex:1"></div>
</div>
@endsection
@push('scripts')
<script>
const map = L.map('map').setView(CENTER, 13); osm(map);
const layer = L.layerGroup().addTo(map);
let zoneList = [];
async function load(fit = false) {
  layer.clearLayers();
  if (!fZone.value) { count.textContent = 'Elige una zona para ver sus reportes.'; return; }
  const p = new URLSearchParams();
  if (fZone.value !== 'all') p.set('zone_id', fZone.value);
  if (fType.value) p.set('type', fType.value);
  if (fSev.value) p.set('severity', fSev.value);
  const data = await api('reports?' + p);
  data.forEach(r => {
    const c = SEV[r.severity] || '#6B7F87';
    const img = (r.thumb_url || r.photo_url) ? `<img src="${esc(r.thumb_url || r.photo_url)}" style="width:100%;border-radius:8px;margin-top:6px">` : '';
    L.circleMarker([r.lat, r.lng], {radius:11, color:'#fff', weight:3, fillColor:c, fillOpacity:1})
      .bindPopup(`<b>${esc(TYPES[r.type])}</b><br>${esc([r.road, r.neighborhood].filter(Boolean).join(', '))}${r.road || r.neighborhood ? '<br>' : ''}Severidad: ${esc(SEVNAME[r.severity] || '-')}<br>${esc(r.comment || '')}${img}`)
      .addTo(layer);
  });
  count.textContent = data.length + (data.length === 1 ? ' reporte' : ' reportes');
  if (fit) {
    const z = zoneList.find(x => x.id == fZone.value);
    if (data.length) map.fitBounds(L.latLngBounds(data.map(r => [r.lat, r.lng])).pad(0.3), {maxZoom: 17});
    else if (z) map.setView([z.lat, z.lng], 15);
    else map.setView(CENTER, 13);
  }
}
window.pick = id => { fZone.value = String(id); load(true); };
async function zones() {
  const z = await api('zones/status');
  document.getElementById('zones').innerHTML = z.map(x =>
    `<div style="background:var(--teal2);border-radius:10px;padding:10px 12px;display:flex;justify-content:space-between;align-items:center;cursor:pointer" onclick="pick(${x.zone_id})">
      <span>${esc(x.zone_name)}</span><span class="badge ${esc(x.estado)}">${esc(SEVNAME[x.estado])} · ${x.reportes_total}</span></div>`).join('');
}
fType.onchange = () => load(true);
fSev.onchange = () => load(true);
fZone.onchange = () => load(true);
(async () => {
  zoneList = await api('zones');
  zoneList.forEach(z => fZone.add(new Option(z.name, z.id)));
  zones(); load();
})();
setInterval(() => { load(); zones(); }, 30000);
</script>
@endpush
