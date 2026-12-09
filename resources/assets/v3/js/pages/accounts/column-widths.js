import { Dropdown } from "bootstrap";

const maximumWidth = 1200;
const minimumWidths = {
    order: 44,
    actions: 92,
    balance: 108,
    available: 108,
    debt: 108,
    difference: 108,
};

export default function mountAccountColumnWidths(root, accountType) {
    const storageKey = "account-column-widths-" + accountType;
    const saved = window.store.get(storageKey) ?? {};
    const widths = new Map(Object.entries(saved).filter(([, width]) => Number.isFinite(width)));
    const tables = new Map();
    const reset = root.querySelector("[data-account-reset]");

    function updateTable(table, state) {
        const columns = state.columns.filter(({ header }) => header.getClientRects().length > 0);
        const signature = columns.map(({ key }) => key).join(",");
        if (state.signature !== signature || !columns.some(({ key }) => widths.has(key))) {
            table.classList.remove("has-column-widths");
            table.style.removeProperty("width");
            for (const { header } of state.columns) {
                header.style.removeProperty("width");
            }
            for (const column of columns) {
                column.defaultWidth = Math.ceil(column.header.getBoundingClientRect().width);
            }
            state.signature = signature;
        }

        if (columns.some(({ key }) => widths.has(key))) {
            const columnWidths = columns.map(({ key, defaultWidth, minimumWidth }) =>
                Math.max(minimumWidth, Math.min(maximumWidth, widths.get(key) ?? defaultWidth)),
            );
            let total = columnWidths.reduce((sum, width) => sum + width, 0);
            const flexibleIndex = columns.findIndex(({ key }) => key === "name" && !widths.has(key));
            const containerWidth = table.parentElement.clientWidth;
            if (flexibleIndex !== -1 && total < containerWidth) {
                columnWidths[flexibleIndex] += containerWidth - total;
                total = containerWidth;
            }
            table.classList.add("has-column-widths");
            table.style.width = total + "px";
            columns.forEach(({ header }, index) => {
                header.style.width = columnWidths[index] + "px";
            });
        }

        for (const { header, grip } of columns) {
            grip.setAttribute("aria-valuenow", Math.round(header.getBoundingClientRect().width));
        }
    }

    function updateTables() {
        for (const [table, state] of tables) {
            if (root.contains(table)) {
                updateTable(table, state);
            } else {
                tables.delete(table);
            }
        }
        reset.hidden = widths.size === 0;
    }

    function saveWidths() {
        window.store.set(storageKey, Object.fromEntries(widths));
    }

    function attachGrip(header) {
        const key = header.dataset.accountColumn;
        const minimumWidth = minimumWidths[key] ?? 80;
        const grip = document.createElement("span");
        const label = header.dataset.accountResizeLabel || header.textContent.trim();
        grip.className = "account-column-grip";
        grip.tabIndex = 0;
        grip.setAttribute("role", "separator");
        grip.setAttribute("aria-orientation", "vertical");
        grip.setAttribute("aria-label", root.dataset.accountResizeLabel.replace(":column", label));
        grip.setAttribute("aria-valuemin", minimumWidth);
        grip.setAttribute("aria-valuemax", maximumWidth);
        header.append(grip);

        const direction = () => getComputedStyle(header).direction === "rtl" ? -1 : 1;
        const apply = (width) => {
            widths.set(key, Math.max(minimumWidth, Math.min(maximumWidth, Math.round(width))));
            updateTables();
        };
        let drag;

        grip.addEventListener("pointerdown", (event) => {
            if (!event.isPrimary || event.button !== 0) {
                return;
            }
            drag = { x: event.clientX, width: header.getBoundingClientRect().width, previous: widths.get(key) };
            grip.setPointerCapture(event.pointerId);
            grip.dataset.dragging = "";
            grip.focus({ preventScroll: true });
            event.preventDefault();
        });
        grip.addEventListener("pointermove", (event) => {
            if (drag && grip.hasPointerCapture(event.pointerId)) {
                apply(drag.width + (event.clientX - drag.x) * direction());
            }
        });
        grip.addEventListener("lostpointercapture", () => {
            drag = undefined;
            delete grip.dataset.dragging;
            saveWidths();
        });
        grip.addEventListener("pointercancel", () => {
            if (!drag) {
                return;
            }
            if (drag.previous === undefined) {
                widths.delete(key);
            } else {
                widths.set(key, drag.previous);
            }
            updateTables();
        });
        grip.addEventListener("keydown", (event) => {
            if (event.key !== "ArrowLeft" && event.key !== "ArrowRight") {
                return;
            }
            event.preventDefault();
            const step = event.shiftKey ? 32 : 8;
            const delta = event.key === "ArrowRight" ? step : -step;
            apply(header.getBoundingClientRect().width + delta * direction());
            saveWidths();
        });
        return { key, header, grip, minimumWidth };
    }

    reset.addEventListener("click", () => {
        widths.clear();
        window.store.remove(storageKey);
        updateTables();
        root.querySelector(".account-column-grip")?.focus({ preventScroll: true });
    });
    window.addEventListener("resize", updateTables);

    return function refreshAccountTables() {
        for (const table of root.querySelectorAll("table.account-table")) {
            if (!tables.has(table)) {
                const columns = [...table.querySelectorAll("th[data-account-column]")].map(attachGrip);
                tables.set(table, { columns });
            }
            for (const toggle of table.querySelectorAll('[data-bs-toggle="dropdown"]')) {
                // Keep menus outside the clipping area of the horizontally scrollable table.
                Dropdown.getOrCreateInstance(toggle, {
                    popperConfig: (defaultConfig) => ({ ...defaultConfig, strategy: "fixed" }),
                });
            }
        }
        updateTables();
    };
}
