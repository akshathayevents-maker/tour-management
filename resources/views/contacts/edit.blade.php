@extends('layouts.app')

@section('title', 'Edit '.$contact->name)

@section('content')
    @include('contacts._form', ['contact' => $contact])
@endsection
