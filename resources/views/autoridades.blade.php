@extends('layouts.app')
@section('title', 'Reportes para autoridades')
@section('content')
<div style="max-width:1180px;margin:0 auto;padding:24px">
  <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap">
    <h2 style="margin:0">Reportes para autoridades</h2>
    <button class="btn" id="csv" type="button">Exportar CSV</button>
  </div>
  <div style="display:flex;gap:12px;margin:14px 0;flex-wrap:wrap">
    <select id="fStatus" style="width:200px"><option value="">Todos los estados</option><option value="pendiente" selected>Pendientes</option><option value="aprobado">Aprobados</option><option value="rechazado">Rechazados</option></select>
    <select id="fType" style="width:220px"><option value="">Todos los tipos</option><option value="bache">Baches</option><option value="desfonde">Desfondes</option><option value="alcantarilla_sin_tapa">Alcantarillas sin tapa</option><option value="inundacion">Inundación</option></select>
    <select id="fZone" style="width:220px"><option value="">Todas las zonas</option></select>
  </div>
  <div id="out"></div>
  <div class="card" style="overflow:auto">
    <table>
      <thead><tr><th>Foto</th><th>Tipo</th><th>Zona</th><th>Severidad</th><th>Estado</th><th>Fecha</th><th>Acciones</th></tr></thead>
      <tbody id="rows"></tbody>
    </table>
  </div>
  <div class="card" style="overflow:auto;margin-top:16px">
    <b>Alertas enviadas por WhatsApp</b>
    <table>
      <thead><tr><th>#</th><th>Alerta</th><th>Zona</th><th>Destinatarios</th><th>Enviados</th><th>Entregados</th><th>Fallidos</th><th>Fecha</th></tr></thead>
      <tbody id="alertRows"></tbody>
    </table>
  </div>
</div>
@endsection
@push('scripts')
<script>
let data = [];
async function load() {
  if (!auth.token()) { showMsg(out, 'Inicia sesión como validador, administrador o autoridad.', false); return; }
  const p = new URLSearchParams();
  if (fStatus.value) p.set('status', fStatus.value);
  if (fType.value) p.set('type', fType.value);
  if (fZone.value) p.set('zone_id', fZone.value);
  try { data = await api('admin/reports?' + p); out.innerHTML = ''; draw(); loadAlerts(); }
  catch (e) { showMsg(out, e.status === 403 ? 'Tu usuario no tiene permiso para ver esta página.' : e.message, false); }
}
function draw() {
  const canReview = (auth.user()?.roles || []).some(r => ['validador', 'administrador'].includes(r));
  rows.innerHTML = data.map(r => {
    const sev = r.severity || r.ai_severity;
    const actions = canReview && r.status === 'pendiente'
      ? `<select id="s${r.id}" style="width:105px;display:inline-block;padding:6px">
           <option value="">${r.ai_severity ? 'IA: ' + esc(SEVNAME[r.ai_severity]) : 'Severidad'}</option>
           <option value="roja">Roja</option><option value="ambar">Ámbar</option><option value="verde">Verde</option></select>
         <button class="btn small" onclick="review(${r.id},'approve')">Aprobar</button>
         <button class="btn small red" onclick="review(${r.id},'reject')">Rechazar</button>` : '';
    return `<tr>
      <td>${r.thumb_url ? `<img src="${esc(r.thumb_url)}" style="width:64px;height:48px;object-fit:cover;border-radius:6px">` : ''}</td>
      <td>${esc(TYPES[r.type])}<div style="font-size:12px;color:var(--muted)">${esc(r.comment || '')}</div></td>
      <td>${esc(r.neighborhood || r.zone || '-')}<div style="font-size:12px;color:var(--muted)">${esc(r.road || '')} ${r.lat.toFixed(4)}, ${r.lng.toFixed(4)}</div></td>
      <td>${sev ? `<span class="badge ${esc(sev)}">${esc(SEVNAME[sev])}</span>` : '-'}</td>
      <td><span class="badge ${esc(r.status)}">${esc(r.status)}</span></td>
      <td style="white-space:nowrap">${new Date(r.created_at).toLocaleString('es-MX')}</td>
      <td style="white-space:nowrap">${actions}</td></tr>`;
  }).join('') || '<tr><td colspan="7" style="color:var(--muted)">Sin reportes.</td></tr>';
}
async function loadAlerts() {
  try {
    const a = await api('admin/alerts');
    alertRows.innerHTML = a.map(x => `<tr><td>#${x.id}</td><td>${esc(x.title)}</td><td>${esc(x.zone_name || '-')}</td><td>${x.total}</td><td>${x.enviados}</td><td>${x.entregados}</td><td>${x.fallidos}</td><td style="white-space:nowrap">${new Date(x.created_at).toLocaleString('es-MX')}</td></tr>`).join('')
      || '<tr><td colspan="8" style="color:var(--muted)">Aún no se han enviado alertas.</td></tr>';
  } catch (e) {}
}
window.review = async (id, action) => {
  const body = { action };
  const sev = document.getElementById('s' + id)?.value;
  if (sev) body.severity = sev;
  if (action === 'reject') { const why = prompt('Motivo del rechazo:'); if (!why) return; body.rejection_reason = why; }
  try { await api('reports/' + id + '/review', {method:'PATCH', body}); load(); setTimeout(loadAlerts, 5000); }
  catch (e) { showMsg(out, e.message, false); }
};
csv.onclick = () => {
  const head = ['id','tipo','estado','severidad','zona','calle','lat','lng','comentario','fecha'];
  const lines = data.map(r => [r.id, r.type, r.status, r.severity || r.ai_severity || '', r.neighborhood || r.zone || '', r.road || '', r.lat, r.lng, (r.comment || '').replace(/"/g, '""'), r.created_at].map(v => `"${v}"`).join(','));
  const blob = new Blob(['\ufeff' + [head.join(','), ...lines].join('\n')], {type:'text/csv;charset=utf-8'});
  const a = document.createElement('a'); a.href = URL.createObjectURL(blob); a.download = 'reportes.csv'; a.click();
};
fStatus.onchange = load; fType.onchange = load; fZone.onchange = load;
(async () => {
  try { (await api('zones')).forEach(z => fZone.add(new Option(z.name, z.id))); } catch (e) {}
  load();
})();
</script>
@endpush
