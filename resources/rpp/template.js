import { rppBodyHtml } from "./view-html.js";

import { readFileSync } from "node:fs";

const font = readFileSync(
    new URL(
        "../../public/fonts/outfit/outfit-latin-variable.woff2",
        import.meta.url,
    ),
).toString("base64");

export function buildRppHtml(data) {
    return `<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8" />
<style>
  @font-face { font-family: Outfit; font-weight: 100 900; src: url(data:font/woff2;base64,${font}) format("woff2"); }
  @page { size: A4; margin: 13mm; }
  @media screen { body { padding: 36px; } }
  tr { break-inside: avoid; }
  tr:first-child { break-after: avoid; }
  td { overflow-wrap: anywhere; }
  * { box-sizing: border-box; }
  body {
    font-family: Outfit, Arial, sans-serif;
    line-height: 1.45;
    color: #1e293b;
    margin: 0;
    width: 100%;
  }
  table { border-spacing: 0; }
</style>
</head>
<body>
  ${rppBodyHtml(data)}
</body>
</html>`;
}
