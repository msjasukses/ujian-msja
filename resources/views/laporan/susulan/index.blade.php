@extends('layouts.app')
@section('title', 'Susulan')
@section('subtitle', 'Siswa yang belum mengerjakan ujian beserta rencana susulannya')

@section('content')
@include('laporan.partials.pilih-ujian', [
    'items' => $items,
    'routeShow' => 'laporan.susulan.show',
    'judul' => 'Pilih ujian untuk melihat daftar siswa yang belum mengerjakan',
    'judulEkstra' => 'Belum Mengerjakan',
    'kolomEkstra' => fn ($u) => '<span class="badge '.($u->belum_count ? 'text-bg-warning' : 'badge-soft').'">'.(int) $u->belum_count.'</span>',
])
@endsection
