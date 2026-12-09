(function () {
    "use strict";

    function loadPdfLibrary(src, globalName) {
        if (globalName === "jspdf" ? window.jspdf : window[globalName]) {
            return Promise.resolve();
        }

        return new Promise((resolve, reject) => {
            const script = document.createElement("script");
            script.src = src;
            script.async = true;
            script.onload = () => {
                if (
                    globalName === "jspdf" ? window.jspdf : window[globalName]
                ) {
                    resolve();
                    return;
                }

                reject(
                    new Error(
                        `Pustaka ${globalName} tidak tersedia setelah dimuat.`,
                    ),
                );
            };
            script.onerror = () => {
                script.remove();
                reject(new Error(`Pustaka ${globalName} gagal dimuat.`));
            };
            document.head.appendChild(script);
        });
    }

    async function ensurePdfLibraries() {
        await Promise.all([
            loadPdfLibrary(
                "https://cdn.jsdelivr.net/npm/html2canvas@1.4.1/dist/html2canvas.min.js",
                "html2canvas",
            ),
            loadPdfLibrary(
                "https://cdn.jsdelivr.net/npm/jspdf@2.5.1/dist/jspdf.umd.min.js",
                "jspdf",
            ),
        ]);
    }

    async function exportScheduleToPdf({
        data,
        byId,
        minutes,
        showNotification,
    }) {
        const panel = document.querySelector(".week-panel");
        const btn = byId("btnCetakPdf");
        if (!panel || !btn) return;

        const originalLabel = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML =
            '<span class="spinner-border spinner-border-sm me-2" aria-hidden="true"></span>Menyusun PDF...';

        const wrapper = document.createElement("div");
        wrapper.className = "pdf-light-capture";
        wrapper.style.position = "fixed";
        wrapper.style.top = "0";
        wrapper.style.left = "0";
        wrapper.style.zIndex = "-1";
        wrapper.style.opacity = "0";
        wrapper.style.pointerEvents = "none";
        wrapper.style.background = "#ffffff";
        document.body.appendChild(wrapper);

        const PX_PER_MIN = 1.6;
        const DAY_START_MIN = 8 * 60;
        const DAY_END_MIN = 17 * 60;
        const HOUR_W = 96;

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
            const dayLabel = daySection.dataset.dayLabel || "";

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
                const roomCode = document.createElement("strong");
                roomCode.textContent = code;
                const roomCapacity = document.createElement("span");
                roomCapacity.textContent = cap;
                nameTh.append(roomCode, roomCapacity);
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
                        const title = document.createElement("strong");
                        title.textContent = c.dataset.title || "";
                        const rombel = document.createElement("small");
                        rombel.textContent = c.dataset.rombel || "";
                        const dosen = document.createElement("small");
                        dosen.textContent = c.dataset.dosen || "";
                        ev.append(title, rombel, dosen);
                        track.appendChild(ev);
                    });

                tr.appendChild(track);
                tbody.appendChild(tr);
            });
            table.appendChild(tbody);
            return table;
        }

        async function exportGridPdf(daySections) {
            const { jsPDF } = window.jspdf;
            const CAPTURE_SCALE = 1.5;
            const PT_PER_PX = 0.75;
            const margin = 28;
            const headerHeight = 46;
            let pdf = null;

            for (let i = 0; i < daySections.length; i++) {
                const section = daySections[i];
                const dayLabel = section.dataset.dayLabel || `Hari ${i + 1}`;
                const dayDate = section.dataset.dayDate || "";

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
                    `${dayDate}  ·  ${(byId("scheduleWeekLabel")?.textContent || "").trim()}`,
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

        async function exportExcelTablePdf(tableEl) {
            const originalWidth = tableEl.offsetWidth;
            const clone = tableEl.cloneNode(true);
            clone.style.width = originalWidth + "px";
            clone.style.tableLayout = "fixed";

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
            pdf.text(
                (byId("scheduleWeekLabel")?.textContent || "").trim(),
                margin,
                margin + 30,
            );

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
            const currentDaySections = Array.from(
                panel.querySelectorAll(".day-section"),
            );
            const fullWeekRequest =
                currentDaySections.length && btn.dataset.pdfWeekUrl
                    ? fetch(btn.dataset.pdfWeekUrl, {
                          credentials: "same-origin",
                          headers: { Accept: "text/html" },
                      })
                    : null;
            await ensurePdfLibraries();
            let daySections = currentDaySections;
            if (fullWeekRequest) {
                const response = await fullWeekRequest;
                if (!response.ok) {
                    throw new Error(
                        `Jadwal satu minggu gagal dimuat (${response.status}).`,
                    );
                }
                const html = await response.text();
                const weekDocument = new DOMParser().parseFromString(
                    html,
                    "text/html",
                );
                daySections = Array.from(
                    weekDocument.querySelectorAll(
                        ".week-grid-panel .day-section",
                    ),
                );
                if (daySections.length !== 5) {
                    throw new Error("Jadwal lengkap untuk PDF tidak tersedia.");
                }
            }
            const excelTable = panel.querySelector(".excel-jadwal");

            let pdf;
            if (daySections.length) {
                pdf = await exportGridPdf(daySections);
            } else if (excelTable) {
                pdf = await exportExcelTablePdf(excelTable);
            } else {
                throw new Error("Tidak ada jadwal yang dapat dicetak.");
            }

            const label = (byId("scheduleWeekLabel")?.textContent || "jadwal")
                .replace(/[^a-z0-9]+/gi, "-")
                .replace(/^-+|-+$/g, "")
                .toLowerCase();
            pdf.save(`Jadwal-${label}.pdf`);
        } catch (err) {
            console.error(err);
            const libraryFailed =
                err instanceof Error && err.message.startsWith("Pustaka");
            showNotification(
                libraryFailed
                    ? "Fitur PDF gagal dimuat. Periksa koneksi internet, lalu coba kembali."
                    : "PDF tidak dapat dibuat. Silakan coba kembali.",
                libraryFailed
                    ? "Fitur PDF Tidak Tersedia"
                    : "Pembuatan PDF Gagal",
            );
        } finally {
            wrapper.remove();
            btn.disabled = false;
            btn.innerHTML = originalLabel;
        }
    }

    window.SchedulePdf = { exportScheduleToPdf };
})();
