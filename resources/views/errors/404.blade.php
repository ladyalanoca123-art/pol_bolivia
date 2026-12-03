@extends('errors.plantilla')

{{-- Página o registro que no existe (o que no corresponde mostrar). --}}
@section('codigo', 'ERROR 404')
@section('titulo', 'Página no encontrada')
@section('mensaje', 'La página que buscas no existe o ya no está disponible. Revisa la dirección o vuelve al inicio.')

@section('accion')
    <a href="{{ url('/') }}" class="boton">Ir al inicio</a>
@endsection
