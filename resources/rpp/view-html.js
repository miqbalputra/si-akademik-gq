const C = {
    text: "#203549",
    border: "#b4c9cf",
    labelBg: "#edf5f6",
    labelText: "#105b61",
    headerText: "#ffffff",
    headerBg: "#0c696b",
    titleBorder: "#d9ae5c",
    muted: "#40596d",
    mutedLight: "#426575",
};

function esc(s) {
    return s
        .replace(/&/g, "&amp;")
        .replace(/</g, "&lt;")
        .replace(/>/g, "&gt;")
        .replace(/"/g, "&quot;")
        .replace(/'/g, "&#39;");
}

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

// Gaya sel (padanan kelas di RppView.tsx).
const TABLE = `width:100%;table-layout:fixed;border-collapse:collapse;margin-bottom:15px;`;
const CELL = `border:1px solid ${C.border};padding:9px 13px;font-size:15px;color:${C.text};vertical-align:top;white-space:pre-wrap;`;
const LABEL =
    CELL +
    `background:${C.labelBg};font-weight:600;color:${C.labelText};text-align:left;width:21%;font-size:14px;white-space:normal;`;
const SECTION_HEADER = `border:1px solid ${C.border};padding:9px 13px;font-size:15px;font-weight:600;letter-spacing:.025em;color:${C.headerText};background:${C.headerBg};text-align:center;`;

/**
 * HTML body RPP (isi <article>). Identik strukturnya dengan RppView.tsx:
 * header judul + No. RPP, tabel meta 4-kolom, tabel tujuan, tabel kegiatan
 * (pertemuan 2 per baris), tabel penilaian 3-kolom, tabel pengesahan 3-kolom.
 */
export function rppBodyHtml(data) {
    const kelasSemester = `${esc(data.kelasNama)}${data.semester ? " / " + esc(data.semester) : ""}`;

    // Pertemuan disusun 2 per baris (meniru layout rpp.pdf: Pertemuan 1|2, 3|4, ...).
    const rows = [];
    for (let i = 0; i < data.pertemuan.length; i += 2) {
        rows.push(data.pertemuan.slice(i, i + 2));
    }

    // ----- Header (judul + No. RPP + penanda AI) -----
    const noRppLine = data.noRpp
        ? `<div style="text-align:center;font-size:13px;color:white;margin-top:2px;">No. RPP: <strong style="font-weight:600;">${esc(data.noRpp)}</strong></div>`
        : "";
    const aiLine = data.dibuatDenganAI
        ? `<div style="text-align:center;font-size:11px;color:${C.headerText};margin-top:2px;font-style:italic;">✦ Dibantu AI</div>`
        : "";
    const header = `<div style="background:#112f48;border-bottom:4px solid ${C.titleBorder};padding:16px 10px;margin-bottom:15px;">
    <div style="text-align:center;font-weight:700;font-size:21px;text-transform:uppercase;letter-spacing:.06em;color:white;">Rencana Pelaksanaan Pembelajaran</div>
    ${noRppLine}${aiLine}
  </div>`;

    // ----- Tabel meta (4 kolom: label | value | label | value) -----
    const meta = `<table style="${TABLE}"><tbody>
    <tr>
      <td style="${LABEL}">Mata Pelajaran</td>
      <td style="${CELL}">${esc(data.mapelNama)}</td>
      <td style="${LABEL}">Materi</td>
      <td style="${CELL}">${esc(data.materi)}</td>
    </tr>
    <tr>
      <td style="${LABEL}">Kelas / Semester</td>
      <td style="${CELL}">${kelasSemester}</td>
      <td style="${LABEL}">Alokasi Waktu</td>
      <td style="${CELL}">${esc(data.alokasiWaktu)}</td>
    </tr>
    ${data.tahunAjaran ? `<tr><td style="${LABEL}">Tahun Ajaran</td><td style="${CELL}" colspan="3">${esc(data.tahunAjaran)}</td></tr>` : ""}
  </tbody></table>`;

    // ----- Referensi Program Semester -----
    const promes = `<table style="${TABLE}"><tbody>
    <tr><td style="${SECTION_HEADER}">Referensi Program Semester (Promes)</td></tr>
    <tr><td style="${CELL}white-space:normal;">
      ${
          data.promesUrl
              ? `<a href="${esc(data.promesUrl)}" target="_blank" rel="noopener noreferrer" style="color:#09676c;text-decoration:underline;word-break:break-all;">Lihat Promes Mapel dan Kelas Ini</a><div style="font-size:12px;color:${C.muted};margin-top:4px;word-break:break-all;">${esc(data.promesUrl)}</div>`
              : `<span style="color:#795218;">Promes untuk Mapel dan Kelas ini belum tersedia.</span>`
      }
    </td></tr>
  </tbody></table>`;

    // ----- Tabel Tujuan Pembelajaran -----
    const tujuan = `<table style="${TABLE}"><tbody>
    <tr><td style="${SECTION_HEADER}">Tujuan Pembelajaran</td></tr>
    <tr><td style="${CELL}height:49px;">${esc(data.tujuanPembelajaran)}</td></tr>
  </tbody></table>`;

    // ----- Tabel Kegiatan Pembelajaran (pertemuan 2 per baris) -----
    const pertemuanRows = rows
        .map((row) => {
            const cells = row
                .map(
                    (
                        p,
                    ) => `<td style="${CELL}width:50%;white-space:normal;height:92px;padding:13px;">
            <div style="font-weight:700;color:${C.labelText};margin-bottom:6px;">Pertemuan ${p.urutan}</div>
            ${p.tanggal ? `<div style="font-size:12px;color:${C.muted};margin-bottom:4px;">Tanggal KBM: ${esc(fmtTanggal(p.tanggal))}</div>` : ""}
            <div style="white-space:pre-wrap;">${esc(p.isiKegiatan)}</div>
          </td>`,
                )
                .join("");
            const filler =
                row.length === 1
                    ? `<td style="${CELL}background:${C.labelBg};">&nbsp;</td>`
                    : "";
            return `<tr>${cells}${filler}</tr>`;
        })
        .join("");
    const kegiatan = `<table style="${TABLE}"><tbody>
    <tr><td style="${SECTION_HEADER}" colspan="2">Kegiatan Pembelajaran</td></tr>
    ${pertemuanRows}
  </tbody></table>`;

    // ----- Tabel Penilaian (3 kolom) -----
    const pen = data.penilaian;
    const penilaian = `<table style="${TABLE}"><tbody>
    <tr>
      <td style="${SECTION_HEADER}">Pengetahuan</td>
      <td style="${SECTION_HEADER}">Keterampilan</td>
      <td style="${SECTION_HEADER}">Sikap</td>
    </tr>
    <tr>
      <td style="${CELL}">${esc(pen?.pengetahuan ?? "—")}</td>
      <td style="${CELL}">${esc(pen?.keterampilan ?? "—")}</td>
      <td style="${CELL}">${esc(pen?.sikap ?? "—")}</td>
    </tr>
  </tbody></table>`;

    // ----- Tabel Pengesahan (3 kolom) -----
    const pengesahan = `<table style="${TABLE}margin-bottom:0;"><tbody><tr>
    <td style="${CELL}text-align:center;width:33.33%;white-space:normal;font-size:14px;padding:14px 10px;">
      <div style="color:${C.muted};">Mengetahui,</div>
      <div style="color:${C.muted};">Kepala Sekolah</div>
      <div style="height:48px;"></div>
      <div style="font-weight:600;border-top:1px solid ${C.border};padding-top:4px;">${esc(data.namaKepalaSekolah ?? "—")}</div>
    </td>
    <td style="${CELL}text-align:center;width:33.33%;white-space:normal;font-size:14px;padding:14px 10px;">
      <div style="color:${C.mutedLight};font-size:14px;">Tempat &amp; Tanggal</div>
      <div style="height:88px;display:flex;align-items:center;justify-content:center;">${esc(data.tempat ?? "Purbalingga")},<br/>${esc(fmtTanggal(data.tanggalPengesahan))}</div>
    </td>
    <td style="${CELL}text-align:center;width:33.33%;white-space:normal;font-size:14px;padding:14px 10px;">
      <div style="color:${C.muted};min-height:2.9em;">Ustadz/ah Pengampu</div>
      <div style="height:48px;"></div>
      <div style="font-weight:600;border-top:1px solid ${C.border};padding-top:4px;">${esc(data.namaUstadz)}</div>
    </td>
  </tr></tbody></table>`;

    return `<div style="color:${C.text};font-size:14px;">${header}${meta}${promes}${tujuan}${kegiatan}${penilaian}${pengesahan}</div>`;
}
