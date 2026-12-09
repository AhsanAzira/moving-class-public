(function () {
    function initMasterPanels() {
        let data = window.ScheduleData || {};
        const scheduleDataElement = document.getElementById("schedule-data");
        if (scheduleDataElement) {
            data = {
                ...data,
                ...JSON.parse(scheduleDataElement.textContent || "{}"),
            };
            window.ScheduleData = data;
        }
        const csrf = document.querySelector('meta[name="csrf-token"]')?.content;
        const byId = (id) => document.getElementById(id);
        const refreshMasterSelect = (select) =>
            window.refreshCustomSelect?.(select);
        const showMasterNotification = (message, title) => {
            const modal = byId("notificationModal");
            if (!modal || !window.bootstrap) {
                window.alert(message);
                return;
            }

            const titleElement = byId("notificationTitle");
            const messageElement = byId("notificationMessage");
            const iconElement = modal.querySelector(".modal-body i");
            if (titleElement) titleElement.textContent = title;
            if (messageElement) messageElement.textContent = message;
            if (iconElement) {
                iconElement.className =
                    title === "Berhasil"
                        ? "bi bi-check-circle-fill text-success fs-4"
                        : "bi bi-info-circle-fill text-warning fs-4";
            }

            const highestVisibleModal = [
                ...document.querySelectorAll(".modal.show"),
            ]
                .filter((visibleModal) => visibleModal !== modal)
                .reduce(
                    (highest, visibleModal) =>
                        Math.max(
                            highest,
                            Number.parseInt(
                                getComputedStyle(visibleModal).zIndex,
                                10,
                            ) || 1055,
                        ),
                    1040,
                );
            const notificationZIndex = highestVisibleModal + 20;
            modal.style.zIndex = String(notificationZIndex);
            modal.addEventListener(
                "shown.bs.modal",
                () => {
                    const backdrops =
                        document.querySelectorAll(".modal-backdrop");
                    const backdrop = backdrops[backdrops.length - 1];
                    if (backdrop)
                        backdrop.style.zIndex = String(notificationZIndex - 10);
                },
                { once: true },
            );
            modal.addEventListener(
                "hidden.bs.modal",
                () => modal.style.removeProperty("z-index"),
                { once: true },
            );
            window.bootstrap.Modal.getOrCreateInstance(modal).show();
        };
        const masterModeLabels = {
            add: "Tambah data baru",
            edit: "Perbarui data yang dipilih",
            delete: "Hapus data setelah konfirmasi",
        };
        let resetMasterPanel = () => {};
        const setMasterMode = (mode, root = document) => {
            root.querySelectorAll("[data-master-mode]").forEach((item) => {
                item.classList.toggle(
                    "active",
                    item.dataset.masterMode === mode,
                );
            });
            root.querySelectorAll(".master-add-panel").forEach((panel) =>
                panel.classList.toggle("d-none", mode !== "add"),
            );
            root.querySelectorAll(".master-edit-panel").forEach((panel) =>
                panel.classList.toggle("d-none", mode !== "edit"),
            );
            root.querySelectorAll(".master-delete-panel").forEach((panel) =>
                panel.classList.toggle("d-none", mode !== "delete"),
            );
            const label = root.querySelector("#masterModeLabel");
            if (label)
                label.textContent =
                    masterModeLabels[mode] || masterModeLabels.add;
        };
        const resetMasterPanelSafely = (pane, force = false) => {
            try {
                resetMasterPanel(pane, force);
            } catch (error) {
                console.error("Gagal mereset panel master data.", error);
            }
        };

        function initializeFixedProdiEditForms(pane) {
            [
                ["[data-mk-edit-form]", "[data-mk-prodi-select]"],
                ["[data-rombel-edit-form]", "[data-rombel-prodi-select]"],
            ].forEach(([formSelector, prodiSelector]) => {
                const form = pane.querySelector(formSelector);
                const prodiSelect = form?.querySelector(prodiSelector);
                const fixedProdi = prodiSelect?.dataset.fixedProdi;
                if (!fixedProdi) return;

                prodiSelect.value = fixedProdi;
                prodiSelect.dispatchEvent(
                    new Event("change", { bubbles: true }),
                );
                refreshMasterSelect(prodiSelect);
            });
        }

        document.querySelectorAll("[data-master-mode]").forEach((button) => {
            button.addEventListener("click", () => {
                const mode = button.dataset.masterMode;
                const activePane = document.querySelector(
                    ".master-tab-content .tab-pane.active",
                );
                const shouldReset =
                    activePane && !button.classList.contains("active");
                if (shouldReset) resetMasterPanelSafely(activePane);
                setMasterMode(mode);
                if (mode === "edit" && shouldReset)
                    initializeFixedProdiEditForms(activePane);
            });
        });

        const masterRows = {
            prodi: data.prodi || [],
            rombel: data.masterRombel || data.rombel || [],
            ruangan: data.ruangan || [],
            dosen: data.masterDosen || data.dosen || [],
            mk: data.mataKuliah || [],
        };

        const masterRowForSelect = (select) => {
            const type = select.name.replace("id_", "").replace("id_mk", "mk");
            return (masterRows[type] || []).find(
                (item) => String(item[select.name]) === select.value,
            );
        };

        const getLocationTypeValue = (form) =>
            form.querySelector('[name="jenis_tempat"]').value;

        const setMasterField = (form, name, value) => {
            if (name === "metode") {
                let values = Array.isArray(value)
                    ? value
                    : [value].filter(Boolean);
                if (typeof value === "string") {
                    try {
                        const parsed = JSON.parse(value);
                        if (Array.isArray(parsed)) values = parsed;
                    } catch {
                        values = [value];
                    }
                }
                const normalized = new Set();
                if (value === "both") {
                    normalized.add("Teori");
                    normalized.add("Praktik");
                }
                values.forEach((item) => {
                    const label = String(item).trim().toLowerCase();
                    if (label.includes("teori") || label.includes("kuliah"))
                        normalized.add("Teori");
                    if (/praktik|praktikum|praktek/.test(label))
                        normalized.add("Praktik");
                });
                const field = form.querySelector('[name="metode"]');
                field.value =
                    normalized.size > 1 ? "both" : [...normalized][0] || "";
                refreshMasterSelect(field);
                return;
            }

            if (name === "jenis_tempat") {
                let values = Array.isArray(value) ? value : [];
                if (!values.length && typeof value === "string") {
                    try {
                        const parsed = JSON.parse(value);
                        values = Array.isArray(parsed) ? parsed : [value];
                    } catch {
                        values = [value];
                    }
                }
                const normalized = values.map((item) => {
                    const label = String(item).trim().toLowerCase();
                    return label === "kelas"
                        ? "Kelas"
                        : label === "daring"
                          ? "Daring"
                          : "Lab";
                });
                const field = form.querySelector('[name="jenis_tempat"]');
                if (field) {
                    field.value =
                        ["Kelas", "Lab", "Daring"].find((option) =>
                            normalized.includes(option),
                        ) || "";
                    refreshMasterSelect(field);
                }
                return;
            }

            const field = form.querySelector(`[name="${name}"]`);
            if (!field) return;
            field.value = value ?? "";
            refreshMasterSelect(field);
        };

        const syncMasterDosenValues = (form) => {
            form.querySelectorAll("[data-master-dosen-select]").forEach(
                (select) => {
                    const valueField = select
                        .closest(".master-dosen-row")
                        ?.querySelector("[data-master-dosen-value]");
                    if (!valueField) return;
                    valueField.value = select.value;
                    valueField.disabled = !select.value;
                },
            );
        };

        const getMasterMkState = (form) =>
            JSON.stringify({
                semester: form.querySelector('[name="semester"]').value,
                sks: form.querySelector('[name="sks"]').value,
                metode: form.querySelector('[name="metode"]').value,
                jenisTempat: getLocationTypeValue(form),
                dosen: [...form.querySelectorAll("[data-master-dosen-select]")]
                    .map((select) => select.value)
                    .filter(Boolean)
                    .sort(),
            });
        const getMasterRombelState = (form) =>
            JSON.stringify({
                namaKelas: form
                    .querySelector('[name="nama_kelas"]')
                    .value.trim(),
                semester: form.querySelector('[name="semester"]').value,
                jumlahMahasiswa: form.querySelector('[name="jumlah_mahasiswa"]')
                    .value,
            });
        const getMasterRuanganState = (form) =>
            JSON.stringify({
                nama: form.querySelector('[name="nama_ruangan"]').value.trim(),
                kapasitas: form.querySelector('[name="kapasitas"]').value,
                jenis: form.querySelector('[name="jenis"]').value,
                catatan: form.querySelector('[name="catatan"]').value.trim(),
            });
        const getMasterProdiState = (form) =>
            JSON.stringify({
                nama: form.querySelector('[name="nama_prodi"]').value.trim(),
                jenjang: form.querySelector('[name="jenjang"]').value,
            });

        let setDependentFieldsEnabled = () => {};
        let resetDependentFields = () => {};

        const mkAddForm = document.querySelector("[data-mk-add-form]");
        if (mkAddForm) {
            mkAddForm.addEventListener("submit", (event) => {
                if (mkAddForm.checkValidity()) return;

                event.preventDefault();
                showMasterNotification(
                    "Silakan lengkapi seluruh data yang wajib diisi.",
                    "Data Belum Lengkap",
                );
            });
        }

        const rombelAddForm = document.querySelector("[data-rombel-add-form]");
        if (rombelAddForm) {
            rombelAddForm.addEventListener("submit", (event) => {
                if (rombelAddForm.checkValidity()) return;

                event.preventDefault();
                showMasterNotification(
                    "Silakan isi data yang wajib diisi.",
                    "Data Belum Lengkap",
                );
            });
        }

        const dosenAddForm = document.querySelector("[data-dosen-add-form]");
        if (dosenAddForm) {
            dosenAddForm.addEventListener("submit", (event) => {
                const lecturerName = dosenAddForm
                    .querySelector('[name="nama_dosen"]')
                    .value.trim();
                if (dosenAddForm.checkValidity() && lecturerName) return;
                event.preventDefault();
                showMasterNotification(
                    "Data wajib diisi sebelum disimpan.",
                    "Data Belum Lengkap",
                );
            });
        }

        const prodiAddForm = document.querySelector("[data-prodi-add-form]");
        if (prodiAddForm) {
            const nameField = prodiAddForm.querySelector("[data-prodi-name]");
            const levelField = prodiAddForm.querySelector("[data-prodi-level]");
            const syncProdiLevel = () => {
                levelField.disabled = !nameField.value.trim();
                if (levelField.disabled) levelField.value = "";
            };
            syncProdiLevel();
            nameField.addEventListener("input", syncProdiLevel);
            prodiAddForm.addEventListener("submit", (event) => {
                if (prodiAddForm.checkValidity() && nameField.value.trim())
                    return;
                event.preventDefault();
                showMasterNotification(
                    "Data wajib diisi sebelum disimpan.",
                    "Data Belum Lengkap",
                );
            });
        }

        const ruanganAddForm = document.querySelector(
            "[data-ruangan-add-form]",
        );
        if (ruanganAddForm) {
            ruanganAddForm.addEventListener("submit", (event) => {
                if (ruanganAddForm.checkValidity()) return;

                event.preventDefault();
                showMasterNotification(
                    "Silakan lengkapi seluruh data yang wajib diisi.",
                    "Data Belum Lengkap",
                );
            });
        }

        const mkDeleteForm = document.querySelector("[data-mk-delete-form]");
        const resetMkDeleteForm = () => {
            if (!mkDeleteForm) return;
            const prodiSelect = mkDeleteForm.querySelector(
                "[data-mk-delete-prodi]",
            );
            const courseSelect = mkDeleteForm.querySelector(
                "[data-mk-delete-course]",
            );
            prodiSelect.value = prodiSelect.dataset.fixedProdi || "";
            courseSelect.replaceChildren(new Option("Pilih prodi dahulu", ""));
            courseSelect.disabled = true;
            if (prodiSelect.dataset.fixedProdi) {
                prodiSelect.dispatchEvent(
                    new Event("change", { bubbles: true }),
                );
            }
        };
        resetMkDeleteForm();
        if (mkDeleteForm) {
            const prodiSelect = mkDeleteForm.querySelector(
                "[data-mk-delete-prodi]",
            );
            const courseSelect = mkDeleteForm.querySelector(
                "[data-mk-delete-course]",
            );
            prodiSelect.addEventListener("change", () => {
                const prodiId = prodiSelect.value;
                courseSelect.replaceChildren(
                    new Option(
                        prodiId ? "Pilih mata kuliah" : "Pilih prodi dahulu",
                        "",
                    ),
                );
                courseSelect.disabled = !prodiId;
                if (prodiId) {
                    courseSelect.add(
                        new Option("Hapus Semua Mata Kuliah", "all"),
                    );
                }
                masterRows.mk
                    .filter((row) => String(row.id_prodi) === prodiId)
                    .forEach((row) =>
                        courseSelect.add(
                            new Option(row.nama_mk, String(row.id_mk)),
                        ),
                    );
                refreshMasterSelect(courseSelect);
            });
            if (prodiSelect.dataset.fixedProdi) {
                prodiSelect.dispatchEvent(
                    new Event("change", { bubbles: true }),
                );
            }
            mkDeleteForm.addEventListener("submit", (event) => {
                if (mkDeleteForm.checkValidity()) return;
                event.preventDefault();
                showMasterNotification(
                    "Pilih data yang akan dihapus sebelum melanjutkan.",
                    "Data Belum Lengkap",
                );
            });
        }

        const rombelDeleteForm = document.querySelector(
            "[data-rombel-delete-form]",
        );
        const resetRombelDeleteForm = () => {
            if (!rombelDeleteForm) return;
            const prodiSelect = rombelDeleteForm.querySelector(
                "[data-rombel-delete-prodi]",
            );
            const rombelSelect = rombelDeleteForm.querySelector(
                "[data-rombel-delete-select]",
            );
            prodiSelect.value = prodiSelect.dataset.fixedProdi || "";
            rombelSelect.replaceChildren(new Option("Pilih prodi dahulu", ""));
            rombelSelect.disabled = true;
            if (prodiSelect.dataset.fixedProdi) {
                prodiSelect.dispatchEvent(
                    new Event("change", { bubbles: true }),
                );
            }
        };
        resetRombelDeleteForm();
        if (rombelDeleteForm) {
            const prodiSelect = rombelDeleteForm.querySelector(
                "[data-rombel-delete-prodi]",
            );
            const rombelSelect = rombelDeleteForm.querySelector(
                "[data-rombel-delete-select]",
            );
            prodiSelect.addEventListener("change", () => {
                const prodiId = prodiSelect.value;
                rombelSelect.replaceChildren(
                    new Option(
                        prodiId ? "Pilih rombel" : "Pilih prodi dahulu",
                        "",
                    ),
                );
                rombelSelect.disabled = !prodiId;
                if (prodiId) {
                    rombelSelect.add(new Option("Hapus Semua Rombel", "all"));
                }
                masterRows.rombel
                    .filter((row) => String(row.id_prodi) === prodiId)
                    .forEach((row) =>
                        rombelSelect.add(
                            new Option(row.nama_kelas, String(row.id_rombel)),
                        ),
                    );
                refreshMasterSelect(rombelSelect);
            });
            if (prodiSelect.dataset.fixedProdi) {
                prodiSelect.dispatchEvent(
                    new Event("change", { bubbles: true }),
                );
            }
            rombelDeleteForm.addEventListener("submit", (event) => {
                if (rombelDeleteForm.checkValidity()) return;
                event.preventDefault();
                showMasterNotification(
                    "Pilih data yang akan dihapus sebelum melanjutkan.",
                    "Data Belum Lengkap",
                );
            });
        }

        const createMasterDosenRow = (list) => {
            const firstSelect = list.querySelector(
                "[data-master-dosen-select]",
            );
            const row = document.createElement("div");
            row.className = "master-dosen-row d-flex gap-2 mt-2";
            const select = document.createElement("select");
            select.className = [...firstSelect.classList]
                .filter((className) => className !== "custom-select-native")
                .join(" ");
            select.dataset.masterDosenSelect = "";
            select.dataset.searchable = "";
            select.disabled = firstSelect.disabled;
            [...firstSelect.options].forEach((option) => {
                const clonedOption = option.cloneNode(true);
                clonedOption.disabled = false;
                clonedOption.selected = false;
                select.add(clonedOption);
            });
            select.selectedIndex = 0;
            const valueField = document.createElement("input");
            valueField.type = "hidden";
            valueField.name = "id_dosen[]";
            valueField.dataset.masterDosenValue = "";
            valueField.disabled = true;
            const removeButton = document.createElement("button");
            removeButton.type = "button";
            removeButton.className = "btn btn-light";
            removeButton.dataset.masterDosenRemove = "";
            removeButton.setAttribute("aria-label", "Hapus dosen");
            removeButton.title = "Hapus dosen";
            removeButton.innerHTML =
                '<i class="bi bi-x-lg" aria-hidden="true"></i>';
            row.append(select, valueField, removeButton);
            return row;
        };

        const refreshMasterDosenOptions = (list) => {
            const selects = [
                ...list.querySelectorAll("[data-master-dosen-select]"),
            ];
            const selectedIds = selects
                .map((select) => select.value)
                .filter(Boolean);
            selects.forEach((select) => {
                [...select.options].forEach((option) => {
                    option.disabled =
                        Boolean(option.value) &&
                        selectedIds.includes(option.value) &&
                        select.value !== option.value;
                });
                refreshMasterSelect(select);
            });
        };

        const setMasterDosenSelection = (list, lecturerIds) => {
            const rows = [...list.querySelectorAll(".master-dosen-row")];
            rows.slice(1).forEach((row) => row.remove());
            const firstRow = rows[0];
            const selectedIds = lecturerIds.map(String);

            [
                firstRow,
                ...selectedIds.slice(1).map(() => createMasterDosenRow(list)),
            ].forEach((row, index) => {
                const select = row.querySelector("[data-master-dosen-select]");
                const valueField = row.querySelector(
                    "[data-master-dosen-value]",
                );
                const value = selectedIds[index] || "";
                select.value = value;
                valueField.value = value;
                valueField.disabled = !value;
                refreshMasterSelect(select);
                if (index > 0) list.append(row);
            });
            refreshMasterDosenOptions(list);
        };

        const setMasterDosenOptions = (list, lecturerIds) => {
            const availableIds = new Set(lecturerIds.map(String));
            list.querySelectorAll("[data-master-dosen-select]").forEach(
                (select) => {
                    const selectedId = select.value;
                    select.replaceChildren(new Option("Pilih dosen", ""));
                    masterRows.dosen
                        .filter((dosen) =>
                            availableIds.has(String(dosen.id_dosen)),
                        )
                        .forEach((dosen) =>
                            select.add(
                                new Option(
                                    dosen.nama_dosen,
                                    String(dosen.id_dosen),
                                ),
                            ),
                        );
                    select.value = availableIds.has(selectedId)
                        ? selectedId
                        : "";
                    refreshMasterSelect(select);
                },
            );
            refreshMasterDosenOptions(list);
        };

        document
            .querySelectorAll("[data-master-dosen-list]")
            .forEach((list) => {
                list.addEventListener("change", (event) => {
                    if (!event.target.matches("[data-master-dosen-select]"))
                        return;
                    const valueField = event.target
                        .closest(".master-dosen-row")
                        .querySelector("[data-master-dosen-value]");
                    valueField.value = event.target.value;
                    valueField.disabled = !event.target.value;
                    const editForm = list.closest("[data-mk-edit-form]");
                    if (editForm) editForm.dataset.masterDosenChanged = "true";
                    refreshMasterDosenOptions(list);
                });
                list.addEventListener("click", (event) => {
                    if (event.target.closest("[data-master-dosen-add]")) {
                        const row = createMasterDosenRow(list);
                        const select = row.querySelector(
                            "[data-master-dosen-select]",
                        );
                        list.append(row);
                        refreshMasterDosenOptions(list);
                        requestAnimationFrame(() => {
                            (
                                row.querySelector(".custom-select-button") ||
                                select
                            ).focus();
                        });
                        return;
                    }

                    const removeButton = event.target.closest(
                        "[data-master-dosen-remove]",
                    );
                    if (removeButton) {
                        removeButton.closest(".master-dosen-row").remove();
                        refreshMasterDosenOptions(list);
                    }
                });
            });

        const mkEditForm = document.querySelector("[data-mk-edit-form]");
        if (mkEditForm) {
            const prodiSelect = mkEditForm.querySelector(
                "[data-mk-prodi-select]",
            );
            const rombelSelect = mkEditForm.querySelector(
                "[data-mk-rombel-select]",
            );
            const mkSelect = mkEditForm.querySelector("[data-mk-select]");
            const semesterSelect = mkEditForm.querySelector(
                "[data-mk-semester-select]",
            );
            const resetCourseOptions = (selectedRombel = null) => {
                const renderedCourseIds = new Set(
                    [
                        ...mkSelect.querySelectorAll(
                            "[data-master-course-option]",
                        ),
                    ].map((option) => option.value),
                );
                masterRows.mk.forEach((course) => {
                    if (renderedCourseIds.has(String(course.id_mk))) return;
                    const option = new Option(
                        course.nama_mk,
                        String(course.id_mk),
                    );
                    option.dataset.masterCourseOption = "";
                    option.dataset.prodiId = String(course.id_prodi);
                    option.dataset.semester = String(course.semester);
                    option.hidden = true;
                    mkSelect.add(option);
                });

                mkSelect.value = "";
                mkSelect
                    .querySelectorAll("[data-master-course-option]")
                    .forEach((option) => {
                        option.hidden =
                            !selectedRombel ||
                            String(option.dataset.prodiId) !==
                                String(selectedRombel.id_prodi) ||
                            String(option.dataset.semester) !==
                                String(selectedRombel.semester);
                    });
                refreshMasterSelect(mkSelect);
            };
            setDependentFieldsEnabled = (enabled) => {
                mkEditForm
                    .querySelectorAll(
                        "[data-mk-dependent], [data-master-dosen-select], [data-master-dosen-add]",
                    )
                    .forEach((field) => {
                        field.disabled = !enabled;
                        refreshMasterSelect(field);
                    });
            };
            resetDependentFields = () => {
                setDependentFieldsEnabled(false);
                mkEditForm.dataset.originalState = "";
                mkEditForm.dataset.masterDosenChanged = "false";
                mkEditForm.querySelector('[name="nama_mk"]').value = "";
                semesterSelect.replaceChildren(
                    new Option("Pilih semester", ""),
                );
                refreshMasterSelect(semesterSelect);
                ["sks", "metode"].forEach((name) => {
                    const field = mkEditForm.querySelector(`[name="${name}"]`);
                    field
                        .querySelectorAll("[data-master-legacy-value]")
                        .forEach((option) => option.remove());
                    field.value = "";
                });
                setMasterField(mkEditForm, "jenis_tempat", "");
                setMasterDosenSelection(
                    mkEditForm.querySelector("[data-master-dosen-list]"),
                    [],
                );
            };

            resetDependentFields();

            prodiSelect.addEventListener("change", () => {
                const prodiId = prodiSelect.value;
                rombelSelect.replaceChildren(
                    new Option(
                        prodiId ? "Pilih rombel" : "Pilih prodi dahulu",
                        "",
                    ),
                );
                rombelSelect.disabled = !prodiId;
                masterRows.rombel
                    .filter((row) => String(row.id_prodi) === prodiId)
                    .forEach((row) =>
                        rombelSelect.add(
                            new Option(
                                `${row.nama_kelas} (Semester ${row.semester})`,
                                String(row.id_rombel),
                            ),
                        ),
                    );
                refreshMasterSelect(rombelSelect);

                mkSelect.options[0].textContent = "Pilih rombel dahulu";
                mkSelect.disabled = true;
                resetCourseOptions();
                resetDependentFields();
            });

            rombelSelect.addEventListener("change", () => {
                const selectedRombel = masterRows.rombel.find(
                    (row) => String(row.id_rombel) === rombelSelect.value,
                );
                mkSelect.disabled = !selectedRombel;
                const placeholder = mkSelect.options[0];
                placeholder.textContent = selectedRombel
                    ? "Pilih mata kuliah"
                    : "Pilih rombel dahulu";
                resetCourseOptions(selectedRombel);
                resetDependentFields();
                if (!selectedRombel) {
                    return;
                }

                const hasCourses = [...mkSelect.options].some(
                    (option) =>
                        option.matches("[data-master-course-option]") &&
                        !option.hidden,
                );
                if (!hasCourses)
                    placeholder.textContent =
                        "Tidak ada mata kuliah untuk semester ini";
                refreshMasterSelect(mkSelect);
            });

            mkEditForm.addEventListener("submit", (event) => {
                syncMasterDosenValues(mkEditForm);
                const originalState = mkEditForm.dataset.originalState;
                const lecturerChanged =
                    mkEditForm.dataset.masterDosenChanged === "true";
                if (!mkSelect.value || (!originalState && !lecturerChanged)) {
                    event.preventDefault();
                    showMasterNotification(
                        "Pilih data yang akan diperbarui.",
                        "Data Belum Dipilih",
                    );
                    return;
                }
                const courseName = mkEditForm
                    .querySelector('[name="nama_mk"]')
                    .value.trim();
                if (!mkEditForm.checkValidity() || !courseName) {
                    event.preventDefault();
                    showMasterNotification(
                        "Data wajib diisi sebelum perubahan disimpan.",
                        "Data Belum Lengkap",
                    );
                    return;
                }
                if (
                    !lecturerChanged &&
                    getMasterMkState(mkEditForm) === originalState
                ) {
                    event.preventDefault();
                    showMasterNotification(
                        "Tidak ada perubahan yang perlu disimpan.",
                        "Tidak Ada Perubahan",
                    );
                }
            });

            if (prodiSelect.dataset.fixedProdi) {
                prodiSelect.dispatchEvent(
                    new Event("change", { bubbles: true }),
                );
            }
        }

        const rombelEditForm = document.querySelector(
            "[data-rombel-edit-form]",
        );
        if (rombelEditForm) {
            const prodiSelect = rombelEditForm.querySelector(
                "[data-rombel-prodi-select]",
            );
            const rombelSelect = rombelEditForm.querySelector(
                "[data-rombel-select]",
            );
            const semesterSelect = rombelEditForm.querySelector(
                "[data-rombel-semester-select]",
            );

            rombelEditForm.addEventListener("submit", (event) => {
                const originalState = rombelEditForm.dataset.originalState;
                if (!rombelSelect.value || !originalState) {
                    event.preventDefault();
                    showMasterNotification(
                        "Pilih data yang akan diperbarui.",
                        "Data Belum Dipilih",
                    );
                    return;
                }
                if (!rombelEditForm.checkValidity()) {
                    event.preventDefault();
                    showMasterNotification(
                        "Data wajib diisi sebelum perubahan disimpan.",
                        "Data Belum Lengkap",
                    );
                    return;
                }
                if (getMasterRombelState(rombelEditForm) === originalState) {
                    event.preventDefault();
                    showMasterNotification(
                        "Tidak ada perubahan yang perlu disimpan.",
                        "Tidak Ada Perubahan",
                    );
                }
            });

            prodiSelect.addEventListener("change", () => {
                const prodiId = prodiSelect.value;
                rombelEditForm.dataset.originalState = "";
                rombelSelect.replaceChildren(
                    new Option(
                        prodiId ? "Pilih rombel" : "Pilih prodi dahulu",
                        "",
                    ),
                );
                rombelSelect.disabled = !prodiId;
                masterRows.rombel
                    .filter((row) => String(row.id_prodi) === prodiId)
                    .forEach((row) =>
                        rombelSelect.add(
                            new Option(row.nama_kelas, String(row.id_rombel)),
                        ),
                    );

                rombelEditForm.querySelector('[name="nama_kelas"]').value = "";
                rombelEditForm.querySelector(
                    '[name="jumlah_mahasiswa"]',
                ).value = "";
                rombelEditForm.querySelector('[name="nama_kelas"]').disabled =
                    true;
                rombelEditForm.querySelector(
                    '[name="jumlah_mahasiswa"]',
                ).disabled = true;
                semesterSelect.replaceChildren(
                    new Option("Pilih rombel dahulu", ""),
                );
                semesterSelect.disabled = true;
            });

            if (prodiSelect.dataset.fixedProdi) {
                prodiSelect.dispatchEvent(
                    new Event("change", { bubbles: true }),
                );
            }
        }

        const roomEditForm = document.querySelector("[data-ruangan-edit-form]");
        const resetRoomEditFields = () => {
            if (!roomEditForm) return;
            roomEditForm.dataset.originalState = "";
            roomEditForm
                .querySelectorAll("[data-room-dependent]")
                .forEach((field) => {
                    field.value = "";
                    field.disabled = true;
                });
        };
        resetRoomEditFields();

        const dosenEditForm = document.querySelector("[data-dosen-edit-form]");
        if (dosenEditForm) {
            dosenEditForm.addEventListener("submit", (event) => {
                const lecturerId =
                    dosenEditForm.querySelector('[name="id_dosen"]').value;
                const originalName = dosenEditForm.dataset.originalName;
                const lecturerName = dosenEditForm
                    .querySelector('[name="nama_dosen"]')
                    .value.trim();
                if (
                    !lecturerId ||
                    !lecturerName ||
                    !dosenEditForm.checkValidity()
                ) {
                    event.preventDefault();
                    showMasterNotification(
                        "Data wajib diisi sebelum perubahan disimpan.",
                        "Data Belum Lengkap",
                    );
                    return;
                }
                if (!originalName || lecturerName === originalName) {
                    event.preventDefault();
                    showMasterNotification(
                        "Tidak ada perubahan yang perlu disimpan.",
                        "Tidak Ada Perubahan",
                    );
                }
            });
        }

        const prodiEditForm = document.querySelector("[data-prodi-edit-form]");
        const resetProdiEditFields = () => {
            if (!prodiEditForm) return;
            prodiEditForm.dataset.originalState = "";
            const nameField = prodiEditForm.querySelector(
                '[name="nama_prodi"]',
            );
            const levelField = prodiEditForm.querySelector('[name="jenjang"]');
            nameField.value = "";
            nameField.disabled = true;
            levelField.value = "";
            levelField.disabled = true;
        };
        resetProdiEditFields();
        if (prodiEditForm) {
            prodiEditForm.addEventListener("submit", (event) => {
                const prodiId =
                    prodiEditForm.querySelector('[name="id_prodi"]').value;
                const originalState = prodiEditForm.dataset.originalState;
                const name = prodiEditForm
                    .querySelector('[name="nama_prodi"]')
                    .value.trim();
                const level =
                    prodiEditForm.querySelector('[name="jenjang"]').value;
                if (
                    !prodiId ||
                    !name ||
                    !level ||
                    !prodiEditForm.checkValidity()
                ) {
                    event.preventDefault();
                    showMasterNotification(
                        "Data wajib diisi sebelum perubahan disimpan.",
                        "Data Belum Lengkap",
                    );
                    return;
                }
                if (
                    !originalState ||
                    getMasterProdiState(prodiEditForm) === originalState
                ) {
                    event.preventDefault();
                    showMasterNotification(
                        "Tidak ada perubahan yang perlu disimpan.",
                        "Tidak Ada Perubahan",
                    );
                }
            });
        }

        if (roomEditForm) {
            roomEditForm.addEventListener("submit", (event) => {
                const roomSelect = roomEditForm.querySelector(
                    '[name="id_ruangan"]',
                );
                const originalState = roomEditForm.dataset.originalState;
                if (!roomSelect.value || !originalState) {
                    event.preventDefault();
                    showMasterNotification(
                        "Pilih data yang akan diperbarui.",
                        "Data Belum Dipilih",
                    );
                    return;
                }
                if (!roomEditForm.checkValidity()) {
                    event.preventDefault();
                    showMasterNotification(
                        "Data wajib diisi sebelum perubahan disimpan.",
                        "Data Belum Lengkap",
                    );
                    return;
                }
                if (getMasterRuanganState(roomEditForm) === originalState) {
                    event.preventDefault();
                    showMasterNotification(
                        "Tidak ada perubahan yang perlu disimpan.",
                        "Tidak Ada Perubahan",
                    );
                }
            });
        }

        const resetMasterDosenList = (form) => {
            const list = form.querySelector("[data-master-dosen-list]");
            if (!list) return;
            [...list.querySelectorAll(".master-dosen-row")]
                .slice(1)
                .forEach((row) => row.remove());
            const firstRow = list.querySelector(".master-dosen-row");
            const select = firstRow.querySelector("[data-master-dosen-select]");
            const valueField = firstRow.querySelector(
                "[data-master-dosen-value]",
            );
            const disabled = form === mkEditForm;
            select.value = "";
            select.disabled = disabled;
            valueField.value = "";
            valueField.disabled = true;
            firstRow.querySelector("[data-master-dosen-add]").disabled =
                disabled;
            refreshMasterDosenOptions(list);
        };

        resetMasterPanel = (pane, force = false) => {
            pane.querySelectorAll(
                ".master-add-panel, .master-edit-panel, .master-delete-panel",
            ).forEach((form) => {
                if (!force && form.classList.contains("d-none")) return;
                form.reset();
                setMasterField(form, "jenis_tempat", "");

                if (form === mkEditForm) {
                    const prodiSelect = form.querySelector(
                        "[data-mk-prodi-select]",
                    );
                    const rombelSelect = form.querySelector(
                        "[data-mk-rombel-select]",
                    );
                    const mkSelect = form.querySelector("[data-mk-select]");
                    prodiSelect.value = prodiSelect.dataset.fixedProdi || "";
                    rombelSelect.replaceChildren(
                        new Option("Pilih prodi dahulu", ""),
                    );
                    rombelSelect.disabled = true;
                    mkSelect.disabled = true;
                    mkSelect.options[0].textContent = "Pilih rombel dahulu";
                    resetCourseOptions();
                    resetDependentFields();
                    if (prodiSelect.dataset.fixedProdi) {
                        prodiSelect.dispatchEvent(
                            new Event("change", { bubbles: true }),
                        );
                    }
                } else if (form === rombelEditForm) {
                    const prodiSelect = form.querySelector(
                        "[data-rombel-prodi-select]",
                    );
                    const rombelSelect = form.querySelector(
                        "[data-rombel-select]",
                    );
                    const semesterSelect = form.querySelector(
                        "[data-rombel-semester-select]",
                    );
                    prodiSelect.value = prodiSelect.dataset.fixedProdi || "";
                    rombelEditForm.dataset.originalState = "";
                    rombelSelect.replaceChildren(
                        new Option("Pilih prodi dahulu", ""),
                    );
                    rombelSelect.disabled = true;
                    if (prodiSelect.dataset.fixedProdi) {
                        prodiSelect.dispatchEvent(
                            new Event("change", { bubbles: true }),
                        );
                    }
                    form.querySelector('[name="nama_kelas"]').value = "";
                    form.querySelector('[name="nama_kelas"]').disabled = true;
                    form.querySelector('[name="jumlah_mahasiswa"]').value = "";
                    form.querySelector('[name="jumlah_mahasiswa"]').disabled =
                        true;
                    semesterSelect.replaceChildren(
                        new Option("Pilih rombel dahulu", ""),
                    );
                    semesterSelect.disabled = true;
                } else if (form === roomEditForm) {
                    form.querySelector('[name="id_ruangan"]').value = "";
                    resetRoomEditFields();
                } else if (form === dosenEditForm) {
                    form.dataset.originalName = "";
                    form.querySelector('[name="nama_dosen"]').value = "";
                    form.querySelector('[name="nama_dosen"]').disabled = true;
                } else if (form === mkDeleteForm) {
                    resetMkDeleteForm();
                } else if (form === rombelDeleteForm) {
                    resetRombelDeleteForm();
                } else if (form === prodiEditForm) {
                    form.querySelector('[name="id_prodi"]').value = "";
                    resetProdiEditFields();
                }

                resetMasterDosenList(form);
            });
        };

        const masterDataModal = byId("masterModal");
        masterDataModal?.addEventListener("hidden.bs.modal", () => {
            setMasterMode("add", masterDataModal);
            masterDataModal
                .querySelectorAll(".tab-pane")
                .forEach((pane) => resetMasterPanelSafely(pane, true));
            masterDataModal.querySelector(".master-import-form")?.reset();

            const firstTab = masterDataModal.querySelector(
                ".master-tabs [data-default-master-tab]",
            );
            if (firstTab && window.bootstrap)
                bootstrap.Tab.getOrCreateInstance(firstTab).show();

            const importPanel = byId("masterImportPanel");
            if (importPanel && window.bootstrap)
                bootstrap.Collapse.getOrCreateInstance(importPanel, {
                    toggle: false,
                }).hide();
        });

        document
            .querySelectorAll('.master-tabs [data-bs-toggle="pill"]')
            .forEach((tab) => {
                tab.addEventListener("shown.bs.tab", (event) => {
                    const previousPaneId =
                        event.relatedTarget?.dataset.bsTarget;
                    const previousPane = previousPaneId
                        ? document.querySelector(previousPaneId)
                        : null;
                    if (previousPane) resetMasterPanelSafely(previousPane);
                    const activePaneId = event.target.dataset.bsTarget;
                    const activePane = activePaneId
                        ? document.querySelector(activePaneId)
                        : null;
                    if (
                        activePane &&
                        document.querySelector(
                            '[data-master-mode="edit"].active',
                        )
                    ) {
                        initializeFixedProdiEditForms(activePane);
                    }
                });
            });

        document
            .querySelectorAll(".master-edit-panel .master-record-select")
            .forEach((select) => {
                select.addEventListener("change", () => {
                    const form = select.closest("form");
                    const row = masterRowForSelect(select);
                    if (!form) return;
                    if (!row) {
                        if (select.name === "id_mk" && form === mkEditForm)
                            resetDependentFields();
                        if (
                            select.name === "id_prodi" &&
                            form === prodiEditForm
                        )
                            resetProdiEditFields();
                        if (
                            select.name === "id_dosen" &&
                            form === dosenEditForm
                        ) {
                            form.dataset.originalName = "";
                            const lecturerName = form.querySelector(
                                '[name="nama_dosen"]',
                            );
                            lecturerName.value = "";
                            lecturerName.disabled = true;
                        }
                        if (select.name === "id_rombel") {
                            form.dataset.originalState = "";
                            ["nama_kelas", "jumlah_mahasiswa"].forEach(
                                (name) => {
                                    const field = form.querySelector(
                                        `[name="${name}"]`,
                                    );
                                    field.value = "";
                                    field.disabled = true;
                                },
                            );
                            const semesterSelect = form.querySelector(
                                "[data-rombel-semester-select]",
                            );
                            if (semesterSelect) {
                                semesterSelect.replaceChildren(
                                    new Option("Pilih rombel dahulu", ""),
                                );
                                semesterSelect.disabled = true;
                            }
                        }
                        if (
                            select.name === "id_ruangan" &&
                            form === roomEditForm
                        )
                            resetRoomEditFields();
                        return;
                    }

                    if (select.name === "id_mk") {
                        if (form === mkEditForm)
                            setDependentFieldsEnabled(true);
                        const semesterSelect = form.querySelector(
                            "[data-mk-semester-select]",
                        );
                        const semesterOptions =
                            form.dataset.activeSemester === "Semester Genap"
                                ? [2, 4, 6]
                                : [1, 3, 5, 7];
                        const currentSemester = Number(row.semester);
                        if (
                            Number.isInteger(currentSemester) &&
                            currentSemester >= 1 &&
                            currentSemester <= 14 &&
                            !semesterOptions.includes(currentSemester)
                        ) {
                            semesterOptions.push(currentSemester);
                        }
                        semesterSelect.replaceChildren(
                            new Option("Pilih semester", ""),
                        );
                        semesterOptions
                            .sort((left, right) => left - right)
                            .forEach((option) =>
                                semesterSelect.add(
                                    new Option(String(option), String(option)),
                                ),
                            );
                        semesterSelect.disabled = false;
                        refreshMasterSelect(semesterSelect);
                        ["nama_mk", "id_prodi", "semester", "sks"].forEach(
                            (name) => setMasterField(form, name, row[name]),
                        );
                        setMasterField(form, "metode", row.metode);
                        setMasterField(form, "jenis_tempat", row.jenis_tempat);
                        const lecturerList = form.querySelector(
                            "[data-master-dosen-list]",
                        );
                        const selectedRombelId =
                            form.querySelector("[data-mk-rombel-select]")
                                ?.value || "";
                        const scheduleKey = `${row.id_mk}:${selectedRombelId}`;
                        const availableDosen = (
                            data.mkDosenAvailability?.[scheduleKey] ||
                            masterRows.dosen.map((dosen) => dosen.id_dosen)
                        ).map(String);
                        setMasterDosenOptions(lecturerList, availableDosen);
                        const selectedDosen = (
                            data.mkDosenByRombel?.[scheduleKey] ??
                            (data.mkDosen?.[row.id_mk] || []).map(
                                (item) => item.id_dosen,
                            )
                        )
                            .map(String)
                            .filter((id) => availableDosen.includes(id));
                        setMasterDosenSelection(lecturerList, selectedDosen);
                        if (form === mkEditForm) {
                            form.dataset.masterDosenChanged = "false";
                            form.dataset.originalState = getMasterMkState(form);
                        }
                    } else if (select.name === "id_rombel") {
                        const semesterSelect = form.querySelector(
                            "[data-rombel-semester-select]",
                        );
                        if (semesterSelect) {
                            semesterSelect.replaceChildren(
                                new Option("Pilih semester", ""),
                            );
                            Array.from(
                                { length: 8 },
                                (_, index) => index + 1,
                            ).forEach((semester) =>
                                semesterSelect.add(
                                    new Option(
                                        String(semester),
                                        String(semester),
                                    ),
                                ),
                            );
                            semesterSelect.disabled = false;
                        }
                        ["nama_kelas", "jumlah_mahasiswa"].forEach((name) => {
                            form.querySelector(`[name="${name}"]`).disabled =
                                false;
                        });
                        ["nama_kelas", "jumlah_mahasiswa"].forEach((name) =>
                            setMasterField(form, name, row[name]),
                        );
                        setMasterField(form, "semester", row.semester);
                        if (form === rombelEditForm)
                            form.dataset.originalState =
                                getMasterRombelState(form);
                    } else if (select.name === "id_ruangan") {
                        if (form === roomEditForm) {
                            form.querySelectorAll(
                                "[data-room-dependent]",
                            ).forEach((field) => {
                                field.disabled = false;
                            });
                        }
                        [
                            "nama_ruangan",
                            "kapasitas",
                            "jenis",
                            "catatan",
                        ].forEach((name) =>
                            setMasterField(form, name, row[name]),
                        );
                        const roomType = String(row.jenis ?? "").toLowerCase();
                        setMasterField(
                            form,
                            "jenis",
                            ["praktik", "praktikum"].includes(roomType)
                                ? "Praktik"
                                : ["teori", "kuliah"].includes(roomType)
                                  ? "Teori"
                                  : "",
                        );
                        if (form === roomEditForm)
                            form.dataset.originalState =
                                getMasterRuanganState(form);
                    } else if (select.name === "id_dosen") {
                        if (form === dosenEditForm)
                            form.querySelector('[name="nama_dosen"]').disabled =
                                false;
                        setMasterField(form, "nama_dosen", row.nama_dosen);
                        if (form === dosenEditForm)
                            form.dataset.originalName = String(
                                row.nama_dosen ?? "",
                            ).trim();
                    } else if (select.name === "id_prodi") {
                        if (form === prodiEditForm) {
                            form.querySelector('[name="nama_prodi"]').disabled =
                                false;
                            form.querySelector('[name="jenjang"]').disabled =
                                false;
                        }
                        setMasterField(form, "nama_prodi", row.nama_prodi);
                        setMasterField(
                            form,
                            "jenjang",
                            ["STr", "Sarjana Terapan"].includes(row.jenjang)
                                ? "STr"
                                : row.jenjang,
                        );
                        if (form === prodiEditForm)
                            form.dataset.originalState =
                                getMasterProdiState(form);
                    }
                });
            });

        async function runDeleteConfirmation(message, callback) {
            const confirmed = await new Promise((resolve) => {
                const modal = byId("confirmModal");
                if (!modal || !window.bootstrap) {
                    resolve(false);
                    return;
                }

                const modalInstance =
                    bootstrap.Modal.getOrCreateInstance(modal);
                const titleElement = byId("confirmTitle");
                const messageElement = byId("confirmMessage");
                const actionButton = byId("confirmActionButton");
                const cancelButton = document.querySelector(
                    "[data-confirm-cancel]",
                );

                if (titleElement) titleElement.textContent = "Konfirmasi Hapus";
                if (messageElement) messageElement.textContent = message;
                if (actionButton) {
                    actionButton.textContent = "Hapus";
                    actionButton.className = "btn btn-danger px-4";
                }

                const finish = (result) => {
                    modalInstance.hide();
                    resolve(result);
                };

                if (actionButton) actionButton.onclick = () => finish(true);
                if (cancelButton) cancelButton.onclick = () => finish(false);
                modalInstance.show();
            });

            if (confirmed) callback();
        }

        document.querySelectorAll("[data-delete-form]").forEach((form) => {
            form.addEventListener("submit", async (event) => {
                const id = form.querySelector('[name="delete_id"]')?.value;
                if (!id) return;
                event.preventDefault();
                const deleteAll = id === "all";
                const typeLabels = {
                    mk: "Mata Kuliah",
                    rombel: "Rombel",
                    ruangan: "Ruangan",
                    dosen: "Dosen",
                    prodi: "Prodi",
                };
                const label = typeLabels[form.dataset.deleteType] || "data";
                const message = deleteAll
                    ? `Semua ${label} akan dihapus secara permanen. Apakah Anda ingin melanjutkan?`
                    : "Data ini akan dihapus secara permanen. Apakah Anda ingin melanjutkan?";
                await runDeleteConfirmation(message, () => {
                    form.action = deleteAll
                        ? `${form.dataset.deleteBase}/${form.dataset.deleteType}/semua`
                        : `${form.dataset.deleteBase}/${form.dataset.deleteType}/${id}`;
                    form.submit();
                });
            });
        });

        const editScheduleModal = byId("editScheduleModal");
        const editScheduleForm = byId("editScheduleForm");
        const editScheduleDate = byId("editScheduleDate");
        const editScheduleTime = byId("editScheduleTime");
        const editScheduleRoom = byId("editScheduleRoom");
        const editScheduleError = byId("editScheduleError");
        const editScheduleSubmit = byId("editScheduleSubmit");
        const editScheduleRunningNotice = byId("editScheduleRunningNotice");
        const editScheduleDosenList = byId("editScheduleDosenList");
        let editScheduleOriginalDate = "";
        let editScheduleOriginalTime = "";
        let editStudentCount = 0;
        let editCourseMethods = [];
        let editCourseLocationType = "";

        const selectedEditScheduleDosen = () =>
            editScheduleDosenList
                ? [
                      ...editScheduleDosenList.querySelectorAll(
                          "[data-edit-schedule-dosen-id]",
                      ),
                  ]
                      .map((field) => field.value)
                      .filter(Boolean)
                : [];

        const renderEditScheduleDosenPickers = () => {
            if (!editScheduleDosenList) return;
            const rows = [
                ...editScheduleDosenList.querySelectorAll(
                    "[data-edit-schedule-dosen-row]",
                ),
            ];
            const selectedIds = selectedEditScheduleDosen();
            rows.forEach((row) => {
                const picker = row.querySelector(
                    "[data-edit-schedule-dosen-picker]",
                );
                const input = picker.querySelector(".lecturer-picker-input");
                const hidden = picker.querySelector(
                    "[data-edit-schedule-dosen-id]",
                );
                const options = picker.querySelector(
                    ".lecturer-picker-options",
                );
                const query = input.value.trim().toLocaleLowerCase();
                const matches = (data.dosen || []).filter((lecturer) => {
                    const id = String(lecturer.id_dosen);
                    const name = String(lecturer.nama_dosen || "");
                    return (
                        (!selectedIds.includes(id) || id === hidden.value) &&
                        (!query || name.toLocaleLowerCase().includes(query))
                    );
                });

                options.replaceChildren();
                if (!matches.length) {
                    const empty = document.createElement("div");
                    empty.className = "lecturer-picker-empty";
                    empty.textContent = "Dosen tidak ditemukan";
                    options.append(empty);
                } else {
                    matches.forEach((lecturer) => {
                        const option = document.createElement("button");
                        option.type = "button";
                        option.className = "lecturer-picker-option";
                        option.setAttribute("role", "option");
                        option.setAttribute(
                            "aria-selected",
                            String(String(lecturer.id_dosen) === hidden.value),
                        );
                        option.dataset.editScheduleLecturerId =
                            lecturer.id_dosen;
                        option.textContent = lecturer.nama_dosen;
                        options.append(option);
                    });
                }
                options.hidden = picker.dataset.open !== "true";
                input.setAttribute(
                    "aria-expanded",
                    String(picker.dataset.open === "true"),
                );
                picker
                    .querySelector("[data-edit-schedule-dosen-toggle]")
                    .setAttribute(
                        "aria-expanded",
                        String(picker.dataset.open === "true"),
                    );
            });
        };

        const createEditScheduleDosenRow = () => {
            const row = document.createElement("div");
            row.className = "d-flex gap-2";
            row.dataset.editScheduleDosenRow = "";
            const picker = document.createElement("div");
            picker.className = "lecturer-picker flex-grow-1";
            picker.dataset.editScheduleDosenPicker = "";
            const input = document.createElement("input");
            input.type = "search";
            input.className = "form-control lecturer-picker-input";
            input.placeholder = "Cari atau pilih dosen";
            input.setAttribute("aria-label", "Cari atau pilih dosen tambahan");
            input.setAttribute("role", "combobox");
            input.setAttribute("aria-autocomplete", "list");
            input.setAttribute("aria-expanded", "false");
            input.autocomplete = "off";
            const hidden = document.createElement("input");
            hidden.type = "hidden";
            hidden.name = "id_dosen[]";
            hidden.dataset.editScheduleDosenId = "";
            const options = document.createElement("div");
            options.className = "lecturer-picker-options";
            options.setAttribute("role", "listbox");
            options.hidden = true;
            const toggle = document.createElement("button");
            toggle.type = "button";
            toggle.className = "lecturer-picker-toggle";
            toggle.dataset.editScheduleDosenToggle = "";
            toggle.setAttribute("aria-label", "Tampilkan daftar dosen");
            toggle.setAttribute("aria-expanded", "false");
            toggle.innerHTML =
                '<i class="bi bi-chevron-down" aria-hidden="true"></i>';
            picker.append(input, hidden, options, toggle);

            const remove = document.createElement("button");
            remove.type = "button";
            remove.className = "btn btn-light";
            remove.dataset.editScheduleDosenRemove = "";
            remove.setAttribute("aria-label", "Hapus dosen dari jadwal");
            remove.title = "Hapus dosen";
            remove.innerHTML = '<i class="bi bi-x-lg" aria-hidden="true"></i>';
            row.append(picker, remove);
            return row;
        };

        const setEditScheduleDosen = (lecturerIds) => {
            if (!editScheduleDosenList) return;
            const rows = [
                ...editScheduleDosenList.querySelectorAll(
                    "[data-edit-schedule-dosen-row]",
                ),
            ];
            rows.slice(1).forEach((row) => row.remove());
            const ids = (lecturerIds || []).map(String).filter(Boolean);
            const firstRow = rows[0];
            const firstPicker = firstRow.querySelector(
                "[data-edit-schedule-dosen-picker]",
            );
            const firstLecturer = (data.dosen || []).find(
                (lecturer) => String(lecturer.id_dosen) === ids[0],
            );
            firstPicker.querySelector("[data-edit-schedule-dosen-id]").value =
                firstLecturer ? ids[0] : "";
            firstPicker.querySelector(".lecturer-picker-input").value =
                firstLecturer?.nama_dosen || "";
            firstPicker.dataset.open = "false";

            ids.slice(firstLecturer ? 1 : 0).forEach((id) => {
                const lecturer = (data.dosen || []).find(
                    (item) => String(item.id_dosen) === id,
                );
                if (!lecturer) return;
                const row = createEditScheduleDosenRow();
                const picker = row.querySelector(
                    "[data-edit-schedule-dosen-picker]",
                );
                picker.querySelector("[data-edit-schedule-dosen-id]").value =
                    id;
                picker.querySelector(".lecturer-picker-input").value =
                    lecturer.nama_dosen;
                picker.dataset.open = "false";
                editScheduleDosenList.append(row);
            });
            renderEditScheduleDosenPickers();
        };

        editScheduleDosenList?.addEventListener("focusin", (event) => {
            const picker = event.target.closest(
                "[data-edit-schedule-dosen-picker]",
            );
            if (!picker || !event.target.matches(".lecturer-picker-input"))
                return;
            if (picker.querySelector("[data-edit-schedule-dosen-id]").value)
                event.target.select();
            picker.dataset.open = "true";
            renderEditScheduleDosenPickers();
        });
        editScheduleDosenList?.addEventListener("input", (event) => {
            if (!event.target.matches(".lecturer-picker-input")) return;
            const picker = event.target.closest(
                "[data-edit-schedule-dosen-picker]",
            );
            picker.querySelector("[data-edit-schedule-dosen-id]").value = "";
            picker.dataset.open = "true";
            renderEditScheduleDosenPickers();
        });
        editScheduleDosenList?.addEventListener("click", (event) => {
            if (event.target.closest("[data-edit-schedule-dosen-add]")) {
                const row = createEditScheduleDosenRow();
                editScheduleDosenList.append(row);
                renderEditScheduleDosenPickers();
                row.querySelector(".lecturer-picker-input").focus();
                return;
            }
            const option = event.target.closest(
                "[data-edit-schedule-lecturer-id]",
            );
            if (option) {
                const picker = option.closest(
                    "[data-edit-schedule-dosen-picker]",
                );
                const lecturer = (data.dosen || []).find(
                    (item) =>
                        String(item.id_dosen) ===
                        option.dataset.editScheduleLecturerId,
                );
                if (!lecturer) return;
                picker.querySelector("[data-edit-schedule-dosen-id]").value =
                    lecturer.id_dosen;
                picker.querySelector(".lecturer-picker-input").value =
                    lecturer.nama_dosen;
                picker.dataset.open = "false";
                renderEditScheduleDosenPickers();
                return;
            }
            const remove = event.target.closest(
                "[data-edit-schedule-dosen-remove]",
            );
            if (remove) {
                remove.closest("[data-edit-schedule-dosen-row]").remove();
                renderEditScheduleDosenPickers();
                return;
            }
            const toggle = event.target.closest(
                "[data-edit-schedule-dosen-toggle]",
            );
            if (toggle) {
                const picker = toggle.closest(
                    "[data-edit-schedule-dosen-picker]",
                );
                picker.dataset.open =
                    picker.dataset.open !== "true" ? "true" : "false";
                renderEditScheduleDosenPickers();
            }
        });
        document.addEventListener("click", (event) => {
            if (!editScheduleDosenList?.contains(event.target)) {
                editScheduleDosenList
                    ?.querySelectorAll(
                        '[data-edit-schedule-dosen-picker][data-open="true"]',
                    )
                    .forEach((picker) => {
                        picker.dataset.open = "false";
                    });
                renderEditScheduleDosenPickers();
            }
        });

        const editMinutes = (value) => {
            const [hours, minutesPart] = String(value || "")
                .slice(0, 5)
                .split(":")
                .map(Number);
            return (hours || 0) * 60 + (minutesPart || 0);
        };

        const editAvailabilityByDate = new Map();
        const editSchedulesForDate = (date) => {
            if (editAvailabilityByDate.has(date))
                return editAvailabilityByDate.get(date);

            const url = new URL(data.availabilityRoute, window.location.origin);
            url.searchParams.set("date", date);
            const request = fetch(url, {
                credentials: "same-origin",
                headers: { Accept: "application/json" },
            })
                .then(async (response) => {
                    if (!response.ok) {
                        throw new Error(
                            `Pemeriksaan ketersediaan gagal (${response.status}).`,
                        );
                    }
                    const payload = await response.json();
                    if (!Array.isArray(payload.schedules)) {
                        throw new Error(
                            "Respons ketersediaan jadwal tidak valid.",
                        );
                    }
                    return payload.schedules;
                })
                .catch((error) => {
                    editAvailabilityByDate.delete(date);
                    throw error;
                });

            editAvailabilityByDate.set(date, request);
            return request;
        };

        const refreshEditTimes = () => {
            if (!editScheduleDate || !editScheduleTime) return;
            const current = editScheduleTime.value;
            const date = editScheduleDate.value;
            const isFriday = new Date(`${date}T00:00:00Z`).getUTCDay() === 5;
            const options = (data.slotTimes || []).filter((start) => {
                const startMinutes = editMinutes(start);
                const endMinutes = startMinutes + 100;
                const isOriginalRunningSlot =
                    date === editScheduleOriginalDate &&
                    start === editScheduleOriginalTime;
                const isFutureSlot =
                    Date.parse(`${date}T${start}:00+08:00`) > Date.now();
                return (
                    endMinutes <= 17 * 60 &&
                    (!isFriday ||
                        startMinutes >= 13 * 60 ||
                        endMinutes <= 11 * 60 + 35) &&
                    (isOriginalRunningSlot || isFutureSlot)
                );
            });
            editScheduleTime.innerHTML = options
                .map((start) => `<option value="${start}">${start}</option>`)
                .join("");
            if (options.includes(current)) editScheduleTime.value = current;
        };

        const refreshEditRooms = async () => {
            if (!editScheduleDate || !editScheduleTime || !editScheduleRoom)
                return;
            editScheduleError?.classList.add("d-none");
            if (editScheduleError) editScheduleError.textContent = "";
            if (!editScheduleRoom.dataset.allOptions) {
                editScheduleRoom.dataset.allOptions = JSON.stringify(
                    [...editScheduleRoom.options]
                        .filter((option) => option.value)
                        .map((option) => ({
                            value: option.value,
                            label: option.textContent.trim(),
                            capacity: Number(option.dataset.capacity || 0),
                            type: String(option.dataset.roomType || "")
                                .trim()
                                .toLowerCase(),
                        })),
                );
            }

            const date = editScheduleDate.value;
            const start = editScheduleTime.value;
            const requestKey = `${date}:${start}:${byId("editScheduleId")?.value || ""}`;
            const end = editMinutes(start) + 100;
            const scheduleId = byId("editScheduleId")?.value || "";
            const selectedRoom = editScheduleRoom.value;
            if (!date || !start) {
                editScheduleRoom.replaceChildren(
                    new Option("Pilih tanggal dan jam terlebih dahulu", ""),
                );
                editScheduleRoom.disabled = true;
                return;
            }

            editScheduleRoom.replaceChildren(
                new Option("Memeriksa ketersediaan ruangan...", ""),
            );
            editScheduleRoom.disabled = true;
            let schedules;
            try {
                schedules = await editSchedulesForDate(date);
            } catch (error) {
                console.error(error);
                if (
                    `${editScheduleDate.value}:${editScheduleTime.value}:${byId("editScheduleId")?.value || ""}` ===
                    requestKey
                ) {
                    editScheduleRoom.replaceChildren(
                        new Option("Ketersediaan ruangan gagal diperiksa", ""),
                    );
                    if (editScheduleError) {
                        editScheduleError.textContent =
                            "Ketersediaan ruangan tidak dapat dimuat. Periksa koneksi, lalu ubah tanggal atau coba kembali.";
                        editScheduleError.classList.remove("d-none");
                    }
                }
                return;
            }
            if (
                `${editScheduleDate.value}:${editScheduleTime.value}:${byId("editScheduleId")?.value || ""}` !==
                requestKey
            ) {
                return;
            }

            const busyRoomIds = new Set(
                schedules
                    .filter(
                        (schedule) =>
                            String(schedule.id_jadwal) !== String(scheduleId) &&
                            schedule.tanggal === date &&
                            editMinutes(schedule.jam_mulai) < end &&
                            editMinutes(schedule.jam_selesai) >
                                editMinutes(start),
                    )
                    .map((schedule) => String(schedule.id_ruangan)),
            );
            const availableRooms = JSON.parse(
                editScheduleRoom.dataset.allOptions,
            ).filter(
                (room) =>
                    editCourseLocationType !== "daring" &&
                    room.capacity >= editStudentCount &&
                    (editCourseLocationType === "lab"
                        ? room.type === "praktik"
                        : room.type !== "praktik" ||
                          editCourseMethods.includes("praktik")) &&
                    !busyRoomIds.has(String(room.value)),
            );

            editScheduleRoom.innerHTML = "";
            const placeholder = document.createElement("option");
            placeholder.value = "";
            placeholder.textContent =
                editCourseLocationType === "daring"
                    ? "Mata kuliah daring tidak memerlukan ruangan"
                    : availableRooms.length
                      ? "Pilih Ruangan Kosong"
                      : "Tidak ada ruangan sesuai kapasitas dan jadwal";
            editScheduleRoom.appendChild(placeholder);
            availableRooms.forEach((room) => {
                const option = document.createElement("option");
                option.value = room.value;
                option.textContent = room.label;
                option.dataset.capacity = room.capacity;
                option.dataset.roomType = room.type;
                editScheduleRoom.appendChild(option);
            });
            editScheduleRoom.value = availableRooms.some(
                (room) => String(room.value) === String(selectedRoom),
            )
                ? selectedRoom
                : "";
            editScheduleRoom.disabled = availableRooms.length === 0;
        };

        const openEditSchedule = (button) => {
            byId("editScheduleId").value = button.dataset.scheduleId;
            editScheduleOriginalDate = button.dataset.scheduleDate;
            editScheduleOriginalTime = button.dataset.scheduleTime;
            const startsAt = Date.parse(
                `${button.dataset.scheduleDate}T${button.dataset.scheduleTime}:00+08:00`,
            );
            const endsAt = Date.parse(
                `${button.dataset.scheduleDate}T${button.dataset.scheduleEnd}:00+08:00`,
            );
            const now = Date.now();
            const isRunning = startsAt <= now && endsAt > now;
            editScheduleRunningNotice?.classList.toggle("d-none", !isRunning);
            if (editScheduleRunningNotice && isRunning) {
                editScheduleRunningNotice.textContent =
                    "Jadwal sedang berlangsung. Perubahan waktu hanya dapat diarahkan ke jam yang belum berjalan.";
            }
            setEditScheduleDosen(
                String(button.dataset.scheduleLecturers || "")
                    .split(",")
                    .filter(Boolean),
            );
            const rawMethods = button.dataset.scheduleMethod || "";
            const methods = rawMethods.trim().startsWith("[")
                ? JSON.parse(rawMethods)
                : rawMethods.split(/[\/,]/);
            editCourseMethods = (
                Array.isArray(methods) ? methods : [methods]
            ).map((method) => String(method).trim().toLowerCase());
            editCourseLocationType = String(
                button.dataset.scheduleLocation || "",
            )
                .trim()
                .toLowerCase();
            editScheduleDate.value = button.dataset.scheduleDate;
            editScheduleTime.value = button.dataset.scheduleTime;
            editStudentCount = Number(button.dataset.scheduleStudents || 0);
            refreshEditTimes();
            editScheduleTime.value = button.dataset.scheduleTime;
            editScheduleRoom.value = button.dataset.scheduleRoom;
            refreshEditRooms();
            if (editScheduleError) {
                editScheduleError.classList.add("d-none");
                editScheduleError.textContent = "";
            }
            bootstrap.Modal.getOrCreateInstance(editScheduleModal).show();
        };

        document.querySelectorAll(".excel-edit-schedule").forEach((button) => {
            button.addEventListener("click", () => {
                if (
                    button.id === "btnEditEvent" &&
                    byId("eventModal")?.classList.contains("show")
                ) {
                    const eventModal = byId("eventModal");
                    eventModal.addEventListener(
                        "hidden.bs.modal",
                        () => openEditSchedule(button),
                        { once: true },
                    );
                    bootstrap.Modal.getOrCreateInstance(eventModal).hide();
                    return;
                }
                openEditSchedule(button);
            });
        });

        const masterModal = byId("masterModal");
        const masterMkSuccess = masterModal?.dataset.masterMkSuccess;
        const masterRombelSuccess = masterModal?.dataset.masterRombelSuccess;
        const masterRuanganSuccess = masterModal?.dataset.masterRuanganSuccess;
        const masterDosenSuccess = masterModal?.dataset.masterDosenSuccess;
        const masterProdiSuccess = masterModal?.dataset.masterProdiSuccess;
        if (
            masterMkSuccess ||
            masterRombelSuccess ||
            masterRuanganSuccess ||
            masterDosenSuccess ||
            masterProdiSuccess
        ) {
            const successMessage = masterProdiSuccess
                ? masterProdiSuccess === "updated"
                    ? "Data program studi berhasil diperbarui."
                    : "Program studi berhasil ditambahkan."
                : masterDosenSuccess
                  ? masterDosenSuccess === "updated"
                      ? "Data dosen berhasil diperbarui."
                      : "Dosen berhasil ditambahkan."
                  : masterRuanganSuccess
                    ? masterRuanganSuccess === "updated"
                        ? "Data ruangan berhasil diperbarui."
                        : "Ruangan berhasil ditambahkan."
                    : masterRombelSuccess
                      ? masterRombelSuccess === "updated"
                          ? "Data rombel berhasil diperbarui."
                          : "Rombel berhasil ditambahkan."
                      : masterMkSuccess === "updated"
                        ? "Data mata kuliah berhasil diperbarui."
                        : "Mata kuliah berhasil ditambahkan.";
            showMasterNotification(successMessage, "Berhasil");
        }

        document
            .querySelectorAll(".excel-delete-schedule")
            .forEach((button) => {
                button.addEventListener("click", () => {
                    const fields = {
                        modalEventTitle: "title",
                        modalRombel: "rombel",
                        modalProdi: "prodi",
                        modalDosen: "dosen",
                        modalRoom: "room",
                        modalCapacity: "capacity",
                        modalTime: "time",
                    };
                    Object.entries(fields).forEach(([id, key]) => {
                        const element = document.getElementById(id);
                        if (element)
                            element.textContent = button.dataset[key] || "-";
                    });

                    const modalDeleteButton = byId("btnDeleteEvent");
                    if (!modalDeleteButton) return;
                    modalDeleteButton.hidden = false;
                    modalDeleteButton.href = "#";
                    modalDeleteButton.onclick = async (event) => {
                        event.preventDefault();
                        const confirmed = await new Promise((resolve) => {
                            const modal = byId("confirmModal");
                            if (!modal || !window.bootstrap) {
                                resolve(false);
                                return;
                            }

                            const modalInstance =
                                bootstrap.Modal.getOrCreateInstance(modal);
                            const titleElement = byId("confirmTitle");
                            const messageElement = byId("confirmMessage");
                            const actionButton = byId("confirmActionButton");
                            const cancelButton = document.querySelector(
                                "[data-confirm-cancel]",
                            );

                            if (titleElement)
                                titleElement.textContent = "Konfirmasi Hapus";
                            if (messageElement)
                                messageElement.textContent =
                                    "Hapus jadwal ini?";
                            if (actionButton) {
                                actionButton.textContent = "Hapus";
                                actionButton.className = "btn btn-danger px-4";
                            }

                            const finish = (result) => {
                                modalInstance.hide();
                                resolve(result);
                            };

                            if (actionButton)
                                actionButton.onclick = () => finish(true);
                            if (cancelButton)
                                cancelButton.onclick = () => finish(false);
                            modalInstance.show();
                        });

                        if (!confirmed) return;
                        modalDeleteButton.disabled = true;
                        try {
                            const response = await fetch(
                                `${data.deleteBase}/${button.dataset.scheduleId}`,
                                {
                                    method: "POST",
                                    headers: {
                                        "X-CSRF-TOKEN": csrf || "",
                                        Accept: "application/json",
                                    },
                                },
                            );
                            if (response.ok) {
                                window.location.reload();
                                return;
                            }
                            showNotification(
                                "Jadwal tidak dapat dihapus.",
                                "Penghapusan Gagal",
                            );
                        } catch (error) {
                            showNotification(
                                "Jadwal tidak dapat dihapus. Periksa koneksi internet, lalu coba kembali.",
                                "Penghapusan Gagal",
                            );
                        } finally {
                            modalDeleteButton.disabled = false;
                        }
                    };
                });
            });

        editScheduleDate?.addEventListener("change", () => {
            refreshEditTimes();
            void refreshEditRooms();
        });
        editScheduleTime?.addEventListener(
            "change",
            () => void refreshEditRooms(),
        );
        editScheduleForm?.addEventListener("submit", async (event) => {
            event.preventDefault();
            if (!editScheduleError) return;
            editScheduleError.classList.add("d-none");
            editScheduleSubmit.disabled = true;
            try {
                const response = await fetch(data.dropRoute, {
                    method: "POST",
                    headers: {
                        "Content-Type": "application/json",
                        "X-CSRF-TOKEN": csrf || "",
                        Accept: "application/json",
                    },
                    body: JSON.stringify({
                        id: byId("editScheduleId")?.value,
                        tanggal: editScheduleDate.value,
                        jam_mulai: editScheduleTime.value,
                        id_ruangan: editScheduleRoom.value,
                        id_dosen: selectedEditScheduleDosen().map(Number),
                    }),
                });
                if (response.status === 419) {
                    editScheduleError.textContent =
                        "Sesi administrator telah berakhir. Muat ulang halaman, lalu simpan kembali.";
                    editScheduleError.classList.remove("d-none");
                    return;
                }
                if (response.ok) {
                    window.location.reload();
                    return;
                }
                const body = await response.json().catch(() => ({}));
                const validationMessage = body.errors
                    ? Object.values(body.errors).flat()[0]
                    : null;
                editScheduleError.textContent =
                    body.msg ||
                    body.message ||
                    validationMessage ||
                    "Perubahan jadwal tidak dapat disimpan.";
                editScheduleError.classList.remove("d-none");
            } catch (error) {
                editScheduleError.textContent =
                    "Perubahan tidak dapat disimpan. Periksa koneksi internet, lalu coba kembali.";
                editScheduleError.classList.remove("d-none");
            } finally {
                editScheduleSubmit.disabled = false;
            }
        });
    }

    if (document.readyState === "loading") {
        document.addEventListener("DOMContentLoaded", initMasterPanels, {
            once: true,
        });
    } else {
        initMasterPanels();
    }
})();
