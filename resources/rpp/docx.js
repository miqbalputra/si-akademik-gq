// Generate file Word (.docx) dari data RPP. Struktur meniru layout tabel di
// layar (components/rpp/RppView.tsx & lib/rpp/view-html.ts) agar hasil export
// Word SAMA PERSIS dengan tampilan layar: judul + No. RPP, tabel meta 4-kolom,
// tujuan, kegiatan (pertemuan 2 per baris), penilaian 3-kolom, pengesahan 3-kolom.
import {
    Document,
    Packer,
    Paragraph,
    TextRun,
    AlignmentType,
    Table,
    TableRow,
    TableCell,
    WidthType,
    BorderStyle,
    ShadingType,
    VerticalAlign,
    ExternalHyperlink,
} from "docx";

function fmtTanggal(d) {
    const date = typeof d === "string" ? new Date(d) : d;
    try {
        return new Intl.DateTimeFormat("id-ID", {
            day: "numeric",
            month: "long",
            year: "numeric",
        }).format(date);
    } catch {
        return "";
    }
}

// Padanan warna slate/emerald dari RppView.
const BORDER = { style: BorderStyle.SINGLE, size: 4, color: "B4C9CF" }; // slate-400, 0.5pt
const CELL_BORDERS = {
    top: BORDER,
    bottom: BORDER,
    left: BORDER,
    right: BORDER,
};

function txt(text, opts = {}) {
    return new TextRun({
        text,
        bold: opts.bold,
        italics: opts.italics,
        color: opts.color,
        size: opts.size ?? 23,
    }); // 11pt
}

// Sel biasa (value).
function vCell(text, opts = {}) {
    const lines = String(text ?? "").split("\n");
    return new TableCell({
        width: opts.widthPct
            ? { size: opts.widthPct, type: WidthType.PERCENTAGE }
            : undefined,
        columnSpan: opts.columnSpan,
        verticalAlign: VerticalAlign.TOP,
        borders: CELL_BORDERS,
        children: lines.map(
            (l) =>
                new Paragraph({
                    alignment: opts.align,
                    spacing: { after: 0 },
                    children: [txt(l)],
                }),
        ),
    });
}

// Sel label (tebal, latar slate-50, rata kiri).
function lCell(text, widthPct) {
    return new TableCell({
        width: { size: widthPct, type: WidthType.PERCENTAGE },
        verticalAlign: VerticalAlign.TOP,
        borders: CELL_BORDERS,
        shading: { type: ShadingType.CLEAR, color: "auto", fill: "EDF5F6" }, // slate-50
        children: [
            new Paragraph({
                spacing: { after: 0 },
                children: [txt(text, { bold: true, color: "105B61" })],
            }),
        ], // slate-700
    });
}

// Sel header section (tebal, latar emerald-50, rata tengah).
function hCell(text, columnSpan) {
    return new TableCell({
        columnSpan,
        verticalAlign: VerticalAlign.TOP,
        borders: CELL_BORDERS,
        shading: { type: ShadingType.CLEAR, color: "auto", fill: "0C696B" }, // emerald-50
        children: [
            new Paragraph({
                alignment: AlignmentType.CENTER,
                spacing: { after: 0 },
                children: [txt(text, { bold: true, color: "FFFFFF" })],
            }),
        ], // emerald-800
    });
}

const FULL = { size: 100, type: WidthType.PERCENTAGE };

