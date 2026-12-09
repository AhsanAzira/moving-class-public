<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @include('partials.theme-head')
    <title>Kirim Keputusan melalui WhatsApp · Moving Class</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Open+Sans:wght@400;500;600;700;800&display=swap"
        rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet">
    <link href="{{ asset('css/modules/foundation.css') }}?v={{ filemtime(public_path('css/modules/foundation.css')) }}"
        rel="stylesheet">
    <link
        href="{{ asset('css/modules/form-controls.css') }}?v={{ filemtime(public_path('css/modules/form-controls.css')) }}"
        rel="stylesheet">
    <link
        href="{{ asset('css/modules/schedule-controls.css') }}?v={{ filemtime(public_path('css/modules/schedule-controls.css')) }}"
        rel="stylesheet">
    <link
        href="{{ asset('css/modules/schedule-layout.css') }}?v={{ filemtime(public_path('css/modules/schedule-layout.css')) }}"
        rel="stylesheet">
    <link
        href="{{ asset('css/modules/admin-components.css') }}?v={{ filemtime(public_path('css/modules/admin-components.css')) }}"
        rel="stylesheet">
    <link href="{{ asset('css/modules/public.css') }}?v={{ filemtime(public_path('css/modules/public.css')) }}"
        rel="stylesheet">
    <link href="{{ asset('css/theme.css') }}?v={{ filemtime(public_path('css/theme.css')) }}" rel="stylesheet">
</head>

