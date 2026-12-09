(() => {
    const formSelector = "form:not([data-native-validation])";
    const tooltipId = "form-validation-tooltip";
    const messages = {
        badInput: "Masukkan nilai dengan format yang benar.",
        patternMismatch: "Format isian belum sesuai.",
        rangeOverflow: "Nilai melebihi batas yang diperbolehkan.",
        rangeUnderflow: "Nilai kurang dari batas yang diperbolehkan.",
        stepMismatch: "Pilih nilai sesuai pilihan yang tersedia.",
        tooLong: "Isian terlalu panjang.",
        tooShort: "Isian terlalu pendek.",
        typeMismatch: "Masukkan format yang benar.",
        valueMissing: "Bagian ini wajib diisi.",
        customError: "Periksa kembali nilai yang dipilih.",
    };

    const tooltip = document.createElement("div");
    tooltip.id = tooltipId;
    tooltip.className = "form-validation-tooltip";
    tooltip.setAttribute("role", "alert");
    tooltip.setAttribute("aria-live", "assertive");
    tooltip.innerHTML = `
        <span class="form-validation-tooltip-icon" aria-hidden="true">
            <i class="bi bi-exclamation-lg"></i>
        </span>
        <span class="form-validation-tooltip-message"></span>`;
    tooltip.hidden = true;
    document.body.append(tooltip);

    let activeField = null;
    let positionFrame = null;

    function getMessage(field) {
        const key = Object.keys(messages).find((name) => field.validity[name]);
        if (key === "customError" && field.validationMessage)
            return field.validationMessage;
        return messages[key] || "Periksa kembali isian ini.";
    }

    function getInvalidFields(form) {
        return Array.from(form.elements).filter(
            (field) =>
                field.willValidate && !field.disabled && !field.validity.valid,
        );
    }

    function getVisibleControl(field) {
        const wrapper = field.closest(
            ".custom-select-control, .custom-date-control",
        );
        return (
            wrapper?.querySelector(
                ".custom-select-button, .custom-date-button",
            ) || field
        );
    }

    function setInvalidState(field, invalid) {
        field.classList.toggle("is-invalid", invalid);
        if (invalid) field.setAttribute("aria-invalid", "true");
        else field.removeAttribute("aria-invalid");

        const wrapper = field.closest(
            ".custom-select-control, .custom-date-control",
        );
        wrapper?.classList.toggle("is-invalid", invalid);
        const visibleControl = wrapper?.querySelector(
            ".custom-select-button, .custom-date-button",
        );
        visibleControl?.classList.toggle("is-invalid", invalid);
        if (invalid) visibleControl?.setAttribute("aria-invalid", "true");
        else visibleControl?.removeAttribute("aria-invalid");
    }

    function hideTooltip() {
        if (activeField) {
            const visibleControl = getVisibleControl(activeField);
            const describedBy = (
                visibleControl.getAttribute("aria-describedby") || ""
            )
                .split(/\s+/)
                .filter((id) => id && id !== tooltipId);
            if (describedBy.length)
                visibleControl.setAttribute(
                    "aria-describedby",
                    describedBy.join(" "),
                );
            else visibleControl.removeAttribute("aria-describedby");
        }
        tooltip.hidden = true;
        tooltip.classList.remove("opens-above");
        tooltip.style.removeProperty("--form-validation-arrow-left");
        activeField = null;
    }

    function positionTooltip(control) {
        const bounds = control.getBoundingClientRect();
        const gap = 10;
        const margin = 12;
        const viewport = window.visualViewport;
        const viewportLeft = viewport?.offsetLeft ?? 0;
        const viewportTop = viewport?.offsetTop ?? 0;
        const viewportWidth =
            viewport?.width ?? document.documentElement.clientWidth;
        const viewportHeight =
            viewport?.height ?? document.documentElement.clientHeight;
        const tooltipBounds = tooltip.getBoundingClientRect();
        const targetCenter = bounds.left + bounds.width / 2;
        const left = Math.max(
            viewportLeft + margin,
            Math.min(
                targetCenter - tooltipBounds.width / 2,
                viewportLeft + viewportWidth - tooltipBounds.width - margin,
            ),
        );
        const opensAbove =
            bounds.bottom + gap + tooltipBounds.height >
                viewportTop + viewportHeight - margin &&
            bounds.top - gap - tooltipBounds.height >= viewportTop + margin;
        const top = opensAbove
            ? bounds.top - tooltipBounds.height - gap
            : Math.min(
                  bounds.bottom + gap,
                  viewportTop + viewportHeight - tooltipBounds.height - margin,
              );
        const arrowLeft = Math.max(
            8,
            Math.min(targetCenter - left - 8, tooltipBounds.width - 24),
        );

        tooltip.style.left = `${left}px`;
        tooltip.style.top = `${Math.max(viewportTop + margin, top)}px`;
        tooltip.style.setProperty(
            "--form-validation-arrow-left",
            `${arrowLeft}px`,
        );
        tooltip.classList.toggle("opens-above", opensAbove);
    }

    function schedulePosition() {
        if (!activeField || positionFrame !== null) return;

        positionFrame = requestAnimationFrame(() => {
            positionFrame = null;
            if (activeField) positionTooltip(getVisibleControl(activeField));
        });
    }

    function showTooltip(field) {
        hideTooltip();
        activeField = field;
        const visibleControl = getVisibleControl(field);
        const describedBy = (
            visibleControl.getAttribute("aria-describedby") || ""
        )
            .split(/\s+/)
            .filter((id) => id && id !== tooltipId);
        visibleControl.setAttribute(
            "aria-describedby",
            [...describedBy, tooltipId].join(" "),
        );
        tooltip.querySelector(".form-validation-tooltip-message").textContent =
            getMessage(field);
        tooltip.hidden = false;
        positionTooltip(visibleControl);
        visibleControl.focus({ preventScroll: true });
        visibleControl.scrollIntoView({ behavior: "smooth", block: "nearest" });
        schedulePosition();
    }

    function initializeForm(form) {
        form.noValidate = true;

        form.addEventListener("submit", (event) => {
            if (event.defaultPrevented) return;

            const invalidFields = getInvalidFields(form);
            if (!invalidFields.length) {
                Array.from(form.elements).forEach((field) =>
                    setInvalidState(field, false),
                );
                hideTooltip();
                return;
            }

            event.preventDefault();
            Array.from(form.elements).forEach((field) =>
                setInvalidState(field, false),
            );
            setInvalidState(invalidFields[0], true);
            showTooltip(invalidFields[0]);
        });

        form.addEventListener("input", (event) =>
            refreshFieldState(event.target),
        );
        form.addEventListener("change", (event) =>
            refreshFieldState(event.target),
        );
    }

    function refreshFieldState(field) {
        if (
            !(
                field instanceof HTMLInputElement ||
                field instanceof HTMLSelectElement ||
                field instanceof HTMLTextAreaElement
            )
        ) {
            return;
        }

        const invalid = !field.disabled && !field.validity.valid;
        setInvalidState(field, invalid);
        if (activeField === field) hideTooltip();
    }

    document.addEventListener("pointerdown", (event) => {
        if (
            activeField &&
            !getVisibleControl(activeField).contains(event.target)
        )
            hideTooltip();
    });
    window.addEventListener("resize", schedulePosition);
    window.addEventListener("scroll", schedulePosition, true);
    window.visualViewport?.addEventListener("resize", schedulePosition);
    window.visualViewport?.addEventListener("scroll", schedulePosition);
    window.addEventListener("orientationchange", schedulePosition);
    document.addEventListener("keydown", (event) => {
        if (event.key === "Escape") hideTooltip();
    });

    document.querySelectorAll(formSelector).forEach(initializeForm);
})();
