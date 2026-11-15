@extends('layouts.app')
@section('title', $reagent->name)
@section('content')
@include('reagents.partials.detail')
@endsection