<body class="public-page">
    <main class="app-shell">
        <header class="app-topbar">
            <div class="app-topbar-row">
                <div class="admin-account-actions">
                    @include('admin.partials.account-identity')
                    <a class="booking-approval-bell" href="{{ route('schedule.index') }}"
                        aria-label="Kembali ke jadwal" title="Kembali ke jadwal">
                        <i class="bi bi-calendar-week" aria-hidden="true"></i>
                    </a>
                </div>
                <div class="theme-brand-group">
                    <button type="button" class="btn theme-toggle" data-theme-toggle aria-label="Aktifkan mode gelap"
                        aria-pressed="false" title="Aktifkan mode gelap">
                        <span class="theme-toggle-knob" aria-hidden="true">
                            <i class="bi bi-sun theme-toggle-sun"></i>
                            <i class="bi bi-moon theme-toggle-moon"></i>
                        </span>
                    </button>
                    <img class="app-brand-logo" src="{{ asset('images/logo-poltekkes.webp') }}"
                        alt="Logo Poltekkes Kemenkes Banjarmasin">
                </div>
            </div>
        </header>

        <section class="panel">
            <div class="panel-head">
                <div>
                    <span class="panel-eyebrow">KEPUTUSAN PENGAJUAN</span>
                    Kirim Keputusan melalui WhatsApp
                </div>
            </div>
            <div class="panel-body whatsapp-choice-body">
                <i class="bi bi-whatsapp whatsapp-choice-mark" aria-hidden="true"></i>
                <h1 class="h5">Pilih aplikasi atau WhatsApp Web</h1>
                <p class="text-muted whatsapp-choice-intro">
                    Pilihan ini langsung menyimpan keputusan dan memperbarui jadwal. Pesan keputusan juga disiapkan
                    untuk dikirim kepada pemohon melalui WhatsApp.
                </p>
                <div class="whatsapp-choice-grid">
                    <section class="whatsapp-choice">
                        <div>
                            <h2 class="h6"><i class="bi bi-phone me-2" aria-hidden="true"></i>Aplikasi WhatsApp</h2>
                            <p>Gunakan aplikasi WhatsApp yang terpasang di perangkat ini.</p>
                        </div>
                        <a class="btn btn-teal" href="{{ $appLink }}" data-decision-whatsapp
                            data-destination="app" data-action-url="{{ $appActionUrl }}">Buka aplikasi</a>
                    </section>
                    <section class="whatsapp-choice">
                        <div>
                            <h2 class="h6"><i class="bi bi-browser-chrome me-2" aria-hidden="true"></i>WhatsApp Web
                            </h2>
                            <p>Buka WhatsApp melalui browser dan lanjutkan dengan akun Anda.</p>
                        </div>
                        <a class="btn btn-light" href="{{ $webLink }}" target="_blank" rel="noopener"
                            data-decision-whatsapp data-destination="web" data-action-url="{{ $webActionUrl }}">Gunakan
                            WhatsApp Web</a>
                    </section>
                </div>
                <div class="alert alert-danger mt-4 mb-0" role="alert" data-decision-error hidden></div>
            </div>
        </section>
    </main>
    <dialog class="decision-complete-dialog" data-decision-complete aria-labelledby="decision-complete-title">
        <div class="decision-complete-content">
            <i class="bi bi-check-circle-fill" aria-hidden="true"></i>
            <h2 id="decision-complete-title">Keputusan tersimpan</h2>
            <p data-decision-message></p>
            <p class="decision-complete-note">
                Pesan sudah disiapkan di WhatsApp. Tekan Kirim di WhatsApp untuk mengirimkannya; aplikasi tidak dapat
                memverifikasi bahwa pesan benar-benar terkirim.
            </p>
            <p class="decision-complete-warning" data-decision-warning hidden></p>
            <a class="btn btn-light" href="#" target="_blank" rel="noopener" data-decision-whatsapp-fallback
                hidden>
                Buka WhatsApp
            </a>
            <a class="btn btn-teal" href="{{ route('schedule.index') }}">Kembali ke halaman utama admin</a>
        </div>
    </dialog>
    <script>
        document.querySelectorAll('[data-decision-whatsapp]').forEach((link) => {
            link.addEventListener('click', (event) => {
                if (link.getAttribute('aria-disabled') === 'true') {
                    event.preventDefault();
                    return;
                }

                const whatsappWindow = link.dataset.destination === 'web' ?
                    window.open(link.href, '_blank', 'noopener,noreferrer') :
                    null;
                const errorNotice = document.querySelector('[data-decision-error]');
                const completionDialog = document.querySelector('[data-decision-complete]');
                errorNotice.hidden = true;
                link.setAttribute('aria-disabled', 'true');
                link.classList.add('disabled');

                const request = fetch(link.dataset.actionUrl, {
                    method: 'POST',
                    keepalive: true,
                    headers: {
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                    },
                });

                if (link.dataset.destination === 'web') {
                    event.preventDefault();
                } else {
                    window.location.href = link.href;
                }

                const showCompletion = () => {
                    if (!completionDialog.open) completionDialog.showModal();
                };

                request.then(async (response) => {
                    const result = await response.json();

                    if (!response.ok) {
                        throw new Error(result.message || 'Keputusan belum berhasil disimpan.');
                    }

                    const fallbackLink = document.querySelector(
                        '[data-decision-whatsapp-fallback]');
                    fallbackLink.href = result.whatsapp_url;
                    fallbackLink.hidden = link.dataset.destination !== 'web' && !document
                        .hasFocus();

                    const isApproved = result.decision_status === 'approved';
                    const message = isApproved ?
                        (result.message ||
                            `Pengajuan disetujui dan jadwal${result.schedule_id ? ` #${result.schedule_id}` : ''} berhasil diperbarui.`
                            ) :
                        (result.message || 'Pengajuan berhasil ditolak.');
                    document.querySelector('[data-decision-message]').textContent = message;
                    const warning = document.querySelector('[data-decision-warning]');
                    warning.hidden = !result.warning;
                    warning.textContent = result.warning || '';

                    if (!whatsappWindow || document.hasFocus()) {
                        showCompletion();
                    } else {
                        const showWhenReturned = () => {
                            if (document.visibilityState !== 'visible' || !document
                                .hasFocus()) return;
                            document.removeEventListener('visibilitychange',
                                showWhenReturned);
                            window.removeEventListener('focus', showWhenReturned);
                            showCompletion();
                        };
                        document.addEventListener('visibilitychange', showWhenReturned);
                        window.addEventListener('focus', showWhenReturned);
                    }
                }).catch((error) => {
                    errorNotice.textContent = error.message;
                    errorNotice.hidden = false;
                    link.removeAttribute('aria-disabled');
                    link.classList.remove('disabled');
                });
            });
        });
    </script>
    <script src="{{ asset('js/theme.js') }}?v={{ filemtime(public_path('js/theme.js')) }}" defer></script>
</body>

</html>
