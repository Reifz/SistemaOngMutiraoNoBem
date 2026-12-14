@extends('errors::minimal')

@section('title', 'Revisão indisponível')
@section('code', '410')
@section('message', $exception->getMessage() ?: 'Revisão indisponível. Envie a ficha novamente.')
