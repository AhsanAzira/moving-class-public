@extends('public.layout')

@section('title', 'Slot Sedang Dipilih')

@section('content')
    <section class="panel">
        <div class="panel-body text-center py-5">
            <i class="bi bi-telephone-x text-warning display-4" aria-hidden="true"></i>
            <h2 class="h4 mt-3">Slot sedang dipilih mahasiswa lain</h2>
            <p class="text-muted">Silakan pilih slot ruangan lain atau coba kembali beberapa saat lagi.</p>
            <a href="{{ $backUrl }}" class="btn btn-teal">
                Kembali ke ketersediaan
            </a>
        </div>
    </section>
@endsection
