@extends('layouts.app')
@section('title', 'Ордна́нс — взрывчатка')
@section('content')
<section class="hero compact-hero"><div class="eyebrow">[08] // Взрывное дело - Space Stories — Marine Corps Core</div>
<h1>Взрывное дело<span class="accent">_</span></h1>
<p class="muted">Калькулятор боеприпасов: мощность, спад и радиус волны, осколки, огонь, урон по дистанции и поверхность смесей из трёх реагентов. Формулы и данные корпусов взяты из кода форка Space Stories — Marine Corps Core, это не реальная химия.</p></section>
<meta name="csrf-token" content="{{ csrf_token() }}">
<div id="ord-app" data-src="{{ route('tools.ordnance.data', [], false) }}" data-popularity-url="{{ route('tools.ordnance.popularity', [], false) }}" data-detail-template="{{ route('reagents.show', ['reagent' => 'REAGENT_ID'], false) }}"><p class="muted">Загрузка калькулятора…</p><noscript>Для калькулятора нужен JavaScript.</noscript></div>
<details class="panel ord-planner"><summary><b>Дерево синтеза реагента</b> — список реагентов и план варки</summary>
@include('tools.partials.ordnance-planner')
</details>
<script src="{{ asset('js/ordnance.js') }}"></script>
<script src="{{ asset('js/ordnance-ui.js') }}"></script>
<div class="ord-reagent-drawer-overlay" id="ord-reagent-overlay" hidden></div>
<aside class="ord-reagent-drawer" id="ord-reagent-drawer" role="dialog" aria-modal="true" aria-label="Карточка реагента" aria-hidden="true">
  <div class="ord-reagent-drawer-bar"><a class="button button-outline button-small" id="ord-reagent-full" href="#">Открыть отдельно ↗</a><button type="button" class="button button-outline button-small" id="ord-reagent-close">✕ Закрыть</button></div>
  <div class="ord-reagent-drawer-body" id="ord-reagent-body"></div>
</aside>
<script src="{{ asset('js/ordnance-planner.js') }}" defer></script>
@push('scripts')
<script>
(() => {
 const drawer=document.getElementById('ord-reagent-drawer'), overlay=document.getElementById('ord-reagent-overlay'), body=document.getElementById('ord-reagent-body'), full=document.getElementById('ord-reagent-full');
 let request=0;
 function close(){request++;drawer.classList.remove('is-open');overlay.hidden=true;drawer.setAttribute('aria-hidden','true');document.body.classList.remove('drawer-open');}
 async function open(url){const id=++request;full.href=url+(url.includes('?')?'&':'?')+'ordnance_panel=1';body.innerHTML='<p class="muted">Загрузка карточки…</p>';drawer.classList.add('is-open');overlay.hidden=false;drawer.setAttribute('aria-hidden','false');document.body.classList.add('drawer-open');try{const u=new URL(url,location.href);u.searchParams.set('panel','1');u.searchParams.set('ordnance_panel','1');const r=await fetch(u,{headers:{'X-Requested-With':'XMLHttpRequest'},credentials:'same-origin'});if(!r.ok)throw new Error('HTTP '+r.status);const html=await r.text();if(id===request){body.innerHTML=html;drawer.scrollTop=0;body.scrollTop=0;}}catch(e){if(id===request)body.innerHTML='<p class="muted">Не удалось загрузить карточку. <a href="'+url+'">Открыть отдельно</a></p>';}}
 document.getElementById('ord-reagent-close').addEventListener('click',close);overlay.addEventListener('click',close);document.addEventListener('keydown',e=>{if(e.key==='Escape')close();});
 document.addEventListener('click',e=>{const card=e.target.closest('[data-ord-reagent]');if(!card)return;const meta=window.__ordReagentMeta&&window.__ordReagentMeta[card.dataset.ordReagent];if(!meta||!meta.id){console.warn('Не найден ID реагента для карточки:',card.dataset.ordReagent);return;}const template=document.getElementById('ord-app').dataset.detailTemplate;open(template.replace('REAGENT_ID',encodeURIComponent(meta.id)));});
})();
</script>
@endpush

