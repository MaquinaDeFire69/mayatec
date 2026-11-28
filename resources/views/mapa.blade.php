@extends('layouts.app')
@section('title', 'Mapa Modo Tormenta')
@section('content')
<div style="display:flex;height:calc(100vh - 56px)">
  <aside style="width:280px;background:var(--teal);color:#fff;padding:20px;overflow:auto">
    <div style="font-size:12px;letter-spacing:1px;color:#9FD3DC">CHAAC-NET &amp; VIAL-SAFE</div>
    <h2 style="margin:4px 0 2px">Modo Tormenta</h2>
    <div style="font-size:14px;color:#CDEFE9">Mapa público de Chetumal</div>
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
async function load() {
  const p = new URLSearchParams();
  if (fType.value) p.set('type', fType.value);
  if (fSev.value) p.set('severity', fSev.value);
  const data = await api('reports?' + p);
  layer.clearLayers();
  data.forEach(r => {
    const c = SEV[r.severity] || '#6B7F87';
    const img = (r.thumb_url || r.photo_url) ? `<img src="${esc(r.thumb_url || r.photo_url)}" style="width:100%;border-radius:8px;margin-top:6px">` : '';
    L.circleMarker([r.lat, r.lng], {radius:11, color:'#fff', weight:3, fillColor:c, fillOpacity:1})
      .bindPopup(`<b>${esc(TYPES[r.type])}</b><br>Severidad: ${esc(SEVNAME[r.severity] || '-')}<br>${esc(r.comment || '')}${img}`)
      .addTo(layer);
  });
}
async function zones() {
  const z = await api('zones/status');
  document.getElementById('zones').innerHTML = z.map(x =>
    `<div style="background:var(--teal2);border-radius:10px;padding:10px 12px;display:flex;justify-content:space-between;align-items:center">
      <span>${esc(x.zone_name)}</span><span class="badge ${esc(x.estado)}">${esc(SEVNAME[x.estado])} · ${x.reportes_total}</span></div>`).join('');
}
fType.onchange = load; fSev.onchange = load;
load(); zones(); setInterval(() => { load(); zones(); }, 30000);
</script>
@endpush
