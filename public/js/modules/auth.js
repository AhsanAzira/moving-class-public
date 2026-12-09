(function () {
    function initLoginPasswordToggle() {
        const loginPassword = document.getElementById("loginPassword");
        const toggleLoginPassword = document.getElementById(
            "toggleLoginPassword",
        );
        if (!loginPassword || !toggleLoginPassword) return;

        const toggleLoginPasswordIcon = toggleLoginPassword.querySelector("i");
        toggleLoginPassword.addEventListener("click", () => {
            const visible = loginPassword.type === "text";
            loginPassword.type = visible ? "password" : "text";
            if (toggleLoginPasswordIcon) {
                toggleLoginPasswordIcon.className = visible
                    ? "bi bi-eye"
                    : "bi bi-eye-slash";
            }
            toggleLoginPassword.setAttribute(
                "aria-label",
                visible ? "Tampilkan kata sandi" : "Sembunyikan kata sandi",
            );
            toggleLoginPassword.title = visible
                ? "Tampilkan kata sandi"
                : "Sembunyikan kata sandi";
        });
    }

    document.addEventListener("DOMContentLoaded", () => {
        initLoginPasswordToggle();
    });
})();
