(() => {
    const enhancedSelects = new WeakMap();
    let nextSelectId = 0;

    window.refreshCustomSelect = (select) => {
        enhancedSelects.get(select)?.refresh();
    };

    function optionLabel(option) {
        return option.textContent.trim();
    }

    function initSelect(select) {
        if (
            enhancedSelects.has(select) ||
            select.multiple ||
            select.size > 1 ||
            select.dataset.nativeSelect !== undefined
        ) {
            return;
        }

        const wrapper = document.createElement("div");
        wrapper.className = "custom-select-control";
        select.parentNode.insertBefore(wrapper, select);
        wrapper.append(select);

        const button = document.createElement("button");
        button.type = "button";
        button.className = `custom-select-button ${Array.from(select.classList)
            .filter((className) => className.startsWith("form-select-"))
            .join(" ")}`.trim();
        button.setAttribute("role", "combobox");
        button.setAttribute("aria-haspopup", "listbox");
        button.setAttribute("aria-expanded", "false");
        button.setAttribute(
            "aria-controls",
            `${select.id || `select-${++nextSelectId}`}-options`,
        );
        button.setAttribute(
            "aria-label",
            Array.from(select.labels || [])
                .map((label) => label.textContent.trim())
                .filter(Boolean)
                .join(" ") || "Pilih opsi",
        );

        const value = document.createElement("span");
        value.className = "custom-select-value";
        const chevron = document.createElement("i");
        chevron.className = "bi bi-chevron-down custom-select-chevron";
        chevron.setAttribute("aria-hidden", "true");
        button.append(value, chevron);

        const list = document.createElement("div");
        list.id = button.getAttribute("aria-controls");
        list.className = "custom-select-options";
        list.setAttribute("role", "listbox");
        list.hidden = true;
        const searchable = select.dataset.searchable !== undefined;
        let dropdown;
        let search;
        if (searchable) {
            dropdown = document.createElement("div");
            dropdown.className = "custom-select-dropdown";
            dropdown.hidden = true;
            search = document.createElement("input");
            search.type = "search";
            search.className = "form-control custom-select-search";
            search.placeholder = "Cari dosen...";
            search.setAttribute("aria-label", "Cari dosen");
            search.setAttribute("autocomplete", "off");
            dropdown.append(search, list);
        }

        select.classList.add("custom-select-native");
        select.tabIndex = -1;
        select.setAttribute("aria-hidden", "true");
        wrapper.append(button, searchable ? dropdown : list);

        let activeIndex = -1;
        let typeahead = "";
        let typeaheadTimer;

        function options() {
            return Array.from(
                list.querySelectorAll(".custom-select-option"),
            ).filter((item) => !item.hidden);
        }

        function filterOptions() {
            if (!search) return;
            const query = search.value.trim().toLocaleLowerCase();
            let visibleCount = 0;
            list.querySelectorAll(".custom-select-option").forEach((item) => {
                item.hidden = !item.textContent
                    .trim()
                    .toLocaleLowerCase()
                    .includes(query);
                if (!item.hidden) visibleCount += 1;
            });
            list.querySelectorAll(".custom-select-group").forEach((group) => {
                group.hidden = !group.querySelector(
                    ".custom-select-option:not([hidden])",
                );
            });
            let empty = list.querySelector(".custom-select-empty");
            if (!visibleCount) {
                if (!empty) {
                    empty = document.createElement("div");
                    empty.className = "custom-select-empty";
                    empty.setAttribute("role", "status");
                    empty.textContent = "Dosen tidak ditemukan";
                    list.append(empty);
                }
            } else {
                empty?.remove();
            }
        }

        function updateButton() {
            const selected = select.selectedOptions[0];
            value.textContent = selected ? optionLabel(selected) : "";
            button.disabled = select.disabled;
            button.setAttribute("aria-required", String(select.required));
            button.title = value.textContent;
        }

        function close({ restoreFocus = false } = {}) {
            list.hidden = true;
            if (dropdown) dropdown.hidden = true;
            button.setAttribute("aria-expanded", "false");
            wrapper.classList.remove("is-open");
            if (restoreFocus) button.focus();
        }

        function choose(option) {
            if (!option || option.disabled) return;
            select.value = option.value;
            if (search) {
                search.value = "";
                filterOptions();
            }
            select.dispatchEvent(new Event("input", { bubbles: true }));
            select.dispatchEvent(new Event("change", { bubbles: true }));
            button.removeAttribute("aria-invalid");
            updateButton();
            close({ restoreFocus: true });
        }

        function setActive(index, focus = true) {
            const items = options();
            const enabled = items.filter((item) => !item.disabled);
            if (!enabled.length) return;
            const item =
                enabled[Math.max(0, Math.min(index, enabled.length - 1))];
            activeIndex = enabled.indexOf(item);
            items.forEach((candidate) => {
                candidate.classList.toggle("is-active", candidate === item);
                candidate.tabIndex = candidate === item ? 0 : -1;
            });
            if (focus) item.focus();
            item.scrollIntoView({ block: "nearest" });
        }

        function open(index = -1) {
            if (select.disabled) return;
            if (dropdown) dropdown.hidden = false;
            list.hidden = false;
            button.setAttribute("aria-expanded", "true");
            wrapper.classList.add("is-open");
            const selectedIndex = options().findIndex(
                (item) => item.dataset.value === select.value,
            );
            if (index >= 0) setActive(index);
            else if (search) search.focus();
            else setActive(Math.max(selectedIndex, 0));
        }

        function renderOptions() {
            list.replaceChildren();
            Array.from(select.children).forEach((child) => {
                if (child.tagName === "OPTGROUP") {
                    const group = document.createElement("div");
                    group.className = "custom-select-group";
                    group.setAttribute("role", "group");
                    group.setAttribute("aria-label", child.label);
                    const label = document.createElement("div");
                    label.className = "custom-select-group-label";
                    label.textContent = child.label;
                    group.append(label);
                    Array.from(child.children).forEach((option) => {
                        group.append(createOption(option, child.disabled));
                    });
                    list.append(group);
                } else if (child.tagName === "OPTION") {
                    list.append(createOption(child, false));
                }
            });
            filterOptions();
            updateButton();
        }

        function createOption(option, groupDisabled) {
            const item = document.createElement("button");
            item.type = "button";
            item.className = "custom-select-option";
            item.setAttribute("role", "option");
            item.dataset.value = option.value;
            item.textContent = optionLabel(option);
            item.disabled = option.disabled || groupDisabled;
            item.hidden = option.hidden;
            item.setAttribute("aria-selected", String(option.selected));
            item.tabIndex = -1;
            item.addEventListener("click", () => choose(option));
            return item;
        }

        button.addEventListener("click", () => {
            if (list.hidden) open();
            else close();
        });

        search?.addEventListener("input", filterOptions);
        search?.addEventListener("keydown", (event) => {
            if (event.key === "ArrowDown") {
                event.preventDefault();
                setActive(0);
            } else if (event.key === "Escape") {
                close({ restoreFocus: true });
            }
        });

        Array.from(select.labels || []).forEach((label) => {
            label.addEventListener("click", (event) => {
                event.preventDefault();
                button.focus();
                open();
            });
        });

        button.addEventListener("keydown", (event) => {
            if (event.key === "ArrowDown" || event.key === "ArrowUp") {
                event.preventDefault();
                open(event.key === "ArrowDown" ? 0 : options().length - 1);
            } else if (event.key === "Enter" || event.key === " ") {
                event.preventDefault();
                if (list.hidden) open();
                else
                    choose(
                        options().find((item) =>
                            item.classList.contains("is-active"),
                        ),
                    );
            }
        });

        list.addEventListener("keydown", (event) => {
            const enabled = options().filter((item) => !item.disabled);
            const current = enabled.findIndex((item) =>
                item.classList.contains("is-active"),
            );
            if (event.key === "ArrowDown" || event.key === "ArrowUp") {
                event.preventDefault();
                setActive(current + (event.key === "ArrowDown" ? 1 : -1));
            } else if (event.key === "Home" || event.key === "End") {
                event.preventDefault();
                setActive(event.key === "Home" ? 0 : enabled.length - 1);
            } else if (event.key === "Enter" || event.key === " ") {
                event.preventDefault();
                choose(enabled[current]);
            } else if (event.key === "Escape" || event.key === "Tab") {
                close({ restoreFocus: event.key === "Escape" });
            } else if (
                event.key.length === 1 &&
                !event.ctrlKey &&
                !event.metaKey
            ) {
                typeahead += event.key.toLocaleLowerCase();
                clearTimeout(typeaheadTimer);
                typeaheadTimer = setTimeout(() => {
                    typeahead = "";
                }, 600);
                const match = enabled.findIndex((item) =>
                    item.textContent
                        .trim()
                        .toLocaleLowerCase()
                        .startsWith(typeahead),
                );
                if (match >= 0) {
                    event.preventDefault();
                    setActive(match);
                }
            }
        });

        select.addEventListener("change", renderOptions);
        select.addEventListener("invalid", (event) => {
            event.preventDefault();
            button.setAttribute("aria-invalid", "true");
            button.focus();
            open();
        });
        select.form?.addEventListener("reset", () => {
            requestAnimationFrame(renderOptions);
        });

        const observer = new MutationObserver(renderOptions);
        observer.observe(select, {
            attributes: true,
            attributeFilter: ["disabled", "hidden", "required"],
            childList: true,
            subtree: true,
            characterData: true,
        });

        enhancedSelects.set(select, {
            wrapper,
            observer,
            refresh: renderOptions,
        });
        renderOptions();
    }

    function init() {
        document.querySelectorAll("select.form-select").forEach(initSelect);
        document.addEventListener("click", (event) => {
            document
                .querySelectorAll(".custom-select-control.is-open")
                .forEach((wrapper) => {
                    if (!wrapper.contains(event.target)) {
                        wrapper
                            .querySelector(".custom-select-button")
                            ?.setAttribute("aria-expanded", "false");
                        wrapper.querySelector(".custom-select-options").hidden =
                            true;
                        const dropdown = wrapper.querySelector(
                            ".custom-select-dropdown",
                        );
                        if (dropdown) dropdown.hidden = true;
                        wrapper.classList.remove("is-open");
                    }
                });
        });
        new MutationObserver((mutations) => {
            mutations.forEach((mutation) => {
                mutation.addedNodes.forEach((node) => {
                    if (!(node instanceof Element)) return;
                    if (node.matches("select.form-select")) initSelect(node);
                    node.querySelectorAll("select.form-select").forEach(
                        initSelect,
                    );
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
