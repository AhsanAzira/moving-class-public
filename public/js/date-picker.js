(() => {
    const initialized = new WeakSet();
    const dateFormatter = new Intl.DateTimeFormat("id-ID", {
        day: "numeric",
        month: "long",
        year: "numeric",
    });
    const weekdayFormatter = new Intl.DateTimeFormat("id-ID", {
        weekday: "long",
    });
    const monthFormatter = new Intl.DateTimeFormat("id-ID", { month: "long" });
    let nextId = 0;

    function dateAt(year, month, day) {
        const date = new Date(0);
        date.setHours(0, 0, 0, 0);
        date.setFullYear(year, month, day);
        return date;
    }

    function parseDate(value) {
        const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(value || "");
        if (!match) return null;
        const date = dateAt(
            Number(match[1]),
            Number(match[2]) - 1,
            Number(match[3]),
        );
        return date.getFullYear() === Number(match[1]) &&
            date.getMonth() === Number(match[2]) - 1 &&
            date.getDate() === Number(match[3])
            ? date
            : null;
    }

    function toIsoDate(date) {
        const year = String(date.getFullYear()).padStart(4, "0");
        const month = String(date.getMonth() + 1).padStart(2, "0");
        const day = String(date.getDate()).padStart(2, "0");
        return `${year}-${month}-${day}`;
    }

    function sameMonth(left, right) {
        return (
            left.getFullYear() === right.getFullYear() &&
            left.getMonth() === right.getMonth()
        );
    }

    function initDate(input) {
        if (initialized.has(input) || input.dataset.nativeDate !== undefined)
            return;
        initialized.add(input);

        const wrapper = document.createElement("div");
        wrapper.className = "custom-date-control";
        const floatingPopup = Boolean(
            input.closest(
                "#scheduleActionsModal .schedule-delete-panel > .modal-body",
            ),
        );
        if (floatingPopup) wrapper.classList.add("is-floating");
        input.parentNode.insertBefore(wrapper, input);
        wrapper.append(input);

        const button = document.createElement("button");
        button.type = "button";
        button.className = `custom-date-button ${Array.from(input.classList)
            .filter((className) => className.endsWith("-sm"))
            .join(" ")}`.trim();
        button.setAttribute("role", "combobox");
        button.setAttribute("aria-haspopup", "dialog");
        button.setAttribute("aria-expanded", "false");
        button.setAttribute(
            "aria-controls",
            `${input.id || `date-${++nextId}`}-calendar`,
        );
        button.setAttribute(
            "aria-label",
            Array.from(input.labels || [])
                .map((label) => label.textContent.trim())
                .filter(Boolean)
                .join(" ") || "Pilih tanggal",
        );

        const value = document.createElement("span");
        value.className = "custom-date-value";
        const icon = document.createElement("i");
        icon.className = "bi bi-calendar3 custom-date-icon";
        icon.setAttribute("aria-hidden", "true");
        button.append(value, icon);

        const popup = document.createElement("div");
        popup.id = button.getAttribute("aria-controls");
        popup.className = "custom-date-popup";
        popup.setAttribute("role", "dialog");
        popup.setAttribute("aria-label", "Pilih tanggal");
        popup.hidden = true;
        wrapper.append(button, popup);

        input.classList.add("custom-date-native");
        input.tabIndex = -1;
        input.setAttribute("aria-hidden", "true");

        let viewDate = parseDate(input.value) || new Date();
        let focusedDate = parseDate(input.value);
        let choosingMonthYear = false;

        function allowed(date) {
            const isoDate = toIsoDate(date);
            if (input.min && isoDate < input.min) return false;
            if (input.max && isoDate > input.max) return false;
            return !(
                input.hasAttribute("data-weekday-only") &&
                (date.getDay() === 0 || date.getDay() === 6)
            );
        }

        function updateButton() {
            const selectedDate = parseDate(input.value);
            value.textContent = selectedDate
                ? dateFormatter.format(selectedDate)
                : "Pilih tanggal";
            button.disabled = input.disabled;
            button.title = selectedDate
                ? dateFormatter.format(selectedDate)
                : "Pilih tanggal";
        }

        function close(restoreFocus = false) {
            popup.hidden = true;
            button.setAttribute("aria-expanded", "false");
            wrapper.classList.remove("is-open");
            button.removeAttribute("aria-invalid");
            if (restoreFocus) button.focus();
        }

        function changeMonth(amount) {
            viewDate = dateAt(
                viewDate.getFullYear(),
                viewDate.getMonth() + amount,
                1,
            );
            render();
        }

        function positionPopup() {
            if (popup.hidden) return;

            const buttonRect = button.getBoundingClientRect();
            const popupRect = popup.getBoundingClientRect();
            const viewportWidth = document.documentElement.clientWidth;
            const viewportHeight = document.documentElement.clientHeight;
            const margin = 8;
            if (floatingPopup) {
                const overflowsRight =
                    buttonRect.left + popupRect.width > viewportWidth - margin;
                const fitsWhenRightAligned =
                    buttonRect.right - popupRect.width >= margin;
                const centeredLeft =
                    (buttonRect.left + buttonRect.right - popupRect.width) / 2;
                const fitsWhenCentered =
                    centeredLeft >= margin &&
                    centeredLeft + popupRect.width <= viewportWidth - margin;
                const left =
                    overflowsRight && fitsWhenRightAligned
                        ? buttonRect.right - popupRect.width
                        : overflowsRight &&
                            !fitsWhenRightAligned &&
                            fitsWhenCentered
                          ? centeredLeft
                          : Math.min(
                                Math.max(buttonRect.left, margin),
                                Math.max(
                                    margin,
                                    viewportWidth - popupRect.width - margin,
                                ),
                            );
                const spaceBelow = viewportHeight - buttonRect.bottom;
                const spaceAbove = buttonRect.top;
                const top =
                    spaceBelow >= popupRect.height + 6
                        ? buttonRect.bottom + 6
                        : spaceAbove >= popupRect.height + 6
                          ? buttonRect.top - popupRect.height - 6
                          : Math.min(
                                buttonRect.bottom + 6,
                                Math.max(
                                    margin,
                                    viewportHeight - popupRect.height - margin,
                                ),
                            );
                popup.style.left = `${left}px`;
                popup.style.top = `${top}px`;
                return;
            }
            const overflowsRight =
                buttonRect.left + popupRect.width > viewportWidth - margin;
            const fitsWhenRightAligned =
                buttonRect.right - popupRect.width >= margin;
            const centeredLeft =
                (buttonRect.left + buttonRect.right - popupRect.width) / 2;
            const fitsWhenCentered =
                centeredLeft >= margin &&
                centeredLeft + popupRect.width <= viewportWidth - margin;
            wrapper.classList.toggle(
                "opens-left",
                overflowsRight && fitsWhenRightAligned,
            );
            wrapper.classList.toggle(
                "opens-centered",
                overflowsRight && !fitsWhenRightAligned && fitsWhenCentered,
            );

            const spaceBelow = viewportHeight - buttonRect.bottom;
            const spaceAbove = buttonRect.top;
            const popupSpace = popupRect.height + 6;
            wrapper.classList.toggle(
                "opens-up",
                spaceBelow < popupSpace && spaceAbove >= popupSpace,
            );
        }

        function focusDate(date) {
            const label =
                weekdayFormatter.format(date) +
                ", " +
                dateFormatter.format(date);
            const target =
                Array.from(popup.querySelectorAll(".custom-date-day")).find(
                    (day) =>
                        day.getAttribute("aria-label") === label &&
                        !day.disabled,
                ) || popup.querySelector(".custom-date-day:not(:disabled)");
            popup.querySelectorAll(".custom-date-day").forEach((day) => {
                day.tabIndex = day === target ? 0 : -1;
            });
            target?.focus();
        }

        function moveMonthFrom(date, amount) {
            const monthDate = dateAt(
                date.getFullYear(),
                date.getMonth() + amount,
                1,
            );
            const targetDate = dateAt(
                monthDate.getFullYear(),
                monthDate.getMonth(),
                Math.min(
                    date.getDate(),
                    dateAt(
                        monthDate.getFullYear(),
                        monthDate.getMonth() + 1,
                        0,
                    ).getDate(),
                ),
            );
            viewDate = monthDate;
            focusedDate = targetDate;
            render();
            focusDate(targetDate);
        }

        function selectDate(date) {
            if (!allowed(date)) return;
            input.value = toIsoDate(date);
            input.dispatchEvent(new Event("input", { bubbles: true }));
            input.dispatchEvent(new Event("change", { bubbles: true }));
            updateButton();
            close(true);
        }

        function render() {
            popup.replaceChildren();
            const header = document.createElement("div");
            header.className = "custom-date-header";
            const previous = document.createElement("button");
            previous.type = "button";
            previous.className = "custom-date-nav";
            previous.setAttribute("aria-label", "Bulan sebelumnya");
            previous.innerHTML =
                '<i class="bi bi-chevron-left" aria-hidden="true"></i>';
            previous.addEventListener("click", () => {
                changeMonth(-1);
                popup.querySelector('[aria-label="Bulan sebelumnya"]').focus();
            });

            const title = document.createElement("button");
            title.type = "button";
            title.className = "custom-date-month";
            title.setAttribute("aria-expanded", String(choosingMonthYear));
            title.setAttribute("aria-label", "Pilih bulan dan tahun");
            title.textContent = new Intl.DateTimeFormat("id-ID", {
                month: "long",
                year: "numeric",
            }).format(viewDate);
            title.addEventListener("click", () => {
                choosingMonthYear = !choosingMonthYear;
                render();
                if (choosingMonthYear)
                    popup.querySelector(".custom-date-year").focus();
            });

            const next = document.createElement("button");
            next.type = "button";
            next.className = "custom-date-nav";
            next.setAttribute("aria-label", "Bulan berikutnya");
            next.innerHTML =
                '<i class="bi bi-chevron-right" aria-hidden="true"></i>';
            next.addEventListener("click", () => {
                changeMonth(1);
                popup.querySelector('[aria-label="Bulan berikutnya"]').focus();
            });
            header.append(previous, title, next);

            const monthYearPicker = document.createElement("div");
            monthYearPicker.className = "custom-date-month-picker";
            monthYearPicker.hidden = !choosingMonthYear;
            const yearInput = document.createElement("input");
            yearInput.className = "custom-date-year";
            yearInput.type = "text";
            yearInput.inputMode = "numeric";
            yearInput.setAttribute("aria-label", "Tahun");
            yearInput.value = String(viewDate.getFullYear());
            const yearControl = document.createElement("div");
            yearControl.className = "custom-date-year-control";
            function updateYear() {
                const year = Number(yearInput.value);
                if (!Number.isInteger(year) || year < 1 || year > 9999)
                    return false;
                viewDate = dateAt(year, viewDate.getMonth(), 1);
                title.textContent = new Intl.DateTimeFormat("id-ID", {
                    month: "long",
                    year: "numeric",
                }).format(viewDate);
                months
                    .querySelectorAll(".custom-date-month-option")
                    .forEach((monthButton, month) => {
                        monthButton.classList.toggle(
                            "is-selected",
                            month === viewDate.getMonth(),
                        );
                    });
                return true;
            }
            function stepYear(amount) {
                const currentYear = Number(yearInput.value);
                const year =
                    Number.isInteger(currentYear) &&
                    currentYear >= 1 &&
                    currentYear <= 9999
                        ? currentYear
                        : viewDate.getFullYear();
                yearInput.value = String(
                    Math.min(9999, Math.max(1, year + amount)),
                );
                updateYear();
            }
            yearInput.addEventListener("keydown", (event) => {
                if (event.key === "Enter") {
                    event.preventDefault();
                    yearInput.blur();
                }
            });
            const yearSteppers = document.createElement("span");
            yearSteppers.className = "custom-date-year-steppers";
            [
                ["Tahun berikutnya", 1, "bi-chevron-up"],
                ["Tahun sebelumnya", -1, "bi-chevron-down"],
            ].forEach(([label, amount, iconName]) => {
                const stepButton = document.createElement("button");
                stepButton.type = "button";
                stepButton.className = "custom-date-year-step";
                stepButton.setAttribute("aria-label", label);
                stepButton.innerHTML = `<i class="bi ${iconName}" aria-hidden="true"></i>`;
                stepButton.addEventListener("click", () => {
                    stepYear(amount);
                    yearInput.focus();
                });
                yearSteppers.append(stepButton);
            });
            const months = document.createElement("div");
            months.className = "custom-date-month-grid";
            for (let month = 0; month < 12; month += 1) {
                const monthButton = document.createElement("button");
                monthButton.type = "button";
                monthButton.className = "custom-date-month-option";
                monthButton.textContent = monthFormatter.format(
                    dateAt(viewDate.getFullYear(), month, 1),
                );
                monthButton.classList.toggle(
                    "is-selected",
                    month === viewDate.getMonth(),
                );
                monthButton.addEventListener("click", () => {
                    const year = Number(yearInput.value);
                    if (!Number.isInteger(year) || year < 1 || year > 9999) {
                        yearInput.focus();
                        return;
                    }
                    viewDate = dateAt(year, month, 1);
                    focusedDate = dateAt(year, month, 1);
                    choosingMonthYear = false;
                    render();
                    focusDate(focusedDate);
                });
                months.append(monthButton);
            }
            yearControl.append(yearInput, yearSteppers);
            monthYearPicker.append(yearControl, months);
            yearInput.addEventListener("input", updateYear);
            yearInput.addEventListener("change", () => {
                if (!updateYear()) {
                    yearInput.value = String(viewDate.getFullYear());
                }
            });

            const grid = document.createElement("div");
            grid.className = "custom-date-grid";
            grid.setAttribute("role", "grid");
            ["Min", "Sen", "Sel", "Rab", "Kam", "Jum", "Sab"].forEach((day) => {
                const heading = document.createElement("span");
                heading.className = "custom-date-weekday";
                heading.setAttribute("role", "columnheader");
                heading.textContent = day;
                grid.append(heading);
            });

            const firstDay = dateAt(
                viewDate.getFullYear(),
                viewDate.getMonth(),
                1,
            );
            const gridStart = dateAt(
                viewDate.getFullYear(),
                viewDate.getMonth(),
                1 - firstDay.getDay(),
            );
            const selected = parseDate(input.value);
            const today = new Date();
            today.setHours(0, 0, 0, 0);

            for (let index = 0; index < 42; index += 1) {
                const date = dateAt(
                    gridStart.getFullYear(),
                    gridStart.getMonth(),
                    gridStart.getDate() + index,
                );
                const dayButton = document.createElement("button");
                dayButton.type = "button";
                dayButton.className = "custom-date-day";
                dayButton.textContent = String(date.getDate());
                dayButton.setAttribute("role", "gridcell");
                dayButton.setAttribute(
                    "aria-label",
                    weekdayFormatter.format(date) +
                        ", " +
                        dateFormatter.format(date),
                );
                dayButton.setAttribute(
                    "aria-selected",
                    String(
                        Boolean(
                            selected && toIsoDate(selected) === toIsoDate(date),
                        ),
                    ),
                );
                dayButton.disabled = !allowed(date);
                dayButton.tabIndex =
                    focusedDate && toIsoDate(focusedDate) === toIsoDate(date)
                        ? 0
                        : -1;
                if (!sameMonth(date, viewDate))
                    dayButton.classList.add("is-outside");
                if (toIsoDate(date) === toIsoDate(today))
                    dayButton.classList.add("is-today");
                if (selected && toIsoDate(selected) === toIsoDate(date))
                    dayButton.classList.add("is-selected");
                if (focusedDate && toIsoDate(focusedDate) === toIsoDate(date))
                    dayButton.classList.add("is-focused");
                dayButton.addEventListener("click", () => selectDate(date));
                dayButton.addEventListener("focus", () => {
                    focusedDate = date;
                    popup
                        .querySelectorAll(".custom-date-day.is-focused")
                        .forEach((item) => {
                            item.classList.remove("is-focused");
                        });
                    dayButton.classList.add("is-focused");
                });
                dayButton.addEventListener("keydown", (event) => {
                    let offset = 0;
                    if (event.key === "ArrowRight") offset = 1;
                    else if (event.key === "ArrowLeft") offset = -1;
                    else if (event.key === "ArrowDown") offset = 7;
                    else if (event.key === "ArrowUp") offset = -7;
                    else if (event.key === "Home") offset = -date.getDay();
                    else if (event.key === "End") offset = 6 - date.getDay();
                    else if (event.key === "PageDown") {
                        event.preventDefault();
                        moveMonthFrom(date, event.shiftKey ? 12 : 1);
                        return;
                    } else if (event.key === "PageUp") {
                        event.preventDefault();
                        moveMonthFrom(date, event.shiftKey ? -12 : -1);
                        return;
                    } else if (event.key === "Escape") {
                        event.preventDefault();
                        close(true);
                        return;
                    } else {
                        return;
                    }
                    event.preventDefault();
                    let nextDate = dateAt(
                        date.getFullYear(),
                        date.getMonth(),
                        date.getDate() + offset,
                    );
                    const direction = Math.sign(offset);
                    for (
                        let attempts = 0;
                        !allowed(nextDate) && attempts < 7;
                        attempts += 1
                    ) {
                        nextDate = dateAt(
                            nextDate.getFullYear(),
                            nextDate.getMonth(),
                            nextDate.getDate() + direction,
                        );
                    }
                    if (!allowed(nextDate)) return;
                    if (!sameMonth(nextDate, viewDate))
                        viewDate = dateAt(
                            nextDate.getFullYear(),
                            nextDate.getMonth(),
                            1,
                        );
                    focusedDate = nextDate;
                    render();
                    focusDate(nextDate);
                });
                grid.append(dayButton);
            }

            const footer = document.createElement("div");
            footer.className = "custom-date-footer";
            const todayButton = document.createElement("button");
            todayButton.type = "button";
            todayButton.className = "custom-date-today";
            todayButton.textContent = "Hari ini";
            todayButton.disabled = !allowed(today);
            todayButton.addEventListener("click", () => selectDate(today));
            footer.append(todayButton);
            grid.hidden = choosingMonthYear;
            footer.hidden = choosingMonthYear;
            popup.append(header, monthYearPicker, grid, footer);
            positionPopup();
        }

        function open() {
            if (input.disabled) return;
            updateButton();
            const selected = parseDate(input.value);
            viewDate = selected || new Date();
            focusedDate =
                selected ||
                dateAt(viewDate.getFullYear(), viewDate.getMonth(), 1);
            render();
            popup.hidden = false;
            button.setAttribute("aria-expanded", "true");
            wrapper.classList.add("is-open");
            positionPopup();
            const focusTarget =
                popup.querySelector(
                    ".custom-date-day.is-selected:not(:disabled)",
                ) ||
                popup.querySelector(
                    ".custom-date-day.is-today:not(:disabled)",
                ) ||
                popup.querySelector(".custom-date-day:not(:disabled)");
            popup.querySelectorAll(".custom-date-day").forEach((day) => {
                day.tabIndex = day === focusTarget ? 0 : -1;
            });
            focusTarget?.focus();
        }

        popup.addEventListener("keydown", (event) => {
            if (event.key === "Escape") {
                event.preventDefault();
                close(true);
            }
        });
        popup.addEventListener("click", (event) => event.stopPropagation());
        window.addEventListener("resize", positionPopup);
        if (floatingPopup)
            window.addEventListener("scroll", positionPopup, true);

        button.addEventListener("click", () => {
            if (popup.hidden) open();
            else close();
        });
        button.addEventListener("keydown", (event) => {
            if (
                event.key === "ArrowDown" ||
                event.key === "Enter" ||
                event.key === " "
            ) {
                event.preventDefault();
                open();
            }
        });
        Array.from(input.labels || []).forEach((label) => {
            label.addEventListener("click", (event) => {
                event.preventDefault();
                button.focus();
                open();
            });
        });
        input.addEventListener("change", updateButton);
        input.addEventListener("date-picker:refresh", updateButton);
        input.addEventListener("invalid", (event) => {
            event.preventDefault();
            button.setAttribute("aria-invalid", "true");
            button.focus();
            open();
        });
        input.form?.addEventListener("reset", () =>
            requestAnimationFrame(updateButton),
        );

        new MutationObserver(() => {
            updateButton();
            if (!popup.hidden) render();
        }).observe(input, {
            attributes: true,
            attributeFilter: [
                "disabled",
                "min",
                "max",
                "required",
                "data-weekday-only",
            ],
        });

        updateButton();
    }

    function init() {
        document
            .querySelectorAll('input[type="date"].form-control')
            .forEach(initDate);
        document.addEventListener("shown.bs.modal", (event) => {
            if (!(event.target instanceof Element)) return;
            event.target
                .querySelectorAll('input[type="date"].form-control')
                .forEach((input) => {
                    input.dispatchEvent(new Event("date-picker:refresh"));
                });
        });
        document.addEventListener("click", (event) => {
            const eventPath = event.composedPath();
            document
                .querySelectorAll(".custom-date-control.is-open")
                .forEach((wrapper) => {
                    if (
                        !eventPath.includes(wrapper) &&
                        !wrapper.contains(event.target)
                    ) {
                        wrapper.querySelector(".custom-date-popup").hidden =
                            true;
                        wrapper
                            .querySelector(".custom-date-button")
                            .setAttribute("aria-expanded", "false");
                        wrapper.classList.remove("is-open");
                    }
                });
        });
        new MutationObserver((mutations) => {
            mutations.forEach((mutation) => {
                mutation.addedNodes.forEach((node) => {
                    if (!(node instanceof Element)) return;
                    if (node.matches('input[type="date"].form-control'))
                        initDate(node);
                    node.querySelectorAll(
                        'input[type="date"].form-control',
                    ).forEach(initDate);
                });
            });
        }).observe(document.body, { childList: true, subtree: true });
    }

    if (document.readyState === "loading") {
        document.addEventListener("DOMContentLoaded", init, { once: true });
    } else {
        init();
    }
})();
