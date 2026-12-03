@extends('layouts.app')
@section('title', 'Ордна́нс — взрывчатка')
@section('content')
    @include('components.ordnance.hero')
    @include('components.ordnance.calculator')
    @include('components.ordnance.planner')
    @include('components.ordnance.reagent-drawer')
    <script src="{{ asset('js/ordnance.js') }}"></script>
    <script src="{{ asset('js/ordnance-ui.js') }}"></script>
    <script src="{{ asset('js/ordnance-recipes.js') }}" defer></script>
    <script src="{{ asset('js/ordnance-drawer.js') }}" defer></script>
@endsection
