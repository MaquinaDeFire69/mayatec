@extends('layouts.app')
@section('title', 'Panel de cliente')
@section('content')
<div style="max-width:980px;margin:0 auto;padding:24px">
  <h2 style="margin:0 0 14px">Resumen de flotilla</h2>
  <div id="needLogin" class="card hide">Inicia sesión para ver tu panel.</div>
  <div id="panel" class="hide">
    <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:14px">
      <div class="card"><div style="font-size:12px;color:var(--muted)">Reportes activos</div><div id="k1" style="font-size:30px;font-weight:700">-</div></div>
      <div class="card"><div style="font-size:12px;color:var(--muted)">Zonas en alerta</div><div id="k2" style="font-size:30px;font-weight:700;color:var(--red)">-</div></div>
      <div class="card"><div style="font-size:12px;color:var(--muted)">Rutas desviadas</div><div id="k3" style="font-size:30px;font-weight:700">-</div></div>
    </div>
    <div class="card" style="margin-top:14px">
      <b>Estado por zona</b>
      <table><tbody id="zones"></tbody></table>
    </div>
    <div class="card" style="margin-top:14px">
      <b>Últimos reportes aprobados</b>
      <table><tbody id="last"></tbody></table>
    </div>
  </div>
</div>
@endsection
@push('scripts')
<script>
(async () => {
  if (!auth.token()) { needLogin.classList.remove('hide'); return; }
  try {
    const s = await api('panel/summary');
    panel.classList.remove('hide');
    k1.textContent = s.reports_total; k2.textContent = s.zones_in_alert; k3.textContent = s.routes_diverted;
    zones.innerHTML = s.zones.map(z => `<tr><td>${esc(z.zone_name)}</td><td style="text-align:right"><span class="badge ${esc(z.estado)}">${esc(SEVNAME[z.estado])}</span> ${z.reportes_total} reportes</td></tr>`).join('');
    const r = await api('reports');
    last.innerHTML = r.slice(0, 8).map(x => `<tr><td>${esc(TYPES[x.type])}</td><td>${esc(x.comment || '')}</td><td style="text-align:right"><span class="badge ${esc(x.severity)}">${esc(SEVNAME[x.severity] || '-')}</span></td></tr>`).join('');
  } catch (e) { needLogin.textContent = e.message; needLogin.classList.remove('hide'); }
})();
</script>
@endpush
