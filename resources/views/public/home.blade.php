@extends('public.layout')

@section('title', 'Cari Ketersediaan Ruangan')

@section('content')
    <div class="public-schedule-layout public-schedule-layout--full">
        <section class="panel">
            <div class="panel-head">
                <div>Cari Ketersediaan Ruangan</div>
            </div>
            <div class="panel-body">
                <form action="{{ route('public.ketersediaan') }}" method="GET" class="row g-3">
                    <div class="col-md-4">
                        <label class="field-label" for="publicJenis">JENIS PENGGUNAAN RUANGAN</label>
                        <select name="jenis" id="publicJenis" class="form-select">
                            <option value="" selected>Pilih jenis penggunaan ruangan</option>
                            @foreach ($daftarFungsi as $j)
                                <option value="{{ $j }}">
                                    {{ $j === 'Teori' ? 'Kuliah' : ($j === 'Praktik' ? 'Praktikum' : $j) }}</option>
                            @endforeach
                            <option value="all">Kuliah dan Praktikum</option>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="field-label" for="publicRuangan">RUANGAN</label>
                        <select name="id_ruangan" id="publicRuangan" class="form-select" required disabled>
                            <option value="">Pilih ruangan</option>
                            @foreach ($ruangan as $r)
                                <option value="{{ $r->id_ruangan }}"
                                    data-jenis="{{ $r->jenis === 'Teori' || $r->jenis === 'Kuliah' ? 'Kuliah' : ($r->jenis === 'Praktik' || $r->jenis === 'Praktikum' ? 'Praktikum' : '') }}"
                                    data-praktikum-only="{{ $r->praktikum_only ? '1' : '0' }}">
                                    {{ $r->nama_ruangan }} - {{ $r->kapasitas }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="field-label" for="publicTanggal">TANGGAL</label>
                        <input type="date" id="publicTanggal" name="tanggal" class="form-control"
                            value="{{ $tanggal }}" min="{{ now()->toDateString() }}" max="{{ $batasTanggal }}"
                            data-weekday-only required disabled>
                    </div>
                    <div class="col-12">
                        <button class="btn btn-teal"><i class="bi bi-search me-1"></i>Cari ketersediaan</button>
                    </div>
                </form>
            </div>
        </section>
        @include('public.partials.profile-video')
    </div>
@endsection
