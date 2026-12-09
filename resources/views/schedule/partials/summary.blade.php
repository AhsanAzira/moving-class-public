<div class="stat-row">
    <div class="stat-card">
        <div class="stat-icon teal"><i class="bi bi-mortarboard"></i></div>
        <div>
            <div class="stat-value">
                {{ $showAllProdi ? $summaryCountProdi : $activeProdi?->nama_prodi ?? 'Semua Prodi' }}</div>
            <div class="stat-label">{{ $showAllProdi ? 'Total Prodi' : 'Prodi Aktif' }}</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon amber"><i class="bi bi-collection"></i></div>
        <div>
            <div class="stat-value">{{ $showAllProdi ? $summaryCountRombel : count($rombelProdi) }}</div>
            <div class="stat-label">{{ $showAllProdi ? 'Rombel Semua Prodi' : 'Rombel Prodi Ini' }}</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon green"><i class="bi bi-door-open"></i></div>
        <div>
            <div class="stat-value">{{ $showAllProdi ? $summaryCountRuangan : count($ruanganProdi) }}</div>
            <div class="stat-label">Ruangan Dipakai</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon red"><i class="bi bi-calendar-check"></i></div>
        <div>
            <div class="stat-value">{{ $showAllProdi ? $summaryCountJadwal : $totalJadwalProdi }}</div>
            <div class="stat-label">{{ $showAllProdi ? 'Jadwal Semua Prodi' : 'Jadwal Prodi Ini' }}</div>
        </div>
    </div>
</div>

<div class="toolbar-row">
    <div>
        <span class="panel-eyebrow">JADWAL RUANGAN</span>
        <div class="toolbar-title">{{ $activeWeek['rangeLabel'] }}</div>
    </div>
</div>

@unless ($isProgramAdmin)
    <div class="master-summary panel">
        <div class="panel-head">
            <div><span class="panel-eyebrow">DATA MASTER</span>Ringkasan kapasitas dan rombel</div>
        </div>
        <div class="panel-body summary-grid">
            <div><strong>{{ $mata_kuliah->count() }}</strong><span>Mata kuliah</span></div>
            <div><strong>{{ $dosen->count() }}</strong><span>Dosen</span></div>
            <div><strong>{{ $ruangan->sum('kapasitas') }}</strong><span>Total kursi aktif</span></div>
            <div><strong>{{ $rombel->sum('jumlah_mahasiswa') }}</strong><span>Mahasiswa / rombel</span></div>
        </div>
    </div>
@endunless
