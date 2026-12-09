(function () {
    function initConfirmationCards() {
        const modalElement = document.getElementById("accountConfirmModal");
        const titleElement = document.getElementById("accountConfirmTitle");
        const messageElement = document.getElementById("accountConfirmMessage");
        const acceptButton = modalElement?.querySelector(
            "[data-confirm-accept]",
        );

        if (
            !modalElement ||
            !titleElement ||
            !messageElement ||
            !acceptButton ||
            !window.bootstrap
        )
            return;

        const modal = window.bootstrap.Modal.getOrCreateInstance(modalElement);
        let pendingForm = null;

        document.querySelectorAll("form[data-confirm-card]").forEach((form) => {
            form.addEventListener("submit", (event) => {
                event.preventDefault();
                pendingForm = form;
                titleElement.textContent =
                    form.dataset.confirmTitle || "Konfirmasi tindakan";
                messageElement.textContent =
                    form.dataset.confirmMessage ||
                    "Apakah Anda yakin ingin melanjutkan?";
                acceptButton.textContent =
                    form.dataset.confirmAccept || "Ya, lanjutkan";
                modal.show();
            });
        });

        acceptButton.addEventListener("click", () => {
            if (!pendingForm) return;
            const form = pendingForm;
            pendingForm = null;
            modal.hide();
            form.submit();
        });

        modalElement.addEventListener("hidden.bs.modal", () => {
            pendingForm = null;
        });
    }

    document.addEventListener("DOMContentLoaded", initConfirmationCards);
})();
