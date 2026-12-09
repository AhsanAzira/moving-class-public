(function () {
    "use strict";

    const scheduleDataElement = document.getElementById("schedule-data");
    if (scheduleDataElement) {
        try {
            const parsed = JSON.parse(scheduleDataElement.textContent || "{}");
            window.ScheduleData = { ...(window.ScheduleData || {}), ...parsed };
        } catch (error) {
            console.warn("Schedule JSON bootstrap failed.", error);
        }
    }

    const data = window.ScheduleData || {};
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content;
    const byId = (id) => document.getElementById(id);
    let scheduleLecturers = [];
    let scheduleLecturerLimit = 1;

    function appendOption(select, value, label, dataset = {}) {
        const option = document.createElement("option");
        option.value = String(value);
        option.textContent = String(label ?? "");
        Object.entries(dataset).forEach(([key, item]) => {
            option.dataset[key] = String(item);
        });
        select.append(option);
    }

    function initWeekSwitches() {
        const switches = document.querySelectorAll("[data-week-switch]");
        if (!switches.length) return;

        const closeSwitch = (weekSwitch) => {
            weekSwitch.classList.remove("is-open");
            weekSwitch
                .querySelector(".week-switch-toggle")
                ?.setAttribute("aria-expanded", "false");
        };

        switches.forEach((weekSwitch) => {
            const toggle = weekSwitch.querySelector(".week-switch-toggle");
            const options = [
                ...weekSwitch.querySelectorAll(".week-switch-btn"),
            ];
            if (!toggle) return;

            toggle.addEventListener("click", () => {
                const isOpen = weekSwitch.classList.toggle("is-open");
                toggle.setAttribute("aria-expanded", String(isOpen));
                if (isOpen)
                    options
                        .find((option) => option.classList.contains("active"))
                        ?.focus();
            });

            toggle.addEventListener("keydown", (event) => {
                if (
                    event.key === "ArrowDown" ||
                    event.key === "Enter" ||
                    event.key === " "
                ) {
                    event.preventDefault();
                    if (!weekSwitch.classList.contains("is-open"))
                        toggle.click();
                }
            });

            options.forEach((option, index) =>
                option.addEventListener("keydown", (event) => {
                    if (event.key === "Escape") {
                        closeSwitch(weekSwitch);
                        toggle.focus();
                    } else if (
                        event.key === "ArrowDown" ||
                        event.key === "ArrowUp"
                    ) {
                        event.preventDefault();
                        options[
                            (index +
                                (event.key === "ArrowDown" ? 1 : -1) +
                                options.length) %
                                options.length
                        ].focus();
                    }
                }),
            );
        });

        document.addEventListener("click", (event) => {
            switches.forEach((weekSwitch) => {
                if (!weekSwitch.contains(event.target)) closeSwitch(weekSwitch);
            });
        });
    }

    function initScheduleProdiPicker() {
        const picker = byId("scheduleProdiPicker");
        const valueField = byId("scheduleProdi");
        const trigger = byId("scheduleProdiButton");
        const label = byId("scheduleProdiLabel");
        const options = byId("scheduleProdiOptions");
        if (!picker || !valueField || !trigger || !label || !options) return;

        const setOpen = (isOpen) => {
            options.hidden = !isOpen;
            trigger.setAttribute("aria-expanded", String(isOpen));
        };

        trigger.addEventListener("click", () => {
            setOpen(options.hidden);
        });
        trigger.addEventListener("keydown", (event) => {
            if (
                event.key === "ArrowDown" ||
                event.key === "Enter" ||
                event.key === " "
            ) {
                event.preventDefault();
                setOpen(true);
                options.querySelector("[data-prodi-id]")?.focus();
            } else if (event.key === "Escape") {
                setOpen(false);
            }
        });
        options.addEventListener("click", (event) => {
            const option = event.target.closest("[data-prodi-id]");
            if (!option) return;
            valueField.value = option.dataset.prodiId;
            label.textContent = option.textContent.trim();
            options.querySelectorAll("[data-prodi-id]").forEach((item) => {
                item.setAttribute("aria-selected", String(item === option));
            });
            setOpen(false);
            valueField.dispatchEvent(new Event("change", { bubbles: true }));
        });
        options.addEventListener("keydown", (event) => {
            const items = [...options.querySelectorAll("[data-prodi-id]")];
            const currentIndex = items.indexOf(document.activeElement);
            if (event.key === "ArrowDown" || event.key === "ArrowUp") {
                event.preventDefault();
                const direction = event.key === "ArrowDown" ? 1 : -1;
                items[
                    Math.max(
                        0,
                        Math.min(items.length - 1, currentIndex + direction),
                    )
                ]?.focus();
            } else if (event.key === "Escape") {
                setOpen(false);
                trigger.focus();
            } else if (event.key === "Enter") {
                event.preventDefault();
                items[currentIndex]?.click();
            }
        });
        document.addEventListener("click", (event) => {
            if (!picker.contains(event.target)) setOpen(false);
        });
    }

    function showNotification(message, title = "Pemberitahuan") {
        const modal = byId("notificationModal");
        if (!modal || !window.bootstrap) {
            console.warn(title, message);
            return;
        }

        const titleElement = byId("notificationTitle");
        const messageElement = byId("notificationMessage");
        if (titleElement) titleElement.textContent = title;
        if (messageElement) messageElement.textContent = message;
        bootstrap.Modal.getOrCreateInstance(modal).show();
    }

    function showConfirm(message, options = {}) {
        const modal = byId("confirmModal");
        const title = options.title || "Konfirmasi";
        const confirmText = options.confirmText || "Lanjutkan";
        const confirmVariant = options.confirmVariant || "danger";

        return new Promise((resolve) => {
            if (!modal || !window.bootstrap) {
                resolve(false);
                return;
            }

            const titleElement = byId("confirmTitle");
            const messageElement = byId("confirmMessage");
            const actionButton = byId("confirmActionButton");
            const cancelButton = document.querySelector(
                "[data-confirm-cancel]",
            );
            const modalInstance = bootstrap.Modal.getOrCreateInstance(modal);

            if (titleElement) titleElement.textContent = title;
            if (messageElement) messageElement.textContent = message;
            if (actionButton) {
                actionButton.textContent = confirmText;
                actionButton.className = `btn ${confirmVariant === "primary" ? "btn-teal" : "btn-danger"} px-4`;
            }

            const complete = (result) => {
                modalInstance.hide();
                resolve(result);
            };

            if (actionButton) {
                actionButton.onclick = () => complete(true);
            }
            if (cancelButton) {
                cancelButton.onclick = () => complete(false);
            }

            modalInstance.show();
        });
    }

    function minutes(value) {
        const parts = String(value || "")
            .slice(0, 5)
            .split(":")
            .map(Number);
        return (parts[0] || 0) * 60 + (parts[1] || 0);
    }

    function roomPackageSlots(course, start) {
        const slotCount = Number(course?.jumlah_sesi) || 1;
        if (slotCount === 1) return [start];

        const standardStarts = ["08:00", "09:55", "13:00", "14:55"];
        const index = standardStarts.indexOf(start);
        const packageSlots =
            index < 0 ? [] : standardStarts.slice(index, index + slotCount);
        return packageSlots.length === slotCount ? packageSlots : [];
    }

    function witaNow() {
        const parts = new Intl.DateTimeFormat("en-CA", {
            timeZone: "Asia/Makassar",
            year: "numeric",
            month: "2-digit",
            day: "2-digit",
            hour: "2-digit",
            minute: "2-digit",
            second: "2-digit",
            hourCycle: "h23",
        })
            .formatToParts(new Date())
            .reduce((result, part) => {
                if (part.type !== "literal") result[part.type] = part.value;
                return result;
            }, {});
        return `${parts.year}-${parts.month}-${parts.day}T${parts.hour}:${parts.minute}:${parts.second}`;
    }

    function witaTimestamp(date, time) {
        return Date.parse(`${date}T${time}:00+08:00`);
    }

    function witaToday() {
        return witaNow().slice(0, 10);
    }

    function nextWitaSlot() {
        const current = witaNow();
        const totalMinutes =
            Number(current.slice(11, 13)) * 60 + Number(current.slice(14, 16));
        return Math.floor(totalMinutes / 5) * 5 + 5;
    }

    function prepareDateInput(input) {
        if (!input) return "";
        const today = witaToday();
        const minimum = input.min && input.min > today ? input.min : today;
        if (input.min !== minimum) input.min = minimum;

        let value =
            !input.value || input.value < minimum ? minimum : input.value;
        if (input.hasAttribute("data-weekday-only") && value === minimum) {
            const day = new Date(`${value}T00:00:00Z`).getUTCDay();
            if (day === 6 || day === 0) {
                const nextWeekday = new Date(`${value}T00:00:00Z`);
                nextWeekday.setUTCDate(
                    nextWeekday.getUTCDate() + (day === 6 ? 2 : 1),
                );
                value = nextWeekday.toISOString().slice(0, 10);
            }
        }
        if (input.max && value > input.max) value = "";
        if (input.value !== value) input.value = value;
        return input.value;
    }

    function semesterForDate(date) {
        const ganjil = data.semesterStarts?.["Semester Ganjil"];
        const genap = data.semesterStarts?.["Semester Genap"];
        if (ganjil && genap) {
            if (ganjil < genap) {
                return date >= ganjil && date < genap
                    ? "Semester Ganjil"
                    : "Semester Genap";
            }
            return date >= genap && date < ganjil
                ? "Semester Genap"
                : "Semester Ganjil";
        }
        if (ganjil)
            return date >= ganjil ? "Semester Ganjil" : "Semester Genap";
        if (genap) return date >= genap ? "Semester Genap" : "Semester Ganjil";
        return data.activeSemester || "Semester Ganjil";
    }

    function populateScheduleForm() {
        const prodi = byId("scheduleProdi");
        const rombel = byId("scheduleRombel");
        const mk = byId("scheduleMk");
        if (!prodi || !rombel || !mk) return;

        const selectedProdi = String(prodi.value);
        const scheduleDate = prepareDateInput(byId("scheduleDate"));
        const semester = semesterForDate(scheduleDate);
        const parity = semester === "Semester Genap" ? 0 : 1;
        const rombelRows = selectedProdi
            ? (data.rombel || []).filter(
                  (row) =>
                      String(row.id_prodi) === selectedProdi &&
                      Number(row.semester) % 2 === parity,
              )
            : [];
        rombel.innerHTML = `<option value="">${selectedProdi ? `Pilih Rombel (${semester})` : "Pilih Prodi dahulu"}</option>`;
        rombelRows.forEach((row) => {
            appendOption(
                rombel,
                row.id_rombel,
                `${row.nama_kelas} - ${row.jumlah_mahasiswa} mhs`,
            );
        });
        rombel.disabled = rombelRows.length === 0;
        mk.innerHTML = '<option value="">Pilih Rombel dahulu</option>';
        mk.disabled = true;
        updateAvailableRooms();
    }

    function populateCoursesForRombel() {
        const rombel = byId("scheduleRombel");
        const mk = byId("scheduleMk");
        if (!rombel || !mk) return;

        const selectedRombel = (data.rombel || []).find(
            (row) => String(row.id_rombel) === String(rombel.value),
        );
        const courses = selectedRombel
            ? (data.mataKuliah || []).filter(
                  (row) =>
                      String(row.id_prodi) ===
                          String(selectedRombel.id_prodi) &&
                      String(row.semester) === String(selectedRombel.semester),
              )
            : [];
        mk.innerHTML = `<option value="">${selectedRombel ? "Pilih Mata Kuliah" : "Pilih Rombel dahulu"}</option>`;
        courses.forEach((row) => {
            appendOption(mk, row.id_mk, `${row.nama_mk} - ${row.sks} SKS`);
        });
        mk.disabled = courses.length === 0;
        updateAvailableRooms();
    }

    function scheduleLecturerPickers() {
        return Array.from(document.querySelectorAll("[data-lecturer-picker]"));
    }

    function renderScheduleLecturerPickers() {
        const pickers = scheduleLecturerPickers();
        const selectedIds = pickers
            .map(
                (picker) => picker.querySelector('input[type="hidden"]')?.value,
            )
            .filter(Boolean);

        pickers.forEach((picker) => {
            const input = picker.querySelector(".lecturer-picker-input");
            const hidden = picker.querySelector('input[type="hidden"]');
            const list = picker.querySelector(".lecturer-picker-options");
            if (!input || !hidden || !list) return;

            const query =
                picker.dataset.showAll === "true"
                    ? ""
                    : input.value.trim().toLocaleLowerCase();
            list.replaceChildren();
            const matches = scheduleLecturers.filter((lecturer) => {
                const id = String(lecturer.id_dosen);
                const name = String(lecturer.nama_dosen || "");
                return (
                    (!selectedIds.includes(id) || id === hidden.value) &&
                    (!query ||
                        name.toLocaleLowerCase().includes(query) ||
                        id === hidden.value)
                );
            });

            if (!matches.length) {
                const empty = document.createElement("div");
                empty.className = "lecturer-picker-empty";
                empty.textContent =
                    "Tidak ada dosen yang sesuai dengan pencarian.";
                list.append(empty);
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
                    option.dataset.lecturerId = lecturer.id_dosen;
                    option.textContent = lecturer.nama_dosen;
                    list.append(option);
                });
            }

            const isOpen = picker.dataset.open === "true";
            list.hidden = !isOpen;
            input.setAttribute("aria-expanded", String(isOpen));
            picker
                .querySelector("[data-lecturer-toggle]")
                ?.setAttribute("aria-expanded", String(isOpen));
        });

        const addButton = byId("addScheduleDosen");
        if (addButton) {
            addButton.classList.toggle("d-none", scheduleLecturerLimit < 2);
            addButton.disabled = pickers.length >= scheduleLecturerLimit;
        }
    }

    function setScheduleLecturerPickerOpen(picker, isOpen, showAll = false) {
        picker.dataset.open = String(isOpen);
        picker.dataset.showAll = String(showAll);
        renderScheduleLecturerPickers();
    }

    function initScheduleLecturerPicker(picker) {
        const input = picker.querySelector(".lecturer-picker-input");
        const hidden = picker.querySelector('input[type="hidden"]');
        const list = picker.querySelector(".lecturer-picker-options");
        const toggle = picker.querySelector("[data-lecturer-toggle]");
        if (!input || !hidden || !list || !toggle) return;

        input.addEventListener("focus", () => {
            if (hidden.value) input.select();
            setScheduleLecturerPickerOpen(picker, true);
        });
        input.addEventListener("input", () => {
            hidden.value = "";
            picker.dataset.showAll = "false";
            setScheduleLecturerPickerOpen(picker, true);
        });
        input.addEventListener("keydown", (event) => {
            if (event.key === "Escape") {
                setScheduleLecturerPickerOpen(picker, false);
            } else if (event.key === "ArrowDown") {
                event.preventDefault();
                if (picker.dataset.open !== "true")
                    setScheduleLecturerPickerOpen(picker, true, true);
                list.querySelector("[data-lecturer-id]")?.focus();
            } else if (
                event.key === "Enter" &&
                picker.dataset.open === "true"
            ) {
                event.preventDefault();
                list.querySelector("[data-lecturer-id]")?.click();
            }
        });
        list.addEventListener("keydown", (event) => {
            const options = [...list.querySelectorAll("[data-lecturer-id]")];
            const activeIndex = options.indexOf(document.activeElement);
            if (event.key === "ArrowDown" || event.key === "ArrowUp") {
                event.preventDefault();
                const direction = event.key === "ArrowDown" ? 1 : -1;
                options[
                    Math.max(
                        0,
                        Math.min(options.length - 1, activeIndex + direction),
                    )
                ]?.focus();
            } else if (event.key === "Escape") {
                setScheduleLecturerPickerOpen(picker, false);
                input.focus();
            }
        });
        list.addEventListener("click", (event) => {
            const option = event.target.closest("[data-lecturer-id]");
            if (!option) return;
            const lecturer = scheduleLecturers.find(
                (row) => String(row.id_dosen) === option.dataset.lecturerId,
            );
            if (!lecturer) return;
            hidden.value = lecturer.id_dosen;
            input.value = lecturer.nama_dosen;
            picker.dataset.showAll = "false";
            setScheduleLecturerPickerOpen(picker, false);
        });
        toggle.addEventListener("click", () => {
            const opening = picker.dataset.open !== "true";
            input.focus();
            setScheduleLecturerPickerOpen(picker, opening, opening);
        });
    }

    function populateLecturers() {
        const mk = byId("scheduleMk");
        const primaryPicker = byId("scheduleDosenPicker");
        if (!mk || !primaryPicker) return;
        scheduleLecturers = data.dosen || [];
        const assignedLecturers = data.mkDosen?.[mk.value] || [];
        scheduleLecturerLimit = Math.max(assignedLecturers.length, 1);
        primaryPicker
            .querySelector(".lecturer-picker-input")
            ?.removeAttribute("disabled");
        primaryPicker
            .querySelector("[data-lecturer-toggle]")
            ?.removeAttribute("disabled");
        primaryPicker.querySelector(".lecturer-picker-input").value = "";
        primaryPicker.querySelector('input[type="hidden"]').value = "";
        byId("additionalScheduleDosen")?.replaceChildren();
        renderScheduleLecturerPickers();
    }

    function addScheduleLecturer() {
        const container = byId("additionalScheduleDosen");
        if (
            !container ||
            scheduleLecturerPickers().length >= scheduleLecturerLimit
        )
            return;
        const row = document.createElement("div");
        row.className = "d-flex gap-2";
        const pickerId = `scheduleDosenAdditional${container.children.length + 1}`;
        const picker = document.createElement("div");
        picker.className = "lecturer-picker flex-grow-1";
        picker.dataset.lecturerPicker = "";
        const input = document.createElement("input");
        input.type = "search";
        input.id = `${pickerId}Search`;
        input.className = "form-control lecturer-picker-input";
        input.placeholder = "Cari atau pilih dosen";
        input.setAttribute("aria-label", "Cari atau pilih dosen tambahan");
        input.setAttribute("role", "combobox");
        input.setAttribute("aria-autocomplete", "list");
        input.setAttribute("aria-expanded", "false");
        input.setAttribute("aria-controls", `${pickerId}Options`);
        input.autocomplete = "off";
        const hidden = document.createElement("input");
        hidden.type = "hidden";
        hidden.name = "id_dosen_tambahan[]";
        const list = document.createElement("div");
        list.id = `${pickerId}Options`;
        list.className = "lecturer-picker-options";
        list.setAttribute("role", "listbox");
        list.hidden = true;
        const toggle = document.createElement("button");
        toggle.type = "button";
        toggle.className = "lecturer-picker-toggle";
        toggle.setAttribute("data-lecturer-toggle", "");
        toggle.setAttribute("aria-label", "Tampilkan daftar dosen");
        toggle.setAttribute("aria-expanded", "false");
        toggle.setAttribute("aria-controls", `${pickerId}Options`);
        toggle.innerHTML =
            '<i class="bi bi-chevron-down" aria-hidden="true"></i>';
        picker.append(input, hidden, list, toggle);
        initScheduleLecturerPicker(picker);
        const remove = document.createElement("button");
        remove.type = "button";
        remove.className = "btn btn-light";
        remove.setAttribute("aria-label", "Hapus dosen tambahan");
        remove.title = "Hapus dosen tambahan";
        remove.innerHTML = '<i class="bi bi-x-lg" aria-hidden="true"></i>';
        remove.addEventListener("click", () => {
            row.remove();
            renderScheduleLecturerPickers();
        });
        row.append(picker, remove);
        container.append(row);
        setScheduleLecturerPickerOpen(picker, true, true);
    }

    function populateTimes() {
        const date = byId("scheduleDate");
        const time = byId("scheduleTime");
        const searchDate = byId("roomSearchDate");
        const searchTime = byId("roomSearchTime");
        if (!date || !time) return;
        const scheduleDate = prepareDateInput(date);
        const roomSearchDate = prepareDateInput(searchDate);
        const selectedCourse = (data.mataKuliah || []).find(
            (row) => String(row.id_mk) === String(byId("scheduleMk")?.value),
        );
        const getValidTimes = (dateValue, course = null) => {
            const friday = new Date(`${dateValue}T00:00:00Z`).getUTCDay() === 5;
            const earliest = dateValue === witaToday() ? nextWitaSlot() : 0;
            return (data.slotTimes || []).filter((start) => {
                const packageSlots = roomPackageSlots(course, start);
                return (
                    packageSlots.length > 0 &&
                    packageSlots.every((slot) => {
                        const end = minutes(slot) + 100;
                        return (
                            minutes(slot) >= earliest &&
                            end <= 17 * 60 &&
                            (!friday ||
                                minutes(slot) >= 13 * 60 ||
                                end <= 11 * 60 + 35)
                        );
                    })
                );
            });
        };
        const validScheduleTimes = getValidTimes(scheduleDate, selectedCourse);
        const validSearchTimes = getValidTimes(roomSearchDate);
        const renderTimes = (select, valid) => {
            if (!select) return;
            const current = select.value;
            select.innerHTML = valid
                .map((start) => `<option value="${start}">${start}</option>`)
                .join("");
            if (valid.some((start) => start === current))
                select.value = current;
            select.disabled = valid.length === 0;
        };
        renderTimes(time, validScheduleTimes);
        renderTimes(searchTime, validSearchTimes);
    }

    function normalizedRoomType(value) {
        const type = String(value || "")
            .trim()
            .toLocaleLowerCase();
        if (type === "teori" || type === "kuliah") return "teori";
        if (type === "praktik" || type === "praktikum") return "praktik";
        return "";
    }

    function normalizedRoomTypes(value) {
        let values = Array.isArray(value) ? value : [value].filter(Boolean);
        if (typeof value === "string") {
            try {
                const parsed = JSON.parse(value);
                if (Array.isArray(parsed)) values = parsed;
            } catch {
                values = [value];
            }
        }

        return [...new Set(values.map(normalizedRoomType).filter(Boolean))];
    }

    const availabilityByDate = new Map();

    function schedulesForDate(date) {
        if (availabilityByDate.has(date)) return availabilityByDate.get(date);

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
                    throw new Error("Respons ketersediaan jadwal tidak valid.");
                }
                return payload.schedules;
            })
            .catch((error) => {
                availabilityByDate.delete(date);
                throw error;
            });

        availabilityByDate.set(date, request);
        return request;
    }

    async function updateAvailableRooms() {
        const roomSelect = byId("scheduleRoom");
        const date = byId("scheduleDate")?.value;
        const start = byId("scheduleTime")?.value;
        const rombelId = byId("scheduleRombel")?.value;
        const mkId = byId("scheduleMk")?.value;
        const course = (data.mataKuliah || []).find(
            (row) => String(row.id_mk) === String(mkId),
        );
        const packageSlots =
            course && start ? roomPackageSlots(course, start) : [];
        const roomTypes = normalizedRoomTypes(course?.metode);
        const acceptsAnyRoomType = roomTypes.includes("praktik");
        const requiresPracticeRoom =
            String(course?.jenis_tempat || "")
                .trim()
                .toLowerCase() === "lab";
        if (!roomSelect) return;

        if (!roomSelect.dataset.allOptions) {
            roomSelect.dataset.allOptions = JSON.stringify(
                [...roomSelect.options].map((option) => ({
                    value: option.value,
                    label: option.textContent.trim(),
                    capacity: option.dataset.capacity || "",
                    type: option.dataset.roomType || "",
                    blocked: option.dataset.blocked === "1",
                })),
            );
        }

        const allRooms = JSON.parse(roomSelect.dataset.allOptions);
        const isOnlineCourse =
            String(course?.jenis_tempat || "")
                .trim()
                .toLowerCase() === "daring";
        const rombel = (data.rombel || []).find(
            (row) => String(row.id_rombel) === String(rombelId),
        );
        const minimumCapacity = Number(rombel?.jumlah_mahasiswa || 0);
        const requestKey = `${date}:${start}:${rombelId}:${mkId}`;
        if (isOnlineCourse) {
            roomSelect.innerHTML =
                '<option value="">Mata kuliah daring tidak memerlukan ruangan</option>';
            roomSelect.disabled = true;
            return;
        }

        let schedules = [];
        if (date && start && course) {
            roomSelect.disabled = true;
            roomSelect.innerHTML =
                '<option value="">Memeriksa ketersediaan...</option>';
            try {
                schedules = await schedulesForDate(date);
            } catch (error) {
                console.error(error);
                if (
                    `${byId("scheduleDate")?.value}:${byId("scheduleTime")?.value}:${byId("scheduleRombel")?.value}:${byId("scheduleMk")?.value}` ===
                    requestKey
                ) {
                    roomSelect.innerHTML =
                        '<option value="">Ketersediaan gagal diperiksa</option>';
                    roomSelect.disabled = true;
                    showNotification(
                        "Jadwal ruangan tidak dapat dimuat. Periksa koneksi, lalu pilih tanggal kembali.",
                        "Pemeriksaan Ketersediaan Gagal",
                    );
                }
                return;
            }
            if (
                `${byId("scheduleDate")?.value}:${byId("scheduleTime")?.value}:${byId("scheduleRombel")?.value}:${byId("scheduleMk")?.value}` !==
                requestKey
            ) {
                return;
            }
        }
        const busyRoomIds = new Set(
            schedules
                .filter((row) =>
                    packageSlots.some(
                        (slot) =>
                            minutes(row.jam_mulai) < minutes(slot) + 100 &&
                            minutes(row.jam_selesai) > minutes(slot),
                    ),
                )
                .map((row) => String(row.id_ruangan)),
        );
        const currentValue = roomSelect.value;
        const available = allRooms.filter(
            (room) =>
                room.value &&
                (requiresPracticeRoom
                    ? normalizedRoomType(room.type) === "praktik"
                    : acceptsAnyRoomType ||
                      roomTypes.includes(normalizedRoomType(room.type))) &&
                !room.blocked &&
                !busyRoomIds.has(String(room.value)) &&
                Number(room.capacity) >= minimumCapacity,
        );

        const roomPlaceholder = !course
            ? "Pilih Mata Kuliah dahulu"
            : !date || !start
              ? "Pilih Tanggal dan Jam dahulu"
              : available.length
                ? "Pilih Ruangan Tersedia"
                : "Tidak ada ruangan sesuai jenis, kapasitas, dan jadwal";
        roomSelect.innerHTML = `<option value="">${roomPlaceholder}</option>`;
        available.forEach((room) => {
            appendOption(roomSelect, room.value, room.label, {
                capacity: room.capacity,
            });
        });
        roomSelect.value = available.some(
            (room) => String(room.value) === String(currentValue),
        )
            ? currentValue
            : "";
        roomSelect.disabled = !course || !date || !start || !available.length;
    }

    function showEvent(card) {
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
            if (byId(id)) byId(id).textContent = card.dataset[key] || "-";
        });
        const editButton = byId("btnEditEvent");
        if (editButton) {
            [
                "id",
                "date",
                "time",
                "room",
                "students",
                "lecturers",
                "method",
                "location",
            ].forEach((key) => {
                editButton.dataset[
                    `schedule${key[0].toUpperCase()}${key.slice(1)}`
                ] =
                    card.dataset[
                        `schedule${key[0].toUpperCase()}${key.slice(1)}`
                    ] || "";
            });
            editButton.dataset.scheduleEnd = card.dataset.end || "";
            editButton.hidden =
                witaTimestamp(card.dataset.date, card.dataset.end) <=
                Date.parse(`${witaNow()}+08:00`);
        }
        const deleteButton = byId("btnDeleteEvent");
        const canManage = true;
        if (deleteButton) {
            deleteButton.href = "#";
            deleteButton.hidden = !canManage;
            deleteButton.onclick = async (event) => {
                event.preventDefault();
                const confirmed = await showConfirm(
                    "Jadwal ini akan dihapus secara permanen. Apakah Anda ingin melanjutkan?",
                    {
                        title: "Konfirmasi Hapus",
                        confirmText: "Hapus",
                        confirmVariant: "danger",
                    },
                );
                if (!confirmed) return;
                const response = await fetch(
                    `${data.deleteBase}/${card.dataset.eventId}`,
                    {
                        method: "POST",
                        headers: {
                            "X-CSRF-TOKEN": csrf,
                            Accept: "application/json",
                        },
                    },
                );
                if (response.ok) window.location.reload();
                else
                    showNotification(
                        "Jadwal tidak dapat dihapus. Silakan coba kembali.",
                        "Penghapusan Gagal",
                    );
            };
        }
        if (window.bootstrap && byId("eventModal"))
            bootstrap.Modal.getOrCreateInstance(byId("eventModal")).show();
    }

    function roomCell(roomId, date, start) {
        const row = document.querySelector(
            `.room-grid tbody tr.hour-row[data-date="${date}"][data-start="${start}"]`,
        );
        const roomHeader = row
            ?.closest("table")
            ?.querySelector(`thead th.room-col[data-room="${roomId}"]`);
        if (!row || !roomHeader) return null;

        const timeHeader = row.querySelector("th.time-hour-cell");
        const cellIndex = roomHeader.cellIndex - (timeHeader ? 0 : 1);
        return row.cells[cellIndex] || null;
    }

    function updateCardStatuses() {
        const now = Date.parse(`${witaNow()}+08:00`);
        document
            .querySelectorAll(".schedule-card[data-date][data-start][data-end]")
            .forEach((card) => {
                const start = witaTimestamp(
                    card.dataset.date,
                    card.dataset.start,
                );
                const end = witaTimestamp(card.dataset.date, card.dataset.end);
                card.classList.remove("card-finished", "card-running");
                if (end <= now) {
                    card.classList.add("card-finished");
                    card.dataset.status = "Kelas sudah selesai";
                } else if (start <= now) {
                    card.classList.add("card-running");
                    card.dataset.status = "Kelas sedang berlangsung";
                } else {
                    delete card.dataset.status;
                }
                card.classList.toggle(
                    "card-drag-locked",
                    card.classList.contains("card-finished") ||
                        card.classList.contains("card-running"),
                );
            });
    }

    function updateProdiEditButtons() {
        const now = Date.parse(`${witaNow()}+08:00`);
        document
            .querySelectorAll(
                ".excel-schedule-time[data-schedule-date][data-schedule-end]",
            )
            .forEach((time) => {
                const endsAt = witaTimestamp(
                    time.dataset.scheduleDate,
                    time.dataset.scheduleEnd,
                );
                const status = time.nextElementSibling;
                if (status?.classList.contains("excel-schedule-status")) {
                    status.hidden = endsAt > now;
                }
            });
        document
            .querySelectorAll(
                ".excel-edit-schedule[data-schedule-date][data-schedule-time][data-schedule-end]",
            )
            .forEach((button) => {
                const endsAt = witaTimestamp(
                    button.dataset.scheduleDate,
                    button.dataset.scheduleEnd,
                );
                button.hidden = endsAt <= now;
            });
    }

    function initWeekdayDateInputs() {
        document
            .querySelectorAll('input[type="date"][data-weekday-only]')
            .forEach((input) => {
                input.addEventListener("change", (event) => {
                    if (!input.value) {
                        input.setCustomValidity("");
                        return;
                    }

                    const day = new Date(`${input.value}T00:00:00`).getDay();
                    if (day === 0 || day === 6) {
                        event.stopImmediatePropagation();
                        input.value = "";
                        input.setCustomValidity(
                            "Tanggal hanya dapat dipilih dari Senin sampai Jumat.",
                        );
                        input.reportValidity();
                        return;
                    }

                    input.setCustomValidity("");
                });
            });
    }

    document.addEventListener("DOMContentLoaded", () => {
        initWeekdayDateInputs();
        const headerOptions = document.querySelector(".header-options");
        const dropdownToggle = headerOptions?.querySelector(
            '[data-bs-toggle="dropdown"]',
        );
        const headerOptionsMenu = headerOptions?.querySelector(
            ".header-options-menu",
        );
        const fitHeaderOptionsMenu = () => {
            if (!dropdownToggle || !headerOptionsMenu) return;
            if (!headerOptionsMenu.classList.contains("show")) return;

            const toggleBounds = dropdownToggle.getBoundingClientRect();
            const spaceBelow = Math.max(
                0,
                window.innerHeight - toggleBounds.bottom - 12,
            );
            const spaceAbove = Math.max(0, toggleBounds.top - 12);
            const openAbove =
                headerOptionsMenu.scrollHeight > spaceBelow &&
                spaceAbove > spaceBelow;
            const availableSpace = openAbove ? spaceAbove : spaceBelow;

            headerOptionsMenu.classList.toggle(
                "header-options-menu-above",
                openAbove,
            );
            headerOptionsMenu.style.maxHeight = `${Math.max(120, availableSpace)}px`;
        };
        headerOptions?.addEventListener(
            "shown.bs.dropdown",
            fitHeaderOptionsMenu,
        );
        headerOptions?.addEventListener("hidden.bs.dropdown", () => {
            headerOptionsMenu?.classList.remove("header-options-menu-above");
            headerOptionsMenu?.style.removeProperty("max-height");
        });
        window.addEventListener("resize", fitHeaderOptionsMenu);
        headerOptions?.addEventListener("click", (event) => {
            if (
                !(event.target instanceof Element) ||
                !event.target.closest('[data-bs-toggle="modal"]')
            ) {
                return;
            }
            if (dropdownToggle)
                bootstrap.Dropdown.getInstance(dropdownToggle)?.hide();
        });
        const scheduleActionsModal = byId("scheduleActionsModal");
        const bulkDeleteForm = byId("bulkScheduleDeleteForm");
        const bulkDeleteProdi = byId("bulkScheduleDeleteProdi");
        const bulkDeleteRombel = byId("bulkScheduleDeleteRombel");
        const bulkDeletePeriod = byId("bulkScheduleDeletePeriod");
        const bulkDeleteDateField = byId("bulkScheduleDeleteDateField");
        const bulkDeleteDate = byId("bulkScheduleDeleteDate");
        const bulkDeleteAllDates = byId("bulkScheduleDeleteAllDates");
        const syncBulkDeleteFields = () => {
            if (
                !bulkDeleteProdi ||
                !bulkDeleteRombel ||
                !bulkDeletePeriod ||
                !bulkDeleteDate ||
                !bulkDeleteDateField ||
                !bulkDeleteAllDates
            )
                return;
            const prodiValue = bulkDeleteProdi.value;
            const hasProdi = Boolean(prodiValue);
            const allProdi = prodiValue === "all";
            [...bulkDeleteRombel.options].forEach((option) => {
                const isPlaceholder = option.value === "";
                const isAllOption = option.value === "all";
                option.hidden =
                    !isPlaceholder &&
                    !isAllOption &&
                    (!hasProdi ||
                        (!allProdi && option.dataset.prodiId !== prodiValue));
            });
            if (
                bulkDeleteRombel.value !== "" &&
                bulkDeleteRombel.value !== "all" &&
                !allProdi &&
                bulkDeleteRombel.selectedOptions[0]?.dataset.prodiId !==
                    prodiValue
            ) {
                bulkDeleteRombel.value = "";
            }
            bulkDeleteRombel.disabled = !hasProdi;

            const hasRombel = Boolean(bulkDeleteRombel.value);
            bulkDeletePeriod.disabled = !hasRombel;

            const allDates = bulkDeletePeriod.value === "all";
            const requiresDate = hasRombel && bulkDeletePeriod.value !== "all";
            bulkDeleteDateField.hidden = false;
            bulkDeleteDate.hidden = allDates;
            bulkDeleteDate.disabled = !requiresDate;
            bulkDeleteDate.required = requiresDate;
            bulkDeleteAllDates.hidden = !(hasRombel && allDates);
        };
        const setScheduleActionMode = (mode) => {
            document
                .querySelectorAll("[data-schedule-mode]")
                .forEach((button) => {
                    button.classList.toggle(
                        "active",
                        button.dataset.scheduleMode === mode,
                    );
                });
            scheduleActionsModal?.classList.toggle(
                "is-delete-mode",
                mode === "delete",
            );
            scheduleActionsModal
                ?.querySelector(".schedule-add-panel")
                ?.classList.toggle("d-none", mode !== "add");
            scheduleActionsModal
                ?.querySelector(".schedule-delete-panel")
                ?.classList.toggle("d-none", mode !== "delete");
            const label = byId("scheduleModeLabel");
            if (label)
                label.textContent =
                    mode === "delete" ? "Hapus jadwal" : "Tambah jadwal";
            if (mode === "delete") syncBulkDeleteFields();
        };
        document.querySelectorAll("[data-schedule-mode]").forEach((button) => {
            button.addEventListener("click", () =>
                setScheduleActionMode(button.dataset.scheduleMode),
            );
        });
        scheduleActionsModal?.addEventListener(
            "show.bs.modal",
            syncBulkDeleteFields,
        );
        bulkDeleteProdi?.addEventListener("change", () => {
            bulkDeleteRombel.value = "";
            bulkDeletePeriod.value = "";
            syncBulkDeleteFields();
        });
        bulkDeleteRombel?.addEventListener("change", () => {
            bulkDeletePeriod.value = "";
            syncBulkDeleteFields();
        });
        bulkDeletePeriod?.addEventListener("change", syncBulkDeleteFields);
        bulkDeleteDate?.addEventListener("change", syncBulkDeleteFields);
        bulkDeleteForm?.addEventListener("submit", async (event) => {
            if (bulkDeleteForm.dataset.confirmed === "true") {
                delete bulkDeleteForm.dataset.confirmed;
                return;
            }

            event.preventDefault();
            const incomplete =
                !bulkDeleteProdi.value ||
                !bulkDeleteRombel.value ||
                !bulkDeletePeriod.value ||
                (["day", "week"].includes(bulkDeletePeriod.value) &&
                    !bulkDeleteDate.value);
            if (incomplete) {
                showNotification(
                    "Silakan lengkapi seluruh pilihan sebelum melanjutkan.",
                    "Data Belum Lengkap",
                );
                return;
            }

            const confirmed = await showConfirm(
                "Jadwal dalam cakupan yang dipilih akan dihapus secara permanen. Apakah Anda ingin melanjutkan?",
                {
                    title: "Konfirmasi Hapus",
                    confirmText: "Ya",
                    confirmVariant: "danger",
                },
            );
            if (!confirmed) return;
            bulkDeleteForm.dataset.confirmed = "true";
            bulkDeleteForm.requestSubmit();
        });
        scheduleActionsModal?.addEventListener("hidden.bs.modal", () => {
            setScheduleActionMode("add");
            bulkDeleteForm?.reset();
            if (bulkDeleteProdi) bulkDeleteProdi.value = "";
            if (bulkDeleteRombel) bulkDeleteRombel.value = "";
            if (bulkDeletePeriod) bulkDeletePeriod.value = "";
            syncBulkDeleteFields();
        });
        if (data.bulkDeleteSuccess)
            showNotification(
                "Jadwal pada cakupan yang dipilih berhasil dihapus.",
                "Penghapusan Berhasil",
            );
        else if (data.bulkDeleteError)
            showNotification(data.bulkDeleteError, "Penghapusan Gagal");
        initWeekSwitches();
        initScheduleProdiPicker();
        byId("scheduleProdi")?.addEventListener("change", populateScheduleForm);
        byId("scheduleRombel")?.addEventListener(
            "change",
            populateCoursesForRombel,
        );
        byId("scheduleMk")?.addEventListener("change", () => {
            populateTimes();
            updateAvailableRooms();
        });
        document
            .querySelectorAll("[data-lecturer-picker]")
            .forEach(initScheduleLecturerPicker);
        document.addEventListener("click", (event) => {
            if (event.target.closest("#addScheduleDosen")) return;
            const clickedPicker = event.target.closest(
                "[data-lecturer-picker]",
            );
            scheduleLecturerPickers().forEach((picker) => {
                if (
                    picker !== clickedPicker &&
                    picker.dataset.open === "true"
                ) {
                    setScheduleLecturerPickerOpen(picker, false);
                }
            });
        });
        byId("addScheduleDosen")?.addEventListener(
            "click",
            addScheduleLecturer,
        );
        byId("scheduleDate")?.addEventListener("change", () => {
            populateScheduleForm();
            populateTimes();
            updateAvailableRooms();
        });
        byId("roomSearchDate")?.addEventListener("change", populateTimes);
        byId("scheduleTime")?.addEventListener("change", updateAvailableRooms);
        populateScheduleForm();
        populateTimes();
        updateAvailableRooms();
        window.ScheduleSearch.init({
            data,
            byId,
            minutes,
            schedulesForDate,
            roomCell,
            showNotification,
        });
        document.querySelectorAll(".schedule-card").forEach((card) => {
            card.addEventListener("click", () => showEvent(card));
        });
        updateCardStatuses();
        updateProdiEditButtons();
        window.setInterval(() => {
            updateCardStatuses();
            updateProdiEditButtons();
        }, 30000);
    });
})();
