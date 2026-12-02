@extends('errors.layout')

@section('code', '503')
@section('title', 'Sedang Dalam Pemeliharaan')
@section('icon', 'fa-solid fa-screwdriver-wrench')
@section('heading', 'Studio sedang dalam pemeliharaan')
@section('message', 'Sistem Clicked Picked Studios sedang melakukan pembaruan singkat. Silakan kembali dalam beberapa menit lagi.')

@section('actions')
    <button type="button" onclick="window.location.reload()" class="t-btn t-btn-primary text-sm min-h-[44px] px-5 cursor-pointer">
        <i class="fa-solid fa-rotate-right text-xs" aria-hidden="true"></i>
        <span>Coba Muat Ulang</span>
    </button>
@endsection
