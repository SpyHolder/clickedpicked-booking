@extends('errors.layout')

@section('code', '419')
@section('title', 'Sesi Kedaluwarsa')
@section('icon', 'fa-solid fa-clock-rotate-left')
@section('heading', 'Sesi halaman telah habis')
@section('message', 'Halaman ini sudah terlalu lama dibuka sehingga token keamanan perlu diperbarui. Silakan muat ulang halaman dan kirim ulang formulir Anda.')

@section('actions')
    <button type="button" onclick="window.location.reload()" class="t-btn t-btn-primary text-sm min-h-[44px] px-5 cursor-pointer">
        <i class="fa-solid fa-rotate-right text-xs" aria-hidden="true"></i>
        <span>Muat Ulang Halaman</span>
    </button>
    <a href="{{ \Illuminate\Support\Facades\Route::has('home') ? route('home') : url('/') }}" class="t-btn t-btn-secondary text-sm min-h-[44px] px-5">
        <span>Kembali ke Beranda</span>
    </a>
@endsection
