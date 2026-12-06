import { getDocument, GlobalWorkerOptions } from "pdfjs-dist";
import workerUrl from "pdfjs-dist/build/pdf.worker.min.mjs?url";

GlobalWorkerOptions.workerSrc = workerUrl;

window.bankImportPdfToText = async function (file) {
    const document = getDocument({ data: await file.arrayBuffer(), isEvalSupported: false });
    try {
        const pdf = await document.promise;
        const lines = [];
        for (let pageNumber = 1; pageNumber <= pdf.numPages; pageNumber += 1) {
            const page = await pdf.getPage(pageNumber);
            const { items } = await page.getTextContent();
            const rows = [];
            for (const item of items) {
                if (!item.str?.trim()) {
                    continue;
                }
                const [, , , , x, y] = item.transform;
                let row = rows.find((candidate) => Math.abs(candidate.y - y) < 3);
                if (!row) {
                    row = { y, items: [] };
                    rows.push(row);
                }
                row.items.push({ x, text: item.str.trim() });
            }
            rows.sort((a, b) => b.y - a.y);
            for (const row of rows) {
                row.items.sort((a, b) => a.x - b.x);
                lines.push(row.items.map((item) => item.text).join("  "));
            }
            page.cleanup();
        }
        return lines.join("\n");
    } finally {
        await document.destroy();
    }
};
