@extends('layouts.app')
@section('title', 'Ордна́нс — взрывчатка')
@section('content')
    @include('components.ordnance.hero')
    @include('components.ordnance.calculator')
    @include('components.ordnance.planner')
    @include('components.ordnance.reagent-drawer')
    <script src="{{ asset('js/ordnance.min.js') }}"></script>
    <script src="{{ asset('js/ordnance-ui.min.js') }}"></script>
    <script src="{{ asset('js/ordnance-recipes.min.js') }}" defer></script>
    <script src="{{ asset('js/ordnance-drawer.min.js') }}" defer></script>
@endsection