export async function buildRppDocxBuffer(data) {
    const kelasSemester = `${data.kelasNama}${data.semester ? " / " + data.semester : ""}`;

    // ----- Judul + No. RPP -----
    const judul = [
        new Paragraph({
            alignment: AlignmentType.CENTER,
            shading: { type: ShadingType.CLEAR, fill: "112F48" },
            border: {
                top: {
                    style: BorderStyle.SINGLE,
                    size: 4,
                    color: "112F48",
                    space: 10,
                },
                bottom: {
                    style: BorderStyle.SINGLE,
                    size: 18,
                    color: "D9AE5C",
                    space: 10,
                },
            },
            spacing: { before: 0, after: 0, line: 340 },
            children: [
                new TextRun({
                    text: "RENCANA PELAKSANAAN PEMBELAJARAN",
                    bold: true,
                    size: 33,
                    color: "FFFFFF",
                    characterSpacing: 16,
                }),
            ], // 14pt
        }),
    ];
    if (data.noRpp) {
        judul.push(
            new Paragraph({
                alignment: AlignmentType.CENTER,
                spacing: { after: data.dibuatDenganAI ? 0 : 120 },
                children: [
                    new TextRun({ text: `No. RPP: `, size: 20 }),
                    new TextRun({ text: data.noRpp, bold: true, size: 20 }),
                ], // 10pt
            }),
        );
    } else {
        judul.push(
            new Paragraph({
                spacing: { after: data.dibuatDenganAI ? 0 : 120 },
                children: [],
            }),
        );
    }
    if (data.dibuatDenganAI) {
        judul.push(
            new Paragraph({
                alignment: AlignmentType.CENTER,
                spacing: { after: 120 },
                children: [
                    new TextRun({
                        text: "✦ Dibantu AI",
                        italics: true,
                        color: "065F46",
                        size: 20,
                    }),
                ], // emerald-800, 10pt
            }),
        );
    }

    // ----- Tabel meta (4 kolom) -----
    const meta = new Table({
        margins: { top: 132, bottom: 132, left: 175, right: 175 },
        width: FULL,
        rows: [
            new TableRow({
                children: [
                    lCell("Mata Pelajaran", 21),
                    vCell(data.mapelNama, { widthPct: 29 }),
                    lCell("Materi", 21),
                    vCell(data.materi, { widthPct: 29 }),
                ],
            }),
            new TableRow({
                children: [
                    lCell("Kelas / Semester", 21),
                    vCell(kelasSemester, { widthPct: 29 }),
                    lCell("Alokasi Waktu", 21),
                    vCell(data.alokasiWaktu, { widthPct: 29 }),
                ],
            }),
            ...(data.tahunAjaran
                ? [
                      new TableRow({
                          children: [
                              lCell("Tahun Ajaran", 21),
                              vCell(data.tahunAjaran, { columnSpan: 3 }),
                          ],
                      }),
                  ]
                : []),
        ],
    });

    // ----- Referensi Program Semester -----
    const promesParagraph = data.promesUrl
        ? new Paragraph({
              spacing: { after: 0 },
              children: [
                  new ExternalHyperlink({
                      link: data.promesUrl,
                      children: [
                          new TextRun({
                              text: "Lihat Promes Mapel dan Kelas Ini",
                              style: "Hyperlink",
                          }),
                      ],
                  }),
                  new TextRun({
                      text: `\n${data.promesUrl}`,
                      color: "40596D",
                      size: 18,
                  }),
              ],
          })
        : new Paragraph({
              spacing: { after: 0 },
              children: [
                  txt("Promes untuk Mapel dan Kelas ini belum tersedia.", {
                      color: "92400E",
                  }),
              ],
          });
    const promes = new Table({
        margins: { top: 132, bottom: 132, left: 175, right: 175 },
        width: FULL,
        rows: [
            new TableRow({
                children: [hCell("Referensi Program Semester (Promes)")],
            }),
            new TableRow({
                children: [
                    new TableCell({
                        width: FULL,
                        verticalAlign: VerticalAlign.TOP,
                        borders: CELL_BORDERS,
                        children: [promesParagraph],
                    }),
                ],
            }),
        ],
    });

    // ----- Tujuan Pembelajaran -----
    const tujuan = new Table({
        margins: { top: 132, bottom: 132, left: 175, right: 175 },
        width: FULL,
        rows: [
            new TableRow({ children: [hCell("Tujuan Pembelajaran")] }),
            new TableRow({ children: [vCell(data.tujuanPembelajaran)] }),
        ],
    });

    // ----- Kegiatan Pembelajaran (pertemuan 2 per baris) -----
    const pRows = [];
    for (let i = 0; i < data.pertemuan.length; i += 2)
        pRows.push(data.pertemuan.slice(i, i + 2));
    const kegiatanRows = [
        new TableRow({ children: [hCell("Kegiatan Pembelajaran", 2)] }),
        ...pRows.map((row) => {
            const cells = row.map(
                (p) =>
                    new TableCell({
                        width: { size: 50, type: WidthType.PERCENTAGE },
                        verticalAlign: VerticalAlign.TOP,
                        borders: CELL_BORDERS,
                        children: [
                            new Paragraph({
                                spacing: { after: 40 },
                                children: [
                                    txt(`Pertemuan ${p.urutan}`, {
                                        bold: true,
                                        color: "105B61",
                                    }),
                                ],
                            }),
                            ...(p.tanggal
                                ? [
                                      new Paragraph({
                                          spacing: { after: 40 },
                                          children: [
                                              txt(
                                                  `Tanggal KBM: ${fmtTanggal(p.tanggal)}`,
                                                  {
                                                      color: "40596D",
                                                      italics: true,
                                                  },
                                              ),
                                          ],
                                      }),
                                  ]
                                : []),
                            ...String(p.isiKegiatan)
                                .split("\n")
                                .map(
                                    (l) =>
                                        new Paragraph({
                                            spacing: { after: 0 },
                                            children: [txt(l)],
                                        }),
                                ),
                        ],
                    }),
            );
            if (row.length === 1) {
                cells.push(
                    new TableCell({
                        width: { size: 50, type: WidthType.PERCENTAGE },
                        borders: CELL_BORDERS,
                        children: [new Paragraph({ children: [] })],
                    }),
                );
            }
            return new TableRow({ children: cells });
        }),
    ];
    const kegiatan = new Table({
        margins: { top: 132, bottom: 132, left: 175, right: 175 },
        width: FULL,
        rows: kegiatanRows,
    });

    // ----- Penilaian (3 kolom) -----
    const pen = data.penilaian;
    const penilaian = new Table({
        margins: { top: 132, bottom: 132, left: 175, right: 175 },
        width: FULL,
        rows: [
            new TableRow({
                children: [
                    hCell("Pengetahuan"),
                    hCell("Keterampilan"),
                    hCell("Sikap"),
                ],
            }),
            new TableRow({
                children: [
                    vCell(pen?.pengetahuan ?? "—"),
                    vCell(pen?.keterampilan ?? "—"),
                    vCell(pen?.sikap ?? "—"),
                ],
            }),
        ],
    });

    // ----- Pengesahan (3 kolom) -----
    const spacer = (n = 3) =>
        Array.from(
            { length: n },
            () => new Paragraph({ spacing: { after: 0 }, children: [txt("")] }),
        );
    const pengesahan = new Table({
        margins: { top: 132, bottom: 132, left: 175, right: 175 },
        width: FULL,
        rows: [
            new TableRow({
                children: [
                    new TableCell({
                        width: { size: 33, type: WidthType.PERCENTAGE },
                        borders: CELL_BORDERS,
                        children: [
                            new Paragraph({
                                alignment: AlignmentType.CENTER,
                                spacing: { after: 0 },
                                children: [
                                    txt("Mengetahui,", { color: "40596D" }),
                                ],
                            }),
                            new Paragraph({
                                alignment: AlignmentType.CENTER,
                                spacing: { after: 0 },
                                children: [
                                    txt("Kepala Sekolah", { color: "40596D" }),
                                ],
                            }),
                            ...spacer(),
                            new Paragraph({
                                alignment: AlignmentType.CENTER,
                                spacing: { after: 0 },
                                children: [
                                    txt(data.namaKepalaSekolah ?? "—", {
                                        bold: true,
                                    }),
                                ],
                            }),
                        ],
                    }),
                    new TableCell({
                        width: { size: 34, type: WidthType.PERCENTAGE },
                        borders: CELL_BORDERS,
                        children: [
                            new Paragraph({
                                alignment: AlignmentType.CENTER,
                                spacing: { after: 0 },
                                children: [
                                    txt("Tempat & Tanggal", {
                                        color: "426575",
                                        size: 20,
                                    }),
                                ],
                            }),
                            ...spacer(),
                            new Paragraph({
                                alignment: AlignmentType.CENTER,
                                spacing: { after: 0 },
                                children: [
                                    txt(
                                        `${data.tempat ?? "Purbalingga"}, ${fmtTanggal(data.tanggalPengesahan)}`,
                                        { bold: true },
                                    ),
                                ],
                            }),
                        ],
                    }),
                    new TableCell({
                        width: { size: 33, type: WidthType.PERCENTAGE },
                        borders: CELL_BORDERS,
                        children: [
                            new Paragraph({
                                alignment: AlignmentType.CENTER,
                                spacing: { after: 0 },
                                children: [
                                    txt("Ustadz/ah Pengampu", {
                                        color: "40596D",
                                    }),
                                ],
                            }),
                            ...spacer(),
                            new Paragraph({
                                alignment: AlignmentType.CENTER,
                                spacing: { after: 0 },
                                children: [
                                    txt(data.namaUstadz, { bold: true }),
                                ],
                            }),
                        ],
                    }),
                ],
            }),
        ],
    });

    const doc = new Document({
        styles: {
            default: {
                document: {
                    run: { font: "Calibri", color: "203549", size: 22 },
                    paragraph: { spacing: { line: 290, after: 0 } },
                },
            },
        },
        sections: [
            {
                properties: {
                    page: {
                        margin: {
                            top: 950,
                            bottom: 740,
                            left: 740,
                            right: 740,
                        },
                    },
                },
                children: [
                    ...judul,
                    meta,
                    new Paragraph({
                        spacing: { line: 245, after: 0 },
                        children: [],
                    }),
                    promes,
                    new Paragraph({
                        spacing: { line: 245, after: 0 },
                        children: [],
                    }),
                    tujuan,
                    new Paragraph({
                        spacing: { line: 245, after: 0 },
                        children: [],
                    }),
                    kegiatan,
                    new Paragraph({
                        spacing: { line: 245, after: 0 },
                        children: [],
                    }),
                    penilaian,
                    new Paragraph({
                        spacing: { line: 245, after: 0 },
                        children: [],
                    }),
                    pengesahan,
                ],
            },
        ],
    });

    return Packer.toBuffer(doc);
}
