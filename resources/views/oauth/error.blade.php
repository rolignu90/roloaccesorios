@extends('layouts.app')

@section('title', 'Conectar IA')

@section('content')
<x-page-header title="Conectar una IA al CRM" />
<x-alert tone="danger">{{ $message }}</x-alert>
@endsection
