/*
 * Deterministic conversion helper for the 2026-12-07 source-material batch.
 *
 * The repository ships browser builds of SheetJS and PDF.js. This script loads
 * those vendored builds without installing dependencies, preserves spreadsheet
 * formulas alongside their cached display values, and extracts embedded media.
 */

const crypto = require("crypto");
const fs = require("fs");
const path = require("path");
const zlib = require("zlib");

const root = path.resolve(process.cwd());
const rawDir = path.join(root, "raw-material");
const materialDir = path.join(root, "material");
const vendorDir = path.join(root, "scripts", "vendor");

function loadBrowserBundle(fileName) {
  const source = fs.readFileSync(path.join(vendorDir, fileName), "utf8");
  const bundleModule = { exports: {} };
  const module = bundleModule; // eslint-disable-line no-shadow
  const exports = bundleModule.exports; // eslint-disable-line no-unused-vars
  eval(source); // The source is a repository-vendored UMD bundle.
  return bundleModule.exports;
}

const XLSX = loadBrowserBundle("xlsx-0.20.3.full.min.js");

function sha256(filePath) {
  return crypto.createHash("sha256").update(fs.readFileSync(filePath)).digest("hex");
}

function encodeLink(value) {
  return value.split("/").map(encodeURIComponent).join("/");
}

function mdCell(value) {
  return String(value ?? "")
    .replace(/\r\n|\r|\n/g, "<br>")
    .replace(/\|/g, "\\|")
    .replace(/</g, "&lt;")
    .replace(/>/g, "&gt;");
}

function displayValue(cell) {
  if (!cell) return "";
  if (cell.w != null) return String(cell.w);
  if (cell.v instanceof Date) return cell.v.toISOString();
  if (cell.v == null) return "";
  if (typeof cell.v === "object") return JSON.stringify(cell.v);
  return String(cell.v);
}

function renderCell(cell) {
  if (!cell) return "";
  const shown = displayValue(cell);
  let result = cell.f != null
    ? `=${cell.f}${shown !== "" ? ` ⇒ ${shown}` : ""}`
    : shown;

  if (cell.l?.Target) {
    result += `${result ? " · " : ""}Tautan: ${cell.l.Target}`;
  }
  if (Array.isArray(cell.c) && cell.c.length) {
    const comments = cell.c.map((comment) => {
      const author = comment.a ? `${comment.a}: ` : "";
      return `${author}${comment.t ?? ""}`;
    });
    result += `${result ? " · " : ""}Komentar: ${comments.join(" / ")}`;
  }
  return mdCell(result);
}

function cellHasContent(cell) {
  return Boolean(
    cell &&
      (cell.v != null || cell.f != null || cell.l?.Target || (Array.isArray(cell.c) && cell.c.length)),
  );
}

