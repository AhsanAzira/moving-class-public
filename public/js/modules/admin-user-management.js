(function () {
    function initAdminNameEditor() {
        const modalElement = document.getElementById("editAdminNameModal");
        const form = document.getElementById("editAdminNameForm");
        const nameInput = document.getElementById("editAdminName");

        if (!modalElement || !form || !nameInput || !window.bootstrap) return;

        const modal = window.bootstrap.Modal.getOrCreateInstance(modalElement);
        document.querySelectorAll("[data-edit-admin]").forEach((button) => {
            button.addEventListener("click", () => {
                form.action = button.dataset.updateUrl;
                nameInput.value = button.dataset.adminName || "";
                modal.show();
                nameInput.focus();
            });
        });
    }

    document.addEventListener("DOMContentLoaded", initAdminNameEditor);
})();
