(function () {
    "use strict";

    function init({
        data,
        byId,
        minutes,
        schedulesForDate,
        roomCell,
        showNotification,
    }) {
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
            window.setTimeout(
                () => el.classList.remove("search-highlight"),
                2500,
            );
            return true;
        }

        function applyPendingRoomHighlight() {
            const raw = sessionStorage.getItem("pendingRoomHighlight");
            if (!raw) return;
            sessionStorage.removeItem("pendingRoomHighlight");
            try {
                const { roomId, date, start } = JSON.parse(raw);
                const cell = roomCell(roomId, date, start);
                const target =
                    cell ||
                    document.querySelector(
                        `th.room-col[data-room="${roomId}"]`,
                    );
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

            const updateRoomOptions = async () => {
                const date = byId("roomSearchDate")?.value;
                const start = byId("roomSearchTime")?.value;
                if (!date || !start) {
                    const option = document.createElement("option");
                    option.textContent = "Pilih tanggal dan jam dahulu";
                    roomSelect.replaceChildren(option);
                    roomSelect.disabled = true;
                    closeResults();
                    return;
                }
                const end = minutes(start) + 100;
                const requestKey = `${date}:${start}`;
                roomSelect.disabled = true;
                roomSelect.innerHTML =
                    '<option value="">Memeriksa ketersediaan...</option>';
                let schedules;
                try {
                    schedules = await schedulesForDate(date);
                } catch (error) {
                    console.error(error);
                    if (
                        `${byId("roomSearchDate")?.value}:${byId("roomSearchTime")?.value}` ===
                        requestKey
                    ) {
                        roomSelect.innerHTML =
                            '<option value="">Ketersediaan gagal diperiksa</option>';
                        showNotification(
                            "Jadwal ruangan tidak dapat dimuat. Periksa koneksi, lalu coba kembali.",
                            "Pemeriksaan Ketersediaan Gagal",
                        );
                    }
                    return;
                }
                if (
                    `${byId("roomSearchDate")?.value}:${byId("roomSearchTime")?.value}` !==
                    requestKey
                ) {
                    return;
                }
                const busy = new Set(
                    schedules
                        .filter(
                            (row) =>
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
                    const option = document.createElement("option");
                    option.value = String(room.value);
                    option.textContent = room.label;
                    roomSelect.append(option);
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
                const cell = roomCell(roomId, date, start);
                if (highlightAndScroll(cell)) return;

                const monday = mondayOf(date);
                if (
                    monday &&
                    (monday !== data.activeWeekStart ||
                        date !== data.activeDayDate) &&
                    (data.weekStarts || []).includes(monday)
                ) {
                    sessionStorage.setItem(
                        "pendingRoomHighlight",
                        JSON.stringify({ roomId, date, start }),
                    );
                    const params = new URLSearchParams(window.location.search);
                    params.set("week", monday);
                    params.set("day", date);
                    window.location.href = `${data.scheduleIndexBase}?${params.toString()}`;
                    return;
                }

                const column = document.querySelector(
                    `th.room-col[data-room="${roomId}"]`,
                );
                if (!highlightAndScroll(column)) {
                    showNotification(
                        "Ruangan yang dipilih tidak tersedia pada minggu ini.",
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
            byId("roomSearchDate")?.addEventListener(
                "change",
                updateRoomOptions,
            );
            byId("roomSearchTime")?.addEventListener(
                "change",
                updateRoomOptions,
            );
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
                    item.textContent
                        .trim()
                        .toLocaleLowerCase("id")
                        .includes(query),
                );
                const target = card || row;

                if (!target) {
                    showNotification(
                        "Mata kuliah yang dicari tidak ditemukan pada minggu ini.",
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

        initRoomSearch();
        initCourseSearch();
        applyPendingRoomHighlight();
    }

    window.ScheduleSearch = { init };
})();