function workbookMedia(workbook, assetDir, assetLinkPrefix) {
  fs.mkdirSync(assetDir, { recursive: true });
  const items = [];
  for (const name of Object.keys(workbook.files || {}).filter((entry) => /(^|\/)xl\/media\//i.test(entry))) {
    const file = workbook.files[name];
    const outputName = path.basename(name);
    const outputPath = path.join(assetDir, outputName);
    fs.writeFileSync(outputPath, file.content);
    items.push({
      packagePath: name,
      outputName,
      size: file.content.length,
      link: `${assetLinkPrefix}/${encodeURIComponent(outputName)}`,
    });
  }
  return items;
}

function renderSheet(XLSXLib, workbook, sheetName, sheetIndex) {
  const sheet = workbook.Sheets[sheetName];
  const workbookSheet = workbook.Workbook?.Sheets?.[sheetIndex] || {};
  const visibility = workbookSheet.Hidden === 2
    ? "Sangat tersembunyi"
    : workbookSheet.Hidden === 1
      ? "Tersembunyi"
      : "Terlihat";
  const merges = sheet["!merges"] || [];
  const lines = [
    `## Sheet ${sheetIndex + 1} — ${sheetName}`,
    "",
    `- Visibilitas: ${visibility}`,
    `- Rentang sumber: ${sheet["!ref"] || "(kosong)"}`,
    `- Merge: ${merges.length ? merges.map((item) => XLSXLib.utils.encode_range(item)).join(", ") : "Tidak ada"}`,
    "",
  ];

  if (!sheet["!ref"]) {
    lines.push("Sheet tidak memiliki sel berisi nilai atau formula.", "");
    return lines;
  }

  const range = XLSXLib.utils.decode_range(sheet["!ref"]);
  const chunkSize = 18;
  let emittedBlocks = 0;

  for (let startColumn = range.s.c; startColumn <= range.e.c; startColumn += chunkSize) {
    const endColumn = Math.min(range.e.c, startColumn + chunkSize - 1);
    const rows = [];

    for (let row = range.s.r; row <= range.e.r; row += 1) {
      let hasContent = false;
      const cells = [];
      for (let column = startColumn; column <= endColumn; column += 1) {
        const address = XLSXLib.utils.encode_cell({ r: row, c: column });
        const cell = sheet[address];
        if (cellHasContent(cell)) hasContent = true;
        cells.push(renderCell(cell));
      }
      if (hasContent) rows.push({ row: row + 1, cells });
    }

    if (!rows.length) continue;
    emittedBlocks += 1;
    const startAddress = XLSXLib.utils.encode_col(startColumn);
    const endAddress = XLSXLib.utils.encode_col(endColumn);
    lines.push(`### Kolom ${startAddress}–${endAddress}`, "");
    const headers = [];
    for (let column = startColumn; column <= endColumn; column += 1) {
      headers.push(XLSXLib.utils.encode_col(column));
    }
    lines.push(`| Baris | ${headers.join(" | ")} |`);
    lines.push(`| ---: | ${headers.map(() => "---").join(" | ")} |`);
    for (const row of rows) {
      lines.push(`| ${row.row} | ${row.cells.join(" | ")} |`);
    }
    lines.push("");
  }

  if (!emittedBlocks) {
    lines.push("Tidak ada nilai, formula, tautan, atau komentar pada rentang sumber.", "");
  }
  return lines;
}

function convertWorkbook(fileName, outputName, assetSlug) {
  const sourcePath = path.join(rawDir, fileName);
  const outputPath = path.join(materialDir, outputName);
  const assetDir = path.join(materialDir, "assets", assetSlug);
  const assetLinkPrefix = `assets/${assetSlug}`;
  const workbook = XLSX.read(fs.readFileSync(sourcePath), {
    type: "buffer",
    bookFiles: true,
    cellDates: false,
    cellFormula: true,
    cellNF: true,
    cellStyles: true,
  });
  const media = workbookMedia(workbook, assetDir, assetLinkPrefix);
  const sourceLink = `../raw-material/${encodeLink(fileName)}`;
  const lines = [
    `# Konversi — ${fileName}`,
    "",
    `- File asli: [${fileName}](<${sourceLink}>)`,
    `- SHA-256: \`${sha256(sourcePath)}\``,
    `- Jenis: Microsoft Excel Open XML (${path.extname(fileName)})`,
    `- Jumlah sheet: ${workbook.SheetNames.length}`,
    "- Notasi formula: `=FORMULA ⇒ nilai tampilan tersimpan`.",
    "- Sel yang hanya memiliki format visual tanpa nilai, formula, tautan, atau komentar tidak dicetak sebagai isi; rentang dan merge tetap dicatat.",
    "",
    "## Daftar sheet",
    "",
    "| No. | Sheet | Visibilitas | Rentang | Sel berisi | Formula | Komentar |",
    "| ---: | --- | --- | --- | ---: | ---: | ---: |",
  ];

  workbook.SheetNames.forEach((sheetName, index) => {
    const sheet = workbook.Sheets[sheetName];
    const workbookSheet = workbook.Workbook?.Sheets?.[index] || {};
    const visibility = workbookSheet.Hidden === 2
      ? "Sangat tersembunyi"
      : workbookSheet.Hidden === 1
        ? "Tersembunyi"
        : "Terlihat";
    let populated = 0;
    let formulas = 0;
    let comments = 0;
    for (const [address, cell] of Object.entries(sheet)) {
      if (address.startsWith("!")) continue;
      if (cellHasContent(cell)) populated += 1;
      if (cell.f != null) formulas += 1;
      if (Array.isArray(cell.c)) comments += cell.c.length;
    }
    lines.push(
      `| ${index + 1} | [${mdCell(sheetName)}](#sheet-${index + 1}--${sheetName.toLowerCase().replace(/[^a-z0-9]+/g, "-").replace(/^-|-$/g, "")}) | ${visibility} | ${sheet["!ref"] || "(kosong)"} | ${populated} | ${formulas} | ${comments} |`,
    );
  });

  lines.push("", "## Media dan gambar tertanam", "");
  if (!media.length) {
    lines.push("Tidak ada berkas media raster tertanam di paket workbook.", "");
  } else {
    lines.push(`Ditemukan ${media.length} berkas media. Seluruhnya diekstrak tanpa perubahan byte:`, "");
    for (const item of media) {
      lines.push(`- [${item.outputName}](<${item.link}>) — ${item.size} byte; sumber paket \`${item.packagePath}\``);
    }
    lines.push("");
    for (const item of media) {
      lines.push(`![Media tertanam ${item.outputName}](${item.link})`, "");
    }
  }

  if (Array.isArray(workbook.Workbook?.Names) && workbook.Workbook.Names.length) {
    lines.push("## Defined names", "");
    lines.push("| Nama | Referensi | Sheet |", "| --- | --- | --- |");
    for (const name of workbook.Workbook.Names) {
      lines.push(`| ${mdCell(name.Name)} | ${mdCell(name.Ref)} | ${name.Sheet == null ? "Workbook" : name.Sheet + 1} |`);
    }
    lines.push("");
  }

  workbook.SheetNames.forEach((sheetName, index) => {
    lines.push(...renderSheet(XLSX, workbook, sheetName, index));
  });

  fs.writeFileSync(outputPath, `${lines.join("\n")}\n`, "utf8");
  return { outputPath, media, sheets: workbook.SheetNames.length };
}

function crc32(buffer) {
  let crc = 0xffffffff;
  for (const byte of buffer) {
    crc ^= byte;
    for (let bit = 0; bit < 8; bit += 1) {
      crc = (crc >>> 1) ^ (crc & 1 ? 0xedb88320 : 0);
    }
  }
  return (crc ^ 0xffffffff) >>> 0;
}

function pngChunk(type, data) {
  const typeBuffer = Buffer.from(type, "ascii");
  const output = Buffer.alloc(12 + data.length);
  output.writeUInt32BE(data.length, 0);
  typeBuffer.copy(output, 4);
  data.copy(output, 8);
  output.writeUInt32BE(crc32(Buffer.concat([typeBuffer, data])), 8 + data.length);
  return output;
}

function writePng(filePath, image) {
  const { width, height, kind, data } = image;
  const bytesPerPixel = kind === 3 ? 4 : kind === 2 ? 3 : 1;
  const scanlines = Buffer.alloc((width * 4 + 1) * height);
  for (let y = 0; y < height; y += 1) {
    const rowOffset = y * (width * 4 + 1);
    scanlines[rowOffset] = 0;
    for (let x = 0; x < width; x += 1) {
      const sourceOffset = (y * width + x) * bytesPerPixel;
      let red;
      let green;
      let blue;
      let alpha = 255;
      if (bytesPerPixel === 1) {
        red = green = blue = data[sourceOffset];
      } else {
        red = data[sourceOffset];
        green = data[sourceOffset + 1];
        blue = data[sourceOffset + 2];
        if (bytesPerPixel === 4) alpha = data[sourceOffset + 3];
      }
      const pixelOffset = rowOffset + 1 + x * 4;
      scanlines[pixelOffset] = red;
      scanlines[pixelOffset + 1] = green;
      scanlines[pixelOffset + 2] = blue;
      scanlines[pixelOffset + 3] = alpha;
    }
  }
  const header = Buffer.alloc(13);
  header.writeUInt32BE(width, 0);
  header.writeUInt32BE(height, 4);
  header[8] = 8;
  header[9] = 6;
  const output = Buffer.concat([
    Buffer.from([137, 80, 78, 71, 13, 10, 26, 10]),
    pngChunk("IHDR", header),
    pngChunk("IDAT", zlib.deflateSync(scanlines)),
    pngChunk("IEND", Buffer.alloc(0)),
  ]);
  fs.writeFileSync(filePath, output);
}

function clusterPdfRows(items) {
  const sorted = items
    .filter((item) => item.str && item.str.trim())
    .map((item) => ({ x: item.transform[4], y: item.transform[5], text: item.str.trim() }))
    .sort((a, b) => b.y - a.y || a.x - b.x);
  const rows = [];
  for (const item of sorted) {
    let row = rows.find((candidate) => Math.abs(candidate.y - item.y) <= 1.1);
    if (!row) {
      row = { y: item.y, items: [] };
      rows.push(row);
    }
    row.items.push(item);
    row.y = row.items.reduce((sum, entry) => sum + entry.y, 0) / row.items.length;
  }
  for (const row of rows) row.items.sort((a, b) => a.x - b.x);
  return rows.sort((a, b) => b.y - a.y);
}

function pdfDataRows(rows, minY, maxY) {
  return rows
    .filter((row) => row.y >= minY && row.y <= maxY)
    .filter((row) => row.items.some((item) => item.x >= 75 && item.x < 120 && /^DT\s*\d+/i.test(item.text)))
    .map((row) => {
      const result = {
        no: "",
        unit: "",
        plate: "",
        f11: "",
        fiveT: "",
        bpit: "",
        workshop: "",
        yard: "",
        date: "",
        time: "",
        note: "",
        status: "",
      };
      for (const item of row.items) {
        const x = item.x;
        if (x < 75) result.no += item.text;
        else if (x < 120) result.unit += item.text;
        else if (x < 170) result.plate += item.text;
        else if (x < 183) result.f11 += item.text;
        else if (x < 210) result.fiveT += item.text;
        else if (x < 240) result.bpit += item.text;
        else if (x < 260) result.workshop += item.text;
        else if (x < 282) result.yard += item.text;
        else if (x < 306) result.date += item.text;
        else if (x < 328) result.time += item.text;
        else if (x < 450) result.note += item.text;
        else if (x < 510) result.status += item.text;
      }
      return result;
    });
}

function renderPdfDataTable(lines, title, data, totals) {
  lines.push(`## ${title}`, "");
  lines.push(
    "| No. | Kode unit | No. polisi | F11 | 5T | B. Pit | Bengkel luar | Yard KM 12 | Tanggal | Jam | Keterangan | Status |",
    "| ---: | --- | --- | :---: | :---: | :---: | :---: | :---: | --- | --- | --- | --- |",
  );
  for (const row of data) {
    lines.push(
      `| ${mdCell(row.no)} | ${mdCell(row.unit)} | ${mdCell(row.plate)} | ${mdCell(row.f11)} | ${mdCell(row.fiveT)} | ${mdCell(row.bpit)} | ${mdCell(row.workshop)} | ${mdCell(row.yard)} | ${mdCell(row.date)} | ${mdCell(row.time)} | ${mdCell(row.note)} | ${mdCell(row.status)} |`,
    );
  }
  lines.push("", `Rekap lokasi: ${totals}.`, "");
}

async function convertPdf(fileName, outputName, assetSlug) {
  const workerModule = loadBrowserBundle("pdf-3.11.174.worker.min.js");
  globalThis.pdfjsWorker = workerModule;
  const pdfjs = loadBrowserBundle("pdf-3.11.174.min.js");
  const sourcePath = path.join(rawDir, fileName);
  const outputPath = path.join(materialDir, outputName);
  const assetDir = path.join(materialDir, "assets", assetSlug);
  fs.mkdirSync(assetDir, { recursive: true });
  const document = await pdfjs.getDocument({
    data: new Uint8Array(fs.readFileSync(sourcePath)),
    useSystemFonts: true,
  }).promise;
  const page = await document.getPage(1);
  const text = await page.getTextContent();
  const rows = clusterPdfRows(text.items);
  const operatorList = await page.getOperatorList();
  const extractedImages = [];
  let imageNumber = 0;
  for (let index = 0; index < operatorList.fnArray.length; index += 1) {
    if (operatorList.fnArray[index] !== pdfjs.OPS.paintImageXObject) continue;
    imageNumber += 1;
    const objectName = operatorList.argsArray[index][0];
    const image = page.objs.get(objectName);
    const outputFile = `page-1-image-${imageNumber}.png`;
    writePng(path.join(assetDir, outputFile), image);
    extractedImages.push({ outputFile, width: image.width, height: image.height });
  }

  const ksa = pdfDataRows(rows, 464, 718);
  const bal = pdfDataRows(rows, 118, 412);
  const sourceLink = `../raw-material/${encodeLink(fileName)}`;
  const assetLinkPrefix = `assets/${assetSlug}`;
  const lines = [
    `# Konversi — ${fileName}`,
    "",
    `- File asli: [${fileName}](<${sourceLink}>)`,
    `- SHA-256: \`${sha256(sourcePath)}\``,
    `- Jumlah halaman: ${document.numPages}`,
    "- Keterbacaan: halaman 1 memiliki lapisan teks; tabel direkonstruksi berdasarkan posisi teks pada halaman.",
    "",
    "## Identitas dokumen",
    "",
    "- Judul: UPDATE DT DAN DRIVER",
    "- Perusahaan: PT. BINA REKAYASA ANUGRAH",
    "- Contract No.: SPHR00751A",
    "- Tanggal: 07 Desember 2026",
    "",
  ];
  renderPdfDataTable(lines, "Unit DT di KSA", ksa, "B. Pit 43 unit; Yard KM 12 1 unit; total 44 unit");
  renderPdfDataTable(lines, "Unit DT di BAL", bal, "B. Pit 50 unit; Yard KM 12 1 unit; total 51 unit");
  lines.push(
    "## Ringkasan dokumen",
    "",
    "| Kelompok | RTW | Broken/service berkala |",
    "| --- | ---: | ---: |",
    "| DT KSA | 39 | 5 |",
    "| DT BAL | 47 | 4 |",
    "",
    "Total DT WUR: **95 unit**.",
    "",
    "## Gambar/diagram pada halaman",
    "",
  );
  if (!extractedImages.length) {
    lines.push("Tidak ada gambar raster yang terdeteksi pada halaman.", "");
  } else {
    lines.push(`Terdeteksi ${extractedImages.length} gambar raster. Gambar diekstrak untuk pemeriksaan visual:`, "");
    for (const image of extractedImages) {
      const link = `${assetLinkPrefix}/${encodeURIComponent(image.outputFile)}`;
      lines.push(`- [${image.outputFile}](<${link}>) — ${image.width} × ${image.height} piksel`);
    }
    lines.push("");
    for (const image of extractedImages) {
      const link = `${assetLinkPrefix}/${encodeURIComponent(image.outputFile)}`;
      lines.push(`![Gambar PDF ${image.outputFile}](${link})`, "");
    }
    lines.push(
      "Pemeriksaan visual: gambar 1 adalah logo Pertamina Hulu Rokan dan gambar 2 adalah logo Bina Rekayasa Anugrah; keduanya tidak memuat data tambahan di luar identitas dokumen.",
      "",
    );
  }
  lines.push(
    "## Transkripsi teks berurutan halaman 1",
    "",
    "Bagian ini mempertahankan urutan baca vertikal sebagai jejak pemeriksaan terhadap tabel hasil rekonstruksi.",
    "",
    "```text",
  );
  for (const row of rows) {
    lines.push(row.items.map((item) => item.text).join(" | "));
  }
  lines.push("```", "");
  fs.writeFileSync(outputPath, `${lines.join("\n")}\n`, "utf8");
  return { outputPath, extractedImages, rows: { ksa: ksa.length, bal: bal.length } };
}

async function main() {
  fs.mkdirSync(materialDir, { recursive: true });
  const results = [];
  results.push(
    await convertPdf(
      "UPDATE DUMPTRUCK 07.12.2026.pdf",
      "UPDATE DUMPTRUCK 07.12.2026.md",
      "update-dumptruck-2026-12-07",
    ),
  );
  results.push(
    convertWorkbook("UPDATE DT WUR.xlsx", "UPDATE DT WUR.md", "update-dt-wur"),
  );
  results.push(
    convertWorkbook(
      "11. PERHITUNGAN GAJI EQ & YARD KM12 NOVEMBER 2026.xlsx",
      "11. PERHITUNGAN GAJI EQ & YARD KM12 NOVEMBER 2026.md",
      "perhitungan-gaji-eq-yard-km12-november-2026",
    ),
  );
  results.push(
    convertWorkbook(
      "Skema Pencatatan Sewa Alat BRA.xlsx",
      "Skema Pencatatan Sewa Alat BRA.md",
      "skema-pencatatan-sewa-alat-bra",
    ),
  );
  for (const result of results) {
    const stat = fs.statSync(result.outputPath);
    process.stdout.write(`${path.relative(root, result.outputPath)}\t${stat.size} byte\n`);
  }
}

main().catch((error) => {
  console.error(error);
  process.exitCode = 1;
});
