(function () {
    function initPasswordToggles() {
        document
            .querySelectorAll("[data-password-toggle]")
            .forEach((toggle) => {
                const input = document.getElementById(
                    toggle.dataset.passwordToggle,
                );
                if (!input) return;

                const icon = toggle.querySelector("i");
                toggle.addEventListener("click", () => {
                    const visible = input.type === "text";
                    input.type = visible ? "password" : "text";

                    if (icon) {
                        icon.className = visible
                            ? "bi bi-eye"
                            : "bi bi-eye-slash";
                    }

                    const label = visible
                        ? "Tampilkan kata sandi"
                        : "Sembunyikan kata sandi";
                    toggle.setAttribute("aria-label", label);
                    toggle.title = label;
                });
            });
    }

    document.addEventListener("DOMContentLoaded", initPasswordToggles);
})();