<style>
#ord-reagent-overlay{position:fixed;inset:0;background:rgba(0,0,0,.68);z-index:1000}
.ord-reagent-drawer{position:fixed;z-index:1001;top:0;right:0;width:min(760px,94vw);height:100dvh;overflow:auto;background:var(--bg,#10131b);border-left:1px solid var(--line,#334);transform:translateX(105%);transition:transform .22s ease;padding:1rem;box-shadow:-20px 0 60px #0008}
.ord-reagent-drawer.is-open{transform:translateX(0)}.ord-reagent-drawer-bar{display:flex;justify-content:space-between;gap:.5rem;position:sticky;top:0;background:var(--bg,#10131b);padding:.5rem 0;z-index:2}.ord-reagent-drawer-body{padding-bottom:2rem}
.ord-reagent-cards{display:flex;flex-wrap:wrap;gap:.3rem;margin:.35rem 0}
.ord-reagent-card{display:inline-flex;align-items:center;gap:.28rem;min-width:0;max-width:100%;padding:.22rem .45rem;border:1px solid #536176;border-radius:6px;background:#202a38;cursor:pointer;color:#f1f5fb;text-align:left;font:inherit;font-size:.82rem;line-height:1.25}
.ord-reagent-card:hover,.ord-reagent-card:focus-visible{border-color:#b4a8ff;background:#29364a;outline:2px solid transparent}.ord-reagent-card-name{font-weight:700;color:#f4f7fc;overflow-wrap:anywhere}.ord-reagent-card-amount{font-size:.8rem;color:#dce5f1;white-space:nowrap}.ord-reagent-swatch{width:9px;height:9px;flex:0 0 9px;border-radius:2px;border:1px solid #ffffff88;background:var(--ord-reagent-color,#777)}
.ord-cell small,.ord-reagent-card-color,.ord-tree small,.ord-note,.ord-reagent-total{color:#c3cedd!important}.ord-cell b{color:#fff}.ord-reagent-effect small{color:#c3cedd}.ord-add-results{max-height:300px;overflow:auto;background:#182231;border:1px solid #536176;border-radius:8px;padding:.25rem}.ord-add-result{width:100%;display:flex;justify-content:space-between;gap:.75rem;padding:.5rem .65rem;background:transparent;color:#f4f7fc;border:0;border-radius:5px;text-align:left;cursor:pointer}.ord-add-result:hover,.ord-add-result:focus-visible{background:#2b3a50;outline:1px solid #9d8dff}.ord-add-result small{color:#c3cedd}.ord-add-result .ord-pop-score{white-space:nowrap;color:#cbbfff;font-size:.72rem}
.ord-tree{list-style:none;padding-left:1rem;margin:.4rem 0}.ord-tree>li{position:relative;margin:.35rem 0;padding-left:.8rem;border-left:1px solid #596a82}.ord-tree summary{display:flex;align-items:baseline;flex-wrap:wrap;gap:.35rem .65rem;padding:.45rem .55rem;background:#1b2635;border:1px solid #3b4b60;border-radius:7px;cursor:pointer;color:#f2f6fc}.ord-tree-name{font-weight:700}.ord-tree-need{font-weight:700;color:#d9d2ff;white-space:nowrap}.ord-tree-meta{flex-basis:100%;font-size:.78rem;color:#c3cedd!important}.ord-tree-leaf{display:flex;align-items:center;gap:.5rem;flex-wrap:wrap;padding:.35rem .55rem;color:#f2f6fc}.ord-tree-source{font-size:.75rem;color:#d3e6c9;background:#263a30;border-radius:4px;padding:.1rem .35rem}.ord-admin-popularity{max-height:65vh;overflow:auto}.ord-admin-popularity input{background:#101722;color:#fff;border:1px solid #65758b;border-radius:5px;padding:.3rem}
</style>
@endsection
