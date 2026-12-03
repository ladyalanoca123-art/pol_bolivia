@extends('errors.plantilla')

{{--
    Sin permiso para esta página (por ejemplo, un ciudadano que intenta entrar al panel de administración).
    Si el sistema dio un motivo (p. ej. «Tu cuenta fue desactivada…», con abort(403, '…')), se muestra ese motivo.
--}}
@section('codigo', 'ERROR 403')
@section('titulo', 'No tienes acceso a esta página')
@section('mensaje', filled($exception?->getMessage()) && $exception->getMessage() !== 'This action is unauthorized.'
    ? $exception->getMessage()
    : 'Tu cuenta no tiene permiso para ver esta sección. Si crees que es un error, comunícate con la fundación.')

@section('accion')
    <a href="{{ url('/') }}" class="boton">Ir al inicio</a>
@endsection
