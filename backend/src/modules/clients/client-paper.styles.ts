/** How the papers about a client look, in the company's colours. From resources/views/exports. */

/** The bill of quantities. */
export const boqStyle = (dark: string) => `@page { size: A4; margin: 10mm; }
html { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
body { font-family: 'CairoPdf', 'CairoPdfLatin', 'DejaVu Sans', Tahoma, sans-serif; direction: rtl; font-size: 11px; line-height: 1.6; color: #1f2023; margin: 0; }
table { width: 100%; border-collapse: collapse; }
.hdr td { background: ${dark}; color: #fff; padding: 12px 16px; vertical-align: middle; }
.hdr .co { border-right: 4px solid #c9a061; padding-right: 10px; }
.hdr .name { font-size: 17px; font-weight: bold; }
.hdr .tag { font-size: 10px; color: #e8e2d8; }
.hdr .logo { width: 26%; text-align: left; }
.hdr .logo img { max-height: 54px; max-width: 150px; background: #fff; padding: 6px; border-radius: 6px; }
.title { text-align: center; margin: 12px 0; }
.title h1 { font-size: 22px; margin: 0; }
.bar { width: 90px; height: 3px; background: #c9a061; margin: 4px auto 6px; }
.title div.sub { color: #6b6d72; font-size: 12px; }
.title p { margin: 6px 0 0; }
.card { border: 1px solid #e8e2d8; margin-bottom: 12px; }
.info th, .info td { border: 1px solid #e8e2d8; padding: 5px 9px; text-align: right; vertical-align: top; }
.info th { background: #f6f0e5; width: 14%; }
.info td { width: 36%; }
.sec { font-size: 13px; font-weight: bold; margin: 0 0 6px; border-right: 4px solid #c9a061; padding-right: 8px; }
.items { margin-bottom: 12px; }
.items th { background: ${dark}; color: #fff; padding: 7px 4px; border-bottom: 3px solid #c9a061; font-size: 10.5px; }
.items td { border: 1px solid #e8e2d8; padding: 5px 4px; text-align: center; }
.items td.desc { text-align: right; }
.items tr { page-break-inside: avoid; }
.items tr.alt td { background: #fbfaf8; }
.items tr.gtot td { background: #f6f0e5; font-weight: bold; }
.sum { page-break-inside: avoid; }
.sum > tbody > tr > td { vertical-align: top; }
.notes { border: 1px solid #e8e2d8; background: #fbfaf8; padding: 8px 12px; }
.notes h3 { font-size: 12.5px; margin: 0 0 4px; border-bottom: 1px solid #e8e2d8; padding-bottom: 3px; }
.notes .li { margin-bottom: 2px; }
.notes .li span { color: #b58a45; font-weight: bold; }
.tot td { padding: 6px 10px; border: 1px solid #e8e2d8; }
.tot td:last-child { text-align: left; font-weight: bold; white-space: nowrap; }
.tot .final td { background: ${dark}; color: #fff; font-weight: bold; font-size: 14px; border-top: 3px solid #c9a061; }
.foot { background: #f3ecdf; margin-top: 14px; padding: 8px; text-align: center; font-size: 10px; page-break-inside: avoid; }`;

/** The guide to its accounts. */
export const guideStyle = (brand: string, dark: string) => `@page { size: A4 landscape; margin: 10mm; }
body { font-family: 'CairoPdf', 'CairoPdfLatin', 'DejaVu Sans', 'Segoe UI', Tahoma, Arial, sans-serif; direction: rtl; font-size: 10px; color: #1a1a1a; }
h1 { font-size: 16px; color: ${dark}; margin: 0 0 4px; }
.hdr { margin: 0; } .hdr td { background: ${dark}; color: #fff; padding: 8px 14px; border: 0; text-align: right; }
.hdr td.logo { background: #fff; width: 22%; text-align: center; border-bottom: 4px solid ${brand}; }
.hdr img { max-height: 46px; }
tr:nth-child(even) td { background: #f1f5f9; }
table { width: 100%; border-collapse: collapse; margin-top: 8px; }
th { background: ${dark}; color: #fff; padding: 5px 3px; border: 1px solid #fff; }
td { border: 1px solid #d5dedb; padding: 4px 3px; text-align: center; }`;

