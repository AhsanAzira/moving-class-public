@php
    $userId = auth()->id();
    $unreadApprovalCount = \Illuminate\Support\Facades\DB::table('booking_approval_notifications')
        ->where('user_id', $userId)
        ->where('decision_status', 'pending')
        ->count();
    $approvalNotifications = \Illuminate\Support\Facades\DB::table('booking_approval_notifications')
        ->where('user_id', $userId)
        ->orderByDesc('created_at')
        ->get();
@endphp

<div class="dropdown booking-approval-notifications">
    <button type="button" class="booking-approval-bell" data-bs-toggle="dropdown" data-bs-auto-close="outside"
        aria-expanded="false" aria-label="Notifikasi pengajuan persetujuan">
        <i class="bi bi-bell" aria-hidden="true"></i>
        @if ($unreadApprovalCount > 0)
            <span class="booking-approval-badge">{{ $unreadApprovalCount > 99 ? '99+' : $unreadApprovalCount }}</span>
        @endif
    </button>
    @include('admin.partials.booking-approval-menu')
</div>

<script>
    (() => {
        const bell = document.querySelector('.booking-approval-bell');
        const menu = document.querySelector('[data-booking-approval-menu]');
        const pollUrl = @json(route('admin.booking-approvals.poll'));
        if (!bell || !menu) return;

        async function refreshNotifications() {
            try {
                const response = await fetch(pollUrl, {
                    cache: 'no-store',
                    headers: {
                        Accept: 'application/json'
                    },
                });
                if (!response.ok) throw new Error('Notifikasi pengajuan gagal diperbarui.');
                const result = await response.json();
                const refreshedMenu = document.createElement('div');
                refreshedMenu.innerHTML = result.menu_html;
                menu.innerHTML = refreshedMenu.firstElementChild.innerHTML;
                bell.querySelector('.booking-approval-badge')?.remove();
                if (result.unread_count > 0) {
                    const badge = document.createElement('span');
                    badge.className = 'booking-approval-badge';
                    badge.textContent = result.unread_count > 99 ? '99+' : result.unread_count;
                    bell.append(badge);
                }
            } catch (error) {
                console.error(error);
            }
        }

        window.setInterval(refreshNotifications, 15_000);
    })();
</script>
