@extends('public.layout')

@section('title', 'Pilih Cara Membuka WhatsApp')

@section('content')
    <section class="panel">
        <div class="panel-head">
            <div>
                <span class="panel-eyebrow">PESAN WHATSAPP</span>
                Pilih Cara Membuka WhatsApp
            </div>
        </div>
        <div class="panel-body whatsapp-choice-body">
            <i class="bi bi-whatsapp whatsapp-choice-mark" aria-hidden="true"></i>
            <h2 class="h5">Pilih aplikasi atau WhatsApp Web</h2>
            <p class="text-muted whatsapp-choice-intro">
                Pesan Anda sudah disiapkan. Pilih cara membuka WhatsApp, lalu periksa kembali sebelum mengirim.
            </p>
            <div class="whatsapp-choice-grid">
                <section class="whatsapp-choice">
                    <div>
                        <h3><i class="bi bi-phone me-2" aria-hidden="true"></i>Aplikasi WhatsApp</h3>
                        <p>Gunakan aplikasi WhatsApp yang terpasang di perangkat ini.</p>
                    </div>
                    @if (!empty($bookingChoiceUrl))
                        <form action="{{ $bookingChoiceUrl }}" method="POST">
                            @csrf
                            <input type="hidden" name="destination" value="app">
                            <button class="btn btn-teal" type="submit">Buka aplikasi</button>
                        </form>
                    @else
                        <a class="btn btn-teal" href="{{ $appLink }}">Buka aplikasi</a>
                    @endif
                </section>
                <section class="whatsapp-choice">
                    <div>
                        <h3><i class="bi bi-browser-chrome me-2" aria-hidden="true"></i>WhatsApp Web</h3>
                        <p>Buka WhatsApp melalui browser dan lanjutkan dengan akun Anda.</p>
                    </div>
                    @if (!empty($bookingChoiceUrl))
                        <form action="{{ $bookingChoiceUrl }}" method="POST" target="_blank">
                            @csrf
                            <input type="hidden" name="destination" value="web">
                            <button class="btn btn-light" type="submit">Gunakan WhatsApp Web</button>
                        </form>
                    @else
                        <a class="btn btn-light" href="{{ $webLink }}" target="_blank" rel="noopener">
                            Gunakan WhatsApp Web
                        </a>
                    @endif
                </section>
            </div>
            <a class="btn whatsapp-return-button" href="{{ route('public.beranda') }}">
                <i class="bi bi-arrow-left" aria-hidden="true"></i>
                Kembali ke halaman publik
            </a>
        </div>
    </section>
@endsection

@if (!empty($bookingLock))
    @push('scripts')
        <script>
            (() => {
                const lock = @json($bookingLock);
                const heartbeat = window.setInterval(() => {
                    fetch(@json(route('public.pengajuan.lock-heartbeat')), {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                            Accept: 'application/json',
                        },
                        body: JSON.stringify({
                            id_ruangan: lock.id_ruangan,
                            tanggal: lock.tanggal,
                            jam_mulai: lock.jam_mulai,
                            token: lock.token,
                        }),
                    }).then((response) => {
                        if (!response.ok) window.clearInterval(heartbeat);
                    });
                }, 60_000);

                document.querySelectorAll('form[action="{{ route('public.pengajuan.whatsapp') }}"]')
                    .forEach((form) => form.addEventListener('submit', () => window.clearInterval(heartbeat)));
            })();
        </script>
    @endpush
@endif
