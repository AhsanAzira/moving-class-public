(function () {
    function initThemeToggle() {
        document.querySelectorAll("[data-theme-toggle]").forEach((toggle) => {
            const updateToggle = () => {
                const isDark =
                    document.documentElement.dataset.theme === "dark";
                toggle.setAttribute("aria-pressed", String(isDark));
                toggle.setAttribute(
                    "aria-label",
                    isDark ? "Aktifkan mode terang" : "Aktifkan mode gelap",
                );
                toggle.title = isDark
                    ? "Aktifkan mode terang"
                    : "Aktifkan mode gelap";
            };

            updateToggle();
            toggle.addEventListener("click", () => {
                const isDark =
                    document.documentElement.dataset.theme !== "dark";
                document.documentElement.dataset.theme = isDark
                    ? "dark"
                    : "light";
                localStorage.setItem(
                    "moving-class-theme",
                    isDark ? "dark" : "light",
                );
                updateToggle();
            });
        });
    }

    document.addEventListener("DOMContentLoaded", initThemeToggle);
})();
