@extends('layouts.app')
@section('title', 'Ордна́нс — взрывчатка')
@section('content')
<section class="hero compact-hero"><div class="eyebrow">Ordnance // Space Stories — Marine Corps Core</div>
<h1>Взрывное дело<span class="accent">_</span></h1>
<p class="muted">Калькулятор боеприпасов: мощность, спад и радиус волны, осколки, огонь, урон по дистанции и поверхность смесей из трёх реагентов. Формулы и данные корпусов взяты из кода форка Space Stories — Marine Corps Core, это не реальная химия.</p></section>
<div id="ord-app" data-src="{{ route('tools.ordnance.data') }}"><p class="muted">Загрузка калькулятора…</p><noscript>Для калькулятора нужен JavaScript.</noscript></div>
<details class="panel ord-planner"><summary><b>Дерево синтеза реагента</b> — список реагентов и план варки</summary>
@include('tools.partials.ordnance-planner')
</details>
<p class="muted ord-credit">Данные Ordnance: <a href="https://github.com/MikameO/space-station-recipes" rel="noopener">MikameO/space-station-recipes</a> (GPL-3.0), извлечены из кода форка. Расчёты в этом проекте реализованы заново.</p>
<script src="{{ asset('js/ordnance.js') }}"></script>
<script src="{{ asset('js/ordnance-ui.js') }}"></script>
@endsection
