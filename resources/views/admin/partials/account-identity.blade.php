<div class="admin-account-identity" aria-label="Akun admin yang sedang masuk">
    <span class="admin-account-identity-icon" aria-hidden="true">
        <i class="bi bi-person-circle"></i>
    </span>
    <span class="admin-account-identity-copy">
        <strong title="{{ auth()->user()->name }}">{{ auth()->user()->name }}</strong>
        <span title="{{ auth()->user()->email }}">{{ auth()->user()->email }}</span>
    </span>
</div>
