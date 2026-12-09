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

    function populateScheduleForm() {
        const prodi = byId("scheduleProdi");
        const semester = byId("scheduleSemester");
        const rombel = byId("scheduleRombel");
        const mk = byId("scheduleMk");
        const dosen = byId("scheduleDosen");
        if (!semester || !rombel || !mk || !dosen || !prodi) return;

        const selectedProdi = String(prodi.value);
        const selectedSemester = String(semester.value);
        const matches = (row) =>
            String(row.id_prodi) === selectedProdi &&
            (!selectedSemester || String(row.semester) === selectedSemester);
        const options = (select, rows, label, placeholder) => {
            select.innerHTML = `<option value="">${placeholder}</option>`;
            rows.forEach((row) => {
                select.insertAdjacentHTML(
                    "beforeend",
                    `<option value="${row.id_rombel || row.id_mk}">${label(row)}</option>`,
                );
            });
            select.disabled = rows.length === 0;
        };

        options(
            rombel,
            (data.rombel || []).filter(matches),
            (row) => `${row.nama_kelas} - ${row.jumlah_mahasiswa} mhs`,
            "Pilih Rombel",
        );
        options(
            mk,
            (data.mataKuliah || []).filter(matches),
            (row) => `${row.nama_mk} - ${row.sks} SKS`,
            "Pilih Mata Kuliah",
        );
        dosen.innerHTML = '<option value="">Pilih Mata Kuliah dahulu</option>';
        dosen.disabled = true;
    }

    function populateLecturers() {
        const mk = byId("scheduleMk");
        const dosen = byId("scheduleDosen");
        if (!mk || !dosen) return;
        const lecturers = data.mkDosen?.[mk.value] || [];
        dosen.innerHTML = '<option value="">Pilih Dosen</option>';
        lecturers.forEach((row) =>
            dosen.insertAdjacentHTML(
                "beforeend",
                `<option value="${row.id_dosen}">${row.nama_dosen}</option>`,
            ),
        );
        dosen.disabled = lecturers.length === 0;
    }

    function populateTimes() {
        const date = byId("scheduleDate");
        const time = byId("scheduleTime");
        const searchDate = byId("roomSearchDate");
        const searchTime = byId("roomSearchTime");
        if (!date || !time) return;
        const scheduleDate = prepareDateInput(date);
        const roomSearchDate = prepareDateInput(searchDate);
        const getValidTimes = (dateValue) => {
            const friday = new Date(`${dateValue}T00:00:00Z`).getUTCDay() === 5;
            const earliest = dateValue === witaToday() ? nextWitaSlot() : 0;
            return (data.slotTimes || []).filter((start) => {
                const end = minutes(start) + 100;
                return (
                    minutes(start) >= earliest &&
                    end <= 17 * 60 &&
                    (!friday ||
                        minutes(start) >= 13 * 60 ||
                        end <= 11 * 60 + 35)
                );
            });
        };
        const validScheduleTimes = getValidTimes(scheduleDate);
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

    function updateAvailableRooms() {
        const roomSelect = byId("scheduleRoom");
        const date = byId("scheduleDate")?.value;
        const start = byId("scheduleTime")?.value;
        const rombelId = byId("scheduleRombel")?.value;
        const roomType = byId("scheduleRoomType")?.value;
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
        const rombel = (data.rombel || []).find(
            (row) => String(row.id_rombel) === String(rombelId),
        );
        const minimumCapacity = Number(rombel?.jumlah_mahasiswa || 0);
        const end = minutes(start) + 100;
        const busyRoomIds = new Set(
            (data.schedules || [])
                .filter(
                    (row) =>
                        row.tanggal === date &&
                        minutes(row.jam_mulai) < end &&
                        minutes(row.jam_selesai) > minutes(start),
                )
                .map((row) => String(row.id_ruangan)),
        );
        const currentValue = roomSelect.value;
        const available = allRooms.filter(
            (room) =>
                room.value &&
                (!roomType || room.type === roomType) &&
                !room.blocked &&
                !busyRoomIds.has(String(room.value)) &&
                Number(room.capacity) >= minimumCapacity,
        );

        roomSelect.innerHTML = `<option value="">${date && start ? (available.length ? "Pilih Ruangan Tersedia" : "Tidak ada ruangan tersedia") : "Pilih Ruangan"}</option>`;
        available.forEach((room) => {
            roomSelect.insertAdjacentHTML(
                "beforeend",
                `<option value="${room.value}" data-capacity="${room.capacity}">${room.label}</option>`,
            );
        });
        roomSelect.value = available.some(
            (room) => String(room.value) === String(currentValue),
        )
            ? currentValue
            : "";
        roomSelect.disabled = Boolean(date && start && !available.length);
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
        const deleteButton = byId("btnDeleteEvent");
        const canManage = true;
        if (deleteButton) {
            deleteButton.href = "#";
            deleteButton.hidden = !canManage;
            deleteButton.onclick = async (event) => {
                event.preventDefault();
                const confirmed = await showConfirm("Hapus jadwal ini?", {
                    title: "Konfirmasi Hapus",
                    confirmText: "Hapus",
                    confirmVariant: "danger",
                });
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
                        "Jadwal tidak bisa dihapus. Silakan coba lagi.",
                        "Penghapusan Gagal",
                    );
            };
        }
        if (window.bootstrap && byId("eventModal"))
            bootstrap.Modal.getOrCreateInstance(byId("eventModal")).show();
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
                ".excel-edit-schedule[data-schedule-date][data-schedule-time]",
            )
            .forEach((button) => {
                const startsAt = witaTimestamp(
                    button.dataset.scheduleDate,
                    button.dataset.scheduleTime,
                );
                button.hidden = startsAt <= now;
            });
    }

    function mondayOf(dateStr) {
        if (!dateStr) return null;
        const d = new Date(`${dateStr}T00:00:00Z`);
        if (Number.isNaN(d.getTime())) return null;
        const day = d.getUTCDay();
        const diff = day === 0 ? -6 : 1 - day;
        d.setUTCDate(d.getUTCDate() + diff);
        return d.toISOString().slice(0, 10);
    }

    function clearSearchHighlights() {
        document
            .querySelectorAll(
                ".room-cell.search-highlight, .room-col.search-highlight",
            )
            .forEach((el) => el.classList.remove("search-highlight"));
    }

    function highlightAndScroll(el) {
        if (!el) return false;
        clearSearchHighlights();
        el.scrollIntoView({
            behavior: "smooth",
            block: "center",
            inline: "center",
        });
        el.classList.add("search-highlight");
        window.setTimeout(() => el.classList.remove("search-highlight"), 2500);
        return true;
    }

    function applyPendingRoomHighlight() {
        const raw = sessionStorage.getItem("pendingRoomHighlight");
        if (!raw) return;
        sessionStorage.removeItem("pendingRoomHighlight");
        try {
            const { roomId, date, start } = JSON.parse(raw);
            const cell = document.querySelector(
                `.room-cell[data-room="${roomId}"][data-date="${date}"][data-start="${start}"]`,
            );
            const target =
                cell ||
                document.querySelector(`.room-cell[data-room="${roomId}"]`) ||
                document.querySelector(`th.room-col[data-room="${roomId}"]`);
            if (target)
                window.setTimeout(() => highlightAndScroll(target), 300);
        } catch (err) {
            /* ignore malformed payload */
        }
    }

    function initRoomSearch() {
        const wrapper = document.querySelector(".room-search");
        const roomSelect = byId("roomSearchRoom");
        const result = byId("roomSearchResults");
        if (!wrapper || !roomSelect || !result) return;

        const closeResults = () => {
            result.hidden = true;
        };

        const getRooms = () =>
            (data.ruangan || [])
                .filter(
                    (room) =>
                        room.status === "Aktif" &&
                        Number(room.kapasitas) > 0 &&
                        !(data.blockedRoomIds || [])
                            .map(String)
                            .includes(String(room.id_ruangan)),
                )
                .map((room) => ({
                    value: room.id_ruangan,
                    label: `${room.nama_ruangan} - ${room.kapasitas}`,
                }));

        const updateRoomOptions = () => {
            const date = byId("roomSearchDate")?.value;
            const start = byId("roomSearchTime")?.value;
            if (!date || !start) return;
            const end = minutes(start) + 100;
            const busy = new Set(
                (data.schedules || [])
                    .filter(
                        (row) =>
                            String(row.tanggal).slice(0, 10) === date &&
                            minutes(row.jam_mulai) < end &&
                            minutes(row.jam_selesai) > minutes(start),
                    )
                    .map((row) => String(row.id_ruangan)),
            );
            const rooms = getRooms().filter(
                (room) => !busy.has(String(room.value)),
            );
            roomSelect.innerHTML = `<option value="">${rooms.length ? "Pilih ruangan kosong" : "Tidak ada ruangan kosong"}</option>`;
            rooms.forEach((room) => {
                roomSelect.insertAdjacentHTML(
                    "beforeend",
                    `<option value="${room.value}">${room.label}</option>`,
                );
            });
            roomSelect.disabled = rooms.length === 0;
            closeResults();
        };

        const goToRoom = (roomId, date, start) => {
            closeResults();
            if (window.bootstrap && byId("roomSearchModal")) {
                bootstrap.Modal.getOrCreateInstance(
                    byId("roomSearchModal"),
                ).hide();
            }
            const cell = document.querySelector(
                `.room-cell[data-room="${roomId}"][data-date="${date}"][data-start="${start}"]`,
            );
            if (highlightAndScroll(cell)) return;

            const monday = mondayOf(date);
            if (
                monday &&
                monday !== data.activeWeekStart &&
                (data.weekStarts || []).includes(monday)
            ) {
                sessionStorage.setItem(
                    "pendingRoomHighlight",
                    JSON.stringify({ roomId, date, start }),
                );
                const params = new URLSearchParams(window.location.search);
                params.set("week", monday);
                window.location.href = `${data.scheduleIndexBase}?${params.toString()}`;
                return;
            }

            const column =
                document.querySelector(`.room-cell[data-room="${roomId}"]`) ||
                document.querySelector(`th.room-col[data-room="${roomId}"]`);
            if (!highlightAndScroll(column)) {
                showNotification(
                    "Ruangan tersebut tidak tersedia pada minggu ini.",
                    "Ruangan Tidak Tersedia",
                );
            }
        };

        const selectRoom = () => {
            const date = byId("roomSearchDate")?.value;
            const start = byId("roomSearchTime")?.value;
            const roomId = roomSelect.value;
            if (date && start && roomId) goToRoom(roomId, date, start);
        };

        roomSelect.addEventListener("change", selectRoom);
        byId("roomSearchDate")?.addEventListener("change", updateRoomOptions);
        byId("roomSearchTime")?.addEventListener("change", updateRoomOptions);
        byId("roomSearchModal")?.addEventListener(
            "shown.bs.modal",
            updateRoomOptions,
        );

        document.addEventListener("click", (event) => {
            if (!result.hidden && !wrapper.contains(event.target))
                closeResults();
        });
        document.addEventListener("keydown", (event) => {
            if (event.key === "Escape" && !result.hidden) closeResults();
        });
    }

    function initCourseSearch() {
        const input = byId("courseSearchQuery");
        if (!input) return;

        const clearCourseTarget = () => {
            document
                .querySelectorAll(".course-search-target")
                .forEach((element) => {
                    element.classList.remove("course-search-target");
                });
        };

        const focusCourse = () => {
            const query = input.value.trim().toLocaleLowerCase("id");
            if (!query) return;

            const cards = [
                ...document.querySelectorAll(".schedule-card[data-title]"),
            ];
            const card = cards.find((item) =>
                String(item.dataset.title || "")
                    .toLocaleLowerCase("id")
                    .includes(query),
            );
            const rows = [
                ...document.querySelectorAll(
                    ".excel-jadwal tbody tr:not([hidden])",
                ),
            ];
            const row = rows.find((item) =>
                item.textContent.trim().toLocaleLowerCase("id").includes(query),
            );
            const target = card || row;

            if (!target) {
                showNotification(
                    "Mata kuliah tidak ditemukan pada minggu ini.",
                    "Jadwal Tidak Ditemukan",
                );
                return;
            }

            clearCourseTarget();
            target.classList.add("course-search-target");
            target.scrollIntoView({
                behavior: "smooth",
                block: "center",
                inline: "center",
            });
            if (window.bootstrap && byId("courseSearchModal")) {
                bootstrap.Modal.getOrCreateInstance(
                    byId("courseSearchModal"),
                ).hide();
            }
            window.setTimeout(
                () => target.classList.remove("course-search-target"),
                2500,
            );
        };

        const filter = () => {
            const query = input.value.trim().toLocaleLowerCase("id");
            document
                .querySelectorAll(".schedule-card[data-title]")
                .forEach((card) => {
                    const title = String(
                        card.dataset.title || "",
                    ).toLocaleLowerCase("id");
                    card.classList.toggle(
                        "course-search-hidden",
                        Boolean(query) && !title.includes(query),
                    );
                });
            document
                .querySelectorAll(".excel-jadwal tbody tr")
                .forEach((row) => {
                    const content = row.textContent
                        .trim()
                        .toLocaleLowerCase("id");
                    row.hidden = Boolean(query) && !content.includes(query);
                });
        };

        input.addEventListener("input", filter);
        input.addEventListener("keydown", (event) => {
            if (event.key === "Enter") {
                event.preventDefault();
                focusCourse();
            }
        });
    }

    async function exportScheduleToPdf() {
        const panel = document.querySelector(".week-panel");
        const btn = byId("btnCetakPdf");
        if (!panel || !btn) return;

        if (typeof html2canvas === "undefined" || !window.jspdf) {
            showNotification(
                "Fitur cetak belum siap. Muat ulang halaman, lalu coba lagi.",
                "Cetak Belum Siap",
            );
            return;
        }

        const originalLabel = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML =
            '<span class="spinner-border spinner-border-sm me-1"></span> Menyiapkan PDF...';

        // Build the PDF table off-screen without changing the visible table.
        const wrapper = document.createElement("div");
        wrapper.style.position = "fixed";
        wrapper.style.top = "0";
        wrapper.style.left = "-99999px";
        wrapper.style.background = "#ffffff";
        document.body.appendChild(wrapper);

        const PX_PER_MIN = 1.6;
        const DAY_START_MIN = 8 * 60;
        const DAY_END_MIN = 17 * 60;
        const HOUR_W = 96;

        // Build the room grid from the day's schedule cards.
        function buildDayTable(daySection) {
            const cards = Array.from(
                daySection.querySelectorAll(".schedule-card"),
            ).filter(
                (card) =>
                    !data.studentMode ||
                    String(card.dataset.rombelId) ===
                        String(data.selectedRombelId),
            );
            const allRoomThs = Array.from(
                daySection.querySelectorAll(".room-col"),
            );
            const roomThs = data.studentMode
                ? allRoomThs.filter((th) =>
                      cards.some(
                          (card) => card.dataset.roomId === th.dataset.room,
                      ),
                  )
                : allRoomThs;
            const dayLabel =
                daySection
                    .querySelector(".day-title span")
                    ?.textContent?.trim() || "";

            const table = document.createElement("table");
            table.className = "pdf-room-table";

            const thead = document.createElement("thead");
            const headRow = document.createElement("tr");
            const cornerTh = document.createElement("th");
            cornerTh.className = "pdf-room-name";
            cornerTh.textContent = "Ruangan";
            headRow.appendChild(cornerTh);
            for (let m = DAY_START_MIN; m < DAY_END_MIN; m += 60) {
                const th = document.createElement("th");
                th.className = "pdf-hour-head";
                th.textContent = `${String(Math.floor(m / 60)).padStart(2, "0")}:00`;
                headRow.appendChild(th);
            }
            thead.appendChild(headRow);
            table.appendChild(thead);

            const tbody = document.createElement("tbody");
            roomThs.forEach((th) => {
                const roomId = th.dataset.room;
                const code =
                    th.querySelector("strong")?.textContent?.trim() || "";
                const cap = th.querySelector("span")?.textContent?.trim() || "";

                const tr = document.createElement("tr");
                const nameTh = document.createElement("th");
                nameTh.className = "pdf-room-name";
                nameTh.innerHTML = `<strong>${code}</strong><span>${cap}</span>`;
                tr.appendChild(nameTh);

                const hourCount = Math.ceil((DAY_END_MIN - DAY_START_MIN) / 60);
                const track = document.createElement("td");
                track.className = "pdf-room-track";
                track.colSpan = hourCount;
                track.style.width = `${HOUR_W * ((DAY_END_MIN - DAY_START_MIN) / 60)}px`;

                if (dayLabel === "Jumat") {
                    const breakBlock = document.createElement("div");
                    breakBlock.className = "pdf-break-block";
                    breakBlock.style.left = `${(11 * 60 + 35 - DAY_START_MIN) * PX_PER_MIN}px`;
                    breakBlock.style.width = `${85 * PX_PER_MIN}px`;
                    breakBlock.innerHTML =
                        "<span>Istirahat</span><small>11:35–13:00</small>";
                    track.appendChild(breakBlock);
                }

                cards
                    .filter((c) => c.dataset.roomId === roomId)
                    .forEach((c) => {
                        const startMin = minutes(c.dataset.start);
                        const endMin = minutes(c.dataset.end);
                        const left = (startMin - DAY_START_MIN) * PX_PER_MIN;
                        const width = Math.max(
                            20,
                            (endMin - startMin) * PX_PER_MIN - 6,
                        );

                        const ev = document.createElement("div");
                        ev.className =
                            "pdf-event" +
                            (c.classList.contains("over-capacity")
                                ? " pdf-event-over"
                                : "");
                        ev.style.left = `${left}px`;
                        ev.style.width = `${width}px`;
                        ev.innerHTML = `
                            <strong>${c.dataset.title || ""}</strong>
                            <small>${c.dataset.rombel || ""}</small>
                            <small>${c.dataset.dosen || ""}</small>
                        `;
                        track.appendChild(ev);
                    });

                tr.appendChild(track);
                tbody.appendChild(tr);
            });
            table.appendChild(tbody);
            return table;
        }

        // Export the all-program room grid.
        async function exportGridPdf(daySections) {
            const { jsPDF } = window.jspdf;
            const CAPTURE_SCALE = 1.5;
            const PT_PER_PX = 0.75;
            const margin = 28;
            const headerHeight = 46;
            let pdf = null;

            for (let i = 0; i < daySections.length; i++) {
                const section = daySections[i];
                const dayLabel =
                    section
                        .querySelector(".day-title span")
                        ?.textContent?.trim() || `Hari ${i + 1}`;
                const dayDate =
                    section
                        .querySelector(".day-title small")
                        ?.textContent?.trim() || "";

                const pdfTable = buildDayTable(section);
                wrapper.innerHTML = "";
                wrapper.appendChild(pdfTable);

                const canvas = await html2canvas(pdfTable, {
                    scale: CAPTURE_SCALE,
                    backgroundColor: "#ffffff",
                    useCORS: true,
                });

                const contentWidthPt =
                    (canvas.width / CAPTURE_SCALE) * PT_PER_PX;
                const contentHeightPt =
                    (canvas.height / CAPTURE_SCALE) * PT_PER_PX;
                const pageW = contentWidthPt + margin * 2;
                const pageH = contentHeightPt + margin * 2 + headerHeight;
                const orientation = pageW >= pageH ? "l" : "p";

                if (!pdf) {
                    pdf = new jsPDF({
                        orientation,
                        unit: "pt",
                        format: [pageW, pageH],
                        compress: true,
                    });
                } else {
                    pdf.addPage([pageW, pageH], orientation);
                }

                pdf.setFont("helvetica", "bold");
                pdf.setFontSize(13);
                pdf.setTextColor(20, 30, 35);
                const pdfTitle = data.studentMode
                    ? "Jadwal Rombel Mahasiswa"
                    : "Jadwal Ruangan";
                pdf.text(`${pdfTitle} — ${dayLabel}`, margin, margin + 14);

                pdf.setFont("helvetica", "normal");
                pdf.setFontSize(9.5);
                pdf.setTextColor(110, 120, 128);
                pdf.text(
                    `${dayDate}  ·  ${data.activeWeekLabel || ""}`,
                    margin,
                    margin + 30,
                );

                const imageData = canvas.toDataURL("image/jpeg", 0.88);
                pdf.addImage(
                    imageData,
                    "JPEG",
                    margin,
                    margin + headerHeight,
                    contentWidthPt,
                    contentHeightPt,
                    undefined,
                    "MEDIUM",
                );
            }

            return pdf;
        }

        // Export the selected-program table.
        async function exportExcelTablePdf(tableEl) {
            // Preserve the visible table width in the PDF clone.
            const originalWidth = tableEl.offsetWidth;

            const clone = tableEl.cloneNode(true);
            clone.style.width = originalWidth + "px";
            clone.style.tableLayout = "fixed";

            // Exclude the actions column from the PDF.
            Array.from(clone.rows).forEach((row) => {
                if (row.cells.length) row.deleteCell(row.cells.length - 1);
            });

            wrapper.innerHTML = "";
            wrapper.style.padding = "24px";
            wrapper.style.width = originalWidth + "px";
            wrapper.appendChild(clone);

            const canvas = await html2canvas(clone, {
                scale: 2,
                backgroundColor: "#ffffff",
                useCORS: true,
            });

            const { jsPDF } = window.jspdf;
            const PT_PER_PX = 0.75;
            const margin = 28;
            const headerHeight = 46;
            const contentWidthPt = (canvas.width / 2) * PT_PER_PX;
            const contentHeightPt = (canvas.height / 2) * PT_PER_PX;
            const pageW = contentWidthPt + margin * 2;
            const pageH = contentHeightPt + margin * 2 + headerHeight;

            const pdf = new jsPDF({
                orientation: pageW >= pageH ? "l" : "p",
                unit: "pt",
                format: [pageW, pageH],
                compress: true,
            });

            const prodiLabel =
                document
                    .querySelector(".week-switch .week-switch-value")
                    ?.textContent?.trim() || "Jadwal";

            pdf.setFont("helvetica", "bold");
            pdf.setFontSize(13);
            pdf.setTextColor(20, 30, 35);
            pdf.text(`Jadwal Ruangan — ${prodiLabel}`, margin, margin + 14);

            pdf.setFont("helvetica", "normal");
            pdf.setFontSize(9.5);
            pdf.setTextColor(110, 120, 128);
            pdf.text(String(data.activeWeekLabel || ""), margin, margin + 30);

            const imageData = canvas.toDataURL("image/jpeg", 0.9);
            pdf.addImage(
                imageData,
                "JPEG",
                margin,
                margin + headerHeight,
                contentWidthPt,
                contentHeightPt,
                undefined,
                "MEDIUM",
            );

            return pdf;
        }

        try {
            const daySections = Array.from(
                panel.querySelectorAll(".day-section"),
            );
            const excelTable = panel.querySelector(".excel-jadwal");

            let pdf;
            if (daySections.length) {
                pdf = await exportGridPdf(daySections);
            } else if (excelTable) {
                pdf = await exportExcelTablePdf(excelTable);
            } else {
                throw new Error("Belum ada jadwal untuk dicetak.");
            }

            const label = String(
                data.activeWeekLabel || "Jadwal-Ruangan",
            ).replace(/[\\/:*?"<>|]+/g, "-");
            pdf.save(`Jadwal-${label}.pdf`);
        } catch (err) {
            console.error(err);
            showNotification(
                "PDF belum berhasil dibuat. Silakan coba lagi.",
                "Cetak Gagal",
            );
        } finally {
            wrapper.remove();
            btn.disabled = false;
            btn.innerHTML = originalLabel;
        }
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
        initWeekSwitches();
        ["scheduleProdi", "scheduleSemester"].forEach((id) =>
            byId(id)?.addEventListener("change", () => {
                populateScheduleForm();
                updateAvailableRooms();
            }),
        );
        byId("scheduleRoomType")?.addEventListener(
            "change",
            updateAvailableRooms,
        );
        byId("scheduleMk")?.addEventListener("change", populateLecturers);
        byId("scheduleDate")?.addEventListener("change", () => {
            populateTimes();
            updateAvailableRooms();
        });
        byId("roomSearchDate")?.addEventListener("change", populateTimes);
        byId("scheduleTime")?.addEventListener("change", updateAvailableRooms);
        byId("scheduleRombel")?.addEventListener(
            "change",
            updateAvailableRooms,
        );
        populateScheduleForm();
        populateTimes();
        updateAvailableRooms();
        initRoomSearch();
        initCourseSearch();
        byId("btnCetakPdf")?.addEventListener("click", exportScheduleToPdf);
        applyPendingRoomHighlight();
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
