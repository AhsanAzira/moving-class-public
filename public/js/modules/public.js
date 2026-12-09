(function () {
    function initWeekdayDateInputs() {
        document
            .querySelectorAll('input[type="date"][data-weekday-only]')
            .forEach((input) => {
                const validateWeekday = () => {
                    if (!input.value) {
                        input.setCustomValidity("");
                        return;
                    }

                    const [year, month, day] = input.value
                        .split("-")
                        .map(Number);
                    const selectedDate = new Date(year, month - 1, day);
                    const isWeekend =
                        selectedDate.getDay() === 0 ||
                        selectedDate.getDay() === 6;

                    input.setCustomValidity(
                        isWeekend
                            ? "Tanggal hanya dapat dipilih pada hari Senin sampai Jumat."
                            : "",
                    );
                };

                input.addEventListener("input", validateWeekday);
                input.addEventListener("change", () => {
                    validateWeekday();
                    input.reportValidity();
                });
                validateWeekday();
            });
    }

    function initPublicRoomFilter() {
        const jenis = document.getElementById("publicJenis");
        const ruangan = document.getElementById("publicRuangan");
        const tanggal = document.getElementById("publicTanggal");
        if (!jenis || !ruangan || !tanggal) return;

        const semua = Array.from(ruangan.options)
            .filter((option) => option.value)
            .map((option) => ({
                value: option.value,
                text: option.text,
                jenis: option.dataset.jenis || "",
                praktikumOnly: option.dataset.praktikumOnly === "1",
            }));

        const applyFilter = () => {
            const currentValue = ruangan.value;
            const pilih = jenis.value;
            ruangan.disabled = !pilih;
            tanggal.disabled = !pilih;
            const cocok = !pilih
                ? []
                : pilih === "all"
                  ? semua
                  : semua.filter((option) => option.jenis === pilih);

            ruangan.innerHTML = '<option value="">Pilih Ruangan</option>';
            if (!cocok.length) {
                if (pilih) {
                    ruangan.innerHTML =
                        '<option value="">Tidak tersedia ruangan untuk fungsi yang dipilih</option>';
                    ruangan.disabled = true;
                }
                return;
            }

            cocok.forEach((room) => {
                const option = document.createElement("option");
                option.value = String(room.value);
                option.dataset.jenis = room.jenis;
                option.dataset.praktikumOnly = room.praktikumOnly ? "1" : "0";
                option.textContent = room.text;
                ruangan.append(option);
            });

            if (
                cocok.some(
                    (option) => String(option.value) === String(currentValue),
                )
            ) {
                ruangan.value = currentValue;
            }
        };

        jenis.addEventListener("change", applyFilter);
        applyFilter();
    }

    function initAutoSubmitFilters() {
        document.querySelectorAll("form[data-auto-submit]").forEach((form) => {
            form.addEventListener("change", (event) => {
                if (
                    event.target.matches('input[type="date"]') &&
                    !event.target.reportValidity()
                )
                    return;

                const mode = event.target.closest("#scheduleDisplayMode");
                if (mode) {
                    const date = form.querySelector('input[type="date"]');
                    if (date) {
                        date.name = mode.value === "hari" ? "tanggal" : "week";
                        if (mode.value === "hari") {
                            date.value = date.dataset.today;
                            date.dispatchEvent(
                                new Event("date-picker:refresh"),
                            );
                        }
                    }
                }

                form.requestSubmit();
            });
        });
    }

    function initCompletedScheduleNotice() {
        const modal = document.getElementById("publicScheduleCompleteModal");
        if (!modal || !window.bootstrap?.Modal) return;

        document
            .querySelectorAll("[data-public-schedule-complete]")
            .forEach((button) => {
                button.addEventListener("click", () => {
                    window.bootstrap.Modal.getOrCreateInstance(modal).show();
                });
            });
    }

    document.addEventListener("DOMContentLoaded", () => {
        initWeekdayDateInputs();
        initPublicRoomFilter();
        initAutoSubmitFilters();
        initCompletedScheduleNotice();
    });
})();