/** Everything about one client. */
export const fileStyle = (brand: string) => `:root { --brand: ${brand}; }
* { box-sizing: border-box; }
body { font-family: 'CairoPdf', 'CairoPdfLatin', 'Segoe UI', Tahoma, Arial, sans-serif; direction: rtl; unicode-bidi: embed; text-align: right; color: #0f172a; font-size: 11px; line-height: 1.5; margin: 0; padding: 0; background: #f1f5f9; }
.print-toolbar { position: sticky; top: 0; z-index: 50; display: flex; flex-wrap: wrap; align-items: center; justify-content: center; gap: 10px; padding: 12px 16px; background: linear-gradient(180deg, #0f172a 0%, #1e293b 100%); color: #f8fafc; box-shadow: 0 4px 14px rgba(15,23,42,0.25); }
.print-toolbar span { font-size: 13px; font-weight: 600; }
.print-toolbar button { font-family: 'CairoPdf', 'CairoPdfLatin', sans-serif; cursor: pointer; border: none; border-radius: 8px; padding: 10px 22px; font-size: 14px; font-weight: 700; background: var(--brand); color: #fff; box-shadow: 0 2px 8px rgba(93,135,255,0.4); }
.print-toolbar button:hover { filter: brightness(1.08); }
.print-toolbar .secondary { background: transparent; color: #e2e8f0; border: 1px solid #475569; box-shadow: none; }
.sheet { max-width: 1200px; margin: 16px auto 32px; padding: 24px 28px 32px; background: #fff; border-radius: 12px; box-shadow: 0 4px 24px rgba(15,23,42,0.08); }
@media print {
body { background: #fff; }
.print-toolbar { display: none !important; }
.sheet { margin: 0; padding: 0; border-radius: 0; box-shadow: none; max-width: none; }
}
.doc-title { font-size: 1.65rem; font-weight: 700; color: var(--brand); margin: 0 0 6px 0; padding-bottom: 10px; border-bottom: 2px solid var(--brand); }
.doc-meta { font-size: 0.85rem; color: #64748b; margin: 12px 0 18px 0; padding: 12px 14px; background: #f8fafc; border-radius: 8px; border: 1px solid #e2e8f0; }
.doc-meta div { margin: 4px 0; }
h2.section-title { font-size: 1.05rem; font-weight: 700; color: #0f172a; margin: 18px 0 10px 0; padding: 8px 12px; background: linear-gradient(90deg, rgba(93,135,255,0.14) 0%, #f1f5f9 100%); border-radius: 8px; border-inline-start: 4px solid var(--brand); }
table.data-table { width: 100%; border-collapse: collapse; margin: 0 0 8px 0; direction: rtl; border: 1px solid #cbd5e1; border-radius: 8px; overflow: hidden; }
table.data-table th,
table.data-table td { border: 1px solid #e2e8f0; padding: 8px 10px; vertical-align: top; text-align: right; }
table.data-table thead th { background: linear-gradient(180deg, #1e3a8a 0%, var(--brand) 100%); color: #fff; font-weight: 700; font-size: 0.8rem; }
table.data-table tbody tr:nth-child(even) td { background: #f8fafc; }
.info-grid { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
.info-grid td { border: 1px solid #e2e8f0; padding: 9px 11px; vertical-align: top; }
.info-grid td.label { background: #f1f5f9; font-weight: 700; width: 14%; color: #334155; font-size: 0.82rem; }
.stats-row { width: 100%; border-collapse: separate; border-spacing: 10px; margin: 10px 0 16px 0; }
.stats-row td { background: linear-gradient(180deg, #fff 0%, #f8fafc 100%); border: 1px solid #e2e8f0; border-radius: 10px; padding: 12px 14px; text-align: center; width: 25%; }
.stats-row .stat-label { font-size: 0.72rem; color: #64748b; margin-bottom: 6px; }
.stats-row .stat-value { font-size: 1.35rem; font-weight: 700; color: var(--brand); }
.footer-note { margin-top: 22px; font-size: 0.78rem; color: #94a3b8; text-align: center; padding-top: 14px; border-top: 1px solid #e2e8f0; }`;
