@extends('errors.plantilla')

{{-- Sistema en mantenimiento (php artisan down). --}}
@section('codigo', 'ERROR 503')
@section('titulo', 'Estamos en mantenimiento')
@section('mensaje', 'El sistema se está actualizando. Vuelve a intentarlo en unos minutos.')

@section('accion')
    <a href="{{ url('/') }}" class="boton">Volver a intentar</a>
@endsection
